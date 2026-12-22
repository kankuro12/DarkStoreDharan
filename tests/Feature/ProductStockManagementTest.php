<?php

namespace Tests\Feature;

use App\Enums\InventoryMovementType;
use App\Enums\UserRole;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Models\AuditLog;
use App\Models\Category;
use App\Models\City;
use App\Models\Inventory;
use App\Models\InventoryMovement;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\User;
use App\Models\Warehouse;
use App\Services\Inventory\InventoryService;
use Filament\Facades\Filament;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\CreatesOnboardingFixtures;
use Tests\TestCase;

class ProductStockManagementTest extends TestCase
{
    use CreatesOnboardingFixtures, RefreshDatabase;

    private City $dharan;

    private City $itahari;

    private Warehouse $dharanWarehouse;

    private Warehouse $itahariWarehouse;

    private Category $category;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dharan = $this->makeCity('Dharan');
        $this->itahari = $this->makeCity('Itahari');
        $this->dharanWarehouse = $this->makeWarehouse($this->dharan, 'WH-DH-01');
        $this->itahariWarehouse = $this->makeWarehouse($this->itahari, 'WH-IT-01');
        $this->category = Category::create(['name' => 'Beverages', 'slug' => 'beverages']);

        Filament::setCurrentPanel(Filament::getPanel('admin'));
    }

    private function asAdmin(?User $user = null): User
    {
        $admin = $user ?? $this->makeStaff(UserRole::SuperAdmin);
        $this->actingAs($admin);

        return $admin;
    }

    public function test_admin_can_set_initial_stock_when_creating_a_product(): void
    {
        $this->asAdmin();

        Livewire::test(CreateProduct::class)
            ->fillForm([
                'name' => 'Cold Brew Coffee',
                'slug' => 'cold-brew-coffee',
                'category_id' => $this->category->id,
                'status' => 'active',
                'variants' => [
                    [
                        'name' => '250ml Bottle',
                        'sku' => 'COLD-BREW-250',
                        'price' => 150,
                        'status' => 'active',
                        'cod_allowed' => 1,
                        'stock_entries' => [
                            [
                                'warehouse_id' => $this->dharanWarehouse->id,
                                'quantity' => 25,
                                'reorder_level' => 6,
                                'reason' => 'Initial supplier batch',
                            ],
                            [
                                'warehouse_id' => $this->itahariWarehouse->id,
                                'quantity' => 12,
                                'reorder_level' => 4,
                                'reason' => null,
                            ],
                        ],
                    ],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $product = Product::where('slug', 'cold-brew-coffee')->firstOrFail();
        $variant = $product->variants()->where('sku', 'COLD-BREW-250')->firstOrFail();

        $dharanStock = Inventory::where('warehouse_id', $this->dharanWarehouse->id)
            ->where('product_variant_id', $variant->id)
            ->firstOrFail();
        $this->assertSame(25, (int) $dharanStock->quantity);
        $this->assertSame(6, (int) $dharanStock->reorder_level);

        $itahariStock = Inventory::where('warehouse_id', $this->itahariWarehouse->id)
            ->where('product_variant_id', $variant->id)
            ->firstOrFail();
        $this->assertSame(12, (int) $itahariStock->quantity);
        $this->assertSame(4, (int) $itahariStock->reorder_level);

        $inMovement = InventoryMovement::where('warehouse_id', $this->dharanWarehouse->id)
            ->where('product_variant_id', $variant->id)
            ->where('type', InventoryMovementType::In)
            ->firstOrFail();
        $this->assertSame(25, (int) $inMovement->quantity);
        $this->assertSame(25, (int) $inMovement->balance_after);
        $this->assertSame('Initial supplier batch', $inMovement->reason);

        $this->assertSame(2, AuditLog::where('action', 'stock_adjusted')->count());
    }

    public function test_admin_can_change_stock_up_and_down_from_product_edit_page(): void
    {
        $this->asAdmin();

        $product = Product::create([
            'name' => 'Masala Tea',
            'slug' => 'masala-tea',
            'category_id' => $this->category->id,
            'status' => 'active',
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'MASALA-TEA-500',
            'name' => '500g Pack',
            'price' => 320,
            'status' => 'active',
            'cod_allowed' => true,
        ]);
        $inventory = Inventory::create([
            'warehouse_id' => $this->dharanWarehouse->id,
            'product_variant_id' => $variant->id,
            'quantity' => 10,
            'reserved_quantity' => 0,
            'reorder_level' => 5,
        ]);

        // Increase stock from 10 -> 18 and change reorder level 5 -> 8
        Livewire::test(EditProduct::class, ['record' => $product->getKey()])
            ->fillForm([
                'variants' => [
                    "record-{$variant->id}" => [
                        'name' => '500g Pack',
                        'sku' => 'MASALA-TEA-500',
                        'price' => 320,
                        'status' => 'active',
                        'cod_allowed' => 1,
                        'stock_entries' => [
                            [
                                'inventory_id' => $inventory->id,
                                'warehouse_id' => $this->dharanWarehouse->id,
                                'quantity' => 18,
                                'reserved_quantity' => 0,
                                'reorder_level' => 8,
                                'reason' => 'Restock from vendor',
                            ],
                        ],
                    ],
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $inventory->refresh();
        $this->assertSame(18, (int) $inventory->quantity);
        $this->assertSame(8, (int) $inventory->reorder_level);

        $inMovement = InventoryMovement::where('product_variant_id', $variant->id)
            ->where('type', InventoryMovementType::In)
            ->latest('id')
            ->firstOrFail();
        $this->assertSame(8, (int) $inMovement->quantity);
        $this->assertSame(18, (int) $inMovement->balance_after);
        $this->assertSame('Restock from vendor', $inMovement->reason);

        // Decrease stock from 18 -> 13
        Livewire::test(EditProduct::class, ['record' => $product->getKey()])
            ->fillForm([
                'variants' => [
                    "record-{$variant->id}" => [
                        'name' => '500g Pack',
                        'sku' => 'MASALA-TEA-500',
                        'price' => 320,
                        'status' => 'active',
                        'cod_allowed' => 1,
                        'stock_entries' => [
                            [
                                'inventory_id' => $inventory->id,
                                'warehouse_id' => $this->dharanWarehouse->id,
                                'quantity' => 13,
                                'reserved_quantity' => 0,
                                'reorder_level' => 8,
                                'reason' => 'Damaged packets removed',
                            ],
                        ],
                    ],
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $inventory->refresh();
        $this->assertSame(13, (int) $inventory->quantity);

        $outMovement = InventoryMovement::where('product_variant_id', $variant->id)
            ->where('type', InventoryMovementType::Out)
            ->latest('id')
            ->firstOrFail();
        $this->assertSame(-5, (int) $outMovement->quantity);
        $this->assertSame(13, (int) $outMovement->balance_after);
        $this->assertSame('Damaged packets removed', $outMovement->reason);
    }

    public function test_saving_product_without_stock_changes_does_not_write_ledger_entries(): void
    {
        $this->asAdmin();

        $product = Product::create([
            'name' => 'Green Tea',
            'slug' => 'green-tea',
            'category_id' => $this->category->id,
            'status' => 'active',
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'GREEN-TEA-100',
            'name' => '100g',
            'price' => 200,
            'status' => 'active',
            'cod_allowed' => true,
        ]);
        Inventory::create([
            'warehouse_id' => $this->dharanWarehouse->id,
            'product_variant_id' => $variant->id,
            'quantity' => 15,
            'reserved_quantity' => 0,
            'reorder_level' => 5,
        ]);

        Livewire::test(EditProduct::class, ['record' => $product->getKey()])
            ->fillForm([
                'name' => 'Organic Green Tea',
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame('Organic Green Tea', $product->fresh()->name);
        $this->assertSame(0, InventoryMovement::count());
        $this->assertSame(0, AuditLog::where('action', 'stock_adjusted')->count());
    }

    public function test_cannot_reduce_stock_below_reserved_quantity_on_product_edit_page(): void
    {
        $this->asAdmin();

        $product = Product::create([
            'name' => 'Reserved Item',
            'slug' => 'reserved-item',
            'category_id' => $this->category->id,
            'status' => 'active',
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'RES-ITEM-1',
            'name' => '1 Pack',
            'price' => 100,
            'status' => 'active',
            'cod_allowed' => true,
        ]);
        $inventory = Inventory::create([
            'warehouse_id' => $this->dharanWarehouse->id,
            'product_variant_id' => $variant->id,
            'quantity' => 10,
            'reserved_quantity' => 4,
            'reorder_level' => 5,
        ]);

        Livewire::test(EditProduct::class, ['record' => $product->getKey()])
            ->fillForm([
                'variants' => [
                    "record-{$variant->id}" => [
                        'name' => '1 Pack',
                        'sku' => 'RES-ITEM-1',
                        'price' => 100,
                        'status' => 'active',
                        'cod_allowed' => 1,
                        'stock_entries' => [
                            [
                                'inventory_id' => $inventory->id,
                                'warehouse_id' => $this->dharanWarehouse->id,
                                'quantity' => 2,
                                'reserved_quantity' => 4,
                                'reorder_level' => 5,
                                'reason' => 'Too low',
                            ],
                        ],
                    ],
                ],
            ])
            ->call('save')
            ->assertHasFormErrors(["variants.record-{$variant->id}.stock_entries.0.quantity"]);

        $this->assertSame(10, (int) $inventory->fresh()->quantity);
    }

    public function test_city_admin_only_modifies_own_city_warehouse_stock(): void
    {
        $cityAdmin = $this->makeStaff(UserRole::Admin, ['city_id' => $this->dharan->id]);
        $this->asAdmin($cityAdmin);

        $product = Product::create([
            'name' => 'Local Honey',
            'slug' => 'local-honey',
            'category_id' => $this->category->id,
            'status' => 'active',
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'HONEY-500',
            'name' => '500g Jar',
            'price' => 550,
            'status' => 'active',
            'cod_allowed' => true,
        ]);
        $dharanInventory = Inventory::create([
            'warehouse_id' => $this->dharanWarehouse->id,
            'product_variant_id' => $variant->id,
            'quantity' => 10,
            'reserved_quantity' => 0,
            'reorder_level' => 5,
        ]);
        $itahariInventory = Inventory::create([
            'warehouse_id' => $this->itahariWarehouse->id,
            'product_variant_id' => $variant->id,
            'quantity' => 30,
            'reserved_quantity' => 0,
            'reorder_level' => 5,
        ]);

        Livewire::test(EditProduct::class, ['record' => $product->getKey()])
            ->fillForm([
                'variants' => [
                    "record-{$variant->id}" => [
                        'name' => '500g Jar',
                        'sku' => 'HONEY-500',
                        'price' => 550,
                        'status' => 'active',
                        'cod_allowed' => 1,
                        'stock_entries' => [
                            [
                                'inventory_id' => $dharanInventory->id,
                                'warehouse_id' => $this->dharanWarehouse->id,
                                'quantity' => 22,
                                'reserved_quantity' => 0,
                                'reorder_level' => 5,
                                'reason' => 'Dharan restock',
                            ],
                        ],
                    ],
                ],
            ])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(22, (int) $dharanInventory->fresh()->quantity);
        $this->assertSame(30, (int) $itahariInventory->fresh()->quantity);
    }

    public function test_city_admin_cannot_set_stock_for_another_city_warehouse_on_product_form_or_service(): void
    {
        $cityAdmin = $this->makeStaff(UserRole::Admin, ['city_id' => $this->dharan->id]);
        $this->asAdmin($cityAdmin);

        Livewire::test(CreateProduct::class)
            ->fillForm([
                'name' => 'Cross City Item',
                'slug' => 'cross-city-item',
                'category_id' => $this->category->id,
                'status' => 'active',
                'variants' => [
                    [
                        'name' => '1kg',
                        'sku' => 'CROSS-CITY-1',
                        'price' => 100,
                        'status' => 'active',
                        'cod_allowed' => 1,
                        'stock_entries' => [
                            [
                                'warehouse_id' => $this->itahariWarehouse->id,
                                'quantity' => 50,
                                'reorder_level' => 5,
                            ],
                        ],
                    ],
                ],
            ])
            ->call('create')
            ->assertHasFormErrors(['variants.0.stock_entries.0.warehouse_id']);

        $this->assertDatabaseMissing('products', ['slug' => 'cross-city-item']);

        $product = Product::create([
            'name' => 'Protected Item',
            'slug' => 'protected-item',
            'category_id' => $this->category->id,
            'status' => 'active',
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'PROT-1',
            'name' => '1pc',
            'price' => 100,
            'status' => 'active',
            'cod_allowed' => true,
        ]);

        $this->expectException(AuthorizationException::class);

        app(InventoryService::class)->adjustStock(
            $this->itahariWarehouse->id,
            $variant->id,
            10,
            'Unauthorized change',
            $cityAdmin->id,
        );
    }

    public function test_staff_assigned_to_specific_warehouse_cannot_change_stock_of_other_warehouse_in_same_city(): void
    {
        $secondDharanWarehouse = $this->makeWarehouse($this->dharan, 'WH-DH-02');
        $staff = $this->makeStaff(UserRole::CatalogManager, [
            'city_id' => $this->dharan->id,
            'warehouse_id' => $this->dharanWarehouse->id,
        ]);
        $this->asAdmin($staff);

        $product = Product::create([
            'name' => 'Warehouse Scoped Item',
            'slug' => 'warehouse-scoped-item',
            'category_id' => $this->category->id,
            'status' => 'active',
        ]);
        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'sku' => 'WH-SCOPE-1',
            'name' => '1pc',
            'price' => 100,
            'status' => 'active',
            'cod_allowed' => true,
        ]);

        app(InventoryService::class)->syncStock(
            $this->dharanWarehouse->id,
            $variant->id,
            15,
            5,
            'Allowed warehouse',
            $staff->id,
        );
        $this->assertSame(15, (int) Inventory::where('warehouse_id', $this->dharanWarehouse->id)->value('quantity'));

        $this->expectException(AuthorizationException::class);

        app(InventoryService::class)->syncStock(
            $secondDharanWarehouse->id,
            $variant->id,
            15,
            5,
            'Other warehouse in same city',
            $staff->id,
        );
    }
}
