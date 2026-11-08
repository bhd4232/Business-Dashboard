<div class="fi-page">
    

    <div class="fi-page-header-main-ctn">
        
                    
                            <header class="fi-header zz-header-has-menu zz-header-has-pinned">
    
                    

    
            <div>        
        
        

                    <h1 class="fi-header-heading">
                {{ __('Dashboard') }}
            </h1>
        
        

            
            </div>
    
    
    
                    

    
            <div class="fi-header-actions-ctn">
                    
        

                        <div class="fi-ac fi-align-start">
                                    
        
        
        <a href="#" data-header-pinned="data-header-pinned" class="fi-ac-btn-action fi-btn fi-size-md  fi-color fi-color-primary fi-bg-color-400 hover:fi-bg-color-300 dark:fi-bg-color-600 dark:hover:fi-bg-color-500 fi-text-color-900 hover:fi-text-color-800 dark:fi-text-color-950 dark:hover:fi-text-color-950" id="rg-qa">
                            <svg class="fi-icon fi-size-md" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v6m3-3H9m12 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"></path>
</svg>                                            
                                                {{ __('Create order') }}                            
            
            
                    </a>

        
        
                            
        
        
        

        
        
                            
        
        
        

        
        
                            
        
        
        <button type="button" data-header-pinned="data-header-pinned" class="fi-ac-btn-action fi-btn fi-size-md" id="rg-qb">
                            <svg class="fi-icon fi-size-md" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="M7.217 10.907a2.25 2.25 0 1 0 0 2.186m0-2.186c.18.324.283.696.283 1.093s-.103.77-.283 1.093m0-2.186 9.566-5.314m-9.566 7.5 9.566 5.314m0 0a2.25 2.25 0 1 0 3.935 2.186 2.25 2.25 0 0 0-3.935-2.186Zm0-12.814a2.25 2.25 0 1 0 3.933-2.185 2.25 2.25 0 0 0-3.933 2.185Z"></path>
</svg>                                                
                                                {{ __('Share store') }}                            
            
            
                    </button>

        
        
                        </div>
        
        <button type="button" class="rg-open rg-compact" data-rg-open="dashboard" title="{{ __('Watch a short video guide for this page') }}" aria-label="{{ __('Guide') }}">
    <svg viewBox="0 0 20 20" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="M6.3 3.8a1 1 0 0 1 1.5-.86l8 5.2a1 1 0 0 1 0 1.72l-8 5.2A1 1 0 0 1 6.3 14.2V3.8Z"></path></svg>
    
</button>

    
            
        </div>
    
            <div class="zz-header-menu" data-zz-header-menu="">
            <div class="fi-dropdown">
            <div class="fi-dropdown-trigger">
                
        
        <button title="{{ __('Page menu') }}" aria-label="{{ __('Page menu') }}" type="button" class="fi-ac-icon-btn-group fi-icon-btn fi-size-xl" aria-haspopup="true" aria-expanded="false">
            <svg class="fi-icon fi-size-lg" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="M3.75 6.75h16.5M3.75 12h16.5m-16.5 5.25h16.5"></path>
</svg>            
                    </button>

        
                    </div>

            
        </div>

        
        </div>
    </header>
                    
        <div class="fi-page-main">
            
            <div class="fi-page-content">
                

                

                

                        
        
        <div class="space-y-6">
            
            
            
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1">
                <p class="text-sm text-gray-500 dark:text-gray-400">Good evening,</p>
                <p class="text-base font-semibold">{{ __('Karim Uddin') }}</p>
                            </div>

            
                            <div class="flex flex-wrap items-center justify-between gap-3 rounded-xl bg-danger-50 p-4 text-sm text-danger-700 ring-1 ring-danger-600/20 dark:bg-danger-400/10 dark:text-danger-300 dark:ring-danger-400/20" data-reseller-setup-reminder="">
                    <span class="font-medium">{{ __('Your store is not ready yet. Set up its header, footer and look so customers trust it.') }}</span>
                    <span class="flex items-center gap-3">
                        <a href="#" class="font-semibold underline">{{ __('Set up now') }}</a>
                        <button type="button" class="text-xs font-medium opacity-80 hover:opacity-100">{{ __('Remind me later') }}</button>
                    </span>
                </div>
            
            
                            <section class="fi-section fi-section-has-header" data-reseller-first-steps="data-reseller-first-steps" id="rg-first">
            <header class="fi-section-header">
            

                            <div class="fi-section-header-text-ctn">
                                            <h2 class="fi-section-header-heading">
                            {{ __('Get started') }}
                        </h2>
                    
                                            <p class="fi-section-header-description">
                            {{ __(':done of :total steps done', ['done' => 2, 'total' => 7]) }}
                        </p>
                                    </div>
            
            
                    </header>
    
            <div class="fi-section-content-ctn">
                            <div class="fi-section-content">
                    <div class="mb-4 h-2 overflow-hidden rounded-full bg-gray-100 dark:bg-white/10" role="progressbar" aria-valuemin="0" aria-valuemax="7" aria-valuenow="2">
                        <div class="h-full rounded-full bg-primary-500" style="width: 29%"></div>
                    </div>
                    <ol class="grid gap-3 sm:grid-cols-2">
                                                    <li>
                                <a href="#" data-first-step="store-name" data-done="0" data-state="none" class="flex items-start gap-3 rounded-xl p-3 ring-1 ring-gray-950/5 transition hover:ring-primary-500/50 dark:ring-white/10">
                                                                            
                                        <svg class="fi-icon fi-size-md mt-0.5 h-6 w-6 shrink-0 text-danger-500" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true" data-slot="icon">
  <path fill-rule="evenodd" d="M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0Zm-8-5a.75.75 0 0 1 .75.75v4.5a.75.75 0 0 1-1.5 0v-4.5A.75.75 0 0 1 10 5Zm0 10a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z" clip-rule="evenodd"></path>
</svg>
                                                                        <span class="min-w-0">
                                        <span class="block text-sm font-semibold">{{ __('Name your store') }}</span>
                                        {{-- info-tip:keep (checklist row caption in a guide mock-up of the dashboard) --}}
                                        <span class="block text-xs text-gray-500 dark:text-gray-400">{{ __('Your customers see this name, not ours.') }}</span>
                                    </span>
                                </a>
                            </li>
                                                    <li>
                                <a href="#" data-first-step="header" data-done="0" data-state="none" class="flex items-start gap-3 rounded-xl p-3 ring-1 ring-gray-950/5 transition hover:ring-primary-500/50 dark:ring-white/10">
                                                                            
                                        <svg class="fi-icon fi-size-md mt-0.5 h-6 w-6 shrink-0 text-danger-500" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true" data-slot="icon">
  <path fill-rule="evenodd" d="M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0Zm-8-5a.75.75 0 0 1 .75.75v4.5a.75.75 0 0 1-1.5 0v-4.5A.75.75 0 0 1 10 5Zm0 10a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z" clip-rule="evenodd"></path>
</svg>
                                                                        <span class="min-w-0">
                                        <span class="block text-sm font-semibold">{{ __('Set up your store header') }}</span>
                                        {{-- info-tip:keep (checklist row caption in a guide mock-up of the dashboard) --}}
                                        <span class="block text-xs text-gray-500 dark:text-gray-400">{{ __('Your store name and logo, shown at the top of every page.') }}</span>
                                    </span>
                                </a>
                            </li>
                                                    <li>
                                <a href="#" data-first-step="footer" data-done="0" data-state="none" class="flex items-start gap-3 rounded-xl p-3 ring-1 ring-gray-950/5 transition hover:ring-primary-500/50 dark:ring-white/10">
                                                                            
                                        <svg class="fi-icon fi-size-md mt-0.5 h-6 w-6 shrink-0 text-danger-500" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true" data-slot="icon">
  <path fill-rule="evenodd" d="M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0Zm-8-5a.75.75 0 0 1 .75.75v4.5a.75.75 0 0 1-1.5 0v-4.5A.75.75 0 0 1 10 5Zm0 10a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z" clip-rule="evenodd"></path>
</svg>
                                                                        <span class="min-w-0">
                                        <span class="block text-sm font-semibold">{{ __('Set up your store footer') }}</span>
                                        {{-- info-tip:keep (checklist row caption in a guide mock-up of the dashboard) --}}
                                        <span class="block text-xs text-gray-500 dark:text-gray-400">{{ __('A few lines about you, and your WhatsApp or phone, shown at the bottom of every page.') }}</span>
                                    </span>
                                </a>
                            </li>
                                                    <li>
                                <a href="#" data-first-step="look" data-done="0" data-state="none" class="flex items-start gap-3 rounded-xl p-3 ring-1 ring-gray-950/5 transition hover:ring-primary-500/50 dark:ring-white/10">
                                                                            
                                        <svg class="fi-icon fi-size-md mt-0.5 h-6 w-6 shrink-0 text-danger-500" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true" data-slot="icon">
  <path fill-rule="evenodd" d="M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0Zm-8-5a.75.75 0 0 1 .75.75v4.5a.75.75 0 0 1-1.5 0v-4.5A.75.75 0 0 1 10 5Zm0 10a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z" clip-rule="evenodd"></path>
</svg>
                                                                        <span class="min-w-0">
                                        <span class="block text-sm font-semibold">{{ __('Add a banner and your colour') }}</span>
                                        {{-- info-tip:keep (checklist row caption in a guide mock-up of the dashboard) --}}
                                        <span class="block text-xs text-gray-500 dark:text-gray-400">{{ __('A banner and welcome text above your products, in your own colour.') }}</span>
                                    </span>
                                </a>
                            </li>
                                                    <li>
                                <a href="#" data-first-step="products" data-done="0" data-state="none" class="flex items-start gap-3 rounded-xl p-3 ring-1 ring-gray-950/5 transition hover:ring-primary-500/50 dark:ring-white/10">
                                                                            
                                        <svg class="fi-icon fi-size-md mt-0.5 h-6 w-6 shrink-0 text-danger-500" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true" data-slot="icon">
  <path fill-rule="evenodd" d="M18 10a8 8 0 1 1-16 0 8 8 0 0 1 16 0Zm-8-5a.75.75 0 0 1 .75.75v4.5a.75.75 0 0 1-1.5 0v-4.5A.75.75 0 0 1 10 5Zm0 10a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z" clip-rule="evenodd"></path>
</svg>
                                                                        <span class="min-w-0">
                                        <span class="block text-sm font-semibold">{{ __('Add products to your store') }}</span>
                                        {{-- info-tip:keep (checklist row caption in a guide mock-up of the dashboard) --}}
                                        <span class="block text-xs text-gray-500 dark:text-gray-400">{{ __('Pick what you sell and set your prices.') }}</span>
                                    </span>
                                </a>
                            </li>
                                                    <li>
                                <a href="#" data-first-step="payout-account" data-done="1" data-state="done" class="flex items-start gap-3 rounded-xl p-3 ring-1 ring-gray-950/5 transition hover:ring-primary-500/50 dark:ring-white/10">
                                                                            <svg class="fi-icon fi-size-md mt-0.5 h-6 w-6 shrink-0 text-success-500" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true" data-slot="icon">
  <path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.857-9.809a.75.75 0 0 0-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 1 0-1.06 1.061l2.5 2.5a.75.75 0 0 0 1.137-.089l4-5.5Z" clip-rule="evenodd"></path>
</svg>
                                                                        <span class="min-w-0">
                                        <span class="block text-sm font-semibold text-gray-400 line-through dark:text-gray-500">{{ __('Add a payout account') }}</span>
                                        {{-- info-tip:keep (checklist row caption in a guide mock-up of the dashboard) --}}
                                        <span class="block text-xs text-gray-500 dark:text-gray-400">{{ __('This is where your profit is sent when you withdraw.') }}</span>
                                    </span>
                                </a>
                            </li>
                                                    <li>
                                <a href="#" data-first-step="first-order" data-done="1" data-state="done" class="flex items-start gap-3 rounded-xl p-3 ring-1 ring-gray-950/5 transition hover:ring-primary-500/50 dark:ring-white/10">
                                                                            <svg class="fi-icon fi-size-md mt-0.5 h-6 w-6 shrink-0 text-success-500" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true" data-slot="icon">
  <path fill-rule="evenodd" d="M10 18a8 8 0 1 0 0-16 8 8 0 0 0 0 16Zm3.857-9.809a.75.75 0 0 0-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 1 0-1.06 1.061l2.5 2.5a.75.75 0 0 0 1.137-.089l4-5.5Z" clip-rule="evenodd"></path>
</svg>
                                                                        <span class="min-w-0">
                                        <span class="block text-sm font-semibold text-gray-400 line-through dark:text-gray-500">{{ __('Get your first order') }}</span>
                                        {{-- info-tip:keep (checklist row caption in a guide mock-up of the dashboard) --}}
                                        <span class="block text-xs text-gray-500 dark:text-gray-400">{{ __('Share your store link, or create an order yourself.') }}</span>
                                    </span>
                                </a>
                            </li>
                                            </ol>
                </div>
            
                    </div>
    </section>
            
            
            <div class="fi-wi-widget fi-grid-col lg:fi-grid-col-span fi-wi-stats-overview" style="--col-span-lg: 1 / -1;">
    <div class="fi-grid  fi-sc  fi-sc-has-gap" style="--cols-default: repeat(1, minmax(0, 1fr));">
                                                
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
                            <div class="fi-sc-component fi-grid-ctn">
                    
        <div class="fi-sc-section">
            
            
            <section class="fi-section fi-section-not-contained fi-section-has-header">
                                    <header class="fi-section-header">
                        
                                                    <div class="fi-section-header-text-ctn">
                                                                    <h2 class="fi-section-header-heading">
                                        {{ __('Overview') }}                                    </h2>
                                
                                                                    <p class="fi-section-header-description">
                                        {{ __('Your balance and this month so far') }}                                    </p>
                                                            </div>
                        
                        
                                            </header>
                
                                    <div class="fi-section-content-ctn">
                        
        <div class="fi-section-content fi-grid fi-grid-cols lg:fi-grid-cols fi-sc  fi-sc-has-gap" style="--cols-default: repeat(2, minmax(0, 1fr)); --cols-lg: repeat(4, minmax(0, 1fr));">
                                                
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
                            <div class="fi-sc-component">
                    <a href="#" class="fi-wi-stats-overview-stat">
    <div class="fi-wi-stats-overview-stat-content">
        <div class="fi-wi-stats-overview-stat-label-ctn">
            <svg class="fi-icon fi-size-md" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="M21 12a2.25 2.25 0 0 0-2.25-2.25H15a3 3 0 1 1-6 0H5.25A2.25 2.25 0 0 0 3 12m18 0v6a2.25 2.25 0 0 1-2.25 2.25H5.25A2.25 2.25 0 0 1 3 18v-6m18 0V9M3 12V9m18 0a2.25 2.25 0 0 0-2.25-2.25H5.25A2.25 2.25 0 0 0 3 9m18 0V6a2.25 2.25 0 0 0-2.25-2.25H5.25A2.25 2.25 0 0 0 3 6v3"></path>
</svg>

            <span class="fi-wi-stats-overview-stat-label">
                {{ __('Available to withdraw') }}
            </span>
        </div>

                    <div class="fi-wi-stats-overview-stat-value">
                {{ $m(320) }}
            </div>
        
            </div>

    </a>
                </div>
                    </div>

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
                            <div class="fi-sc-component">
                    <a href="#" class="fi-wi-stats-overview-stat">
    <div class="fi-wi-stats-overview-stat-content">
        <div class="fi-wi-stats-overview-stat-label-ctn">
            <svg class="fi-icon fi-size-md" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="M12 6v6h4.5m4.5 0a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"></path>
</svg>

            <span class="fi-wi-stats-overview-stat-label">
                {{ __('Pending profit') }}
            </span>
        </div>

                    <div class="fi-wi-stats-overview-stat-value">
                {{ $m(630) }}
            </div>
        
            </div>

    </a>
                </div>
                    </div>

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
                            <div class="fi-sc-component">
                    <a href="#" class="fi-wi-stats-overview-stat">
    <div class="fi-wi-stats-overview-stat-content">
        <div class="fi-wi-stats-overview-stat-label-ctn">
            <svg class="fi-icon fi-size-md" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5m-13.5-9L12 3m0 0 4.5 4.5M12 3v13.5"></path>
</svg>

            <span class="fi-wi-stats-overview-stat-label">
                {{ __('Withdrawal in process') }}
            </span>
        </div>

                    <div class="fi-wi-stats-overview-stat-value">
                {{ $m(0) }}
            </div>
        
            </div>

    </a>
                </div>
                    </div>

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
                            <div class="fi-sc-component">
                    <a href="#" class="fi-wi-stats-overview-stat">
    <div class="fi-wi-stats-overview-stat-content">
        <div class="fi-wi-stats-overview-stat-label-ctn">
            <svg class="fi-icon fi-size-md" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0 1 15.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 0 1 3 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 0 0-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 0 1-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 0 0 3 15h-.75M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm3 0h.008v.008H18V10.5Zm-12 0h.008v.008H6V10.5Z"></path>
</svg>

            <span class="fi-wi-stats-overview-stat-label">
                {{ __('Total withdrawn') }}
            </span>
        </div>

                    <div class="fi-wi-stats-overview-stat-value">
                {{ $m(100) }}
            </div>
        
            </div>

    </a>
                </div>
                    </div>

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
                            <div class="fi-sc-component">
                    <a href="#" class="fi-wi-stats-overview-stat">
    <div class="fi-wi-stats-overview-stat-content">
        <div class="fi-wi-stats-overview-stat-label-ctn">
            <svg class="fi-icon fi-size-md" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 18.75a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 0 1-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h1.125c.621 0 1.129-.504 1.09-1.124a17.902 17.902 0 0 0-3.213-9.193 2.056 2.056 0 0 0-1.58-.86H14.25M16.5 18.75h-2.25m0-11.177v-.958c0-.568-.422-1.048-.987-1.106a48.554 48.554 0 0 0-10.026 0 1.106 1.106 0 0 0-.987 1.106v7.635m12-6.677v6.677m0 4.5v-4.5m0 0h-12"></path>
</svg>

            <span class="fi-wi-stats-overview-stat-label">
                {{ __('Waiting for delivery') }}
            </span>
        </div>

                    <div class="fi-wi-stats-overview-stat-value">
                2
            </div>
        
            </div>

    </a>
                </div>
                    </div>

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
                            <div class="fi-sc-component">
                    <div class="fi-wi-stats-overview-stat">
    <div class="fi-wi-stats-overview-stat-content">
        <div class="fi-wi-stats-overview-stat-label-ctn">
            <svg class="fi-icon fi-size-md" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 10.5V6a3.75 3.75 0 1 0-7.5 0v4.5m11.356-1.993 1.263 12c.07.665-.45 1.243-1.119 1.243H4.25a1.125 1.125 0 0 1-1.12-1.243l1.264-12A1.125 1.125 0 0 1 5.513 7.5h12.974c.576 0 1.059.435 1.119 1.007ZM8.625 10.5a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm7.5 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z"></path>
</svg>

            <span class="fi-wi-stats-overview-stat-label">
                {{ __('This month\'s orders') }}
            </span>
        </div>

                    <div class="fi-wi-stats-overview-stat-value">
                3
            </div>
        
                    <div class="fi-color fi-color-primary fi-text-color-700 dark:fi-text-color-400 fi-wi-stats-overview-stat-description">
                
                <span>
                    {{ __('This month so far') }}
                </span>

                            </div>
            </div>

            
        <div>
            <div class="fi-color fi-color-primary fi-wi-stats-overview-stat-chart">
                
                <canvas aria-hidden="true" style="display: block; box-sizing: border-box; height: 24px; width: 136px;" width="136" height="24"></canvas>

                
                <span aria-hidden="true" class="fi-wi-stats-overview-stat-chart-bg-color"></span>

                <span aria-hidden="true" class="fi-wi-stats-overview-stat-chart-border-color"></span>
            </div>
        </div>
    </div>
                </div>
                    </div>

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
                            <div class="fi-sc-component">
                    <div class="fi-wi-stats-overview-stat">
    <div class="fi-wi-stats-overview-stat-content">
        <div class="fi-wi-stats-overview-stat-label-ctn">
            <svg class="fi-icon fi-size-md" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0 1 15.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 0 1 3 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 0 0-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 0 1-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 0 0 3 15h-.75M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm3 0h.008v.008H18V10.5Zm-12 0h.008v.008H6V10.5Z"></path>
</svg>

            <span class="fi-wi-stats-overview-stat-label">
                {{ __('This month\'s sales') }}
            </span>
        </div>

                    <div class="fi-wi-stats-overview-stat-value">
                {{ $m(4800) }}
            </div>
        
                    <div class="fi-color fi-color-info fi-text-color-600 dark:fi-text-color-400 fi-wi-stats-overview-stat-description">
                
                <span>
                    {{ __('This month so far') }}
                </span>

                            </div>
            </div>

            
        <div>
            <div class="fi-color fi-color-info fi-wi-stats-overview-stat-chart">
                
                <canvas aria-hidden="true" style="display: block; box-sizing: border-box; height: 24px; width: 136px;" width="136" height="24"></canvas>

                
                <span aria-hidden="true" class="fi-wi-stats-overview-stat-chart-bg-color"></span>

                <span aria-hidden="true" class="fi-wi-stats-overview-stat-chart-border-color"></span>
            </div>
        </div>
    </div>
                </div>
                    </div>

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
                            <div class="fi-sc-component">
                    <div class="fi-wi-stats-overview-stat">
    <div class="fi-wi-stats-overview-stat-content">
        <div class="fi-wi-stats-overview-stat-label-ctn">
            <svg class="fi-icon fi-size-md" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="m9 14.25 6-6m4.5-3.493V21.75l-3.75-1.5-3.75 1.5-3.75-1.5-3.75 1.5V4.757c0-1.108.806-2.057 1.907-2.185a48.507 48.507 0 0 1 11.186 0c1.1.128 1.907 1.077 1.907 2.185ZM9.75 9h.008v.008H9.75V9Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Zm4.125 4.5h.008v.008h-.008V13.5Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z"></path>
</svg>

            <span class="fi-wi-stats-overview-stat-label">
                {{ __('This month\'s profit') }}
            </span>
        </div>

                    <div class="fi-wi-stats-overview-stat-value">
                {{ $m(420) }}
            </div>
        
                    <div class="fi-color fi-color-success fi-text-color-700 dark:fi-text-color-400 fi-wi-stats-overview-stat-description">
                
                <span>
                    {{ __('This month so far') }}
                </span>

                            </div>
            </div>

            
        <div>
            <div class="fi-color fi-color-success fi-wi-stats-overview-stat-chart">
                
                <canvas aria-hidden="true" style="display: block; box-sizing: border-box; height: 24px; width: 136px;" width="136" height="24"></canvas>

                
                <span aria-hidden="true" class="fi-wi-stats-overview-stat-chart-bg-color"></span>

                <span aria-hidden="true" class="fi-wi-stats-overview-stat-chart-border-color"></span>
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


            
            <section class="fi-section fi-section-has-header">
            <header class="fi-section-header">
            

                            <div class="fi-section-header-text-ctn">
                                            <h2 class="fi-section-header-heading">
                            {{ __('Recent orders') }}
                        </h2>
                    
                                            <p class="fi-section-header-description">
                            {{ __('Your latest five orders') }}
                        </p>
                                    </div>
            
                            <div class="fi-section-header-after-ctn">
                    <a href="#" class="text-xs font-semibold text-primary-600 hover:underline dark:text-primary-400">{{ __('View all') }}</a>
                </div>
            
                    </header>
    
            <div class="fi-section-content-ctn">
                            <div class="fi-section-content">
                                                         
                                    <ul class="divide-y divide-gray-100 dark:divide-white/10">
                                                                                <li class="flex items-center gap-3 py-3 first:pt-0 last:pb-0">
                                                                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-gray-100 text-gray-600 dark:bg-white/10 dark:text-gray-300">
                                        <svg class="fi-icon fi-size-md h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Zm10.5-11.25h.008v.008h-.008V8.25Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z"></path>
</svg>
                                    </span>
                                
                                <div class="min-w-0 flex-1">
                                    <div class="truncate text-sm font-semibold">
                                        {{ __('Wireless earbuds') }}
                                                                                    <span class="font-normal text-gray-500 dark:text-gray-400">+1</span>
                                                                            </div>
                                    <div class="truncate text-xs text-gray-500 dark:text-gray-400">
                                        RS-1038 · 06 Nov 2026
                                    </div>
                                </div>

                                <div class="flex shrink-0 flex-col items-end gap-1">
                                    <span class="text-sm font-semibold">{{ $m(2180) }}</span>
                                    <span class="fi-badge fi-size-sm">
            
            
    <span class="fi-badge-label-ctn">
        <span class="fi-badge-label">
            {{ __('Draft') }}
        </span>
    </span>

    </span>
                                </div>
                            </li>
                                                                                <li class="flex items-center gap-3 py-3 first:pt-0 last:pb-0">
                                                                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-gray-100 text-gray-600 dark:bg-white/10 dark:text-gray-300">
                                        <svg class="fi-icon fi-size-md h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Zm10.5-11.25h.008v.008h-.008V8.25Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z"></path>
</svg>
                                    </span>
                                
                                <div class="min-w-0 flex-1">
                                    <div class="truncate text-sm font-semibold">
                                        {{ __('Wireless earbuds') }}
                                                                                    <span class="font-normal text-gray-500 dark:text-gray-400">+1</span>
                                                                            </div>
                                    <div class="truncate text-xs text-gray-500 dark:text-gray-400">
                                        RS-1039 · 06 Nov 2026
                                    </div>
                                </div>

                                <div class="flex shrink-0 flex-col items-end gap-1">
                                    <span class="text-sm font-semibold">{{ $m(2250) }}</span>
                                    <span class="fi-badge fi-size-sm">
            
            
    <span class="fi-badge-label-ctn">
        <span class="fi-badge-label">
            {{ __('Draft') }}
        </span>
    </span>

    </span>
                                </div>
                            </li>
                                                                                <li class="flex items-center gap-3 py-3 first:pt-0 last:pb-0">
                                                                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-gray-100 text-gray-600 dark:bg-white/10 dark:text-gray-300">
                                        <svg class="fi-icon fi-size-md h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Zm10.5-11.25h.008v.008h-.008V8.25Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z"></path>
</svg>
                                    </span>
                                
                                <div class="min-w-0 flex-1">
                                    <div class="truncate text-sm font-semibold">
                                        Ordered Product
                                                                            </div>
                                    <div class="truncate text-xs text-gray-500 dark:text-gray-400">
                                        RS-1042 · 05 Nov 2026
                                    </div>
                                </div>

                                <div class="flex shrink-0 flex-col items-end gap-1">
                                    <span class="text-sm font-semibold">{{ $m(950) }}</span>
                                    <span class="fi-badge fi-size-sm">
            
            
    <span class="fi-badge-label-ctn">
        <span class="fi-badge-label">
            {{ __('Confirmed') }}
        </span>
    </span>

    </span>
                                </div>
                            </li>
                                                                                <li class="flex items-center gap-3 py-3 first:pt-0 last:pb-0">
                                                                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-gray-100 text-gray-600 dark:bg-white/10 dark:text-gray-300">
                                        <svg class="fi-icon fi-size-md h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Zm10.5-11.25h.008v.008h-.008V8.25Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z"></path>
</svg>
                                    </span>
                                
                                <div class="min-w-0 flex-1">
                                    <div class="truncate text-sm font-semibold">
                                        Ordered Product
                                                                            </div>
                                    <div class="truncate text-xs text-gray-500 dark:text-gray-400">
                                        RS-1043 · 05 Nov 2026
                                    </div>
                                </div>

                                <div class="flex shrink-0 flex-col items-end gap-1">
                                    <span class="text-sm font-semibold">{{ $m(1550) }}</span>
                                    <span class="fi-color fi-color-info fi-text-color-600 dark:fi-text-color-200 fi-badge fi-size-sm">
            
            
    <span class="fi-badge-label-ctn">
        <span class="fi-badge-label">
            {{ __('Shipping') }}
        </span>
    </span>

    </span>
                                </div>
                            </li>
                                                                                <li class="flex items-center gap-3 py-3 first:pt-0 last:pb-0">
                                                                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-gray-100 text-gray-600 dark:bg-white/10 dark:text-gray-300">
                                        <svg class="fi-icon fi-size-md h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Zm10.5-11.25h.008v.008h-.008V8.25Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z"></path>
</svg>
                                    </span>
                                
                                <div class="min-w-0 flex-1">
                                    <div class="truncate text-sm font-semibold">
                                        Ordered Product
                                                                            </div>
                                    <div class="truncate text-xs text-gray-500 dark:text-gray-400">
                                        RS-1041 · 03 Nov 2026
                                    </div>
                                </div>

                                <div class="flex shrink-0 flex-col items-end gap-1">
                                    <span class="text-sm font-semibold">{{ $m(2300) }}</span>
                                    <span class="fi-color fi-color-success fi-text-color-700 dark:fi-text-color-300 fi-badge fi-size-sm">
            
            
    <span class="fi-badge-label-ctn">
        <span class="fi-badge-label">
            {{ __('Completed') }}
        </span>
    </span>

    </span>
                                </div>
                            </li>
                                            </ul>
                
                </div>
            
                    </div>
    </section>

            <div class="grid items-stretch gap-6 lg:grid-cols-2">
                
                <div class="[&amp;&gt;div]:h-full [&amp;_.fi-section]:h-full">
                    <div class="fi-wi-widget fi-grid-col lg:fi-grid-col-span fi-wi-chart" style="--col-span-lg: span 1 / span 1;">
    <section class="fi-section fi-section-has-header">
            <header class="fi-section-header">
            

                            <div class="fi-section-header-text-ctn">
                                            <h2 class="fi-section-header-heading">
                            {{ __('Profit (last 6 months)') }}
                        </h2>
                    
                                    </div>
            
            
                    </header>
    
            <div class="fi-section-content-ctn">
                            <div class="fi-section-content">
                    
        <div>
            <div data-chart-type="line" class="fi-color fi-color-primary fi-wi-chart-frame fi-wi-chart-canvas-ctn fi-wi-chart-frame-no-aspect-ratio">
                <canvas role="img" aria-label="{{ __('Profit (last 6 months)') }}" style="width: 296px; max-height: 330px; display: block; box-sizing: border-box; height: 148px;" width="296" height="148"></canvas>

                
                <span aria-hidden="true" class="fi-wi-chart-bg-color"></span>

                <span aria-hidden="true" class="fi-wi-chart-border-color"></span>

                <span aria-hidden="true" class="fi-wi-chart-grid-color"></span>

                <span aria-hidden="true" class="fi-wi-chart-text-color"></span>

                <span aria-hidden="true" class="fi-wi-chart-tooltip-bg-color"></span>

                <span aria-hidden="true" class="fi-wi-chart-tooltip-text-color"></span>

                <span aria-hidden="true" class="fi-wi-chart-tooltip-border-color"></span>
            </div>
        </div>

        
                </div>
            
                    </div>
    </section>
</div>

                </div>

                
                <section class="fi-section fi-section-has-header">
            <header class="fi-section-header">
            

                            <div class="fi-section-header-text-ctn">
                                            <h2 class="fi-section-header-heading">
                            {{ __('Order pipeline') }}
                        </h2>
                    
                                            <p class="fi-section-header-description">
                            {{ __('Where your orders are now') }}
                        </p>
                                    </div>
            
                            <div class="fi-section-header-after-ctn">
                    <a href="#" class="text-xs font-semibold text-primary-600 hover:underline dark:text-primary-400">{{ __('View all orders') }}</a>
                </div>
            
                    </header>
    
            <div class="fi-section-content-ctn">
                            <div class="fi-section-content">
                    <ol class="grid grid-cols-2 gap-3">
                                                    <li>
                                <a href="#" class="group block rounded-xl p-4 ring-1 ring-gray-950/5 transition hover:ring-primary-500/50 dark:ring-white/10">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-gray-100 text-gray-600 dark:bg-white/10 dark:text-gray-300">
                                            <svg class="fi-icon fi-size-md h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z"></path>
</svg>
                                        </span>
                                        <span class="text-2xl font-bold">1</span>
                                    </div>
                                    <div class="mt-2 text-xs font-medium text-gray-500 group-hover:text-primary-600 dark:text-gray-400 dark:group-hover:text-primary-400">{{ __('Confirmed') }}</div>
                                </a>
                            </li>
                                                    <li>
                                <a href="#" class="group block rounded-xl p-4 ring-1 ring-gray-950/5 transition hover:ring-primary-500/50 dark:ring-white/10">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-warning-50 text-warning-600 dark:bg-warning-500/10 dark:text-warning-400">
                                            <svg class="fi-icon fi-size-md h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="M9.594 3.94c.09-.542.56-.94 1.11-.94h2.593c.55 0 1.02.398 1.11.94l.213 1.281c.063.374.313.686.645.87.074.04.147.083.22.127.325.196.72.257 1.075.124l1.217-.456a1.125 1.125 0 0 1 1.37.49l1.296 2.247a1.125 1.125 0 0 1-.26 1.431l-1.003.827c-.293.241-.438.613-.43.992a7.723 7.723 0 0 1 0 .255c-.008.378.137.75.43.991l1.004.827c.424.35.534.955.26 1.43l-1.298 2.247a1.125 1.125 0 0 1-1.369.491l-1.217-.456c-.355-.133-.75-.072-1.076.124a6.47 6.47 0 0 1-.22.128c-.331.183-.581.495-.644.869l-.213 1.281c-.09.543-.56.94-1.11.94h-2.594c-.55 0-1.019-.398-1.11-.94l-.213-1.281c-.062-.374-.312-.686-.644-.87a6.52 6.52 0 0 1-.22-.127c-.325-.196-.72-.257-1.076-.124l-1.217.456a1.125 1.125 0 0 1-1.369-.49l-1.297-2.247a1.125 1.125 0 0 1 .26-1.431l1.004-.827c.292-.24.437-.613.43-.991a6.932 6.932 0 0 1 0-.255c.007-.38-.138-.751-.43-.992l-1.004-.827a1.125 1.125 0 0 1-.26-1.43l1.297-2.247a1.125 1.125 0 0 1 1.37-.491l1.216.456c.356.133.751.072 1.076-.124.072-.044.146-.086.22-.128.332-.183.582-.495.644-.869l.214-1.28Z"></path>
  <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"></path>
</svg>
                                        </span>
                                        <span class="text-2xl font-bold">0</span>
                                    </div>
                                    <div class="mt-2 text-xs font-medium text-gray-500 group-hover:text-primary-600 dark:text-gray-400 dark:group-hover:text-primary-400">{{ __('Processing') }}</div>
                                </a>
                            </li>
                                                    <li>
                                <a href="#" class="group block rounded-xl p-4 ring-1 ring-gray-950/5 transition hover:ring-primary-500/50 dark:ring-white/10">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-info-50 text-info-600 dark:bg-info-500/10 dark:text-info-400">
                                            <svg class="fi-icon fi-size-md h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="M8.25 18.75a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h6m-9 0H3.375a1.125 1.125 0 0 1-1.125-1.125V14.25m17.25 4.5a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m3 0h1.125c.621 0 1.129-.504 1.09-1.124a17.902 17.902 0 0 0-3.213-9.193 2.056 2.056 0 0 0-1.58-.86H14.25M16.5 18.75h-2.25m0-11.177v-.958c0-.568-.422-1.048-.987-1.106a48.554 48.554 0 0 0-10.026 0 1.106 1.106 0 0 0-.987 1.106v7.635m12-6.677v6.677m0 4.5v-4.5m0 0h-12"></path>
</svg>
                                        </span>
                                        <span class="text-2xl font-bold">1</span>
                                    </div>
                                    <div class="mt-2 text-xs font-medium text-gray-500 group-hover:text-primary-600 dark:text-gray-400 dark:group-hover:text-primary-400">{{ __('Shipping') }}</div>
                                </a>
                            </li>
                                                    <li>
                                <a href="#" class="group block rounded-xl p-4 ring-1 ring-gray-950/5 transition hover:ring-primary-500/50 dark:ring-white/10">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="flex h-9 w-9 items-center justify-center rounded-lg bg-success-50 text-success-600 dark:bg-success-500/10 dark:text-success-400">
                                            <svg class="fi-icon fi-size-md h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="M9 12.75 11.25 15 15 9.75M21 12c0 1.268-.63 2.39-1.593 3.068a3.745 3.745 0 0 1-1.043 3.296 3.745 3.745 0 0 1-3.296 1.043A3.745 3.745 0 0 1 12 21c-1.268 0-2.39-.63-3.068-1.593a3.746 3.746 0 0 1-3.296-1.043 3.745 3.745 0 0 1-1.043-3.296A3.745 3.745 0 0 1 3 12c0-1.268.63-2.39 1.593-3.068a3.745 3.745 0 0 1 1.043-3.296 3.746 3.746 0 0 1 3.296-1.043A3.746 3.746 0 0 1 12 3c1.268 0 2.39.63 3.068 1.593a3.746 3.746 0 0 1 3.296 1.043 3.746 3.746 0 0 1 1.043 3.296A3.745 3.745 0 0 1 21 12Z"></path>
</svg>
                                        </span>
                                        <span class="text-2xl font-bold">1</span>
                                    </div>
                                    <div class="mt-2 text-xs font-medium text-gray-500 group-hover:text-primary-600 dark:text-gray-400 dark:group-hover:text-primary-400">{{ __('Completed') }}</div>
                                </a>
                            </li>
                                            </ol>

                                            <div class="mt-3 flex flex-wrap gap-2 text-xs">
                                                            <a href="#" class="inline-flex items-center gap-1.5 rounded-full bg-gray-100 px-2.5 py-1 font-medium text-gray-600 hover:bg-gray-200 dark:bg-white/10 dark:text-gray-300 dark:hover:bg-white/20">
                                    {{ __('Cancelled') }}
                                    <span class="font-bold">1</span>
                                </a>
                                                    </div>
                    
                </div>
            
                    </div>
    </section>
            </div>

            
                            <section class="fi-section fi-section-has-header" data-reseller-best-sellers="data-reseller-best-sellers">
            <header class="fi-section-header">
            

                            <div class="fi-section-header-text-ctn">
                                            <h2 class="fi-section-header-heading">
                            {{ __('Best-selling products') }}
                        </h2>
                    
                                            <p class="fi-section-header-description">
                            {{ __('Pieces sold in the last 30 days.') }}
                        </p>
                                    </div>
            
            
                    </header>
    
            <div class="fi-section-content-ctn">
                            <div class="fi-section-content">
                    <ol class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                                                    <li class="flex items-center gap-3 rounded-xl p-3 ring-1 ring-gray-950/5 dark:ring-white/10">
                                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-primary-50 text-xs font-bold text-primary-700 dark:bg-primary-500/10 dark:text-primary-400">1</span>
                                                                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-gray-100 text-gray-600 dark:bg-white/10 dark:text-gray-300">
                                        <svg class="fi-icon fi-size-md h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Zm10.5-11.25h.008v.008h-.008V8.25Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z"></path>
</svg>
                                    </span>
                                                                <div class="min-w-0 flex-1">
                                    <div class="truncate text-sm font-semibold">Ordered Product</div>
                                    <div class="text-xs text-gray-500 dark:text-gray-400">1 piece</div>
                                </div>
                            </li>
                                                    <li class="flex items-center gap-3 rounded-xl p-3 ring-1 ring-gray-950/5 dark:ring-white/10">
                                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-primary-50 text-xs font-bold text-primary-700 dark:bg-primary-500/10 dark:text-primary-400">2</span>
                                                                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-gray-100 text-gray-600 dark:bg-white/10 dark:text-gray-300">
                                        <svg class="fi-icon fi-size-md h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Zm10.5-11.25h.008v.008h-.008V8.25Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z"></path>
</svg>
                                    </span>
                                                                <div class="min-w-0 flex-1">
                                    <div class="truncate text-sm font-semibold">Ordered Product</div>
                                    <div class="text-xs text-gray-500 dark:text-gray-400">1 piece</div>
                                </div>
                            </li>
                                                    <li class="flex items-center gap-3 rounded-xl p-3 ring-1 ring-gray-950/5 dark:ring-white/10">
                                <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-primary-50 text-xs font-bold text-primary-700 dark:bg-primary-500/10 dark:text-primary-400">3</span>
                                                                    <span class="flex h-12 w-12 shrink-0 items-center justify-center rounded-xl bg-gray-100 text-gray-600 dark:bg-white/10 dark:text-gray-300">
                                        <svg class="fi-icon fi-size-md h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="m2.25 15.75 5.159-5.159a2.25 2.25 0 0 1 3.182 0l5.159 5.159m-1.5-1.5 1.409-1.409a2.25 2.25 0 0 1 3.182 0l2.909 2.909m-18 3.75h16.5a1.5 1.5 0 0 0 1.5-1.5V6a1.5 1.5 0 0 0-1.5-1.5H3.75A1.5 1.5 0 0 0 2.25 6v12a1.5 1.5 0 0 0 1.5 1.5Zm10.5-11.25h.008v.008h-.008V8.25Zm.375 0a.375.375 0 1 1-.75 0 .375.375 0 0 1 .75 0Z"></path>
</svg>
                                    </span>
                                                                <div class="min-w-0 flex-1">
                                    <div class="truncate text-sm font-semibold">Ordered Product</div>
                                    <div class="text-xs text-gray-500 dark:text-gray-400">1 piece</div>
                                </div>
                            </li>
                                            </ol>
                </div>
            
                    </div>
    </section>
            
            
                            <section class="fi-section fi-section-has-header">
            <header class="fi-section-header">
            

                            <div class="fi-section-header-text-ctn">
                                            <h2 class="fi-section-header-heading">
                            {{ __('Your store') }}
                        </h2>
                    
                                    </div>
            
                            <div class="fi-section-header-after-ctn">
                                                <span class="inline-flex items-center gap-1.5 rounded-full bg-success-50 px-2.5 py-0.5 text-xs font-semibold text-success-700 dark:bg-success-500/10 dark:text-success-400">
                                <span class="h-1.5 w-1.5 rounded-full bg-success-500"></span>
                                {{ __('Live') }}
                            </span>
                        
                </div>
            
                    </header>
    
            <div class="fi-section-content-ctn">
                            <div class="fi-section-content">
                    <div class="flex flex-col gap-5 md:flex-row md:items-center">
                        <div class="min-w-0 flex-1 space-y-4">
                            
                            <div class="flex items-center gap-2 rounded-xl bg-gray-50 px-3 py-2.5 ring-1 ring-gray-950/5 dark:bg-white/5 dark:ring-white/10">
                                <svg class="fi-icon fi-size-md h-4 w-4 shrink-0 text-success-600 dark:text-success-400" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true" data-slot="icon">
  <path fill-rule="evenodd" d="M10 1a4.5 4.5 0 0 0-4.5 4.5V9H5a2 2 0 0 0-2 2v6a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2v-6a2 2 0 0 0-2-2h-.5V5.5A4.5 4.5 0 0 0 10 1Zm3 8V5.5a3 3 0 1 0-6 0V9h6Z" clip-rule="evenodd"></path>
</svg>
                                <span class="min-w-0 flex-1 truncate text-sm font-medium" dir="ltr">example.test/store/my-shop/products</span>
                                <button type="button" class="inline-flex shrink-0 items-center gap-1.5 rounded-lg bg-white px-2.5 py-1 text-xs font-semibold text-gray-700 shadow-sm ring-1 ring-gray-950/10 transition hover:bg-gray-50 dark:bg-white/10 dark:text-gray-200 dark:ring-white/10 dark:hover:bg-white/20">
                                    <svg class="fi-icon fi-size-md h-4 w-4" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true" data-slot="icon">
  <path fill-rule="evenodd" d="M15.988 3.012A2.25 2.25 0 0 1 18 5.25v6.5A2.25 2.25 0 0 1 15.75 14H13.5v-3.379a3 3 0 0 0-.879-2.121l-3.12-3.121a3 3 0 0 0-1.402-.791 2.252 2.252 0 0 1 1.913-1.576A2.25 2.25 0 0 1 12.25 1h1.5a2.25 2.25 0 0 1 2.238 2.012ZM11.5 3.25a.75.75 0 0 1 .75-.75h1.5a.75.75 0 0 1 .75.75v.25h-3v-.25Z" clip-rule="evenodd"></path>
  <path d="M3.5 6A1.5 1.5 0 0 0 2 7.5v9A1.5 1.5 0 0 0 3.5 18h7a1.5 1.5 0 0 0 1.5-1.5v-5.879a1.5 1.5 0 0 0-.44-1.06L8.44 6.439A1.5 1.5 0 0 0 7.378 6H3.5Z"></path>
</svg>
                                    {{ __('Copy link') }}
                                </button>
                            </div>

                            <div class="flex flex-wrap gap-2">
                                
<a href="#" target="_blank" class="fi-color fi-color-primary fi-bg-color-400 hover:fi-bg-color-300 dark:fi-bg-color-600 dark:hover:fi-bg-color-500 fi-text-color-900 hover:fi-text-color-800 dark:fi-text-color-950 dark:hover:fi-text-color-950 fi-btn fi-size-sm" rel="noopener">
                        <svg class="fi-icon fi-size-sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true" data-slot="icon">
  <path fill-rule="evenodd" d="M4.25 5.5a.75.75 0 0 0-.75.75v8.5c0 .414.336.75.75.75h8.5a.75.75 0 0 0 .75-.75v-4a.75.75 0 0 1 1.5 0v4A2.25 2.25 0 0 1 12.75 17h-8.5A2.25 2.25 0 0 1 2 14.75v-8.5A2.25 2.25 0 0 1 4.25 4h5a.75.75 0 0 1 0 1.5h-5Z" clip-rule="evenodd"></path>
  <path fill-rule="evenodd" d="M6.194 12.753a.75.75 0 0 0 1.06.053L16.5 4.44v2.81a.75.75 0 0 0 1.5 0v-4.5a.75.75 0 0 0-.75-.75h-4.5a.75.75 0 0 0 0 1.5h2.553l-9.056 8.194a.75.75 0 0 0-.053 1.06Z" clip-rule="evenodd"></path>
</svg>
        
        
            
                        {{ __('Visit store') }}
            
    
    
    </a>
                                
<a href="#" target="_blank" class="fi-color fi-color-success fi-bg-color-400 hover:fi-bg-color-300 dark:fi-bg-color-600 dark:hover:fi-bg-color-500 fi-text-color-900 hover:fi-text-color-800 dark:fi-text-color-950 dark:hover:fi-text-color-950 fi-btn fi-size-sm" rel="noopener">
                        <svg class="fi-icon fi-size-sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true" data-slot="icon">
  <path fill-rule="evenodd" d="M10 2c-2.236 0-4.43.18-6.57.524C1.993 2.755 1 4.014 1 5.426v5.148c0 1.413.993 2.67 2.43 2.902.848.137 1.705.248 2.57.331v3.443a.75.75 0 0 0 1.28.53l3.58-3.579a.78.78 0 0 1 .527-.224 41.202 41.202 0 0 0 5.183-.5c1.437-.232 2.43-1.49 2.43-2.903V5.426c0-1.413-.993-2.67-2.43-2.902A41.289 41.289 0 0 0 10 2Zm0 7a1 1 0 1 0 0-2 1 1 0 0 0 0 2ZM8 8a1 1 0 1 1-2 0 1 1 0 0 1 2 0Zm5 1a1 1 0 1 0 0-2 1 1 0 0 0 0 2Z" clip-rule="evenodd"></path>
</svg>
        
        
            
                        {{ __('Share on WhatsApp') }}
            
    
    
    </a>
                                
<a href="#" target="_blank" class="fi-color fi-color-info fi-bg-color-600 hover:fi-bg-color-500 dark:fi-bg-color-600 dark:hover:fi-bg-color-500 fi-text-color-0 hover:fi-text-color-0 dark:fi-text-color-0 dark:hover:fi-text-color-0 fi-btn fi-size-sm" rel="noopener">
                        <svg class="fi-icon fi-size-sm" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true" data-slot="icon">
  <path d="M10 9a3 3 0 1 0 0-6 3 3 0 0 0 0 6ZM6 8a2 2 0 1 1-4 0 2 2 0 0 1 4 0ZM1.49 15.326a.78.78 0 0 1-.358-.442 3 3 0 0 1 4.308-3.516 6.484 6.484 0 0 0-1.905 3.959c-.023.222-.014.442.025.654a4.97 4.97 0 0 1-2.07-.655ZM16.44 15.98a4.97 4.97 0 0 0 2.07-.654.78.78 0 0 0 .357-.442 3 3 0 0 0-4.308-3.517 6.484 6.484 0 0 1 1.907 3.96 2.32 2.32 0 0 1-.026.654ZM18 8a2 2 0 1 1-4 0 2 2 0 0 1 4 0ZM5.304 16.19a.844.844 0 0 1-.277-.71 5 5 0 0 1 9.947 0 .843.843 0 0 1-.277.71A6.975 6.975 0 0 1 10 18a6.974 6.974 0 0 1-4.696-1.81Z"></path>
</svg>
        
        
            
                        {{ __('Share on Facebook') }}
            
    
    
    </a>
                            </div>
                        </div>

                                                    <div class="flex shrink-0 items-center gap-3 md:flex-col md:gap-2">
                                <img src="data:image/svg+xml;base64,PHN2ZyB4bWxucz0iaHR0cDovL3d3dy53My5vcmcvMjAwMC9zdmciIGNsYXNzPSJxci1zdmcgcXJjb2RlIiB2aWV3Qm94PSIwIDAgMzUgMzUiIHByZXNlcnZlQXNwZWN0UmF0aW89InhNaWRZTWlkIj4KPHBhdGggY2xhc3M9InFyLWRhdGEtZGFyayBkYXJrIHFyY29kZSIgZmlsbD0iIzAwMCIgZD0iTTEgMSBoMSB2MSBoLTFaIE0yIDEgaDEgdjEgaC0xWiBNMyAxIGgxIHYxIGgtMVogTTQgMSBoMSB2MSBoLTFaIE01IDEgaDEgdjEgaC0xWiBNNiAxIGgxIHYxIGgtMVogTTcgMSBoMSB2MSBoLTFaIE0yMCAxIGgxIHYxIGgtMVogTTIxIDEgaDEgdjEgaC0xWiBNMjIgMSBoMSB2MSBoLTFaIE0yNCAxIGgxIHYxIGgtMVogTTI3IDEgaDEgdjEgaC0xWiBNMjggMSBoMSB2MSBoLTFaIE0yOSAxIGgxIHYxIGgtMVogTTMwIDEgaDEgdjEgaC0xWiBNMzEgMSBoMSB2MSBoLTFaIE0zMiAxIGgxIHYxIGgtMVogTTMzIDEgaDEgdjEgaC0xWiBNMSAyIGgxIHYxIGgtMVogTTcgMiBoMSB2MSBoLTFaIE0xNiAyIGgxIHYxIGgtMVogTTE3IDIgaDEgdjEgaC0xWiBNMTkgMiBoMSB2MSBoLTFaIE0yMSAyIGgxIHYxIGgtMVogTTIyIDIgaDEgdjEgaC0xWiBNMjUgMiBoMSB2MSBoLTFaIE0yNyAyIGgxIHYxIGgtMVogTTMzIDIgaDEgdjEgaC0xWiBNMSAzIGgxIHYxIGgtMVogTTMgMyBoMSB2MSBoLTFaIE00IDMgaDEgdjEgaC0xWiBNNSAzIGgxIHYxIGgtMVogTTcgMyBoMSB2MSBoLTFaIE05IDMgaDEgdjEgaC0xWiBNMTIgMyBoMSB2MSBoLTFaIE0xNSAzIGgxIHYxIGgtMVogTTE2IDMgaDEgdjEgaC0xWiBNMjAgMyBoMSB2MSBoLTFaIE0yMSAzIGgxIHYxIGgtMVogTTIyIDMgaDEgdjEgaC0xWiBNMjMgMyBoMSB2MSBoLTFaIE0yNSAzIGgxIHYxIGgtMVogTTI3IDMgaDEgdjEgaC0xWiBNMjkgMyBoMSB2MSBoLTFaIE0zMCAzIGgxIHYxIGgtMVogTTMxIDMgaDEgdjEgaC0xWiBNMzMgMyBoMSB2MSBoLTFaIE0xIDQgaDEgdjEgaC0xWiBNMyA0IGgxIHYxIGgtMVogTTQgNCBoMSB2MSBoLTFaIE01IDQgaDEgdjEgaC0xWiBNNyA0IGgxIHYxIGgtMVogTTkgNCBoMSB2MSBoLTFaIE0xMCA0IGgxIHYxIGgtMVogTTEzIDQgaDEgdjEgaC0xWiBNMTkgNCBoMSB2MSBoLTFaIE0yMCA0IGgxIHYxIGgtMVogTTIyIDQgaDEgdjEgaC0xWiBNMjUgNCBoMSB2MSBoLTFaIE0yNyA0IGgxIHYxIGgtMVogTTI5IDQgaDEgdjEgaC0xWiBNMzAgNCBoMSB2MSBoLTFaIE0zMSA0IGgxIHYxIGgtMVogTTMzIDQgaDEgdjEgaC0xWiBNMSA1IGgxIHYxIGgtMVogTTMgNSBoMSB2MSBoLTFaIE00IDUgaDEgdjEgaC0xWiBNNSA1IGgxIHYxIGgtMVogTTcgNSBoMSB2MSBoLTFaIE05IDUgaDEgdjEgaC0xWiBNMTIgNSBoMSB2MSBoLTFaIE0xMyA1IGgxIHYxIGgtMVogTTE0IDUgaDEgdjEgaC0xWiBNMTUgNSBoMSB2MSBoLTFaIE0xNiA1IGgxIHYxIGgtMVogTTE3IDUgaDEgdjEgaC0xWiBNMjEgNSBoMSB2MSBoLTFaIE0yMyA1IGgxIHYxIGgtMVogTTI3IDUgaDEgdjEgaC0xWiBNMjkgNSBoMSB2MSBoLTFaIE0zMCA1IGgxIHYxIGgtMVogTTMxIDUgaDEgdjEgaC0xWiBNMzMgNSBoMSB2MSBoLTFaIE0xIDYgaDEgdjEgaC0xWiBNNyA2IGgxIHYxIGgtMVogTTkgNiBoMSB2MSBoLTFaIE0xMCA2IGgxIHYxIGgtMVogTTExIDYgaDEgdjEgaC0xWiBNMTUgNiBoMSB2MSBoLTFaIE0xOCA2IGgxIHYxIGgtMVogTTE5IDYgaDEgdjEgaC0xWiBNMjAgNiBoMSB2MSBoLTFaIE0yMiA2IGgxIHYxIGgtMVogTTIzIDYgaDEgdjEgaC0xWiBNMjQgNiBoMSB2MSBoLTFaIE0yNSA2IGgxIHYxIGgtMVogTTI3IDYgaDEgdjEgaC0xWiBNMzMgNiBoMSB2MSBoLTFaIE0xIDcgaDEgdjEgaC0xWiBNMiA3IGgxIHYxIGgtMVoKTTMgNyBoMSB2MSBoLTFaIE00IDcgaDEgdjEgaC0xWiBNNSA3IGgxIHYxIGgtMVogTTYgNyBoMSB2MSBoLTFaIE03IDcgaDEgdjEgaC0xWiBNOSA3IGgxIHYxIGgtMVogTTExIDcgaDEgdjEgaC0xWiBNMTMgNyBoMSB2MSBoLTFaIE0xNSA3IGgxIHYxIGgtMVogTTE3IDcgaDEgdjEgaC0xWiBNMTkgNyBoMSB2MSBoLTFaIE0yMSA3IGgxIHYxIGgtMVogTTIzIDcgaDEgdjEgaC0xWiBNMjUgNyBoMSB2MSBoLTFaIE0yNyA3IGgxIHYxIGgtMVogTTI4IDcgaDEgdjEgaC0xWiBNMjkgNyBoMSB2MSBoLTFaIE0zMCA3IGgxIHYxIGgtMVogTTMxIDcgaDEgdjEgaC0xWiBNMzIgNyBoMSB2MSBoLTFaIE0zMyA3IGgxIHYxIGgtMVogTTkgOCBoMSB2MSBoLTFaIE0xMCA4IGgxIHYxIGgtMVogTTExIDggaDEgdjEgaC0xWiBNMTIgOCBoMSB2MSBoLTFaIE0xMyA4IGgxIHYxIGgtMVogTTE1IDggaDEgdjEgaC0xWiBNMTcgOCBoMSB2MSBoLTFaIE0yMCA4IGgxIHYxIGgtMVogTTIxIDggaDEgdjEgaC0xWiBNMjIgOCBoMSB2MSBoLTFaIE0yNCA4IGgxIHYxIGgtMVogTTEgOSBoMSB2MSBoLTFaIE0zIDkgaDEgdjEgaC0xWiBNNCA5IGgxIHYxIGgtMVogTTUgOSBoMSB2MSBoLTFaIE02IDkgaDEgdjEgaC0xWiBNNyA5IGgxIHYxIGgtMVogTTEwIDkgaDEgdjEgaC0xWiBNMTEgOSBoMSB2MSBoLTFaIE0xNCA5IGgxIHYxIGgtMVogTTE1IDkgaDEgdjEgaC0xWiBNMTcgOSBoMSB2MSBoLTFaIE0xOCA5IGgxIHYxIGgtMVogTTIwIDkgaDEgdjEgaC0xWiBNMjMgOSBoMSB2MSBoLTFaIE0yNCA5IGgxIHYxIGgtMVogTTI3IDkgaDEgdjEgaC0xWiBNMjggOSBoMSB2MSBoLTFaIE0yOSA5IGgxIHYxIGgtMVogTTMwIDkgaDEgdjEgaC0xWiBNMzEgOSBoMSB2MSBoLTFaIE0xIDEwIGgxIHYxIGgtMVogTTIgMTAgaDEgdjEgaC0xWiBNNSAxMCBoMSB2MSBoLTFaIE04IDEwIGgxIHYxIGgtMVogTTkgMTAgaDEgdjEgaC0xWiBNMTEgMTAgaDEgdjEgaC0xWiBNMTIgMTAgaDEgdjEgaC0xWiBNMTMgMTAgaDEgdjEgaC0xWiBNMTQgMTAgaDEgdjEgaC0xWiBNMTUgMTAgaDEgdjEgaC0xWiBNMTcgMTAgaDEgdjEgaC0xWiBNMTggMTAgaDEgdjEgaC0xWiBNMjAgMTAgaDEgdjEgaC0xWiBNMjQgMTAgaDEgdjEgaC0xWiBNMjcgMTAgaDEgdjEgaC0xWiBNMjggMTAgaDEgdjEgaC0xWiBNMzAgMTAgaDEgdjEgaC0xWiBNMzEgMTAgaDEgdjEgaC0xWiBNMzIgMTAgaDEgdjEgaC0xWiBNMzMgMTAgaDEgdjEgaC0xWiBNMSAxMSBoMSB2MSBoLTFaIE0yIDExIGgxIHYxIGgtMVogTTQgMTEgaDEgdjEgaC0xWiBNNyAxMSBoMSB2MSBoLTFaIE05IDExIGgxIHYxIGgtMVogTTEyIDExIGgxIHYxIGgtMVogTTE0IDExIGgxIHYxIGgtMVogTTE1IDExIGgxIHYxIGgtMVogTTE2IDExIGgxIHYxIGgtMVogTTE3IDExIGgxIHYxIGgtMVogTTE4IDExIGgxIHYxIGgtMVogTTIzIDExIGgxIHYxIGgtMVogTTI2IDExIGgxIHYxIGgtMVogTTI5IDExIGgxIHYxIGgtMVogTTMxIDExIGgxIHYxIGgtMVogTTMyIDExIGgxIHYxIGgtMVogTTEgMTIgaDEgdjEgaC0xWiBNMiAxMiBoMSB2MSBoLTFaIE0xMyAxMiBoMSB2MSBoLTFaIE0xNCAxMiBoMSB2MSBoLTFaIE0xNiAxMiBoMSB2MSBoLTFaIE0xNyAxMiBoMSB2MSBoLTFaIE0xOCAxMiBoMSB2MSBoLTFaIE0xOSAxMiBoMSB2MSBoLTFaIE0yMSAxMiBoMSB2MSBoLTFaIE0yOSAxMiBoMSB2MSBoLTFaIE0zMCAxMiBoMSB2MSBoLTFaIE0zMSAxMiBoMSB2MSBoLTFaCk0zMiAxMiBoMSB2MSBoLTFaIE0zMyAxMiBoMSB2MSBoLTFaIE0yIDEzIGgxIHYxIGgtMVogTTQgMTMgaDEgdjEgaC0xWiBNNSAxMyBoMSB2MSBoLTFaIE03IDEzIGgxIHYxIGgtMVogTTkgMTMgaDEgdjEgaC0xWiBNMTIgMTMgaDEgdjEgaC0xWiBNMTUgMTMgaDEgdjEgaC0xWiBNMTcgMTMgaDEgdjEgaC0xWiBNMjEgMTMgaDEgdjEgaC0xWiBNMjIgMTMgaDEgdjEgaC0xWiBNMjMgMTMgaDEgdjEgaC0xWiBNMjQgMTMgaDEgdjEgaC0xWiBNMjUgMTMgaDEgdjEgaC0xWiBNMjYgMTMgaDEgdjEgaC0xWiBNMjggMTMgaDEgdjEgaC0xWiBNMjkgMTMgaDEgdjEgaC0xWiBNMzAgMTMgaDEgdjEgaC0xWiBNMzIgMTMgaDEgdjEgaC0xWiBNMzMgMTMgaDEgdjEgaC0xWiBNMSAxNCBoMSB2MSBoLTFaIE0yIDE0IGgxIHYxIGgtMVogTTMgMTQgaDEgdjEgaC0xWiBNOCAxNCBoMSB2MSBoLTFaIE05IDE0IGgxIHYxIGgtMVogTTEwIDE0IGgxIHYxIGgtMVogTTExIDE0IGgxIHYxIGgtMVogTTEyIDE0IGgxIHYxIGgtMVogTTEzIDE0IGgxIHYxIGgtMVogTTE2IDE0IGgxIHYxIGgtMVogTTE5IDE0IGgxIHYxIGgtMVogTTIyIDE0IGgxIHYxIGgtMVogTTI1IDE0IGgxIHYxIGgtMVogTTI2IDE0IGgxIHYxIGgtMVogTTI3IDE0IGgxIHYxIGgtMVogTTMxIDE0IGgxIHYxIGgtMVogTTMyIDE0IGgxIHYxIGgtMVogTTMzIDE0IGgxIHYxIGgtMVogTTIgMTUgaDEgdjEgaC0xWiBNNyAxNSBoMSB2MSBoLTFaIE05IDE1IGgxIHYxIGgtMVogTTEwIDE1IGgxIHYxIGgtMVogTTExIDE1IGgxIHYxIGgtMVogTTEyIDE1IGgxIHYxIGgtMVogTTE1IDE1IGgxIHYxIGgtMVogTTE2IDE1IGgxIHYxIGgtMVogTTE3IDE1IGgxIHYxIGgtMVogTTIxIDE1IGgxIHYxIGgtMVogTTIyIDE1IGgxIHYxIGgtMVogTTIzIDE1IGgxIHYxIGgtMVogTTI2IDE1IGgxIHYxIGgtMVogTTI3IDE1IGgxIHYxIGgtMVogTTI5IDE1IGgxIHYxIGgtMVogTTMxIDE1IGgxIHYxIGgtMVogTTMyIDE1IGgxIHYxIGgtMVogTTEgMTYgaDEgdjEgaC0xWiBNNSAxNiBoMSB2MSBoLTFaIE02IDE2IGgxIHYxIGgtMVogTTggMTYgaDEgdjEgaC0xWiBNMTYgMTYgaDEgdjEgaC0xWiBNMTkgMTYgaDEgdjEgaC0xWiBNMjIgMTYgaDEgdjEgaC0xWiBNMjMgMTYgaDEgdjEgaC0xWiBNMjQgMTYgaDEgdjEgaC0xWiBNMjUgMTYgaDEgdjEgaC0xWiBNMjYgMTYgaDEgdjEgaC0xWiBNMjcgMTYgaDEgdjEgaC0xWiBNMjkgMTYgaDEgdjEgaC0xWiBNMzEgMTYgaDEgdjEgaC0xWiBNMiAxNyBoMSB2MSBoLTFaIE00IDE3IGgxIHYxIGgtMVogTTUgMTcgaDEgdjEgaC0xWiBNNyAxNyBoMSB2MSBoLTFaIE0xMSAxNyBoMSB2MSBoLTFaIE0xMiAxNyBoMSB2MSBoLTFaIE0xNCAxNyBoMSB2MSBoLTFaIE0xNSAxNyBoMSB2MSBoLTFaIE0xNiAxNyBoMSB2MSBoLTFaIE0xOCAxNyBoMSB2MSBoLTFaIE0yMSAxNyBoMSB2MSBoLTFaIE0yNSAxNyBoMSB2MSBoLTFaIE0yNiAxNyBoMSB2MSBoLTFaIE0yOCAxNyBoMSB2MSBoLTFaIE0yOSAxNyBoMSB2MSBoLTFaIE0zMyAxNyBoMSB2MSBoLTFaIE0yIDE4IGgxIHYxIGgtMVogTTMgMTggaDEgdjEgaC0xWiBNNCAxOCBoMSB2MSBoLTFaIE02IDE4IGgxIHYxIGgtMVogTTggMTggaDEgdjEgaC0xWiBNMTUgMTggaDEgdjEgaC0xWiBNMTcgMTggaDEgdjEgaC0xWiBNMTkgMTggaDEgdjEgaC0xWiBNMjAgMTggaDEgdjEgaC0xWiBNMjEgMTggaDEgdjEgaC0xWiBNMjIgMTggaDEgdjEgaC0xWiBNMjQgMTggaDEgdjEgaC0xWiBNMjcgMTggaDEgdjEgaC0xWiBNMjggMTggaDEgdjEgaC0xWgpNMzAgMTggaDEgdjEgaC0xWiBNMzEgMTggaDEgdjEgaC0xWiBNMzMgMTggaDEgdjEgaC0xWiBNNSAxOSBoMSB2MSBoLTFaIE03IDE5IGgxIHYxIGgtMVogTTggMTkgaDEgdjEgaC0xWiBNOSAxOSBoMSB2MSBoLTFaIE0xMiAxOSBoMSB2MSBoLTFaIE0xMyAxOSBoMSB2MSBoLTFaIE0xNiAxOSBoMSB2MSBoLTFaIE0xNyAxOSBoMSB2MSBoLTFaIE0xOSAxOSBoMSB2MSBoLTFaIE0yMSAxOSBoMSB2MSBoLTFaIE0yMiAxOSBoMSB2MSBoLTFaIE0yNiAxOSBoMSB2MSBoLTFaIE0yOCAxOSBoMSB2MSBoLTFaIE0yOSAxOSBoMSB2MSBoLTFaIE0zMSAxOSBoMSB2MSBoLTFaIE0zMiAxOSBoMSB2MSBoLTFaIE0yIDIwIGgxIHYxIGgtMVogTTggMjAgaDEgdjEgaC0xWiBNMTAgMjAgaDEgdjEgaC0xWiBNMTIgMjAgaDEgdjEgaC0xWiBNMTcgMjAgaDEgdjEgaC0xWiBNMjAgMjAgaDEgdjEgaC0xWiBNMjIgMjAgaDEgdjEgaC0xWiBNMjMgMjAgaDEgdjEgaC0xWiBNMjUgMjAgaDEgdjEgaC0xWiBNMjYgMjAgaDEgdjEgaC0xWiBNMjggMjAgaDEgdjEgaC0xWiBNMjkgMjAgaDEgdjEgaC0xWiBNMzAgMjAgaDEgdjEgaC0xWiBNMzEgMjAgaDEgdjEgaC0xWiBNNCAyMSBoMSB2MSBoLTFaIE03IDIxIGgxIHYxIGgtMVogTTggMjEgaDEgdjEgaC0xWiBNOSAyMSBoMSB2MSBoLTFaIE0xMCAyMSBoMSB2MSBoLTFaIE0xMyAyMSBoMSB2MSBoLTFaIE0xNCAyMSBoMSB2MSBoLTFaIE0xNSAyMSBoMSB2MSBoLTFaIE0xOSAyMSBoMSB2MSBoLTFaIE0yMiAyMSBoMSB2MSBoLTFaIE0yNiAyMSBoMSB2MSBoLTFaIE0yOCAyMSBoMSB2MSBoLTFaIE0yOSAyMSBoMSB2MSBoLTFaIE0zMCAyMSBoMSB2MSBoLTFaIE0zMyAyMSBoMSB2MSBoLTFaIE0xIDIyIGgxIHYxIGgtMVogTTUgMjIgaDEgdjEgaC0xWiBNNiAyMiBoMSB2MSBoLTFaIE05IDIyIGgxIHYxIGgtMVogTTEwIDIyIGgxIHYxIGgtMVogTTEzIDIyIGgxIHYxIGgtMVogTTE0IDIyIGgxIHYxIGgtMVogTTE1IDIyIGgxIHYxIGgtMVogTTE2IDIyIGgxIHYxIGgtMVogTTE3IDIyIGgxIHYxIGgtMVogTTE4IDIyIGgxIHYxIGgtMVogTTIxIDIyIGgxIHYxIGgtMVogTTIzIDIyIGgxIHYxIGgtMVogTTI0IDIyIGgxIHYxIGgtMVogTTI3IDIyIGgxIHYxIGgtMVogTTMwIDIyIGgxIHYxIGgtMVogTTMzIDIyIGgxIHYxIGgtMVogTTEgMjMgaDEgdjEgaC0xWiBNNCAyMyBoMSB2MSBoLTFaIE01IDIzIGgxIHYxIGgtMVogTTYgMjMgaDEgdjEgaC0xWiBNNyAyMyBoMSB2MSBoLTFaIE05IDIzIGgxIHYxIGgtMVogTTEwIDIzIGgxIHYxIGgtMVogTTExIDIzIGgxIHYxIGgtMVogTTEyIDIzIGgxIHYxIGgtMVogTTE0IDIzIGgxIHYxIGgtMVogTTE1IDIzIGgxIHYxIGgtMVogTTE4IDIzIGgxIHYxIGgtMVogTTIwIDIzIGgxIHYxIGgtMVogTTIzIDIzIGgxIHYxIGgtMVogTTI1IDIzIGgxIHYxIGgtMVogTTI2IDIzIGgxIHYxIGgtMVogTTI4IDIzIGgxIHYxIGgtMVogTTI5IDIzIGgxIHYxIGgtMVogTTMwIDIzIGgxIHYxIGgtMVogTTMyIDIzIGgxIHYxIGgtMVogTTEgMjQgaDEgdjEgaC0xWiBNMyAyNCBoMSB2MSBoLTFaIE01IDI0IGgxIHYxIGgtMVogTTggMjQgaDEgdjEgaC0xWiBNMTAgMjQgaDEgdjEgaC0xWiBNMTIgMjQgaDEgdjEgaC0xWiBNMTMgMjQgaDEgdjEgaC0xWiBNMTQgMjQgaDEgdjEgaC0xWiBNMTcgMjQgaDEgdjEgaC0xWiBNMjAgMjQgaDEgdjEgaC0xWiBNMjEgMjQgaDEgdjEgaC0xWiBNMjIgMjQgaDEgdjEgaC0xWiBNMjYgMjQgaDEgdjEgaC0xWiBNMjggMjQgaDEgdjEgaC0xWiBNMzAgMjQgaDEgdjEgaC0xWgpNMzEgMjQgaDEgdjEgaC0xWiBNMzIgMjQgaDEgdjEgaC0xWiBNMzMgMjQgaDEgdjEgaC0xWiBNMSAyNSBoMSB2MSBoLTFaIE00IDI1IGgxIHYxIGgtMVogTTUgMjUgaDEgdjEgaC0xWiBNNyAyNSBoMSB2MSBoLTFaIE04IDI1IGgxIHYxIGgtMVogTTEzIDI1IGgxIHYxIGgtMVogTTE1IDI1IGgxIHYxIGgtMVogTTE4IDI1IGgxIHYxIGgtMVogTTIwIDI1IGgxIHYxIGgtMVogTTIxIDI1IGgxIHYxIGgtMVogTTIzIDI1IGgxIHYxIGgtMVogTTI1IDI1IGgxIHYxIGgtMVogTTI2IDI1IGgxIHYxIGgtMVogTTI3IDI1IGgxIHYxIGgtMVogTTI4IDI1IGgxIHYxIGgtMVogTTI5IDI1IGgxIHYxIGgtMVogTTMwIDI1IGgxIHYxIGgtMVogTTMzIDI1IGgxIHYxIGgtMVogTTkgMjYgaDEgdjEgaC0xWiBNMTAgMjYgaDEgdjEgaC0xWiBNMTIgMjYgaDEgdjEgaC0xWiBNMTMgMjYgaDEgdjEgaC0xWiBNMTggMjYgaDEgdjEgaC0xWiBNMjAgMjYgaDEgdjEgaC0xWiBNMjEgMjYgaDEgdjEgaC0xWiBNMjMgMjYgaDEgdjEgaC0xWiBNMjUgMjYgaDEgdjEgaC0xWiBNMjkgMjYgaDEgdjEgaC0xWiBNMzEgMjYgaDEgdjEgaC0xWiBNMzMgMjYgaDEgdjEgaC0xWiBNMSAyNyBoMSB2MSBoLTFaIE0yIDI3IGgxIHYxIGgtMVogTTMgMjcgaDEgdjEgaC0xWiBNNCAyNyBoMSB2MSBoLTFaIE01IDI3IGgxIHYxIGgtMVogTTYgMjcgaDEgdjEgaC0xWiBNNyAyNyBoMSB2MSBoLTFaIE0xMCAyNyBoMSB2MSBoLTFaIE0xMSAyNyBoMSB2MSBoLTFaIE0xMiAyNyBoMSB2MSBoLTFaIE0xMyAyNyBoMSB2MSBoLTFaIE0xNSAyNyBoMSB2MSBoLTFaIE0xNiAyNyBoMSB2MSBoLTFaIE0xNyAyNyBoMSB2MSBoLTFaIE0xOCAyNyBoMSB2MSBoLTFaIE0yMSAyNyBoMSB2MSBoLTFaIE0yMyAyNyBoMSB2MSBoLTFaIE0yNCAyNyBoMSB2MSBoLTFaIE0yNSAyNyBoMSB2MSBoLTFaIE0yNyAyNyBoMSB2MSBoLTFaIE0yOSAyNyBoMSB2MSBoLTFaIE0zMSAyNyBoMSB2MSBoLTFaIE0zMiAyNyBoMSB2MSBoLTFaIE0xIDI4IGgxIHYxIGgtMVogTTcgMjggaDEgdjEgaC0xWiBNOSAyOCBoMSB2MSBoLTFaIE0xMCAyOCBoMSB2MSBoLTFaIE0xMiAyOCBoMSB2MSBoLTFaIE0xNiAyOCBoMSB2MSBoLTFaIE0xNyAyOCBoMSB2MSBoLTFaIE0xOCAyOCBoMSB2MSBoLTFaIE0xOSAyOCBoMSB2MSBoLTFaIE0yMSAyOCBoMSB2MSBoLTFaIE0yNCAyOCBoMSB2MSBoLTFaIE0yNSAyOCBoMSB2MSBoLTFaIE0yOSAyOCBoMSB2MSBoLTFaIE0zMCAyOCBoMSB2MSBoLTFaIE0zMSAyOCBoMSB2MSBoLTFaIE0zMiAyOCBoMSB2MSBoLTFaIE0zMyAyOCBoMSB2MSBoLTFaIE0xIDI5IGgxIHYxIGgtMVogTTMgMjkgaDEgdjEgaC0xWiBNNCAyOSBoMSB2MSBoLTFaIE01IDI5IGgxIHYxIGgtMVogTTcgMjkgaDEgdjEgaC0xWiBNOSAyOSBoMSB2MSBoLTFaIE0xMiAyOSBoMSB2MSBoLTFaIE0xMyAyOSBoMSB2MSBoLTFaIE0xNCAyOSBoMSB2MSBoLTFaIE0xNiAyOSBoMSB2MSBoLTFaIE0xNyAyOSBoMSB2MSBoLTFaIE0yMSAyOSBoMSB2MSBoLTFaIE0yMiAyOSBoMSB2MSBoLTFaIE0yMyAyOSBoMSB2MSBoLTFaIE0yNSAyOSBoMSB2MSBoLTFaIE0yNiAyOSBoMSB2MSBoLTFaIE0yNyAyOSBoMSB2MSBoLTFaIE0yOCAyOSBoMSB2MSBoLTFaIE0yOSAyOSBoMSB2MSBoLTFaIE0zMCAyOSBoMSB2MSBoLTFaIE0xIDMwIGgxIHYxIGgtMVogTTMgMzAgaDEgdjEgaC0xWiBNNCAzMCBoMSB2MSBoLTFaIE01IDMwIGgxIHYxIGgtMVogTTcgMzAgaDEgdjEgaC0xWiBNOSAzMCBoMSB2MSBoLTFaIE0xMCAzMCBoMSB2MSBoLTFaCk0xMiAzMCBoMSB2MSBoLTFaIE0xNCAzMCBoMSB2MSBoLTFaIE0xNiAzMCBoMSB2MSBoLTFaIE0xOSAzMCBoMSB2MSBoLTFaIE0yMiAzMCBoMSB2MSBoLTFaIE0yNSAzMCBoMSB2MSBoLTFaIE0yNiAzMCBoMSB2MSBoLTFaIE0yOSAzMCBoMSB2MSBoLTFaIE0zMSAzMCBoMSB2MSBoLTFaIE0zMyAzMCBoMSB2MSBoLTFaIE0xIDMxIGgxIHYxIGgtMVogTTMgMzEgaDEgdjEgaC0xWiBNNCAzMSBoMSB2MSBoLTFaIE01IDMxIGgxIHYxIGgtMVogTTcgMzEgaDEgdjEgaC0xWiBNOSAzMSBoMSB2MSBoLTFaIE0xMCAzMSBoMSB2MSBoLTFaIE0xMiAzMSBoMSB2MSBoLTFaIE0xMyAzMSBoMSB2MSBoLTFaIE0xNCAzMSBoMSB2MSBoLTFaIE0xNiAzMSBoMSB2MSBoLTFaIE0xNyAzMSBoMSB2MSBoLTFaIE0xOCAzMSBoMSB2MSBoLTFaIE0xOSAzMSBoMSB2MSBoLTFaIE0yMSAzMSBoMSB2MSBoLTFaIE0yMiAzMSBoMSB2MSBoLTFaIE0yMyAzMSBoMSB2MSBoLTFaIE0yNiAzMSBoMSB2MSBoLTFaIE0yNyAzMSBoMSB2MSBoLTFaIE0yOCAzMSBoMSB2MSBoLTFaIE0zMSAzMSBoMSB2MSBoLTFaIE0xIDMyIGgxIHYxIGgtMVogTTcgMzIgaDEgdjEgaC0xWiBNMTIgMzIgaDEgdjEgaC0xWiBNMTMgMzIgaDEgdjEgaC0xWiBNMTQgMzIgaDEgdjEgaC0xWiBNMTUgMzIgaDEgdjEgaC0xWiBNMTYgMzIgaDEgdjEgaC0xWiBNMTkgMzIgaDEgdjEgaC0xWiBNMjIgMzIgaDEgdjEgaC0xWiBNMjQgMzIgaDEgdjEgaC0xWiBNMjkgMzIgaDEgdjEgaC0xWiBNMzAgMzIgaDEgdjEgaC0xWiBNMzEgMzIgaDEgdjEgaC0xWiBNMSAzMyBoMSB2MSBoLTFaIE0yIDMzIGgxIHYxIGgtMVogTTMgMzMgaDEgdjEgaC0xWiBNNCAzMyBoMSB2MSBoLTFaIE01IDMzIGgxIHYxIGgtMVogTTYgMzMgaDEgdjEgaC0xWiBNNyAzMyBoMSB2MSBoLTFaIE05IDMzIGgxIHYxIGgtMVogTTEwIDMzIGgxIHYxIGgtMVogTTExIDMzIGgxIHYxIGgtMVogTTEyIDMzIGgxIHYxIGgtMVogTTEzIDMzIGgxIHYxIGgtMVogTTE0IDMzIGgxIHYxIGgtMVogTTE2IDMzIGgxIHYxIGgtMVogTTE4IDMzIGgxIHYxIGgtMVogTTIzIDMzIGgxIHYxIGgtMVogTTI0IDMzIGgxIHYxIGgtMVogTTI1IDMzIGgxIHYxIGgtMVogTTI2IDMzIGgxIHYxIGgtMVogTTI3IDMzIGgxIHYxIGgtMVogTTI4IDMzIGgxIHYxIGgtMVogTTMwIDMzIGgxIHYxIGgtMVogTTMyIDMzIGgxIHYxIGgtMVoiLz4KPC9zdmc+Cg==" alt="{{ __('QR code of your store link') }}" class="h-28 w-28 rounded-2xl bg-white p-2 ring-1 ring-gray-950/10" width="112" height="112">
                                <p class="max-w-28 text-center text-xs text-gray-500 dark:text-gray-400">{{ __('Scan to open your store') }}</p>
                            </div>
                                            </div>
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
