<div class="fi-page">
    

    <div class="fi-page-header-main-ctn">
        
                    
                            <header class="fi-header zz-header-has-menu zz-header-has-pinned">
    
                    

    
            <div>        
        
        

                    <h1 class="fi-header-heading">
                {{ __('Withdrawals') }}
            </h1>
        
        

            
            </div>
    
    
    
                    

    
            <div class="fi-header-actions-ctn">
                    
        

                        <div class="fi-ac fi-align-start">
                                    
        
        
        

        
        
                            
        
        
        <button type="button" data-header-pinned="data-header-pinned" class="fi-ac-btn-action fi-btn fi-size-md  fi-color fi-color-primary fi-bg-color-400 hover:fi-bg-color-300 dark:fi-bg-color-600 dark:hover:fi-bg-color-500 fi-text-color-900 hover:fi-text-color-800 dark:fi-text-color-950 dark:hover:fi-text-color-950" id="rg-send">
                            <svg class="fi-icon fi-size-md" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="M6 12 3.269 3.125A59.769 59.769 0 0 1 21.485 12 59.768 59.768 0 0 1 3.27 20.875L5.999 12Zm0 0h7.5"></path>
</svg>                                                
                                                {{ __('Request withdrawal') }}                            
            
            
                    </button>

        
        
                        </div>
        
        <button type="button" class="rg-open" data-rg-open="withdrawals" title="{{ __('Watch a short video guide for this page') }}" aria-label="{{ __('Guide') }}">
    <svg viewBox="0 0 20 20" width="16" height="16" fill="currentColor" aria-hidden="true"><path d="M6.3 3.8a1 1 0 0 1 1.5-.86l8 5.2a1 1 0 0 1 0 1.72l-8 5.2A1 1 0 0 1 6.3 14.2V3.8Z"></path></svg>
    <span>{{ __('Guide') }}</span>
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
                

                

                

                <div class="rp-stat-grid" data-reseller-stats="">
            <div class="rp-stat is-hero">
            <div class="rp-stat-label">{{ __('Available to withdraw') }}</div>
            <div class="rp-stat-value">{{ $m(320) }}</div>
                    </div>
            <div class="rp-stat">
            <div class="rp-stat-label">{{ __('Waiting for delivery') }}</div>
            <div class="rp-stat-value">{{ $m(630) }}</div>
                    </div>
            <div class="rp-stat">
            <div class="rp-stat-label">{{ __('Withdrawal in process') }}</div>
            <div class="rp-stat-value">{{ $m(0) }}</div>
                    </div>
            <div class="rp-stat">
            <div class="rp-stat-label">{{ __('Total withdrawn') }}</div>
            <div class="rp-stat-value">{{ $m(100) }}</div>
                    </div>
    </div>

    
    <div class="rp-card-table rp-list-table fi-ta">
    

    <div class="fi-ta-ctn fi-ta-ctn-with-footer fi-ta-ctn-with-header">
        
        <div class="fi-ta-main">
            <div class="fi-ta-header-ctn">
                

                                    <div class="rp-list-head">
    <div class="rp-list-title">{{ __('Withdrawal history') }}</div>
    <div class="rp-list-count">{{ trans_choice(':count request|:count requests', 2, ['count' => 2]) }}</div>
</div>

                
                

                
                

                

                
            </div>

            
            
                            <div class="fi-ta-content-ctn fi-fixed-positioning-context">
                                            
                        
                    
                                            
                        <table aria-label="reseller payout requests" class="fi-ta-table">
                            

                                                            <tbody>
                                    
                                                                            
                                                                                    
                                            
                                                                                            <tr class="fi-ta-row">
                                                    
                                                    
                                                    
                                                    
                                                                                                            
                                                        <td class="fi-ta-cell fi-ta-cell-card   md:fi-hidden">
                                                            
                                                            <div class="fi-ta-col">
                                                                <div class="rp-card-cell w-full flex items-start gap-3 p-3.5" data-payout-card="">
    <span class="rp-method-mark" style="background-color: #f6921e" aria-hidden="true">{{ __('Ng') }}</span>
    <div class="min-w-0 flex-1">
        <div class="flex items-center gap-2">
            <span class="font-semibold tabular-nums">{{ $m(300) }}</span>
            <span class="fi-color fi-color-danger fi-text-color-700 dark:fi-text-color-200 fi-badge fi-size-sm">
            
            
    <span class="fi-badge-label-ctn">
        <span class="fi-badge-label">
            {{ __('Rejected') }}
        </span>
    </span>

    </span>
        </div>
        <div class="truncate text-sm text-gray-500 dark:text-gray-400">Nagad · 019XX-XXX678</div>
        <div class="text-sm text-gray-500 dark:text-gray-400">
            6 November, 2026  · Wrong number        </div>
    </div>
</div>

                                                            </div>
                                                            
                                                        </td>
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                                                                            
                                                        
                                                    
                                                    
                                                    
                                                                                                    </tr>
                                            
                                                                                                                                
                                            
                                                                                            <tr class="fi-ta-row">
                                                    
                                                    
                                                    
                                                    
                                                                                                            
                                                        <td class="fi-ta-cell fi-ta-cell-card   md:fi-hidden">
                                                            
                                                            <div class="fi-ta-col">
                                                                <div class="rp-card-cell w-full flex items-start gap-3 p-3.5" data-payout-card="">
    <span class="rp-method-mark" style="background-color: #e2136e" aria-hidden="true">{{ __('bK') }}</span>
    <div class="min-w-0 flex-1">
        <div class="flex items-center gap-2">
            <span class="font-semibold tabular-nums">{{ $m(100) }}</span>
            <span class="fi-color fi-color-success fi-text-color-700 dark:fi-text-color-300 fi-badge fi-size-sm">
            
            
    <span class="fi-badge-label-ctn">
        <span class="fi-badge-label">
            {{ __('Paid') }}
        </span>
    </span>

    </span>
        </div>
        <div class="truncate text-sm text-gray-500 dark:text-gray-400">bKash · 017XX-XXX678</div>
        <div class="text-sm text-gray-500 dark:text-gray-400">
            6 November, 2026 · Reference 7Q2M9X1         </div>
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

    
    
    

    
    
    </div><div data-rg-show="m" style="display:none"><div aria-modal="true" id="rg-sheet" role="dialog" data-fi-modal-id="fi-MYI5WOmNoUkZ2rHxvod6-action-0" class="fi-modal fi-absolute-positioning-context fi-modal-open">
            <div aria-hidden="true" class="fi-modal-close-overlay"></div>
    
    <div class="fi-modal-window-ctn fi-clickable">
        <form class="fi-modal-window fi-modal-window-has-close-btn fi-modal-window-has-content fi-modal-window-has-footer fi-align-start fi-width-lg">
                            <div class="fi-modal-header">
                                            
                        <button class="fi-icon-btn fi-size-md fi-modal-close-btn" title="{{ __('Close') }}" aria-label="{{ __('Close') }}" type="button">
    <svg class="fi-icon fi-size-lg" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" aria-hidden="true" data-slot="icon">
  <path stroke-linecap="round" stroke-linejoin="round" d="M6 18 18 6M6 6l12 12"></path>
</svg>

    
    </button>
                    
                                            
                        <div>
                            <h2 class="fi-modal-heading">
                                {{ __('Withdrawal request') }}
                            </h2>

                                                            <p class="fi-modal-description">
                                    {{ __('The money is sent to the account you choose.') }}
                                </p>
                                                    </div>
                                    </div>
            
                            <div class="fi-modal-content">
                            

        
        <div class="fi-grid  fi-sc  fi-sc-has-gap" style="--cols-default: repeat(1, minmax(0, 1fr));">
                                                
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
                            <div class="fi-sc-component">
                    <div class="flex items-center justify-between gap-3 rounded-2xl bg-gradient-to-b from-primary-50 to-white p-3.5 ring-1 ring-gray-950/5 dark:from-primary-500/10 dark:to-transparent dark:ring-white/10" data-withdraw-balance=""><div><div class="text-xs text-gray-500 dark:text-gray-400">{{ __('Available to withdraw') }}</div><div class="text-xl font-bold tabular-nums text-success-700 dark:text-success-400">{{ $m(320) }}</div></div><span class="rounded-full bg-gray-100 px-2.5 py-1 text-xs font-semibold text-gray-700 dark:bg-white/10 dark:text-gray-200">Minimum {{ $m(0.01) }}</span></div>                </div>
                    </div>

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
                            <div class="fi-sc-component">
                    
        <div class="fi-sc-section">
            
            
            <section class="fi-section">
                
                                    <div class="fi-section-content-ctn">
                        
        <div class="fi-section-content fi-grid  fi-sc  fi-sc-has-gap" style="--cols-default: repeat(1, minmax(0, 1fr));">
                                                
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
                            <div class="fi-sc-component">
                    
        <div data-field-wrapper="" class="fi-fo-field">
            
                            <div class="fi-fo-field-label-col">
                    
                    <div class="fi-fo-field-label-ctn">
                        
                                                    <label class="fi-fo-field-label">
                                
                                                                    <span class="fi-fo-field-label-content">
                                        {{ __('Amount') }}
                                                                            </span>
                                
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
                
        <input max="320" min="0.01" required="required" step="any" type="number" class="rp-amount-input fi-input" data-rg-fill="320" readonly="">

        
                    </div>

                            <div class="fi-input-wrp-suffix">
                    
                    
                                            <div class="fi-input-wrp-actions">
                                                            <button type="button" class="fi-ac-link-action fi-link fi-size-sm fi-color fi-color-primary fi-text-color-700 dark:fi-text-color-400">    <span class="fi-link-label">{{ __('All') }}</span></button>                                                    </div>
                                    </div>
                    </div>

                            
                    
                                    </div>
                    </div>

                        </div>
                    </div>

                                                                        
        <div class="fi-grid-col" style="--col-span-default: span 1 / span 1;">
                            <div class="fi-sc-component">
                    
        <div data-field-wrapper="" class="fi-fo-field">
            
                            <div class="fi-fo-field-label-col">
                    
                    <div class="fi-fo-field-label-ctn">
                        
                                                    <div class="fi-fo-field-label">
                                
                                                                    <span class="fi-fo-field-label-content">
                                        {{ __('Which account should get the money') }}                                    </span>
                                
                                                            </div>
                        
                                            </div>

                                    </div>
            
                            <div class="fi-fo-field-content-col">
                    
                                            
        <div role="radiogroup" class="rp-radio-cards fi-grid fi-grid-direction-col  fi-fo-radio" style="--cols-default: 1;">
                                        
                <label class="fi-fo-radio-label">
                    <input type="radio" value="1" class="fi-radio-input fi-valid" checked="" readonly="">

                    <div class="fi-fo-radio-label-text">
                        <p><span class="rp-acct">
    <span class="rp-method-mark" style="background-color: #e2136e" aria-hidden="true">{{ __('bK') }}</span>
    <span class="rp-acct-body">
        <span class="rp-acct-name">{{ __('bKash') }} <span class="fi-color fi-color-info fi-text-color-600 dark:fi-text-color-200 fi-badge fi-size-sm">
            
            
    <span class="fi-badge-label-ctn">
        <span class="fi-badge-label">
            {{ __('Default') }}
        </span>
    </span>

    </span>
</span>
        <span class="rp-acct-num">017XX-XXX678</span>
    </span>
</span>
</p>

                                            </div>
                </label>
                            
                <label class="fi-fo-radio-label">
                    <input type="radio" value="2" class="fi-radio-input fi-valid" readonly="">

                    <div class="fi-fo-radio-label-text">
                        <p><span class="rp-acct">
    <span class="rp-method-mark" style="background-color: #f6921e" aria-hidden="true">{{ __('Ng') }}</span>
    <span class="rp-acct-body">
        <span class="rp-acct-name">{{ __('Nagad') }}</span>
        <span class="rp-acct-num">019XX-XXX678</span>
    </span>
</span>
</p>

                                            </div>
                </label>
                            
                <label class="fi-fo-radio-label">
                    <input type="radio" value="new" class="fi-radio-input fi-valid" readonly="">

                    <div class="fi-fo-radio-label-text">
                        <p>{{ __('Another account') }}</p>

                                                    <p class="fi-fo-radio-label-description">
                                {{ __('Write a new number; you can save it for next time.') }}                            </p>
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

                                            </div>

        

        
    
                </div>
            
                            <div class="fi-modal-footer fi-align-start">
                                            <div class="fi-modal-footer-actions">
                                                                                                
        
        
        <button type="submit" class="fi-ac-btn-action fi-btn fi-size-md  fi-color fi-color-primary fi-bg-color-400 hover:fi-bg-color-300 dark:fi-bg-color-600 dark:hover:fi-bg-color-500 fi-text-color-900 hover:fi-text-color-800 dark:fi-text-color-950 dark:hover:fi-text-color-950">
                                                                                
                                                <span>
                        {{ __('Request withdrawal') }}                    </span>
                            
                            
            
            
                    </button>

        
        
                                                                    
        
        
        <button type="button" class="fi-ac-btn-action fi-btn fi-size-md">
                                                                        
                                                {{ __('Cancel') }}                            
            
            
                    </button>

        
        
                                                                                    </div>
                                    </div>
                    </form>
    </div>
</div></div>
