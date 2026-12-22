<?php

namespace App\Filament\Resources\PaymentAccounts\Pages;

use App\Filament\Pages\PaymentSettings;
use App\Filament\Resources\PaymentAccounts\PaymentAccountResource;
use App\Models\PaymentAccount;
use App\Support\CityScope;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Resources\Pages\ManageRecords;

class ManagePaymentAccounts extends ManageRecords
{
    protected static string $resource = PaymentAccountResource::class;

    protected function getHeaderActions(): array
    {
        return [
            Action::make('paymentMode')
                ->label('Payment mode')
                ->color('gray')
                ->url(PaymentSettings::getUrl())
                ->visible(fn (): bool => (bool) auth()->user()?->isSuperAdmin()),
            CreateAction::make()
                ->after(function (PaymentAccount $record): void {
                    if ($cityId = CityScope::managedCityId()) {
                        $record->cities()->sync([$cityId]);
                    }
                }),
        ];
    }
}
