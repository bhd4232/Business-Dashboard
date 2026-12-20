{{--
    Market Hub blog article (Storefront\BlogController). The article text is Markdown written in the dashboard (Site →
    Website content → Blog); raw HTML in it is not rendered. Data: $company, $setting, $post.
--}}
@extends(\App\Support\StorefrontThemeRegistry::layoutView($setting->storefrontTheme()))

@php
    $postTitle = $post->translated('title');
    $postCover = \App\Support\CompanyMedia::publicUrl($post->cover_image, $company);
    $postHtml = \Illuminate\Support\Str::markdown((string) $post->translated('content'), ['html_input' => 'strip', 'allow_unsafe_links' => false]);
@endphp

@section('content')
    <article class="mh-section mt-6 lg:mt-10" data-mh-blog-post>
        <div class="mh-container">
            <div class="mx-auto max-w-3xl">
                <a class="mh-view-all" href="{{ route('marketing.home') }}">
                    <svg class="h-4 w-4" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.25"><path stroke-linecap="round" stroke-linejoin="round" d="m15 18-6-6 6-6"/></svg>
                    {{ __('Home') }}
                </a>
                <h1 class="mh-section-title mt-4">{{ $postTitle }}</h1>
                <p class="mt-3 text-sm text-[var(--mh-muted)]">
                    @if ($post->published_at)
                        <time datetime="{{ $post->published_at->toIso8601String() }}">{{ \App\Support\LocalTime::date($post->published_at) }}</time>
                    @endif
                    @if (filled($post->author_name))
                        · {{ $post->author_name }}
                    @endif
                </p>
                @if ($postCover)
                    <img class="mt-6 w-full rounded-[var(--mh-radius-panel)] object-cover" src="{{ $postCover }}" alt="{{ $post->translated('cover_alt') ?? '' }}" width="1200" height="630" decoding="async">
                @endif
                <div class="mh-prose mt-8">{!! $postHtml !!}</div>
            </div>
        </div>
    </article>
@endsection
