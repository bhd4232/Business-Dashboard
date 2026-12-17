<?php

/*
 * IMS v2 server settings (IMS-V2/TRD.md §7). Business settings live in the
 * office's IMS settings page, not here.
 */
return [
    // Tesseract OCR for reading NID cards on this server (packages
    // tesseract-ocr + tesseract-ocr-ben). When it is missing, staff check
    // KYC pictures by hand.
    'tesseract_path' => env('IMS_TESSERACT_PATH', 'tesseract'),

    // Android app links: the Android app's package name and the SHA-256 fingerprint(s) of its
    // release signing certificate (comma separated). Served at /.well-known/assetlinks.json so an
    // invite link opens the app instead of Chrome. Empty fingerprint = file answers 404.
    'android_package' => env('IMS_ANDROID_PACKAGE', 'com.zamzamint.app'),
    'android_cert_sha256' => env('IMS_ANDROID_CERT_SHA256', ''),

    // Short server-side cache (seconds) for GET /api/v1/app/office/home to avoid
    // repeating multi-company summary queries on rapid tab switches. Set 0 to disable.
    'mobile_home_cache_seconds' => (int) env('IMS_MOBILE_HOME_CACHE_SECONDS', 20),

    // The IMS app's web version (ZamZam One for iPhone) is served at /zamzam-one/ (WEB-IPHONE-PLAN.md §5b). The hosts
    // that serve it, comma separated (for example app.zamzamint.com); empty = every host of this server.
    'web_app_hosts' => env('IMS_WEB_APP_HOSTS', ''),
];
