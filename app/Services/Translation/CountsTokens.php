<?php

namespace App\Services\Translation;

/** An engine that is an AI model says how many tokens its last answer used, for the AI usage log. */
interface CountsTokens
{
    /** @return array<string, mixed> the provider's "usage" object, or [] */
    public function lastUsage(): array;
}
