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

    public function test_it_reports_a_reply_that_was_cut_off_or_refused(): void
    {
        Http::fake([
            'api.anthropic.com/*' => Http::sequence()
                ->push(['content' => [['type' => 'text', 'text' => 'half']], 'stop_reason' => 'max_tokens'])
                ->push(['content' => [], 'stop_reason' => 'refusal'])
                ->push(['content' => [['type' => 'text', 'text' => 'done']], 'stop_reason' => 'end_turn']),
            'api.openai.com/*' => Http::sequence()
                ->push(['choices' => [['message' => ['content' => 'half'], 'finish_reason' => 'length']]])
                ->push(['choices' => [['message' => ['content' => null, 'refusal' => 'I cannot help with that.'], 'finish_reason' => 'stop']]])
                ->push(['choices' => [['message' => ['content' => 'x'], 'finish_reason' => 'content_filter']]]),
        ]);
        $claude = new AiLlmClient('anthropic', 'k', 'claude-haiku-4-5-20251001');
        $openAi = new AiLlmClient('openai', 'k', 'gpt-5.6-luna');
        $ask = fn (AiLlmClient $client): ?string => $client->chat('s', [['role' => 'user', 'content' => 'hi']], [])['problem'];

        $this->assertSame([AiLlmClient::CUT_OFF, AiLlmClient::REFUSED, null], [$ask($claude), $ask($claude), $ask($claude)]);
        $this->assertSame([AiLlmClient::CUT_OFF, AiLlmClient::REFUSED, AiLlmClient::REFUSED], [$ask($openAi), $ask($openAi), $ask($openAi)]);
    }

    public function test_a_model_that_thinks_first_gets_room_for_its_thinking(): void
    {
        Http::fake(['*' => Http::response(['content' => [], 'choices' => [['message' => ['content' => 'ok']]]])]);
        $sent = function (string $format, string $model, ?string $url = null): array {
            (new AiLlmClient($format, 'k', $model, $url, 30, 600))->chat('s', [['role' => 'user', 'content' => 'hi']], []);

            return Http::recorded()->last()[0]->data();
        };

        $this->assertSame(600, $sent('anthropic', 'claude-haiku-4-5-20251001')['max_tokens']);
        $this->assertSame(600 + AiLlmClient::THINKING_ALLOWANCE, $sent('anthropic', 'claude-sonnet-5-6')['max_tokens']);
        // OpenAI itself takes max_completion_tokens; other compatible services keep max_tokens.
        $this->assertSame(600, $sent('openai', 'gpt-4.1-mini')['max_completion_tokens']);
        $this->assertSame(600 + AiLlmClient::THINKING_ALLOWANCE, $sent('openai', 'gpt-6.2-sol')['max_completion_tokens']);
        $this->assertSame(600, $sent('openai', 'deepseek-v4-flash', 'https://api.deepseek.com/chat/completions')['max_tokens']);
        $this->assertSame(600 + AiLlmClient::THINKING_ALLOWANCE, $sent('openai', 'openai/o3-pro', 'https://openrouter.ai/api/v1/chat/completions')['max_completion_tokens']);
    }

    public function test_gpt_6_luna_takes_tools_with_reasoning_switched_off(): void
    {
        Http::fake(['*' => Http::response(['choices' => [['message' => ['content' => 'ok']]]])]);
        $tool = ['name' => 't', 'description' => 'd', 'input_schema' => ['type' => 'object', 'properties' => new \stdClass]];

        (new AiLlmClient('openai', 'k', 'gpt-6-luna'))->chat('s', [], [$tool]);
        $this->assertSame('none', Http::recorded()->last()[0]['reasoning_effort']);

        (new AiLlmClient('openai', 'k', 'gpt-6-luna'))->chat('s', [], []);
        $this->assertArrayNotHasKey('reasoning_effort', Http::recorded()->last()[0]->data());
    }

    public function test_a_switched_off_model_is_named_with_its_replacement_before_any_call(): void
    {
        Http::fake(['*' => Http::response(['content' => []])]);

        try {
            (new AiLlmClient('anthropic', 'k', 'claude-3-5-sonnet-20241022'))->chat('s', [], []);
            $this->fail('Expected a RuntimeException.');
        } catch (\RuntimeException $exception) {
            $this->assertStringContainsString('claude-sonnet-5-6', $exception->getMessage());
        }

        Http::assertNothingSent();

        // A proxy may still serve the old name.
        (new AiLlmClient('anthropic', 'k', 'claude-3-5-sonnet-20241022', 'https://proxy.example/v1/messages'))->chat('s', [], []);
        Http::assertSentCount(1);
    }
}
