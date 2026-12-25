<?php

/*
| Notification texts (docs/NOTIFICATIONS_SYSTEM.md). Keys = config/notifications.php types.
| Amounts are the server's figures; a :reason placeholder already carries its leading space.
*/

return [
    // 1. Bookings
    'booking_new'                  => ['title' => 'New booking', 'body' => ':trainee booked :service · :window (:from–:to) :day — EGP :amount.'],
    'booking_new_negotiated'       => ['title' => 'New booking', 'body' => ':trainee booked :service · :window (:from–:to) :day at a negotiated EGP :amount.'],
    'booking_confirmed'            => ['title' => 'Booking confirmed', 'body' => ':gym · :service · :day :from–:to. Show your code :code at reception.'],
    'booking_cancelled_by_trainee' => ['title' => 'Booking cancelled', 'body' => ':trainee cancelled :service (:window) for :day. The spot is free again.'],
    'booking_cancelled'            => ['title' => 'The gym cancelled your booking', 'body' => ':gym cancelled your :service for :day. You paid nothing.:reason'],
    'booking_cancelled_gym_left'   => ['title' => 'Your booking was cancelled', 'body' => ':gym is no longer on GODGY, so your booking was cancelled. You paid nothing.'],
    'booking_reminder'             => ['title' => 'Your workout is soon', 'body' => ':gym at :from. Your entry code: :code.'],

    // 2. Entry and cash approval
    'cash_approval'                => ['title' => 'Approve the amount', 'body' => ':gym confirmed receiving EGP :amount. Approve it to close the visit.'],
    'cash_approval_reminder'       => ['title' => 'Still waiting for your OK', 'body' => "Approve the EGP :amount you paid at :gym — or tell us if it's wrong."],
    'cash_approved'                => ['title' => 'Amount approved', 'body' => ':trainee approved EGP :amount — operation closed.'],
    'cash_disputed'                => ['title' => 'Amount disputed', 'body' => ':trainee disputed the EGP :amount for this visit.:reason The GODGY team will contact you.'],
    'dispute_resolved_paid_trainee' => ['title' => 'Your report is closed', 'body' => 'We reviewed your booking at :gym: the amount is EGP :amount. Contact support if that\'s wrong.'],
    'dispute_resolved_unpaid_trainee' => ['title' => 'Your report is closed', 'body' => 'We reviewed your booking at :gym: no payment was recorded and the booking is cancelled. Contact support if that\'s wrong.'],
    'dispute_resolved_paid_gym' => ['title' => 'Dispute closed', 'body' => 'The GODGY team reviewed :trainee\'s booking: EGP :amount was paid, and EGP :commission commission was taken from your package.'],
    'dispute_resolved_unpaid_gym' => ['title' => 'Dispute closed', 'body' => 'The GODGY team reviewed :trainee\'s booking: no cash was paid. It is cancelled with no commission.'],
    'rate_visit'                   => ['title' => 'How was :gym?', 'body' => "Rate today's visit — it takes 10 seconds and only the gym sees it."],

    // 3. Negotiation
    'negotiation'                  => ['title' => 'Offer accepted', 'body' => ":gym accepted EGP :amount for :service · :window :day. You're booked."],

    // 4. Plans, renew, membership
    'subscription_requested'       => ['title' => 'New plan request', 'body' => ':trainee wants to renew :plan (EGP :amount) — collect the cash and confirm to start it.'],
    'plan_activated'               => ['title' => 'Your plan is active', 'body' => ':plan at :gym runs from :from to :until.'],
    'subscription_rejected'        => ['title' => 'Plan request declined', 'body' => ':gym declined your :plan request.:reason No money was taken.'],
    'plan_activation_pending'      => ['title' => 'Start your plan at the gym', 'body' => 'Your :plan at :gym starts when reception confirms your payment.'],
    'plan_expiring'                => ['title' => 'Your plan ends soon', 'body' => ':plan at :gym ends on :date. Renew it in one tap.'],
    'plan_expired'                 => ['title' => 'Your plan ended', 'body' => 'Your :plan at :gym has ended. Renew or book a day pass.'],
    'plans_expiring_digest'        => ['title' => 'Plans ending this week', 'body' => ':count plans end this week — :renewing already asked to renew.'],
    'membership_accepted'          => ['title' => "You're a member", 'body' => ':gym accepted you as a member.'],
    'membership_declined'          => ['title' => 'Membership declined', 'body' => ':gym declined your membership request.:reason'],

    // 5. Freeze
    'freeze_requested'             => ['title' => 'Freeze request', 'body' => ':trainee wants to freeze :plan for :days days from :from. Fee EGP :fee in cash.'],
    'freeze_withdrawn'             => ['title' => 'Freeze withdrawn', 'body' => ':trainee withdrew the freeze request — nothing to do.'],
    'freeze_confirmed'             => ['title' => 'Freeze confirmed', 'body' => ':gym confirmed your :days-day freeze from :from. Your plan now ends :until.'],
    'freeze_fee_recorded'          => ['title' => 'Freeze fee recorded', 'body' => 'EGP :fee received — EGP :share taken from your package.'],
    'freeze_rejected'              => ['title' => 'Freeze declined', 'body' => ':gym declined your freeze.:reason Your freeze is still available.'],
    'freeze_started'               => ['title' => 'Your freeze started', 'body' => ':plan at :gym is frozen until :until.'],
    'freeze_ending'                => ['title' => 'Freeze ends tomorrow', 'body' => 'Your freeze ends tomorrow — pay EGP :fee at the gym to unfreeze your plan.'],
    'unfreeze_requested'           => ['title' => 'Unfreeze request', 'body' => ':trainee wants to unfreeze :plan — collect EGP :fee in cash and confirm.'],
    'unfreeze_confirmed'           => ['title' => 'Plan unfrozen', 'body' => ':gym confirmed your unfreeze — your plan runs until :until.'],
    'unfreeze_rejected'            => ['title' => 'Unfreeze declined', 'body' => ':gym declined the unfreeze.:reason Your plan is still frozen.'],
    'freeze_awaiting_unfreeze'     => ['title' => 'Freeze over', 'body' => 'Your frozen days are over — pay EGP :fee at :gym to run your plan again.'],
    'freeze_ended_early'           => ['title' => 'Freeze ended early', 'body' => ':trainee ended the freeze early — the plan is active again.'],
    'plan_frozen_gym_closed'       => ['title' => ':gym closed temporarily', 'body' => "Your plan is frozen for free while the gym is closed — this doesn't use your one freeze."],
    'gym_reopened'                 => ['title' => ':gym is open again', 'body' => 'Your plan runs again and now ends :days days later.'],

    // 6. Resale
    'market'                       => ['title' => 'Your plan is on the market', 'body' => ":plan at :gym listed for EGP :price. We'll tell you when a buyer reserves it."],
    'resale_listed'                => ['title' => 'Plan listed for sale', 'body' => ':seller listed their :plan (ends :until) for EGP :price.'],
    'listing_trial_used'           => ['title' => 'Someone is trying your gym', 'body' => 'A buyer took a trial visit at :gym for your listed plan.'],
    'resale_trial'                 => ['title' => 'Trial visit', 'body' => "A buyer of :seller's plan has a free trial visit — let them in with code :code."],
    'listing_reserved'             => ['title' => 'A buyer reserved your plan', 'body' => ':buyer offered EGP :price. Meet at :gym — you get EGP :seller_net after fees.'],
    'listing_reserved_buyer'       => ['title' => 'Plan reserved for you', 'body' => 'Go to :gym and pay EGP :buyer_total in cash to take over the plan. Your code: :code.'],
    'resale_activated'             => ['title' => 'The plan is yours', 'body' => ':plan at :gym is now yours, until :until.'],
    'resale_seller_payout'         => ['title' => 'Your plan was sold', 'body' => 'Collect EGP :seller_net from :gym.'],
    'resale_reserved'              => ['title' => 'Plan sale to hand over', 'body' => ":buyer is buying :seller's :plan — EGP :buyer_total from the buyer, EGP :seller_net to the seller."],
    'resale_buyer_paid'            => ['title' => 'The buyer paid', 'body' => 'The buyer paid at :gym. Pick up your EGP :seller_net at reception.'],
    'resale_completed_buyer'       => ['title' => 'The plan is yours', 'body' => ':plan at :gym is now yours, until :until.'],
    'resale_completed_seller'      => ['title' => 'Sale complete', 'body' => 'Your :plan at :gym was sold for EGP :price.'],
    'resale_payout_confirm'                => ['title' => 'Did you get your money?', 'body' => ':gym says it handed you EGP :seller_net for your :plan. Open the app and confirm, or tell us you didn\'t get it.'],
    'resale_payout_reminder'               => ['title' => 'Did you get your EGP :seller_net?', 'body' => 'Your sale at :gym stays open until you confirm you got the money, or tell us you didn\'t.'],
    'resale_payout_received'               => ['title' => 'The seller confirmed', 'body' => ':seller confirmed they got EGP :seller_net. The sale is closed.'],
    'resale_payout_disputed'               => ['title' => 'The seller says they weren\'t paid', 'body' => ':seller says they didn\'t get the EGP :seller_net.:got:reason The GODGY team will contact you.'],
    'resale_payout_settled_paid_seller'    => ['title' => 'Your sale is closed', 'body' => 'We checked with :gym: your EGP :seller_net was handed over. Contact support if that\'s wrong.'],
    'resale_payout_settled_paid_gym'       => ['title' => 'Payout settled', 'body' => 'The GODGY team settled the EGP :seller_net payout to :seller as paid. The sale is closed.'],
    'resale_payout_settled_unpaid_seller'  => ['title' => 'Collect your money', 'body' => ':gym still has to hand you EGP :owed. We\'ll ask you to confirm once it does.'],
    'resale_payout_settled_unpaid_gym'     => ['title' => 'Pay the seller', 'body' => 'The GODGY team found that :seller wasn\'t paid. Hand them EGP :owed, then mark it in Seller payouts.'],
    'resale_fee_recorded'          => ['title' => 'Sale recorded', 'body' => 'Sale complete — EGP :share taken from your package.'],
    'resale_cancelled_buyer'       => ['title' => 'Sale cancelled', 'body' => 'The sale of :plan at :gym was cancelled at the gym.'],
    'resale_cancelled_seller'      => ['title' => 'Sale cancelled', 'body' => 'The sale of your :plan at :gym was cancelled at the gym. Your plan is back on the market.'],
    'listing_withdrawn'            => ['title' => 'Seller withdrew the plan', 'body' => "The seller withdrew the :plan at :gym. Don't pay for it at the gym."],
    'listing_withdrawn_gym'        => ['title' => 'Seller withdrew the plan', 'body' => ':seller withdrew the :plan that was reserved — drop the handover.'],

    // 7. Gym approval, open/close
    'gym_approved'                 => ['title' => 'Your gym is live 🎉', 'body' => ':gym is approved — trainees can find and book it now.'],
    'gym_rejected'                 => ['title' => 'Your gym needs changes', 'body' => '":reason" Fix it and submit :gym again.'],
    'gym_status_changed'           => ['title' => ':gym is now :state', 'body' => ':by :state the gym at :time.'],
    'gym_suspended'                => ['title' => 'Your gym is paused', 'body' => ':gym was paused by the GODGY team — contact support.'],
    'gym_left'                     => ['title' => ':gym left GODGY', 'body' => ':gym is no longer on GODGY. Contact support about your plan there.'],

    // 8. Package and money
    'topup_approved'               => ['title' => 'Balance topped up', 'body' => 'EGP :credit added. Your balance is now EGP :balance.'],
    'topup_rejected'               => ['title' => 'Top-up declined', 'body' => "We couldn't confirm transfer :reference.:reason Send a new request."],
    'balance_low'                  => ['title' => 'Low balance', 'body' => 'EGP :balance left (under EGP :threshold). Top up to keep taking bookings.'],
    'balance_empty'                => ['title' => 'Bookings stopped', 'body' => "Your balance is EGP :balance — trainees can't book :gym until you top up."],
    'daily_summary'                => ['title' => 'Today at :gym', 'body' => ':entries entries · EGP :cash cash · EGP :commission commission · balance EGP :balance.'],
    'requests_waiting'             => ['title' => 'Requests waiting', 'body' => ':count requests are waiting for you: :list.'],

    // 9. Offers and ads
    'offer'                        => ['title' => "Today's offer at :gym", 'body' => ':service EGP :price instead of :regular:more — today only.'],
    'offer_expired'                => ['title' => 'Your offer ended', 'body' => "Today's offers ended — :bookings bookings came from them."],
    'offer_live'                   => ['title' => 'Your offers are live', 'body' => 'We confirmed your transfer — :count offers are live until :until.'],
    'offer_rejected'               => ['title' => 'Your offers were rejected', 'body' => ':count offers were not published.:reason'],
    'ad_live'                      => ['title' => 'Your ad is live', 'body' => '":title" is live for :days days, until :until.'],
    'ad_rejected'                  => ['title' => 'Your ad was rejected', 'body' => '":title" was not published.:reason'],
    'ad_rejected_refunded'         => ['title' => 'Your ad was rejected', 'body' => '":title" was not published.:reason EGP :fee returned to your package.'],
    'ad_expiring'                  => ['title' => 'Your ad ends today', 'body' => '":title" stops showing tonight.'],

    // 10. Reviews
    'review_received'              => ['title' => 'New review', 'body' => ':stars from :trainee:comment'],

    // 11. Staff and account
    'welcome'                      => ['title' => 'Welcome to GODGY', 'body' => 'Find a gym near you, book a window for today or tomorrow and pay in cash at reception.'],
    'welcome_owner'                => ['title' => 'Welcome to GODGY', 'body' => 'Next step: add your gym — services, prices and photos — and send it for review.'],
    'staff_permissions_changed'    => ['title' => 'Your access changed', 'body' => ':owner changed what you can do at :gym.'],
    'staff_removed'                => ['title' => 'Removed from :gym', 'body' => 'You no longer work on :gym in GODGY.'],
    'ticket_replied'               => ['title' => 'Support replied', 'body' => 'New reply to your message: :subject'],

    // 12. Admin dashboard queue
    'admin' => [
        'gym_submitted'         => ['title' => 'Gym waiting for review', 'body' => ':gym (:area) by :owner — :services services, :photos photos. Deadline 24 h.'],
        'gym_resubmitted'       => ['title' => 'Gym re-submitted', 'body' => ':gym was edited after your rejection (":reason") and is back for review.'],
        'gym_closed'            => ['title' => 'Gym closed', 'body' => ':gym closed — :plans plans frozen, :bookings bookings today/tomorrow.'],
        'topup_requested'       => ['title' => 'Top-up to verify', 'body' => ':gym (:owner) — :package EGP :amount by :method, ref :reference. Deadline 4 h.'],
        'balance_low'           => ['title' => 'Gym on low balance', 'body' => ':gym: EGP :balance (threshold EGP :threshold).'],
        'balance_empty'         => ['title' => "Gym can't take bookings", 'body' => ':gym ran out of balance at :time (EGP :balance).'],
        'cash_disputed'         => ['title' => 'Dispute to review', 'body' => 'Booking #:booking at :gym — EGP :amount, commission EGP :commission returned to the package.:reason'],
        'resale_cancelled'      => ['title' => 'Sale cancelled after payment', 'body' => 'Sale #:sale of :plan at :gym was cancelled at step :step — check :buyer was refunded.'],
        'resale_payout_disputed'=> ['title' => 'Seller not paid', 'body' => 'Sale #:sale at :gym: :seller says they didn\'t get the EGP :seller_net. :state:got:reason'],
        'resale_payout_late'    => ['title' => 'Seller payout still open', 'body' => 'Sale #:sale at :gym, EGP :seller_net for :seller: :state.'],
        'ad_submitted'          => ['title' => 'Ad to review', 'body' => '":title" by :author — :days days, EGP :fee.'],
        'ad_submitted_transfer' => ['title' => 'Ad to review', 'body' => '":title" by :author — :days days, EGP :fee (manual transfer ref :reference — verify).'],
        'offer_submitted_transfer' => ['title' => 'Offers to review', 'body' => ':gym — :count offers, :days days, EGP :fee by :method (ref :reference — verify).'],
        'ad_reported'           => ['title' => 'Ad reported', 'body' => '":title" reported: ":reason". :count reports so far.'],
        'review_low'            => ['title' => 'Low rating', 'body' => ':gym got 1★:comment — average :average.'],
        'support_message'       => ['title' => 'New support message', 'body' => ':name — :subject: ":message"'],
        'account_deleted'       => ['title' => 'Owner deleted their account', 'body' => ':owner (:gym) — balance EGP :balance, :plans active plans, :bookings bookings. Needs handling.'],
    ],

    // Filter labels of the admin queue (by wire type)
    'queue_types' => [
        'gym_submitted' => 'Gym review', 'gym_resubmitted' => 'Gym re-submitted', 'gym_closed' => 'Gym closed',
        'topup_requested' => 'Top-ups', 'balance_low' => 'Low balance', 'balance_empty' => 'Balance empty',
        'cash_disputed' => 'Disputes', 'resale_cancelled' => 'Cancelled sales', 'resale_payout_disputed' => 'Seller not paid', 'resale_payout_late' => 'Late seller payouts', 'ad_submitted' => 'Ads to review',
        'offer_submitted' => 'Offers to review', 'ad_reported' => 'Reported ads', 'review_low' => 'Low ratings', 'account_deleted' => 'Deleted accounts', 'support_message' => 'Support messages',
    ],
];
