<div class="fi-page">
    

    <div class="fi-page-header-main-ctn">
        
                    
                            <header class="fi-header fi-header-has-subheading">
    
                    

    
            <div>        
        
        

                    <h1 class="fi-header-heading">
                {{ __('Fraud Checker') }}
            </h1>
        
        

                    <p class="fi-header-subheading">
                {{ __('Look at the customer\'s delivery history before you take the order') }}
            </p>
            
            </div>
    
    
    
                    

    
            <div class="fi-header-actions-ctn">
                    
        

        
        <button type="button" class="rg-open" data-rg-open="fraud" title="{{ __('Watch a short video guide for this page') }}" aria-label="{{ __('Guide') }}">
    <svg viewBox="0 0 20 20" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="M6.3 3.8a1 1 0 0 1 1.5-.86l8 5.2a1 1 0 0 1 0 1.72l-8 5.2A1 1 0 0 1 6.3 14.2V3.8Z"></path></svg>
    <span>{{ __('Guide') }}</span>
</button>

    
            
        </div>
    
    </header>
                    
        <div class="fi-page-main">
            
            <div class="fi-page-content">
                

                

                

                <div class="space-y-6">
        
        <section class="fi-section" id="rg-fraud">
    
            <div class="fi-section-content-ctn">
                            <div class="fi-section-content">
                    <form class="mx-auto flex max-w-2xl flex-col gap-3">
                <div class="min-w-0 flex-1">
                    
        <div class="fi-grid  fi-sc  fi-sc-has-gap" style="--cols-default: repeat(1, minmax(0, 1fr));">
                                                
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
                            <div class="fi-sc-component">
                    
        <div data-field-wrapper="" class="fi-fo-field">
            
                            <div class="fi-fo-field-label-col">
                    
                    <div class="fi-fo-field-label-ctn">
                        
                                                    <label class="fi-fo-field-label">
                                
                                                                    <span class="fi-fo-field-label-content">
                                        {{ __('Customer phone number') }}
                                                                            </span>
                                
                                                            </label>
                        
                                            </div>

                                    </div>
            
                            <div class="fi-fo-field-content-col">
                    
                                            
        <div class="fi-fo-text-input fi-input-wrp">
                            <div class="fi-input-wrp-prefix fi-input-wrp-prefix-has-content">
                    
                    <svg class="fi-icon fi-size-md" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 6.75c0 8.284 6.716 15 15 15h2.25a2.25 2.25 0 0 0 2.25-2.25v-1.372c0-.516-.351-.966-.852-1.091l-4.423-1.106c-.44-.11-.902.055-1.173.417l-.97 1.293c-.282.376-.769.542-1.21.38a12.035 12.035 0 0 1-7.143-7.143c-.162-.441.004-.928.38-1.21l1.293-.97c.363-.271.527-.734.417-1.173L6.963 3.102a1.125 1.125 0 0 0-1.091-.852H4.5A2.25 2.25 0 0 0 2.25 4.5v2.25Z"></path>
</svg>
                    
                                    </div>
            
                        <div class="fi-input-wrp-content-ctn">
                
        <input id="rg-fraud-input" placeholder="{{ __('01XXXXXXXXX') }}" required="required" type="tel" class="fi-input" data-rg-fill="01712345678" readonly="">

        
                    </div>

                    </div>

                            
                    
                                    </div>
                    </div>

                        </div>
                    </div>

                                            </div>

        
                </div>

                                    {{-- info-tip:keep (caption in a guide mock-up of the fraud check page) --}}
                                    <p class="text-xs text-gray-500 dark:text-gray-400">{{ __('Checks the delivery history of this number on the store\'s couriers.') }}</p>
                
                
<button class="fi-color fi-color-primary fi-bg-color-400 hover:fi-bg-color-300 dark:fi-bg-color-600 dark:hover:fi-bg-color-500 fi-text-color-900 hover:fi-text-color-800 dark:fi-text-color-950 dark:hover:fi-text-color-950 fi-btn fi-size-lg  w-full shrink-0 sm:w-auto" type="submit">
                        <svg class="fi-icon fi-size-md" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75m-3-7.036A11.959 11.959 0 0 1 3.598 6 11.99 11.99 0 0 0 3 9.749c0 5.592 3.824 10.29 9 11.623 5.176-1.332 9-6.03 9-11.622 0-1.31-.21-2.571-.598-3.751h-.152c-3.196 0-6.1-1.248-8.25-3.285Z"></path>
</svg>
        
        
            
                        {{ __('Check Now') }}
            
    
    
    </button>
            </form>

            
                </div>
            
                    </div>
    </section>

        

            </div>

                

                

                
            </div>

                    </div>

            </div>

                <div style="height: 0">
            </div>

        
    
    

    
    
    </div>
