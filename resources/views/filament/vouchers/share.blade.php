{{--
    The Share window of a debit voucher (owner request 2026-11-20): the message with the signed link, a WhatsApp button,
    the phone's own share sheet (Messenger, Telegram and the rest) where the browser has one, and Copy link.
--}}
<div
    class="space-y-4"
    x-data="{
        link: @js($url),
        text: @js($message),
        copied: false,
        canShare: !! navigator.share,
        async copy() {
            try { await navigator.clipboard.writeText(this.link); } catch (error) { this.$refs.link.select(); try { document.execCommand('copy'); } catch (ignored) {} }
            this.copied = true;
            setTimeout(() => this.copied = false, 2000);
        },
        async share() {
            try { await navigator.share({ text: this.text }); } catch (ignored) {}
        },
    }"
>
    <div class="flex items-center gap-1.5 text-sm font-medium text-gray-950 dark:text-white">
        {{ __('Message') }}
        <x-info-tip :text="__('The link opens the voucher as a PDF without signing in, and works only while the voucher is waiting to be paid. Once it is paid, rejected or cancelled it only says that it is closed.')" />
    </div>

    <div class="whitespace-pre-line rounded-lg bg-gray-50 p-3 text-sm text-gray-950 ring-1 ring-gray-950/5 dark:bg-white/5 dark:text-white dark:ring-white/10" data-share-message>{{ $message }}</div>

    <div class="flex flex-wrap gap-2">
        <a :href="'https://wa.me/?text=' + encodeURIComponent(text)" target="_blank" rel="noopener" class="fi-btn fi-btn-size-md fi-color fi-color-success inline-flex items-center gap-1.5 rounded-lg bg-custom-600 px-3 py-2 text-sm font-semibold text-white shadow-sm" style="--c-600: var(--success-600)">
            {{ __('WhatsApp') }}
        </a>
        <button type="button" x-show="canShare" x-cloak x-on:click="share()" class="inline-flex items-center gap-1.5 rounded-lg bg-white px-3 py-2 text-sm font-semibold text-gray-950 shadow-sm ring-1 ring-gray-950/10 dark:bg-white/5 dark:text-white dark:ring-white/20">
            {{ __('Share') }}…
        </button>
        <button type="button" x-on:click="copy()" class="inline-flex items-center gap-1.5 rounded-lg bg-white px-3 py-2 text-sm font-semibold text-gray-950 shadow-sm ring-1 ring-gray-950/10 dark:bg-white/5 dark:text-white dark:ring-white/20">
            <span x-show="! copied">{{ __('Copy link') }}</span>
            <span x-show="copied" x-cloak>{{ __('Copied') }}</span>
        </button>
        <a href="{{ $url }}" target="_blank" rel="noopener" class="inline-flex items-center gap-1.5 rounded-lg px-3 py-2 text-sm font-semibold text-primary-600 dark:text-primary-400">
            {{ __('Open the PDF') }}
        </a>
    </div>

    <input x-ref="link" type="text" readonly value="{{ $url }}" class="sr-only" tabindex="-1" aria-hidden="true">
</div>
