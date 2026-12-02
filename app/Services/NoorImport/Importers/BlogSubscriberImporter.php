<?php

namespace App\Services\NoorImport\Importers;

use App\Models\StorefrontBlogSubscriber;
use App\Services\NoorImport\ImportContext;
use App\Services\NoorImport\Importer;
use App\Services\NoorImport\ImportReport;
use Illuminate\Support\Str;

/**
 * The e-mail addresses the website's blog collected for its newsletter (`BlogSubscriber`, Noor Solar move, website main
 * of 2026-12-01), with their language and the date they signed up. An address that is already here (a subscriber of
 * this company, or one staff had unsubscribed) is kept as it is and counted, never changed.
 */
class BlogSubscriberImporter extends Importer
{
    public function entity(): string
    {
        return 'blog_subscriber';
    }

    public function run(ImportContext $context): void
    {
        foreach ($context->export->rows('BlogSubscriber') as $row) {
            $id = (string) ($row['id'] ?? '');
            $email = $this->text($row['email'] ?? null, 190);

            if ($id === '' || $email === null || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                continue;
            }

            if ($context->known($this->entity(), $id) !== null) {
                $context->report->count($this->entity(), ImportReport::EXISTING);

                continue;
            }

            $email = Str::lower($email);
            $existing = StorefrontBlogSubscriber::query()->where('email', $email)->first();

            if ($existing !== null) {
                $context->remember($this->entity(), $id, $existing);
                $context->report->count($this->entity(), ImportReport::EXISTING);

                continue;
            }

            $this->create($context, $id, function () use ($row, $email): StorefrontBlogSubscriber {
                $subscriber = new StorefrontBlogSubscriber([
                    'email' => $email,
                    'locale' => ($row['locale'] ?? 'en') === 'bn' ? 'bn' : 'en',
                ]);
                $subscriber->created_at = $this->dateOf($row['createdAt'] ?? null) ?? now();
                $subscriber->updated_at = $subscriber->created_at;
                $subscriber->save();

                return $subscriber;
            });
        }
    }
}
