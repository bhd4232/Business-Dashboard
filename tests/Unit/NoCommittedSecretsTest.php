<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;

/**
 * Audit SEC-03: a live Meta token was once committed inside a workflow export.
 * This looks at every tracked text file for the shapes real credentials have,
 * so the next one fails the build instead of reaching the repository.
 */
class NoCommittedSecretsTest extends TestCase
{
    /** Shapes of real credentials. Placeholders and test keys do not match these. */
    private const PATTERNS = [
        'Meta access token' => '/\bEAA[A-Za-z0-9]{60,}/',
        'private key' => '/-----BEGIN (?:RSA |EC |DSA |OPENSSH )?PRIVATE KEY-----/',
        'AWS access key' => '/\bAKIA[0-9A-Z]{16}\b/',
        'GitHub token' => '/\bgh[pousr]_[A-Za-z0-9]{36,}\b/',
        'Slack token' => '/\bxox[abpr]-[A-Za-z0-9-]{20,}/',
        'Stripe live key' => '/\b[sr]k_live_[A-Za-z0-9]{20,}/',
        'Google API key' => '/\bAIza[0-9A-Za-z_-]{35}\b/',
    ];

    public function test_no_tracked_file_holds_something_shaped_like_a_live_credential(): void
    {
        $root = dirname(__DIR__, 2);
        exec('git -C '.escapeshellarg($root).' ls-files -z 2>/dev/null', $output, $status);

        if ($status !== 0 || $output === []) {
            $this->markTestSkipped('Not a git checkout.');
        }

        $found = [];

        foreach (explode("\0", implode("\n", $output)) as $file) {
            $path = $root.'/'.$file;

            if ($file === '' || $file === 'tests/Unit/NoCommittedSecretsTest.php' || ! is_file($path) || filesize($path) > 3_000_000) {
                continue;
            }

            $contents = (string) file_get_contents($path);

            if (str_contains(substr($contents, 0, 8000), "\0")) {
                continue; // binary
            }

            foreach (self::PATTERNS as $name => $pattern) {
                // Tests sign with throwaway keys made for the test.
                if ($name === 'private key' && str_starts_with($file, 'tests/')) {
                    continue;
                }

                if (preg_match($pattern, $contents) === 1) {
                    $found[] = "{$file}: {$name}";
                }
            }
        }

        $this->assertSame([], $found, 'Move these values to an encrypted setting or an environment variable, and revoke them.');
    }
}
