<?php

namespace Tests\Feature;

use DOMDocument;
use DOMElement;
use Tests\TestCase;

class ImsAppStringsParityTest extends TestCase
{
    private const EN_PATH = 'ims-app/app/src/main/res/values/strings.xml';

    private const BN_PATH = 'ims-app/app/src/main/res/values-bn/strings.xml';

    public function test_english_and_bangla_strings_have_identical_keys(): void
    {
        $en = $this->loadStrings(base_path(self::EN_PATH));
        $bn = $this->loadStrings(base_path(self::BN_PATH));

        $missingInBn = array_values(array_diff(array_keys($en), array_keys($bn)));
        $extraInBn = array_values(array_diff(array_keys($bn), array_keys($en)));

        $this->assertSame([], $missingInBn, 'Missing in values-bn/strings.xml: '.implode(', ', $missingInBn));
        $this->assertSame([], $extraInBn, 'Extra in values-bn/strings.xml (missing in values/strings.xml): '.implode(', ', $extraInBn));
    }

    public function test_placeholders_match_across_english_and_bangla(): void
    {
        $en = $this->loadStrings(base_path(self::EN_PATH));
        $bn = $this->loadStrings(base_path(self::BN_PATH));

        $mismatches = [];

        foreach ($en as $name => $enValue) {
            if (! array_key_exists($name, $bn)) {
                continue;
            }

            $enPlaceholders = $this->extractPlaceholders($enValue);
            $bnPlaceholders = $this->extractPlaceholders($bn[$name]);

            if ($enPlaceholders !== $bnPlaceholders) {
                $mismatches[] = sprintf(
                    '%s (en: [%s], bn: [%s])',
                    $name,
                    implode(', ', $enPlaceholders),
                    implode(', ', $bnPlaceholders),
                );
            }
        }

        $this->assertSame([], $mismatches, 'Placeholder mismatches between en and bn: '.implode('; ', $mismatches));
    }

    public function test_no_string_is_empty_in_either_language(): void
    {
        $empty = [];

        foreach (['en' => self::EN_PATH, 'bn' => self::BN_PATH] as $lang => $relativePath) {
            foreach ($this->loadStrings(base_path($relativePath)) as $name => $value) {
                if (trim($value) === '') {
                    $empty[] = "{$lang}:{$name}";
                }
            }
        }

        $this->assertSame([], $empty, 'Empty Android string values: '.implode(', ', $empty));
    }

    public function test_english_strings_have_no_unescaped_apostrophes(): void
    {
        $en = $this->loadStrings(base_path(self::EN_PATH));
        $unescaped = [];

        foreach ($en as $name => $value) {
            // Double-quoted Android string resources may contain unescaped apostrophes, otherwise they must be \'.
            $trimmed = trim($value);
            if (str_starts_with($trimmed, '"') && str_ends_with($trimmed, '"')) {
                continue;
            }

            if (preg_match("/(?<!\\\\)'/", $value) === 1) {
                $unescaped[] = "{$name} => {$value}";
            }
        }

        $this->assertSame([], $unescaped, 'Unescaped apostrophes in values/strings.xml: '.implode('; ', $unescaped));
    }

    /** @return array<string, string> */
    private function loadStrings(string $path): array
    {
        $this->assertFileExists($path);

        $dom = new DOMDocument;
        $loaded = $dom->load($path);
        $this->assertTrue($loaded, "Failed to parse XML file: {$path}");

        $strings = [];

        foreach ($dom->getElementsByTagName('string') as $node) {
            if (! $node instanceof DOMElement) {
                continue;
            }

            $name = $node->getAttribute('name');
            $this->assertNotSame('', $name, "Found <string> without a name attribute in {$path}");
            $strings[$name] = $node->textContent;
        }

        return $strings;
    }

    /** @return list<string> */
    private function extractPlaceholders(string $value): array
    {
        preg_match_all('/%(?:\d+\$)?[sdfxXeEgGaAcbBhH]/', $value, $matches);
        $placeholders = $matches[0] ?? [];
        sort($placeholders);

        return $placeholders;
    }
}
