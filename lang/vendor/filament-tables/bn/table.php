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
    // "সিলেক্ট" for choosing, in the owner's words (2026-12-27).
    'fields' => [
        'bulk_select_page' => [
            'label' => 'একসাথে কাজ করার জন্য সব আইটেম সিলেক্ট বা বাদ দিন।',
        ],
        'bulk_select_record' => [
            'label' => 'একসাথে কাজ করার জন্য :key আইটেম সিলেক্ট বা বাদ দিন।',
        ],
        'bulk_select_group' => [
            'label' => 'একসাথে কাজ করার জন্য :title গ্রুপ সিলেক্ট বা বাদ দিন।',
        ],
    ],
    'selection_indicator' => [
        'selected_count' => '১টি রেকর্ড সিলেক্ট করা|:countটি রেকর্ড সিলেক্ট করা',
        'actions' => [
            'select_all' => [
                'label' => 'সব সিলেক্ট করুন (:count)',
            ],
            'deselect_all' => [
                'label' => 'সব সিলেক্ট বাতিল করুন',
            ],
        ],
    ],
    'loading' => 'লোড হচ্ছে...',
    'result_count' => '{0} কোনো ফলাফল নেই|{1} :count টি ফলাফল|[2,*] :count টি ফলাফল',
];
