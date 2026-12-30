<?php

// Keys missing from Filament's own Bangla pack (owner request 2026-11-16); merged over the package file.
return [
    'color_picker' => [
        'panel_label' => 'রং বাছাইকারী',
    ],
    'date_time_picker' => [
        'month_select' => [
            'label' => 'মাস',
        ],
        'year_input' => [
            'label' => 'বছর',
        ],
        'hour_input' => [
            'label' => 'ঘণ্টা',
        ],
        'minute_input' => [
            'label' => 'মিনিট',
        ],
        'second_input' => [
            'label' => 'সেকেন্ড',
        ],
    ],
    'file_upload' => [
        'actions' => [
            'download' => [
                'label' => 'ডাউনলোড',
            ],
            'open' => [
                'label' => 'নতুন ট্যাবে খুলুন',
            ],
        ],
        'editor' => [
            'label' => 'ছবি সম্পাদক',
        ],
    ],
    'key_value' => [
        'columns' => [
            'actions' => [
                'label' => 'অ্যাকশন',
            ],
            'reorder' => [
                'label' => 'ক্রম পরিবর্তন',
            ],
        ],
    ],
    'repeater' => [
        'columns' => [
            'actions' => [
                'label' => 'অ্যাকশন',
            ],
            'reorder' => [
                'label' => 'ক্রম পরিবর্তন',
            ],
        ],
    ],
    'rich_editor' => [
        'toolbar' => [
            'label' => 'এডিটর টুলবার',
        ],
    ],
    'checkbox_list' => [
        'actions' => [
            'select_all' => [
                'label' => 'সব সিলেক্ট করুন',
            ],
            'deselect_all' => [
                'label' => 'সব সিলেক্ট বাতিল করুন',
            ],
        ],
    ],
    'modal_table_select' => [
        'actions' => [
            'select' => [
                'label' => 'সিলেক্ট',
                'actions' => [
                    'select' => [
                        'label' => 'সিলেক্ট করুন',
                    ],
                ],
            ],
        ],
    ],
    'select' => [
        // "সিলেক্ট" for choosing, in the owner's words (2026-12-27).
        'placeholder' => 'একটি অপশন সিলেক্ট করুন',
        'max_items_message' => 'সর্বোচ্চ :count টি সিলেক্ট করা যাবে।',
        'actions' => [
            'clear' => [
                'label' => 'সিলেক্ট মুছুন',
            ],
            'remove_option' => [
                'label' => ':label সরান',
            ],
            // Filament's "সম্পাদন" (carrying out) is not editing.
            'edit_option' => [
                'label' => 'সম্পাদনা',
                'modal' => ['heading' => 'সম্পাদনা করুন'],
            ],
        ],
        'search_label' => 'খুঁজুন',
    ],
    'tags_input' => [
        'tag_added' => 'যোগ হয়েছে: :tag',
        'tag_removed' => 'সরানো হয়েছে: :tag',
    ],
    'builder' => [
        'actions' => [
            'edit' => [
                'label' => 'সম্পাদনা',
                'modal' => ['heading' => 'ব্লক সম্পাদনা করুন'],
            ],
        ],
    ],
];
