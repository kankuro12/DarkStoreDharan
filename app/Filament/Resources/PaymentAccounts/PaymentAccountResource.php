<?php

namespace App\Filament\Resources\PaymentAccounts;

use App\Filament\Resources\PaymentAccounts\Pages\ManagePaymentAccounts;
use App\Models\PaymentAccount;
use App\Support\CityScope;
use BackedEnum;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Columns\ToggleColumn;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

/**
 * QR codes and bank accounts shown to customers after ordering in post-payment mode.
 * Super admin only. An account with no cities selected is shown in every city.
 */
class PaymentAccountResource extends Resource
{
    protected static ?string $model = PaymentAccount::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedQrCode;

    protected static ?string $navigationLabel = 'Payment QRs & banks';

    protected static ?string $modelLabel = 'payment QR / bank account';

    protected static ?int $navigationSort = 91;

    public static function canViewAny(): bool
    {
        $user = auth()->user();

        return (bool) ($user?->isSuperAdmin() || $user?->isCityAdmin());
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canViewAny();
    }

    public static function getEloquentQuery(): Builder
    {
        return parent::getEloquentQuery()
            ->when(
                CityScope::managedCityId(),
                fn (Builder $query, int $cityId) => $query->whereHas('cities', fn (Builder $cities) => $cities->whereKey($cityId))
            );
    }

    public static function canEdit(Model $record): bool
    {
        if (! $record instanceof PaymentAccount) {
            return false;
        }

        $cityId = CityScope::managedCityId();

        if ($cityId === null) {
            return (bool) auth()->user()?->isSuperAdmin();
        }

        return $record->cities()->whereKey($cityId)->exists()
            && ! $record->cities()->whereKeyNot($cityId)->exists();
    }

    public static function canDelete(Model $record): bool
    {
        return static::canEdit($record);
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make()->columnSpanFull()->columns(2)->schema([
                Select::make('type')
                    ->options([PaymentAccount::TYPE_QR => 'QR code', PaymentAccount::TYPE_BANK => 'Bank account'])
                    ->default(PaymentAccount::TYPE_QR)
                    ->required()
                    ->live(),
                TextInput::make('title')
                    ->label('Title shown to customers')
                    ->placeholder('e.g. Fonepay QR, NIC Asia Bank')
                    ->required()
                    ->maxLength(120),
                Select::make('cities')
                    ->relationship('cities', 'name')
                    ->multiple()
                    ->preload()
                    ->visible(fn (): bool => (bool) auth()->user()?->isSuperAdmin())
                    ->helperText('Leave empty to show this account in every city.')
                    ->columnSpanFull(),
                FileUpload::make('qr_image')
                    ->label('QR image')
                    ->image()
                    ->disk('public')
                    ->directory('payment-qrs')
                    ->maxSize(2048)
                    ->required(fn (Get $get) => $get('type') === PaymentAccount::TYPE_QR)
                    ->columnSpanFull(),
                TextInput::make('bank_name')->maxLength(120)
                    ->required(fn (Get $get) => $get('type') === PaymentAccount::TYPE_BANK),
                TextInput::make('account_name')->maxLength(120)
                    ->required(fn (Get $get) => $get('type') === PaymentAccount::TYPE_BANK),
                TextInput::make('account_number')->maxLength(60)
                    ->required(fn (Get $get) => $get('type') === PaymentAccount::TYPE_BANK),
                TextInput::make('branch')->maxLength(120),
                Textarea::make('instructions')
                    ->label('Extra note for customers (optional)')
                    ->rows(2)
                    ->maxLength(500)
                    ->columnSpanFull(),
                TextInput::make('sort_order')->numeric()->integer()->default(0),
                Toggle::make('is_active')->label('Shown to customers')->default(true),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('sort_order')
            ->columns([
                ImageColumn::make('qr_image')->disk('public')->label('QR')->square(),
                TextColumn::make('title')->searchable(),
                TextColumn::make('type')->badge()->formatStateUsing(fn (string $state) => $state === PaymentAccount::TYPE_QR ? 'QR' : 'Bank'),
                TextColumn::make('account_number')->label('Account no.')->toggleable(),
                TextColumn::make('cities.name')->label('Cities')->badge()->placeholder('All cities'),
                ToggleColumn::make('is_active')
                    ->label('Active')
                    ->disabled(fn (PaymentAccount $record): bool => ! static::canEdit($record)),
            ])
            ->recordActions([
                EditAction::make()->visible(fn (PaymentAccount $record): bool => static::canEdit($record)),
                DeleteAction::make()->visible(fn (PaymentAccount $record): bool => static::canDelete($record)),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManagePaymentAccounts::route('/'),
        ];
    }
}
