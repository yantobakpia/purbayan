<x-filament-panels::page class="fi-dashboard-page">
    @if (count($this->getVisibleWidgets()))
        <x-filament-widgets::widgets
            :columns="$this->getColumns()"
            :data="$this->getWidgetData()"
            :widgets="$this->getVisibleWidgets()"
        />
    @else
        <x-filament::section>
            <div class="text-sm text-gray-500 dark:text-gray-400">
                Belum ada widget yang tersedia untuk role Anda.
            </div>
        </x-filament::section>
    @endif
</x-filament-panels::page>
