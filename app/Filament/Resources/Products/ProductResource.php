<?php

namespace App\Filament\Resources\Products;

use App\Filament\Concerns\HidesFromWarehouseManagers;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Warehouse;
use App\Services\Inventory\InventoryService;
use App\Support\CityScope;
use App\Support\WarehouseScope;
use Awcodes\Curator\Components\Forms\CuratorPicker;
use BackedEnum;
use Closure;
use Filament\Actions\Action;
use Filament\Actions\BulkActionGroup;
use Filament\Actions\DeleteAction;
use Filament\Actions\DeleteBulkAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\Hidden;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Resource;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Utilities\Get;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\ImageColumn;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Filters\SelectFilter;
use Filament\Tables\Table;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

class ProductResource extends Resource
{
    use HidesFromWarehouseManagers;

    protected static ?string $model = Product::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedShoppingBag;

    public static function form(Schema $schema): Schema
    {
        return $schema
            ->components([
                Section::make('Product Details')
                    ->columnSpanFull()
                    ->columns(2)
                    ->schema([
                        TextInput::make('name')
                            ->required()
                            ->live(onBlur: true)
                            ->afterStateUpdated(fn (string $operation, $state, callable $set) => $operation === 'create' ? $set('slug', Str::slug($state)) : null),
                        TextInput::make('slug')
                            ->required()
                            ->unique(ignoreRecord: true)
                            ->helperText('Used in the storefront product URL.'),
                        Select::make('brand_id')
                            ->relationship('brand', 'name')
                            ->searchable()
                            ->visible(fn (): bool => (bool) config('catalog.brands_enabled')),
                        Select::make('category_id')
                            ->relationship('category', 'name')
                            ->searchable(),
                        Select::make('status')
                            ->options([
                                'active' => 'Active',
                                'inactive' => 'Inactive',
                                'draft' => 'Draft',
                                'pending_review' => 'Pending review (vendor)',
                            ])
                            ->default('active')
                            ->required(),
                        CuratorPicker::make('image')
                            ->label('Primary Image'),
                        CuratorPicker::make('gallery')
                            ->label('Additional Gallery Images')
                            ->multiple()
                            ->helperText('Extra photos shown in the storefront product gallery, alongside the primary image.')
                            ->columnSpanFull(),
                        Textarea::make('description')
                            ->columnSpanFull(),
                    ]),

                Section::make('Variants & Stock')
                    ->description('Manage pack sizes, pricing, and warehouse stock. Stock changes are recorded in the inventory ledger.')
                    ->columnSpanFull()
                    ->schema([
                        Repeater::make('variants')
                            ->relationship()
                            ->label('Variants (Pack Sizes)')
                            ->addActionLabel('Add Variant')
                            ->defaultItems(1)
                            ->columns(3)
                            ->columnSpanFull()
                            ->itemLabel(fn (array $state): ?string => filled($state['name'] ?? null)
                                ? $state['name'].(filled($state['sku'] ?? null) ? " ({$state['sku']})" : '')
                                : null)
                            ->mutateRelationshipDataBeforeFillUsing(fn (array $data): array => array_merge($data, [
                                'supply_price' => ProductVariant::whereKey($data['id'] ?? null)->value('supply_price'),
                            ]))
                            ->schema([
                                TextInput::make('name')
                                    ->label('Variant Name')
                                    ->placeholder('e.g. 500ml Pouch, 1kg Bag')
                                    ->required()
                                    ->maxLength(255)
                                    ->live(onBlur: true)
                                    ->afterStateUpdated(function ($state, callable $set, Get $get): void {
                                        if (filled($state) && blank($get('sku'))) {
                                            $set('sku', Str::upper(Str::slug((string) $state, '-')));
                                        }
                                    }),
                                TextInput::make('sku')
                                    ->label('SKU')
                                    ->required()
                                    ->maxLength(255)
                                    ->distinct()
                                    ->unique(ProductVariant::class, 'sku', ignoreRecord: true),
                                TextInput::make('barcode')
                                    ->maxLength(255),
                                TextInput::make('price')
                                    ->label('Base Price (Rs)')
                                    ->numeric()
                                    ->required()
                                    ->minValue(0),
                                TextInput::make('supply_price')
                                    ->label('Vendor Cost (Rs)')
                                    ->disabled()
                                    ->dehydrated(false)
                                    ->visible(fn (?Model $record): bool => $record instanceof ProductVariant
                                        && filled($record->supply_price)
                                        && Gate::allows('manage-vendors')),
                                TextInput::make('weight_kg')
                                    ->label('Weight (kg)')
                                    ->numeric()
                                    ->minValue(0),
                                Select::make('status')
                                    ->options([
                                        'active' => 'Active',
                                        'inactive' => 'Inactive',
                                    ])
                                    ->default('active')
                                    ->required(),
                                Select::make('cod_allowed')
                                    ->label('Cash on Delivery')
                                    ->options([1 => 'Allowed', 0 => 'Not Allowed'])
                                    ->default(1)
                                    ->required(),

                                Repeater::make('stock_entries')
                                    ->label('Warehouse Stock')
                                    ->addActionLabel('Add Warehouse Stock')
                                    ->columns(4)
                                    ->columnSpanFull()
                                    ->dehydrated(false)
                                    ->reorderable(false)
                                    ->default(fn (): array => self::defaultStockEntries())
                                    ->addable(fn (): bool => self::accessibleWarehouseOptions() !== [])
                                    ->deleteAction(fn (Action $action): Action => $action->hidden(
                                        fn (array $arguments, Repeater $component): bool => filled(
                                            $component->getRawItemState($arguments['item'])['inventory_id'] ?? null
                                        )
                                    ))
                                    ->loadStateFromRelationshipsUsing(function (Repeater $component, ?Model $record): void {
                                        if (! $record instanceof ProductVariant) {
                                            return;
                                        }

                                        self::loadStockEntriesState($component, $record);
                                    })
                                    ->saveRelationshipsUsing(function (Repeater $component, ?Model $record, string $operation): void {
                                        if (! $record instanceof ProductVariant) {
                                            return;
                                        }

                                        $entries = $component->getState() ?? [];
                                        $defaultReason = $operation === 'create'
                                            ? 'Opening stock on product creation'
                                            : 'Updated from product edit page';
                                        $service = app(InventoryService::class);

                                        foreach ($entries as $entry) {
                                            $warehouseId = (int) ($entry['warehouse_id'] ?? 0);

                                            if ($warehouseId <= 0) {
                                                continue;
                                            }

                                            abort_unless(WarehouseScope::canManageStock($warehouseId), 403);

                                            $reason = filled($entry['reason'] ?? null)
                                                ? trim((string) $entry['reason'])
                                                : $defaultReason;

                                            $service->syncStock(
                                                $warehouseId,
                                                $record->id,
                                                (int) ($entry['quantity'] ?? 0),
                                                (int) ($entry['reorder_level'] ?? 5),
                                                $reason,
                                                auth()->id(),
                                            );
                                        }

                                        self::loadStockEntriesState($component, $record);
                                    })
                                    ->schema([
                                        Hidden::make('inventory_id'),
                                        Hidden::make('reserved_quantity')
                                            ->default(0),
                                        Select::make('warehouse_id')
                                            ->label('Warehouse')
                                            ->options(fn (Get $get): array => self::accessibleWarehouseOptions(
                                                filled($get('warehouse_id')) ? (int) $get('warehouse_id') : null
                                            ))
                                            ->disableOptionsWhenSelectedInSiblingRepeaterItems()
                                            ->disabled(fn (Get $get): bool => filled($get('inventory_id')))
                                            ->dehydrated()
                                            ->rule(fn (): Closure => function (string $attribute, mixed $value, Closure $fail): void {
                                                if (filled($value) && ! WarehouseScope::canManageStock((int) $value)) {
                                                    $fail('You can only change stock for warehouses you are assigned to.');
                                                }
                                            })
                                            ->required(),
                                        TextInput::make('quantity')
                                            ->label('Stock Quantity')
                                            ->numeric()
                                            ->integer()
                                            ->minValue(fn (Get $get): int => max(0, (int) ($get('reserved_quantity') ?? 0)))
                                            ->helperText(fn (Get $get): ?string => ((int) ($get('reserved_quantity') ?? 0)) > 0
                                                ? "Reserved: {$get('reserved_quantity')} (minimum allowed)"
                                                : null)
                                            ->default(0)
                                            ->required(),
                                        TextInput::make('reorder_level')
                                            ->label('Reorder Level')
                                            ->numeric()
                                            ->integer()
                                            ->minValue(0)
                                            ->default(5)
                                            ->required(),
                                        TextInput::make('reason')
                                            ->label('Adjustment Reason')
                                            ->placeholder('Optional (e.g. Supplier delivery)')
                                            ->maxLength(255),
                                    ]),
                            ]),
                    ]),
            ]);
    }

    public static function table(Table $table): Table
    {
        return $table
            ->modifyQueryUsing(fn (Builder $query) => $query->with('vendor'))
            ->columns([
                ImageColumn::make('image')
                    ->circular(),
                TextColumn::make('name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('category.name')
                    ->searchable()
                    ->sortable(),
                TextColumn::make('brand.name')
                    ->searchable()
                    ->sortable()
                    ->visible(fn (): bool => (bool) config('catalog.brands_enabled')),
                TextColumn::make('vendor.legal_name')
                    ->label('Vendor')
                    ->placeholder('DarkStore')
                    ->visible(fn () => Gate::allows('manage-vendors'))
                    ->toggleable(),
                TextColumn::make('variants_count')
                    ->counts('variants')
                    ->label('Variants')
                    ->badge()
                    ->color('info'),
                TextColumn::make('status')
                    ->badge()
                    ->color(fn (string $state): string => match ($state) {
                        'active' => 'success',
                        'inactive' => 'gray',
                        'draft', 'pending_review' => 'warning',
                        default => 'primary',
                    }),
                TextColumn::make('created_at')
                    ->dateTime()
                    ->sortable()
                    ->toggleable(isToggledHiddenByDefault: true),
            ])
            ->defaultSort('created_at', 'desc')
            ->filters([
                SelectFilter::make('status')
                    ->options([
                        'active' => 'Active',
                        'inactive' => 'Inactive',
                        'draft' => 'Draft',
                        'pending_review' => 'Pending review (vendor)',
                    ]),
                SelectFilter::make('category_id')
                    ->label('Category')
                    ->relationship('category', 'name'),
                SelectFilter::make('vendor_id')
                    ->label('Vendor')
                    ->relationship(
                        'vendor',
                        'legal_name',
                        fn (Builder $query) => $query->when(
                            CityScope::managedCityId(),
                            fn (Builder $q, int $cityId) => $q->where('city_id', $cityId)
                        )
                    )
                    ->visible(fn () => Gate::allows('manage-vendors')),
                SelectFilter::make('brand_id')
                    ->label('Brand')
                    ->relationship('brand', 'name')
                    ->visible(fn (): bool => (bool) config('catalog.brands_enabled')),
            ])
            ->recordActions([
                ...VendorSubmissionActions::make(),
                EditAction::make(),
                DeleteAction::make(),
            ])
            ->toolbarActions([
                BulkActionGroup::make([
                    DeleteBulkAction::make(),
                ]),
            ]);
    }

    public static function getRelations(): array
    {
        return [];
    }

    /**
     * @return array<int, string>
     */
    private static function accessibleWarehouseOptions(?int $includeWarehouseId = null): array
    {
        $query = Warehouse::query()
            ->where(function (Builder $query) use ($includeWarehouseId): void {
                $query->where('status', 'active');

                if ($includeWarehouseId !== null) {
                    $query->orWhereKey($includeWarehouseId);
                }
            });

        return WarehouseScope::scopeManageableWarehouses($query)
            ->orderBy('name')
            ->pluck('name', 'id')
            ->all();
    }

    /**
     * @return array<int, array{inventory_id: null, warehouse_id: int, quantity: int, reserved_quantity: int, reorder_level: int, reason: null}>
     */
    private static function defaultStockEntries(): array
    {
        $options = self::accessibleWarehouseOptions();

        if ($options === []) {
            return [];
        }

        $userWarehouseId = auth()->user()?->warehouse_id;
        $defaultWarehouseId = ($userWarehouseId && array_key_exists($userWarehouseId, $options))
            ? (int) $userWarehouseId
            : (int) array_key_first($options);

        return [[
            'inventory_id' => null,
            'warehouse_id' => $defaultWarehouseId,
            'quantity' => 0,
            'reserved_quantity' => 0,
            'reorder_level' => 5,
            'reason' => null,
        ]];
    }

    private static function loadStockEntriesState(Repeater $component, ProductVariant $variant): void
    {
        $entries = $variant->inventories()
            ->orderBy('warehouse_id')
            ->get()
            ->filter(fn (Inventory $inventory): bool => WarehouseScope::canManageStock($inventory->warehouse_id))
            ->map(fn (Inventory $inventory): array => [
                'inventory_id' => $inventory->id,
                'warehouse_id' => $inventory->warehouse_id,
                'quantity' => (int) $inventory->quantity,
                'reserved_quantity' => (int) $inventory->reserved_quantity,
                'reorder_level' => (int) $inventory->reorder_level,
                'reason' => null,
            ])
            ->values()
            ->all();

        $component->state($entries);
    }

    public static function getPages(): array
    {
        return [
            'index' => ListProducts::route('/'),
            'create' => CreateProduct::route('/create'),
            'edit' => EditProduct::route('/{record}/edit'),
        ];
    }
}
