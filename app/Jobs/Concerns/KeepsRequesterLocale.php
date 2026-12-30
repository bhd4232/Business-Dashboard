<?php

namespace App\Jobs\Concerns;

use Closure;

/**
 * A queue worker has no session, so a job remembers the language of the person
 * who asked and writes its messages and notifications in it.
 */
trait KeepsRequesterLocale
{
    public ?string $locale = null;

    protected function rememberLocale(): void
    {
        $this->locale = app()->getLocale();
    }

    protected function inRequesterLocale(Closure $work): void
    {
        $previous = app()->getLocale();
        app()->setLocale($this->locale ?: $previous);

        try {
            $work();
        } finally {
            app()->setLocale($previous);
        }
    }
}
