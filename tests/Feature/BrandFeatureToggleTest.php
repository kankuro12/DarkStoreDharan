<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Enums\VerificationStatus;
use App\Filament\Imports\ProductImporter;
use App\Filament\Resources\Brands\BrandResource;
use App\Filament\Resources\Products\Pages\CreateProduct;
use App\Filament\Resources\Products\Pages\EditProduct;
use App\Filament\Resources\Products\Pages\ListProducts;
use App\Filament\Vendor\Resources\VendorProducts\Pages\CreateVendorProduct;
use App\Filament\Vendor\Resources\VendorProducts\Pages\EditVendorProduct;
use App\Models\Brand;
use App\Models\Category;
use App\Models\City;
use App\Models\Inventory;
use App\Models\Product;
use App\Models\ProductVariant;
use App\Models\Setting;
use App\Models\Vendor;
use App\Models\Warehouse;
use App\Services\Catalog\CityCatalogService;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Concerns\CreatesOnboardingFixtures;
use Tests\TestCase;

class BrandFeatureToggleTest extends TestCase
{
    use CreatesOnboardingFixtures, RefreshDatabase;

    private City $city;

    private Warehouse $warehouse;

    private Category $category;

    private Brand $brand;

    protected function setUp(): void
    {
        parent::setUp();

        $this->city = $this->makeCity('Dharan');
        $this->warehouse = $this->makeWarehouse($this->city, 'WH-DH-01');
        $this->category = Category::create(['name' => 'Beverages', 'slug' => 'beverages', 'status' => 'active']);
        $this->brand = Brand::create(['name' => 'Coca-Cola', 'slug' => 'coca-cola', 'status' => 'active']);
    }

    private function makeBrandedProduct(?Vendor $vendor = null, string $status = 'active'): Product
    {
        $product = Product::create([
            'name' => 'Sparkling Cola',
            'slug' => 'sparkling-cola',
            'category_id' => $this->category->id,
            'brand_id' => $this->brand->id,
            'vendor_id' => $vendor?->id,
            'description' => 'Chilled fizzy beverage',
            'status' => $status,
        ]);

        $variant = ProductVariant::create([
            'product_id' => $product->id,
            'name' => '500ml Bottle',
            'sku' => 'COLA-500',
            'price' => 85,
            'supply_price' => 60,
            'status' => 'active',
            'cod_allowed' => true,
        ]);

        Inventory::create([
            'warehouse_id' => $this->warehouse->id,
            'product_variant_id' => $variant->id,
            'quantity' => 10,
            'reserved_quantity' => 0,
        ]);

        return $product;
    }

    public function test_brands_feature_is_disabled_by_default(): void
    {
        $this->assertFalse(config('catalog.brands_enabled'));
    }

    public function test_admin_brand_resource_is_blocked_when_disabled_and_accessible_when_enabled(): void
    {
        $superAdmin = $this->makeStaff(UserRole::SuperAdmin);

        // Disabled by default
        $this->actingAs($superAdmin);
        $this->assertFalse(BrandResource::canViewAny());
        $this->assertFalse(BrandResource::shouldRegisterNavigation());
        $this->get('/admin/brands')->assertForbidden();

        // Enabled via config
        config()->set('catalog.brands_enabled', true);
        $this->assertTrue(BrandResource::canViewAny());
        $this->assertTrue(BrandResource::shouldRegisterNavigation());
        $this->get('/admin/brands')->assertOk();
    }

    public function test_warehouse_manager_remains_blocked_from_brands_even_when_enabled(): void
    {
        config()->set('catalog.brands_enabled', true);
        $warehouseManager = $this->makeStaff(UserRole::WarehouseManager, ['warehouse_id' => $this->warehouse->id]);

        $this->actingAs($warehouseManager);
        $this->assertFalse(BrandResource::canViewAny());
        $this->assertFalse(BrandResource::shouldRegisterNavigation());
        $this->get('/admin/brands')->assertForbidden();
    }

    public function test_admin_product_resource_hides_brand_and_preserves_existing_brand_id_on_edit(): void
    {
        $admin = $this->makeStaff(UserRole::SuperAdmin);
        $product = $this->makeBrandedProduct();

        Filament::setCurrentPanel(Filament::getPanel('admin'));
        $this->actingAs($admin);

        Livewire::test(ListProducts::class)
            ->assertTableColumnHidden('brand.name')
            ->assertTableFilterHidden('brand_id');

        Livewire::test(CreateProduct::class)
            ->assertFormFieldIsHidden('brand_id')
            ->fillForm([
                'name' => 'Brandless Honey',
                'slug' => 'brandless-honey',
                'category_id' => $this->category->id,
                'status' => 'active',
                'variants' => [
                    [
                        'name' => '500g Jar',
                        'sku' => 'HONEY-500',
                        'price' => 450,
                        'status' => 'active',
                        'cod_allowed' => 1,
                    ],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $created = Product::where('slug', 'brandless-honey')->firstOrFail();
        $this->assertNull($created->brand_id);

        // Editing an existing product that already has a brand must preserve brand_id
        Livewire::test(EditProduct::class, ['record' => $product->getKey()])
            ->assertFormFieldIsHidden('brand_id')
            ->fillForm(['name' => 'Sparkling Cola Updated'])
            ->call('save')
            ->assertHasNoFormErrors();

        $product->refresh();
        $this->assertSame('Sparkling Cola Updated', $product->name);
        $this->assertSame($this->brand->id, $product->brand_id);

        // When enabled, brand field, column, and filter become visible
        config()->set('catalog.brands_enabled', true);

        Livewire::test(ListProducts::class)
            ->assertTableColumnVisible('brand.name')
            ->assertTableFilterVisible('brand_id');

        Livewire::test(EditProduct::class, ['record' => $product->getKey()])
            ->assertFormFieldIsVisible('brand_id');
    }

    public function test_product_importer_omits_brand_column_when_disabled_and_includes_it_when_enabled(): void
    {
        $disabledNames = collect(ProductImporter::getColumns())->map->getName()->all();
        $this->assertNotContains('brand', $disabledNames);

        config()->set('catalog.brands_enabled', true);
        $enabledNames = collect(ProductImporter::getColumns())->map->getName()->all();
        $this->assertContains('brand', $enabledNames);
    }

    public function test_vendor_portal_hides_brand_and_preserves_existing_brand_id(): void
    {
        $vendor = $this->makeVendor([
            'city_id' => $this->city->id,
            'verification_status' => VerificationStatus::Approved,
        ]);
        $product = $this->makeBrandedProduct($vendor, 'draft');

        Filament::setCurrentPanel(Filament::getPanel('vendor'));
        $this->actingAs($vendor, 'vendor');

        Livewire::test(CreateVendorProduct::class)
            ->assertFormFieldIsHidden('brand_id')
            ->fillForm([
                'name' => 'Local Ginger Tea',
                'category_id' => $this->category->id,
                'description' => 'Fresh ginger tea',
                'variants' => [
                    ['name' => '250g', 'sku' => 'GINGER-250', 'supply_price' => 140],
                ],
            ])
            ->call('create')
            ->assertHasNoFormErrors();

        $this->assertNull(Product::where('name', 'Local Ginger Tea')->value('brand_id'));

        Livewire::test(EditVendorProduct::class, ['record' => $product->getKey()])
            ->assertFormFieldIsHidden('brand_id')
            ->fillForm(['name' => 'Sparkling Cola Draft Edit'])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame($this->brand->id, $product->fresh()->brand_id);

        config()->set('catalog.brands_enabled', true);
        Livewire::test(CreateVendorProduct::class)
            ->assertFormFieldIsVisible('brand_id');
    }

    public function test_vendor_api_hides_and_ignores_brand_when_disabled_and_preserves_existing_brand(): void
    {
        $vendor = $this->makeVendor([
            'city_id' => $this->city->id,
            'verification_status' => VerificationStatus::Approved,
        ]);
        $existing = $this->makeBrandedProduct($vendor, 'draft');
        $auth = ['Authorization' => 'Bearer '.$vendor->createToken('test', ['vendor'])->plainTextToken];

        // Catalog options hides brands
        $this->getJson('/api/vendor/catalog-options', $auth)
            ->assertOk()
            ->assertJson([
                'brands_enabled' => false,
                'brands' => [],
            ]);

        // Creating a product ignores incoming brand_id (even an invalid/non-existent ID)
        $createResponse = $this->postJson('/api/vendor/products', [
            'name' => 'Mountain Honey',
            'category_id' => $this->category->id,
            'brand_id' => 999999,
            'description' => 'Raw honey',
            'variants' => [
                ['name' => '500g', 'sku' => 'MTN-HONEY-500', 'supply_price' => 300],
            ],
        ], $auth)->assertCreated();

        $createResponse->assertJsonPath('product.brand_id', null)
            ->assertJsonPath('product.brand', null);

        $createdId = $createResponse->json('product.id');
        $this->assertNull(Product::findOrFail($createdId)->brand_id);

        // Updating an already-branded product ignores incoming brand_id and preserves stored brand_id
        $variant = $existing->variants()->firstOrFail();
        $updateResponse = $this->putJson("/api/vendor/products/{$existing->id}", [
            'name' => 'Sparkling Cola Edited',
            'category_id' => $this->category->id,
            'brand_id' => null,
            'description' => 'Updated description',
            'variants' => [
                ['id' => $variant->id, 'name' => '500ml Bottle', 'sku' => 'COLA-500', 'supply_price' => 65],
            ],
        ], $auth)->assertOk();

        $updateResponse->assertJsonPath('product.brand_id', null)
            ->assertJsonPath('product.brand', null);
        $this->assertSame($this->brand->id, $existing->fresh()->brand_id);

        // Re-enabling restores brand options and brand visibility/persistence
        config()->set('catalog.brands_enabled', true);

        $this->getJson('/api/vendor/catalog-options', $auth)
            ->assertOk()
            ->assertJsonPath('brands_enabled', true)
            ->assertJsonCount(1, 'brands');

        $this->getJson("/api/vendor/products/{$existing->id}", $auth)
            ->assertOk()
            ->assertJsonPath('product.brand_id', $this->brand->id)
            ->assertJsonPath('product.brand', 'Coca-Cola');
    }

    public function test_catalog_service_storefront_and_customer_api_respect_brands_toggle(): void
    {
        Setting::create(['key' => 'store_name', 'value' => 'Dharan Mart', 'type' => 'text', 'group' => 'general']);
        $product = $this->makeBrandedProduct();

        // Disabled (default): CityCatalogService returns brand => null
        $catalog = app(CityCatalogService::class);
        $listed = collect($catalog->getProductsForCity($this->city->id)['products'])->firstWhere('id', $product->id);
        $detail = $catalog->getProductDetailsForCity($product->slug, $this->city->id);

        $this->assertNull($listed['brand']);
        $this->assertNull($detail['brand']);

        // Customer API returns brand => null
        $this->getJson("/api/products?city_id={$this->city->id}")
            ->assertOk()
            ->assertJsonPath('data.products.0.brand', null);

        $this->getJson("/api/products/{$product->slug}?city_id={$this->city->id}")
            ->assertOk()
            ->assertJsonPath('product.brand', null);

        // Storefront product page hides brand and "Local Essentials", shows category, keeps store name in JSON-LD
        $this->get("/products/{$product->slug}?city_id={$this->city->id}")
            ->assertOk()
            ->assertDontSee('Coca-Cola')
            ->assertDontSee('Local Essentials')
            ->assertSee('Beverages')
            ->assertSee('"name": "Dharan Mart"', false);

        // Enabled: existing product immediately displays its brand again
        config()->set('catalog.brands_enabled', true);

        $listedEnabled = collect($catalog->getProductsForCity($this->city->id)['products'])->firstWhere('id', $product->id);
        $detailEnabled = $catalog->getProductDetailsForCity($product->slug, $this->city->id);

        $this->assertSame('Coca-Cola', $listedEnabled['brand']['name']);
        $this->assertSame('Coca-Cola', $detailEnabled['brand']->name);

        $this->getJson("/api/products/{$product->slug}?city_id={$this->city->id}")
            ->assertOk()
            ->assertJsonPath('product.brand.name', 'Coca-Cola');

        $this->get("/products/{$product->slug}?city_id={$this->city->id}")
            ->assertOk()
            ->assertSee('Coca-Cola')
            ->assertSee('"name": "Coca-Cola"', false);
    }
}
