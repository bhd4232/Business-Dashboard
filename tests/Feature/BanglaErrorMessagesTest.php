<?php

namespace Tests\Feature;

use App\Filament\Resources\Orders\Pages\CreateOrder;
use App\Models\Company;
use App\Models\User;
use App\Services\CompanyContext;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Livewire\Livewire;
use PhpToken;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

/**
 * A Bangla screen shows its error messages in Bangla (2026-12-27): the field
 * rules come from lang/bn/validation.php and hand-written ones go through __().
 */
class BanglaErrorMessagesTest extends TestCase
{
    use RefreshDatabase;

    public function test_every_field_rule_has_a_bangla_message_with_the_same_placeholders(): void
    {
        $en = $this->rules(base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php'));
        $bn = $this->rules(lang_path('bn/validation.php'));

        $this->assertSame([], array_keys(array_diff_key($en, $bn)), 'Rules without a Bangla message in lang/bn/validation.php');

        foreach ($en as $rule => $english) {
            $this->assertSame($this->placeholders($english), $this->placeholders($bn[$rule]), "Placeholders differ for [{$rule}]");
        }
    }

    public function test_a_field_error_is_bangla_on_a_bangla_screen(): void
    {
        app()->setLocale('bn');

        $message = Validator::make(['number' => ''], ['number' => 'required'], [], ['number' => 'INV'])->errors()->first('number');

        $this->assertStringStartsWith('INV ', $message);
        $this->assertMatchesRegularExpression('/\p{Bengali}/u', $message);
        $this->assertStringNotContainsString('field is required', $message);
    }

    public function test_an_empty_field_says_what_to_do_by_its_kind(): void
    {
        $company = Company::query()->create(['name' => 'Error Words Co', 'slug' => 'error-words-co', 'invoice_prefix' => 'EWC', 'currency' => 'BDT', 'timezone' => 'Asia/Dhaka', 'is_active' => true]);
        app(CompanyContext::class)->set($company);
        $this->actingAs(User::factory()->create(['role' => 'super_admin', 'is_active' => true]))->withSession(['current_company_id' => $company->id]);
        app()->setLocale('bn');

        $errors = Livewire::test(CreateOrder::class)->call('create')->errors();
        $product = collect($errors->keys())->first(fn (string $key): bool => str_ends_with($key, '.product_id'));

        // "Choose the customer", "add the product": never a bare "give".
        $this->assertStringEndsWith(Str::after(__('Choose :attribute.'), ':attribute'), $errors->first('data.customer_id'));
        $this->assertStringEndsWith(Str::after(__('Add :attribute.'), ':attribute'), $errors->first($product));
        $this->assertNotSame(__('Choose :attribute.'), __('Add :attribute.'));

        // The empty lists say "select" in the same word (our line over Filament's).
        $this->assertStringContainsString('সিলেক্ট', __('filament-forms::components.select.placeholder'));
    }

    public function test_no_error_is_raised_with_bare_english_text(): void
    {
        $bare = [];

        foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator(app_path())) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            foreach ($this->bareSentences(file_get_contents($file->getPathname())) as $line => $text) {
                $bare[] = str_replace(base_path().'/', '', $file->getPathname()).":{$line} {$text}";
            }
        }

        $this->assertSame([], $bare, 'Wrap these in __() and add them to lang/en.json and lang/bn.json');
    }

    /**
     * Text of two or more English words handed to withMessages(), validationMessages() or $fail() without __().
     *
     * @return array<int, string>
     */
    private function bareSentences(string $source): array
    {
        $tokens = array_values(array_filter(
            PhpToken::tokenize($source),
            fn (PhpToken $token): bool => ! $token->is([T_WHITESPACE, T_COMMENT, T_DOC_COMMENT]),
        ));
        $found = [];

        foreach ($tokens as $i => $token) {
            if (! in_array($token->text, ['withMessages', 'validationMessages', '$fail'], true) || ($tokens[$i + 1]->text ?? '') !== '(') {
                continue;
            }

            for ($j = $i + 1, $depth = 0; $j < count($tokens); $j++) {
                if (in_array($tokens[$j]->text, ['(', '['], true)) {
                    $depth++;
                } elseif (in_array($tokens[$j]->text, [')', ']'], true) && --$depth === 0) {
                    break;
                }

                $translated = $tokens[$j]->is(T_CONSTANT_ENCAPSED_STRING)
                    && $tokens[$j - 1]->text === '('
                    && in_array($tokens[$j - 2]->text, ['__', 'trans', 'trans_choice'], true);

                if (! $translated
                    && $tokens[$j]->is([T_CONSTANT_ENCAPSED_STRING, T_ENCAPSED_AND_WHITESPACE])
                    && preg_match('/[A-Za-z]{2,}\s+[A-Za-z]{2,}/', $tokens[$j]->text)) {
                    $found[$tokens[$j]->line] = $tokens[$j]->text;
                }
            }
        }

        return $found;
    }

    /** @return array<string, string> */
    private function rules(string $path): array
    {
        return Arr::dot(Arr::except(require $path, ['custom', 'attributes']));
    }

    /** @return list<string> */
    private function placeholders(string $text): array
    {
        preg_match_all('/:([a-z_]+)/', $text, $matches);
        $names = array_unique($matches[1]);
        sort($names);

        return array_values($names);
    }
}
