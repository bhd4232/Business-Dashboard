<?php

namespace Tests\Feature;

use App\Jobs\DispatchWebsiteWebhookJob;
use App\Models\Company;
use App\Models\ImportRecord;
use App\Models\StorefrontBlogComment;
use App\Models\StorefrontBlogPost;
use App\Models\StorefrontBlogSubscriber;
use App\Models\StorefrontCertification;
use App\Models\StorefrontFaq;
use App\Models\StorefrontPartner;
use App\Models\StorefrontProject;
use App\Models\StorefrontSetting;
use App\Models\StorefrontStat;
use App\Models\StorefrontTestimonial;
use App\Services\CompanyContext;
use App\Services\NoorImport\ExportFile;
use App\Services\NoorImport\ImportReport;
use App\Services\NoorImport\NoorImportService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Step 6a: the import of the Noor Solar website's short lists, projects and blog from the export folder
 * (tests/fixtures/noor-export, made by scripts/export-for-erp.ts from a synthetic database).
 */
class NoorImportContentTest extends TestCase
{
    use RefreshDatabase;

    protected Company $company;

    /** @var list<string> */
    protected array $folders = [];

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('local');
        $this->company = $this->makeCompany('Noor Solar Energy', 'noor-solar');
        app(CompanyContext::class)->set($this->company);
    }

    protected function tearDown(): void
    {
        foreach ($this->folders as $folder) {
            File::deleteDirectory($folder);
        }

        parent::tearDown();
    }

    // -------------------------------------------------------------- dry run

    public function test_a_dry_run_writes_nothing_anywhere(): void
    {
        $report = $this->import(dryRun: true);

        $this->assertSame(0, StorefrontProject::query()->count());
        $this->assertSame(0, StorefrontBlogPost::query()->count());
        $this->assertSame(0, ImportRecord::query()->count());
        $this->assertSame([], Storage::disk('public')->allFiles());

        // ... but it found what a real run would do.
        $this->assertSame(2, $report->total('project', ImportReport::CREATED));
        $this->assertSame(4, $report->total('blog', ImportReport::CREATED) + $report->total('queued_article', ImportReport::CREATED), 'two posts, the scheduled one and the queued article');
    }

    public function test_a_dry_run_and_the_real_run_that_follows_give_the_same_numbers(): void
    {
        $confirm = $this->confirmEverything();

        $dry = $this->import(dryRun: true, confirmations: $confirm);
        $real = $this->import(dryRun: false, confirmations: $confirm);

        $this->assertSame($dry->counts(), $real->counts());
        $this->assertSame($dry->filesCopied(), $real->filesCopied());
        $this->assertSame($dry->notes(), $real->notes());
    }

    public function test_a_dry_run_does_not_tell_the_website(): void
    {
        Queue::fake();
        $this->webhookOn();

        $this->import(dryRun: true, confirmations: $this->confirmEverything());

        Queue::assertNotPushed(DispatchWebsiteWebhookJob::class);
    }

    public function test_a_real_run_tells_the_website_once_at_the_end_not_once_per_row(): void
    {
        Queue::fake();
        $this->webhookOn();

        $this->import(dryRun: false, confirmations: $this->confirmEverything());

        Queue::assertPushed(DispatchWebsiteWebhookJob::class, 1);
    }

    // --------------------------------------------------- the owner's yes

    public function test_the_short_lists_wait_for_the_owners_yes_and_are_listed_for_review(): void
    {
        $report = $this->import(dryRun: false);

        foreach (['testimonial' => 2, 'faq' => 1, 'stat' => 1, 'certification' => 1, 'partner' => 1] as $entity => $rows) {
            $this->assertSame($rows, $report->total($entity, ImportReport::UNCONFIRMED), $entity);
            $this->assertSame(0, $report->total($entity, ImportReport::CREATED), $entity);
            $this->assertCount($rows, $report->reviewRows()[$entity]);
        }

        $this->assertSame(0, StorefrontTestimonial::query()->count());
        $this->assertSame(0, StorefrontFaq::query()->count());
        $this->assertSame(0, StorefrontStat::query()->count());
        $this->assertSame(0, StorefrontCertification::query()->count());
        $this->assertSame(0, StorefrontPartner::query()->count());

        $review = collect($report->reviewRows()['testimonial']);
        $this->assertTrue($review->every(fn (array $row): bool => $row['confirm'] === false));
        $line = $review->first(fn (array $row): bool => str_contains($row['label'], 'Seed Person'))['label'];
        $this->assertStringContainsString('sample flag ON', $line);
        $this->assertStringContainsString('hidden on the old site', $line);
    }

    public function test_only_the_confirmed_rows_come_in(): void
    {
        $rahim = $this->rowId('Testimonial', 'authorName', 'Rahim Uddin');

        $report = $this->import(dryRun: false, confirmations: ['testimonial' => [$rahim => ['confirm' => true]]]);

        $this->assertSame(1, $report->total('testimonial', ImportReport::CREATED));
        $this->assertSame(1, $report->total('testimonial', ImportReport::UNCONFIRMED));
        $this->assertSame(['Rahim Uddin'], StorefrontTestimonial::query()->pluck('author_name')->all());
    }

    public function test_a_star_confirms_every_row_of_that_kind_and_only_that_kind(): void
    {
        $this->import(dryRun: false, confirmations: ['faq' => ['*' => true]]);

        $this->assertSame(1, StorefrontFaq::query()->count());
        $this->assertSame(0, StorefrontTestimonial::query()->count());
    }

    public function test_a_confirmation_that_is_false_or_for_another_kind_confirms_nothing(): void
    {
        $id = $this->rowId('Testimonial', 'authorName', 'Rahim Uddin');

        $this->import(dryRun: false, confirmations: ['testimonial' => [$id => ['confirm' => false]], 'faq' => [$id => true]]);

        $this->assertSame(0, StorefrontTestimonial::query()->count());
        $this->assertSame(0, StorefrontFaq::query()->count());
    }

    public function test_a_confirmed_testimonial_keeps_its_text_bangla_picture_order_and_visibility(): void
    {
        $this->import(dryRun: false, confirmations: $this->confirmEverything());

        $rahim = StorefrontTestimonial::query()->where('author_name', 'Rahim Uddin')->sole();

        $this->assertSame('Great panels.', $rahim->quote);
        $this->assertSame('CEO', $rahim->author_role);
        $this->assertSame('Rahim Textile', $rahim->author_company);
        $this->assertSame(2, $rahim->sort_order);
        $this->assertTrue($rahim->is_active);
        $this->assertSame('দারুণ প্যানেল।', $rahim->translationFor('quote', 'bn'));
        $this->assertSame('রহিম উদ্দিন', $rahim->translationFor('author_name', 'bn'));
        $this->assertNull($rahim->translationFor('author_role', 'bn'), 'a blank Bangla column leaves no Bangla version');

        $this->assertStringStartsWith('companies/'.$this->company->storage_key.'/public/storefront/testimonials/', (string) $rahim->photo);
        $this->assertSame('PHOTOBYT', Storage::disk('public')->get($rahim->photo));

        $hidden = StorefrontTestimonial::query()->where('author_name', 'Seed Person')->sole();
        $this->assertFalse($hidden->is_active, 'a row hidden on the old site stays hidden');
        $this->assertNull($hidden->photo);
        $this->assertNull($hidden->translations);
    }

    public function test_the_other_short_lists_map_their_fields(): void
    {
        $this->import(dryRun: false, confirmations: $this->confirmEverything());

        $faq = StorefrontFaq::query()->sole();
        $this->assertSame('Do you ship nationwide?', $faq->question);
        $this->assertSame('সারা দেশে শিপ করেন?', $faq->translationFor('question', 'bn'));
        $this->assertSame('হ্যাঁ।', $faq->translationFor('answer', 'bn'));

        $stat = StorefrontStat::query()->sole();
        $this->assertEquals(250, $stat->value);
        $this->assertSame('+', $stat->suffix);
        $this->assertSame('Delivered', $stat->description);
        $this->assertSame('প্রজেক্ট', $stat->translationFor('label', 'bn'));

        $certificate = StorefrontCertification::query()->sole();
        $this->assertSame('BSREA', $certificate->name);
        $this->assertSame('Member', $certificate->description);
        $this->assertSame('CERTPNG', Storage::disk('public')->get($certificate->image));

        $partner = StorefrontPartner::query()->sole();
        $this->assertSame('Jinko Solar', $partner->name);
        $this->assertSame('https://jinko.example', $partner->url);
        $this->assertSame('PNGDATA-site-asset', Storage::disk('public')->get($partner->logo), 'a picture of the website\'s own public folder is copied too');
    }

    // ------------------------------------------------------------- projects

    public function test_projects_come_in_with_their_bangla_picture_and_switch(): void
    {
        $report = $this->import(dryRun: false);

        $this->assertSame(2, $report->total('project', ImportReport::CREATED));

        $live = StorefrontProject::query()->where('slug', 'gazipur-rooftop')->sole();
        $this->assertSame('Gazipur Rooftop', $live->title);
        $this->assertSame('Rahim Textile', $live->client_name);
        $this->assertSame('500 kWp', $live->capacity);
        $this->assertSame('2024', $live->completion_date);
        $this->assertTrue($live->is_active, 'isPublished becomes Active');
        $this->assertSame('গাজীপুর রুফটপ', $live->translationFor('title', 'bn'));
        $this->assertSame('PROJIMG', Storage::disk('public')->get($live->image));

        $this->assertFalse(StorefrontProject::query()->where('slug', 'draft-project')->sole()->is_active);
    }

    public function test_a_gallery_or_client_logo_that_has_no_field_here_is_listed_not_lost_silently(): void
    {
        $report = $this->import(dryRun: false);

        $notes = implode("\n", $report->notes()['project'] ?? []);

        $this->assertStringContainsString('gazipur-rooftop', $notes);
        $this->assertStringContainsString('a gallery', $notes);
        $this->assertStringContainsString('/uploads/projects/g2.jpg', $notes);
        $this->assertStringContainsString('a client logo', $notes);
        $this->assertStringNotContainsString('draft-project', $notes, 'a project with neither says nothing');
    }

    public function test_a_project_flagged_as_a_sample_comes_in_switched_off(): void
    {
        $path = $this->export(function (array &$document): void {
            foreach ($document['tables']['Project'] as &$row) {
                $row['isSample'] = true;
            }
        });

        $report = $this->import(dryRun: false, path: $path);

        $this->assertSame(0, StorefrontProject::query()->where('is_active', true)->count());
        $this->assertStringContainsString('flagged as a sample', implode("\n", $report->notes()['project']));
    }

    public function test_a_project_address_that_is_already_here_even_in_trash_is_left_alone(): void
    {
        $mine = StorefrontProject::query()->create(['title' => 'Mine', 'slug' => 'gazipur-rooftop']);
        $trashed = StorefrontProject::query()->create(['title' => 'Old', 'slug' => 'draft-project']);
        $trashed->delete();

        $report = $this->import(dryRun: false);

        $this->assertSame(0, $report->total('project', ImportReport::CREATED));
        $this->assertSame(2, $report->total('project', ImportReport::EXISTING));
        $this->assertSame('Mine', $mine->fresh()->title);
        $this->assertSame(2, StorefrontProject::query()->withTrashed()->count());
    }

    // ------------------------------------------------------------------ blog

    public function test_a_published_post_keeps_its_date_cover_and_text_and_a_draft_stays_a_draft(): void
    {
        $this->import(dryRun: false);

        $live = StorefrontBlogPost::query()->where('slug', 'commercial-rooftop-solar-fire-safety-bangladesh')->sole();
        $this->assertTrue($live->is_published);
        $this->assertSame('2026-10-01 06:00:00', $live->published_at->utc()->format('Y-m-d H:i:s'));
        $this->assertSame('Noor Solar', $live->author_name);
        $this->assertSame('JPEGBYTES', Storage::disk('public')->get($live->cover_image));
        $this->assertStringStartsWith('Live body', $live->content);

        $draft = StorefrontBlogPost::query()->where('slug', 'my-draft-post')->sole();
        $this->assertFalse($draft->is_published);
        $this->assertNull($draft->published_at);
        $this->assertSame('আমার খসড়া', $draft->translationFor('title', 'bn'));
        $this->assertSame('খসড়া লেখা', $draft->translationFor('content', 'bn'));
        $this->assertSame('solar, draft', $draft->tags);
        $this->assertSame('সোলার', $draft->translationFor('tags', 'bn'));
    }

    public function test_a_queued_article_is_a_draft_only_when_the_database_does_not_have_it(): void
    {
        $report = $this->import(dryRun: false);

        // The fire-safety file is also a database row (the workflow posted it): the file adds nothing.
        $this->assertSame(1, $report->total('queued_article', ImportReport::SKIPPED));
        $this->assertSame(1, StorefrontBlogPost::query()->where('slug', 'commercial-rooftop-solar-fire-safety-bangladesh')->count());
        $this->assertStringStartsWith('Live body', StorefrontBlogPost::query()->where('slug', 'commercial-rooftop-solar-fire-safety-bangladesh')->sole()->content, 'the database text wins over the file');

        // The other file is new here: a draft, with its Bangla text, never published.
        $this->assertSame(1, $report->total('queued_article', ImportReport::CREATED));
        $queued = StorefrontBlogPost::query()->where('slug', 'commercial-dc-cable-sizing-voltage-drop-rooftop-solar-bangladesh')->sole();
        $this->assertFalse($queued->is_published);
        $this->assertNull($queued->published_at);
        $this->assertNotNull($queued->translationFor('content', 'bn'));
        $this->assertNotNull($queued->translationFor('title', 'bn'));
        $this->assertGreaterThan(2000, mb_strlen($queued->content));
    }

    public function test_a_blog_row_flagged_as_a_sample_comes_in_as_a_draft_even_if_it_was_published(): void
    {
        $path = $this->export(function (array &$document): void {
            $document['tables']['BlogPost'][0]['isSample'] = true;
        });

        $report = $this->import(dryRun: false, path: $path);

        $post = StorefrontBlogPost::query()->where('slug', 'commercial-rooftop-solar-fire-safety-bangladesh')->sole();
        $this->assertFalse($post->is_published);
        $this->assertNull($post->published_at);
        $this->assertStringContainsString('flagged as a sample', implode("\n", $report->notes()['blog']));
    }

    public function test_a_published_post_without_a_date_takes_the_day_it_was_written(): void
    {
        $path = $this->export(function (array &$document): void {
            $document['tables']['BlogPost'][0]['publishedAt'] = null;
            $document['tables']['BlogPost'][0]['createdAt'] = '2026-09-15T08:00:00.000Z';
        });

        $this->import(dryRun: false, path: $path);

        $this->assertSame('2026-09-15', StorefrontBlogPost::query()->where('slug', 'commercial-rooftop-solar-fire-safety-bangladesh')->sole()->published_at->format('Y-m-d'));
    }

    public function test_a_cover_that_is_a_web_address_stays_a_web_address(): void
    {
        $path = $this->export(function (array &$document): void {
            $document['queuedArticles'][0]['coverImage'] = 'https://cdn.example.test/cover.jpg';
        });

        $this->import(dryRun: false, path: $path);

        $this->assertSame('https://cdn.example.test/cover.jpg', StorefrontBlogPost::query()->where('slug', 'commercial-dc-cable-sizing-voltage-drop-rooftop-solar-bangladesh')->sole()->cover_image);
    }

    public function test_a_post_address_already_here_is_not_overwritten(): void
    {
        StorefrontBlogPost::query()->create(['title' => 'Mine', 'slug' => 'my-draft-post', 'content' => 'mine']);

        $report = $this->import(dryRun: false);

        $this->assertSame('mine', StorefrontBlogPost::query()->where('slug', 'my-draft-post')->sole()->content);
        $this->assertStringContainsString('already exists here', implode("\n", $report->notes()['blog']));
    }

    // ------------------------------------------------------------- re-runs

    public function test_running_it_again_makes_no_copies_and_keeps_what_staff_changed(): void
    {
        $confirm = $this->confirmEverything();
        $this->import(dryRun: false, confirmations: $confirm);

        StorefrontProject::query()->where('slug', 'gazipur-rooftop')->sole()->update(['title' => 'Edited by staff']);
        StorefrontTestimonial::query()->where('author_name', 'Rahim Uddin')->sole()->delete();

        $again = $this->import(dryRun: false, confirmations: $confirm);

        foreach ($again->counts() as $entity => $outcomes) {
            $this->assertSame(0, $outcomes[ImportReport::CREATED] ?? 0, $entity);
        }

        $this->assertSame(2, StorefrontProject::query()->count());
        $this->assertSame('Edited by staff', StorefrontProject::query()->where('slug', 'gazipur-rooftop')->sole()->title);
        $this->assertSame(0, StorefrontTestimonial::query()->where('author_name', 'Rahim Uddin')->count(), 'a row staff put in Trash is not brought back');
        $this->assertSame(1, StorefrontTestimonial::query()->onlyTrashed()->count());
        $this->assertSame(4, StorefrontBlogPost::query()->count(), 'the published post, the draft, the scheduled one and the queued article');
    }

    // -------------------------------------------------------- bad input, safety

    public function test_one_bad_row_is_reported_and_the_others_still_come_in(): void
    {
        $path = $this->export(function (array &$document): void {
            // A row that lacks a field the importer needs is refused alone.
            unset($document['tables']['Testimonial'][0]['authorName']);
        });

        $report = $this->import(dryRun: false, path: $path, confirmations: ['testimonial' => ['*' => true]]);

        $this->assertSame(1, $report->total('testimonial', ImportReport::FAILED));
        $this->assertSame(1, $report->total('testimonial', ImportReport::CREATED));
        $this->assertStringContainsString('was not imported', implode("\n", $report->notes()['testimonial']));
        $this->assertTrue($report->hasFailures());
    }

    public function test_a_file_the_export_does_not_hold_is_noted_and_the_row_still_comes_in(): void
    {
        $path = $this->export(function (array &$document): void {
            unset($document['files']['/uploads/people/rahim.jpg']);
        });

        $report = $this->import(dryRun: false, path: $path, confirmations: ['testimonial' => ['*' => true]]);

        $this->assertNull(StorefrontTestimonial::query()->where('author_name', 'Rahim Uddin')->sole()->photo);
        $this->assertStringContainsString('/uploads/people/rahim.jpg', implode("\n", $report->notes()['testimonial']));
    }

    public function test_a_file_entry_that_points_outside_the_export_folder_is_never_read(): void
    {
        $path = $this->export(function (array &$document): void {
            $document['files']['/uploads/people/rahim.jpg']['file'] = '../../../../etc/passwd';
        });

        $report = $this->import(dryRun: false, path: $path, confirmations: ['testimonial' => ['*' => true]]);

        $this->assertNull(StorefrontTestimonial::query()->where('author_name', 'Rahim Uddin')->sole()->photo);
        $this->assertNotEmpty($report->notes()['testimonial']);
    }

    // ------------------------------------------------------------ the website's blog engagement (Noor Solar move, step 8)

    public function test_the_likes_and_views_of_a_post_come_in(): void
    {
        $this->import(dryRun: false);

        $post = StorefrontBlogPost::query()->where('slug', 'commercial-rooftop-solar-fire-safety-bangladesh')->sole();
        $this->assertSame(12, (int) $post->likes_count);
        $this->assertSame(340, (int) $post->views_count);
        $this->assertSame(0, (int) StorefrontBlogPost::query()->where('slug', 'my-draft-post')->value('likes_count'));
    }

    public function test_a_post_the_old_site_had_scheduled_is_published_with_its_date_and_appears_on_that_date(): void
    {
        $this->travelTo(Carbon::parse('2029-12-01 10:00:00'));
        $this->import(dryRun: false);

        $post = StorefrontBlogPost::query()->where('slug', 'scheduled-solar-guide')->sole();
        $this->assertTrue($post->is_published);
        $this->assertTrue($post->isScheduled());
        $this->assertSame('2030-01-15', $post->published_at->utc()->format('Y-m-d'));
        $this->assertNull(StorefrontBlogPost::query()->live()->where('slug', 'scheduled-solar-guide')->first(), 'not yet');

        $this->travelTo(Carbon::parse('2030-01-15 06:01:00'));
        $this->assertNotNull(StorefrontBlogPost::query()->live()->where('slug', 'scheduled-solar-guide')->first(), 'from its date on');
    }

    public function test_the_comments_come_in_with_their_status_replies_likes_and_dates(): void
    {
        $report = $this->import(dryRun: false);

        $this->assertSame(6, $report->total('blog_comment', ImportReport::CREATED));
        $this->assertSame(1, $report->total('blog_comment', ImportReport::SKIPPED), 'its article is not here');

        $first = StorefrontBlogComment::query()->where('author_name', 'Karim Hossain')->sole();
        $this->assertSame('Very useful guide, thank you.', $first->content);
        $this->assertSame(['karim@example.test', 'Karim Textile', 3], [$first->author_email, $first->company_name, (int) $first->likes_count]);
        $this->assertSame('approved', $first->status);
        $this->assertSame('2026-10-05', $first->created_at->utc()->format('Y-m-d'));
        $this->assertSame(StorefrontBlogPost::query()->where('slug', 'commercial-rooftop-solar-fire-safety-bangladesh')->value('id'), $first->storefront_blog_post_id);

        $this->assertSame('hidden', StorefrontBlogComment::query()->where('author_name', 'Spammer')->value('status'));
        $this->assertNotNull(StorefrontBlogComment::query()->where('author_name', 'By Slug')->first(), 'a row with only the article address finds its article');
        $this->assertNull(StorefrontBlogComment::query()->where('author_name', 'Lost')->first());

        // A reply points at the comment it answered, also when it comes first in the file.
        $reply = StorefrontBlogComment::query()->where('author_name', 'Noor Solar Team')->sole();
        $this->assertSame($first->getKey(), $reply->parent_id);
        $early = StorefrontBlogComment::query()->where('author_name', 'Early Writer')->sole();
        $this->assertSame($early->getKey(), StorefrontBlogComment::query()->where('author_name', 'Late Reply')->value('parent_id'));
    }

    public function test_the_subscribers_come_in_once_each_with_their_language(): void
    {
        $report = $this->import(dryRun: false);

        $this->assertSame(2, StorefrontBlogSubscriber::query()->count(), 'the same address in other letters, and a bad one, are not copied');
        $this->assertSame(1, $report->total('blog_subscriber', ImportReport::EXISTING));
        $reader = StorefrontBlogSubscriber::query()->where('email', 'reader@example.test')->sole();
        $this->assertSame('bn', $reader->locale);
        $this->assertSame('2026-10-10', $reader->created_at->utc()->format('Y-m-d'));
        $this->assertTrue($reader->isSubscribed());
    }

    public function test_a_subscriber_staff_unsubscribed_is_not_changed_and_a_second_run_copies_nothing(): void
    {
        $this->import(dryRun: false);
        StorefrontBlogSubscriber::query()->where('email', 'second@example.test')->update(['unsubscribed_at' => now()]);
        $comments = StorefrontBlogComment::query()->count();

        $again = $this->import(dryRun: false);

        $this->assertSame($comments, StorefrontBlogComment::query()->count());
        $this->assertSame(0, $again->total('blog_comment', ImportReport::CREATED));
        $this->assertSame(0, $again->total('blog_subscriber', ImportReport::CREATED));
        $this->assertNotNull(StorefrontBlogSubscriber::query()->where('email', 'second@example.test')->value('unsubscribed_at'));
    }

    public function test_a_dry_run_and_an_old_export_for_the_blog(): void
    {
        $this->import(dryRun: true);
        $this->assertSame(0, StorefrontBlogComment::query()->count());
        $this->assertSame(0, StorefrontBlogSubscriber::query()->count());

        $path = $this->export(function (array &$document): void {
            unset($document['tables']['BlogComment'], $document['tables']['BlogSubscriber']);
            foreach ($document['tables']['BlogPost'] as &$post) {
                unset($post['likesCount'], $post['viewsCount']);
            }
            unset($post);
        });
        $this->import(dryRun: false, path: $path);

        $this->assertSame(0, StorefrontBlogComment::query()->count());
        $this->assertSame(0, (int) StorefrontBlogPost::query()->where('slug', 'commercial-rooftop-solar-fire-safety-bangladesh')->value('likes_count'));
    }

    public function test_only_limits_the_run_to_the_parts_asked_for(): void
    {
        $this->import(dryRun: false, only: ['project']);

        $this->assertSame(2, StorefrontProject::query()->count());
        $this->assertSame(0, StorefrontBlogPost::query()->count());
    }

    public function test_an_unknown_part_is_refused_before_anything_runs(): void
    {
        $this->expectException(\InvalidArgumentException::class);

        $this->import(dryRun: false, only: ['projects']);
    }

    public function test_a_file_that_is_not_an_export_or_has_another_version_is_refused(): void
    {
        $path = $this->export(function (array &$document): void {
            $document['version'] = 2;
        });

        try {
            ExportFile::open($path);
            $this->fail('A version 2 export must be refused.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertStringContainsString('version', $exception->getMessage());
        }

        $folder = $this->folder();
        file_put_contents($folder.'/noor-export.json', json_encode(['format' => 'something-else']));

        $this->expectException(\InvalidArgumentException::class);
        ExportFile::open($folder);
    }

    // ----------------------------------------------------------- companies

    public function test_each_company_gets_its_own_copy_and_never_touches_the_other(): void
    {
        $this->import(dryRun: false);
        $other = $this->makeCompany('Retail Co', 'retail-co');

        $this->import(dryRun: false, company: $other);

        app(CompanyContext::class)->set($this->company);
        $this->assertSame(2, StorefrontProject::query()->count());
        $this->assertSame(2, StorefrontProject::query()->withoutGlobalScopes()->where('company_id', $other->getKey())->count());
        $this->assertSame(12, ImportRecord::query()->withoutGlobalScopes()->whereIn('entity', ['project', 'blog', 'queued_article'])->count(), 'six rows for each of the two companies');
        $this->assertSame(0, StorefrontTestimonial::query()->withoutGlobalScopes()->count(), 'nothing was confirmed anywhere');
    }

    // ----------------------------------------------------------------- the command

    public function test_the_command_dry_run_prints_the_table_and_writes_the_review_file_next_to_the_export(): void
    {
        $folder = $this->exportFolder();

        $this->artisan('noorsolar:import', ['path' => $folder, '--company' => 'noor-solar'])
            ->expectsOutputToContain('DRY RUN for Noor Solar Energy')
            ->expectsOutputToContain('Waiting for your confirmation')
            ->assertSuccessful();

        $this->assertSame(0, StorefrontProject::query()->count());

        $review = json_decode((string) file_get_contents($folder.'/noor-import-review.json'), true);
        $this->assertCount(2, $review['testimonial']);
        $this->assertSame(false, array_values($review['testimonial'])[0]['confirm']);
    }

    public function test_the_command_applies_only_with_apply_and_uses_the_edited_review_file(): void
    {
        $folder = $this->exportFolder();
        $this->artisan('noorsolar:import', ['path' => $folder, '--company' => (string) $this->company->getKey()])->assertSuccessful();

        $review = json_decode((string) file_get_contents($folder.'/noor-import-review.json'), true);
        foreach ($review['faq'] as $id => $row) {
            $review['faq'][$id]['confirm'] = true;
        }
        file_put_contents($folder.'/confirmed.json', json_encode($review));

        $this->artisan('noorsolar:import', ['path' => $folder, '--company' => 'noor-solar', '--apply' => true, '--confirm' => $folder.'/confirmed.json'])
            ->expectsOutputToContain('IMPORT into Noor Solar Energy')
            ->assertSuccessful();

        $this->assertSame(1, StorefrontFaq::query()->count());
        $this->assertSame(0, StorefrontTestimonial::query()->count());
        $this->assertSame(2, StorefrontProject::query()->count());
    }

    public function test_the_command_refuses_a_missing_company_a_bad_path_and_a_bad_confirmation_file(): void
    {
        $folder = $this->exportFolder();

        $this->artisan('noorsolar:import', ['path' => $folder])->assertFailed();
        $this->artisan('noorsolar:import', ['path' => $folder, '--company' => 'nobody'])->assertFailed();
        $this->artisan('noorsolar:import', ['path' => '/no/such/folder', '--company' => 'noor-solar'])->assertFailed();
        $this->artisan('noorsolar:import', ['path' => $folder, '--company' => 'noor-solar', '--confirm' => '/no/such.json'])->assertFailed();
        $this->artisan('noorsolar:import', ['path' => $folder, '--company' => 'noor-solar', '--only' => ['nonsense']])->assertFailed();

        $this->assertSame(0, StorefrontProject::query()->count());
    }

    // ---------------------------------------------------------------- helpers

    /**
     * @param  array<string, array<string, mixed>>  $confirmations
     * @param  list<string>  $only
     */
    protected function import(bool $dryRun, ?string $path = null, array $confirmations = [], array $only = [], ?Company $company = null): ImportReport
    {
        $report = app(NoorImportService::class)->run($company ?? $this->company, ExportFile::open($path ?? $this->fixture()), $dryRun, $confirmations, $only);
        app(CompanyContext::class)->set($company ?? $this->company);

        return $report;
    }

    protected function fixture(): string
    {
        return base_path('tests/fixtures/noor-export');
    }

    /** A private copy of the fixture folder, so a test can change it and the command can write beside it. */
    protected function exportFolder(): string
    {
        $folder = $this->folder();
        File::copyDirectory($this->fixture(), $folder);

        return $folder;
    }

    /** @param callable(array<string, mixed>&): void $change */
    protected function export(callable $change): string
    {
        $folder = $this->exportFolder();
        $document = json_decode((string) file_get_contents($folder.'/noor-export.json'), true);
        $change($document);
        file_put_contents($folder.'/noor-export.json', json_encode($document, JSON_UNESCAPED_UNICODE));

        return $folder;
    }

    protected function folder(): string
    {
        $folder = sys_get_temp_dir().'/noor-import-test-'.uniqid();
        mkdir($folder, 0777, true);
        $this->folders[] = $folder;

        return $folder;
    }

    /** @return array<string, array<string, mixed>> */
    protected function confirmEverything(): array
    {
        return array_fill_keys(['testimonial', 'faq', 'stat', 'certification', 'partner'], ['*' => true]);
    }

    protected function rowId(string $table, string $column, string $value): string
    {
        $rows = ExportFile::open($this->fixture())->rows($table);

        return (string) collect($rows)->firstWhere($column, $value)['id'];
    }

    protected function webhookOn(): void
    {
        $setting = StorefrontSetting::query()->withoutGlobalScopes()->where('company_id', $this->company->getKey())->firstOrFail();
        $setting->website_api_credentials = ['webhook_url' => 'https://site.example.test/hook', 'webhook_secret' => 'secret', 'is_enabled' => true];
        $setting->save();

        // Saving the setting itself just told the website once; the website is told at most once every few seconds.
        Cache::flush();
    }

    protected function makeCompany(string $name, string $slug): Company
    {
        $company = Company::query()->create([
            'name' => $name,
            'slug' => $slug,
            'domain' => $slug.'.example.test',
            'domain_verified' => true,
            'invoice_prefix' => strtoupper(substr($slug, 0, 3)),
            'currency' => 'BDT',
            'timezone' => 'Asia/Dhaka',
            'is_active' => true,
        ]);

        StorefrontSetting::query()->create([
            'company_id' => $company->getKey(),
            'site_type' => StorefrontSetting::SITE_NEXTJS,
            'is_published' => true,
            'nextjs_site_enabled' => true,
        ]);

        return $company->fresh();
    }
}
