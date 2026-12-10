<x-filament-panels::page>
    @php
        $categories = $this->categories();
        $article = $this->activeArticle();
        $guideCount = $categories->sum(fn ($category): int => $category->articles->count());
    @endphp

    <div class="zz-doc-page">
        <section class="zz-doc-hero">
            <div class="zz-doc-hero-copy">
                <span class="zz-doc-eyebrow"><i></i>{{ __('Guide library') }}</span>
                <h2>{{ __('Documentation') }}</h2>
                <p>{{ __('Step-by-step guides for every desk in the ERP.') }}</p>
            </div>
            <div class="zz-doc-search">
                <x-filament::input.wrapper prefix-icon="heroicon-o-magnifying-glass">
                    <x-filament::input
                        type="text"
                        wire:model.live.debounce.400ms="search"
                        :placeholder="__('Search guides...')"
                    />
                </x-filament::input.wrapper>
            </div>
        </section>

        <div class="zz-doc-shell">
            <aside class="zz-doc-rail">
                <div class="zz-doc-rail-head">
                    <span>{{ __('Browse guides') }}</span>
                    <b>{{ $guideCount }}</b>
                </div>

                @if ($categories->isEmpty())
                    {{-- info-tip:keep (empty state) --}}
                    <p class="zz-doc-empty">
                        {{ __('No guides match your search yet.') }}
                    </p>
                @else
                    <nav class="zz-doc-nav">
                        @foreach ($categories as $category)
                            <div class="zz-doc-cat">
                                <div class="zz-doc-cat-head">
                                    @if ($category->icon)
                                        <x-filament::icon :icon="$category->icon" class="zz-doc-cat-icon" />
                                    @endif
                                    <span>{{ $category->name }}</span>
                                    <em>{{ $category->articles->count() }}</em>
                                </div>

                                <ul class="zz-doc-list">
                                    @foreach ($category->articles as $categoryArticle)
                                        <li>
                                            <button
                                                type="button"
                                                wire:click="selectArticle({{ $categoryArticle->id }})"
                                                class="zz-doc-link {{ $article?->id === $categoryArticle->id ? 'is-active' : '' }}"
                                            >
                                                <span>{{ $categoryArticle->title }}</span>
                                                <x-filament::icon icon="heroicon-m-chevron-right" class="zz-doc-link-chevron" />
                                            </button>
                                        </li>
                                    @endforeach
                                </ul>
                            </div>
                        @endforeach
                    </nav>
                @endif
            </aside>

            <article class="zz-doc-article">
                @if ($article)
                    <header class="zz-doc-article-head">
                        <span class="zz-doc-kicker">{{ $article->category?->name ?? __('Documentation') }}</span>
                        <h1>{{ $article->title }}</h1>
                        <p>{{ __('Last updated :date', ['date' => $article->updated_at->localFormat('d M, Y')]) }}</p>
                    </header>

                    <div class="storefront-richtext zz-doc-prose">
                        {{ \Filament\Forms\Components\RichEditor\RichContentRenderer::make($article->content) }}
                    </div>
                @else
                    {{-- info-tip:keep (empty state) --}}
                    <div class="zz-doc-empty-state">
                        <span class="zz-doc-empty-icon">
                            <x-filament::icon icon="heroicon-o-book-open" />
                        </span>
                        <p class="zz-doc-empty-title">{{ __('No guides yet') }}</p>
                        <p class="zz-doc-empty-copy">
                            {{ __('No guide selected yet. Ask an administrator to add step-by-step guides in Settings → Documentation.') }}
                        </p>
                    </div>
                @endif
            </article>
        </div>
    </div>
</x-filament-panels::page>
