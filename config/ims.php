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
    'android_package' => env('IMS_ANDROID_PACKAGE', 'com.zamzamint.invest'),
    'android_cert_sha256' => env('IMS_ANDROID_CERT_SHA256', ''),
];
