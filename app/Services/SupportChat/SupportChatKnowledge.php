<?php

namespace App\Services\SupportChat;

use App\Models\Company;
use App\Models\CompanyFaq;
use App\Services\Crm\KnowledgeBaseService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * What the support bot may quote, chosen per surface (19_SUPPORT_CHAT_PLAN.md
 * section 2). A dashboard surface reads only its own guide file; the website
 * reads the company's FAQs and knowledge documents. Every surface also gets
 * the extra answers saved for that surface alone. Nothing here ever reads
 * orders, investors, balances or another surface's content.
 */
class SupportChatKnowledge
{
    public const RESULTS = 3;

    public function __construct(
        protected KnowledgeBaseService $knowledge,
        protected SupportChatSettingsService $settings,
    ) {}

    /** The first extra answer or FAQ whose keywords appear in the message. */
    public function savedAnswer(Company $company, string $surface, string $message): ?string
    {
        foreach ($this->settings->all($company, $surface)['answers'] as $row) {
            if ($this->keywordHit($row['keywords'], $message)) {
                return $row['answer'];
            }
        }

        if ($surface === SupportSurface::WEBSITE) {
            $faq = CompanyFaq::query()->where('company_id', $company->getKey())->where('is_active', true)->get()
                ->first(fn (CompanyFaq $faq): bool => $faq->matches($message));

            return $faq?->answer;
        }

        return null;
    }

    /**
     * The passages that best match a question, best first.
     *
     * @return list<string>
     */
    public function passages(Company $company, string $surface, string $question, int $limit = self::RESULTS): array
    {
        if ($surface === SupportSurface::WEBSITE) {
            return array_map(fn (array $passage): string => $passage['text'], $this->knowledge->search((int) $company->getKey(), $question, $limit));
        }

        $tokens = $this->tokens($question);
        if ($tokens === []) {
            return [];
        }
        // At least half of the meaningful words must be found, so one stray common word never picks a passage.
        $needed = max(1, (int) ceil(count($tokens) / 2));

        $scored = [];
        foreach ($this->guide($surface) as $position => $passage) {
            $body = mb_strtolower($passage['text']);
            $head = mb_strtolower($passage['heading']);
            $hits = 0;
            $score = 0;
            foreach ($tokens as $token) {
                $inHead = str_contains($head, $token);
                if ($inHead || str_contains($body, $token)) {
                    $hits++;
                    $score += $inHead ? 3 : 1;
                }
            }
            if ($hits >= $needed) {
                $scored[] = [$score, $position, $passage['text']];
            }
        }
        usort($scored, fn (array $a, array $b): int => [$b[0], $a[1]] <=> [$a[0], $b[1]]);

        return array_map(fn (array $row): string => $row[2], array_slice($scored, 0, $limit));
    }

    /**
     * The guide file of a dashboard surface cut into passages. Cached by the
     * file's modified time, so a changed guide is picked up at once.
     *
     * @return list<array{heading:string,text:string}>
     */
    public function guide(string $surface): array
    {
        $file = SupportSurface::guideFile($surface);
        if ($file === null || ! is_file($file)) {
            return [];
        }

        return Cache::remember("support-chat:guide:{$surface}:".filemtime($file), now()->addHours(6), function () use ($file): array {
            $passages = [];
            foreach ($this->knowledge->split(basename($file, '.txt'), (string) file_get_contents($file)) as $part) {
                $text = trim(($part['heading'] !== '' ? $part['heading']."\n" : '').$part['body']);
                $text = preg_replace('/\[([^\]]+)\]\(([^)\s]+)\)/u', '$1', $text) ?? $text;
                $passages[] = ['heading' => $part['heading'], 'text' => str_replace(['**', '__', '`'], '', $text)];
            }

            return $passages;
        });
    }

    protected function keywordHit(string $keywords, string $message): bool
    {
        $haystack = Str::lower($message);

        return collect(explode(',', $keywords))
            ->map(fn (string $keyword): string => Str::lower(trim($keyword)))
            ->filter()
            ->contains(fn (string $keyword): bool => str_contains($haystack, $keyword));
    }

    /** @return list<string> */
    protected function tokens(string $query): array
    {
        $words = preg_split('/[^\p{L}\p{M}\p{N}]+/u', mb_strtolower($query), -1, PREG_SPLIT_NO_EMPTY) ?: [];
        $stop = ['the', 'and', 'for', 'how', 'what', 'can', 'you', 'are', 'with', 'this', 'that', 'কি', 'কী', 'কিভাবে', 'কীভাবে', 'আমি', 'আমার', 'করতে', 'করব', 'করবো', 'হয়', 'এই', 'একটা'];

        return array_values(array_unique(array_filter($words, fn (string $word): bool => mb_strlen($word) >= 2 && ! in_array($word, $stop, true))));
    }
}
