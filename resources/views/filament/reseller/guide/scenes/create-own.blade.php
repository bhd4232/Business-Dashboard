<div class="fi-page">
    

    <div class="fi-page-header-main-ctn">
        
                    
                            <header class="fi-header fi-header-has-subheading">
    
                    

    
            <div>        
        
        

                    <h1 class="fi-header-heading">
                {{ __('Create order') }}
            </h1>
        
        

                    <p class="fi-header-subheading">
                {{ __('Own courier · advance payment') }}
            </p>
            
            </div>
    
    
    
                    

    
            <div class="fi-header-actions-ctn">
                    
        

        
        <button type="button" class="rg-open" data-rg-open="create-order" title="{{ __('Watch a short video guide for this page') }}" aria-label="{{ __('Guide') }}">
    <svg viewBox="0 0 20 20" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="M6.3 3.8a1 1 0 0 1 1.5-.86l8 5.2a1 1 0 0 1 0 1.72l-8 5.2A1 1 0 0 1 6.3 14.2V3.8Z"></path></svg>
    <span>{{ __('Guide') }}</span>
</button>

    
            
        </div>
    
    </header>
                    
        <div class="fi-page-main">
            
            <div class="fi-page-content">
                

                

                

                <form class="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_22rem]">
        <div class="space-y-6">
            
        <div class="fi-grid  fi-sc  fi-sc-has-gap" style="--cols-default: repeat(1, minmax(0, 1fr));" data-has-alpine-state="true">
                                                
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;" data-has-alpine-state="true">
                            <div class="fi-sc-component">
                    
        <div class="fi-sc-section">
            
            
            <section class="fi-section fi-section-has-header" data-has-alpine-state="true" id="rg-method">
                                    <header class="fi-section-header">
                        
                                                    <div class="fi-section-header-text-ctn">
                                                                    <h2 class="fi-section-header-heading">
                                        1 · {{ __('Delivery method') }}                                    </h2>
                                
                                                            </div>
                        
                        
                                            </header>
                
                                    <div class="fi-section-content-ctn">
                        
        <div class="fi-section-content fi-grid lg:fi-grid-cols  fi-sc  fi-sc-has-gap" style="--cols-lg: repeat(2, minmax(0, 1fr)); --cols-default: repeat(1, minmax(0, 1fr));">
                                                
        <div class="fi-grid-col" style="--col-span-default: 1 / -1;" data-has-alpine-state="true">
                            <div class="fi-sc-component">
                    
        <div data-field-wrapper="" class="fi-fo-field">
                            
            
            
                            <div class="fi-fo-field-content-col">
                    
                                            
        <div role="radiogroup" class="rp-radio-cards rp-radio-cards-row fi-grid fi-grid-direction-col  fi-fo-radio" style="--cols-default: 1;">
                                        
                <label class="fi-fo-radio-label" id="rg-r-store">
                    <input type="radio" value="store" class="fi-radio-input fi-valid" readonly="">

                    <div class="fi-fo-radio-label-text">
                        <p>{{ __('The store delivers') }}</p>

                                                    <p class="fi-fo-radio-label-description">
                                {{ __('Cash on delivery. The store collects the money from your customer and makes your profit payable.') }}                            </p>
                                            </div>
                </label>
                            
                <label class="fi-fo-radio-label" id="rg-r-own">
                    <input type="radio" value="own" class="fi-radio-input fi-valid" checked="" readonly="">

                    <div class="fi-fo-radio-label-text">
                        <p>{{ __('My own courier') }}</p>

                                                    <p class="fi-fo-radio-label-description">
                                {{ __('I pay the full amount in advance and send the parcel with my own courier.') }}                            </p>
                                            </div>
                </label>
                            
                <label class="fi-fo-radio-label" id="rg-r-zero">
                    <input type="radio" value="zero" class="fi-radio-input fi-valid" readonly="">

                    <div class="fi-fo-radio-label-text">
                        <p>{{ __('Zero condition') }}</p>

                                                    <p class="fi-fo-radio-label-description">
                                {{ __('My customer already paid. I pay the store price and the delivery charge in advance and the store delivers with nothing to collect.') }}                            </p>
                                            </div>
                </label>
                    </div>

                            
                    
                                    </div>
                    </div>

                        </div>
                    </div>

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;" data-has-alpine-state="true">
                            <div class="fi-sc-component">
                    
        <div data-field-wrapper="" class="fi-fo-field" id="rg-courier">
            
                            <div class="fi-fo-field-label-col">
                    
                    <div class="fi-fo-field-label-ctn">
                        
                                                    <label class="fi-fo-field-label">
                                
                                                                    <span class="fi-fo-field-label-content">
                                        {{ __('Courier name') }}                                    </span>
                                
                                                            </label>
                        
                                            </div>

                                    </div>
            
                            <div class="fi-fo-field-content-col">
                    
                                            
        <div class="fi-fo-text-input fi-input-wrp">
            
                        <div class="fi-input-wrp-content-ctn">
                
        <input maxlength="100" placeholder="{{ __('For example Pathao, Steadfast') }}" type="text" class="fi-input" readonly="" data-rg-fill="Pathao">

        
                    </div>

                    </div>

                            
                    
                                    </div>
                    </div>

                        </div>
                    </div>

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;" data-has-alpine-state="true">
                            <div class="fi-sc-component">
                    
        <div data-field-wrapper="" class="fi-fo-field" id="rg-parcel">
            
                            <div class="fi-fo-field-label-col">
                    
                    <div class="fi-fo-field-label-ctn">
                        
                                                    <label class="fi-fo-field-label">
                                
                                                                    <span class="fi-fo-field-label-content">
                                        {{ __('Parcel ID') }}
                                                                            </span>
                                
                                                            </label>
                        
                                            </div>

                                    </div>
            
                            <div class="fi-fo-field-content-col">
                    
                                            
        <div class="fi-fo-text-input fi-input-wrp">
            
                        <div class="fi-input-wrp-content-ctn">
                
        <input maxlength="100" required="required" type="text" class="fi-input" readonly="" data-rg-fill="PK-2026-1043">

        
                    </div>

                    </div>

                            
                    
        <div class="fi-sc fi-inline  fi-sc-has-gap fi-sc-dense">
                                                
        <div data-has-alpine-state="true">
                            <div class="fi-sc-component">
                    
        <span class="fi-sc-text">
            {{ __('The parcel or consignment ID from your courier. The store puts it on the package.') }}        </span>

                        </div>
                    </div>

                                            </div>

        
                                    </div>
                    </div>

                        </div>
                    </div>

                                            </div>

        
                                            </div>
                            </section>

                    </div>

                        </div>
                    </div>

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;" data-has-alpine-state="true">
                            <div class="fi-sc-component">
                    
        <div class="fi-sc-section">
            
            
            <section class="fi-section fi-section-has-header" data-has-alpine-state="true" id="rg-customer">
                                    <header class="fi-section-header">
                        
                                                    <div class="fi-section-header-text-ctn">
                                                                    <h2 class="fi-section-header-heading">
                                        2 · {{ __('Customer') }}                                    </h2>
                                
                                                            </div>
                        
                        
                                            </header>
                
                                    <div class="fi-section-content-ctn">
                        
        <div class="fi-section-content fi-grid lg:fi-grid-cols  fi-sc  fi-sc-has-gap" style="--cols-lg: repeat(2, minmax(0, 1fr)); --cols-default: repeat(1, minmax(0, 1fr));">
                                                
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;" data-has-alpine-state="true">
                            <div class="fi-sc-component">
                    
        <div data-field-wrapper="" class="fi-fo-field" id="rg-f-name">
            
                            <div class="fi-fo-field-label-col">
                    
                    <div class="fi-fo-field-label-ctn">
                        
                                                    <label class="fi-fo-field-label">
                                
                                                                    <span class="fi-fo-field-label-content">
                                        {{ __('Customer name') }}
                                                                            </span>
                                
                                                            </label>
                        
                                            </div>

                                    </div>
            
                            <div class="fi-fo-field-content-col">
                    
                                            
        <div class="fi-fo-text-input fi-input-wrp">
            
                        <div class="fi-input-wrp-content-ctn">
                
        <input maxlength="255" placeholder="{{ __('Full name') }}" required="required" type="text" class="fi-input" value="Karim Uddin" readonly="" data-rg-fill="{{ __('Karim Uddin') }}">

        
                    </div>

                    </div>

                            
                    
                                    </div>
                    </div>

                        </div>
                    </div>

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;" data-has-alpine-state="true">
                            <div class="fi-sc-component">
                    
        <div data-field-wrapper="" class="rp-phone-field fi-fo-field" id="rg-f-phone">
            
                            <div class="fi-fo-field-label-col">
                    
                    <div class="fi-fo-field-label-ctn">
                        
                                                    <label class="fi-fo-field-label">
                                
                                                                    <span class="fi-fo-field-label-content">
                                        {{ __('Phone') }}
                                                                            </span>
                                
                                                            </label>
                        
                                            </div>

                                    </div>
            
                            <div class="fi-fo-field-content-col">
                    
                                            
        <div class="fi-fo-text-input fi-input-wrp">
                            <div class="fi-input-wrp-prefix fi-input-wrp-prefix-has-content fi-input-wrp-prefix-has-label">
                    
                    
                    
                                            <span class="fi-input-wrp-label">
                            +88                        </span>
                                    </div>
            
                        <div class="fi-input-wrp-content-ctn">
                
        <input maxlength="40" placeholder="{{ __('01XXXXXXXXX') }}" required="required" type="tel" class="fi-input" value="01712345678" readonly="">

        
                    </div>

                    </div>

                            
                    
        <div class="fi-sc fi-inline  fi-sc-has-gap fi-sc-dense">
                                                
        <div data-has-alpine-state="true">
                            <div class="fi-sc-component">
                    
        <span class="fi-sc-text">
            {{ __('An 11 digit mobile number') }}        </span>

                        </div>
                    </div>

                                            </div>

        
                                    </div>
                    </div>

                        </div>
                    </div>

                                                                        
        <div class="fi-grid-col" style="--col-span-default: 1 / -1;" data-has-alpine-state="true">
                            <div class="fi-sc-component">
                    <div class="w-full min-w-0 space-y-2 rounded-xl border p-3 text-sm border-gray-200 bg-gray-50 dark:border-white/10 dark:bg-white/5">
    <div class="flex flex-wrap items-center justify-between gap-2">
        <p class="flex items-center gap-2 font-semibold text-gray-700 dark:text-gray-300">
            <svg class="fi-icon fi-size-md h-5 w-5 shrink-0" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="M9.879 7.519c1.171-1.025 3.071-1.025 4.242 0 1.172 1.025 1.172 2.687 0 3.712-.203.179-.43.326-.67.442-.745.361-1.45.999-1.45 1.827v.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Zm-9 5.25h.008v.008H12v-.008Z"></path>
</svg>
            <span>
                {{ __('No courier history') }}
                            </span>
        </p>

                    <a href="#" target="_blank" rel="noopener" class="text-xs font-medium text-primary-600 underline dark:text-primary-400">
                {{ __('Full report') }}
            </a>
            </div>

    
        
    
    
    </div>
                </div>
                    </div>

                                                                        
        <div class="fi-grid-col  md:fi-grid-col-span" style="--col-span-default: 1 / -1; --col-span-md: span 1 / span 1;" data-has-alpine-state="true">
                            <div class="fi-sc-component">
                    
        <div data-field-wrapper="" class="fi-fo-textarea-wrp fi-fo-field" id="rg-addr">
            
                            <div class="fi-fo-field-label-col">
                    
                    <div class="fi-fo-field-label-ctn">
                        
                                                    <label class="fi-fo-field-label">
                                
                                                                    <span class="fi-fo-field-label-content">
                                        {{ __('Delivery address') }}
                                                                            </span>
                                
                                                            </label>
                        
                                            </div>

                                    </div>
            
                            <div class="fi-fo-field-content-col">
                    
                                            
        <div class="fi-fo-textarea fi-input-wrp">
            
                        <div class="fi-input-wrp-content-ctn">
                
        <div>
            <textarea maxlength="1000" placeholder="{{ __('House, road, area, district') }}" required="required" rows="3" data-has-alpine-state="true">{{ __('Mirpur 10, Dhaka') }}</textarea>
        </div>

                    </div>

                    </div>

                            
                    
                                    </div>
                    </div>

                        </div>
                    </div>

                                                                        
        <div class="fi-grid-col  md:fi-grid-col-span" style="--col-span-default: 1 / -1; --col-span-md: span 1 / span 1;" data-has-alpine-state="true">
                            <div class="fi-sc-component">
                    
        <div data-field-wrapper="" class="fi-fo-textarea-wrp fi-fo-field" id="rg-note">
            
                            <div class="fi-fo-field-label-col">
                    
                    <div class="fi-fo-field-label-ctn">
                        
                                                    <label class="fi-fo-field-label">
                                
                                                                    <span class="fi-fo-field-label-content">
                                        {{ __('Note (optional)') }}                                    </span>
                                
                                                            </label>
                        
                                            </div>

                                    </div>
            
                            <div class="fi-fo-field-content-col">
                    
                                            
        <div class="fi-fo-textarea fi-input-wrp">
            
                        <div class="fi-input-wrp-content-ctn">
                
        <div>
            <textarea maxlength="1000" placeholder="{{ __('Any instruction for the courier') }}" rows="3" data-has-alpine-state="true"></textarea>
        </div>

                    </div>

                    </div>

                            
                    
                                    </div>
                    </div>

                        </div>
                    </div>

                                            </div>

        
                                            </div>
                            </section>

                    </div>

                        </div>
                    </div>

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;" data-has-alpine-state="true">
                            <div class="fi-sc-component">
                    
        <div class="rp-lines-section fi-sc-section">
            
            
            <section class="fi-section fi-section-has-header" data-has-alpine-state="true" id="rg-products">
                                    <header class="fi-section-header">
                        
                                                    <div class="fi-section-header-text-ctn">
                                                                    <h2 class="fi-section-header-heading">
                                        3 · {{ __('Products') }} <span class="rp-count-chip">{{ trans_choice(':count item|:count items', 1, ['count' => 1]) }}</span>                                    </h2>
                                
                                                            </div>
                        
                                                    <div class="fi-section-header-after-ctn">
                                
        <div class="fi-sc fi-inline fi-align-end fi-sc-has-gap fi-sc-dense">
                                                <div class="fi-sc-action">
                                                    
        
        
        

        
                                                    </div>
                                    </div>

                                    </div>
                        
                                            </header>
                
                                    <div class="fi-section-content-ctn">
                        
        <div class="fi-section-content fi-grid  fi-sc  fi-sc-has-gap" style="--cols-default: repeat(1, minmax(0, 1fr));">
                                                
        

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;" data-has-alpine-state="true">
                            <div class="fi-sc-component">
                    
        <div data-field-wrapper="" class="fi-fo-field">
                            
            
            
                            <div class="fi-fo-field-content-col">
                    
                                            
        <div id="rg-lines" role="group" class="rp-lines fi-fo-repeater">
            
                            <ul data-sortable-animation-duration="300" class="fi-grid  fi-fo-repeater-items" style="--cols-default: repeat(1, minmax(0, 1fr));">
                                            
                        <li class="fi-fo-repeater-item fi-fo-repeater-item-has-header">
                                                            <div class="fi-fo-repeater-item-header">
                                    
                                    
                                                                            <ul class="fi-fo-repeater-item-header-end-actions">
                                            
                                            
                                                                                            <li>
        
        <button type="button" class="rp-remove-line fi-ac-link-action fi-link fi-size-sm  fi-color fi-color-danger fi-text-color-600 dark:fi-text-color-300">
                                                            
                            <span class="fi-link-label">
                    {{ __('Remove') }}                </span>
            
            
                    </button>

        
        </li>
                                            
                                                                                    </ul>
                                                                    </div>
                            
                            <div class="fi-fo-repeater-item-content">
                                
        <div class="fi-grid lg:fi-grid-cols  fi-sc  fi-sc-has-gap" style="--cols-lg: repeat(1, minmax(0, 1fr)); --cols-default: repeat(1, minmax(0, 1fr));">
                                                
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;" data-has-alpine-state="true">
                            <div class="fi-sc-component">
                    <span class="rp-lc rp-lc-thumb rp-thumb"></span>                </div>
                    </div>

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;" data-has-alpine-state="true">
                            <div class="fi-sc-component">
                    
        <div data-field-wrapper="" class="rp-lc rp-lc-product fi-fo-select-wrp fi-fo-field">
                            
            
            
                            <div class="fi-fo-field-content-col">
                    
                                            
        <div class="fi-fo-select fi-input-wrp">
            
                        <div class="fi-input-wrp-content-ctn">
                

                                    
                    
                    <div class="fi-select-input">
                        <div><div class="fi-select-input-ctn fi-select-input-ctn-clearable"><button class="fi-select-input-btn" type="button" role="combobox" aria-haspopup="listbox" aria-expanded="false"><div class="fi-select-input-value-ctn"><span class="fi-select-input-value-label">{{ __('Phone cover') }} ({{ __('Stock') }}: 40)</span></div></button><button type="button" class="fi-select-input-value-remove-btn" aria-label="{{ __('Clear selection') }}"></button></div></div>
                    </div>
                
                    </div>

                    </div>

                            
                    
                                    </div>
                    </div>

                        </div>
                    </div>

                                                                        
        

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;" data-has-alpine-state="true">
                            <div class="fi-sc-component">
                    
        <div data-field-wrapper="" class="rp-lc rp-lc-qty fi-fo-field">
            
                            <div class="fi-fo-field-label-col">
                    
                    <div class="fi-fo-field-label-ctn">
                        
                                                    <label class="fi-fo-field-label">
                                
                                                                    <span class="fi-fo-field-label-content">
                                        {{ __('Quantity') }}
                                                                            </span>
                                
                                                            </label>
                        
                                            </div>

                                    </div>
            
                            <div class="fi-fo-field-content-col">
                    
                                            
        <div class="fi-fo-text-input fi-input-wrp">
                            <div class="fi-input-wrp-prefix fi-input-wrp-prefix-has-content">
                                            <div class="fi-input-wrp-actions">
                                                            
        
        <button title="{{ __('Less') }}" aria-label="{{ __('Less') }}" type="button" class="fi-ac-icon-btn-action fi-icon-btn fi-size-sm">
            <svg class="fi-icon fi-size-md" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true" data-slot="icon">
  <path fill-rule="evenodd" d="M4 10a.75.75 0 0 1 .75-.75h10.5a.75.75 0 0 1 0 1.5H4.75A.75.75 0 0 1 4 10Z" clip-rule="evenodd"></path>
</svg>                
                    </button>

        
                                                            </div>
                    
                    
                    
                                    </div>
            
                        <div class="fi-input-wrp-content-ctn">
                
        <input min="1" required="required" step="any" type="number" class="text-center fi-input" value="1" readonly="">

        
                    </div>

                            <div class="fi-input-wrp-suffix">
                    
                    
                                            <div class="fi-input-wrp-actions">
                                                            
        
        <button title="{{ __('More') }}" aria-label="{{ __('More') }}" type="button" class="fi-ac-icon-btn-action fi-icon-btn fi-size-sm">
            <svg class="fi-icon fi-size-md" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true" data-slot="icon">
  <path d="M10.75 4.75a.75.75 0 0 0-1.5 0v4.5h-4.5a.75.75 0 0 0 0 1.5h4.5v4.5a.75.75 0 0 0 1.5 0v-4.5h4.5a.75.75 0 0 0 0-1.5h-4.5v-4.5Z"></path>
</svg>                
                    </button>

        
                                                            </div>
                                    </div>
                    </div>

                            
                    
                                    </div>
                    </div>

                        </div>
                    </div>

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;" data-has-alpine-state="true">
                            <div class="fi-sc-component">
                    
        <div data-field-wrapper="" class="rp-lc rp-lc-price fi-fo-field">
            
                            <div class="fi-fo-field-label-col">
                    
                    <div class="fi-fo-field-label-ctn">
                        
                                                    <label class="fi-fo-field-label">
                                
                                                                    <span class="fi-fo-field-label-content">
                                        {{ __('Your customer\'s price') }}                                    </span>
                                
                                                            </label>
                        
                                            </div>

                                    </div>
            
                            <div class="fi-fo-field-content-col">
                    
                                            
        <div class="fi-fo-text-input fi-input-wrp">
                            <div class="fi-input-wrp-prefix fi-input-wrp-prefix-has-content fi-input-wrp-prefix-has-label">
                    
                    
                    
                                            <span class="fi-input-wrp-label">
                            ৳                        </span>
                                    </div>
            
                        <div class="fi-input-wrp-content-ctn">
                
        <input min="340" step="any" type="number" class="fi-input" value="400" readonly="">

        
                    </div>

                    </div>

                            
                    
        <div class="fi-sc fi-inline  fi-sc-has-gap fi-sc-dense">
                                                
        <div data-has-alpine-state="true">
                            <div class="fi-sc-component">
                    
        <span class="fi-sc-text">
            {{ __('At least :amount.', ['amount' => '340']) }}        </span>

                        </div>
                    </div>

                                            </div>

        
                                    </div>
                    </div>

                        </div>
                    </div>

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;" data-has-alpine-state="true">
                            <div class="fi-sc-component">
                                    </div>
                    </div>

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;" data-has-alpine-state="true">
                            <div class="fi-sc-component">
                                    </div>
                    </div>

                                                                        
        

                                            </div>

                                    </div>
                        </li>

                                                            </ul>
            
                            <div class="fi-fo-repeater-add">
                    
        
        
        <button type="button" class="rp-add-line fi-ac-btn-action fi-btn fi-size-sm" id="rg-addline">
                            <svg class="fi-icon fi-size-sm" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"></path>
</svg>                                                
                                                {{ __('Add another product') }}                            
            
            
                    </button>

        
                        </div>
                    </div>

                            
                    
                                    </div>
                    </div>

                        </div>
                    </div>

                                            </div>

        
                                            </div>
                            </section>

                    </div>

                        </div>
                    </div>

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;" data-has-alpine-state="true">
                            <div class="fi-sc-component">
                    
        <div class="fi-sc-section">
            
            
            <section class="fi-section fi-section-has-header" data-has-alpine-state="true" id="rg-advance">
                                    <header class="fi-section-header">
                        
                                                    <div class="fi-section-header-text-ctn">
                                                                    <h2 class="fi-section-header-heading">
                                        4 · {{ __('Advance payment') }}                                    </h2>
                                
                                                                    <p class="fi-section-header-description">
                                        {{ __('Send the full amount shown in the order summary, then enter the payment details. The store packs the parcel after checking the payment.') }}                                    </p>
                                                            </div>
                        
                        
                                            </header>
                
                                    <div class="fi-section-content-ctn">
                        
        <div class="fi-section-content fi-grid lg:fi-grid-cols  fi-sc  fi-sc-has-gap" style="--cols-lg: repeat(2, minmax(0, 1fr)); --cols-default: repeat(1, minmax(0, 1fr));">
                                                
        <div class="fi-grid-col" style="--col-span-default: 1 / -1;" data-has-alpine-state="true">
                            <div class="fi-sc-component">
                    
        <div data-field-wrapper="" class="fi-fo-select-wrp fi-fo-field" id="rg-f-paidto">
            
                            <div class="fi-fo-field-label-col">
                    
                    <div class="fi-fo-field-label-ctn">
                        
                                                    <label class="fi-fo-field-label">
                                
                                                                    <span class="fi-fo-field-label-content">
                                        {{ __('Paid to') }}
                                                                            </span>
                                
                                                            </label>
                        
                                            </div>

                                    </div>
            
                            <div class="fi-fo-field-content-col">
                    
                                            
        <div class="fi-fo-select fi-fo-select-native fi-input-wrp">
            
                        <div class="fi-input-wrp-content-ctn">
                

                                    
                    <select required="required" class="fi-select-input">
                                                    <option value="">
                                                                    {{ __('filament-forms::components.select.placeholder') }}                                                            </option>
                        
                                                                                    <option value="2" selected="">
                                    bKash — 01800000000                                </option>
                                                                        </select>
                
                    </div>

                    </div>

                            
                    
                                    </div>
                    </div>

                        </div>
                    </div>

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;" data-has-alpine-state="true">
                            <div class="fi-sc-component">
                    
        <div data-field-wrapper="" class="fi-fo-field" id="rg-f-paidfrom">
            
                            <div class="fi-fo-field-label-col">
                    
                    <div class="fi-fo-field-label-ctn">
                        
                                                    <label class="fi-fo-field-label">
                                
                                                                    <span class="fi-fo-field-label-content">
                                        {{ __('Paid from (number or account)') }}
                                                                            </span>
                                
                                                            </label>
                        
                                            </div>

                                    </div>
            
                            <div class="fi-fo-field-content-col">
                    
                                            
        <div class="fi-fo-text-input fi-input-wrp">
            
                        <div class="fi-input-wrp-content-ctn">
                
        <input maxlength="40" required="required" type="text" class="fi-input" readonly="" data-rg-fill="01812345678">

        
                    </div>

                    </div>

                            
                    
                                    </div>
                    </div>

                        </div>
                    </div>

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;" data-has-alpine-state="true">
                            <div class="fi-sc-component">
                    
        <div data-field-wrapper="" class="fi-fo-field" id="rg-f-txn">
            
                            <div class="fi-fo-field-label-col">
                    
                    <div class="fi-fo-field-label-ctn">
                        
                                                    <label class="fi-fo-field-label">
                                
                                                                    <span class="fi-fo-field-label-content">
                                        {{ __('Transaction ID') }}
                                                                            </span>
                                
                                                            </label>
                        
                                            </div>

                                    </div>
            
                            <div class="fi-fo-field-content-col">
                    
                                            
        <div class="fi-fo-text-input fi-input-wrp">
            
                        <div class="fi-input-wrp-content-ctn">
                
        <input maxlength="100" required="required" type="text" class="fi-input" readonly="" data-rg-fill="8N7A6D5E4C">

        
                    </div>

                    </div>

                            
                    
                                    </div>
                    </div>

                        </div>
                    </div>

                                                                        
        <div class="fi-grid-col" style="--col-span-default: 1 / -1;" data-has-alpine-state="true">
                            <div class="fi-sc-component">
                    
        <div data-field-wrapper="" class="fi-fo-field" id="rg-amount">
            
                            <div class="fi-fo-field-label-col">
                    
                    <div class="fi-fo-field-label-ctn">
                        
                                                    <label class="fi-fo-field-label">
                                
                                                                    <span class="fi-fo-field-label-content">
                                        {{ __('Amount sent') }}                                    </span>
                                
                                                            </label>
                        
                                            </div>

                                    </div>
            
                            <div class="fi-fo-field-content-col">
                    
                                            
        <div class="fi-fo-text-input fi-input-wrp">
            
                        <div class="fi-input-wrp-content-ctn">
                
        <input min="340" placeholder="340" step="any" type="number" class="fi-input" readonly="">

        
                    </div>

                    </div>

                            
                    
        <div class="fi-sc fi-inline  fi-sc-has-gap fi-sc-dense">
                                                
        <div data-has-alpine-state="true">
                            <div class="fi-sc-component">
                    
        <span class="fi-sc-text">
            Leave empty if you sent exactly {{ $m(340) }}. If you sent more, the extra goes to your deposit and pays your next orders.        </span>

                        </div>
                    </div>

                                            </div>

        
                                    </div>
                    </div>

                        </div>
                    </div>

                                            </div>

        
                                            </div>
                            </section>

                    </div>

                        </div>
                    </div>

                                            </div>

        
        </div>

        <div class="space-y-6 lg:sticky lg:top-20">
                            <section class="fi-section fi-section-has-header" data-order-summary="data-order-summary" data-has-alpine-state="true" id="rg-summary">
            <header class="fi-section-header">
            

                            <div class="fi-section-header-text-ctn">
                                            <h2 class="fi-section-header-heading">
                            {{ __('Order summary') }}
                        </h2>
                    
                                    </div>
            
            
                    </header>
    
            <div class="fi-section-content-ctn">
                            <div class="fi-section-content">
                    <dl class="space-y-2.5 text-sm">
                        <div class="flex justify-between gap-3">
                            <dt class="text-gray-500 dark:text-gray-400">{{ __('Store price') }}</dt>
                            <dd class="tabular-nums">{{ $m(340) }}</dd>
                        </div>
                                                                                                                            <div class="flex justify-between gap-3 border-t border-dashed border-gray-300 pt-2.5 text-base font-bold dark:border-white/20">
                                <dt>{{ __('You pay in advance') }}</dt>
                                <dd class="tabular-nums">{{ $m(340) }}</dd>
                            </div>
                                                        <hr class="border-gray-100 dark:border-white/10">
                            <div class="flex justify-between gap-3">
                                <dt class="text-gray-500 dark:text-gray-400">{{ __('Your customer\'s price (on their invoice)') }}</dt>
                                <dd class="tabular-nums">{{ $m(400) }}</dd>
                            </div>
                                            </dl>

                    
                    

                </div>
            
                    </div>
    </section>
                    </div>

        
        <div class="rp-action-bar lg:hidden" data-order-bar="" id="rg-bar">
                            <div class="rp-bar-figures">
                                            <div>
                            <div class="rp-bar-label">{{ __('Send now') }}</div>
                            <div class="rp-bar-value">{{ $m(340) }}</div>
                        </div>
                        <div class="text-right">
                            <div class="rp-bar-label">{{ __('From your deposit') }}</div>
                            <div class="rp-bar-value">{{ $m(0) }}</div>
                        </div>
                                    </div>
                        
<button class="fi-color fi-color-primary fi-bg-color-400 hover:fi-bg-color-300 dark:fi-bg-color-600 dark:hover:fi-bg-color-500 fi-text-color-900 hover:fi-text-color-800 dark:fi-text-color-950 dark:hover:fi-text-color-950 fi-btn fi-size-lg" type="submit" id="rg-place">
            
        
            
                        {{ __('Create order') }}
            
    
    
    </button>
        </div>
    </form>

                

                

                
            </div>

                    </div>

            </div>

                <div style="height: 0" data-has-alpine-state="true">
            </div>

        
    
    

    
    
    </div>
