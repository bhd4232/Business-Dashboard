{{-- The three ⓘ texts with the steps to install the portal as an app; the script shows the one that fits this phone. --}}
<span data-pwa-tip="prompt" hidden>
    <x-info-tip :text="__('Press Install app. Your phone asks once to confirm, then the portal is on your home screen and opens like any other app, without the browser bar.')" />
</span>
<span data-pwa-tip="ios" hidden>
    <x-info-tip :text="__('On iPhone, use Safari: press the Share button (the square with an arrow, or under the three-dot menu), choose Add to Home Screen, keep Open as Web App on, then press Add. Open the portal from your home screen and sign in once more there.')" />
</span>
<span data-pwa-tip="ios-app" hidden>
    <x-info-tip :text="__('This page is open inside another app (Facebook, Messenger, Instagram and the like), which cannot add it to your home screen. Press the menu there (the three dots or the compass icon), choose Open in Safari, then press Share and Add to Home Screen.')" />
</span>
<span data-pwa-tip="other" hidden>
    <x-info-tip :text="__('Open the browser menu (the three dots), then press Install app or Add to Home screen. The portal is then on your home screen and opens like any other app. Chrome offers this.')" />
</span>
