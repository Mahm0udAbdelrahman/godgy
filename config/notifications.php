<?php

/*
| Notifications catalogue (docs/NOTIFICATIONS_SYSTEM.md). Each key is a text key in
| lang/{ar,en}/notify.php and one row of the "where to notify" catalogue:
|
|   type     wire `notification.type` (defaults to the key; two keys may share one type
|            when the same fact reads differently for each recipient)
|   prio     high | normal | low  → Android channel, sound, quiet hours, rate limit
|   link     in-app GoRouter path from the deep-link registry below ({gymId}, {id})
|   perm     gym side: the staff permission the event needs; 'owner' = owner only
|   push     false = in-app bell only (a receipt, or info not worth a buzz)
|   receipt  true = the actor may receive it (it is a receipt of their own action)
|
| Admin keys (admin_notifications, dashboard queue) carry `route` (dashboard route
| name) and `sla` (hours before the item is re-raised as high; null = info only).
*/

return [

    // Laravel queue for the in-app row + push jobs (null = the default queue)
    'queue' => env('NOTIFICATIONS_QUEUE'),

    // `low` pushes wait for the morning; the in-app row is written at once either way
    'quiet_hours' => ['from' => '23:00', 'to' => '08:00'],

    // At most one `low` push per user per N hours (offers, marketing, info)
    'low_push_every_hours' => 6,

    // Nightly pruning
    'retention_days' => ['read' => 90, 'unread' => 180, 'admin_handled' => 90],

    // Push channels the app creates on first run (priority => Android channel id)
    'android_channels' => ['high' => 'godgy_actions', 'normal' => 'godgy_updates', 'low' => 'godgy_offers'],

    /*
    | Deep links the app opens. Anything else opens the bell list.
    */
    'deep_links' => [
        '/trainee/home', '/trainee/bookings', '/trainee/past-bookings', '/trainee/plan', '/trainee/market',
        '/trainee/marketing', '/gym/{gymId}', '/my-reviews', '/owner/home', '/owner/requests',
        '/owner/requests/{id}/freeze', '/owner/requests/{id}/unfreeze', '/owner/requests/{id}/sale', '/owner/reception', '/owner/package',
        '/owner/ledger', '/owner/gyms/{gymId}/review', '/owner/switches', '/owner/offer', '/owner/marketing',
        '/owner/ratings', '/owner/more', '/owner/payouts', '/support/{id}', '/notifications', '/owner/notifications',
    ],

    'types' => [

        // ── 1. Bookings ──────────────────────────────────────────────────────────
        'booking_new'                  => ['to' => 'gym', 'prio' => 'normal', 'perm' => 'confirm_entry_cash', 'link' => '/owner/requests'],
        'booking_new_negotiated'       => ['type' => 'booking_new', 'to' => 'gym', 'prio' => 'normal', 'perm' => 'confirm_entry_cash', 'link' => '/owner/requests'],
        'booking_confirmed'            => ['to' => 'trainee', 'prio' => 'low', 'push' => false, 'receipt' => true, 'link' => '/trainee/bookings'],
        'booking_cancelled_by_trainee' => ['to' => 'gym', 'prio' => 'normal', 'perm' => 'confirm_entry_cash', 'link' => '/owner/requests'],
        'booking_cancelled'            => ['to' => 'trainee', 'prio' => 'high', 'link' => '/trainee/bookings'],
        'booking_cancelled_gym_left'   => ['type' => 'booking_cancelled', 'to' => 'trainee', 'prio' => 'high', 'link' => '/trainee/bookings'],
        'booking_reminder'             => ['to' => 'trainee', 'prio' => 'normal', 'link' => '/trainee/bookings'],

        // ── 2. Entry and cash approval ───────────────────────────────────────────
        'cash_approval'                => ['to' => 'trainee', 'prio' => 'high', 'link' => '/trainee/bookings'],
        'cash_approval_reminder'       => ['to' => 'trainee', 'prio' => 'high', 'link' => '/trainee/bookings'],
        'cash_approved'                => ['to' => 'gym', 'prio' => 'low', 'push' => false, 'perm' => 'confirm_entry_cash', 'link' => '/owner/reception'],
        'cash_disputed'                => ['to' => 'gym', 'prio' => 'high', 'perm' => 'confirm_entry_cash', 'link' => '/owner/reception'],
        'dispute_resolved_paid_trainee' => ['type' => 'dispute_resolved', 'to' => 'trainee', 'prio' => 'high', 'link' => '/trainee/past-bookings'],
        'dispute_resolved_unpaid_trainee' => ['type' => 'dispute_resolved', 'to' => 'trainee', 'prio' => 'high', 'link' => '/trainee/past-bookings'],
        'dispute_resolved_paid_gym' => ['type' => 'dispute_resolved', 'to' => 'gym', 'prio' => 'high', 'perm' => 'confirm_entry_cash', 'link' => '/owner/reception'],
        'dispute_resolved_unpaid_gym' => ['type' => 'dispute_resolved', 'to' => 'gym', 'prio' => 'high', 'perm' => 'confirm_entry_cash', 'link' => '/owner/reception'],
        'rate_visit'                   => ['to' => 'trainee', 'prio' => 'low', 'link' => '/trainee/bookings'],

        // ── 3. Negotiation ───────────────────────────────────────────────────────
        'negotiation'                  => ['to' => 'trainee', 'prio' => 'low', 'push' => false, 'receipt' => true, 'link' => '/trainee/bookings'],

        // ── 4. Plans, renew, membership ──────────────────────────────────────────
        'subscription_requested'       => ['to' => 'gym', 'prio' => 'high', 'perm' => 'confirm_freeze_resale', 'link' => '/owner/requests'],
        'plan_activated'               => ['to' => 'trainee', 'prio' => 'normal', 'link' => '/trainee/plan'],
        'subscription_rejected'        => ['to' => 'trainee', 'prio' => 'high', 'link' => '/trainee/plan'],
        'plan_activation_pending'      => ['to' => 'trainee', 'prio' => 'normal', 'link' => '/trainee/plan'],
        'plan_expiring'                => ['to' => 'trainee', 'prio' => 'normal', 'link' => '/trainee/plan'],
        'plan_expired'                 => ['to' => 'trainee', 'prio' => 'low', 'link' => '/trainee/plan'],
        'plans_expiring_digest'        => ['to' => 'gym', 'prio' => 'low', 'push' => false, 'perm' => 'owner', 'link' => '/owner/home'],
        'membership_accepted'          => ['to' => 'trainee', 'prio' => 'normal', 'link' => '/gym/{gymId}'],
        'membership_declined'          => ['to' => 'trainee', 'prio' => 'normal', 'link' => '/gym/{gymId}'],

        // ── 5. Freeze ────────────────────────────────────────────────────────────
        'freeze_requested'             => ['to' => 'gym', 'prio' => 'high', 'perm' => 'confirm_freeze_resale', 'link' => '/owner/requests/{id}/freeze'],
        'freeze_withdrawn'             => ['to' => 'gym', 'prio' => 'normal', 'perm' => 'confirm_freeze_resale', 'link' => '/owner/requests'],
        'freeze_confirmed'             => ['to' => 'trainee', 'prio' => 'normal', 'link' => '/trainee/plan'],
        'freeze_fee_recorded'          => ['type' => 'freeze_confirmed', 'to' => 'gym', 'prio' => 'low', 'push' => false, 'perm' => 'top_up_package', 'link' => '/owner/ledger'],
        'freeze_rejected'              => ['to' => 'trainee', 'prio' => 'high', 'link' => '/trainee/plan'],
        'freeze_started'               => ['to' => 'trainee', 'prio' => 'low', 'link' => '/trainee/plan'],
        'freeze_ending'                => ['to' => 'trainee', 'prio' => 'normal', 'link' => '/trainee/plan'],
        'unfreeze_requested'           => ['to' => 'gym', 'prio' => 'high', 'perm' => 'confirm_freeze_resale', 'link' => '/owner/requests/{id}/unfreeze'],
        'unfreeze_confirmed'           => ['to' => 'trainee', 'prio' => 'normal', 'link' => '/trainee/plan'],
        'unfreeze_rejected'            => ['to' => 'trainee', 'prio' => 'high', 'link' => '/trainee/plan'],
        'freeze_awaiting_unfreeze'     => ['to' => 'trainee', 'prio' => 'high', 'link' => '/trainee/plan'],
        'freeze_ended_early'           => ['to' => 'gym', 'prio' => 'low', 'push' => false, 'perm' => 'confirm_freeze_resale', 'link' => '/owner/home'],
        'plan_frozen_gym_closed'       => ['to' => 'trainee', 'prio' => 'high', 'link' => '/trainee/plan'],
        'gym_reopened'                 => ['to' => 'trainee', 'prio' => 'normal', 'link' => '/trainee/plan'],

        // ── 6. Resale ────────────────────────────────────────────────────────────
        'market'                       => ['to' => 'trainee', 'prio' => 'low', 'push' => false, 'receipt' => true, 'link' => '/trainee/market'],
        'resale_listed'                => ['to' => 'gym', 'prio' => 'low', 'push' => false, 'perm' => 'confirm_freeze_resale', 'link' => '/owner/requests'],
        'listing_trial_used'           => ['to' => 'trainee', 'prio' => 'low', 'link' => '/trainee/market'],
        'resale_trial'                 => ['to' => 'gym', 'prio' => 'normal', 'perm' => 'confirm_entry_cash', 'link' => '/owner/reception'],
        'listing_reserved'             => ['to' => 'trainee', 'prio' => 'high', 'link' => '/trainee/market'],
        'listing_reserved_buyer'       => ['type' => 'listing_reserved', 'to' => 'trainee', 'prio' => 'low', 'push' => false, 'receipt' => true, 'link' => '/trainee/bookings'],
        'resale_reserved'              => ['to' => 'gym', 'prio' => 'high', 'perm' => 'confirm_freeze_resale', 'link' => '/owner/requests/{id}/sale'],
        'resale_activated'             => ['type' => 'resale_completed', 'to' => 'trainee', 'prio' => 'normal', 'link' => '/trainee/plan'],
        'resale_seller_payout'         => ['type' => 'resale_buyer_paid', 'to' => 'trainee', 'prio' => 'high', 'link' => '/trainee/market'],
        'resale_buyer_paid'            => ['to' => 'trainee', 'prio' => 'high', 'link' => '/trainee/market'],
        'resale_completed_buyer'       => ['type' => 'resale_completed', 'to' => 'trainee', 'prio' => 'normal', 'link' => '/trainee/plan'],
        'resale_completed_seller'      => ['type' => 'resale_completed', 'to' => 'trainee', 'prio' => 'normal', 'link' => '/trainee/market'],
        // the gym says it paid the seller: they confirm or report it (SellerPayoutService)
        'resale_payout_confirm'        => ['to' => 'trainee', 'prio' => 'high', 'link' => '/trainee/market'],
        'resale_payout_reminder'       => ['type' => 'resale_payout_confirm', 'to' => 'trainee', 'prio' => 'high', 'link' => '/trainee/market'],
        'resale_payout_received'       => ['to' => 'gym', 'prio' => 'normal', 'perm' => 'confirm_freeze_resale', 'link' => '/owner/payouts'],
        'resale_payout_disputed'       => ['to' => 'gym', 'prio' => 'high', 'perm' => 'confirm_freeze_resale', 'link' => '/owner/payouts'],
        'resale_payout_settled_paid_seller'   => ['type' => 'resale_payout_settled', 'to' => 'trainee', 'prio' => 'high', 'link' => '/trainee/market'],
        'resale_payout_settled_paid_gym'      => ['type' => 'resale_payout_settled', 'to' => 'gym', 'prio' => 'normal', 'perm' => 'confirm_freeze_resale', 'link' => '/owner/payouts'],
        'resale_payout_settled_unpaid_seller' => ['type' => 'resale_payout_settled', 'to' => 'trainee', 'prio' => 'high', 'link' => '/trainee/market'],
        'resale_payout_settled_unpaid_gym'    => ['type' => 'resale_payout_settled', 'to' => 'gym', 'prio' => 'high', 'perm' => 'confirm_freeze_resale', 'link' => '/owner/payouts'],
        'resale_fee_recorded'          => ['type' => 'resale_completed', 'to' => 'gym', 'prio' => 'low', 'push' => false, 'perm' => 'top_up_package', 'link' => '/owner/ledger'],
        'resale_cancelled_buyer'       => ['type' => 'resale_cancelled', 'to' => 'trainee', 'prio' => 'high', 'link' => '/trainee/market'],
        'resale_cancelled_seller'      => ['type' => 'resale_cancelled', 'to' => 'trainee', 'prio' => 'high', 'link' => '/trainee/market'],
        'listing_withdrawn'            => ['to' => 'trainee', 'prio' => 'high', 'link' => '/trainee/market'],
        'listing_withdrawn_gym'        => ['type' => 'listing_withdrawn', 'to' => 'gym', 'prio' => 'high', 'perm' => 'confirm_freeze_resale', 'link' => '/owner/requests'],

        // ── 7. Gym approval, open/close ──────────────────────────────────────────
        'gym_approved'                 => ['to' => 'gym', 'prio' => 'high', 'perm' => 'owner', 'link' => '/owner/home'],
        'gym_rejected'                 => ['to' => 'gym', 'prio' => 'high', 'perm' => 'owner', 'link' => '/owner/gyms/{gymId}/review'],
        'gym_status_changed'           => ['to' => 'gym', 'prio' => 'normal', 'perm' => 'owner', 'link' => '/owner/home'],
        'gym_suspended'                => ['to' => 'gym', 'prio' => 'high', 'perm' => 'owner', 'link' => '/owner/home'],
        'gym_left'                     => ['type' => 'account_deleted', 'to' => 'trainee', 'prio' => 'high', 'link' => '/trainee/plan'],

        // ── 8. Package and money ─────────────────────────────────────────────────
        'topup_approved'               => ['to' => 'gym', 'prio' => 'high', 'perm' => 'top_up_package', 'link' => '/owner/package'],
        'topup_rejected'               => ['to' => 'gym', 'prio' => 'high', 'perm' => 'top_up_package', 'link' => '/owner/package'],
        'balance_low'                  => ['to' => 'gym', 'prio' => 'high', 'receipt' => true, 'perm' => 'top_up_package', 'link' => '/owner/package'],
        'balance_empty'                => ['to' => 'gym', 'prio' => 'high', 'receipt' => true, 'perm' => 'top_up_package', 'link' => '/owner/package'],
        'daily_summary'                => ['to' => 'gym', 'prio' => 'low', 'perm' => 'owner', 'link' => '/owner/ledger'],
        'requests_waiting'             => ['to' => 'gym', 'prio' => 'normal', 'perm' => 'confirm_freeze_resale', 'link' => '/owner/requests'],

        // ── 9. Offers and ads ────────────────────────────────────────────────────
        'offer'                        => ['to' => 'trainee', 'prio' => 'low', 'link' => '/gym/{gymId}'],
        'offer_expired'                => ['to' => 'gym', 'prio' => 'low', 'push' => false, 'perm' => 'switches_ads', 'link' => '/owner/offer'],
        'offer_live'                   => ['to' => 'gym', 'prio' => 'normal', 'perm' => 'switches_ads', 'link' => '/owner/offer'],
        'offer_rejected'               => ['to' => 'gym', 'prio' => 'high', 'perm' => 'switches_ads', 'link' => '/owner/offer'],
        'ad_live'                      => ['to' => 'user', 'prio' => 'normal', 'link' => '/owner/marketing'],
        'ad_rejected'                  => ['to' => 'user', 'prio' => 'high', 'link' => '/owner/marketing'],
        'ad_rejected_refunded'         => ['type' => 'ad_rejected', 'to' => 'user', 'prio' => 'high', 'link' => '/owner/marketing'],
        'ad_expiring'                  => ['to' => 'user', 'prio' => 'low', 'push' => false, 'link' => '/owner/marketing'],

        // ── 10. Reviews ──────────────────────────────────────────────────────────
        'review_received'              => ['to' => 'gym', 'prio' => 'low', 'perm' => 'owner', 'link' => '/owner/ratings'],

        // ── 11. Staff and account ────────────────────────────────────────────────
        'welcome'                      => ['to' => 'user', 'prio' => 'low', 'push' => false, 'receipt' => true, 'link' => '/trainee/home'],
        'welcome_owner'                => ['type' => 'welcome', 'to' => 'user', 'prio' => 'low', 'push' => false, 'receipt' => true, 'link' => '/owner/home'],
        'staff_permissions_changed'    => ['to' => 'user', 'prio' => 'normal', 'link' => '/owner/more'],
        'staff_removed'                => ['to' => 'user', 'prio' => 'normal', 'link' => null],

        // ── Support (not in the catalogue, kept from before) ─────────────────────
        'ticket_replied'               => ['to' => 'user', 'prio' => 'normal', 'link' => '/support/{id}'],

        // ── 12. Admin dashboard queue ────────────────────────────────────────────
        'admin.gym_submitted'          => ['type' => 'gym_submitted', 'to' => 'admin', 'prio' => 'high', 'sla' => 24, 'route' => 'Admin.gym_requests.show'],
        'admin.gym_resubmitted'        => ['type' => 'gym_resubmitted', 'to' => 'admin', 'prio' => 'high', 'sla' => 24, 'route' => 'Admin.gym_requests.show'],
        'admin.gym_closed'             => ['type' => 'gym_closed', 'to' => 'admin', 'prio' => 'low', 'sla' => null, 'route' => 'Admin.gym_requests.show'],
        'admin.topup_requested'        => ['type' => 'topup_requested', 'to' => 'admin', 'prio' => 'high', 'sla' => 4, 'route' => 'Admin.topups.index'],
        'admin.balance_low'            => ['type' => 'balance_low', 'to' => 'admin', 'prio' => 'low', 'sla' => null, 'route' => 'Admin.finance.wallets'],
        'admin.balance_empty'          => ['type' => 'balance_empty', 'to' => 'admin', 'prio' => 'normal', 'sla' => null, 'route' => 'Admin.finance.wallets'],
        'admin.cash_disputed'          => ['type' => 'cash_disputed', 'to' => 'admin', 'prio' => 'high', 'sla' => 24, 'route' => 'Admin.bookings.show'],
        'admin.resale_cancelled'       => ['type' => 'resale_cancelled', 'to' => 'admin', 'prio' => 'high', 'sla' => 24, 'route' => null],
        'admin.resale_payout_disputed' => ['type' => 'resale_payout_disputed', 'to' => 'admin', 'prio' => 'high', 'sla' => 24, 'route' => 'Admin.plans.resales'],
        'admin.resale_payout_late'     => ['type' => 'resale_payout_late', 'to' => 'admin', 'prio' => 'normal', 'sla' => 48, 'route' => 'Admin.plans.resales'],
        'admin.ad_submitted'           => ['type' => 'ad_submitted', 'to' => 'admin', 'prio' => 'normal', 'sla' => 24, 'route' => 'Admin.marketing_ads.index'],
        'admin.ad_submitted_transfer'  => ['type' => 'ad_submitted', 'to' => 'admin', 'prio' => 'high', 'sla' => 4, 'route' => 'Admin.marketing_ads.index'],
        'admin.offer_submitted_transfer' => ['type' => 'offer_submitted', 'to' => 'admin', 'prio' => 'high', 'sla' => 4, 'route' => 'Admin.marketing_ads.index'],
        'admin.ad_reported'            => ['type' => 'ad_reported', 'to' => 'admin', 'prio' => 'normal', 'sla' => 48, 'route' => 'Admin.marketing_ads.index'],
        'admin.review_low'             => ['type' => 'review_low', 'to' => 'admin', 'prio' => 'low', 'sla' => null, 'route' => 'Admin.gym_requests.show'],
        'admin.support_message'        => ['type' => 'support_message', 'to' => 'admin', 'prio' => 'normal', 'sla' => 24, 'route' => 'Admin.tickets.index'],
        'admin.account_deleted'        => ['type' => 'account_deleted', 'to' => 'admin', 'prio' => 'high', 'sla' => 24, 'route' => 'Admin.finance.wallets'],
    ],
];
