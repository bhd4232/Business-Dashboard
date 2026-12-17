<?php

namespace App\Services\NoorImport\Importers;

use App\Models\StorefrontBlogSubscriber;
use App\Services\NoorImport\Concerns\ReadsOldRows;
use App\Services\NoorImport\ImportContext;
use App\Services\NoorImport\Importer;
use App\Services\NoorImport\ImportReport;

/**
 * The website's blog newsletter addresses become Site → Website content → Blog subscribers (step 1b import). An
 * address already here (signed up again through the ERP since step 1c, or in Trash) is kept as it is. No e-mail is sent.
 */
class BlogSubscriberImporter extends Importer
{
    use ReadsOldRows;

    public function entity(): string
    {
        return 'blog_subscriber';
    }

    public function run(ImportContext $context): void
    {
        foreach ($context->export->rows('BlogSubscriber') as $row) {
            $id = (string) ($row['id'] ?? '');
            $email = mb_strtolower((string) $this->text($row['email'] ?? null, 190));

            if ($id === '' || $email === '' || filter_var($email, FILTER_VALIDATE_EMAIL) === false) {
                continue;
            }

            if ($context->known($this->entity(), $id) !== null) {
                $context->report->count($this->entity(), ImportReport::EXISTING);

                continue;
            }

            $existing = StorefrontBlogSubscriber::query()->withTrashed()->where('email', $email)->first();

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
                $subscriber->created_at = $this->date($row['createdAt'] ?? null) ?? now();
                $subscriber->updated_at = $subscriber->created_at;
                $subscriber->save();

                return $subscriber;
            });
        }
    }
}
