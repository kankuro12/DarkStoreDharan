<?php

namespace App\Filament\Pages;

use App\Filament\Resources\PaymentAccounts\PaymentAccountResource;
use App\Models\AuditLog;
use App\Models\PaymentAccount;
use App\Models\Setting;
use App\Services\Payment\PaymentModeService;
use BackedEnum;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;

/** Super-admin switch between prepayment (current checkout) and post-payment (QR / bank after ordering). */
class PaymentSettings extends Page
{
    protected string $view = 'filament.pages.payment-settings';

    protected static ?string $navigationLabel = 'Payment Mode';

    protected static ?string $title = 'Payment Mode';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBanknotes;

    protected static ?int $navigationSort = 91;

    /** @var array<string, mixed> */
    public ?array $data = [];

    public static function canAccess(): bool
    {
        return (bool) auth()->user()?->isSuperAdmin();
    }

    public function mount(): void
    {
        $service = app(PaymentModeService::class);
        $this->form->fill(['mode' => $service->mode(), 'hold_hours' => $service->holdHours()]);
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Section::make('How customers pay')
                    ->description('Applies to every city, on the website and the mobile app. Orders already placed are not changed.')
                    ->schema([
                        Radio::make('mode')
                            ->label('Payment mode')
                            ->options([
                                PaymentModeService::PREPAYMENT => 'Prepayment: the current checkout. The customer pays by cash on delivery or another payment channel when ordering.',
                                PaymentModeService::POSTPAYMENT => 'Post-payment: the order is placed first, then the customer is shown your QR codes / bank details and pays manually with the order number in the remarks. The order waits, with its stock held, until staff check the bank statement and mark it paid; only then does it go to the warehouse.',
                            ])
                            ->live()
                            ->required(),
                        TextInput::make('hold_hours')
                            ->label('Hold stock for unpaid post-payment orders (hours)')
                            ->helperText('After this, the stock goes back on sale. The order stays open: if it is marked paid later, its stock is held again if still available.')
                            ->numeric()
                            ->integer()
                            ->minValue(1)
                            ->maxValue(720)
                            ->required()
                            ->visible(fn ($get) => $get('mode') === PaymentModeService::POSTPAYMENT),
                    ]),
            ]);
    }

    public function save(): void
    {
        $state = $this->form->getState();
        $mode = $state['mode'];
        $before = app(PaymentModeService::class)->mode();

        $setting = Setting::updateOrCreate(
            ['key' => PaymentModeService::SETTING],
            ['value' => $mode, 'type' => 'text', 'group' => 'payment'],
        );

        if (isset($state['hold_hours'])) {
            Setting::updateOrCreate(
                ['key' => PaymentModeService::HOLD_SETTING],
                ['value' => (string) (int) $state['hold_hours'], 'type' => 'number', 'group' => 'payment'],
            );
        }

        AuditLog::record('payment_mode_updated', $setting, ['mode' => $before], ['mode' => $mode], 'Payment mode changed');

        Notification::make()->title('Payment mode saved')->success()->send();
    }

    public function getAccountsUrlProperty(): string
    {
        return PaymentAccountResource::getUrl();
    }

    public function getMissingAccountsProperty(): bool
    {
        return app(PaymentModeService::class)->isPostpayment()
            && ! PaymentAccount::where('is_active', true)->exists();
    }
}
