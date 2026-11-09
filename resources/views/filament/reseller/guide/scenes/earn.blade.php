<div class="fi-page">
    

    <div class="fi-page-header-main-ctn">
        
                    
                            <header class="fi-header">
    
                    

    
            <div>        
        
        

                    <h1 class="fi-header-heading">
                {{ __('Earnings') }}
            </h1>
        
        

            
            </div>
    
    
    
                    

    
            <div class="fi-header-actions-ctn">
                    
        

                        <div class="fi-ac fi-align-start">
                                    
        
        
        <a href="#" data-header-pinned="data-header-pinned" class="fi-ac-btn-action fi-btn fi-size-md  fi-color fi-color-primary fi-bg-color-400 hover:fi-bg-color-300 dark:fi-bg-color-600 dark:hover:fi-bg-color-500 fi-text-color-900 hover:fi-text-color-800 dark:fi-text-color-950 dark:hover:fi-text-color-950">
                            <svg class="fi-icon fi-size-md" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="M2.25 18.75a60.07 60.07 0 0 1 15.797 2.101c.727.198 1.453-.342 1.453-1.096V18.75M3.75 4.5v.75A.75.75 0 0 1 3 6h-.75m0 0v-.375c0-.621.504-1.125 1.125-1.125H20.25M2.25 6v9m18-10.5v.75c0 .414.336.75.75.75h.75m-1.5-1.5h.375c.621 0 1.125.504 1.125 1.125v9.75c0 .621-.504 1.125-1.125 1.125h-.375m1.5-1.5H21a.75.75 0 0 0-.75.75v.75m0 0H3.75m0 0h-.375a1.125 1.125 0 0 1-1.125-1.125V15m1.5 1.5v-.75A.75.75 0 0 0 3 15h-.75M15 10.5a3 3 0 1 1-6 0 3 3 0 0 1 6 0Zm3 0h.008v.008H18V10.5Zm-12 0h.008v.008H6V10.5Z"></path>
</svg>                                            
                                                {{ __('Withdraw') }}                            
            
            
                    </a>

        
        
                        </div>
        
        <button type="button" class="rg-open" data-rg-open="earnings" title="{{ __('Watch a short video guide for this page') }}" aria-label="{{ __('Guide') }}">
    <svg viewBox="0 0 20 20" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="M6.3 3.8a1 1 0 0 1 1.5-.86l8 5.2a1 1 0 0 1 0 1.72l-8 5.2A1 1 0 0 1 6.3 14.2V3.8Z"></path></svg>
    <span>{{ __('Guide') }}</span>
</button>

    
            
        </div>
    
    </header>
                    
        <div class="fi-page-main">
            
            <div class="fi-page-content">
                

                

                

                <div class="rp-stat-grid" data-reseller-stats="">
            <div class="rp-stat is-hero" id="rg-payable">
            <div class="rp-stat-label">{{ __('Payable') }}</div>
            <div class="rp-stat-value text-success-700 dark:text-success-400">{{ $m(320) }}</div>
                            <div class="rp-stat-note">{{ __('Available to withdraw') }}</div>
                    </div>
            <div class="rp-stat">
            <div class="rp-stat-label">{{ __('Waiting for delivery') }}</div>
            <div class="rp-stat-value">{{ $m(630) }}</div>
                            <div class="rp-stat-note">{{ trans_choice(':count order|:count orders', 3, ['count' => 3]) }}</div>
                    </div>
            <div class="rp-stat">
            <div class="rp-stat-label">{{ __('Withdrawal in process') }}</div>
            <div class="rp-stat-value">{{ $m(0) }}</div>
                            <div class="rp-stat-note">{{ trans_choice(':count request|:count requests', 0, ['count' => 0]) }}</div>
                    </div>
            <div class="rp-stat">
            <div class="rp-stat-label">{{ __('Total withdrawn') }}</div>
            <div class="rp-stat-value">{{ $m(100) }}</div>
                            <div class="rp-stat-note">{{ __('So far') }}</div>
                    </div>
    </div>

            <section class="fi-section fi-section-has-header fi-collapsible rp-months">
            <header class="fi-section-header">
            

                            <div class="fi-section-header-text-ctn">
                                            <h2 class="fi-section-header-heading">
                            {{ __('Monthly totals') }}
                        </h2>
                    
                                            <p class="fi-section-header-description">
                            {{ __('How much you earned each month') }}
                        </p>
                                    </div>
            
            
                            
                <button class="fi-icon-btn fi-size-md fi-section-collapse-btn" title="Collapse section" aria-label="Collapse section" type="button" aria-expanded="true">
    <svg class="fi-icon fi-size-md" xmlns="http://www.w3.org/2000/svg" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true" data-slot="icon">
  <path fill-rule="evenodd" d="M9.47 6.47a.75.75 0 0 1 1.06 0l4.25 4.25a.75.75 0 1 1-1.06 1.06L10 8.06l-3.72 3.72a.75.75 0 0 1-1.06-1.06l4.25-4.25Z" clip-rule="evenodd"></path>
</svg>

    
    </button>
                    </header>
    
            <div class="fi-section-content-ctn">
                            <div class="fi-section-content">
                    <table class="rp-months-table">
                <thead>
                    <tr>
                        <th>{{ __('Month') }}</th>
                        <th>{{ __('Orders') }}</th>
                        <th>{{ __('Pending') }}</th>
                        <th>{{ __('Payable') }}</th>
                    </tr>
                </thead>
                <tbody>
                                            <tr>
                            <td class="font-semibold">{{ \Carbon\Carbon::create(2026, 11, 1)->translatedFormat('F') }}</td>
                            <td class="tabular-nums">4</td>
                            <td class="tabular-nums">{{ $m(630) }}</td>
                            <td class="font-semibold tabular-nums text-success-700 dark:text-success-400">{{ $m(420) }}</td>
                        </tr>
                                    </tbody>
            </table>
                </div>
            
                    </div>
    </section>
    
    <div class="rp-card-table rp-no-phone-search fi-ta">
    

    <div class="fi-ta-ctn fi-ta-ctn-with-footer fi-ta-ctn-with-header">
        
        <div class="fi-ta-main">
            <div class="fi-ta-header-ctn">
                

                                    <div class="rp-chips" role="tablist" aria-label="{{ __('Status') }}" data-earning-status-chips="">
            <button type="button" role="tab" aria-selected="true" data-status-chip="all" class="rp-chip">{{ __('All') }} <b>5</b></button>
            <button type="button" role="tab" aria-selected="false" data-status-chip="pending" class="rp-chip">{{ __('Pending') }} <b>3</b></button>
            <button type="button" role="tab" aria-selected="false" data-status-chip="payable" class="rp-chip">{{ __('Payable') }} <b>1</b></button>
            <button type="button" role="tab" aria-selected="false" data-status-chip="cancelled" class="rp-chip">{{ __('Cancelled') }} <b>1</b></button>
    </div>

                
                

                
                

                <div class="fi-ta-header-toolbar">
                    

                    

                                            <div>
                            

                                                            
                                
                            
                            

                                                                                                                                        <div class="fi-dropdown fi-ta-filters-dropdown">
    <div class="fi-dropdown-trigger">
        <button type="button" class="fi-force-enabled fi-ac-btn-action fi-btn fi-size-md" aria-haspopup="true" aria-expanded="false">
                            <svg class="fi-icon fi-size-md" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="M6.75 3v2.25M17.25 3v2.25M3 18.75V7.5a2.25 2.25 0 0 1 2.25-2.25h13.5A2.25 2.25 0 0 1 21 7.5v11.25m-18 0A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75m-18 0v-7.5A2.25 2.25 0 0 1 5.25 9h13.5A2.25 2.25 0 0 1 21 11.25v7.5m-9-6h.008v.008H12v-.008ZM12 15h.008v.008H12V15Zm0 2.25h.008v.008H12v-.008ZM9.75 15h.008v.008H9.75V15Zm0 2.25h.008v.008H9.75v-.008ZM7.5 15h.008v.008H7.5V15Zm0 2.25h.008v.008H7.5v-.008Zm6.75-4.5h.008v.008h-.008v-.008Zm0 2.25h.008v.008h-.008V15Zm0 2.25h.008v.008h-.008v-.008Zm2.25-4.5h.008v.008H16.5v-.008Zm0 2.25h.008v.008H16.5V15Z"></path>
</svg>                                            
                                                {{ __('Date range') }}                            
            
            
                            
                    </button>
    </div>

            
    </div>
                                                                    
                                

                                                                    
                                                                            
                                                                    
                                
                                                    </div>
                    
                    
                </div>

                
            </div>

            
            
                            <div class="fi-ta-content-ctn fi-fixed-positioning-context">
                                            
                        
                    
                                            
                        <table aria-label="reseller commissions" class="fi-ta-table">
                            

                                                            <tbody>
                                    
                                                                            
                                                                                    
                                            
                                                                                            <tr class="fi-ta-row">
                                                    
                                                    
                                                    
                                                    
                                                                                                            
                                                        <td class="fi-ta-cell fi-ta-cell-card   md:fi-hidden">
                                                            
                                                            <div class="fi-ta-col">
                                                                <div class="rp-card-cell w-full flex flex-col gap-3 p-3.5" data-commission-card="">
    <div class="flex items-start gap-2">
        <div class="min-w-0">
            <div class="font-semibold">#RS-1039</div>
            <div class="text-xs text-gray-500 dark:text-gray-400">{{ \Carbon\Carbon::create(2026, 11, 6)->translatedFormat('j F, Y') }}</div>
        </div>
        <span class="flex-1"></span>
        <span class="fi-color fi-color-warning fi-text-color-700 dark:fi-text-color-400 fi-badge fi-size-sm">
            
            
    <span class="fi-badge-label-ctn">
        <span class="fi-badge-label">
            {{ __('Pending') }}
        </span>
    </span>

    </span>
    </div>

            <div class="grid grid-cols-3 gap-2 text-sm">
            <div>
                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('Sale amount') }}</div>
                <div class="font-semibold tabular-nums">{{ $m(2180) }}</div>
            </div>
            <div>
                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('Your cost') }}</div>
                <div class="font-semibold tabular-nums">{{ $m(1800) }}</div>
            </div>
            <div>
                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('My profit') }}</div>
                <div class="font-semibold tabular-nums text-success-700 dark:text-success-400">{{ $m(380) }}</div>
            </div>
        </div>
        <div class="text-xs text-gray-500 dark:text-gray-400">
                            {{ __('Payable once the order is delivered') }}
                    </div>
    </div>

                                                            </div>
                                                            
                                                        </td>
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                    
                                                    
                                                    
                                                                                                    </tr>
                                            
                                                                                                                                
                                            
                                                                                            <tr class="fi-ta-row">
                                                    
                                                    
                                                    
                                                    
                                                                                                            
                                                        <td class="fi-ta-cell fi-ta-cell-card   md:fi-hidden">
                                                            
                                                            <div class="fi-ta-col">
                                                                <div class="rp-card-cell w-full flex flex-col gap-3 p-3.5" data-commission-card="">
    <div class="flex items-start gap-2">
        <div class="min-w-0">
            <div class="font-semibold">#RS-1040</div>
            <div class="text-xs text-gray-500 dark:text-gray-400">{{ \Carbon\Carbon::create(2026, 11, 6)->translatedFormat('j F, Y') }}</div>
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

            {{-- info-tip:keep (status of the order in a guide mock-up) --}}
            <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('The order was cancelled, so no profit was added.') }}</div>
    </div>

                                                            </div>
                                                            
                                                        </td>
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                    
                                                    
                                                    
                                                                                                    </tr>
                                            
                                                                                                                                
                                            
                                                                                            <tr class="fi-ta-row">
                                                    
                                                    
                                                    
                                                    
                                                                                                            
                                                        <td class="fi-ta-cell fi-ta-cell-card   md:fi-hidden">
                                                            
                                                            <div class="fi-ta-col">
                                                                <div class="rp-card-cell w-full flex flex-col gap-3 p-3.5" data-commission-card="">
    <div class="flex items-start gap-2">
        <div class="min-w-0">
            <div class="font-semibold">#RS-1041</div>
            <div class="text-xs text-gray-500 dark:text-gray-400">{{ \Carbon\Carbon::create(2026, 11, 6)->translatedFormat('j F, Y') }}</div>
        </div>
        <span class="flex-1"></span>
        <span class="fi-color fi-color-success fi-text-color-700 dark:fi-text-color-300 fi-badge fi-size-sm">
            
            
    <span class="fi-badge-label-ctn">
        <span class="fi-badge-label">
            {{ __('Payable') }}
        </span>
    </span>

    </span>
    </div>

            <div class="grid grid-cols-3 gap-2 text-sm">
            <div>
                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('Sale amount') }}</div>
                <div class="font-semibold tabular-nums">{{ $m(2300) }}</div>
            </div>
            <div>
                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('Your cost') }}</div>
                <div class="font-semibold tabular-nums">{{ $m(100) }}</div>
            </div>
            <div>
                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('My profit') }}</div>
                <div class="font-semibold tabular-nums text-success-700 dark:text-success-400">{{ $m(420) }}</div>
            </div>
        </div>
        <div class="text-xs text-gray-500 dark:text-gray-400">
                            {{ __('Became payable on :date', ['date' => \Carbon\Carbon::create(2026, 11, 3)->translatedFormat('j F, Y')]) }}
                    </div>
    </div>

                                                            </div>
                                                            
                                                        </td>
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                    
                                                    
                                                    
                                                                                                    </tr>
                                            
                                                                                                                                
                                            
                                                                                            <tr class="fi-ta-row">
                                                    
                                                    
                                                    
                                                    
                                                                                                            
                                                        <td class="fi-ta-cell fi-ta-cell-card   md:fi-hidden">
                                                            
                                                            <div class="fi-ta-col">
                                                                <div class="rp-card-cell w-full flex flex-col gap-3 p-3.5" data-commission-card="">
    <div class="flex items-start gap-2">
        <div class="min-w-0">
            <div class="font-semibold">#RS-1042</div>
            <div class="text-xs text-gray-500 dark:text-gray-400">{{ \Carbon\Carbon::create(2026, 11, 6)->translatedFormat('j F, Y') }}</div>
        </div>
        <span class="flex-1"></span>
        <span class="fi-color fi-color-warning fi-text-color-700 dark:fi-text-color-400 fi-badge fi-size-sm">
            
            
    <span class="fi-badge-label-ctn">
        <span class="fi-badge-label">
            {{ __('Pending') }}
        </span>
    </span>

    </span>
    </div>

            <div class="grid grid-cols-3 gap-2 text-sm">
            <div>
                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('Sale amount') }}</div>
                <div class="font-semibold tabular-nums">{{ $m(950) }}</div>
            </div>
            <div>
                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('Your cost') }}</div>
                <div class="font-semibold tabular-nums">{{ $m(100) }}</div>
            </div>
            <div>
                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('My profit') }}</div>
                <div class="font-semibold tabular-nums text-success-700 dark:text-success-400">{{ $m(0) }}</div>
            </div>
        </div>
        <div class="text-xs text-gray-500 dark:text-gray-400">
                            {{ __('Payable once the order is delivered') }}
                    </div>
    </div>

                                                            </div>
                                                            
                                                        </td>
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                    
                                                    
                                                    
                                                                                                    </tr>
                                            
                                                                                                                                
                                            
                                                                                            <tr class="fi-ta-row">
                                                    
                                                    
                                                    
                                                    
                                                                                                            
                                                        <td class="fi-ta-cell fi-ta-cell-card   md:fi-hidden">
                                                            
                                                            <div class="fi-ta-col">
                                                                <div class="rp-card-cell w-full flex flex-col gap-3 p-3.5" data-commission-card="">
    <div class="flex items-start gap-2">
        <div class="min-w-0">
            <div class="font-semibold">#RS-1043</div>
            <div class="text-xs text-gray-500 dark:text-gray-400">{{ \Carbon\Carbon::create(2026, 11, 6)->translatedFormat('j F, Y') }}</div>
        </div>
        <span class="flex-1"></span>
        <span class="fi-color fi-color-warning fi-text-color-700 dark:fi-text-color-400 fi-badge fi-size-sm">
            
            
    <span class="fi-badge-label-ctn">
        <span class="fi-badge-label">
            {{ __('Pending') }}
        </span>
    </span>

    </span>
    </div>

            <div class="grid grid-cols-3 gap-2 text-sm">
            <div>
                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('Sale amount') }}</div>
                <div class="font-semibold tabular-nums">{{ $m(1550) }}</div>
            </div>
            <div>
                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('Your cost') }}</div>
                <div class="font-semibold tabular-nums">{{ $m(100) }}</div>
            </div>
            <div>
                <div class="text-xs text-gray-500 dark:text-gray-400">{{ __('My profit') }}</div>
                <div class="font-semibold tabular-nums text-success-700 dark:text-success-400">{{ $m(250) }}</div>
            </div>
        </div>
        <div class="text-xs text-gray-500 dark:text-gray-400">
                            {{ __('Payable once the order is delivered') }}
                    </div>
    </div>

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
