@php
    // The courier-history card is the portal's own partial, fed with an example answer.
    $fraudReport = new \App\Support\FraudCheckReport(['overall_success_ratio' => 92.0, 'steadfast' => ['total' => 25, 'success' => 23, 'cancel' => 2, 'reports' => 0]], '01712345678', (int) app(\App\Services\CompanyContext::class)->company()?->getKey());
@endphp
<div class="fi-page">
    

    <div class="fi-page-header-main-ctn">
        
                    
                            <header class="fi-header fi-header-has-subheading">
    
                    

    
            <div>        
        
        

                    <h1 class="fi-header-heading">
                {{ __('Create order') }}
            </h1>
        
        

                    <p class="fi-header-subheading">
                {{ __('Send your customer\'s order through the store') }}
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
            
        <div class="fi-grid  fi-sc  fi-sc-has-gap" style="--cols-default: repeat(1, minmax(0, 1fr));">
                                                
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
                            <div class="fi-sc-component">
                    
        <div class="fi-sc-section">
            
            
            <section class="fi-section fi-section-has-header" id="rg-method">
                                    <header class="fi-section-header">
                        
                                                    <div class="fi-section-header-text-ctn">
                                                                    <h2 class="fi-section-header-heading">
                                        1 · {{ __('Delivery method') }}                                    </h2>
                                
                                                            </div>
                        
                        
                                            </header>
                
                                    <div class="fi-section-content-ctn">
                        
        <div class="fi-section-content fi-grid lg:fi-grid-cols  fi-sc  fi-sc-has-gap" style="--cols-lg: repeat(2, minmax(0, 1fr)); --cols-default: repeat(1, minmax(0, 1fr));">
                                                
        <div class="fi-grid-col" style="--col-span-default: 1 / -1;">
                            <div class="fi-sc-component">
                    
        <div data-field-wrapper="" class="fi-fo-field">
                            
            
            
                            <div class="fi-fo-field-content-col">
                    
                                            
        <div role="radiogroup" class="rp-radio-cards rp-radio-cards-row fi-grid fi-grid-direction-col  fi-fo-radio" style="--cols-default: 1;">
                                        
                <label class="fi-fo-radio-label" id="rg-r-store">
                    <input type="radio" value="store" class="fi-radio-input fi-valid" checked="" readonly="">

                    <div class="fi-fo-radio-label-text">
                        <p>{{ __('The store delivers') }}</p>

                                                    <p class="fi-fo-radio-label-description">
                                {{ __('Cash on delivery. The store collects the money from your customer and makes your profit payable.') }}                            </p>
                                            </div>
                </label>
                            
                <label class="fi-fo-radio-label" id="rg-r-own">
                    <input type="radio" value="own" class="fi-radio-input fi-valid" readonly="">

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

                                                                        
        

                                                                        
        

                                            </div>

        
                                            </div>
                            </section>

                    </div>

                        </div>
                    </div>

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
                            <div class="fi-sc-component">
                    
        <div class="fi-sc-section">
            
            
            <section class="fi-section fi-section-has-header" id="rg-customer">
                                    <header class="fi-section-header">
                        
                                                    <div class="fi-section-header-text-ctn">
                                                                    <h2 class="fi-section-header-heading">
                                        2 · {{ __('Customer') }}                                    </h2>
                                
                                                            </div>
                        
                        
                                            </header>
                
                                    <div class="fi-section-content-ctn">
                        
        <div class="fi-section-content fi-grid lg:fi-grid-cols  fi-sc  fi-sc-has-gap" style="--cols-lg: repeat(2, minmax(0, 1fr)); --cols-default: repeat(1, minmax(0, 1fr));">
                                                
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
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
                
        <input maxlength="255" placeholder="{{ __('Full name') }}" required="required" type="text" class="fi-input" readonly="" data-rg-fill="{{ __('Karim Uddin') }}">

        
                    </div>

                    </div>

                            
                    
                                    </div>
                    </div>

                        </div>
                    </div>

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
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
                
        <input maxlength="40" placeholder="{{ __('01XXXXXXXXX') }}" required="required" type="tel" class="fi-input" readonly="" data-rg-fill="01712345678">

        
                    </div>

                    </div>

                            
                    
        <div class="fi-sc fi-inline  fi-sc-has-gap fi-sc-dense">
                                                
        <div>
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

                                                                        
        <div class="fi-grid-col" style="--col-span-default: 1 / -1;">
                            <div class="fi-sc-component">
                                    </div>
                    </div>

                                                                        
        <div class="fi-grid-col  md:fi-grid-col-span" style="--col-span-default: 1 / -1; --col-span-md: span 1 / span 1;">
                            <div class="fi-sc-component">
                    
        <div id="rg-fraudcard" data-rg-show="f" style="display: none;">@include('filament.fraud-check.compact', ['report' => $fraudReport, 'fullReportUrl' => null, 'storeData' => false])</div><div data-field-wrapper="" class="fi-fo-textarea-wrp fi-fo-field" id="rg-addr">
            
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
            <textarea maxlength="1000" placeholder="{{ __('House, road, area, district') }}" required="required" rows="3" data-rg-fill="{{ __('Mirpur 10, Dhaka') }}"></textarea>
        </div>

                    </div>

                    </div>

                            
                    
                                    </div>
                    </div>

                        </div>
                    </div>

                                                                        
        <div class="fi-grid-col  md:fi-grid-col-span" style="--col-span-default: 1 / -1; --col-span-md: span 1 / span 1;">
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
            <textarea maxlength="1000" placeholder="{{ __('Any instruction for the courier') }}" rows="3"></textarea>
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

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
                            <div class="fi-sc-component">
                    
        <div class="rp-lines-section fi-sc-section">
            
            
            <div><section class="fi-section fi-section-has-header" id="rg-products-b" data-rg-hide="p c o">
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
                                                
        

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
                            <div class="fi-sc-component">
                    
        <div data-field-wrapper="" class="fi-fo-field">
                            
            
            
                            <div class="fi-fo-field-content-col">
                    
                                            
        <div id="rg-lines-b" role="group" class="rp-lines fi-fo-repeater">
            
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
                                                
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
                            <div class="fi-sc-component">
                    <span class="rp-lc rp-lc-thumb rp-thumb"></span>                </div>
                    </div>

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
                            <div class="fi-sc-component">
                    
        <div data-field-wrapper="" class="rp-lc rp-lc-product fi-fo-select-wrp fi-fo-field">
                            
            
            
                            <div class="fi-fo-field-content-col">
                    
                                            
        <div class="fi-fo-select fi-input-wrp">
            
                        <div class="fi-input-wrp-content-ctn">
                

                                    
                    
                    <div class="fi-select-input">
                        <div><div class="fi-select-input-ctn"><button class="fi-select-input-btn" type="button" role="combobox" aria-haspopup="listbox" aria-expanded="false"><div class="fi-select-input-value-ctn"><span class="fi-select-input-placeholder">{{ __('Choose a product') }}</span></div></button></div></div>
                    </div>
                
                    </div>

                    </div>

                            
                    
                                    </div>
                    </div>

                        </div>
                    </div>

                                                                        
        

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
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

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
                            <div class="fi-sc-component">
                    
        <div data-field-wrapper="" class="rp-lc rp-lc-price fi-fo-field">
            
                            <div class="fi-fo-field-label-col">
                    
                    <div class="fi-fo-field-label-ctn">
                        
                                                    <label class="fi-fo-field-label">
                                
                                                                    <span class="fi-fo-field-label-content">
                                        {{ __('Your price') }}                                    </span>
                                
                                                            </label>
                        
                                            </div>

                                    </div>
            
                            <div class="fi-fo-field-content-col">
                    
                                            
        <div class="fi-fo-text-input fi-input-wrp fi-disabled">
                            <div class="fi-input-wrp-prefix fi-input-wrp-prefix-has-content fi-input-wrp-prefix-has-label">
                    
                    
                    
                                            <span class="fi-input-wrp-label">
                            ৳                        </span>
                                    </div>
            
                        <div class="fi-input-wrp-content-ctn">
                
        <input disabled="disabled" step="any" type="number" class="fi-input" readonly="">

        
                    </div>

                    </div>

                            
                    
                                    </div>
                    </div>

                        </div>
                    </div>

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
                            <div class="fi-sc-component">
                                    </div>
                    </div>

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
                            <div class="fi-sc-component">
                                    </div>
                    </div>

                                                                        
        

                                            </div>

                                    </div>
                        </li>

                                                            </ul>
            
                            <div class="fi-fo-repeater-add">
                    
        
        
        <button type="button" class="rp-add-line fi-ac-btn-action fi-btn fi-size-sm" id="rg-addline-b">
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
                            </section><section class="fi-section fi-section-has-header" id="rg-products-p" data-rg-show="p" data-rg-hide="c o" style="display: none;">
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
                                                
        

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
                            <div class="fi-sc-component">
                    
        <div data-field-wrapper="" class="fi-fo-field">
                            
            
            
                            <div class="fi-fo-field-content-col">
                    
                                            
        <div id="rg-lines-p" role="group" class="rp-lines fi-fo-repeater">
            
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
                                                
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
                            <div class="fi-sc-component">
                    <span class="rp-lc rp-lc-thumb rp-thumb"></span>                </div>
                    </div>

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
                            <div class="fi-sc-component">
                    
        <div data-field-wrapper="" class="rp-lc rp-lc-product fi-fo-select-wrp fi-fo-field" id="rg-prod-p">
                            
            
            
                            <div class="fi-fo-field-content-col">
                    
                                            
        <div class="fi-fo-select fi-input-wrp">
            
                        <div class="fi-input-wrp-content-ctn">
                

                                    
                    
                    <div class="fi-select-input">
                        <div><div class="fi-select-input-ctn"><button class="fi-select-input-btn" type="button" role="combobox" aria-haspopup="listbox" aria-expanded="true"><div class="fi-select-input-value-ctn"><span class="fi-select-input-placeholder">{{ __('Choose a product') }}</span></div></button><div class="fi-dropdown-panel fi-scrollable" role="listbox" style="display: block; opacity: 1; position: absolute; width: 216px; left: 0px; top: 40px;"><div class="fi-select-input-search-ctn"><input class="fi-input" type="text" placeholder="{{ __('filament-forms::components.select.search_prompt') }}" aria-label="{{ __('Search') }}" readonly=""></div><ul class="fi-dropdown-list"><li class="fi-dropdown-list-item fi-select-input-option" role="option" data-value="6" aria-selected="false"><span>{{ __('Phone cover') }} ({{ __('Stock') }}: 40)</span></li><li class="fi-dropdown-list-item fi-select-input-option" role="option" data-value="7" aria-selected="false"><span>{{ __('Smart watch') }} ({{ __('Stock') }}: 8)</span></li><li class="fi-dropdown-list-item fi-select-input-option" role="option" data-value="5" aria-selected="false"><span>{{ __('Wireless earbuds') }} ({{ __('Stock') }}: 12)</span></li></ul></div></div></div>
                    </div>
                
                    </div>

                    </div>

                            
                    
                                    </div>
                    </div>

                        </div>
                    </div>

                                                                        
        

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
                            <div class="fi-sc-component">
                    
        <div data-field-wrapper="" class="rp-lc rp-lc-qty fi-fo-field" id="rg-qty-p">
            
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

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
                            <div class="fi-sc-component">
                    
        <div data-field-wrapper="" class="rp-lc rp-lc-price fi-fo-field" id="rg-price-p">
            
                            <div class="fi-fo-field-label-col">
                    
                    <div class="fi-fo-field-label-ctn">
                        
                                                    <label class="fi-fo-field-label">
                                
                                                                    <span class="fi-fo-field-label-content">
                                        {{ __('Your price') }}                                    </span>
                                
                                                            </label>
                        
                                            </div>

                                    </div>
            
                            <div class="fi-fo-field-content-col">
                    
                                            
        <div class="fi-fo-text-input fi-input-wrp fi-disabled">
                            <div class="fi-input-wrp-prefix fi-input-wrp-prefix-has-content fi-input-wrp-prefix-has-label">
                    
                    
                    
                                            <span class="fi-input-wrp-label">
                            ৳                        </span>
                                    </div>
            
                        <div class="fi-input-wrp-content-ctn">
                
        <input disabled="disabled" step="any" type="number" class="fi-input" readonly="">

        
                    </div>

                    </div>

                            
                    
                                    </div>
                    </div>

                        </div>
                    </div>

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
                            <div class="fi-sc-component">
                                    </div>
                    </div>

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
                            <div class="fi-sc-component">
                                    </div>
                    </div>

                                                                        
        

                                            </div>

                                    </div>
                        </li>

                                                            </ul>
            
                            <div class="fi-fo-repeater-add">
                    
        
        
        <button type="button" class="rp-add-line fi-ac-btn-action fi-btn fi-size-sm" id="rg-addline-p">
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
                            </section><section class="fi-section fi-section-has-header" data-has-alpine-state="true" id="rg-products-c" data-rg-show="c" data-rg-hide="p o" style="display: none;">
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
                    
                                            
        <div id="rg-lines-c" role="group" class="rp-lines fi-fo-repeater">
            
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
                    
        <div data-field-wrapper="" class="rp-lc rp-lc-product fi-fo-select-wrp fi-fo-field" id="rg-prod-c">
                            
            
            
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
                    
        <div data-field-wrapper="" class="rp-lc rp-lc-qty fi-fo-field" id="rg-qty-c">
            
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
                
        <input min="1" required="required" step="any" type="number" class="text-center fi-input" value="1" readonly="" data-rg-v1="2">

        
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
                    
        <div data-field-wrapper="" class="rp-lc rp-lc-price fi-fo-field" id="rg-price-c">
            
                            <div class="fi-fo-field-label-col">
                    
                    <div class="fi-fo-field-label-ctn">
                        
                                                    <label class="fi-fo-field-label">
                                
                                                                    <span class="fi-fo-field-label-content">
                                        {{ __('Your price') }}                                    </span>
                                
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

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;" data-has-alpine-state="true">
                            <div class="fi-sc-component">
                    <div class="rp-lc rp-lc-hint text-xs text-gray-500 dark:text-gray-400" data-line-hint="">Store price {{ $m(340) }} · Profit on this item <b class="text-success-700 dark:text-success-400">{{ $m(60) }}</b></div>                </div>
                    </div>

                                            </div>

                                    </div>
                        </li>

                                                            </ul>
            
                            <div class="fi-fo-repeater-add">
                    
        
        
        <button type="button" class="rp-add-line fi-ac-btn-action fi-btn fi-size-sm" id="rg-addline-c">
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
                            </section><section class="fi-section fi-section-has-header" id="rg-products-o" data-rg-show="o" data-rg-hide="p c" style="display: none;">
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
                                                
        

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
                            <div class="fi-sc-component">
                    
        <div data-field-wrapper="" class="fi-fo-field">
                            
            
            
                            <div class="fi-fo-field-content-col">
                    
                                            
        <div id="rg-lines-o" role="group" class="rp-lines fi-fo-repeater">
            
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
                                                
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
                            <div class="fi-sc-component">
                    <span class="rp-lc rp-lc-thumb rp-thumb"></span>                </div>
                    </div>

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
                            <div class="fi-sc-component">
                    
        <div data-field-wrapper="" class="rp-lc rp-lc-product fi-fo-select-wrp fi-fo-field" id="rg-prod-o">
                            
            
            
                            <div class="fi-fo-field-content-col">
                    
                                            
        <div class="fi-fo-select fi-input-wrp">
            
                        <div class="fi-input-wrp-content-ctn">
                

                                    
                    
                    <div class="fi-select-input">
                        <div><div class="fi-select-input-ctn fi-select-input-ctn-clearable"><button class="fi-select-input-btn" type="button" role="combobox" aria-haspopup="listbox" aria-expanded="false"><div class="fi-select-input-value-ctn"><span class="fi-select-input-value-label">{{ __('Smart watch') }} ({{ __('Stock') }}: 8)</span></div></button><button type="button" class="fi-select-input-value-remove-btn" aria-label="{{ __('Clear selection') }}"></button></div></div>
                    </div>
                
                    </div>

                    </div>

                            
                    
                                    </div>
                    </div>

                        </div>
                    </div>

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
                            <div class="fi-sc-component">
                    
        <div data-field-wrapper="" class="rp-lc rp-lc-option fi-fo-select-wrp fi-fo-field" id="rg-opt-o">
            
                            <div class="fi-fo-field-label-col">
                    
                    <div class="fi-fo-field-label-ctn">
                        
                                                    <label class="fi-fo-field-label">
                                
                                                                    <span class="fi-fo-field-label-content">
                                        {{ __('Option') }}
                                                                            </span>
                                
                                                            </label>
                        
                                            </div>

                                    </div>
            
                            <div class="fi-fo-field-content-col">
                    
                                            
        <div class="fi-fo-select fi-fo-select-native fi-input-wrp">
            
                        <div class="fi-input-wrp-content-ctn">
                

                                    
                    <select id="rg-opt-o" required="required" class="fi-select-input" size="3">
                                                    <option value="">
                                                                    {{ __('filament-forms::components.select.placeholder') }}                                                            </option>
                        
                                                                                    <option value="1">
                                    Color: Black ({{ __('Stock') }}: 8)                                </option>
                                                                                                                <option disabled="" value="2">
                                    Color: White ({{ __('Out of stock') }})                                </option>
                                                                        </select>
                
                    </div>

                    </div>

                            
                    
                                    </div>
                    </div>

                        </div>
                    </div>

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
                            <div class="fi-sc-component">
                    
        <div data-field-wrapper="" class="rp-lc rp-lc-qty fi-fo-field" id="rg-qty-o">
            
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

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
                            <div class="fi-sc-component">
                    
        <div data-field-wrapper="" class="rp-lc rp-lc-price fi-fo-field" id="rg-price-o">
            
                            <div class="fi-fo-field-label-col">
                    
                    <div class="fi-fo-field-label-ctn">
                        
                                                    <label class="fi-fo-field-label">
                                
                                                                    <span class="fi-fo-field-label-content">
                                        {{ __('Your price') }}                                    </span>
                                
                                                            </label>
                        
                                            </div>

                                    </div>
            
                            <div class="fi-fo-field-content-col">
                    
                                            
        <div class="fi-fo-text-input fi-input-wrp fi-disabled">
                            <div class="fi-input-wrp-prefix fi-input-wrp-prefix-has-content fi-input-wrp-prefix-has-label">
                    
                    
                    
                                            <span class="fi-input-wrp-label">
                            ৳                        </span>
                                    </div>
            
                        <div class="fi-input-wrp-content-ctn">
                
        <input disabled="disabled" step="any" type="number" class="fi-input" readonly="">

        
                    </div>

                    </div>

                            
                    
                                    </div>
                    </div>

                        </div>
                    </div>

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
                            <div class="fi-sc-component">
                                    </div>
                    </div>

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
                            <div class="fi-sc-component">
                                    </div>
                    </div>

                                                                        
        

                                            </div>

                                    </div>
                        </li>

                                                            </ul>
            
                            <div class="fi-fo-repeater-add">
                    
        
        
        <button type="button" class="rp-add-line fi-ac-btn-action fi-btn fi-size-sm" id="rg-addline-o">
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
                            </section></div>

                    </div>

                        </div>
                    </div>

                                                                        
        

                                            </div>

        
        </div>

        <div class="space-y-6 lg:sticky lg:top-20">
                            <section class="fi-section fi-section-has-header" data-order-summary="data-order-summary" id="rg-summary" data-rg-hide="c">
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
                            <dt class="text-gray-500 dark:text-gray-400">{{ __('Subtotal') }}</dt>
                            <dd class="tabular-nums">{{ $m(0) }}</dd>
                        </div>
                                                    <div class="flex justify-between gap-3">
                                <dt class="text-gray-500 dark:text-gray-400">{{ __('Delivery charge') }}</dt>
                                <dd class="tabular-nums">{{ $m(0) }}</dd>
                            </div>
                                                                                                                            <div class="flex justify-between gap-3 border-t border-dashed border-gray-300 pt-2.5 text-base font-bold dark:border-white/20">
                                <dt>{{ __('Customer pays (cash on delivery)') }}</dt>
                                <dd class="tabular-nums">{{ $m(0) }}</dd>
                            </div>
                            <div class="flex justify-between gap-3 font-semibold">
                                <dt>{{ __('My profit') }}</dt>
                                <dd class="tabular-nums text-success-700 dark:text-success-400">{{ $m(0) }}</dd>
                            </div>
                                            </dl>

                    
                    

                </div>
            
                    </div>
    </section><section class="fi-section fi-section-has-header" data-order-summary="data-order-summary" data-has-alpine-state="true" id="rg-summary-c" data-rg-show="c" style="display: none;">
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
                            <dt class="text-gray-500 dark:text-gray-400">{{ __('Subtotal') }}</dt>
                            <dd class="tabular-nums">{{ $m(400) }}</dd>
                        </div>
                                                    <div class="flex justify-between gap-3">
                                <dt class="text-gray-500 dark:text-gray-400">{{ __('Delivery charge') }}</dt>
                                <dd class="tabular-nums">{{ $m(70) }}</dd>
                            </div>
                                                                                                                            <div class="flex justify-between gap-3 border-t border-dashed border-gray-300 pt-2.5 text-base font-bold dark:border-white/20">
                                <dt>{{ __('Customer pays (cash on delivery)') }}</dt>
                                <dd class="tabular-nums">{{ $m(470) }}</dd>
                            </div>
                            <div class="flex justify-between gap-3 font-semibold">
                                <dt>{{ __('My profit') }}</dt>
                                <dd class="tabular-nums text-success-700 dark:text-success-400">{{ $m(60) }}</dd>
                            </div>
                                            </dl>

                    
                    

                </div>
            
                    </div>
    </section>
                    </div>

        
        <div class="rp-action-bar lg:hidden" data-order-bar="" id="rg-bar" data-rg-hide="c">
                            <div class="rp-bar-figures">
                                            <div>
                            <div class="rp-bar-label">{{ __('Customer pays') }}</div>
                            <div class="rp-bar-value">{{ $m(0) }}</div>
                        </div>
                        <div class="text-right">
                            <div class="rp-bar-label">{{ __('My profit') }}</div>
                            <div class="rp-bar-value text-success-700 dark:text-success-400">{{ $m(0) }}</div>
                        </div>
                                    </div>
                        
<button class="fi-color fi-color-primary fi-bg-color-400 hover:fi-bg-color-300 dark:fi-bg-color-600 dark:hover:fi-bg-color-500 fi-text-color-900 hover:fi-text-color-800 dark:fi-text-color-950 dark:hover:fi-text-color-950 fi-btn fi-size-lg" type="submit" id="rg-place">
            
        
            
                        {{ __('Create order') }}
            
    
    
    </button>
        </div><div class="rp-action-bar lg:hidden" data-order-bar="" id="rg-bar-c" data-rg-show="c" style="display: none;">
                            <div class="rp-bar-figures">
                                            <div>
                            <div class="rp-bar-label">{{ __('Customer pays') }}</div>
                            <div class="rp-bar-value">{{ $m(470) }}</div>
                        </div>
                        <div class="text-right">
                            <div class="rp-bar-label">{{ __('My profit') }}</div>
                            <div class="rp-bar-value text-success-700 dark:text-success-400">{{ $m(60) }}</div>
                        </div>
                                    </div>
                        
<button class="fi-color fi-color-primary fi-bg-color-400 hover:fi-bg-color-300 dark:fi-bg-color-600 dark:hover:fi-bg-color-500 fi-text-color-900 hover:fi-text-color-800 dark:fi-text-color-950 dark:hover:fi-text-color-950 fi-btn fi-size-lg" type="submit" id="rg-place-c">
            
        
            
                        {{ __('Create order') }}
            
    
    
    </button>
        </div>
    </form>

                

                

                
            </div>

                    </div>

            </div>

                <div style="height: 0">
            </div>

        
    
    

    
    
    </div>
