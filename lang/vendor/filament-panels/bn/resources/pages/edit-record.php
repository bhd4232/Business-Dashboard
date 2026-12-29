<?php

// Filament's Bangla calls the save button of every edit page "সম্পাদন করুন" (edit), which reads as if nothing was
// saved yet and there is something else to open, and writes "সম্পাদন" (carrying out) where "সম্পাদনা" (editing) is
// meant. Only the words that differ are listed; the rest stays Filament's.

return [
    'title' => ':label সম্পাদনা',
    'breadcrumb' => 'সম্পাদনা',
    'content' => [
        'tab' => [
            'label' => 'সম্পাদনা',
        ],
    ],
    'form' => [
        'actions' => [
            'save' => [
                'label' => 'পরিবর্তন সংরক্ষণ করুন',
            ],
        ],
    ],
    'notifications' => [
        'saved' => [
            'title' => 'সংরক্ষণ করা হয়েছে',
        ],
    ],
];
