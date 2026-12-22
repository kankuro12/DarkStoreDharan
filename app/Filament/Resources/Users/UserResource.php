<?php

namespace App\Filament\Resources\Users;

use App\Enums\UserRole;
use App\Filament\Resources\Users\Pages\ManageUsers;
use App\Filament\Shared\AuditedUpdate;
use App\Models\AuditLog;
use App\Models\User;
use App\Models\Warehouse;
use App\Support\CityScope;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Notifications\Notification;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Filters\TernaryFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Staff & City Admin management.
 *
 * SuperAdmins manage City Admins and all lower staff roles (existing SuperAdmin rows
 * remain read-only; SuperAdmin creation/promotion stays CLI-only via `admin:manage`).
 * City Admins manage lower staff roles bound to their own city only.
 */
class UserResource extends Resource
{
    protected static ?string $model = User::class;

    protected static ?string $navigationLabel = 'Admins & Staff';

    protected static ?string $modelLabel = 'staff account';

    protected static ?string $pluralModelLabel = 'admins & staff';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedUsers;

    protected static ?int $navigationSort = 89;

    protected static ?string $recordTitleAttribute = 'name';

    public static function canViewAny(): bool
    {
        return Gate::allows('manage-staff');
    }

    public static function shouldRegisterNavigation(): bool
    {
        return static::canViewAny();
    }

    public static function getGloballySearchableAttributes(): array
    {
        return static::canViewAny() ? ['name', 'email', 'phone'] : [];
    }

    public static function getEloquentQuery(): Builder
    {
        $query = parent::getEloquentQuery()
            ->with(['city', 'warehouse'])
            ->where('role', '!=', UserRole::Customer);

        if (CityScope::isCityAdmin()) {
            $cityId = (int) auth()->user()->city_id;

            $query->whereNotIn('role', [UserRole::SuperAdmin, UserRole::Admin])
                ->where(fn (Builder $q) => $q
                    ->where('city_id', $cityId)
                    ->orWhere(fn (Builder $sub) => $sub
                        ->whereNull('city_id')
                        ->whereHas('warehouse.cities', fn (Builder $cities) => $cities->whereKey($cityId))));
        }

        return $query;
    }

    public static function canCreate(): bool
    {
        return Gate::allows('manage-staff');
    }

    public static function canEdit(Model $record): bool
    {
        if (! $record instanceof User || $record->isSuperAdmin() || $record->role === UserRole::Customer) {
            return false;
        }

        $actor = auth()->user();

        if (! $actor instanceof User) {
            return false;
        }

        if ($actor->isSuperAdmin()) {
            return true;
        }

        if ($actor->isCityAdmin()) {
            return ! $record->isAdmin()
                && $record->id !== $actor->id
                && static::belongsToCity($record, (int) $actor->city_id);
        }

        return false;
    }

    public static function canDelete(Model $record): bool
    {
        return static::canEdit($record) && $record->id !== auth()->id();
    }

    /**
     * @return array<string, string>
     */
    public static function allowedRoleOptions(): array
    {
        $actor = auth()->user();

        if (! $actor instanceof User) {
            return [];
        }

        $roles = $actor->isSuperAdmin()
            ? array_merge([UserRole::Admin], UserRole::lowerStaffCases())
            : ($actor->isCityAdmin() ? UserRole::lowerStaffCases() : []);

        return collect($roles)
            ->mapWithKeys(fn (UserRole $role): array => [$role->value => $role->label()])
            ->all();
    }

    public static function belongsToCity(User $user, int $cityId): bool
    {
        if ($user->city_id !== null) {
            return (int) $user->city_id === $cityId;
        }

        if ($user->warehouse_id === null) {
            return false;
        }

        return Warehouse::query()
            ->whereKey($user->warehouse_id)
            ->whereHas('cities', fn (Builder $query) => $query->whereKey($cityId))
            ->exists();
    }

    /**
     * Server-side guard ensuring neither SuperAdmin promotion nor cross-city assignment
     * can happen through forged Livewire requests.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function sanitizeStaffData(array $data): array
    {
        $actor = auth()->user();

        abort_unless($actor instanceof User && ($actor->isSuperAdmin() || $actor->isCityAdmin()), 403);

        $allowedRoles = array_keys(static::allowedRoleOptions());
        $role = $data['role'] instanceof UserRole ? $data['role']->value : (string) ($data['role'] ?? '');

        if (! in_array($role, $allowedRoles, true)) {
            throw ValidationException::withMessages([
                'role' => 'You are not allowed to assign this role.',
            ]);
        }

        $data['role'] = $role;

        if ($actor->isCityAdmin()) {
            $data['city_id'] = (int) $actor->city_id;
        } else {
            $data['city_id'] = filled($data['city_id'] ?? null) ? (int) $data['city_id'] : null;
        }

        if ($role === UserRole::Admin->value) {
            if ($data['city_id'] === null) {
                throw ValidationException::withMessages([
                    'city_id' => 'A city is required for City Admin accounts.',
                ]);
            }

            $data['warehouse_id'] = null;
        } else {
            $data['warehouse_id'] = filled($data['warehouse_id'] ?? null) ? (int) $data['warehouse_id'] : null;

            if ($role === UserRole::WarehouseManager->value && $data['warehouse_id'] === null) {
                throw ValidationException::withMessages([
                    'warehouse_id' => 'A warehouse is required for Warehouse Manager accounts.',
                ]);
            }

            if ($data['city_id'] !== null && $data['warehouse_id'] !== null) {
                $inCity = Warehouse::query()
                    ->whereKey($data['warehouse_id'])
                    ->whereHas('cities', fn (Builder $query) => $query->whereKey($data['city_id']))
                    ->exists();

                if (! $inCity) {
                    throw ValidationException::withMessages([
                        'warehouse_id' => 'The selected warehouse does not belong to this city.',
                    ]);
                }
            }
        }

        $data['phone'] = filled($data['phone'] ?? null) ? trim((string) $data['phone']) : null;

        if (array_key_exists('is_active', $data)) {
            $data['is_active'] = (bool) $data['is_active'];
        }

        return $data;
    }

    public static function form(Schema $schema): Schema
    {
        return $schema->components([
            Section::make('Account Details')->columnSpanFull()->columns(2)->schema([
                TextInput::make('name')
                    ->label('Full Name')
                    ->required()
                    ->maxLength(150),
                TextInput::make('email')
                    ->email()
                    ->required()
                    ->unique(User::class, 'email', ignoreRecord: true)
                    ->maxLength(255),
                TextInput::make('phone')
                    ->tel()
                    ->nullable()
                    ->unique(User::class, 'phone', ignoreRecord: true)
                    ->dehydrateStateUsing(fn (?string $state): ?string => filled($state) ? trim($state) : null)
                    ->maxLength(30),
                TextInput::make('password')
                    ->password()
                    ->revealable()
                    ->minLength(8)
                    ->dehydrated(fn ($state): bool => filled($state))
                    ->required(fn (string $operation): bool => $operation === 'create')
                    ->helperText('Leave blank to keep the current password.'),
            ]),
            Section::make('Role & Scope')->columnSpanFull()->columns(2)->schema([
                Select::make('role')
                    ->options(fn (): array => static::allowedRoleOptions())
                    ->required()
                    ->live()
                    ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                        $value = $value instanceof UserRole ? $value->value : (string) $value;
                        if (! in_array($value, array_keys(static::allowedRoleOptions()), true)) {
                            $fail('You are not allowed to assign this role.');
                        }
                    }),
                Select::make('city_id')
                    ->label('City')
                    ->relationship('city', 'name')
                    ->searchable()
                    ->preload()
                    ->live()
                    ->visible(fn (): bool => (bool) auth()->user()?->isSuperAdmin())
                    ->required(fn (Get $get): bool => $get('role') === UserRole::Admin->value)
                    ->helperText('Required for City Admins. Optional for other roles to bind them to a city.'),
                Select::make('warehouse_id')
                    ->label('Warehouse')
                    ->options(function (Get $get): array {
                        $cityId = CityScope::managedCityId() ?? (filled($get('city_id')) ? (int) $get('city_id') : null);

                        return Warehouse::query()
                            ->when($cityId, fn (Builder $q) => $q->whereHas('cities', fn (Builder $c) => $c->whereKey($cityId)))
                            ->orderBy('name')
                            ->pluck('name', 'id')
                            ->all();
                    })
                    ->searchable()
                    ->preload()
                    ->hidden(fn (Get $get): bool => $get('role') === UserRole::Admin->value)
                    ->required(fn (Get $get): bool => $get('role') === UserRole::WarehouseManager->value)
                    ->rule(fn (Get $get): Closure => function (string $attribute, mixed $value, Closure $fail) use ($get): void {
                        if (! filled($value)) {
                            return;
                        }

                        $cityId = CityScope::managedCityId() ?? (filled($get('city_id')) ? (int) $get('city_id') : null);

                        if ($cityId === null) {
                            return;
                        }

                        $exists = Warehouse::query()
                            ->whereKey((int) $value)
                            ->whereHas('cities', fn (Builder $q) => $q->whereKey($cityId))
                            ->exists();

                        if (! $exists) {
                            $fail('The selected warehouse does not belong to this city.');
                        }
                    }),
                Toggle::make('is_active')
                    ->label('Active (can log in)')
                    ->default(true),
            ]),
        ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->defaultSort('created_at', 'desc')
            ->columns([
                TextColumn::make('name')
                    ->searchable()
                    ->sortable()
                    ->description(fn (User $record): string => $record->email),
                TextColumn::make('phone')
                    ->searchable()
                    ->placeholder('—'),
                TextColumn::make('role')
                    ->badge()
                    ->formatStateUsing(fn (UserRole $state): string => $state->label())
                    ->color(fn (UserRole $state): string => match ($state) {
                        UserRole::SuperAdmin => 'danger',
                        UserRole::Admin => 'warning',
                        UserRole::WarehouseManager => 'info',
                        default => 'gray',
                    }),
                TextColumn::make('city.name')
                    ->label('City')
                    ->badge()
                    ->placeholder('All cities'),
                TextColumn::make('warehouse.name')
                    ->label('Warehouse')
                    ->placeholder('—'),
                TextColumn::make('is_active')
                    ->label('Status')
                    ->badge()
                    ->formatStateUsing(fn (bool $state): string => $state ? 'Active' : 'Suspended')
                    ->color(fn (bool $state): string => $state ? 'success' : 'danger'),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->filters([
                SelectFilter::make('role')
                    ->options(fn (): array => collect(UserRole::staffCases())
                        ->when(
                            CityScope::isCityAdmin(),
                            fn ($collection) => $collection->filter(fn (UserRole $r): bool => ! in_array($r, [UserRole::SuperAdmin, UserRole::Admin], true)),
                        )
                        ->mapWithKeys(fn (UserRole $role): array => [$role->value => $role->label()])
                        ->all()),
                SelectFilter::make('city_id')
                    ->label('City')
                    ->relationship('city', 'name')
                    ->visible(fn (): bool => (bool) auth()->user()?->isSuperAdmin()),
                TernaryFilter::make('is_active')
                    ->label('Status')
                    ->trueLabel('Active')
                    ->falseLabel('Suspended'),
            ])
            ->recordActions([
                EditAction::make()
                    ->visible(fn (User $record): bool => static::canEdit($record))
                    ->using(function (User $record, array $data): User {
                        abort_unless(static::canEdit($record), 403);

                        return AuditedUpdate::save($record, static::sanitizeStaffData($data), 'staff_updated');
                    }),
                Action::make('toggleActive')
                    ->label(fn (User $record): string => $record->isActive() ? 'Suspend' : 'Reactivate')
                    ->color(fn (User $record): string => $record->isActive() ? 'danger' : 'success')
                    ->icon(fn (User $record) => $record->isActive() ? Heroicon::OutlinedNoSymbol : Heroicon::OutlinedCheckCircle)
                    ->visible(fn (User $record): bool => static::canEdit($record) && $record->id !== auth()->id())
                    ->requiresConfirmation()
                    ->action(function (User $record): void {
                        abort_unless(static::canEdit($record) && $record->id !== auth()->id(), 403);

                        $before = ['is_active' => $record->isActive()];
                        $next = ! $record->isActive();
                        $record->update(['is_active' => $next]);

                        AuditLog::record(
                            $next ? 'staff_activated' : 'staff_deactivated',
                            $record,
                            $before,
                            ['is_active' => $next],
                        );

                        Notification::make()
                            ->title($next ? 'Account reactivated' : 'Account suspended')
                            ->success()
                            ->send();
                    }),
                DeleteAction::make()
                    ->visible(fn (User $record): bool => static::canDelete($record))
                    ->before(function (User $record): void {
                        abort_unless(static::canDelete($record), 403);

                        AuditLog::record('staff_deleted', $record, [
                            'name' => $record->name,
                            'email' => $record->email,
                            'phone' => $record->phone,
                            'role' => $record->role->value,
                            'city_id' => $record->city_id,
                            'warehouse_id' => $record->warehouse_id,
                            'is_active' => $record->isActive(),
                        ]);
                    }),
            ]);
    }

    public static function getPages(): array
    {
        return [
            'index' => ManageUsers::route('/'),
        ];
    }
}
