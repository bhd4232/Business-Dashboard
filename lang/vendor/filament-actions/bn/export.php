<?php

// "সিলেক্ট" for choosing, in the owner's words (2026-12-27); merged over the package file.
return [
    'modal' => [
        'form' => [
            'columns' => [
                'actions' => [
                    'select_all' => [
                        'label' => 'সব সিলেক্ট করুন',
                    ],
                    'deselect_all' => [
                        'label' => 'সব সিলেক্ট বাতিল করুন',
                    ],
                ],
            ],
        ],
    ],
    'notifications' => [
        'no_columns' => [
            'title' => 'কোনো কলাম সিলেক্ট করা হয়নি',
            'body' => 'এক্সপোর্টের জন্য অন্তত একটি কলাম সিলেক্ট করতে হবে।',
        ],
    ],
];
