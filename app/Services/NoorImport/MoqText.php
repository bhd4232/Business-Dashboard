<?php

namespace App\Services\NoorImport;

/**
 * Reads the minimum order quantity from the old site's free text ("10 pcs", "Min. 5 sets", "১০ পিস", "10-50 pcs").
 *
 * The ERP's `moq` is a whole number. Only a text that is a number, with at most the word "minimum" in front and a plain
 * quantity word (pcs, sets, panels ...) after it, is read. Anything else ("1 container (400 pcs)", "20ft container",
 * "On request") is NOT guessed at: it returns null and the import lists it. A range reads as its lower end.
 */
final class MoqText
{
    private const DIGITS = ['০' => '0', '১' => '1', '২' => '2', '৩' => '3', '৪' => '4', '৫' => '5', '৬' => '6', '৭' => '7', '৮' => '8', '৯' => '9'];

    /** Words that may follow the number: they say what is counted, not how it is packed. */
    private const UNITS = ['pcs', 'pc', 'piece', 'pieces', 'unit', 'units', 'set', 'sets', 'panel', 'panels', 'module', 'modules', 'nos', 'no', 'qty', 'পিস', 'টি', 'টা', 'সেট', 'প্যানেল'];

    /** The most the ERP's unsigned integer column holds. */
    private const MAX = 4294967295;

    public static function read(?string $text): ?int
    {
        $text = trim(strtr((string) $text, self::DIGITS));

        // "1,000" is a thousand; "10, 20" is not a number we can read.
        $text = (string) preg_replace('/(?<=\d),(?=\d{3}(?!\d))/', '', $text);

        $matched = preg_match(
            '/^(?:min(?:imum)?\.?(?:\s*order)?(?:\s*(?:qty|quantity))?\s*[:\-]?\s*)?(\d+)(?:\s*(?:-|–|—|to)\s*\d+)?\s*\+?\s*(.*)$/iu',
            $text,
            $parts,
        );

        if ($matched !== 1) {
            return null;
        }

        $unit = mb_strtolower(trim($parts[2], " .\t"));

        if ($unit !== '' && ! in_array($unit, self::UNITS, true)) {
            return null;
        }

        $number = (int) $parts[1];

        return $number >= 1 && $number <= self::MAX ? $number : null;
    }
}
