# GODGY Notifications — System Design (mobile app + admin dashboard)

> **Status:** proposal, 2026-12-12. Builds on what already exists in
> [`LARAVEL_API_CONTRACT.md`](../backend/LARAVEL_API_CONTRACT.md) §3.6 (Notification
> resource), §4.2 (`POST /me/device-token`) and §4.4 (notification endpoints).
> **What to notify, who, and when** is in the companion file
> [`NOTIFICATION_EVENTS.md`](NOTIFICATION_EVENTS.md).
> **Audience:** Laravel API team, Flutter team, admin-dashboard team.

Nothing here changes an existing key or path. Every change to the contract is
**additive** (new optional keys, new endpoints); the app already ignores keys it
does not know.

---

## 1. Where we are today

| Piece | State |
|---|---|
| In-app list (`GET /notifications`, read, read-all, unread count) | **Done in the app.** `notifications` feature, `NotificationsBloc`, `UnreadCountBloc` (badge on the trainee Home bell and Profile row, owner More). Demo fixtures answer it. |
| `AppNotification` resource | `{id, title, body, type, is_read, created_at, deep_link}` — contract §3.6. |
| `type` | Free string; the app shows any value. Demo values: `cash_approval`, `offer`, `booking_confirmed`, `booking_cancelled`, `freeze_confirmed`, `negotiation`, `market`, `rate_visit`. |
| Device token | `POST /me/device-token {fcm_token, platform}` is in `Endpoints` and `RegisterDeviceTokenUseCase` exists, but **nothing calls it** — no `firebase_messaging` in `pubspec.yaml` yet. |
| Tapping a notification | Marks it read only. Opening `deep_link` is a `TODO(deep-links)` in `notifications_screen.dart`. |
| Push (FCM) | Not built (server or app). |
| Admin dashboard | Separate web app; no notification spec yet. |
| Server rule already promised | §8.3 "reject cancels the booking … **trainee notified**", §9.2 freeze reject "**the trainee is told**", §8.3 block. |

So the work is: (1) the server produces notifications from domain events,
(2) it delivers them on three channels, (3) the app registers for push and opens
deep links, (4) the admin dashboard gets a live bell.

---

## 2. Architecture

```
 Domain action (controller / service)                         e.g. ReceptionService::confirm()
        │  fires a Laravel event after the DB transaction commits
        ▼
 Domain event  ─────────────────────────────────▶  BookingCashConfirmed { booking }
        │  one listener per event (queued, afterCommit)
        ▼
 NotificationDispatcher
   1. resolves recipients (trainee / owner + staff by permission / admins)
   2. renders title + body in each recipient's locale
   3. writes one app_notifications row per recipient   ◀── the in-app list = source of truth
   4. fans out to channels:
        ├─ FCM push        → mobile (trainee, owner, staff)    [queue: push]
        ├─ Broadcast       → admin dashboard (Reverb/Pusher)   [queue: broadcast]
        └─ (optional) mail → admin digest only
```

Rules:

1. **The database row is the notification.** Push and broadcast are only
   "wake-ups"; if a push is lost the bell still has it. The unread badge reads
   the table.
2. **Dispatch after commit.** Listeners are `ShouldQueue` +
   `$afterCommit = true`, so a rolled-back booking never notifies anyone.
3. **Never notify the actor.** The trainee who cancels gets no push about
   their own cancel; the gym does. (The one exception: results the actor waits
   for asynchronously — e.g. admin approves a top-up the owner requested.)
4. **One notification per recipient per fact.** Idempotency key
   `type + subject_id + recipient_id` (unique index), so a retried job or a
   double-fired event cannot notify twice.
5. **Money and state always come from the server.** Bodies quote the amounts
   the server computed (fee, commission, balance) — the app never builds them.

---

## 3. Data model (Laravel)

### 3.1 `app_notifications`

⚠️ **Do not use Laravel's built-in `notifications` table as-is**: its `id` is a
UUID, and the app parses `id` with `Json.asInt` → a UUID becomes `0`, so every
notification would share id 0 and "mark read" would break. Use a bigint id
(below), or change `AppNotification.id` to `String` in the app first.

| Column | Type | Notes |
|---|---|---|
| `id` | bigint PK | wire `id` |
| `user_id` | FK users | the recipient (trainee, owner or staff account) |
| `audience` | enum `trainee`, `gym`, `admin` | which side it was sent to (admins in §3.3) |
| `gym_id` | FK gyms, null | set for every gym-side notification (owner with several gyms) |
| `type` | string(64) | catalogue in `NOTIFICATION_EVENTS.md` |
| `priority` | enum `high`, `normal`, `low` | drives push channel / sound (§5.3) |
| `title_en`, `title_ar` | string | rendered at send time |
| `body_en`, `body_ar` | text | rendered at send time |
| `deep_link` | string, null | from the registry (§6) |
| `data` | json, null | ids the app may need: `booking_id`, `request_id`, `subscription_id`, `listing_id`, `ad_id`, `top_up_id`, `amount` |
| `subject_type`, `subject_id` | morph | the booking / request / plan it is about |
| `dedupe_key` | string unique | `type:subject_id:user_id` (+ `:date` for reminders) |
| `read_at` | timestamp, null | wire `is_read = read_at != null` |
| `pushed_at` | timestamp, null | set when FCM accepted it |
| `created_at` | timestamp | wire `created_at` |

Store **both** languages and pick one per request from `Accept-Language` (the
app already sends it). A user who switches language then sees their old
notifications in the new language too.

Indexes: `(user_id, read_at)`, `(user_id, created_at desc)`, `dedupe_key` unique.

Retention: delete read rows older than 90 days, unread older than 180 days
(nightly job).

### 3.2 `device_tokens`

| Column | Type | Notes |
|---|---|---|
| `id` | bigint | |
| `user_id` | FK users | |
| `token` | string unique | the FCM registration token; a token moving to another account is **re-assigned**, not duplicated |
| `platform` | `android` \| `ios` | |
| `locale` | `ar` \| `en` | from `Accept-Language` on the register call — used to pick the push text |
| `sanctum_token_id` | FK personal_access_tokens, null | the session that registered it; deleting that session deletes the device token |
| `last_seen_at` | timestamp | updated on every register |

Prune tokens FCM reports as `UNREGISTERED` / `INVALID_ARGUMENT`, and tokens not
seen for 60 days.

### 3.3 Admin notifications

Admins live in the dashboard's own user table (not `users.role`). Use the same
`app_notifications` table with `audience = admin` and `user_id` = the admin, or
— simpler — **one row per fact for the whole admin team** in an
`admin_notifications` table with `handled_by` / `handled_at`, because admin
items are a shared work queue ("gym waiting for review"), not personal messages.
Recommended: the shared queue.

| Column | Notes |
|---|---|
| `id`, `type`, `priority`, `title_*`, `body_*`, `data`, `subject_*`, `dedupe_key`, `created_at` | as above |
| `link` | dashboard route, e.g. `/gyms/12/review`, `/top-ups/88` |
| `read_by` | json array of admin ids who opened it (per-admin bold/unbold) |
| `handled_by`, `handled_at` | set automatically when the underlying item is resolved (gym approved, top-up approved…) |

---

## 4. Wire contract (additions to §3.6 / §4.2 / §4.4)

### 4.1 Notification resource — two new optional keys

```json
{
  "id": 41,
  "title": "Approve the amount",
  "body": "Power Zone confirmed receiving EGP 65. Approve it to close the visit.",
  "type": "cash_approval",
  "is_read": false,
  "created_at": "2026-12-12T09:40:00Z",
  "deep_link": "/trainee/bookings",
  "gym_id": null,
  "data": { "booking_id": 812, "amount": 65 }
}
```

| Key | Type | | Notes |
|---|---|---|---|
| `gym_id` | int | O | **new** — gym-side only. The owner app switches the workspace to this gym before opening `deep_link`. |
| `data` | object | O | **new** — ids/amounts. The app may use them later; today it ignores unknown keys. |

### 4.2 Endpoints

| Method | Path | Status | Notes |
|---|---|---|---|
| GET | `/notifications` | exists | Gym-side accounts: add optional `gym_id` query → that gym's + account-wide ones. |
| GET | `/notifications/unread-count` | exists | answer `{"data": {"unread_count": 3}}` |
| POST | `/notifications/{id}/read` | exists | idempotent |
| POST | `/notifications/read-all` | exists | |
| POST | `/me/device-token` | exists | body `fcm_token`, `platform`; read `Accept-Language` into `device_tokens.locale`. Upsert by token. |
| DELETE | `/me/device-token` | **new** | body `fcm_token`. Called on sign-out **before** `/auth/logout`, so the next account on the phone does not get this account's pushes. (The server should also drop it when the Sanctum token is revoked.) |
| GET | `/me/notification-settings` | **new, later** | `{push_enabled, marketing_enabled, quiet_hours?}` — only if product wants per-category opt-out. Transactional pushes (cash approval, freeze decision, booking cancelled by gym) **cannot** be turned off. |
| PUT | `/me/notification-settings` | **new, later** | same body |

Admin dashboard (its own API, not in the app's contract):

| Method | Path | Notes |
|---|---|---|
| GET | `/admin/notifications` | `page`, `per_page`, `status=open\|handled\|all`, `type?` |
| GET | `/admin/notifications/unread-count` | per admin |
| POST | `/admin/notifications/{id}/read` | adds the admin to `read_by` |
| POST | `/admin/notifications/read-all` | |
| Broadcast | `private-admin` channel, event `.notification.created` | payload = the resource |
| Broadcast | `private-admin` channel, event `.notification.handled` | `{id, handled_by}` — other admins' views grey it out |

---

## 5. Push (FCM) — mobile

### 5.1 Message shape

Send a **notification + data** message (so Android/iOS show it when the app is
killed) with everything the app needs to route in `data` (all values strings —
FCM requires it):

```json
{
  "message": {
    "token": "<fcm token>",
    "notification": {
      "title": "وافق على المبلغ",
      "body": "باور زون أكد استلام 65 ج.م. وافق عشان تقفل الزيارة."
    },
    "data": {
      "notification_id": "41",
      "type": "cash_approval",
      "deep_link": "/trainee/bookings",
      "gym_id": "",
      "booking_id": "812"
    },
    "android": {
      "priority": "HIGH",
      "notification": { "channel_id": "godgy_actions", "tag": "booking-812" }
    },
    "apns": {
      "headers": { "apns-priority": "10", "apns-collapse-id": "booking-812" },
      "payload": { "aps": { "sound": "default", "badge": 3, "thread-id": "booking-812" } }
    }
  }
}
```

- Text in the **device's** locale (`device_tokens.locale`).
- `aps.badge` = the user's unread count after this row was written.
- `tag` / `collapse-id` = the subject, so "freeze requested" then "freeze
  confirmed" replace each other in the tray instead of stacking.
- Use the FCM HTTP v1 API (service account of Firebase project `godgy-app`,
  already used for Google sign-in). Package: `kreait/laravel-firebase` or
  `laravel-notification-channels/fcm`.

### 5.2 Delivery rules

- Queue `push`, 3 tries with backoff (10 s, 60 s, 300 s). On `UNREGISTERED`
  delete the token, don't retry.
- Send to **every** device token of the recipient.
- **Quiet hours** (proposal, 23:00–08:00 Africa/Cairo): `low` priority pushes
  wait until 08:00; `high` and `normal` go now. The in-app row is written
  immediately either way.
- **Rate limit** per user: max 1 `low` push per 6 h (offers, marketing). Never
  limit `high`.

### 5.3 Android channels (created by the app on first run)

| Channel id | Name (en / ar) | Importance | Used for priority |
|---|---|---|---|
| `godgy_actions` | Actions needed / مطلوب منك | HIGH (sound, heads-up) | `high` — approve cash, new booking at the gym, freeze request, balance empty |
| `godgy_updates` | Updates / تحديثات | DEFAULT | `normal` — confirmations, plan changes, results |
| `godgy_offers` | Offers & news / عروض وأخبار | LOW (silent) | `low` — today's offers, marketing |

---

## 6. Deep links (answers the contract's "⚠️ push deep links" decision)

`deep_link` is an **in-app GoRouter path** from this registry only. The app
ignores (opens the bell list instead of) any path not in it, and the router
guard still applies — a trainee link on an owner account goes home.

| Deep link | Opens | Used by types |
|---|---|---|
| `/trainee/home` | trainee Home | fallback, offers |
| `/trainee/bookings` | Bookings (upcoming; the Approve / Rate prompts live here) | booking, cash, rate_visit, negotiation |
| `/trainee/past-bookings` | past bookings | completed, disputed result |
| `/trainee/plan` | My plan | plan activated, freeze, renew, expiring |
| `/trainee/market` | Resale market | listing offer, sold, trial |
| `/trainee/marketing` | Marketing board | — |
| `/gym/{gymId}` | gym page | offer from a favourite gym, gym reopened |
| `/my-reviews` | my ratings | — |
| `/owner/home` | owner Home (dashboard) | fallback, gym open/closed |
| `/owner/requests` | Orders tab | new booking, membership, subscription request |
| `/owner/requests/{id}/freeze` | freeze request details | freeze requested / withdrawn |
| `/owner/requests/{id}/sale` | sale handover | resale reserved / step |
| `/owner/reception` | Reception | trainee approved / disputed the amount |
| `/owner/package` | Package (wallet) | low balance, top-up result, commission |
| `/owner/ledger` | Transactions | money movements |
| `/owner/gyms/{gymId}/review` | "Gym under review" | gym approved / rejected |
| `/owner/switches` | Gym switches | switch locked by admin |
| `/owner/offer` | Today's offers | offer expired / rejected |
| `/owner/marketing` | Marketing (my ads) | ad live / rejected / expiring |
| `/owner/ratings` | Gym ratings | new review |
| `/owner/more` | More tab | staff permissions changed |
| `/support/{id}` | a support conversation (both sides) | support replied |
| `/notifications`, `/owner/notifications` | the bell list | no specific target |

Pushed screens that take `route_args` objects (e.g. `/rate-visit`,
`/owner/reception/entry`) are **not** deep-link targets — link to the tab that
shows the prompt instead.

---

## 7. Recipients on the gym side

A gym-side notification goes to the **owner** of the gym plus every **staff**
member on that gym (`gym_ids`) — and the branch, when the fact has one — whose
`permissions[]` include the permission the event needs:

| Event family | Permission needed (contract §6.3) |
|---|---|
| bookings, entry, cash approval / dispute, membership | `confirm_entry_cash` |
| freeze, resale, subscription requests | `confirm_freeze_resale` |
| top-up result, low balance, commission, ledger | `top_up_package` |
| offers, ads, switches, open/close | `switches_ads` |
| pricing, services | `edit_prices_times` |
| gym approval, staff, account | **owner only** |

The owner always receives everything (`user.can` is true for owners), but the
owner may switch a category to "in-app only, no push" in settings (§4.2) so a
busy gym owner is not buzzed for every entry reception already handled.

---

## 8. Flutter work (mobile)

Following the app's architecture (feature → domain → data → bloc, `core/`
services, DI per feature).

1. **Packages:** `firebase_messaging`, `flutter_local_notifications` (Android
   channels + foreground display). iOS: Push Notifications + Background Modes
   (remote notifications) capabilities, APNs key uploaded to Firebase
   `godgy-app`.
2. **`core/push/PushService`** (app-lifetime singleton):
   - asks permission (iOS, Android 13+) **after** sign-in, not at splash;
   - gets the token, calls `RegisterDeviceTokenUseCase` whenever a session
     exists and on `onTokenRefresh`;
   - binds to `ITokenCache.authSessionListenable`: on session end → new
     `UnregisterDeviceTokenUseCase` (`DELETE /me/device-token`) inside
     `EndSessionUseCase`, before the token is cleared;
   - creates the three Android channels.
3. **Foreground message:** show it with `flutter_local_notifications` (FCM does
   not display in foreground), then publish a new domain event
   `PushReceived(type, data)` on `DomainEventBus`:
   - `UnreadCountBloc` listens → refetch the count;
   - blocs holding the affected data refresh themselves by `type`
     (`cash_approval` → `BookingsBloc`; `freeze_*` → `SubscriptionsBloc`;
     owner `booking_new` / `freeze_requested` → `PendingRequestsBloc`,
     `DashboardBloc`; `topup_*` / `balance_*` → `WalletBloc`). Mapping table
     lives in the notifications feature, so features don't import each other.
4. **Tap (background / terminated):** `onMessageOpenedApp` +
   `getInitialMessage` → `NotificationOpened(id)` (mark read) → if `gym_id` is
   set and differs from the selected gym, `OwnerGymSelected` first → then
   `router.go(deepLink)` if it is in the registry (§6), else
   `/notifications`. Wait for `SessionBloc` to be signed in before routing.
5. **Bell list tap:** same `DeepLinkOpener` (closes the `TODO(deep-links)` in
   `notifications_screen.dart`).
6. **Demo mode:** no FCM. Add `POST /demo/push` handling in the demo
   interceptor that appends a row to `notifications_fixtures.dart`'s list and
   fires a local notification, so design reviews can show pushes; keep
   `test/demo` green.
7. **Strings:** channel names and the permission rationale go in
   `tool/translations/notifications.json` → `python3 tool/merge_translations.py`.
   Notification text itself always comes from the server.

---

## 9. Admin dashboard work (web)

1. Bell with unread count (per admin) and a **work queue** page: Open / Handled
   tabs, filter by type, each row links to the item's screen.
2. Live: Laravel Reverb (or Pusher) on `private-admin`; Laravel Echo in the
   dashboard. New item → toast + bell count +1 + optional sound for `high`.
3. Auto-handled: when an admin approves the gym / top-up / ad, the listener of
   *that* event sets `handled_at` on the matching admin notification and
   broadcasts `.notification.handled`.
4. **SLA escalation** (scheduled job, every 15 min): items open longer than
   their SLA (gym review 24 h, top-up 4 h, dispute 24 h, manual-transfer ad
   24 h) get re-raised as `high` and, optionally, a daily e-mail digest to the
   admin team.

---

## 10. Scheduled notifications (cron)

Run by `schedule:run` (every minute) → jobs below. Each uses a `dedupe_key`
with the date so it fires once.

| Job | When | Produces (type) |
|---|---|---|
| Booking reminder | 60 min before the booked window starts | `booking_reminder` |
| Cash approval reminder | booking `cash_confirmed` for 2 h with no approval | `cash_approval_reminder` (and decide: auto-approve after 24 h?) |
| Rate prompt | 1 h after `completed`, not reviewed | `rate_visit` |
| Plan expiring | 3 days and 1 day before `ends_at` | `plan_expiring` |
| Plan expired | on `ends_at` | `plan_expired` |
| Freeze starts / ends | morning of `starts_at`, day before the freeze ends | `freeze_started`, `freeze_ending` |
| Plan activation pending | plan `pending_activation` for 3 days | `plan_activation_pending` |
| Pending gym requests | request open > 2 h (gym) | `requests_waiting` (one digest per gym) |
| Offer ending / expired | at `valid_until` | `offer_expired` |
| Ad ending | the morning of its last day | `ad_expiring` |
| Low balance check | after every debit (event, not cron) + daily 09:00 | `balance_low` |
| Admin SLA | every 15 min | escalations (§9.4) |

---

## 11. Testing

- **Laravel:** one feature test per event in `NOTIFICATION_EVENTS.md`:
  perform the action → assert the `app_notifications` rows (recipient, type,
  deep_link, both languages) and `Notification::fake()` / FCM fake was called
  once; assert the actor got nothing; replay the job → still one row.
- **Flutter:** unit-test the deep-link registry (every path parses into a
  route that exists in `Routes`), `PushReceived` → bloc refresh mapping, and
  the sign-out order (unregister token before clearing the session).
- **Architecture test:** `deep_link` values used in `notifications_fixtures.dart`
  must all be in the registry.

---

## 12. Decisions needed

1. **`id` type:** bigint table (recommended, no app change) vs Laravel's UUID
   `notifications` table (app must switch `id` to String).
2. **Deep-link registry** (§6) — confirm it, then update the demo fixtures
   (`/market` → `/trainee/market`).
3. **Admin notifications:** shared queue (recommended) or per-admin copies.
4. **Owner push opt-out** per category — yes/no, and which categories are
   mandatory.
5. **Quiet hours** and the marketing rate limit.
6. **Cash approval timeout:** reminder only, or auto-approve after N hours
   (affects contract §9.1 commission timing).
7. **Gym closed with bookings today/tomorrow** (contract §9.8 open question):
   if they are cancelled, `booking_cancelled_gym_closed` goes to each trainee.
8. Do staff get pushes at all, or in-app only? (Recommended: push for
   reception-permission staff during the gym's open hours only.)
