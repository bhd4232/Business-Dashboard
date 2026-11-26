<?php

namespace Tests\Unit;

use App\Models\Product;
use App\Support\Locale\ContentLocale;
use Tests\TestCase;

class HasTranslationsTest extends TestCase
{
    public function test_a_visitor_sees_the_bangla_version_in_bangla_and_the_base_text_in_english(): void
    {
        $product = new Product(['name' => 'Rice', 'translations' => ['name' => ['bn' => 'চাল']]]);

        $this->assertSame('চাল', $product->translated('name', ContentLocale::BANGLA));
        $this->assertSame('Rice', $product->translated('name', ContentLocale::ENGLISH));
    }

    public function test_the_language_comes_from_the_application_locale_when_it_is_not_given(): void
    {
        $product = new Product(['name' => 'Rice', 'translations' => ['name' => ['bn' => 'চাল']]]);

        app()->setLocale('bn');
        $this->assertSame('চাল', $product->translated('name'));

        app()->setLocale('en');
        $this->assertSame('Rice', $product->translated('name'));
    }

    public function test_a_blank_bangla_version_shows_the_base_text(): void
    {
        $product = new Product(['name' => 'Rice', 'translations' => ['name' => ['bn' => '   ']]]);

        $this->assertNull($product->translationFor('name', ContentLocale::BANGLA));
        $this->assertSame('Rice', $product->translated('name', ContentLocale::BANGLA));
    }

    public function test_an_empty_base_text_falls_back_to_the_other_language(): void
    {
        $product = new Product(['name' => '', 'translations' => ['name' => ['bn' => 'চাল']]]);

        $this->assertSame('চাল', $product->translated('name', ContentLocale::ENGLISH));
    }

    public function test_an_explicit_english_version_wins_over_a_bangla_base_text(): void
    {
        $product = new Product(['name' => 'চাল', 'translations' => ['name' => ['en' => 'Rice']]]);

        $this->assertSame('Rice', $product->translated('name', ContentLocale::ENGLISH));
        $this->assertSame('চাল', $product->translated('name', ContentLocale::BANGLA), 'no Bangla version: the base text');
    }

    public function test_a_field_with_nothing_written_returns_the_stored_base_value(): void
    {
        $this->assertSame('', (new Product(['name' => '']))->translated('name', ContentLocale::BANGLA));
        $this->assertNull((new Product)->translated('name', ContentLocale::BANGLA));
    }

    public function test_set_translation_writes_and_removes_versions_and_drops_empty_groups(): void
    {
        $product = new Product(['name' => 'Rice']);

        $product->setTranslation('name', ContentLocale::BANGLA, 'চাল');
        $this->assertSame(['name' => ['bn' => 'চাল']], $product->translations);

        $product->setTranslation('name', ContentLocale::BANGLA, '  ');
        $this->assertNull($product->translations);
    }

    public function test_the_translatable_fields_come_from_the_model(): void
    {
        $this->assertSame(['name', 'description', 'short_description', 'lead_time', 'moq_text', 'meta_title', 'meta_description'], (new Product)->translatableFields());
    }
}
