# GODGY API v1: backend decisions

The Laravel backend under `/api/v1` follows the Flutter contract `LARAVEL_API_CONTRACT.md`
(v1, 2026-12-04, updated 2026-12-05 for the owner Orders tab, single-service offers and the new ad fields, and 2026-12-08 for the forgot-password code flow). This file records how the backend answers the contract's
"⚠️ Decision needed" and open questions. Change the code and this file together.

## Access (§6)

| Question | Decision |
|---|---|
| A gym the account does not work on | `404 "Gym not found."` (same as the demo). `403` is kept for missing permissions and owner-only actions. |
| Trainee on `/owner/*` | `403 "This is for gym owners and their staff."` |
| Which permission covers `booking` / `subscription` requests | `confirm_freeze_resale` covers the whole pending-requests queue. |
| Wallet GETs for staff | `GET /owner/wallet` and `/owner/packages`: any staff member (the Package tab is always shown). Top-ups, ledger and export need `top_up_package`. |
| Staff limited to their branch? | No. Staff can pick any branch of their gym, as the app allows. |
| One balance for an owner with several gyms | Yes. The wallet is per owner account. |

## Gym onboarding and services

| Question | Decision |
|---|---|
| Submit replaces the service list (new ids)? | No. Sent services are matched to existing ones by template + kind, so ids that bookings, plans and offers reference stay valid. Existing services that were not sent are **paused** (`is_active = false`), never deleted. |
| Staff added with a permission list vs the role default | The form's `permissions` win when sent. When the key is absent, the gym's saved role default is used. Default reception role = `confirm_entry_cash` + `confirm_freeze_resale`. |
| Marketing ad `category` | Optional. Defaults to `other` (the app never sends it today). |
| Photo limits | Up to 12 per gym; jpeg/png/webp up to 8 MB each. |
| Can a gym name its own service? (2026-12-20) | No. Every gym service is an admin catalog row: `template` (the row's `key`) is required on `POST /owner/gyms/{gym}/services` and on each submitted service, and fixed afterwards; `name` is ignored and the catalog names the service in the reader's language. One gym offers a row once per kind (`422` on `template`). Names owners typed before are kept in `gym_services.legacy_name` for the admin only. |
| Catalog sections (2026-12-20) | `services.category` = `subscription` or `visit`. A subscription row is offered as `monthly` or `quarterly` (`kind`, default the row's); a visit row keeps its own kind. One service is added to both sections as two rows (the admin form's "also add to the other section"). `GET /owner/service-templates` returns `category`, `kinds` and `window_kinds` per row; `ServicePricing` returns `template`, `category` and `window_kinds`. |
| Windows (2026-12-20) | `peak` (وقت الحماس), `mid` (وقت المزاج), `off_peak` (وقت النشاط) and `any_time` (أي وقت). Subscriptions are priced in all four, other services in the three timed ones (`any_time` on a visit = `422` on `windows.any_time.price`). `any_time` must cost more than every other window of the service. It has times like the others (default the opening hours), may overlap the timed windows and may cross midnight. Submission needs every window of the kind (4 for plans, 3 otherwise). |
| Purchase timing (2026-12-20) | A **plan** is bought on any day: `POST /bookings` and `POST /negotiations` take `date` as optional and ignore it for a plan. The booking is dated the day of purchase. A plan skips the today/tomorrow rule, the "window already ended today" rule and the per-day capacity check, and `GET /gyms/{gym}/services/{service}/availability` needs no `date` for it (`spots_left` 999). The purchase waits for reception with no time limit (the trainee can cancel it): the daily expiry and the 60-minute reminder skip it, and the Orders tab keeps its row. Reception starts it on any later day. A **visit** is unchanged: `date` is required (`422` on `date`), today or tomorrow, one window. Reception checks the **date only**, never the time of day, and every check, booking and Orders row returns the booked `window`. |
| Daily check-in (2026-12-20) | `POST /subscriptions/{id}/check-in` (no body) is the trainee's «سجّل حضور النهارده» on a plan. It doesn't touch bookings, the entry pass or reception. Once per plan per calendar day in the gyms' time zone, held by a unique key on `subscription_check_ins (subscription_id, check_in_date)` so a double tap or a race stores one row. It answers the updated `Subscription`. Errors: `409` with `code: already_checked_in_today`, or `422` on `subscription` with `code: plan_not_active` when the plan isn't `active` (frozen, expired, pending activation, on the market). Error bodies may now carry a stable `code`. `Subscription` gains `check_in_days` (days checked in on this plan; a renewal counts its own) and `checked_in_today`. The owner sees the counter read-only: `check_in_days` in a freeze or resale request's details, and `plan_check_in_days` (null without a running plan at this gym) in reception's check. |
| Freeze and unfreeze (2026-12-20) | **Freeze starts at once**, with no gym request. `POST /subscriptions/{id}/freeze` makes the freeze `active` from `starts_at` (a past start is now), moves `ends_at` by the days and marks the one freeze used. The fee (same formula) is stored with `fee_status: owed`. **Unfreeze always goes through the gym.** `POST /subscriptions/{id}/unfreeze` on a running freeze, or one whose days are over, opens an `unfreeze` gym request carrying the fee. A second request answers `409` with `code: unfreeze_already_requested`. The trainee pays in cash and the gym confirms from Orders (`POST /owner/requests/{id}/confirm`). Confirming sets the plan back to `active`, takes frozen days not used yet back off `ends_at`, marks the fee `paid`, and debits `freeze_platform_share` % from the gym's package as a `freeze` wallet and platform transaction. Rejecting leaves the plan frozen; the trainee can ask again. A freeze that hasn't started is cancelled at once and for free (the days come back, the freeze is free again). When the days run out with no confirmation, the freeze becomes `awaiting_unfreeze` (cron, and read that way between runs): the plan's `status` is `awaiting_unfreeze`, with no check-in and no sale. `Subscription.freeze` = `{days, starts_at, ends_at, fee, fee_status, unfreeze_requested}` for the freeze holding (or planned for) the plan, else null. `pending_freeze.status` is only `confirmed` now (a planned freeze). An unfreeze request's details (`freeze`) add `frozen_until`, `ends_early` and `unused_days`, and `new_end_date` is the end date once confirmed now. Freezes from before this change were paid up front: they are `fee_status: paid`, end on their own, and can be ended early without the gym. The migration starts any freeze still waiting under the old flow, with its fee owed. |
| Selling after an unfreeze (2026-12-20) | Only an `active` plan is listed. A running freeze, a freeze waiting for its unfreeze (`awaiting_unfreeze`, or its fee still owed), or a pending `unfreeze` request answers `409`, `code: unfreeze_not_confirmed`: «لازم الجيم يأكد فك التجميد الأول». Once the gym confirms the unfreeze, the plan can be sold even though `freeze_used` is true. `can_sell` depends only on the switches. |
| Resale like a booking (2026-12-20) | No gym approval to list or reserve. An accepted offer (`POST /market/listings/{id}/negotiate`) reserves the listing and opens the buyer's **activation booking**. The booking has `kind: resale` and `listing_id`, appears in Bookings with its code / QR, and costs `price + buyer_fee`. The offer result and the buyer's `GET /market/listings/{id}` carry `purchase` = `{booking_id, code, qr_payload, price, buyer_fee, total, paid, gym_name, gym_address, lat, lng}`. Activation steps: reception checks the code (`POST /owner/reception/check` answers `kind: resale` plus `resale {listing_id, seller_name, price, buyer_fee, seller_gets, gym_share, platform_fee}`, with no add-ons); reception confirms the cash, and the platform fee is debited from the package (`402` if the balance can't cover it, ledger and platform type `sale`); the buyer approves (`POST /bookings/{id}/approve-cash`) and the plan moves to them. The seller then collects `price − seller_fee` at the gym: the seller's listing reads `status: sold` and `seller_payout_pending: true`, and the listing shows the seller `seller_fee` and `seller_gets`. The gym marks **Seller paid** with `POST /owner/requests/{id}/confirm`; before that, the same call with `code` confirms the buyer's cash, and while the buyer hasn't approved it answers `409`. Details `resale` add `flow` (`booking`/`steps`), `stage` (`awaiting_cash`/`awaiting_buyer`/`awaiting_seller_payout`), `price`, `buyer_fee`, `seller_fee`, `gym_share`, `platform_fee` and `platform_rate`; `admin_share` is the platform fee. `advance` is only for `steps`. Releases: the buyer cancelling the booking, the gym rejecting before the cash (after it: `409`), and the seller withdrawing a reserved listing each cancel the booking, and the listing goes back to the market (withdrawn: off it). Fees come from the dashboard and are snapshotted at the reservation: `buyer_fee = round(price × sale_buyer_fee_rate %)`, `seller_fee = round(price × sale_seller_fee_rate %)` (both collected in cash: the gym's share), `platform_fee = round(price × sale_platform_rate %)`, a new setting taken only from the gym's package. A gym that can't cover the platform fee can't take the reservation. `/app-configs` adds `resale_seller_fee_rate` and `resale_platform_rate`. The fee is debited at the cash confirmation, not the transfer, so a buyer dispute refunds it like any booking, and a low balance stops the activation before the buyer approves. A dispute leaves the sale `paid` for the admin to settle. A reserved listing doesn't expire; the seller can withdraw it. Sales reserved before this have no booking and finish on the old four steps, where GODGY's share was the buyer fee. |
| Renewal window (2026-12-20) | Renew is allowed only in a running plan's last `renewal_window_days` (admin setting, default 3, editable on the Commissions page), counted in gym calendar days: 0 ≤ days to `ends_at` ≤ N. It isn't allowed while the plan is frozen, waiting for its unfreeze, on the market or pending. `Subscription.can_renew` applies the rule, and the new `renew_opens_on` (date) says when the button shows. Outside the window, `POST /subscriptions/{id}/renew` answers `422` with field `subscription` and `code: renewal_window_closed`. An expired plan can't be renewed; it is booked again from the gym page. `/app-configs` adds `renewal_window_days`. The `plan_expiring` reminder (3 days before) deep-links to `/trainee/plan`. |
| Public gym reviews (2026-12-20) | Reviews are public to trainees. `GET /gyms/{gym}/reviews` adds the filters `stars` (1–5) and `with_comment`, with short author names ("Nour A.") and no owner-only fields. The new `GET /gyms/{gym}/reviews/summary` returns `{average, total, distribution: {"5"…"1"}}`, the same shape as the owner's summary. Only the stars are required to rate a gym or a trainee; tags and the comment are optional, and a blank comment is stored and returned as `null`. Photos stay as `GymDetails.photos`; gym list items (`GET /gyms`, favourites) add `photos[]` too, so a card's cover can open the viewer. |
| Admin: plans, fees, revenue (2026-12-20) | **Commissions page.** Three groups: **Freeze** (`freeze_fee_rate`, `freeze_platform_share`, and `freeze_packages`, normalized to sorted unique 1–30 values); **Resale** (`sale_buyer_fee_rate`, `sale_seller_fee_rate`, `sale_platform_rate`, and `resale_min_accept_percent`, moved from the generic page); **Renewal** (`renewal_window_days`). Percentages are checked to be 0–100, and integers where needed. These keys (`SettingService::COMMISSIONS_PAGE`) no longer show on, and are no longer saved by, the generic settings page. **Plans pages.** New read-only pages under the `bookings-index` permission (no new permission to seed): `/admin/plans/subscriptions` (gym, trainee, plan, window, dates, check-in days, and the status the trainee sees), `/admin/plans/freezes` (days, dates, fee owed or paid, unfreeze waiting, and the total owed now), and `/admin/plans/resales` (seller, buyer, price, buyer fee, seller fee, platform fee, seller paid, and the platform fees from resales). Each page filters by gym and status. **Revenue.** `freeze` and `sale` show as their own lines («رسوم التجميد», «رسوم إعادة البيع»). A migration re-labels older rows stored as `commission` that reference a freeze or a sale. |

## Reception and money (§8.4, §9)

| Question | Decision |
|---|---|
| Confirm idempotency | Idempotent per booking. A repeat of a confirmation that already went through answers `200` with the same `EntryConfirmation`, so the client's persistent retry is safe. |
| Confirm when the package cannot cover the commission | Allowed. The commission is debited at confirm time and the balance may go negative. New bookings are refused (`409 "This gym can't take new bookings right now."`) while the balance can't cover a commission. |
| Commission timing | Taken when reception confirms the cash. A trainee **dispute** refunds it to the package. Approval moves no money. |
| Ledger types | The real type is stored (`entry`, `service`, `subscription`, `freeze`, `sale`, `ad_fee`, `offer_fee`, `top_up`, `commission`). |
| QR payload | A signed `CodeGenerator` QR is decoded. Anything else is treated as the booking code. A bare booking id is never trusted. |
| What a `booking`-type pending request is | Legacy only (older reception flow). Confirming it collects the booked price in cash and takes the commission. New entries go through reception. |
| `advance` without `current_step` | The step is read and advanced under a row lock, so one call moves exactly one step. The app sends no expected step today. |

## Orders tab (§7.6, §8.3 — 2026-12-05)

| Question | Decision |
|---|---|
| Where `booking` rows come from | Every new booking opens a `booking` request. It leaves the tab when the booking is confirmed (here or at reception), cancelled, rejected or expired, or when its date has passed. |
| Booking code format | `GD-` + 6 digits (e.g. `GD-482731`), digits only so the Orders tab can type it. Not 4 digits: codes are unique across all bookings and 4 digits would run out after 10,000. The Orders tab compares only the digits; reception also accepts the digits without `GD-`. Older letter codes still work at reception. `reference` is `BK-<booking id>`, never the entry code. |
| Permission to confirm a booking with its code | `confirm_freeze_resale` (the queue) **and** `confirm_entry_cash` (it takes the cash, like reception). |
| Confirm a booking for tomorrow | Refused like reception (`409 "This booking is for <date>, not today."`). |
| May staff block? | Yes, with `confirm_freeze_resale`. `GET /owner/bookings` needs the same permission. |
| Block scope | Per gym. A blocked trainee gets `403 "This gym can't take bookings from you."` on booking and on negotiation offers. No unblock endpoint yet (the app calls none). |
| Membership requests | Stored in `gym_memberships`; confirm → `active`, reject → `rejected`; no money moves. There is **no trainee endpoint** to send one yet (contract open question), so rows only appear once one is added. `height_cm` / `weight_kg` / `place` come from the trainee's profile. |

## Today's offers and ads (§8.9, §8.10 — 2026-12-05)

| Question | Decision |
|---|---|
| Offer / ad day rates | Admin settings `offer_day_rate_{1,2,3}` (total per publish) and `marketing_ad_day_rate_{1,2,3}` (per day). `0` = not set → the flat `offer_publishing_fee` / `marketing_fee` is used. Sent as `offer_day_rates` / `marketing_ad_day_rates` in `/app-configs`. |
| Ad day rates while posting is free | `marketing_paid` off → no fee and `marketing_ad_day_rates` is sent as `{}`. |
| `day_price` with the flat fee | `round(fee ÷ duration_days)`. |
| Ad `area_name` | The advertiser's own area, else their gym's area. `seller_role` = `trainee` for a trainee account, else `owner`. |
| Offer payment (2026-12-13) | `POST /owner/gyms/{gym}/offers` takes optional `payment_method`: `package` (default — debited now, 402 if the balance is short, live at once) or a manual transfer `vodafone_cash` / `insta_pay` (`instapay` accepted) / `manual_transfer` with `transfer_reference` and / or a `receipt` image (multipart; one of them required, else 422 on `transfer_reference`). Transfer offers come back with `status: "pending"` and message "Your offers were sent…"; trainees don't see them. The admin publishes or rejects the whole request at once on the dashboard Marketing page; publishing starts the `duration_days` window from that day and sends `offer_live` to the gym plus the usual `offer` push to trainees; rejecting sends `offer_rejected` (`admin_note` is the reason). `OwnerOffer` gains `payment_method`, `admin_note` and the statuses `pending` / `rejected`. |
| Owner welcome credit (2026-12-13) | Admin setting `owner_signup_credit` (default EGP 500, Commissions page; `0` = off) is credited once to a new owner's package at sign-up (email or Google), ledger type `signup_credit`. |
| Older bundle offers | Still listed. `sum_of_prices` / `original_price` is the one service's cheapest window for new offers, the old bundle sum for older ones. |

## Trainee plans (§4.9)

| Question | Decision |
|---|---|
| Freeze request effect | Asking for a freeze does **not** extend `ends_at` (unlike the demo). The extension happens when the gym confirms the fee. |
| Ending a running freeze early | The freeze stays used and nothing is refunded. The unused frozen days are **taken back** from `ends_at`. |
| Withdrawing a pending freeze | The freeze is cancelled, the one freeze is free again, and the owner's pending request is deleted (later `GET` → `404`). |
| Freeze fee | `ceil(price ÷ duration_days × freeze_fee_rate × days)`; days 1–30. |
| Resale | The seller lists at 1 … plan price. A buyer's offer is accepted automatically at ≥ 90 % of the seller's price (admin setting). Buyer fee 5 %, seller fee 3 % (admin settings). |

## Sign-in security

| Question | Decision |
|---|---|
| Token lifetime | Sanctum tokens expire after 60 days (`SANCTUM_EXPIRATION`, minutes). The app gets `401` and must sign in again. |
| Google sign-in (`GOOGLE_SIGN_IN.md`, 2026-12-08) | The app sends a **Firebase** ID token (project `godgy-app`), verified with `kreait/firebase-tokens` using only `FIREBASE_PROJECT_ID` (default `godgy-app`), no service account; Google's public keys are cached in the app cache, so the server needs outbound HTTPS to `www.googleapis.com`. An empty project id → `403 "Google sign-in is not available right now."`; the reason a token is refused is logged as a warning. Only `sign_in_provider = google.com`; bad/expired/forged token → `422` on `id_token`. Lookup: `firebase_uid`, then email (linked only when `email_verified` is true, else `422` on `email`), else a new user with `auth_provider = google`, no password or phone. `role` is optional (default `trainee`) and used only to create an account. Name and photo are filled only when empty. Dashboard and suspended accounts → `403`. |
| Wrong OTP codes | 5 wrong codes per phone lock verification for 15 minutes, even if a new code is requested: `422` on `code`, "Too many wrong codes. Try again in :minutes minutes." |
| Forgot password (§4.1, contract update 2026-12-08) | A 6-digit code is emailed (no reset link). Code and `reset_token` are stored hashed in the cache for 15 minutes. An unknown email → `422` on `email` ("No account uses this email."), a product decision (2026-12-08) that lets anyone check whether an email has an account; the route's IP throttle (10/min) limits that. One email per address per 60 s (`resend_after: 60`); a sooner resend → `429` + `Retry-After`. 5 wrong codes per email lock it for 15 minutes. A successful reset uses up the code and token and signs out every device; the app then signs in. |
| Ledger export URL | Random file name, deleted after 24 hours: the app must download it right away. |

## Formats

- Rates are stored as percentages in settings and sent as **fractions** (`0.10`).
- Paginated lists use `{"data": {"data": [...], "current_page", "last_page", "per_page", "total"}}`; `per_page` defaults to 15 (max 50).
- Notification ids on the wire are the integer `number` column, not the internal UUID.
- "Today", booking windows and open/closed use `config('app.business_timezone')` (Africa/Cairo); timestamps are sent in UTC (`Z`).
- Messages follow `Accept-Language` (`ar` / `en`). Arabic strings are in `lang/ar.json`, `lang/ar/*.php`.

## Notifications (2026-12-12)

Built to `docs/NOTIFICATIONS_SYSTEM.md` and `docs/NOTIFICATION_EVENTS.md` (the app team's proposal). Where the backend chose:

- **id type (§12.1):** Laravel's `notifications` table stays; the wire `id` is its numeric `number` (no app change). New columns: `audience`, `gym_id`, `priority`, `dedupe_key` (unique), `pushed_at`. Both languages are stored; the API picks one from `Accept-Language`.
- **One entry point:** `App\Services\Notifier` (`users`, `gym`, `wallet`, `admins`, `handled`) is called from the services instead of a Laravel event + listener per fact. The guarantees are the same: rows are written by a job dispatched after commit; the signed-in actor is skipped unless the key is a receipt; the dedupe key is `key:Subject:id:recipient[:suffix]`.
- **Catalogue:** `config/notifications.php` (type, priority, deep link, staff permission, push or bell only); texts in `lang/{ar,en}/notify.php`. A wire `type` may have several keys when the text differs per recipient (e.g. `resale_completed` for buyer, seller and the gym ledger).
- **Deep links (§12.2):** the §6 registry, confirmed. Old rows without a stored `deep_link` are mapped onto it (`/trainee/plans` → `/trainee/plan`, `/marketing` → `/owner/marketing`).
- **Admin notifications (§12.3):** the shared queue (`admin_notifications`, one row per fact, per-admin `read_by`, shared `handled_at`). Dashboard page `/admin/notifications` (Open / Handled / All, filter by type, "Mark handled"); auto-handled on gym review, top-up review, ad review and closing an ad's last report. Live updates are broadcast on `private-admin` (`.notification.created`, `.notification.handled`); `BROADCAST_CONNECTION` must point at Reverb / Pusher for them to reach the browser (it is `log` today). SLA: re-raised as `high` once past `due_at`; daily 08:00 e-mail digest to admins with an e-mail.
- **Push (§5):** FCM HTTP v1 through `kreait/firebase-php` (already installed), to every row of `device_tokens`, in each phone's language. `low` pushes wait for 08:00 inside quiet hours 23:00–08:00 and are limited to one per user per 6 h (§12.5, proposal values kept). Unregistered tokens are deleted. Existing `users.fcm_token` values were copied into `device_tokens`; the column is no longer read.
- **`DELETE /me/device-token`** added. Revoking a Sanctum token (logout, staff removed, account deleted) drops its phones by foreign key.
- **Owner opt-out per category (§12.4), notification settings endpoints:** not built yet.
- **Cash approval timeout (§12.6):** reminders only (after 2 h, then once at 20:00); no auto-approve.
- **Gym closed with bookings (§12.7):** bookings are not cancelled (unchanged behaviour), so `booking_cancelled_gym_closed` is not sent; plan holders get `plan_frozen_gym_closed`.
- **Staff pushes (§12.8):** staff get pushes like the owner, filtered by permission and branch. No open-hours filter yet.
- **Disputes:** the commission is already refunded at dispute time (existing rule), so the admin item says so. `dispute_resolved` needs the admin dispute endpoint and is not sent.
- **Not sent because the trigger does not exist yet:** `membership_requested` (no trainee endpoint), `switch_locked` / `switch_unlocked` (no per-gym admin lock), `gym_edited`, `offer_rejected`, `booking_missed`.
- **Blocking:** the trainee gets a neutral `booking_cancelled` for each booking that was dropped, never "you were blocked".
- **Schedule:** `app:notification-reminders` every 15 min / 08:00 / 23:00 Cairo, `app:prune-notifications` nightly (90 / 180 days, handled admin items 90, phones unseen 60 days). The 3-day "subscription ending" reminder moved from `app:expire-operations` to `plan_expiring` (3 days and 1 day).

## Still open (not decided by the backend)

- Google sign-in "new account" answer (§4.1): not sent; a first sign-in creates the account with the request's `role`.
- Account deletion side effects for gyms, staff, balance and active plans (§8.13). The existing `AccountService` behaviour is unchanged.
- How a bundle offer maps onto one booking (`offer_id` on `POST /bookings`, §4.6). New offers have one service, so `offer_id` books that service at the offer price.
- Unblocking trainees and the trainee side of membership requests (§8.3).
