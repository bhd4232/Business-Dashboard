<?php

namespace App\Services\Email\Inbox\Imap;

/** The mail server refused something, or the connection broke. The message is safe to show to staff (it never holds the password). */
class ImapException extends \RuntimeException {}
