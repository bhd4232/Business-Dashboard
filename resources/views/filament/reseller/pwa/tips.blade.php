{{-- The three ⓘ texts with the steps to install the portal as an app; the script shows the one that fits this phone. --}}
<span data-pwa-tip="prompt" hidden>
    <x-info-tip :text="__('Press Install app. Your phone asks once to confirm, then the portal is on your home screen and opens like any other app, without the browser bar.')" />
</span>
<span data-pwa-tip="ios" hidden>
    <x-info-tip :text="__('On iPhone, open this page in Safari, press the Share button, then Add to Home Screen. The portal is then on your home screen and opens like any other app.')" />
</span>
<span data-pwa-tip="other" hidden>
    <x-info-tip :text="__('Open the browser menu (the three dots), then press Install app or Add to Home screen. The portal is then on your home screen and opens like any other app. Chrome offers this.')" />
</span>
