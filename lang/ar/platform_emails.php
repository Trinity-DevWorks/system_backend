<?php

declare(strict_types=1);

/*
| النصوص الافتراضية لرسائل المنصة (الحساب). يمكن لمسؤولي المنصة تعديلها من
| الإعدادات ← البريد الإلكتروني. المتغيرات: {name} {platform} {minutes}.
| يُضاف زر إعادة التعيين تحت النص تلقائيًا.
*/

return [
    'templates' => [
        'password_reset' => [
            'subject' => 'إعادة تعيين كلمة مرور {platform}',
            'body' => "مرحبًا {name}،\n\nتلقّينا طلبًا لإعادة تعيين كلمة مرور حسابك في {platform}. استخدم الزر أدناه لاختيار كلمة مرور جديدة.\n\nتنتهي صلاحية الرابط خلال {minutes} دقيقة. إذا لم تطلب ذلك، يمكنك تجاهل هذه الرسالة: ستبقى كلمة المرور كما هي.\n\nفريق {platform}",
        ],
    ],

    'action_password_reset' => 'إعادة تعيين كلمة المرور',
    'action_open' => 'فتح :platform',
    'announcement_subject' => 'أخبار من :platform',
    'link_fallback' => 'إذا لم يعمل الزر، انسخ هذا الرابط إلى المتصفح:',
    'sent_by' => 'أُرسلت من :platform',

    'test_subject' => 'رسالة تجريبية من :platform',
    'test_body' => "هذه رسالة تجريبية من :platform.\n\nإذا وصلتك، فإن صندوق بريد المنصة يعمل ويمكن إرسال رسائل الحساب (مثل إعادة تعيين كلمة المرور).",

    // تنبيهات صحة النظام (لمسؤولي المنصة؛ تُرسل بالإنجليزية).
    'health' => [
        'subject_problems' => '{1} [:platform] صحة النظام: مشكلة واحدة|[2,*] [:platform] صحة النظام: :count مشكلات',
        'subject_recovered' => '[:platform] صحة النظام: عاد كل شيء إلى طبيعته',
        'subject_test' => '[:platform] صحة النظام: تنبيه تجريبي',
        'intro' => 'فحص صحة النظام في :platform بتاريخ :time.',
        'intro_test' => 'هذا تنبيه تجريبي من :platform (:time). التنبيهات الحقيقية تبدو هكذا.',
        'all_ok' => 'كل شيء يعمل الآن.',
        'heading_new' => 'مشكلات جديدة:',
        'heading_red_now' => 'باللون الأحمر الآن:',
        'heading_still' => 'لم تُحل بعد:',
        'heading_recovered' => 'عادت إلى طبيعتها:',
        'footer' => 'افتح صفحة صحة النظام لمزيد من التفاصيل.',
        'action' => 'فتح صحة النظام',
        'detail_queue' => 'أقدم مهمة منتظرة منذ :minutes دقيقة، والمنتظر :pending',
        'detail_scheduler' => 'آخر تشغيل منذ :minutes دقيقة',
        'detail_scheduler_never' => 'لم يعمل',
        'detail_failed_jobs' => 'فشلت :count مهمة خلال آخر 24 ساعة',
        'detail_disk' => 'ممتلئ بنسبة :percent%',
        'detail_realtime' => 'الخادم :address غير متاح',
        'detail_app' => 'وضع التصحيح مفعّل في بيئة الإنتاج',
        'checks' => [
            'database' => 'قاعدة البيانات',
            'redis' => 'Redis',
            'queue' => 'المهام في الخلفية (الطابور)',
            'scheduler' => 'المجدول',
            'failed_jobs' => 'المهام الفاشلة',
            'mail' => 'البريد',
            'realtime' => 'التحديثات المباشرة',
            'disk' => 'مساحة القرص',
            'app' => 'التطبيق',
        ],
    ],
];
