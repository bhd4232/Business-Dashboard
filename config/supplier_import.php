<?php

/*
|--------------------------------------------------------------------------
| Supplier import sources
|--------------------------------------------------------------------------
|
| The browser extension only reads the page the owner has open; the server
| never fetches a marketplace page. This file is the allow-list for both the
| captured page URL and the media hosts the ERP may download from.
|
| Each source is a key the extension sends as `source`; `pages` are matched
| as the domain itself or a subdomain, and `media` the same way. Add a new
| marketplace here and a matching extractor in browser-extension/content.js.
|
*/

return [
    'sources' => [
        'alibaba' => [
            'label' => 'Alibaba',
            'pages' => ['alibaba.com'],
            'media' => ['alicdn.com', 'alibaba.com', 'taobao.com', 'tbcdn.cn', '126.net'],
            'default_currency' => 'USD',
            'default_moq' => 1,
        ],

        '1688' => [
            'label' => '1688',
            'pages' => ['1688.com'],
            'media' => ['alicdn.com', '1688.com', 'taobao.com', 'tbcdn.cn', '126.net'],
            'default_currency' => 'CNY',
            'default_moq' => 1,
        ],

        'amazon' => [
            'label' => 'Amazon',
            'pages' => [
                'amazon.com',
                'amazon.ae',
                'amazon.co.uk',
                'amazon.de',
                'amazon.in',
            ],
            'media' => [
                'media-amazon.com',
                'ssl-images-amazon.com',
                'images-amazon.com',
            ],
            'default_currency' => 'USD',
            'default_moq' => 1,
        ],
    ],
];
