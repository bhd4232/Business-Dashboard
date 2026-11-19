<?php

namespace App\Services\Translation;

use RuntimeException;

/** The instructions the AI models translate by, and the clean-up of what they answer. */
final class TranslationPrompt
{
    public static function instructions(bool $asHtml): string
    {
        return implode(' ', [
            'You translate the text of an online shop from English into Bangla (Bengali script).',
            'Translate the meaning exactly. Do not add, remove, summarise or explain anything.',
            'Keep numbers, prices, units, model numbers, codes and brand names unchanged.',
            'Write natural, clear Bangla that a shopper understands.',
            $asHtml
                ? 'The text is HTML. Keep every tag and attribute exactly as it is and translate only the text between the tags.'
                : 'The text is plain text. Answer with plain text and no HTML.',
            'Answer with the Bangla translation only: no quotes, no notes and no markdown code fence.',
        ]);
    }

    /** The answer of a model as the Bangla text. A model sometimes wraps it in a code fence, which is removed. */
    public static function clean(mixed $output): string
    {
        $text = is_string($output) ? trim($output) : '';

        if (preg_match('/\A```[a-zA-Z]*\s*(.*?)\s*```\z/s', $text, $match) === 1) {
            $text = trim($match[1]);
        }

        if ($text === '') {
            throw new RuntimeException('The AI model returned no text.');
        }

        return $text;
    }
}
