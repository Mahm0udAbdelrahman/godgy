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
| Submit replaces the service list (new ids)? | No. Sent services are matched to existing ones by template + name, so ids that bookings, plans and offers reference stay valid. Existing services that were not sent are **paused** (`is_active = false`), never deleted. |
| Staff added with a permission list vs the role default | The form's `permissions` win when sent. When the key is absent, the gym's saved role default is used. Default reception role = `confirm_entry_cash` + `confirm_freeze_resale`. |
| Marketing ad `category` | Optional. Defaults to `other` (the app never sends it today). |
| Photo limits | Up to 12 per gym; jpeg/png/webp up to 8 MB each. |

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

## Still open (not decided by the backend)

- Google sign-in "new account" answer (§4.1): not sent; a first sign-in creates the account with the request's `role`.
- Deep-link paths in notifications (§3.6).
- Account deletion side effects for gyms, staff, balance and active plans (§8.13). The existing `AccountService` behaviour is unchanged.
- How a bundle offer maps onto one booking (`offer_id` on `POST /bookings`, §4.6). New offers have one service, so `offer_id` books that service at the offer price.
- Unblocking trainees and the trainee side of membership requests (§8.3).
