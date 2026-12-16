<?php

namespace App\Support\WebsiteContent;

use App\Filament\Resources\StorefrontBlogPosts\StorefrontBlogPostResource;
use App\Filament\Resources\StorefrontBlogSubscribers\StorefrontBlogSubscriberResource;
use App\Filament\Resources\StorefrontCaseStudies\StorefrontCaseStudyResource;
use App\Filament\Resources\StorefrontCertifications\StorefrontCertificationResource;
use App\Filament\Resources\StorefrontFaqs\StorefrontFaqResource;
use App\Filament\Resources\StorefrontPartners\StorefrontPartnerResource;
use App\Filament\Resources\StorefrontPortalRequests\StorefrontPortalRequestResource;
use App\Filament\Resources\StorefrontProjects\StorefrontProjectResource;
use App\Filament\Resources\StorefrontRedirects\StorefrontRedirectResource;
use App\Filament\Resources\StorefrontStats\StorefrontStatResource;
use App\Filament\Resources\StorefrontTeamMembers\StorefrontTeamMemberResource;
use App\Filament\Resources\StorefrontTestimonials\StorefrontTestimonialResource;
use App\Models\StorefrontBlogPost;
use App\Models\StorefrontBlogSubscriber;
use App\Models\StorefrontCaseStudy;
use App\Models\StorefrontCertification;
use App\Models\StorefrontFaq;
use App\Models\StorefrontPartner;
use App\Models\StorefrontPortalRequest;
use App\Models\StorefrontProject;
use App\Models\StorefrontRedirect;
use App\Models\StorefrontStat;
use App\Models\StorefrontTeamMember;
use App\Models\StorefrontTestimonial;

/**
 * The website content the IMS app works on (website-admin move, step 3 part 2): Site → Website content of the web,
 * one entry per kind of item.
 *
 * Each entry names the model, the web screen whose `canViewAny()` / `canCreate()` / `canEdit()` / `canDelete()` decide
 * who may do what (so the app never has its own rule), the field that names an item (shown in lists, and typed to
 * confirm a delete), the fields the app may write with their validation, the picture fields (uploaded on their own),
 * and whether new items can be made from the app (guest-post requests and subscribers come from the website only).
 *
 * Field kinds: `text` (one line, `max`), `long` (several lines, `max` or none), `int`, `bool`, `date`, `url`, and
 * `enum` (with `options`). A field the model keeps a Bangla version of (`translatableFields()`) is also written and
 * read as `<field>_bn`.
 */
final class WebsiteContentTypes
{
    /**
     * @return array<string, array{
     *     label: string, model: class-string, resource: class-string, title: string, order: list<array{0: string, 1: string}>,
     *     fields: array<string, array<string, mixed>>, pictures: list<string>, area: string, creatable: bool
     * }>
     */
    public static function all(): array
    {
        $listed = ['sort_order' => ['kind' => 'int'], 'is_active' => ['kind' => 'bool']];
        $inOrder = [['sort_order', 'asc'], ['id', 'desc']];

        return [
            'projects' => [
                'label' => 'Projects',
                'model' => StorefrontProject::class,
                'resource' => StorefrontProjectResource::class,
                'title' => 'title',
                'order' => $inOrder,
                'fields' => [
                    'title' => ['kind' => 'text', 'max' => 191, 'required' => true],
                    'slug' => ['kind' => 'text', 'max' => 120],
                    'client_name' => ['kind' => 'text', 'max' => 191],
                    'location' => ['kind' => 'text', 'max' => 191],
                    'project_type' => ['kind' => 'text', 'max' => 120],
                    'products_supplied' => ['kind' => 'long', 'max' => 5000],
                    'capacity' => ['kind' => 'text', 'max' => 120],
                    'completion_date' => ['kind' => 'text', 'max' => 60],
                    'summary' => ['kind' => 'long', 'max' => 10000],
                    'media_type' => ['kind' => 'enum', 'options' => array_keys(StorefrontProject::MEDIA_TYPES)],
                    'video_url' => ['kind' => 'url', 'max' => 500],
                ] + $listed,
                'pictures' => ['image', 'thumbnail'],
                'area' => 'storefront/projects',
                'creatable' => true,
            ],
            'blog_posts' => [
                'label' => 'Blog posts',
                'model' => StorefrontBlogPost::class,
                'resource' => StorefrontBlogPostResource::class,
                'title' => 'title',
                // The app's list: the newest post first, drafts included (a draft has no publish date and
                // sorted last, past the list's limit, so a post just written looked lost; owner 2026-12-16).
                'order' => [['id', 'desc']],
                'fields' => [
                    'title' => ['kind' => 'text', 'max' => 255, 'required' => true],
                    'slug' => ['kind' => 'text', 'max' => 200],
                    'excerpt' => ['kind' => 'long', 'max' => 2000],
                    'content' => ['kind' => 'long', 'required' => true],
                    'cover_alt' => ['kind' => 'text', 'max' => 255],
                    'tags' => ['kind' => 'text', 'max' => 255],
                    'author_name' => ['kind' => 'text', 'max' => 100],
                    'meta_title' => ['kind' => 'text', 'max' => 255],
                    'meta_description' => ['kind' => 'text', 'max' => 500],
                    'is_published' => ['kind' => 'bool'],
                    'published_at' => ['kind' => 'date'],
                ],
                'pictures' => ['cover_image'],
                'area' => 'storefront/blog',
                'creatable' => true,
            ],
            'testimonials' => [
                'label' => 'Testimonials',
                'model' => StorefrontTestimonial::class,
                'resource' => StorefrontTestimonialResource::class,
                'title' => 'author_name',
                'order' => $inOrder,
                'fields' => [
                    'quote' => ['kind' => 'long', 'max' => 5000, 'required' => true],
                    'author_name' => ['kind' => 'text', 'max' => 191, 'required' => true],
                    'author_role' => ['kind' => 'text', 'max' => 191],
                    'author_company' => ['kind' => 'text', 'max' => 191],
                    'rating' => ['kind' => 'int', 'min' => 1, 'max' => 5],
                ] + $listed,
                'pictures' => ['photo'],
                'area' => 'storefront/testimonials',
                'creatable' => true,
            ],
            'faqs' => [
                'label' => 'FAQ',
                'model' => StorefrontFaq::class,
                'resource' => StorefrontFaqResource::class,
                'title' => 'question',
                'order' => $inOrder,
                'fields' => [
                    'question' => ['kind' => 'text', 'max' => 500, 'required' => true],
                    'answer' => ['kind' => 'long', 'max' => 10000, 'required' => true],
                ] + $listed,
                'pictures' => [],
                'area' => 'storefront/faqs',
                'creatable' => true,
            ],
            'stats' => [
                'label' => 'Statistics',
                'model' => StorefrontStat::class,
                'resource' => StorefrontStatResource::class,
                'title' => 'label',
                'order' => $inOrder,
                'fields' => [
                    'label' => ['kind' => 'text', 'max' => 191, 'required' => true],
                    'value' => ['kind' => 'text', 'max' => 60, 'required' => true],
                    'prefix' => ['kind' => 'text', 'max' => 20],
                    'suffix' => ['kind' => 'text', 'max' => 20],
                    'description' => ['kind' => 'text', 'max' => 500],
                ] + $listed,
                'pictures' => [],
                'area' => 'storefront/stats',
                'creatable' => true,
            ],
            'certifications' => [
                'label' => 'Certificates',
                'model' => StorefrontCertification::class,
                'resource' => StorefrontCertificationResource::class,
                'title' => 'name',
                'order' => $inOrder,
                'fields' => [
                    'name' => ['kind' => 'text', 'max' => 191, 'required' => true],
                    'issuer' => ['kind' => 'text', 'max' => 191],
                    'description' => ['kind' => 'long', 'max' => 5000],
                ] + $listed,
                'pictures' => ['image'],
                'area' => 'storefront/certifications',
                'creatable' => true,
            ],
            'partners' => [
                'label' => 'Partners',
                'model' => StorefrontPartner::class,
                'resource' => StorefrontPartnerResource::class,
                'title' => 'name',
                'order' => $inOrder,
                'fields' => [
                    'name' => ['kind' => 'text', 'max' => 191, 'required' => true],
                    'url' => ['kind' => 'url', 'max' => 500],
                ] + $listed,
                'pictures' => ['logo'],
                'area' => 'storefront/partners',
                'creatable' => true,
            ],
            'case_studies' => [
                'label' => 'Verified reviews',
                'model' => StorefrontCaseStudy::class,
                'resource' => StorefrontCaseStudyResource::class,
                'title' => 'name',
                'order' => $inOrder,
                'fields' => [
                    'name' => ['kind' => 'text', 'max' => 191, 'required' => true],
                    'slug' => ['kind' => 'text', 'max' => 120],
                    'role' => ['kind' => 'text', 'max' => 191],
                    'customer_company' => ['kind' => 'text', 'max' => 191],
                    'location' => ['kind' => 'text', 'max' => 191],
                    'district' => ['kind' => 'text', 'max' => 120],
                    'machine_model' => ['kind' => 'text', 'max' => 191],
                    'rating' => ['kind' => 'int', 'min' => 1, 'max' => 5],
                    'headline' => ['kind' => 'text', 'max' => 255],
                    'summary' => ['kind' => 'long', 'max' => 5000],
                    'story' => ['kind' => 'long'],
                    'excerpt' => ['kind' => 'long', 'max' => 2000],
                    'video_type' => ['kind' => 'enum', 'options' => array_keys(StorefrontCaseStudy::VIDEO_TYPES)],
                    'video_url' => ['kind' => 'url', 'max' => 500],
                    'video_title' => ['kind' => 'text', 'max' => 191],
                    'status' => ['kind' => 'enum', 'options' => array_keys(StorefrontCaseStudy::STATUSES)],
                    'sort_order' => ['kind' => 'int'],
                ],
                'pictures' => ['person_image', 'video_thumbnail'],
                'area' => 'storefront/case-studies',
                'creatable' => true,
            ],
            'team' => [
                'label' => 'Management team',
                'model' => StorefrontTeamMember::class,
                'resource' => StorefrontTeamMemberResource::class,
                'title' => 'name',
                'order' => $inOrder,
                'fields' => [
                    'name' => ['kind' => 'text', 'max' => 191, 'required' => true],
                    'role' => ['kind' => 'text', 'max' => 191, 'required' => true],
                    'bio' => ['kind' => 'long', 'max' => 5000],
                    'profile_url' => ['kind' => 'url', 'max' => 500],
                ] + $listed,
                'pictures' => ['photo'],
                'area' => 'storefront/team',
                'creatable' => true,
            ],
            'redirects' => [
                'label' => 'Redirects',
                'model' => StorefrontRedirect::class,
                'resource' => StorefrontRedirectResource::class,
                'title' => 'source',
                'order' => [['id', 'desc']],
                'fields' => [
                    'source' => ['kind' => 'text', 'max' => 300, 'required' => true],
                    'destination' => ['kind' => 'text', 'max' => 500, 'required' => true],
                    'is_permanent' => ['kind' => 'bool'],
                    'reason' => ['kind' => 'text', 'max' => 255],
                    'is_active' => ['kind' => 'bool'],
                ],
                'pictures' => [],
                'area' => 'storefront/redirects',
                'creatable' => true,
            ],
            'portal_requests' => [
                'label' => 'Guest-post requests',
                'model' => StorefrontPortalRequest::class,
                'resource' => StorefrontPortalRequestResource::class,
                'title' => 'name',
                'order' => [['id', 'desc']],
                // What the visitor sent is read only; staff set the status and their note.
                'fields' => [
                    'status' => ['kind' => 'enum', 'options' => array_keys(StorefrontPortalRequest::STATUSES)],
                    'admin_notes' => ['kind' => 'long', 'max' => 5000],
                ],
                'readonly' => ['service', 'email', 'phone', 'site_url', 'site_dr', 'niche', 'target_url', 'anchor_text', 'message'],
                'pictures' => [],
                'area' => 'storefront/portal',
                'creatable' => false,
            ],
            'subscribers' => [
                'label' => 'Blog subscribers',
                'model' => StorefrontBlogSubscriber::class,
                'resource' => StorefrontBlogSubscriberResource::class,
                'title' => 'email',
                'order' => [['id', 'desc']],
                'fields' => [],
                'readonly' => ['locale'],
                'pictures' => [],
                'area' => 'storefront/subscribers',
                'creatable' => false,
            ],
        ];
    }

    /** @return array<string, mixed>|null */
    public static function find(string $type): ?array
    {
        return self::all()[$type] ?? null;
    }
}
