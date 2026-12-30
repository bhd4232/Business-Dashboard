<?php

namespace Tests\Unit;

use App\Support\SecretScrubber;
use PHPUnit\Framework\TestCase;

class SecretScrubberTest extends TestCase
{
    public function test_it_takes_tokens_and_keys_out_of_urls_json_and_headers(): void
    {
        $text = 'cURL error 28 for https://graph.facebook.com/v25.0/act_1?fields=name&access_token=EAAB1234567890abcdefghijklmnop&limit=2 '
            .'and {"client_secret":"s3cretvalue"} with Authorization: Bearer sk-proj-abc.DEF_123';

        $clean = SecretScrubber::scrub($text);

        foreach (['EAAB1234567890abcdefghijklmnop', 's3cretvalue', 'sk-proj-abc'] as $secret) {
            $this->assertStringNotContainsString($secret, $clean);
        }
        $this->assertStringContainsString('access_token=[redacted]&limit=2', $clean);
        $this->assertStringContainsString('"client_secret":"[redacted]"', $clean);
        $this->assertStringContainsString('Bearer [redacted]', $clean);
    }

    public function test_it_removes_a_known_value_wherever_it_is_and_leaves_other_text_alone(): void
    {
        $this->assertSame(
            'Invalid OAuth access token. [redacted]',
            SecretScrubber::scrub('Invalid OAuth access token. test-access-token', ['test-access-token']),
        );
        $this->assertSame('No secrets here', SecretScrubber::scrub('No secrets here', [null, '', 'ab']));
    }
}
