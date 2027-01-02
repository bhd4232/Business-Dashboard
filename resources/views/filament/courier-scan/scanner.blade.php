{{-- The scan box of the parcel and return scan pages: type or scan a number and press Enter, or read the
     barcode with the phone's camera. The page's `code` property and `scan()` method do the rest. --}}
<div
    x-data="{
        camera: false,
        stream: null,
        timer: null,
        last: '',
        async start() {
            if (!('BarcodeDetector' in window)) {
                alert(@js(__('This browser cannot read barcodes with the camera. Use a barcode scanner or type the number.')));
                return;
            }
            try {
                this.stream = await navigator.mediaDevices.getUserMedia({ video: { facingMode: 'environment' } });
                this.camera = true;
                await this.$nextTick();
                this.$refs.video.srcObject = this.stream;
                await this.$refs.video.play();
                const detector = new BarcodeDetector({ formats: ['code_128', 'qr_code'] });
                this.timer = setInterval(async () => {
                    const found = await detector.detect(this.$refs.video).catch(() => []);
                    if (found.length && found[0].rawValue !== this.last) {
                        this.last = found[0].rawValue;
                        $wire.set('code', this.last);
                        $wire.scan();
                    }
                }, 400);
            } catch (error) {
                this.stop();
                alert(error && error.name === 'NotAllowedError'
                    ? @js(__('The camera is not allowed. Update the app, or allow the camera for it in the phone\'s settings.'))
                    : @js(__('The camera could not be opened.')));
            }
        },
        // The panel changes pages without reloading, so the camera is switched off when this box goes away.
        destroy() { this.stop(); },
        stop() {
            clearInterval(this.timer);
            if (this.stream) { this.stream.getTracks().forEach((track) => track.stop()); }
            this.stream = null;
            this.camera = false;
            this.last = '';
        },
    }"
    x-on:beforeunload.window="stop()"
>
    <x-filament::section>
        <div class="flex flex-wrap items-center gap-3">
            <div class="min-w-0 basis-full sm:basis-0 sm:grow">
                <x-filament::input.wrapper prefix-icon="heroicon-o-qr-code">
                    <x-filament::input
                        type="text"
                        wire:model="code"
                        wire:keydown.enter="scan"
                        autofocus
                        autocomplete="off"
                        inputmode="text"
                        :placeholder="$label"
                        :aria-label="$label"
                    />
                </x-filament::input.wrapper>
            </div>
            <div class="flex grow items-center gap-3 sm:grow-0">
                <x-filament::button type="button" wire:click="scan" class="grow sm:grow-0">{{ $button }}</x-filament::button>
                <x-filament::icon-button icon="heroicon-o-camera" color="gray" size="lg" :label="__('Use camera')" :tooltip="__('Use camera')" x-show="! camera" x-on:click="start()" />
                <x-filament::icon-button icon="heroicon-o-video-camera-slash" color="danger" size="lg" :label="__('Stop camera')" :tooltip="__('Stop camera')" x-show="camera" x-cloak x-on:click="stop()" />
            </div>
        </div>
        <div x-show="camera" x-cloak class="mt-4">
            <video x-ref="video" playsinline muted class="max-h-64 w-full rounded-lg bg-black object-contain"></video>
        </div>
    </x-filament::section>
</div>
