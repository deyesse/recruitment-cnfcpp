<?php

return [

    'label' => 'إعداد FortiToken Mobile',

    'modal' => [

        'heading' => 'إعداد المصادقة الثنائية عبر FortiToken Mobile',

        'description' => <<<'BLADE'
            ستحتاج إلى تطبيق <strong>FortiToken Mobile</strong> (<x-filament::link href="https://apps.apple.com/app/fortitoken-mobile/id500037638" target="_blank">iOS</x-filament::link>، <x-filament::link href="https://play.google.com/store/apps/details?id=com.fortinet.android.ftm" target="_blank">Android</x-filament::link>) لإكمال هذه العملية وتأمين حسابك الإداري.
            BLADE,

        'content' => [

            'qr_code' => [

                'instruction' => 'امسح رمز الاستجابة السريعة (QR Code) التالي باستخدام تطبيق <span dir="ltr">FortiToken Mobile</span>:',

                'alt' => 'رمز الاستجابة السريعة لتطبيق FortiToken Mobile',

            ],

            'text_code' => [

                'instruction' => 'أو أدخل هذا المفتاح السري يدوياً في تطبيق <span dir="ltr">FortiToken Mobile</span>:',

                'messages' => [
                    'copied' => 'تم النسخ',
                ],

            ],

            'recovery_codes' => [

                'instruction' => 'يرجى حفظ رموز الاسترداد الاحتياطية التالية في مكان آمن. سيتم عرضها مرة واحدة فقط، وكل رمز صالح للاستعمال مرة واحدة عند فقدان الوصول إلى FortiToken Mobile:',

            ],

        ],

        'form' => [

            'code' => [

                'label' => 'أدخل الرمز المكون من 6 أرقام الظاهر في FortiToken Mobile',

                'validation_attribute' => 'رمز FortiToken',

                'below_content' => 'ستحتاج إلى إدخال الرمز المكون من 6 أرقام من تطبيق FortiToken Mobile في كل مرة تقوم فيها بتسجيل الدخول إلى لوحة الإدارة.',

                'messages' => [

                    'invalid' => 'الرمز المُدخل من FortiToken غير صحيح.',

                ],

            ],

        ],

        'actions' => [

            'submit' => [
                'label' => 'تفعيل FortiToken Mobile',
            ],

        ],

    ],

    'notifications' => [

        'enabled' => [
            'title' => 'تم تفعيل المصادقة الثنائية عبر FortiToken Mobile بنجاح',
        ],

    ],

];
