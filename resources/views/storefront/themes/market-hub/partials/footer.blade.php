{{--
    Market Hub footer (DESIGN.md §3 items 16-19): CTA band, trust row, footer columns and the bottom bar.
    Rendered inside themes/market-hub/layout.blade.php (all of its variables are available).
    - Company site: the CTA band comes from the Marketplace campaign fields (Storefront Settings), the columns from
      the Footer Builder (storefront/partials/footer-blocks/*, restyled by the .mh-footer-blocks wrapper), the bottom
      bar from its "bottom bar" and "payment methods" blocks.
    - Reseller store: only the reseller's own details (same data rules as storefront/partials/reseller-footer):
      a WhatsApp / call band from the reseller's own contact, and partials/reseller-footer for the columns.
    A piece without real data is left out.
--}}
@php
    $mhTrustItems = $setting->marketplace_trust_strip_enabled ? $setting->marketplaceTrustItems() : [];

    if ($mhIsReseller) {
        $mhResellerAbout = trim((string) $storeReseller->reseller_about);
        $mhResellerWhatsapp = preg_replace('/\D+/', '', (string) $storeReseller->reseller_whatsapp);
        $mhResellerPhone = trim((string) $storeReseller->reseller_phone);
        $mhResellerFacebook = trim((string) $storeReseller->reseller_facebook);
        $mhResellerSetUp = $mhResellerAbout !== '' || $mhResellerWhatsapp !== '' || $mhResellerPhone !== '' || $mhResellerFacebook !== '';

        $mhCta = ($mhResellerWhatsapp !== '' || $mhResellerPhone !== '') ? [
            'heading' => __('Have a question?'),
            'text' => __('Contact :name directly.', ['name' => $brandName]),
            'whatsapp' => $mhResellerWhatsapp !== '' ? 'https://wa.me/'.$mhResellerWhatsapp : null,
            'phone' => $mhResellerPhone !== '' ? 'tel:'.preg_replace('/[^\d+]/', '', $mhResellerPhone) : null,
        ] : null;
    } else {
        $mhFooterBlocks = collect($setting->footerBlocks());
        $mhBlockOf = fn (string $type): ?array => $mhFooterBlocks->first(fn (array $block): bool => ($block['type'] ?? null) === $type);
        $mhBrandBlock = $mhBlockOf('brand_about');
        $mhBottomBlock = $mhBlockOf('bottom_bar');
        $mhPaymentBlock = $mhBlockOf('payment_methods');
        // brand_about and social_links are drawn in the brand column, bottom_bar and payment_methods in the bottom bar.
        $mhColumnBlocks = $mhFooterBlocks->reject(fn (array $block): bool => in_array($block['type'] ?? null, ['brand_about', 'social_links', 'bottom_bar', 'payment_methods'], true))->values();
        $mhSocialLinks = collect($setting->social_links ?? [])->filter(fn ($link) => filled($link['url'] ?? null))->values();
        $mhAddress = trim((string) $setting->contact_address);
        $mhEmail = trim((string) $setting->contact_email);
        $mhBrandText = trim((string) ($mhBrandBlock['data']['text'] ?? ''));
        $mhFooterLogo = ($mhBrandBlock['data']['show_logo'] ?? false) ? $logoUrl : null;
        $mhFooterLogoDark = ($mhBrandBlock['data']['show_logo'] ?? false) ? $logoDarkUrl : null;

        // The subscribe band (owner decisions 2026-12-20): the admin's heading, *bold* and [coloured] words marked by
        // the admin (Storefront Settings → Market Hub header and footer), and an e-mail box that joins the company's
        // subscriber list. The staff preview has no subscribe route, so its box cannot be sent.
        $mhCtaHeading = trim((string) $setting->translated('marketplace_campaign_heading'));
        $mhCta = $mhCtaHeading !== '' ? [
            'heading' => $mhCtaHeading,
            'html' => preg_replace(['/\*(.+?)\*/u', '/\[(.+?)\]/u'], ['<strong>$1</strong>', '<span class="mh-cta-mark">$1</span>'], e($mhCtaHeading)),
            'action' => isset($previewSlug) ? null : route('storefront.subscribe'),
        ] : null;
        $mhCtaPlain = $mhCta ? trim(str_replace(['*', '[', ']'], '', $mhCtaHeading)) : null;

        // Bottom bar: the Footer Builder's own copyright and legal links (same rules as footer-blocks/bottom_bar).
        $mhBottomData = $mhBottomBlock['data'] ?? [];
        $mhCopyright = $mhBottomBlock
            ? strtr(trim((string) ($mhBottomData['copyright_text'] ?? '')) ?: '© {year} {company_name}. All rights reserved.', ['{year}' => now()->year, '{company_name}' => $company->name])
            : null;
        $mhLegalLinks = collect($mhBottomData['legal_links'] ?? [])->filter(fn ($link) => filled($link['label'] ?? null) && filled($link['page_id'] ?? null));
        $mhLegalSlugs = $mhLegalLinks->isNotEmpty()
            ? \App\Models\StorefrontPage::withoutGlobalScopes()->where('company_id', $company->getKey())->forSite($setting)->whereIn('id', $mhLegalLinks->pluck('page_id')->unique())->where('is_published', true)->pluck('slug', 'id')
            : collect();
        $mhPayments = collect($mhPaymentBlock['data']['items'] ?? [])->filter(fn ($item) => filled($item['label'] ?? null))->values();
    }
@endphp

<footer
    class="storefront-footer mh-footer mb-16 mt-12 sm:mb-0 lg:mt-20"
    data-mh-footer="{{ $mhIsReseller ? 'reseller' : 'company' }}"
    @if ($mhIsReseller) data-reseller-footer="{{ $mhResellerSetUp ? 'own' : 'default' }}" @endif
>
    @if ($mhCta)
        <section class="mh-cta" data-mh-cta aria-label="{{ $mhIsReseller ? $mhCta['heading'] : $mhCtaPlain }}">
            <svg class="mh-cta-plane" aria-hidden="true" viewBox="0 0 320 150" fill="none" stroke="currentColor" stroke-width="1.2"><path d="M4 92c60-6 110-30 150-62 22-18 30-34 18-28-20 10-16 42 10 54 40 18 92 2 126-18"/><path d="m262 64 50-14-38 40-6-18-26 4 20-12Z" stroke-linejoin="round"/></svg>
            <div class="mh-container mh-cta-inner">
                <div class="min-w-0">
                    @if ($mhIsReseller)
                        <h2 class="mh-cta-title"><strong>{{ $mhCta['heading'] }}</strong></h2>
                        @if ($mhCta['text'] ?? null)
                            <p class="mh-cta-text">{{ $mhCta['text'] }}</p>
                        @endif
                    @else
                        <h2 class="mh-cta-title">{!! $mhCta['html'] !!}</h2>
                    @endif
                </div>
                @if ($mhIsReseller)
                    <div class="mh-cta-actions">
                        @if ($mhCta['whatsapp'])
                            <a class="mh-btn mh-btn-white" href="{{ $mhCta['whatsapp'] }}" target="_blank" rel="noopener noreferrer">{{ __('Chat on WhatsApp') }}</a>
                        @endif
                        @if ($mhCta['phone'])
                            <a class="mh-btn mh-btn-dark" href="{{ $mhCta['phone'] }}">{{ __('Call us') }}</a>
                        @endif
                    </div>
                @else
                    <form class="mh-subscribe" method="POST" @if ($mhCta['action']) action="{{ $mhCta['action'] }}" @endif data-mh-subscribe>
                        @csrf
                        <svg class="mh-subscribe-icon" aria-hidden="true" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 24 24" fill="currentColor"><path d="M1.5 8.67v8.58a3 3 0 0 0 3 3h15a3 3 0 0 0 3-3V8.67l-8.93 5.5a3 3 0 0 1-3.14 0L1.5 8.67Z"/><path d="M22.5 6.91V6.75a3 3 0 0 0-3-3h-15a3 3 0 0 0-3 3v.16l9.72 5.98a1.5 1.5 0 0 0 1.56 0l9.72-5.98Z"/></svg>
                        <label class="sr-only" for="mh-subscribe-email">{{ __('Email address') }}</label>
                        <input id="mh-subscribe-email" class="mh-subscribe-input" type="email" name="email" required maxlength="190" autocomplete="email" placeholder="{{ __('Enter your email address') }}" value="{{ old('email') }}">
                        <button class="mh-subscribe-btn" type="submit" @disabled(! $mhCta['action'])>{{ __('Subscribe') }}</button>
                    </form>
                @endif
            </div>
            @if ($errors->subscribe->has('email'))
                <p class="mh-container mt-3 text-sm font-medium text-white" role="alert">{{ $errors->subscribe->first('email') }}</p>
            @endif
        </section>
    @endif

    <div class="mh-container">
        @if ($mhTrustItems !== [])
            <ul class="mh-trust" data-mh-trust>
                @foreach ($mhTrustItems as $mhTrustItem)
                    <li class="mh-trust-item">
                        <span class="mh-trust-icon" aria-hidden="true">
                            @include('storefront.themes.marketplace-pro.partials.trust-icon', ['icon' => $mhTrustItem['icon']])
                        </span>
                        <span class="min-w-0">
                            {{ $mhTrustItem['title'] }}
                            @if ($mhTrustItem['subtitle'])
                                <span class="mh-trust-sub">{{ $mhTrustItem['subtitle'] }}</span>
                            @endif
                        </span>
                    </li>
                @endforeach
            </ul>
        @endif

        @if ($mhIsReseller)
            @include('storefront.themes.market-hub.partials.reseller-footer')
        @else
            <div class="mh-footer-grid">
                <div data-mh-footer-brand>
                    @if ($mhFooterLogo)
                        <img class="h-9 w-auto {{ $mhFooterLogoDark ? 'dark:hidden' : '' }}" src="{{ $mhFooterLogo }}" alt="{{ $company->name }}" loading="lazy">
                        @if ($mhFooterLogoDark)
                            <img class="hidden h-9 w-auto dark:block" src="{{ $mhFooterLogoDark }}" alt="{{ $company->name }}" loading="lazy">
                        @endif
                    @else
                        <div class="mh-footer-brand-name">{{ $company->name }}</div>
                    @endif
                    @if (filled($mhBrandBlock['data']['tagline'] ?? null))
                        <div class="mt-1 text-sm text-[var(--mh-muted)]">{{ $mhBrandBlock['data']['tagline'] }}</div>
                    @endif
                    @if ($mhBrandText !== '')
                        <p class="mt-3 max-w-sm text-[0.9375rem] leading-6 text-[var(--mh-muted)]">{{ $mhBrandText }}</p>
                    @endif
                    @if ($mhHotline)
                        <div class="mh-footer-label">{{ __('Hotline') }}</div>
                        <a class="mh-footer-hotline" href="{{ $mhHotlineHref }}">{{ $mhHotline }}</a>
                    @endif
                    @if ($mhAddress !== '' || $mhEmail !== '')
                        <div class="mt-4 space-y-1 text-[0.9375rem] leading-6">
                            @if ($mhAddress !== '')
                                <div>{!! nl2br(e($mhAddress)) !!}</div>
                            @endif
                            @if ($mhEmail !== '')
                                <a class="hover:text-[var(--storefront-brand)]" href="mailto:{{ $mhEmail }}">{{ $mhEmail }}</a>
                            @endif
                        </div>
                    @endif
                    @if ($mhSocialLinks->isNotEmpty())
                        <div class="mt-6 flex flex-wrap gap-2.5">
                            @foreach ($mhSocialLinks as $mhSocial)
                                <a class="mh-social" href="{{ $mhSocial['url'] }}" target="_blank" rel="noopener" aria-label="{{ \App\Models\StorefrontSetting::SOCIAL_PLATFORMS[$mhSocial['platform'] ?? ''] ?? __('Social link') }}">
                                    @include('storefront.partials.social-icon', ['platform' => $mhSocial['platform'] ?? null])
                                </a>
                            @endforeach
                        </div>
                    @endif
                </div>

                @foreach ($mhColumnBlocks as $mhBlock)
                    <div class="mh-footer-blocks">
                        @includeIf('storefront.partials.footer-blocks.'.$mhBlock['type'], ['data' => $mhBlock['data'] ?? []])
                    </div>
                @endforeach
            </div>

            @if ($sisterCompanies->isNotEmpty())
                <div class="flex flex-wrap items-center gap-3 border-t border-[var(--mh-border)] py-5">
                    <span class="text-sm font-semibold">{{ __('Our other brands') }}</span>
                    @foreach ($sisterCompanies as $sisterCompany)
                        <a class="mh-chip" href="https://{{ $sisterCompany->domain }}" target="_blank" rel="noopener">{{ $sisterCompany->name }}</a>
                    @endforeach
                </div>
            @endif
        @endif
    </div>

    <div class="mh-bottom-bar" data-mh-bottom-bar>
        <div class="mh-container mh-bottom-bar-inner">
            <div class="flex flex-col gap-1">
                @if ($mhIsReseller)
                    <span>&copy; {{ now()->year }} <strong>{{ $brandName }}</strong></span>
                @elseif ($mhCopyright)
                    <span>{{ $mhCopyright }}</span>
                @endif
                @if (! $mhIsReseller && filled($mhBottomData['center_text'] ?? null))
                    <span>{{ $mhBottomData['center_text'] }}</span>
                @endif
                @if (! $mhIsReseller && filled($mhBottomData['right_text'] ?? null))
                    <span>{!! str_replace('{heart}', '<span class="text-red-500" aria-hidden="true">&hearts;</span>', e($mhBottomData['right_text'])) !!}</span>
                @endif
            </div>

            @if (! $mhIsReseller && $mhPayments->isNotEmpty())
                <div class="mh-pay" aria-label="{{ filled($mhPaymentBlock['data']['heading'] ?? null) ? $mhPaymentBlock['data']['heading'] : __('Payment methods') }}" data-mh-payments>
                    @foreach ($mhPayments as $mhPayment)
                        <span class="mh-pay-item">{{ $mhPayment['label'] }}</span>
                    @endforeach
                </div>
            @endif

            <div class="flex flex-wrap items-center justify-center gap-x-5 gap-y-2">
                @if (! $mhIsReseller && $mhLegalLinks->isNotEmpty())
                    <nav class="flex flex-wrap items-center justify-center gap-x-4 gap-y-1" aria-label="{{ __('Legal') }}">
                        @foreach ($mhLegalLinks as $mhLegalLink)
                            @continue(! $mhLegalSlugs->has($mhLegalLink['page_id']))
                            <a class="hover:text-[var(--storefront-brand)]" href="{{ $pageUrl($mhLegalSlugs->get($mhLegalLink['page_id'])) }}">{{ $mhLegalLink['label'] }}</a>
                        @endforeach
                    </nav>
                @endif
                <div class="mh-lang" role="group" aria-label="{{ __('Language') }}">
                    @foreach ($mhLocales as $locale => $localeLabel)
                        <a href="{{ $mhLocaleUrl($locale) }}" hreflang="{{ $locale }}" lang="{{ $locale }}" @if (app()->getLocale() === $locale) aria-current="true" @endif>{!! $mhFlags[$locale] !!} {{ $localeLabel }}</a>
                    @endforeach
                </div>
            </div>
        </div>
    </div>
</footer>
