<?php

namespace Tests\Unit;

use App\Support\InfoTipAudit;
use PHPUnit\Framework\TestCase;

/**
 * Enforces CLAUDE.md "Instruction text goes in an ⓘ icon" for all new work.
 *
 * Every panel is converted (docs/info-icon-instructions-plan.md, Phase 5), so this
 * is strict: no file may print a plain `->helperText('...')` / `->description('...')`
 * instruction. New instruction text is written with `->infoTip(__('English text'))`;
 * a text that must stay visible carries `// info-tip:keep (reason)`.
 */
class InfoTipGuardTest extends TestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();

        $this->root = dirname(__DIR__, 2);
    }

    /** @return list<array<string, mixed>> */
    private function findings(): array
    {
        return InfoTipAudit::scanPaths($this->root, ['app/Filament', 'app/Ims', 'resources/views/filament']);
    }

    public function test_no_file_prints_a_plain_instruction_text(): void
    {
        $findings = $this->findings();
        $problems = [];

        foreach (InfoTipAudit::countsByFile($findings) as $file => $count) {
            $lines = [];

            foreach ($findings as $f) {
                if ($f['file'] === $file && $f['type'] === 'instruction' && $f['static'] && $f['in_scope'] && ! $f['kept']) {
                    $lines[] = $f['line'];
                }
            }

            $problems[] = "{$file}: {$count} plain instruction text(s) (lines ".implode(', ', $lines).')';
        }

        $this->assertSame(
            [],
            $problems,
            "Instruction text must go inside an ⓘ icon: write ->infoTip(__('English text')) instead of "
            .'->helperText() / ->description(), and add the key to lang/en.json and lang/bn.json. '
            ."If the text must stay visible (a data-loss warning, a live status), mark it '// info-tip:keep (reason)'. "
            .'See CLAUDE.md and docs/info-icon-instructions-plan.md.'
        );
    }

    public function test_every_info_tip_text_is_wrapped_in_the_translation_helper(): void
    {
        $messages = array_map(
            fn (array $v): string => "{$v['file']}:{$v['line']} {$v['method']}",
            InfoTipAudit::violations($this->findings())
        );

        $this->assertSame([], $messages, '->infoTip() takes __(\'English text\') and the Bangla goes in lang/bn.json.');
    }
}
