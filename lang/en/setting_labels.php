<?php

return [
    'groups' => [
        'auth' => 'Registration', 'wallet' => 'Credit packages', 'freeze' => 'Subscription freeze',
        'sale' => 'Subscription sale', 'negotiation' => 'Negotiation', 'features' => 'Feature switches (all gyms)', 'marketing' => 'Marketing',
    ],
    'otp_enabled'                            => 'Enable OTP phone verification',
    'owner_signup_credit'                    => 'Welcome credit for new gym owners (EGP, 0 = off)',
    'low_balance_threshold'                  => 'Low balance alert threshold (EGP)',
    'low_balance_repeat_hours'               => 'Repeat the alert every (hours)',
    'vodafone_cash_number'                   => 'Vodafone Cash number for transfers',
    'instapay_address'                       => 'InstaPay address for transfers',
    'freeze_fee_rate'                        => 'Freeze fee rate in the formula %',
    'freeze_platform_share'                  => 'Platform share of the freeze fee %',
    'freeze_packages'                        => 'Freeze packages (days, comma separated)',
    'admin_transfer_name'                    => 'Name on the transfer account',
    'sale_seller_fee_rate'                   => 'Sale fee on the seller %',
    'sale_buyer_fee_rate'                    => 'Sale fee on the buyer %',
    'negotiation_max_attempts'               => 'Max negotiation attempts',
    'feature_freeze_enabled'                 => 'Show subscription freeze',
    'feature_negotiation_enabled'            => 'Show negotiation',
    'feature_sale_enabled'                   => 'Show subscription sale',
    'marketing_paid'                         => 'Marketing is paid',
    'marketing_fee'                          => 'Marketing ad price (EGP)',
    'resale_min_accept_percent'              => 'Resale offers accepted from % of the asking price',
    'feature_offers_enabled'                 => 'Show bundle offers',
    'offer_publishing_fee'                   => 'Offer publishing fee (EGP)',
];
