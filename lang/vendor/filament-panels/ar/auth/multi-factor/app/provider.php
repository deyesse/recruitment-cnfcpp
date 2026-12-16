<?php

return [

    'management_schema' => [

        'actions' => [

            'label' => 'المصادقة الثنائية (FortiToken Mobile)',

            'below_content' => 'استخدم تطبيق FortiToken Mobile على هاتفك لتوليد رمز التحقق المؤقت (6 أرقام) عند كل تسجيل دخول.',

            'messages' => [
                'enabled' => 'مفعل (FortiToken)',
                'disabled' => 'معطل',
            ],

        ],

    ],

    'login_form' => [

        'label' => 'استخدم رمزاً من تطبيق FortiToken Mobile',

        'code' => [

            'label' => 'أدخل الرمز المكون من 6 أرقام من تطبيق FortiToken Mobile',

            'validation_attribute' => 'رمز FortiToken',

            'actions' => [

                'use_recovery_code' => [
                    'label' => 'استخدم رمز الاسترداد الاحتياطي بدلاً من ذلك',
                ],

            ],

            'messages' => [

                'invalid' => 'رمز FortiToken الذي أدخلته غير صالح أو منتهي الصلاحية.',

            ],

        ],

        'recovery_code' => [

            'label' => 'أو أدخل رمز الاسترداد الاحتياطي (صالح لمرة واحدة)',

            'validation_attribute' => 'رمز الاسترداد',

            'messages' => [

                'invalid' => 'رمز الاسترداد الذي أدخلته غير صالح.',

            ],

        ],

    ],

];
