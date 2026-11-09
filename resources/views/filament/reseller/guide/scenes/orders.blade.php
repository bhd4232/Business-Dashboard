<div class="fi-page">
    

    <div class="fi-page-header-main-ctn">
        
                    
                            <header class="fi-header">
    
                    

    
            <div>        
        
        

                    <h1 class="fi-header-heading">
                {{ __('Orders') }}
            </h1>
        
        

            
            </div>
    
    
    
                    

    
            <div class="fi-header-actions-ctn">
                    
        

                        <div class="fi-ac fi-align-start">
                                    
        
        
        <a href="#" data-header-pinned="data-header-pinned" class="fi-ac-btn-action fi-btn fi-size-md  fi-color fi-color-primary fi-bg-color-400 hover:fi-bg-color-300 dark:fi-bg-color-600 dark:hover:fi-bg-color-500 fi-text-color-900 hover:fi-text-color-800 dark:fi-text-color-950 dark:hover:fi-text-color-950">
                            <svg class="fi-icon fi-size-md" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="M12 4.5v15m7.5-7.5h-15"></path>
</svg>                                            
                                                {{ __('Create order') }}                            
            
            
                    </a>

        
        
                        </div>
        
        <button type="button" class="rg-open" data-rg-open="orders" title="{{ __('Watch a short video guide for this page') }}" aria-label="{{ __('Guide') }}" id="rg-guide-btn">
    <svg viewBox="0 0 20 20" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="M6.3 3.8a1 1 0 0 1 1.5-.86l8 5.2a1 1 0 0 1 0 1.72l-8 5.2A1 1 0 0 1 6.3 14.2V3.8Z"></path></svg>
    <span>{{ __('Guide') }}</span>
</button>

    
            
        </div>
    
    </header>
                    
        <div class="fi-page-main">
            
            <div class="fi-page-content">
                

                

                

                

    
    <div class="rp-card-table fi-ta">
    

    <div class="fi-ta-ctn fi-ta-ctn-with-footer fi-ta-ctn-with-header">
        
        <div class="fi-ta-main">
            <div class="fi-ta-header-ctn">
                

                                    <div class="rp-chips" role="tablist" aria-label="{{ __('Order stage') }}" data-order-stage-chips="">
            <button type="button" role="tab" aria-selected="true" data-stage-chip="all" class="rp-chip">{{ __('All') }} <b>6</b></button>
            <button type="button" role="tab" aria-selected="false" data-stage-chip="confirmed" class="rp-chip">{{ __('Confirmed') }} <b>1</b></button>
            <button type="button" role="tab" aria-selected="false" data-stage-chip="processing" class="rp-chip">{{ __('Processing') }} <b>0</b></button>
            <button type="button" role="tab" aria-selected="false" data-stage-chip="shipping" class="rp-chip">{{ __('Shipping') }} <b>1</b></button>
            <button type="button" role="tab" aria-selected="false" data-stage-chip="completed" class="rp-chip">{{ __('Completed') }} <b>1</b></button>
            <button type="button" role="tab" aria-selected="false" data-stage-chip="cancelled" class="rp-chip">{{ __('Cancelled') }} <b>1</b></button>
    </div>

                
                

                
                

                <div class="fi-ta-header-toolbar">
                    

                    

                                            <div>
                            

                                                            
                                <div class="fi-ta-search-field">
    

    <div class="fi-input-wrp">
            <div class="fi-input-wrp-prefix fi-input-wrp-prefix-has-content fi-inline">
            
            <svg class="fi-icon fi-size-md" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true" data-slot="icon">
  <path fill-rule="evenodd" d="M9 3.5a5.5 5.5 0 1 0 0 11 5.5 5.5 0 0 0 0-11ZM2 9a7 7 0 1 1 12.452 4.391l3.328 3.329a.75.75 0 1 1-1.06 1.06l-3.329-3.328A7 7 0 0 1 2 9Z" clip-rule="evenodd"></path>
</svg>

                                
            
                    </div>
    
    <div class="fi-input-wrp-content-ctn">
        <input class="fi-input fi-input-has-inline-prefix" maxlength="1000" placeholder="{{ __('Search order number...') }}" type="search" readonly="">
    </div>

    </div>
</div>
                            
                            

                                                                                                                                        <div class="fi-dropdown fi-ta-filters-dropdown">
    <div class="fi-dropdown-trigger">
        <button type="button" class="fi-force-enabled fi-ac-btn-action fi-btn fi-size-md" aria-haspopup="true" aria-expanded="false">
                            <svg class="fi-icon fi-size-md" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="M10.5 6h9.75M10.5 6a1.5 1.5 0 1 1-3 0m3 0a1.5 1.5 0 1 0-3 0M3.75 6H7.5m3 12h9.75m-9.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-3.75 0H7.5m9-6h3.75m-3.75 0a1.5 1.5 0 0 1-3 0m3 0a1.5 1.5 0 0 0-3 0m-9.75 0h9.75"></path>
</svg>                                            
                                                {{ __('Date range') }}                            
            
            
                            
                    </button>
    </div>

            
    </div>
                                                                    
                                

                                                                    
                                                                            
                                                                    
                                
                                                    </div>
                    
                    
                </div>

                
            </div>

            
            
                            <div class="fi-ta-content-ctn fi-fixed-positioning-context">
                                            
                        
                    
                                            
                        <table aria-label="orders" class="fi-ta-table">
                            

                                                            <tbody>
                                    
                                                                            
                                                                                    
                                            
                                                                                            <tr class="fi-ta-row">
                                                    
                                                    
                                                    
                                                    
                                                                                                            
                                                        <td class="fi-ta-cell fi-ta-cell-card   md:fi-hidden">
                                                            
                                                            <div class="fi-ta-col">
                                                                <div class="rp-card-cell w-full flex flex-col gap-3 p-3.5 pb-3" data-order-card="RS-1038" id="rg-neworder">
    <div class="flex items-start gap-2">
        <div class="min-w-0">
            <div class="text-base font-semibold">#RS-1038</div>
            <div class="text-xs text-gray-500 dark:text-gray-400">
                {{ \Carbon\Carbon::create(2026, 11, 6)->translatedFormat('j F, Y') }}            </div>
        </div>
        <span class="flex-1"></span>
        <span class="fi-badge fi-size-sm">
            
            
    <span class="fi-badge-label-ctn">
        <span class="fi-badge-label">
            {{ __('Draft') }}
        </span>
    </span>

    </span>
    </div>

    <div class="flex items-center gap-2.5">
        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-gray-100 text-gray-500 dark:bg-white/10 dark:text-gray-400">
            <svg class="fi-icon fi-size-md h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z"></path>
</svg>
        </span>
        <div class="min-w-0">
            <div class="truncate font-semibold">Karim</div>
            <div class="truncate text-sm text-gray-500 dark:text-gray-400">
                01733000001 · {{ trans_choice(':count item|:count items', 2, ['count' => 2]) }}
            </div>
        </div>
            </div>

    
            <div class="grid grid-cols-2 gap-3 border-t border-gray-100 pt-3 dark:border-white/10">
            <div>
                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('Sale amount') }}</div>
                <div class="font-semibold tabular-nums">{{ $m(2180) }}</div>
            </div>
            <div>
                <div class="flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                    {{ __('My profit') }}
                                    </div>
                                    <div class="font-semibold">—</div>
                            </div>
        </div>
    </div>

                                                            </div>
                                                            
                                                        </td>
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                    
                                                                                                            <td class="fi-ta-cell">
                                                            <div class="fi-ta-actions ">
                                                                                                                                    
        
        
        <a href="#" class="fi-ac-btn-action fi-btn fi-size-sm" id="rg-change">
                            <svg class="fi-icon fi-size-sm" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0 1 15.75 21H5.25A2.25 2.25 0 0 1 3 18.75V8.25A2.25 2.25 0 0 1 5.25 6H10"></path>
</svg>                                            
                                                {{ __('Change') }}                            
            
            
                    </a>

        
        
                                                                                                                                    
        
        
        <button type="button" class="fi-ac-btn-action fi-btn fi-size-sm">
                            <svg class="fi-icon fi-size-sm" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"></path>
  <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"></path>
</svg>                                                
                                                {{ __('View') }}                            
            
            
                    </button>

        
        
                                                                                                                            </div>
                                                        </td>
                                                    
                                                    
                                                                                                    </tr>
                                            
                                                                                                                                
                                            
                                                                                            <tr class="fi-ta-row">
                                                    
                                                    
                                                    
                                                    
                                                                                                            
                                                        <td class="fi-ta-cell fi-ta-cell-card   md:fi-hidden">
                                                            
                                                            <div class="fi-ta-col">
                                                                <div class="rp-card-cell w-full flex flex-col gap-3 p-3.5 pb-3" data-order-card="RS-1039">
    <div class="flex items-start gap-2">
        <div class="min-w-0">
            <div class="text-base font-semibold">#RS-1039</div>
            <div class="text-xs text-gray-500 dark:text-gray-400">
                {{ \Carbon\Carbon::create(2026, 11, 6)->translatedFormat('j F, Y') }}            </div>
        </div>
        <span class="flex-1"></span>
        <span class="fi-badge fi-size-sm">
            
            
    <span class="fi-badge-label-ctn">
        <span class="fi-badge-label">
            {{ __('Draft') }}
        </span>
    </span>

    </span>
    </div>

    <div class="flex items-center gap-2.5">
        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-gray-100 text-gray-500 dark:bg-white/10 dark:text-gray-400">
            <svg class="fi-icon fi-size-md h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z"></path>
</svg>
        </span>
        <div class="min-w-0">
            <div class="truncate font-semibold">Rahim Uddin</div>
            <div class="truncate text-sm text-gray-500 dark:text-gray-400">
                01722000009 · {{ trans_choice(':count item|:count items', 2, ['count' => 2]) }}
            </div>
        </div>
            </div>

    
            <div class="grid grid-cols-2 gap-3 border-t border-gray-100 pt-3 dark:border-white/10">
            <div>
                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('Sale amount') }}</div>
                <div class="font-semibold tabular-nums">{{ $m(2250) }}</div>
            </div>
            <div>
                <div class="flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                    {{ __('My profit') }}
                                            <span class="fi-color fi-color-warning fi-text-color-700 dark:fi-text-color-400 fi-badge fi-size-sm">
            
            
    <span class="fi-badge-label-ctn">
        <span class="fi-badge-label">
            {{ __('Pending') }}
        </span>
    </span>

    </span>
                                    </div>
                                    <div class="font-semibold tabular-nums text-success-700 dark:text-success-400">{{ $m(380) }}</div>
                            </div>
        </div>
    </div>

                                                            </div>
                                                            
                                                        </td>
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                    
                                                                                                            <td class="fi-ta-cell">
                                                            <div class="fi-ta-actions ">
                                                                                                                                    
        
        
        <a href="#" class="fi-ac-btn-action fi-btn fi-size-sm">
                            <svg class="fi-icon fi-size-sm" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="m16.862 4.487 1.687-1.688a1.875 1.875 0 1 1 2.652 2.652L10.582 16.07a4.5 4.5 0 0 1-1.897 1.13L6 18l.8-2.685a4.5 4.5 0 0 1 1.13-1.897l8.932-8.931Zm0 0L19.5 7.125M18 14v4.75A2.25 2.25 0 0 1 15.75 21H5.25A2.25 2.25 0 0 1 3 18.75V8.25A2.25 2.25 0 0 1 5.25 6H10"></path>
</svg>                                            
                                                {{ __('Change') }}                            
            
            
                    </a>

        
        
                                                                                                                                    
        
        
        <button type="button" class="fi-ac-btn-action fi-btn fi-size-sm">
                            <svg class="fi-icon fi-size-sm" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"></path>
  <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"></path>
</svg>                                                
                                                {{ __('View') }}                            
            
            
                    </button>

        
        
                                                                                                                            </div>
                                                        </td>
                                                    
                                                    
                                                                                                    </tr>
                                            
                                                                                                                                
                                            
                                                                                            <tr class="fi-ta-row">
                                                    
                                                    
                                                    
                                                    
                                                                                                            
                                                        <td class="fi-ta-cell fi-ta-cell-card   md:fi-hidden">
                                                            
                                                            <div class="fi-ta-col">
                                                                <div class="rp-card-cell w-full flex flex-col gap-3 p-3.5 pb-3" data-order-card="RS-1042">
    <div class="flex items-start gap-2">
        <div class="min-w-0">
            <div class="text-base font-semibold">#RS-1042</div>
            <div class="text-xs text-gray-500 dark:text-gray-400">
                {{ \Carbon\Carbon::create(2026, 11, 5)->translatedFormat('j F, Y') }}            </div>
        </div>
        <span class="flex-1"></span>
        <span class="fi-badge fi-size-sm">
            
            
    <span class="fi-badge-label-ctn">
        <span class="fi-badge-label">
            {{ __('Confirmed') }}
        </span>
    </span>

    </span>
    </div>

    <div class="flex items-center gap-2.5">
        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-gray-100 text-gray-500 dark:bg-white/10 dark:text-gray-400">
            <svg class="fi-icon fi-size-md h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z"></path>
</svg>
        </span>
        <div class="min-w-0">
            <div class="truncate font-semibold">{{ __('Buyer') }}</div>
            <div class="truncate text-sm text-gray-500 dark:text-gray-400">
                01800000000 · {{ trans_choice(':count item|:count items', 1, ['count' => 1]) }}
            </div>
        </div>
            </div>

    
            <div class="grid grid-cols-2 gap-3 border-t border-gray-100 pt-3 dark:border-white/10">
            <div>
                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('Sale amount') }}</div>
                <div class="font-semibold tabular-nums">{{ $m(950) }}</div>
            </div>
            <div>
                <div class="flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                    {{ __('My profit') }}
                                            <span class="fi-color fi-color-warning fi-text-color-700 dark:fi-text-color-400 fi-badge fi-size-sm">
            
            
    <span class="fi-badge-label-ctn">
        <span class="fi-badge-label">
            {{ __('Pending') }}
        </span>
    </span>

    </span>
                                    </div>
                                    <div class="font-semibold tabular-nums text-success-700 dark:text-success-400">{{ $m(0) }}</div>
                            </div>
        </div>
    </div>

                                                            </div>
                                                            
                                                        </td>
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                    
                                                                                                            <td class="fi-ta-cell">
                                                            <div class="fi-ta-actions ">
                                                                                                                                    
        
        
        <button type="button" class="fi-ac-btn-action fi-btn fi-size-sm">
                            <svg class="fi-icon fi-size-sm" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"></path>
  <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"></path>
</svg>                                                
                                                {{ __('View') }}                            
            
            
                    </button>

        
        
                                                                                                                            </div>
                                                        </td>
                                                    
                                                    
                                                                                                    </tr>
                                            
                                                                                                                                
                                            
                                                                                            <tr class="fi-ta-row">
                                                    
                                                    
                                                    
                                                    
                                                                                                            
                                                        <td class="fi-ta-cell fi-ta-cell-card   md:fi-hidden">
                                                            
                                                            <div class="fi-ta-col">
                                                                <div class="rp-card-cell w-full flex flex-col gap-3 p-3.5 pb-3" data-order-card="RS-1043">
    <div class="flex items-start gap-2">
        <div class="min-w-0">
            <div class="text-base font-semibold">#RS-1043</div>
            <div class="text-xs text-gray-500 dark:text-gray-400">
                {{ \Carbon\Carbon::create(2026, 11, 5)->translatedFormat('j F, Y') }}            </div>
        </div>
        <span class="flex-1"></span>
        <span class="fi-color fi-color-warning fi-text-color-700 dark:fi-text-color-400 fi-badge fi-size-sm">
            
            
    <span class="fi-badge-label-ctn">
        <span class="fi-badge-label">
            {{ __('Shipping') }}
        </span>
    </span>

    </span>
    </div>

    <div class="flex items-center gap-2.5">
        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-gray-100 text-gray-500 dark:bg-white/10 dark:text-gray-400">
            <svg class="fi-icon fi-size-md h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z"></path>
</svg>
        </span>
        <div class="min-w-0">
            <div class="truncate font-semibold">{{ __('Buyer') }}</div>
            <div class="truncate text-sm text-gray-500 dark:text-gray-400">
                01800000000 · {{ trans_choice(':count item|:count items', 1, ['count' => 1]) }}
            </div>
        </div>
            </div>

    
            <div class="grid grid-cols-2 gap-3 border-t border-gray-100 pt-3 dark:border-white/10">
            <div>
                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('Sale amount') }}</div>
                <div class="font-semibold tabular-nums">{{ $m(1550) }}</div>
            </div>
            <div>
                <div class="flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                    {{ __('My profit') }}
                                            <span class="fi-color fi-color-warning fi-text-color-700 dark:fi-text-color-400 fi-badge fi-size-sm">
            
            
    <span class="fi-badge-label-ctn">
        <span class="fi-badge-label">
            {{ __('Pending') }}
        </span>
    </span>

    </span>
                                    </div>
                                    <div class="font-semibold tabular-nums text-success-700 dark:text-success-400">{{ $m(250) }}</div>
                            </div>
        </div>
    </div>

                                                            </div>
                                                            
                                                        </td>
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                    
                                                                                                            <td class="fi-ta-cell">
                                                            <div class="fi-ta-actions ">
                                                                                                                                    
        
        
        <button type="button" class="fi-ac-btn-action fi-btn fi-size-sm">
                            <svg class="fi-icon fi-size-sm" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"></path>
  <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"></path>
</svg>                                                
                                                {{ __('View') }}                            
            
            
                    </button>

        
        
                                                                                                                            </div>
                                                        </td>
                                                    
                                                    
                                                                                                    </tr>
                                            
                                                                                                                                
                                            
                                                                                            <tr class="fi-ta-row">
                                                    
                                                    
                                                    
                                                    
                                                                                                            
                                                        <td class="fi-ta-cell fi-ta-cell-card   md:fi-hidden">
                                                            
                                                            <div class="fi-ta-col">
                                                                <div class="rp-card-cell w-full flex flex-col gap-3 p-3.5 pb-3" data-order-card="RS-1041">
    <div class="flex items-start gap-2">
        <div class="min-w-0">
            <div class="text-base font-semibold">#RS-1041</div>
            <div class="text-xs text-gray-500 dark:text-gray-400">
                {{ \Carbon\Carbon::create(2026, 11, 3)->translatedFormat('j F, Y') }}            </div>
        </div>
        <span class="flex-1"></span>
        <span class="fi-color fi-color-success fi-text-color-700 dark:fi-text-color-300 fi-badge fi-size-sm">
            
            
    <span class="fi-badge-label-ctn">
        <span class="fi-badge-label">
            {{ __('Completed') }}
        </span>
    </span>

    </span>
    </div>

    <div class="flex items-center gap-2.5">
        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-gray-100 text-gray-500 dark:bg-white/10 dark:text-gray-400">
            <svg class="fi-icon fi-size-md h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z"></path>
</svg>
        </span>
        <div class="min-w-0">
            <div class="truncate font-semibold">{{ __('Buyer') }}</div>
            <div class="truncate text-sm text-gray-500 dark:text-gray-400">
                01800000000 · {{ trans_choice(':count item|:count items', 1, ['count' => 1]) }}
            </div>
        </div>
            </div>

    
            <div class="grid grid-cols-2 gap-3 border-t border-gray-100 pt-3 dark:border-white/10">
            <div>
                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('Sale amount') }}</div>
                <div class="font-semibold tabular-nums">{{ $m(2300) }}</div>
            </div>
            <div>
                <div class="flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                    {{ __('My profit') }}
                                            <span class="fi-color fi-color-success fi-text-color-700 dark:fi-text-color-300 fi-badge fi-size-sm">
            
            
    <span class="fi-badge-label-ctn">
        <span class="fi-badge-label">
            {{ __('Payable') }}
        </span>
    </span>

    </span>
                                    </div>
                                    <div class="font-semibold tabular-nums text-success-700 dark:text-success-400">{{ $m(420) }}</div>
                            </div>
        </div>
    </div>

                                                            </div>
                                                            
                                                        </td>
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                    
                                                                                                            <td class="fi-ta-cell">
                                                            <div class="fi-ta-actions ">
                                                                                                                                    
        
        
        <button type="button" class="fi-ac-btn-action fi-btn fi-size-sm">
                            <svg class="fi-icon fi-size-sm" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"></path>
  <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"></path>
</svg>                                                
                                                {{ __('View') }}                            
            
            
                    </button>

        
        
                                                                                                                            </div>
                                                        </td>
                                                    
                                                    
                                                                                                    </tr>
                                            
                                                                                                                                
                                            
                                                                                            <tr class="fi-ta-row">
                                                    
                                                    
                                                    
                                                    
                                                                                                            
                                                        <td class="fi-ta-cell fi-ta-cell-card   md:fi-hidden">
                                                            
                                                            <div class="fi-ta-col">
                                                                <div class="rp-card-cell w-full flex flex-col gap-3 p-3.5 pb-3" data-order-card="RS-1040">
    <div class="flex items-start gap-2">
        <div class="min-w-0">
            <div class="text-base font-semibold">#RS-1040</div>
            <div class="text-xs text-gray-500 dark:text-gray-400">
                {{ \Carbon\Carbon::create(2026, 11, 1)->translatedFormat('j F, Y') }}            </div>
        </div>
        <span class="flex-1"></span>
        <span class="fi-color fi-color-danger fi-text-color-700 dark:fi-text-color-200 fi-badge fi-size-sm">
            
            
    <span class="fi-badge-label-ctn">
        <span class="fi-badge-label">
            {{ __('Cancelled') }}
        </span>
    </span>

    </span>
    </div>

    <div class="flex items-center gap-2.5">
        <span class="flex h-11 w-11 shrink-0 items-center justify-center rounded-xl bg-gray-100 text-gray-500 dark:bg-white/10 dark:text-gray-400">
            <svg class="fi-icon fi-size-md h-5 w-5" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="M15.75 6a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0ZM4.501 20.118a7.5 7.5 0 0 1 14.998 0A17.933 17.933 0 0 1 12 21.75c-2.676 0-5.216-.584-7.499-1.632Z"></path>
</svg>
        </span>
        <div class="min-w-0">
            <div class="truncate font-semibold">{{ __('Buyer') }}</div>
            <div class="truncate text-sm text-gray-500 dark:text-gray-400">
                01800000000 · {{ trans_choice(':count item|:count items', 1, ['count' => 1]) }}
            </div>
        </div>
            </div>

    
            <div class="grid grid-cols-2 gap-3 border-t border-gray-100 pt-3 dark:border-white/10">
            <div>
                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('Sale amount') }}</div>
                <div class="font-semibold tabular-nums">{{ $m(850) }}</div>
            </div>
            <div>
                <div class="flex items-center gap-1.5 text-xs text-gray-500 dark:text-gray-400">
                    {{ __('My profit') }}
                                            <span class="fi-color fi-color-danger fi-text-color-700 dark:fi-text-color-200 fi-badge fi-size-sm">
            
            
    <span class="fi-badge-label-ctn">
        <span class="fi-badge-label">
            {{ __('Cancelled') }}
        </span>
    </span>

    </span>
                                    </div>
                                    <div class="font-semibold tabular-nums text-success-700 dark:text-success-400">{{ $m(0) }}</div>
                            </div>
        </div>
    </div>

                                                            </div>
                                                            
                                                        </td>
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                    
                                                                                                            <td class="fi-ta-cell">
                                                            <div class="fi-ta-actions ">
                                                                                                                                    
        
        
        <button type="button" class="fi-ac-btn-action fi-btn fi-size-sm">
                            <svg class="fi-icon fi-size-sm" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="M2.036 12.322a1.012 1.012 0 0 1 0-.639C3.423 7.51 7.36 4.5 12 4.5c4.638 0 8.573 3.007 9.963 7.178.07.207.07.431 0 .639C20.577 16.49 16.64 19.5 12 19.5c-4.638 0-8.573-3.007-9.963-7.178Z"></path>
  <path stroke-linecap="round" stroke-linejoin="round" d="M15 12a3 3 0 1 1-6 0 3 3 0 0 1 6 0Z"></path>
</svg>                                                
                                                {{ __('View') }}                            
            
            
                    </button>

        
        
                                                                                                                            </div>
                                                        </td>
                                                    
                                                    
                                                                                                    </tr>
                                            
                                                                                    
                                        
                                                                                                            </tbody>
                            
                                                    </table>
                                    </div>
            
            
                            
                
            
                    </div>

            </div>

        <div style="height: 0">
            </div>

    </div>


    

                

                

                
            </div>

                    </div>

            </div>

    
    
    

    
    
    </div>
