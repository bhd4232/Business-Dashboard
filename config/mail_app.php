<?php

/*
 * ZamZam Mail, the staff email Android app (docs/mail-android-app-plan.md).
 * See App\Support\MailApp.
 */
return [

    /*
     * Inside the mail app the customer panel of a conversation shows details as
     * text only: no links to the customer, order, lead or chat pages and no
     * Create order / Create lead / Link to order buttons, because those pages
     * are not part of that app. Set to true to show them again.
     */
    'erp_links' => (bool) env('MAIL_APP_ERP_LINKS', false),

];
