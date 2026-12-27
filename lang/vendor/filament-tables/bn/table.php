<?php

// Keys missing from Filament's own Bangla pack (owner request 2026-11-16); merged over the package file.
return [
    'column_manager' => [
        'actions' => [
            'reorder' => [
                'label' => 'কলামের ক্রম পরিবর্তন',
            ],
        ],
    ],
    'columns' => [
        'select' => [
            'placeholder' => 'একটি অপশন সিলেক্ট করুন',
        ],
        'icon' => [
            'boolean' => [
                'true' => 'হ্যাঁ',
                'false' => 'না',
            ],
        ],
    ],
    'actions' => [
        'reorder_record' => [
            'label' => 'আইটেম :key-এর ক্রম পরিবর্তন',
        ],
        'toggle_record_content' => [
            'label' => 'আইটেম :key খুলুন/বন্ধ করুন',
        ],
    ],
    'loading' => 'লোড হচ্ছে...',
    'result_count' => '{0} কোনো ফলাফল নেই|{1} :count টি ফলাফল|[2,*] :count টি ফলাফল',
];
