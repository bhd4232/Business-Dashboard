{{-- One root element: GuardsWidgetRendering replaces the whole widget when it fails. --}}
<x-filament-widgets::widget>
    <div class="zz-product-report space-y-6">
        {{ $this->reportSchema }}
    </div>

    <x-filament-actions::modals />
</x-filament-widgets::widget>
