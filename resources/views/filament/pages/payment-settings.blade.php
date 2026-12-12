<x-filament-panels::page>
    @if ($this->missingAccounts)
        <div class="rounded-xl border border-amber-300 bg-amber-50 p-4 text-sm text-amber-900 dark:border-amber-500/40 dark:bg-amber-500/10 dark:text-amber-200">
            Post-payment is on but no active QR codes or bank accounts exist, so customers won't see where to pay.
            <a href="{{ $this->accountsUrl }}" class="font-semibold underline">Add payment QRs &amp; banks</a>.
        </div>
    @endif

    <form wire:submit="save" class="space-y-6">
        {{ $this->form }}

        <div class="flex items-center gap-4">
            <x-filament::button type="submit">Save payment mode</x-filament::button>
            <a href="{{ $this->accountsUrl }}" class="text-sm font-medium text-primary-600 hover:underline">Manage QR codes &amp; bank accounts</a>
        </div>
    </form>
</x-filament-panels::page>
