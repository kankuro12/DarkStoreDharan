<x-filament-panels::page>
    @if (\App\Support\CityScope::managedOnly())
        <div class="text-sm text-gray-600 dark:text-gray-400">
            Managing weight slabs for <strong>{{ \App\Support\CityScope::managedCityName() }}</strong>. Charging mode and default product weight are read-only and controlled by Super Admin.
        </div>
    @else
        @if ($this->missingSystemSlabs)
            <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-200">
                Weight-based mode is on but there are no <strong>system default</strong> slabs. Cities without their own slabs are charged their city default delivery fee until you add some.
            </div>
        @endif

        <div class="text-sm text-gray-600 dark:text-gray-400">
            Cities with their own slabs:
            @if ($this->citiesWithOwnSlabs->isEmpty())
                <span class="font-medium">none, so every city uses the system default slabs.</span>
            @else
                <span class="font-medium">{{ $this->citiesWithOwnSlabs->join(', ') }}</span>
            @endif
        </div>
    @endif

    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}

        <div>
            <x-filament::button type="submit">Save delivery charges</x-filament::button>
        </div>
    </form>
</x-filament-panels::page>
