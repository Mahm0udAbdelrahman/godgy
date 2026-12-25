# GODGY Notifications — Where to notify (events catalogue)

> **Status:** proposal, 2026-12-12. Every trigger below is a state change that
> already exists in [`LARAVEL_API_CONTRACT.md`](../backend/LARAVEL_API_CONTRACT.md)
> (section numbers in brackets) or a scheduled job from
> [`NOTIFICATIONS_SYSTEM.md`](NOTIFICATIONS_SYSTEM.md) §10. How notifications
> are stored, pushed and opened is in that file.
> **Audience:** product, Laravel, Flutter and admin-dashboard teams.

## How to read the tables

- **`type`** — the wire value of `notification.type`. Values the demo already
  emits are kept: `cash_approval`, `offer`, `booking_confirmed`,
  `booking_cancelled`, `freeze_confirmed`, `negotiation`, `market`, `rate_visit`.
- **To** — 🧍 **Trainee** · 🏋️ **Gym** (owner + staff with the permission in
  brackets, see System §7) · 🛡️ **Admin** (dashboard queue).
- **Ch.** — **P** push (mobile) · **I** in-app bell · **A** admin dashboard live
  + queue · **E** e-mail (admin digest only). Every P is also I.
- **Prio** — 🔴 `high` (someone must act / money or access changed) ·
  🟡 `normal` (result of something they did) · ⚪ `low` (info, marketing).
- Titles are given in English / Egyptian Arabic; bodies are English examples
  with the **server-computed** figures the body must quote.
- The **actor never gets a push about their own action** — the screen already
  told them (System §2 rule 3). Where a row says "I only" it is a receipt in the
  bell, no push.

---

## 0. Who hears about what — overview

| Flow | 🧍 Trainee | 🏋️ Gym (owner/staff) | 🛡️ Admin |
|---|---|---|---|
| Booking | cancelled by gym, reminder | new booking, trainee cancelled | — |
| Entry & cash | approve the amount, reminder, rate the visit | trainee approved / disputed | dispute to rule on |
| Negotiation | accepted → booked (I only) | negotiated booking arrives as a new booking | — |
| Plan (subscription) | activated, rejected, expiring, expired | new plan / renew request | — |
| Membership | accepted, declined | new membership request | — |
| **Freeze** | confirmed, rejected, starts, ending | **freeze request**, withdrawn, ended early | — |
| **Resale (sell)** | reserved, trial used, buyer paid, sold / bought, cancelled, withdrawn | sale to hand over, trial visit | cancelled after cash moved |
| Gym open / close | plan frozen free, bookings cancelled, gym reopened | — | gym closed (info) |
| Gym approval | — | approved, rejected | **gym waiting for review** |
| Package & money | — | **top-up approved / rejected, balance low / empty**, daily summary | **top-up to verify**, balance empty |
| Offers & ads | today's offers (opted-in) | offer expired, **ad live / rejected**, ad expiring | **ad to review / transfer to verify**, ad reported |
| Reviews | — | new review | very low rating (optional) |
| Staff & account | — | permissions changed, removed | owner deleted account with balance |

---

## 1. Bookings  [§4.8, §8.3, §9.4]

| `type` | Trigger | To | Ch. | Prio | Title (en / ar) | Body (en) | Deep link |
|---|---|---|---|---|---|---|---|
| `booking_new` | `POST /bookings` succeeds, or a negotiation is accepted (§4.7) | 🏋️ (`confirm_entry_cash`), branch of the booking | P | 🟡 | New booking / حجز جديد | Ahmed M. booked **Day pass · Peak (18:00–22:00)** today — EGP 65. *(negotiated: "at a negotiated EGP 55")* | `/owner/requests` |
| `booking_confirmed` | the trainee's own booking created | 🧍 | I only | ⚪ | Booking confirmed / الحجز اتأكد | Iron House · Day pass · today 18:00–22:00. Show your code **GD-4827** at reception. | `/trainee/bookings` |
| `booking_cancelled_by_trainee` | `POST /bookings/{id}/cancel` | 🏋️ (`confirm_entry_cash`) | P | 🟡 | Booking cancelled / حجز اتلغى | Ahmed M. cancelled today's Day pass (Peak). The spot is free again. | `/owner/requests` |
| `booking_cancelled` | gym `reject` on a booking request (§8.3 "trainee notified") | 🧍 | P | 🔴 | The gym cancelled your booking / الجيم لغى حجزك | Iron House cancelled your Day pass for today. You paid nothing. *(+ reason if given)* | `/trainee/bookings` |
| `booking_cancelled_gym_closed` | gym closes with bookings today/tomorrow — **only if** the §9.8 open question is decided as "cancel them" | 🧍 | P | 🔴 | Iron House closed today / الجيم قفل النهارده | Iron House closed temporarily, so your booking for today was cancelled. | `/trainee/bookings` |
| `booking_reminder` | cron: 60 min before the window starts, status `booked` | 🧍 | P | 🟡 | Your workout is soon / حجزك قرب | Iron House at 18:00. Your entry code: **GD-4827**. | `/trainee/bookings` |
| `booking_missed` *(later)* | cron: window ended, still `booked` (no-show) | 🧍 | I only | ⚪ | You missed your booking / فاتك الحجز | Your Day pass at Iron House ended without check-in. | `/trainee/past-bookings` |

> Block (`POST /owner/trainees/{id}/block`, §8.3) cancels the trainee's bookings
> at that gym. ⚠️ Product must decide what the trainee is told (§11 "blocking").
> Recommended: a neutral `booking_cancelled` ("Iron House cancelled your
> booking") — never "you were blocked".

---

## 2. Entry and cash approval  [§8.4, §9.1]

This is the most important pair in the app: the visit is not closed until the
trainee approves the amount.

| `type` | Trigger | To | Ch. | Prio | Title (en / ar) | Body (en) | Deep link |
|---|---|---|---|---|---|---|---|
| `cash_approval` | reception `POST /owner/reception/{id}/confirm`, or booking `confirm` with code (§8.3) → `cash_confirmed` | 🧍 | P | 🔴 | Approve the amount / وافق على المبلغ | Power Zone confirmed receiving **EGP 65**. Approve it to close the visit. | `/trainee/bookings` |
| `cash_approval_reminder` | cron: `cash_confirmed` for 2 h, then once more at 20:00 | 🧍 | P | 🔴 | Still waiting for your OK / لسه مستنيين موافقتك | Approve the EGP 65 you paid at Power Zone — or tell us if it's wrong. | `/trainee/bookings` |
| `cash_approved` | `POST /bookings/{id}/approve-cash` → `completed` | 🏋️ (`confirm_entry_cash`) | I only *(push optional — reception is polling `…/operation`)* | ⚪ | Amount approved / المتدرب وافق | Ahmed M. approved EGP 65 — operation closed. | `/owner/reception` |
| `cash_disputed` | `POST /bookings/{id}/dispute` → `disputed` | 🏋️ (`confirm_entry_cash`) | P | 🔴 | Amount disputed / المتدرب اعترض على المبلغ | Ahmed M. disputed the EGP 65 for today's visit. *(reason)* The GODGY team will contact you. | `/owner/reception` |
| `cash_disputed` | same | 🛡️ | A + E digest | 🔴 | Dispute to review / نزاع محتاج مراجعة | Booking #812 at Power Zone — EGP 65, commission EGP 7 already taken. Reason: "…". | admin `/disputes/{bookingId}` |
| `dispute_resolved` | admin settles a dispute (amount paid, or nothing paid) | 🧍 + 🏋️ | P | 🟡 | Dispute closed / النزاع اتقفل | We reviewed booking #812: *(outcome; refund of commission if any)*. | `/trainee/past-bookings` · `/owner/ledger` |
| `rate_visit` | cron: 1 h after `completed`, not reviewed | 🧍 | P | ⚪ | How was Power Zone? / قيّم زيارتك | Rate today's visit — it takes 10 seconds and only the gym sees it. | `/trainee/bookings` |

> Ties to decision §9.1 (commission timing). If commission is debited at confirm,
> `cash_disputed` to the admin must say how much was taken, so the admin can
> reverse it.

---

## 3. Negotiation  [§4.7]

The answer is synchronous (200 `accepted` / `declined`), so the trainee sees it
on screen.

| `type` | Trigger | To | Ch. | Prio | Title (en / ar) | Body (en) | Deep link |
|---|---|---|---|---|---|---|---|
| `negotiation` | offer `accepted` → booking created | 🧍 | I only | ⚪ | Offer accepted / عرضك اتقبل | Iron House accepted EGP 55 for Day pass · Off-peak today. You're booked. | `/trainee/bookings` |
| — | offer `declined` | — | none | — | — | No notification (on screen; also never reveal the hidden minimum). | — |
| `booking_new` | (accepted) | 🏋️ | P | 🟡 | see §1 | the body says "negotiated" | `/owner/requests` |

---

## 4. Plans (subscriptions), renew and membership  [§4.9, §8.3, §9.4]

| `type` | Trigger | To | Ch. | Prio | Title (en / ar) | Body (en) | Deep link |
|---|---|---|---|---|---|---|---|
| `subscription_requested` | trainee buys or `POST /subscriptions/{id}/renew` → pending request `subscription` | 🏋️ (`confirm_freeze_resale`) | P | 🔴 | New plan request / طلب اشتراك جديد | Ahmed M. wants **Monthly** (EGP 750) — collect the cash and confirm to start it. *(renew: "renew Monthly")* | `/owner/requests` |
| `plan_activated` | gym `confirm` on a `subscription` request → plan `active` (§5 rule 9) | 🧍 | P | 🟡 | Your plan is active / اشتراكك اتفعّل | Monthly at Iron House runs from today to **11 Jan 2027**. | `/trainee/plan` |
| `subscription_rejected` | gym `reject` on a `subscription` request | 🧍 | P | 🔴 | Plan request declined / طلب الاشتراك اترفض | Iron House declined your Monthly request. *(reason)* No money was taken. | `/trainee/plan` |
| `plan_activation_pending` | cron: `pending_activation` for 3 days | 🧍 | P | 🟡 | Start your plan at the gym / فعّل اشتراكك في الجيم | Your Monthly at Iron House starts when reception confirms your payment. | `/trainee/plan` |
| `plan_expiring` | cron: 3 days and 1 day before `ends_at` (only if `can_renew`) | 🧍 | P | 🟡 | Your plan ends soon / اشتراكك قرب يخلص | Monthly at Iron House ends on **Sat 14 Dec**. Renew it in one tap. | `/trainee/plan` |
| `plan_expired` | cron: on `ends_at` | 🧍 | P | ⚪ | Your plan ended / اشتراكك خلص | Your Monthly at Iron House has ended. Renew or book a day pass. | `/trainee/plan` |
| `plans_expiring_digest` *(optional)* | cron: Sunday 09:00 | 🏋️ (owner) | I only | ⚪ | Plans ending this week / اشتراكات بتخلص الأسبوع ده | 6 plans end this week — 2 already asked to renew. | `/owner/home` |
| `membership_requested` | membership request created ⚠️ (no trainee endpoint yet, §11) | 🏋️ (`confirm_entry_cash`) | P | 🟡 | Membership request / طلب عضوية جديد | Youssef A. asked to become a member. | `/owner/requests` |
| `membership_accepted` | gym `confirm` on `membership` | 🧍 | P | 🟡 | You're a member / بقيت عضو | Iron House accepted you as a member. | `/gym/{gymId}` |
| `membership_declined` | gym `reject` on `membership` | 🧍 | P | 🟡 | Membership declined / طلب العضوية اترفض | Iron House declined your membership request. | `/gym/{gymId}` |

---

## 5. Freeze  [§4.9, §9.2, §9.8]

> Client change request 2026-12, step 4: a freeze starts at once and unfreezing goes through the gym. `freeze_requested`, `freeze_withdrawn`, `freeze_confirmed` and `freeze_rejected` are legacy (old-flow rows only); the new events are below the table's first rows.

| `type` | Trigger | To | Ch. | Prio | Title (en / ar) | Body (en) | Deep link |
|---|---|---|---|---|---|---|---|
| `freeze_started` | `POST /subscriptions/{id}/freeze` starting now (a planned one: the morning cron of `starts_at`) | 🧍 | P | ⚪ | Your freeze started / التجميد بدأ | Monthly at Iron House is frozen until **21 Dec**. | `/trainee/plan` |
| `unfreeze_requested` | `POST …/unfreeze` on a running freeze, or one whose days are over → pending request `unfreeze` | 🏋️ (`confirm_freeze_resale`) | P | 🔴 | Unfreeze request / طلب فك تجميد | Ahmed M. wants to unfreeze **Monthly** — collect **EGP 53** in cash and confirm. | `/owner/requests/{id}/unfreeze` |
| `unfreeze_confirmed` | gym `confirm` on `unfreeze` | 🧍 | P | 🟡 | Plan unfrozen / التجميد اتفك | Iron House confirmed your unfreeze — your plan runs until **18 Jan**. | `/trainee/plan` |
| `freeze_fee_recorded` *(money)* | same — `freeze_platform_share` debited (ledger `freeze`) | 🏋️ (`top_up_package`) | I only | ⚪ | Freeze fee recorded / رسوم تجميد | EGP 53 received — EGP 16 taken from your package. | `/owner/ledger` |
| `unfreeze_rejected` | gym `reject` on `unfreeze` (the plan stays frozen) | 🧍 | P | 🔴 | Unfreeze declined / فك التجميد اترفض | Iron House declined the unfreeze. *(reason)* Your plan is still frozen. | `/trainee/plan` |
| `freeze_awaiting_unfreeze` | cron 00:10: the frozen days ran out, fee owed | 🧍 | P | 🔴 | Freeze over / التجميد خلص | Your frozen days are over — pay **EGP 53** at Iron House to run your plan again. | `/trainee/plan` |
| `freeze_requested` | `POST /subscriptions/{id}/freeze` → pending request `freeze` | 🏋️ (`confirm_freeze_resale`) | P | 🔴 | Freeze request / طلب تجميد | Ahmed M. wants to freeze **Monthly** for **7 days** from Sat 14 Dec. Fee **EGP 53** in cash. | `/owner/requests/{id}/freeze` |
| `freeze_withdrawn` | `POST …/unfreeze` on a **pending** freeze (request deleted) | 🏋️ (`confirm_freeze_resale`) | P | 🟡 | Freeze withdrawn / طلب التجميد اتسحب | Ahmed M. withdrew his freeze request — nothing to do. | `/owner/requests` |
| `freeze_confirmed` | gym `confirm` on `freeze` | 🧍 | P | 🟡 | Freeze confirmed / التجميد اتأكد | Iron House confirmed your 7-day freeze from Sat 14 Dec. Your plan now ends **18 Jan**. | `/trainee/plan` |
| `freeze_confirmed` *(money)* | same — admin share debited (ledger `freeze`) | 🏋️ (`top_up_package`) | I only | ⚪ | Freeze fee recorded / رسوم تجميد | EGP 53 received — EGP 16 taken from your package. | `/owner/ledger` |
| `freeze_rejected` | gym `reject` on `freeze` (§9.2 "the trainee is told") | 🧍 | P | 🔴 | Freeze declined / طلب التجميد اترفض | Iron House declined your freeze. *(reason)* Your freeze is still available. | `/trainee/plan` |
| `freeze_started` | cron: morning of `starts_at` | 🧍 | P | ⚪ | Your freeze started / التجميد بدأ | Monthly at Iron House is frozen until Fri 20 Dec. | `/trainee/plan` |
| `freeze_ending` | cron: day before an owed freeze ends | 🧍 | P | 🟡 | Freeze ends tomorrow / التجميد بيخلص بكرة | Your freeze ends tomorrow — pay **EGP 53** at the gym to unfreeze your plan. | `/trainee/plan` |
| `freeze_ended_early` | `POST …/unfreeze` on a **running** freeze | 🏋️ (`confirm_freeze_resale`) | I only | ⚪ | Freeze ended early / متدرب فك التجميد | Ahmed M. ended his freeze early — his plan is active again. | `/owner/home` |
| `plan_frozen_gym_closed` | `PATCH /owner/gyms/{gym}/status {is_open:false}` — every `active` plan at the gym freezes free (§9.8) | 🧍 (each plan holder) | P | 🔴 | Iron House closed temporarily / الجيم قفل مؤقتًا | Your plan is frozen **for free** while the gym is closed — this doesn't use your one freeze. | `/trainee/plan` |
| `gym_reopened` | status `is_open:true` | 🧍 (plans frozen by the closure) | P | 🟡 | Iron House is open again / الجيم فتح تاني | Your plan runs again and now ends **3 days later**, on 17 Jan. | `/trainee/plan` |
| `gym_reopened` *(optional)* | same | 🧍 (users who favourited the gym) | P | ⚪ | Iron House is open again | Book your next visit. | `/gym/{gymId}` |

---

## 6. Resale — selling a plan  [§4.10, §9.3]

The listing → offer → 4-step handover at the gym (`buyer_visited` →
`buyer_paid` → `seller_paid` → `transferred`). No gym approval, but reception
walks every step, so the gym and **both** trainees need to hear.

| `type` | Trigger | To | Ch. | Prio | Title (en / ar) | Body (en) | Deep link |
|---|---|---|---|---|---|---|---|
| `market` | `POST /subscriptions/{id}/sell` → listing `active` | 🧍 seller | I only | ⚪ | Your plan is on the market / اشتراكك اتعرض للبيع | Monthly at Iron House listed for EGP 392. We'll tell you when a buyer reserves it. | `/trainee/market` |
| `resale_listed` | same | 🏋️ (`confirm_freeze_resale`) | I only | ⚪ | Plan listed for sale / اشتراك اتعرض للبيع | Ahmed M. listed his Monthly (ends 11 Jan) for EGP 392. | `/owner/requests` |
| `listing_trial_used` | `POST /market/listings/{id}/trial` | 🧍 seller | P | ⚪ | Someone is trying your gym / حد بيجرب الجيم | A buyer took a trial visit at Iron House for your listed plan. | `/trainee/market` |
| `resale_trial` | same (trial pass created) | 🏋️ (`confirm_entry_cash`) | P | 🟡 | Trial visit / زيارة تجربة | A buyer of Ahmed M.'s plan has a free trial visit — let them in with code **GD-5110**. | `/owner/reception` |
| `listing_reserved` | `POST /market/listings/{id}/negotiate` → `accepted`, listing `reserved` | 🧍 seller | P | 🔴 | A buyer reserved your plan / حد حجز اشتراكك | Sara K. offered **EGP 392**. Meet at Iron House — you get **EGP 380** after fees. | `/trainee/market` |
| `listing_reserved` | same — the buyer's activation booking opens | 🧍 buyer | I only | ⚪ | Plan reserved for you / الاشتراك اتحجزلك | Go to Iron House and pay **EGP 412** in cash to take over the plan. Your code: 482913. (ar: «يرجى التوجه لـ … ودفع الاشتراك») | `/trainee/bookings` |
| `resale_activated` *(type `resale_completed`)* | the buyer approves the cash on the activation booking — the plan moves | 🧍 buyer | P | 🟡 | The plan is yours / الاشتراك بقى بتاعك | Monthly at Iron House is now yours, until 18 Jan. | `/trainee/plan` |
| `resale_seller_payout` *(type `resale_buyer_paid`)* | same | 🧍 seller | P | 🔴 | Your plan was sold / اشتراكك اتباع | Collect **EGP 380** from Iron House. (ar: «استلم … ج.م من الجيم») | `/trainee/market` |
| `resale_payout_confirm` | gym `confirm` → money handed to the seller | 🧍 seller | P | 🔴 | Did you get your money? / استلمت فلوسك؟ | Iron House says it handed you EGP 380. Confirm, or tell us you didn't get it. Repeated daily until answered. | `/trainee/market` |
| `resale_payout_received` | seller `POST /market/listings/{id}/payout/confirm` | 🏋️ (`confirm_freeze_resale`) | P | 🟡 | The seller confirmed / البائع أكد الاستلام | Ahmed M. confirmed they got EGP 380. The sale is closed. | `/owner/payouts` |
| `resale_payout_disputed` | seller `POST …/payout/report` (also before the gym marked it paid) | 🏋️ (`confirm_freeze_resale`) + 🛡️ (24 h) | P / A | 🔴 | The seller says they weren't paid / البائع بيقول ما استلمش | Ahmed M. says they didn't get the EGP 380. | `/owner/payouts` |
| `resale_payout_late` | 3 days without the seller's answer, or without the gym paying | 🛡️ (48 h) | A | 🟡 | Seller payout still open / مستحق بائع لسه مفتوح | Sale #77 at Iron House, EGP 380 for Ahmed M. | admin resales |
| `resale_payout_settled` | admin settles it as paid or not paid | 🧍 seller + 🏋️ (`confirm_freeze_resale`) | P | 🔴 | Your sale is closed, or Collect your money | Paid: closed. Not paid: the gym must hand it over and mark it again. | `/trainee/market`, `/owner/payouts` |
| `resale_reserved` | same → `resale` pending request at `buyer_visited` | 🏋️ (`confirm_freeze_resale`) | P | 🔴 | Plan sale to hand over / بيع اشتراك جديد | Sara K. is buying Ahmed M.'s Monthly — EGP 412 from the buyer, EGP 380 to the seller. | `/owner/requests/{id}/sale` |
| `resale_buyer_paid` | `advance` past `buyer_paid` | 🧍 seller | P | 🔴 | The buyer paid / المشتري دفع | The buyer paid at Iron House. Pick up your **EGP 380** at reception. | `/trainee/market` |
| `resale_completed` | last `advance` → `transferred`, plan moved | 🧍 buyer | P | 🟡 | The plan is yours / الاشتراك بقى بتاعك | Monthly at Iron House is now yours, until 11 Jan. | `/trainee/plan` |
| `resale_completed` | same | 🧍 seller | P | 🟡 | Sale complete / البيع خلص | Your Monthly at Iron House was sold for EGP 392. | `/trainee/market` |
| `resale_completed` *(money)* | same — admin share debited (ledger `sale`) | 🏋️ (`top_up_package`) | I only | ⚪ | Sale recorded / عملية بيع | Sale complete — EGP 20 taken from your package. | `/owner/ledger` |
| `resale_cancelled` | gym `reject` on the `resale` request (any step) | 🧍 buyer + seller | P | 🔴 | Sale cancelled / البيع اتلغى | The sale of Monthly at Iron House was cancelled at the gym. *(seller: "Your plan is back on the market" / back to active)* | `/trainee/market` |
| `resale_cancelled` | same, **after** `buyer_paid` (cash already moved) | 🛡️ | A | 🔴 | Sale cancelled after payment / بيع اتلغى بعد الدفع | Request #77 at Iron House cancelled at step `seller_paid` — check the buyer was refunded. | admin `/resales/{requestId}` |
| `listing_withdrawn` | seller `DELETE /market/listings/{id}` while `reserved` | 🧍 buyer + 🏋️ | P | 🔴 | Seller withdrew the plan / البائع سحب الإعلان | The seller withdrew the Monthly at Iron House. Don't pay for it at the gym. | `/trainee/market` · `/owner/requests` |

> ⚠️ Depends on §9.3 decisions (seller 3 % fee, cancelling mid-way). The
> amounts in the bodies must be the server's figures.

---

## 7. Gym approval, open/close and switches  [§8.1, §8.6, §9.6, §9.8]

| `type` | Trigger | To | Ch. | Prio | Title (en / ar) | Body (en) | Deep link |
|---|---|---|---|---|---|---|---|
| `gym_submitted` | `POST /owner/gyms/{id}/submit` (draft → `pending_review`) | 🛡️ | A + E | 🔴 | Gym waiting for review / جيم مستني المراجعة | **Iron House** (Nasr City) by Karim S. — 6 services, 8 photos. SLA 24 h. | admin `/gyms/{id}/review` |
| `gym_resubmitted` | submit after `rejected` | 🛡️ | A | 🔴 | Gym re-submitted / جيم اتبعت تاني | Iron House was edited after your rejection ("…") and is back for review. | admin `/gyms/{id}/review` |
| `gym_approved` | admin approves | 🏋️ (owner) | P | 🔴 | Your gym is live 🎉 / جيمك اتقبل 🎉 | Iron House is approved — trainees can find and book it now. | `/owner/home` |
| `gym_rejected` | admin rejects with `rejection_reason` | 🏋️ (owner) | P | 🔴 | Your gym needs changes / جيمك محتاج تعديلات | "Photos of the changing rooms are missing." Fix it and submit again. | `/owner/gyms/{gymId}/review` |
| `gym_edited` *(if edits of a live gym are reviewed — open question §9.6)* | `PUT /owner/gyms/{id}` on `approved` | 🛡️ | A | ⚪ | Live gym edited / جيم شغال اتعدّل | Iron House changed its address and photos. | admin `/gyms/{id}` |
| `gym_closed` | `PATCH …/status {is_open:false}` | 🛡️ | A | ⚪ | Gym closed / جيم قفل | Iron House closed — 42 plans frozen, 7 bookings today/tomorrow. | admin `/gyms/{id}` |
| `gym_status_changed` | the same switch flipped by **another** staff member | 🏋️ (owner) | P | 🟡 | Iron House is now closed / الجيم اتقفل | Mona A. closed the gym at 14:05. | `/owner/home` |
| `switch_locked` / `switch_unlocked` | admin sets / clears `admin_locked` on a switch | 🏋️ (`switches_ads`) | P | 🟡 | Setting locked by GODGY / الإدارة قفلت إعداد | "Plan resale" was locked by the GODGY team. | `/owner/switches` |
| `gym_suspended` *(admin feature, later)* | admin suspends a gym | 🏋️ (owner) | P | 🔴 | Your gym is paused / جيمك اتوقف | *(reason)* — contact support. | `/owner/home` |

---

## 8. Package, top-ups and money (owner ↔ admin)  [§8.8, §9.5, §9.7]

| `type` | Trigger | To | Ch. | Prio | Title (en / ar) | Body (en) | Deep link |
|---|---|---|---|---|---|---|---|
| `topup_requested` | `POST /owner/top-ups` → `pending` | 🛡️ | A + E | 🔴 | Top-up to verify / طلب شحن رصيد | Iron House — **Gold package EGP 2,000** by Vodafone Cash, ref 88421. Receipt attached. SLA 4 h. | admin `/top-ups/{id}` |
| `topup_approved` | admin approves (balance credited, ledger `top_up`) | 🏋️ (`top_up_package`) | P | 🔴 | Balance topped up / الرصيد اتشحن | **EGP 2,000** added. Your balance is now **EGP 2,340**. | `/owner/package` |
| `topup_rejected` | admin rejects | 🏋️ (`top_up_package`) | P | 🔴 | Top-up declined / طلب الشحن اترفض | We couldn't find transfer ref 88421. *(reason)* Send a new request. | `/owner/package` |
| `balance_low` | any debit takes the balance **below** `low_balance_threshold` (once per crossing; re-armed after a top-up above it) + daily 09:00 while still low | 🏋️ (`top_up_package`) | P | 🔴 | Low balance / رصيدك قرب يخلص | **EGP 340** left (under EGP 500). Top up to keep taking bookings. | `/owner/package` |
| `balance_low` | same | 🛡️ | A | ⚪ | Gym on low balance / جيم رصيده قليل | Iron House: EGP 340. | admin `/gyms/{id}/wallet` |
| `balance_empty` | balance reaches the stop rule (⚠️ §9.5: `< threshold` or `≤ 0`) — **new bookings stop** | 🏋️ (owner + `top_up_package`) | P | 🔴 | Bookings stopped / الحجوزات وقفت | Your balance is **EGP 0** — trainees can't book Iron House until you top up. | `/owner/package` |
| `balance_empty` | same | 🛡️ | A | 🟡 | Gym can't take bookings / جيم وقف الحجز | Iron House ran out of balance at 13:20. | admin `/gyms/{id}/wallet` |
| `daily_summary` | cron 23:00, if the gym had operations | 🏋️ (owner) | P | ⚪ | Today at Iron House / ملخص النهارده | 14 entries · EGP 1,560 cash · EGP 156 commission · balance EGP 1,204. | `/owner/ledger` |
| `requests_waiting` | cron: requests open > 2 h (one digest per gym) | 🏋️ (by request type's permission) | P | 🟡 | Requests waiting / طلبات مستنياك | 2 freeze requests and 1 plan sale are waiting for you. | `/owner/requests` |

Per-operation commission (§9.1, §9.4), offer fees and ad fees are **not**
pushed one by one — they are in the ledger, the daily summary, and the
`balance_low` alert. The owner/staff who paid an offer or ad fee sees it on
screen.

---

## 9. Today's offers and marketing ads  [§4.6, §8.9, §8.10, §9.7]

| `type` | Trigger | To | Ch. | Prio | Title (en / ar) | Body (en) | Deep link |
|---|---|---|---|---|---|---|---|
| `offer` | `POST /owner/gyms/{gym}/offers` → offers `live` | 🧍 who **favourited** the gym or visited it in the last 60 days, inside `reach` (area / governorate) — rate-limited (System §5.2) | P | ⚪ | Today's offer at Iron House / عروض النهارده | Day pass **EGP 45** instead of 65 — today only. | `/gym/{gymId}` |
| `offer` | same | 🧍 everyone else in `reach` | none (Home "Today's offers" card) | — | — | — | — |
| `offer_expired` | cron at `valid_until` | 🏋️ (`switches_ads`) | I only | ⚪ | Your offer ended / العرض خلص | Today's offers ended — 9 bookings came from them. | `/owner/offer` |
| `offer_rejected` *(only if offers get admin review — open question §9.7)* | admin rejects | 🏋️ (`switches_ads`) | P | 🔴 | Offer rejected / العرض اترفض | *(reason)* — EGP 25 fee returned to your package. | `/owner/offer` |
| `ad_submitted` | `POST /marketing/ads` → `pending` | 🛡️ | A | 🔴 if `manual_transfer`, else 🟡 | Ad to review / إعلان مستني المراجعة | "Adjustable dumbbells 2–24 kg" by Iron House — 3 days, EGP 270 *(manual transfer ref 5521 — verify)*. | admin `/ads/{id}` |
| `ad_live` | admin sets `live` | 🏋️ (`switches_ads`) — the author | P | 🟡 | Your ad is live / إعلانك نزل | "Adjustable dumbbells" is live for 3 days, until 15 Dec. | `/owner/marketing` |
| `ad_rejected` | admin sets `rejected` | 🏋️ — the author | P | 🔴 | Your ad was rejected / إعلانك اترفض | *(reason)* *(package-paid: "EGP 270 returned to your package" — open question §9.7)* | `/owner/marketing` |
| `ad_expiring` | cron: morning of the last day | 🏋️ — the author | I only | ⚪ | Your ad ends today / إعلانك بيخلص النهارده | "Adjustable dumbbells" stops showing tonight. | `/owner/marketing` |
| `ad_reported` | `POST /marketing/ads/{id}/report` | 🛡️ | A | 🟡 (🔴 at 3+ reports) | Ad reported / إعلان عليه بلاغ | "Adjustable dumbbells" reported: "fake price". 3 reports so far. | admin `/ads/{id}` |

> If trainee ad posting ships (`/trainee/marketing/new` exists in `Routes`),
> `ad_live` / `ad_rejected` / `ad_expiring` go to the trainee author with
> deep link `/trainee/marketing`.

---

## 10. Reviews and ratings  [§4.8 review, §8.4 rating, §8.11]

| `type` | Trigger | To | Ch. | Prio | Title (en / ar) | Body (en) | Deep link |
|---|---|---|---|---|---|---|---|
| `review_received` | `POST /bookings/{id}/review` | 🏋️ (owner) | P (I only for 4–5★ if owner opts out) | ⚪ (🟡 for 1–2★) | New review / تقييم جديد | ★★★★☆ from Ahmed M. — "Clean, but crowded at peak." | `/owner/ratings` |
| `review_low` *(optional)* | a 1★ review, or a gym's 30-day average < 3 | 🛡️ | A | ⚪ | Low rating / تقييم ضعيف | Power Zone got 1★: "…" — 30-day average 2.8. | admin `/gyms/{id}/reviews` |
| — | reception rates a trainee (`…/rating`) | — | none | — | — | Trainee ratings are private to gyms — **never** notify the trainee. | — |

---

## 11. Staff and account  [§8.7, §8.13]

| `type` | Trigger | To | Ch. | Prio | Title (en / ar) | Body (en) | Deep link |
|---|---|---|---|---|---|---|---|
| — | `POST /owner/gyms/{gym}/staff` | new staff member | **SMS** (already in the contract — they have no app yet) | — | — | "You were added to Iron House on GODGY — sign in with this number." | — |
| `welcome` | first sign-in of any account | 🧍 / 🏋️ | I only | ⚪ | Welcome to GODGY / أهلاً بيك في GODGY | *(trainee: how booking works; owner: next step — add your gym)* | `/trainee/home` · `/owner/home` |
| `staff_permissions_changed` | `PUT /owner/staff/{id}/permissions` or role permissions PUT | 🏋️ the staff member(s) | P + silent data `session_refresh` (app refetches `/me`) | 🟡 | Your access changed / صلاحياتك اتغيرت | Karim S. changed what you can do at Iron House. | `/owner/more` |
| `staff_removed` | `DELETE /owner/staff/{id}` (their tokens revoked → 401 ends the session) | the staff member | P (sent before revoking) | 🟡 | Removed from Iron House / اتشلت من فريق الجيم | You no longer work on Iron House in GODGY. | — |
| `account_deleted` | `DELETE /me` by an owner with balance, pending top-up, active plans or bookings (§8.13) | 🛡️ | A + E | 🔴 | Owner deleted their account / مالك جيم مسح حسابه | Karim S. (Iron House) — balance EGP 1,204, 42 active plans, 7 bookings. Needs handling. | admin `/users/{id}` |
| `account_deleted` | same, gym deleted | 🧍 with active plans / bookings there | P | 🔴 | Iron House left GODGY / الجيم خرج من GODGY | *(what happens to the plan — depends on the §8.13 decision)* | `/trainee/plan` |

---

## 12. Admin dashboard queue — all in one place

Everything the 🛡️ column above sends, grouped as the admin sees it. "Auto-handled"
means the item leaves the Open tab by itself when the matching action happens
(System §9.3).

| Queue item (`type`) | Raised by | SLA → escalation | Auto-handled when |
|---|---|---|---|
| `gym_submitted`, `gym_resubmitted` | owner submit | 24 h | admin approves / rejects |
| `topup_requested` | owner top-up | 4 h | admin approves / rejects |
| `ad_submitted` | ad post | 24 h (4 h if manual transfer) | admin sets live / rejected |
| `cash_disputed` | trainee dispute | 24 h | `dispute_resolved` |
| `resale_cancelled` (after payment) | gym reject mid-sale | 24 h | admin marks checked |
| `ad_reported` | report | 48 h | ad removed / admin dismisses |
| `account_deleted` (with money / plans) | `DELETE /me` | 24 h | admin marks settled |
| `balance_empty`, `balance_low`, `gym_closed`, `gym_edited`, `review_low` | system | info only — no SLA | — |
| **Daily e-mail digest** (08:00) | cron | — | counts of open items + new users, gyms, bookings, top-ups yesterday |

---

## 13. Deliberately **not** notified (to keep pushes worth opening)

- The actor's own action — every write already answers with a `message` shown
  on screen (booking made, offer published, fee paid, request confirmed…).
- A declined negotiation or listing offer (and never the hidden minimum).
- `POST /owner/reception/check` (a read), recent entries (device-only).
- Each commission / fee debit (ledger + daily summary + low-balance alert).
- Favourite / unfavourite, profile edits, reception's rating of a trainee.
- A trainee's resale listing or offers to the **gym** by push (in-app only) —
  the gym acts only once a buyer reserves.

---

## 14. Open questions this catalogue depends on

| # | Question | Affects |
|---|---|---|
| 1 | Bookings for today/tomorrow when the gym closes — cancelled? (contract §9.8) | `booking_cancelled_gym_closed` |
| 2 | What a blocked trainee is told (§11 blocking) | §1 note |
| 3 | Commission timing and dispute reversal (§9.1) | `cash_disputed`, `dispute_resolved` |
| 4 | Low-balance stop rule `< threshold` or `≤ 0` (§9.5) | `balance_low` vs `balance_empty` |
| 5 | Resale seller fee 3 % and mid-sale cancellation (§9.3) | resale bodies, `resale_cancelled` |
| 6 | Offer review by admin, fee refunds on rejected offers / ads (§9.7) | `offer_rejected`, `ad_rejected` |
| 7 | Membership request endpoint for trainees (§11) | `membership_*` |
| 8 | Admin dispute endpoint and outcomes | `dispute_resolved` |
| 9 | Cash approval: reminder only, or auto-approve after N hours? | `cash_approval_reminder` |
| 10 | Who may receive offer pushes (favourites + recent visitors, rate limit) | `offer` |
