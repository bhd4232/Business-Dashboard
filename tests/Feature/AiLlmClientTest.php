<?php

namespace Tests\Feature;

use App\Services\Crm\AiLlmClient;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class AiLlmClientTest extends TestCase
{
    /** A tool that takes no arguments is answered with {}; sending [] back makes the API refuse the next request. */
    public function test_an_echoed_tool_call_keeps_its_empty_objects(): void
    {
        Http::fake(['api.anthropic.com/*' => Http::response(
            '{"content":[{"type":"thinking","thinking":"","signature":"sig"},'
            .'{"type":"tool_use","id":"toolu_1","name":"lookup","input":{}},'
            .'{"type":"tool_use","id":"toolu_2","name":"search","input":{"filters":{},"ids":[],"limit":3}}],'
            .'"usage":{"input_tokens":1,"output_tokens":1}}',
            200,
            ['Content-Type' => 'application/json'],
        )]);

        $response = (new AiLlmClient('anthropic', 'key', 'claude-test'))->chat('s', [['role' => 'user', 'content' => 'hi']], []);

        $this->assertSame([], $response['tool_calls'][0]['input']);
        $this->assertSame(['filters' => [], 'ids' => [], 'limit' => 3], $response['tool_calls'][1]['input']);
        $echo = json_encode($response['raw_content']);
        $this->assertStringContainsString('"name":"lookup","input":{}', $echo);
        $this->assertStringContainsString('"input":{"filters":{},"ids":[],"limit":3}', $echo);
        $this->assertStringContainsString('"signature":"sig"', $echo);
    }
}
