<?php

/*
| نصوص الإشعارات (docs/NOTIFICATIONS_SYSTEM.md). المفاتيح = أنواع config/notifications.php.
| المبالغ أرقام السيرفر؛ :reason فيها المسافة قبلها.
*/

return [
    // 1. الحجوزات
    'booking_new'                  => ['title' => 'حجز جديد', 'body' => ':trainee حجز :service · :window (:from–:to) :day — :amount ج.م.'],
    'booking_new_negotiated'       => ['title' => 'حجز جديد', 'body' => ':trainee حجز :service · :window (:from–:to) :day بسعر متفاوض عليه :amount ج.م.'],
    'booking_confirmed'            => ['title' => 'الحجز اتأكد', 'body' => ':gym · :service · :day :from–:to. وري الكود :code في الريسيبشن.'],
    'booking_cancelled_by_trainee' => ['title' => 'حجز اتلغى', 'body' => ':trainee لغى :service (:window) :day. المكان بقى فاضي تاني.'],
    'booking_cancelled'            => ['title' => 'الجيم لغى حجزك', 'body' => ':gym لغى حجز :service :day. إنت مدفعتش حاجة.:reason'],
    'booking_cancelled_gym_left'   => ['title' => 'حجزك اتلغى', 'body' => ':gym مبقاش على GODGY، فحجزك اتلغى. إنت مدفعتش حاجة.'],
    'booking_reminder'             => ['title' => 'حجزك قرب', 'body' => ':gym الساعة :from. كود الدخول: :code.'],

    // 2. الدخول والموافقة على المبلغ
    'cash_approval'                => ['title' => 'وافق على المبلغ', 'body' => ':gym أكد استلام :amount ج.م. وافق عشان تقفل الزيارة.'],
    'cash_approval_reminder'       => ['title' => 'لسه مستنيين موافقتك', 'body' => 'وافق على الـ :amount ج.م اللي دفعتها في :gym — أو قولنا لو المبلغ غلط.'],
    'cash_approved'                => ['title' => 'المتدرب وافق', 'body' => ':trainee وافق على :amount ج.م — العملية اتقفلت.'],
    'cash_disputed'                => ['title' => 'المتدرب اعترض على المبلغ', 'body' => ':trainee اعترض على الـ :amount ج.م للزيارة دي.:reason فريق GODGY هيتواصل معاك.'],
    'dispute_resolved_paid_trainee' => ['title' => 'البلاغ اتقفل', 'body' => 'راجعنا زيارتك في :gym والمبلغ المسجّل :amount ج.م. لو ده مش صح كلّم الدعم.'],
    'dispute_resolved_unpaid_trainee' => ['title' => 'البلاغ اتقفل', 'body' => 'راجعنا حجزك في :gym: ما اتسجّلش أي دفع، والحجز اتلغى. لو ده مش صح كلّم الدعم.'],
    'dispute_resolved_paid_gym' => ['title' => 'النزاع اتقفل', 'body' => 'فريق GODGY راجع حجز :trainee: المبلغ :amount ج.م، والعمولة :commission ج.م اتخصمت من الباقة.'],
    'dispute_resolved_unpaid_gym' => ['title' => 'النزاع اتقفل', 'body' => 'فريق GODGY راجع حجز :trainee: ما اتدفعش كاش، والحجز اتلغى من غير عمولة.'],
    'rate_visit'                   => ['title' => 'إيه رأيك في :gym؟', 'body' => 'قيّم زيارة النهارده — هتاخد 10 ثواني والجيم بس اللي هيشوفها.'],

    // 3. التفاوض
    'negotiation'                  => ['title' => 'عرضك اتقبل', 'body' => ':gym قبل :amount ج.م لـ :service · :window :day. حجزك اتعمل.'],

    // 4. الاشتراكات والتجديد والعضوية
    'subscription_requested'       => ['title' => 'طلب اشتراك جديد', 'body' => ':trainee عايز يجدد :plan (:amount ج.م) — استلم الكاش وأكد عشان يبدأ.'],
    'plan_activated'               => ['title' => 'اشتراكك اتفعّل', 'body' => ':plan في :gym شغال من :from لحد :until.'],
    'subscription_rejected'        => ['title' => 'طلب الاشتراك اترفض', 'body' => ':gym رفض طلب :plan.:reason متخصمش منك أي فلوس.'],
    'plan_activation_pending'      => ['title' => 'فعّل اشتراكك في الجيم', 'body' => 'اشتراك :plan في :gym بيبدأ لما الريسيبشن يأكد إنك دفعت.'],
    'plan_expiring'                => ['title' => 'اشتراكك قرب يخلص', 'body' => ':plan في :gym بيخلص يوم :date. جدده بضغطة واحدة.'],
    'plan_expired'                 => ['title' => 'اشتراكك خلص', 'body' => 'اشتراك :plan في :gym خلص. جدده أو احجز يوم.'],
    'plans_expiring_digest'        => ['title' => 'اشتراكات بتخلص الأسبوع ده', 'body' => ':count اشتراكات بتخلص الأسبوع ده — :renewing منهم طلبوا تجديد.'],
    'membership_accepted'          => ['title' => 'بقيت عضو', 'body' => ':gym قبلك عضو.'],
    'membership_declined'          => ['title' => 'طلب العضوية اترفض', 'body' => ':gym رفض طلب العضوية.:reason'],

    // 5. التجميد
    'freeze_requested'             => ['title' => 'طلب تجميد', 'body' => ':trainee عايز يجمد :plan :days يوم من :from. الرسوم :fee ج.م كاش.'],
    'freeze_withdrawn'             => ['title' => 'طلب التجميد اتسحب', 'body' => ':trainee سحب طلب التجميد — مفيش حاجة مطلوبة منك.'],
    'freeze_confirmed'             => ['title' => 'التجميد اتأكد', 'body' => ':gym أكد تجميد :days يوم من :from. اشتراكك بقى بيخلص :until.'],
    'freeze_fee_recorded'          => ['title' => 'رسوم تجميد', 'body' => 'استلمت :fee ج.م — اتخصم :share ج.م من باقتك.'],
    'freeze_rejected'              => ['title' => 'طلب التجميد اترفض', 'body' => ':gym رفض التجميد.:reason لسه تقدر تجمد.'],
    'freeze_started'               => ['title' => 'التجميد بدأ', 'body' => ':plan في :gym متجمد لحد :until.'],
    'freeze_ending'                => ['title' => 'التجميد بيخلص بكرة', 'body' => 'التجميد بيخلص بكرة — روح الجيم وادفع :fee ج.م عشان يتفك التجميد.'],
    'unfreeze_requested'           => ['title' => 'طلب فك تجميد', 'body' => ':trainee عايز يفك تجميد :plan — حصّل :fee ج.م كاش وأكد.'],
    'unfreeze_confirmed'           => ['title' => 'التجميد اتفك', 'body' => ':gym أكد فك التجميد — اشتراكك رجع شغال لحد :until.'],
    'unfreeze_rejected'            => ['title' => 'فك التجميد اترفض', 'body' => ':gym رفض فك التجميد.:reason اشتراكك لسه متجمد.'],
    'freeze_awaiting_unfreeze'     => ['title' => 'التجميد خلص', 'body' => 'أيام التجميد خلصت — روح :gym وادفع :fee ج.م عشان اشتراكك يرجع يشتغل.'],
    'freeze_ended_early'           => ['title' => 'متدرب فك التجميد', 'body' => ':trainee فك التجميد بدري — الاشتراك رجع شغال.'],
    'plan_frozen_gym_closed'       => ['title' => ':gym قفل مؤقتًا', 'body' => 'اشتراكك متجمد ببلاش طول ما الجيم مقفول — ومش هيتحسب من التجميد بتاعك.'],
    'gym_reopened'                 => ['title' => ':gym فتح تاني', 'body' => 'اشتراكك رجع يشتغل وبقى بيخلص بعد :days يوم زيادة.'],

    // 6. بيع الاشتراك
    'market'                       => ['title' => 'اشتراكك اتعرض للبيع', 'body' => ':plan في :gym معروض بـ :price ج.م. هنقولك أول ما حد يحجزه.'],
    'resale_listed'                => ['title' => 'اشتراك اتعرض للبيع', 'body' => ':seller عرض :plan (بيخلص :until) بـ :price ج.م.'],
    'listing_trial_used'           => ['title' => 'حد بيجرب الجيم', 'body' => 'مشتري أخد زيارة تجربة في :gym على اشتراكك المعروض.'],
    'resale_trial'                 => ['title' => 'زيارة تجربة', 'body' => 'مشتري لاشتراك :seller عنده زيارة تجربة ببلاش — دخّله بالكود :code.'],
    'listing_reserved'             => ['title' => 'حد حجز اشتراكك', 'body' => ':buyer عرض :price ج.م. قابله في :gym — هتاخد :seller_net ج.م بعد الرسوم.'],
    'listing_reserved_buyer'       => ['title' => 'الاشتراك اتحجزلك', 'body' => 'يرجى التوجه لـ :gym ودفع الاشتراك — :buyer_total ج.م كاش. كودك :code.'],
    'resale_activated'             => ['title' => 'الاشتراك بقى بتاعك', 'body' => 'اشتراك :plan في :gym بقى بتاعك لحد :until.'],
    'resale_seller_payout'         => ['title' => 'اشتراكك اتباع', 'body' => 'استلم :seller_net ج.م من :gym.'],
    'resale_reserved'              => ['title' => 'بيع اشتراك جديد', 'body' => ':buyer بيشتري :plan بتاع :seller — :buyer_total ج.م من المشتري و:seller_net ج.م للبائع.'],
    'resale_buyer_paid'            => ['title' => 'المشتري دفع', 'body' => 'المشتري دفع في :gym. استلم الـ :seller_net ج.م بتوعك من الريسيبشن.'],
    'resale_completed_buyer'       => ['title' => 'الاشتراك بقى بتاعك', 'body' => ':plan في :gym بقى بتاعك لحد :until.'],
    'resale_completed_seller'      => ['title' => 'البيع خلص', 'body' => 'اشتراك :plan في :gym اتباع بـ :price ج.م.'],
    'resale_payout_confirm'                => ['title' => 'استلمت فلوسك؟', 'body' => ':gym بيقول إنه سلّمك :seller_net ج.م بتوع اشتراكك (:plan). افتح التطبيق وأكد إنك استلمت، أو قولنا لو ما استلمتش.'],
    'resale_payout_reminder'               => ['title' => 'استلمت الـ :seller_net ج.م؟', 'body' => 'البيع في :gym مش هيتقفل غير لما تأكد إنك استلمت فلوسك، أو تقولنا إنك ما استلمتش.'],
    'resale_payout_received'               => ['title' => 'البائع أكد الاستلام', 'body' => ':seller أكد إنه استلم :seller_net ج.م — البيع اتقفل.'],
    'resale_payout_disputed'               => ['title' => 'البائع بيقول ما استلمش', 'body' => ':seller بيقول إنه ما استلمش الـ :seller_net ج.م.:got:reason فريق GODGY هيتواصل معاكم.'],
    'resale_payout_settled_paid_seller'    => ['title' => 'البيع اتقفل', 'body' => 'راجعنا مع :gym والـ :seller_net ج.م اتسلّمت. لو ده مش صح كلّم الدعم.'],
    'resale_payout_settled_paid_gym'       => ['title' => 'المستحق اتقفل', 'body' => 'فريق GODGY قفل مستحق :seller (:seller_net ج.م) على إنه اتسلّم.'],
    'resale_payout_settled_unpaid_seller'  => ['title' => 'استلم فلوسك', 'body' => 'لسه ليك :owed ج.م عند :gym. أول ما يسلّمهم هنسألك تأكد.'],
    'resale_payout_settled_unpaid_gym'     => ['title' => 'سلّم البائع فلوسه', 'body' => 'فريق GODGY راجع ولقى إن :seller ما استلمش. سلّمه :owed ج.م وبعدين علّمها في مستحقات البائعين.'],
    'resale_fee_recorded'          => ['title' => 'عملية بيع', 'body' => 'البيع خلص — اتخصم :share ج.م من باقتك.'],
    'resale_cancelled_buyer'       => ['title' => 'البيع اتلغى', 'body' => 'بيع :plan في :gym اتلغى من الجيم.'],
    'resale_cancelled_seller'      => ['title' => 'البيع اتلغى', 'body' => 'بيع :plan بتاعك في :gym اتلغى من الجيم. اشتراكك رجع معروض تاني.'],
    'listing_withdrawn'            => ['title' => 'البائع سحب الإعلان', 'body' => 'البائع سحب :plan في :gym. متدفعش حاجة في الجيم.'],
    'listing_withdrawn_gym'        => ['title' => 'البائع سحب الإعلان', 'body' => ':seller سحب :plan اللي كان محجوز — الغي التسليم.'],

    // 7. قبول الجيم والفتح والقفل
    'gym_approved'                 => ['title' => 'جيمك اتقبل 🎉', 'body' => ':gym اتقبل — المتدربين يقدروا يلاقوه ويحجزوا دلوقتي.'],
    'gym_rejected'                 => ['title' => 'جيمك محتاج تعديلات', 'body' => '":reason" عدّل وابعت :gym تاني.'],
    'gym_status_changed'           => ['title' => ':gym :state', 'body' => ':by :state الجيم الساعة :time.'],
    'gym_suspended'                => ['title' => 'جيمك اتوقف', 'body' => 'فريق GODGY وقف :gym — كلم الدعم.'],
    'gym_left'                     => ['title' => ':gym خرج من GODGY', 'body' => ':gym مبقاش على GODGY. كلم الدعم بخصوص اشتراكك هناك.'],

    // 8. الباقة والفلوس
    'topup_approved'               => ['title' => 'الرصيد اتشحن', 'body' => 'اتضاف :credit ج.م. رصيدك دلوقتي :balance ج.م.'],
    'topup_rejected'               => ['title' => 'طلب الشحن اترفض', 'body' => 'ملقيناش التحويل رقم :reference.:reason ابعت طلب جديد.'],
    'balance_low'                  => ['title' => 'رصيدك قرب يخلص', 'body' => 'فاضل :balance ج.م (أقل من :threshold ج.م). اشحن عشان الحجوزات متقفش.'],
    'balance_empty'                => ['title' => 'الحجوزات وقفت', 'body' => 'رصيدك :balance ج.م — المتدربين مش هيقدروا يحجزوا في :gym لحد ما تشحن.'],
    'daily_summary'                => ['title' => 'ملخص النهارده في :gym', 'body' => ':entries دخول · :cash ج.م كاش · :commission ج.م عمولة · الرصيد :balance ج.م.'],
    'requests_waiting'             => ['title' => 'طلبات مستنياك', 'body' => ':count طلبات مستنياك: :list.'],

    // 9. العروض والإعلانات
    'offer'                        => ['title' => 'عروض النهارده في :gym', 'body' => ':service بـ :price ج.م بدل :regular:more — النهارده بس.'],
    'offer_expired'                => ['title' => 'العرض خلص', 'body' => 'عروض النهارده خلصت — جالك منها :bookings حجز.'],
    'offer_live'                   => ['title' => 'عروضك نزلت', 'body' => 'اتأكدنا من التحويل — :count عروض نازلة لحد :until.'],
    'offer_rejected'               => ['title' => 'عروضك اترفضت', 'body' => ':count عروض متنشرتش.:reason'],
    'ad_live'                      => ['title' => 'إعلانك نزل', 'body' => '":title" نازل :days يوم، لحد :until.'],
    'ad_rejected'                  => ['title' => 'إعلانك اترفض', 'body' => '":title" متنشرش.:reason'],
    'ad_rejected_refunded'         => ['title' => 'إعلانك اترفض', 'body' => '":title" متنشرش.:reason رجعنا :fee ج.م لباقتك.'],
    'ad_expiring'                  => ['title' => 'إعلانك بيخلص النهارده', 'body' => '":title" هيقف الليلة.'],

    // 10. التقييمات
    'review_received'              => ['title' => 'تقييم جديد', 'body' => ':stars من :trainee:comment'],

    // 11. الموظفين والحساب
    'welcome'                      => ['title' => 'أهلاً بيك في GODGY', 'body' => 'دوّر على جيم قريب منك، احجز ميعاد النهارده أو بكرة وادفع كاش في الريسيبشن.'],
    'welcome_owner'                => ['title' => 'أهلاً بيك في GODGY', 'body' => 'الخطوة الجاية: ضيف جيمك — الخدمات والأسعار والصور — وابعته للمراجعة.'],
    'staff_permissions_changed'    => ['title' => 'صلاحياتك اتغيرت', 'body' => ':owner غيّر اللي تقدر تعمله في :gym.'],
    'staff_removed'                => ['title' => 'اتشلت من فريق :gym', 'body' => 'إنت مبقتش بتشتغل على :gym في GODGY.'],
    'ticket_replied'               => ['title' => 'الدعم رد عليك', 'body' => 'رد على رسالتك: :subject'],

    // 12. قائمة شغل الإدارة
    'admin' => [
        'gym_submitted'         => ['title' => 'جيم مستني المراجعة', 'body' => ':gym (:area) من :owner — :services خدمات، :photos صور. المهلة 24 ساعة.'],
        'gym_resubmitted'       => ['title' => 'جيم اتبعت تاني', 'body' => ':gym اتعدّل بعد الرفض (":reason") ورجع للمراجعة.'],
        'gym_closed'            => ['title' => 'جيم قفل', 'body' => ':gym قفل — :plans اشتراك اتجمد، :bookings حجز النهارده/بكرة.'],
        'topup_requested'       => ['title' => 'طلب شحن رصيد', 'body' => ':gym (:owner) — :package بـ :amount ج.م عن طريق :method، رقم التحويل :reference. المهلة 4 ساعات.'],
        'balance_low'           => ['title' => 'جيم رصيده قليل', 'body' => ':gym: :balance ج.م (الحد :threshold ج.م).'],
        'balance_empty'         => ['title' => 'جيم وقف الحجز', 'body' => 'رصيد :gym خلص الساعة :time (:balance ج.م).'],
        'cash_disputed'         => ['title' => 'نزاع محتاج مراجعة', 'body' => 'حجز رقم :booking في :gym — :amount ج.م، عمولة :commission ج.م رجعت للباقة.:reason'],
        'resale_cancelled'      => ['title' => 'بيع اتلغى بعد الدفع', 'body' => 'بيع رقم :sale لـ :plan في :gym اتلغى عند خطوة :step — اتأكد إن :buyer رجعله فلوسه.'],
        'resale_payout_disputed'=> ['title' => 'بائع ما استلمش فلوسه', 'body' => 'بيع رقم :sale في :gym: ‏:seller بيقول إنه ما استلمش الـ :seller_net ج.م. ‏:state:got:reason'],
        'resale_payout_late'    => ['title' => 'مستحق بائع لسه مفتوح', 'body' => 'بيع رقم :sale في :gym، ‏:seller_net ج.م لـ :seller: ‏:state.'],
        'ad_submitted'          => ['title' => 'إعلان مستني المراجعة', 'body' => '":title" من :author — :days يوم، :fee ج.م.'],
        'ad_submitted_transfer' => ['title' => 'إعلان مستني المراجعة', 'body' => '":title" من :author — :days يوم، :fee ج.م (تحويل يدوي رقم :reference — اتأكد منه).'],
        'offer_submitted_transfer' => ['title' => 'عروض مستنية المراجعة', 'body' => ':gym — :count عروض، :days يوم، :fee ج.م بـ:method (رقم التحويل :reference — اتأكد منه).'],
        'ad_reported'           => ['title' => 'إعلان عليه بلاغ', 'body' => '":title" عليه بلاغ: ":reason". :count بلاغ لحد دلوقتي.'],
        'review_low'            => ['title' => 'تقييم ضعيف', 'body' => ':gym خد نجمة واحدة:comment — المتوسط :average.'],
        'support_message'       => ['title' => 'رسالة دعم جديدة', 'body' => ':name — :subject: ":message"'],
        'account_deleted'       => ['title' => 'مالك جيم مسح حسابه', 'body' => ':owner (:gym) — رصيد :balance ج.م، :plans اشتراك شغال، :bookings حجز. محتاج متابعة.'],
    ],

    // أسماء أنواع قائمة الإدارة (للفلتر)
    'queue_types' => [
        'gym_submitted' => 'مراجعة جيم', 'gym_resubmitted' => 'جيم اتبعت تاني', 'gym_closed' => 'جيم قفل',
        'topup_requested' => 'طلبات الشحن', 'balance_low' => 'رصيد قليل', 'balance_empty' => 'رصيد خلص',
        'cash_disputed' => 'النزاعات', 'resale_cancelled' => 'بيع اتلغى', 'resale_payout_disputed' => 'بائع ما استلمش', 'resale_payout_late' => 'مستحقات متأخرة', 'ad_submitted' => 'إعلانات للمراجعة',
        'offer_submitted' => 'عروض للمراجعة', 'ad_reported' => 'إعلانات عليها بلاغ', 'review_low' => 'تقييمات ضعيفة', 'account_deleted' => 'حسابات اتمسحت', 'support_message' => 'رسائل الدعم',
    ],
];
