<?php

namespace App\Services\Translation;

/** One service that turns English text into Bangla. Each engine has its own class. */
interface TranslationProvider
{
    /**
     * The Bangla text of an English text. $asHtml says whether the text holds HTML tags, which must come back intact.
     *
     * @throws \Throwable when the service cannot answer; the caller reports it.
     */
    public function translate(string $text, bool $asHtml): string;
}
