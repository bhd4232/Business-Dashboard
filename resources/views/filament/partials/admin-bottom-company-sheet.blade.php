{{-- The company sheet of the admin bottom bar, for the ERP bar and ZamZam Mail's (admin-bottom-navigation.blade.php). The bar's Alpine state (companyOpen, companyQuery, matchesCompany(), closeAll()) lives on its root. --}}
@if ($company)
    <div
        class="zz-bottom-sheet zz-company-sheet"
        x-cloak
        x-show="companyOpen"
        x-trap="companyOpen"
        x-transition:enter="zz-sheet-enter"
        x-transition:enter-start="zz-sheet-enter-start"
        x-transition:leave="zz-sheet-leave"
        x-transition:leave-end="zz-sheet-leave-end"
        role="dialog"
        aria-modal="true"
        aria-labelledby="zz-company-sheet-title"
    >
        <div class="zz-sheet-grab" aria-hidden="true"></div>

        <div class="zz-sheet-head">
            <h2 id="zz-company-sheet-title">{{ __('Switch company') }}</h2>
            <button type="button" class="zz-sheet-close" x-on:click="closeAll()" aria-label="{{ __('Close') }}">
                <x-filament::icon icon="heroicon-o-x-mark" class="h-5 w-5" />
            </button>
        </div>

        <label class="zz-sheet-search">
            <x-filament::icon icon="heroicon-o-magnifying-glass" class="h-4 w-4" />
            <input type="search" x-model="companyQuery" placeholder="{{ __('Search companies') }}" autocomplete="off">
        </label>

        <div class="zz-company-list">
            @if ($company['isSuperAdmin'])
                <form method="POST" action="{{ route('admin.company.switch') }}">
                    @csrf
                    <input type="hidden" name="company_id" value="all">
                    <button
                        type="submit"
                        @class(['zz-company-row', 'is-current' => $selectedIsAll])
                        data-search="all companies"
                        x-show="matchesCompany($el.dataset.search)"
                    >
                        @include('filament.partials.company-avatar', ['all' => true])
                        <span class="zz-company-row-copy">
                            <b>{{ __('All Companies') }}</b>
                        </span>
                        @if ($selectedIsAll)
                            <span class="zz-company-current">{{ __('Current') }}</span>
                            <x-filament::icon icon="heroicon-o-check" class="h-4 w-4" />
                        @endif
                    </button>
                </form>
            @endif

            @foreach ($companyOptions as $option)
                <form method="POST" action="{{ route('admin.company.switch') }}">
                    @csrf
                    <input type="hidden" name="company_id" value="{{ $option['id'] }}">
                    <button
                        type="submit"
                        @class(['zz-company-row', 'is-current' => $company['selected'] === $option['id']])
                        data-search="{{ mb_strtolower($option['name']) }}"
                        x-show="matchesCompany($el.dataset.search)"
                    >
                        @include('filament.partials.company-avatar', [
                            'favicon' => $option['favicon'],
                            'initial' => $option['initial'],
                        ])
                        <span class="zz-company-row-copy">
                            <b>{{ $option['name'] }}</b>
                        </span>
                        @if ($company['selected'] === $option['id'])
                            <span class="zz-company-current">{{ __('Current') }}</span>
                            <x-filament::icon icon="heroicon-o-check" class="h-4 w-4" />
                        @endif
                    </button>
                </form>
            @endforeach
        </div>
    </div>
@endif
