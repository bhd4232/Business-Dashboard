<?php

namespace App\Services\Email\Inbox;

/** A Suggest reply limit said no; carries the log status (EmailAiRun::BLOCKED_*) and the words for the person. */
class SuggestionBlocked extends \RuntimeException
{
    public function __construct(public readonly string $status, string $message)
    {
        parent::__construct($message);
    }
}
