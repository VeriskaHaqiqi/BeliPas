<?php

namespace Tests\Support;

use App\Models\Commodity;
use App\Models\Market;
use App\Models\PriceRecord;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use RuntimeException;
use Tests\TestCase;

abstract class ManualMlSqliteTestCase extends TestCase
{
    protected function setUp(): void
    {
        if (($_ENV['DB_CONNECTION'] ?? $_SERVER['DB_CONNECTION'] ?? null) !== 'sqlite'
            || ($_ENV['DB_DATABASE'] ?? $_SERVER['DB_DATABASE'] ?? null) !== ':memory:'
            || ! empty($_ENV['DB_URL'] ?? $_SERVER['DB_URL'] ?? null)) {
            throw new RuntimeException('Test dibatalkan: DB harus SQLite in-memory dan tanpa DB_URL.');
        }

        parent::setUp();
        if (config('database.default') !== 'sqlite'
            || config('database.connections.sqlite.database') !== ':memory:'
            || filled(config('database.connections.sqlite.url'))) {
            throw new RuntimeException('Test dibatalkan: koneksi aktif bukan SQLite in-memory.');
        }

        Schema::create('users', function (Blueprint $table): void {
            $table->id();
            $table->string('name');
            $table->string('business_name')->nullable();
            $table->string('email')->unique();
            $table->string('phone')->nullable();
            $table->timestamp('email_verified_at')->nullable();
            $table->string('password');
            $table->rememberToken();
            $table->string('role', 20)->default('user');
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('forecast_horizon')->default(3);
            $table->timestamps();
        });
        Schema::create('commodities', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 150);
            $table->string('unit', 20);
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('markets', function (Blueprint $table): void {
            $table->id();
            $table->string('code', 50)->unique();
            $table->string('name', 150);
            $table->string('city', 100)->nullable();
            $table->string('province', 100)->nullable();
            $table->string('scope_type', 20)->default('market');
            $table->boolean('is_active')->default(true);
            $table->timestamps();
        });
        Schema::create('price_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('commodity_id')->constrained('commodities')->restrictOnDelete();
            $table->foreignId('market_id')->constrained('markets')->restrictOnDelete();
            $table->date('price_date');
            $table->decimal('price', 14, 2);
            $table->string('source_name', 150);
            $table->unsignedBigInteger('data_import_id')->nullable();
            $table->timestamps();
            $table->unique(['commodity_id', 'market_id', 'price_date']);
        });
        (require database_path('migrations/2026_11_28_042956_create_data_imports_table.php'))->up();
        (require database_path('migrations/2026_12_12_000001_add_admin_operations.php'))->up();
    }

    protected function tearDown(): void
    {
        foreach (['ml_runs', 'admin_activities', 'price_records', 'data_imports', 'markets', 'commodities', 'users'] as $table) {
            if (Schema::hasTable($table)) {
                Schema::drop($table);
            }
        }
        parent::tearDown();
    }

    protected function makeSeries(string $unit = 'kg', string $source = 'PIHPS Bank Indonesia', string $scope = 'province'): array
    {
        $commodity = Commodity::create(['code' => 'CABAI_UJI', 'name' => 'Cabai Uji Operasional', 'unit' => $unit, 'is_active' => true]);
        $market = Market::create(['code' => 'JATIM_UJI', 'name' => 'Jawa Timur Uji', 'province' => 'Jawa Timur', 'scope_type' => $scope, 'is_active' => true]);
        $record = PriceRecord::create([
            'commodity_id' => $commodity->id,
            'market_id' => $market->id,
            'price_date' => '2026-12-02',
            'price' => 100,
            'source_name' => $source,
        ]);

        return [$commodity, $market, $record];
    }

    protected function makeAdmin(): User
    {
        $admin = User::create(['name' => 'Admin Test', 'email' => uniqid('admin-', true).'@belipas.test', 'password' => 'test-password']);
        $admin->role = 'admin';
        $admin->is_active = true;
        $admin->save();

        return $admin;
    }
}
