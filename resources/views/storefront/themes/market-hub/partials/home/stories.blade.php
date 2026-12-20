{{--
    Market Hub home: the two soft panels above the footer (company site only; owner decisions 2026-12-20):
      left   the two newest published blog posts (Site → Website content → Blog), each opening the article page
      right  the active testimonials (Site → Website content → Testimonials), one at a time with previous / next
    A panel without data is left out; with one panel it takes the whole row.
    Variables: $posts (Collection of StorefrontBlogPost), $testimonials (Collection of StorefrontTestimonial),
               $company, $previewSlug.
    Markers: [data-mh-blog], [data-mh-testimonials].
--}}
@php
    $storyPosts = collect($posts ?? [])->values();
    $storyQuotes = collect($testimonials ?? [])->filter(fn ($quote): bool => filled($quote->translated('quote')))->values();
@endphp
@if ($storyPosts->isNotEmpty() || $storyQuotes->isNotEmpty())
    <section class="mh-section" aria-label="{{ __('Stories') }}">
        <div class="mh-container">
            <div class="mh-stories {{ $storyPosts->isNotEmpty() && $storyQuotes->isNotEmpty() ? '' : 'is-single' }}">
                @if ($storyPosts->isNotEmpty())
                    <div class="mh-panel" data-mh-blog>
                        <h2 class="mh-section-title mb-6 lg:mb-8">{{ __('From our blog') }}</h2>
                        <ul class="flex flex-col gap-5">
                            @foreach ($storyPosts as $storyPost)
                                @php
                                    $storyUrl = ($previewSlug ?? null) ? null : route('storefront.blog.show', $storyPost->slug);
                                    $storyCover = \App\Support\CompanyMedia::publicUrl($storyPost->cover_image, $company);
                                    $storyTag = collect(explode(',', (string) $storyPost->translated('tags')))->map(fn ($tag) => trim($tag))->filter()->first();
                                @endphp
                                <li>
                                    <{{ $storyUrl ? 'a' : 'div' }} class="mh-story" @if ($storyUrl) href="{{ $storyUrl }}" @endif>
                                        @if ($storyCover)
                                            <img class="mh-story-cover" src="{{ $storyCover }}" alt="" width="160" height="100" loading="lazy" decoding="async">
                                        @endif
                                        <span class="min-w-0">
                                            <span class="mh-story-title">{{ $storyPost->translated('title') }}</span>
                                            <span class="mh-story-meta">
                                                @if ($storyPost->published_at)
                                                    {{ \App\Support\LocalTime::date($storyPost->published_at) }}
                                                @endif
                                                @if ($storyTag)
                                                    <span aria-hidden="true">·</span> <strong>{{ $storyTag }}</strong>
                                                @endif
                                            </span>
                                        </span>
                                    </{{ $storyUrl ? 'a' : 'div' }}>
                                </li>
                            @endforeach
                        </ul>
                    </div>
                @endif
                @if ($storyQuotes->isNotEmpty())
                    <div class="mh-panel" data-mh-testimonials x-data="{ active: 0, count: {{ $storyQuotes->count() }} }">
                        <div class="mb-6 flex items-center justify-between gap-4 lg:mb-8">
                            <h2 class="mh-section-title">{{ __('What our customers say') }}</h2>
                            @if ($storyQuotes->count() > 1)
                                <div class="flex shrink-0 gap-2.5">
                                    <button type="button" class="mh-round-btn" @click="active = (active + count - 1) % count" aria-label="{{ __('Previous') }}"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="m15 18-6-6 6-6"/></svg></button>
                                    <button type="button" class="mh-round-btn" @click="active = (active + 1) % count" aria-label="{{ __('Next') }}"><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4"><path stroke-linecap="round" stroke-linejoin="round" d="m9 18 6-6-6-6"/></svg></button>
                                </div>
                            @endif
                        </div>
                        @foreach ($storyQuotes as $quoteIndex => $storyQuote)
                            @php
                                $quoteRating = max(0, min(5, (int) $storyQuote->rating));
                                $quotePhoto = \App\Support\CompanyMedia::publicUrl($storyQuote->photo, $company);
                            @endphp
                            <figure class="mh-quote" @if ($quoteIndex > 0) x-cloak hidden @endif x-show="active === {{ $quoteIndex }}" :hidden="active !== {{ $quoteIndex }}">
                                @if ($quoteRating > 0)
                                    <span class="mh-stars mh-quote-stars" role="img" aria-label="{{ __('Rated :rating out of 5', ['rating' => $quoteRating]) }}">
                                        @for ($star = 1; $star <= 5; $star++)
                                            <svg class="{{ $star <= $quoteRating ? '' : 'is-empty' }}" aria-hidden="true" viewBox="0 0 20 20" fill="currentColor"><path d="M9.05 2.93c.3-.92 1.6-.92 1.9 0l1.26 3.88a1 1 0 0 0 .95.69h4.08c.97 0 1.37 1.24.59 1.81l-3.3 2.4a1 1 0 0 0-.36 1.12l1.26 3.88c.3.92-.75 1.69-1.54 1.12l-3.3-2.4a1 1 0 0 0-1.18 0l-3.3 2.4c-.78.57-1.83-.2-1.53-1.12l1.26-3.88a1 1 0 0 0-.36-1.12l-3.3-2.4c-.78-.57-.38-1.81.59-1.81h4.08a1 1 0 0 0 .95-.69l1.26-3.88Z"/></svg>
                                        @endfor
                                    </span>
                                @endif
                                <blockquote class="mh-quote-text">{{ $storyQuote->translated('quote') }}</blockquote>
                                <figcaption class="mh-quote-author">
                                    @if ($quotePhoto)
                                        <img src="{{ $quotePhoto }}" alt="" width="40" height="40" loading="lazy" decoding="async">
                                    @else
                                        <span class="mh-quote-initial" aria-hidden="true">{{ mb_strtoupper(mb_substr((string) $storyQuote->translated('author_name'), 0, 1)) }}</span>
                                    @endif
                                    <span class="min-w-0">
                                        <span class="mh-quote-name">{{ $storyQuote->translated('author_name') }}</span>
                                        @if (filled($storyQuote->translated('author_role')))
                                            <span class="mh-quote-role">{{ $storyQuote->translated('author_role') }}</span>
                                        @endif
                                    </span>
                                </figcaption>
                            </figure>
                        @endforeach
                    </div>
                @endif
            </div>
        </div>
    </section>
@endif
