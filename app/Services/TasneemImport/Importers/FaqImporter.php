<?php

namespace App\Services\TasneemImport\Importers;

use App\Models\StorefrontFaq;
use App\Services\NoorImport\ImportContext;
use App\Services\NoorImport\ImportReport;
use App\Services\TasneemImport\TasneemImporter;
use Illuminate\Support\Str;

/**
 * The FAQ. What the /faq page showed (the dictionary's q1/a1 … in English and Bangla, then the extra bilingual items)
 * comes in directly, in that order. `faq.items` (lib/faq-data.ts, English only) only filled the old admin's local
 * "Site content" screen and never reached the public site: those look like seed content and each waits for the owner's
 * yes; one with the same question as a page item is skipped. A question already here (Trash counts) is kept.
 * A row is remembered by its English question.
 */
class FaqImporter extends TasneemImporter
{
    public function entity(): string
    {
        return 'faq';
    }

    public function run(ImportContext $context): void
    {
        $faq = $this->export($context)->section('faq');
        $page = $this->pageItems(is_array($faq['page'] ?? null) ? $faq['page'] : []);
        $seen = [];
        $position = 0;

        foreach ($page as $item) {
            $seen[$this->key($item['question'])] = true;
            $this->import($context, $item, $position++, false);
        }

        foreach (is_array($faq['items'] ?? null) ? $faq['items'] : [] as $item) {
            $question = is_array($item) ? trim((string) ($item['question'] ?? '')) : '';
            $answer = is_array($item) ? trim((string) ($item['answer'] ?? '')) : '';

            if ($question === '' || $answer === '') {
                continue;
            }

            if (isset($seen[$this->key($question)])) {
                $context->report->count($this->entity(), ImportReport::SKIPPED);

                continue;
            }

            $seen[$this->key($question)] = true;
            $this->import($context, ['question' => $question, 'answer' => $answer, 'question_bn' => null, 'answer_bn' => null], $position++, true);
        }
    }

    /** @param array{question: string, answer: string, question_bn: ?string, answer_bn: ?string} $item */
    private function import(ImportContext $context, array $item, int $position, bool $gated): void
    {
        $id = $this->key($item['question']);

        if ($context->known($this->entity(), $id) !== null) {
            $context->report->count($this->entity(), ImportReport::EXISTING);

            return;
        }

        if ($gated) {
            $confirmed = $context->confirmed($this->entity(), $id);
            $context->report->review($this->entity(), $id, Str::limit($item['question'], 90).' (only in the old admin\'s local list, not on the public site)', $confirmed);

            if (! $confirmed) {
                $context->report->count($this->entity(), ImportReport::UNCONFIRMED);

                return;
            }
        }

        $present = StorefrontFaq::query()->withTrashed()->whereRaw('lower(question) = ?', [mb_strtolower($item['question'])])->first();

        if ($present !== null) {
            $context->remember($this->entity(), $id, $present);
            $context->report->count($this->entity(), ImportReport::EXISTING);

            return;
        }

        $this->create($context, $id, fn (): StorefrontFaq => StorefrontFaq::query()->create([
            'question' => $item['question'],
            'answer' => $item['answer'],
            'translations' => $this->bangla(['question' => $item['question_bn'], 'answer' => $item['answer_bn']]),
            'sort_order' => $position,
            'is_active' => true,
        ]));
    }

    /**
     * The /faq page's questions: q1/a1, q2/a2 … of the dictionary (English and Bangla), then the extra items.
     *
     * @param  array<string, mixed>  $page
     * @return list<array{question: string, answer: string, question_bn: ?string, answer_bn: ?string}>
     */
    private function pageItems(array $page): array
    {
        $english = is_array($page['dictionary']['en'] ?? null) ? $page['dictionary']['en'] : [];
        $bangla = is_array($page['dictionary']['bn'] ?? null) ? $page['dictionary']['bn'] : [];
        $items = [];

        for ($number = 1; isset($english['q'.$number]); $number++) {
            $items[] = [
                'question' => trim((string) $english['q'.$number]),
                'answer' => trim((string) ($english['a'.$number] ?? '')),
                'question_bn' => $this->text($bangla['q'.$number] ?? null),
                'answer_bn' => $this->text($bangla['a'.$number] ?? null),
            ];
        }

        foreach (is_array($page['extraItems'] ?? null) ? $page['extraItems'] : [] as $extra) {
            $items[] = [
                'question' => trim((string) ($extra['question']['en'] ?? '')),
                'answer' => trim((string) ($extra['answer']['en'] ?? '')),
                'question_bn' => $this->text($extra['question']['bn'] ?? null),
                'answer_bn' => $this->text($extra['answer']['bn'] ?? null),
            ];
        }

        return array_values(array_filter($items, fn (array $item): bool => $item['question'] !== '' && $item['answer'] !== ''));
    }

    /** A short, stable id for a question (what import_records and the review file use). */
    private function key(string $question): string
    {
        return 'q-'.substr(sha1(mb_strtolower(trim($question))), 0, 16);
    }
}
