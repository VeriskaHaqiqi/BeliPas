<?php

namespace Tests\Feature\User;

use App\Models\Commodity;
use App\Models\Market;
use App\Models\PriceRecord;
use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class UserBackendTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        $this->artisan('migrate', [
            '--path' => [
                'database/migrations/0001_01_01_000000_create_users_table.php',
                'database/migrations/2026_11_28_042954_add_role_and_is_active_to_users_table.php',
                'database/migrations/2026_11_28_100000_add_business_name_and_phone_to_users_table.php',
                'database/migrations/2026_11_28_042955_create_commodities_table.php',
                'database/migrations/2026_11_28_042955_create_markets_table.php',
                'database/migrations/2026_11_28_042956_create_data_imports_table.php',
                'database/migrations/2026_11_28_100001_create_user_watchlists_table.php',
                'database/migrations/2026_12_02_033446_add_forecast_horizon_to_users_table.php',
                'database/migrations/2026_12_02_150000_add_last_login_at_to_users_table.php',
            ],
        ]);

        // SQLite does not support PostgreSQL's ALTER TABLE ... ADD CONSTRAINT CHECK syntax
        // in 2026_11_28_042957_create_price_records_table.php, so create equivalent table locally.
        Schema::create('price_records', function (Blueprint $table) {
            $table->id();
            $table->foreignId('commodity_id')->constrained('commodities')->restrictOnDelete();
            $table->foreignId('market_id')->constrained('markets')->restrictOnDelete();
            $table->date('price_date');
            $table->decimal('price', 14, 2);
            $table->string('source_name', 150);
            $table->foreignId('data_import_id')->nullable()->constrained('data_imports')->nullOnDelete();
            $table->timestamps();
            $table->unique(['commodity_id', 'market_id', 'price_date'], 'price_records_unique_daily_price');
        });
    }

    public function test_user_forecast_horizon_is_validated_persisted_and_used_as_chart_default(): void
    {
        $user = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $other = User::factory()->create(['role' => 'user', 'is_active' => true]);
        Commodity::create(['code' => 'CABAI_RAWIT', 'name' => 'Cabai Rawit Merah', 'unit' => 'kg', 'is_active' => true]);

        $this->actingAs($user)->putJson('/pengaturan', ['forecast_horizon' => 7])
            ->assertOk()->assertJsonPath('forecast_horizon', 7);
        $this->assertSame(7, $user->fresh()->forecast_horizon);
        $this->assertSame(3, $other->fresh()->forecast_horizon);

        $this->actingAs($user)->get('/komoditas/CABAI_RAWIT')
            ->assertOk()->assertSee('data-initial-horizon="7"', false);
        $this->actingAs($user)->get('/komoditas/CABAI_RAWIT/prakiraan')
            ->assertOk()->assertSee('data-initial-horizon="7"', false);
        $this->actingAs($user)->get('/komoditas/CABAI_RAWIT/prakiraan?horizon=3')
            ->assertOk()->assertSee('data-initial-horizon="3"', false);
        $this->actingAs($user)->get('/pengaturan')
            ->assertOk()->assertSee('<option value="7" selected', false);

        $this->actingAs($user)->putJson('/pengaturan', ['forecast_horizon' => 3])
            ->assertOk()->assertJsonPath('forecast_horizon', 3);
        $this->assertSame(3, $user->fresh()->forecast_horizon);

        $this->actingAs($user)->putJson('/pengaturan', ['forecast_horizon' => 5])
            ->assertUnprocessable();
        $this->assertSame(3, $user->fresh()->forecast_horizon);
    }

    public function test_admin_cannot_update_user_forecast_settings_or_escalate_role(): void
    {
        $admin = User::factory()->create(['role' => 'admin', 'is_active' => true]);
        $this->actingAs($admin)->putJson('/pengaturan', ['forecast_horizon' => 7])
            ->assertForbidden();
        $this->actingAs($admin)->putJson('/profil', ['owner_name' => 'Admin', 'business_name' => 'Usaha', 'email' => $admin->email, 'phone' => '', 'role' => 'user', 'is_active' => false])
            ->assertForbidden();
        $this->assertSame('admin', $admin->fresh()->role);
        $this->assertTrue($admin->fresh()->is_active);
    }

    public function test_dashboard_and_profile_render_authenticated_user_identity_without_dummy_name(): void
    {
        $user = User::factory()->create([
            'name' => 'Siti Rahma',
            'business_name' => 'Warung Berkah',
            'email' => 'siti@warungberkah.id',
            'role' => 'user',
            'is_active' => true,
        ]);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertStatus(200)
            ->assertSee('Siti Rahma')
            ->assertSee('Warung Berkah')
            ->assertDontSee('Dapur Bu Tya');

        $this->actingAs($user)
            ->get('/profil')
            ->assertStatus(200)
            ->assertSee('Siti Rahma')
            ->assertSee('Warung Berkah')
            ->assertSee('siti@warungberkah.id')
            ->assertDontSee('Dapur Bu Tya');
    }

    public function test_dashboard_and_commodity_detail_read_actual_database_prices_consistently(): void
    {
        $user = User::factory()->create(['role' => 'user', 'is_active' => true]);

        $commodity = Commodity::create([
            'code' => 'CABAI_RAWIT',
            'name' => 'Cabai Rawit Merah',
            'unit' => 'kg',
            'is_active' => true,
        ]);
        $emptyCommodity = Commodity::create([
            'code' => 'BAWANG_PUTIH',
            'name' => 'Bawang Putih Kating',
            'unit' => 'kg',
            'is_active' => true,
        ]);
        $market = Market::create([
            'code' => 'PASAR_TURI',
            'name' => 'Pasar Turi Surabaya',
            'city' => 'Surabaya',
            'province' => 'Jawa Timur',
            'scope_type' => 'market',
            'is_active' => true,
        ]);

        PriceRecord::create([
            'commodity_id' => $commodity->id,
            'market_id' => $market->id,
            'price_date' => '2026-11-26',
            'price' => 48000.00,
            'source_name' => 'Panel Harga Pangan',
        ]);
        PriceRecord::create([
            'commodity_id' => $commodity->id,
            'market_id' => $market->id,
            'price_date' => '2026-11-27',
            'price' => 52000.00,
            'source_name' => 'Panel Harga Pangan',
        ]);

        $this->actingAs($user)
            ->get('/dashboard')
            ->assertStatus(200)
            ->assertSee('DATA AKTUAL')
            ->assertSee('Cabai Rawit Merah')
            ->assertSee('Rp52.000')
            ->assertSee('Pasar Turi Surabaya')
            ->assertSee('naik Rp4.000 dari sebelumnya (+8,3%)')
            ->assertSee('Bawang Putih Kating')
            ->assertSee('Harga belum tersedia');

        $this->actingAs($user)
            ->get('/komoditas/CABAI_RAWIT')
            ->assertStatus(200)
            ->assertSee('Cabai Rawit Merah')
            ->assertSee('Rp52.000')
            ->assertSee('Pasar Turi Surabaya')
            ->assertSee('Proyeksi belum tersedia');

        $this->actingAs($user)
            ->get('/komoditas/BAWANG_PUTIH')
            ->assertStatus(200)
            ->assertSee('Grafik belum tersedia')
            ->assertSee('Proyeksi belum tersedia');

        $this->actingAs($user)
            ->get('/komoditas/KODE_TIDAK_ADA')
            ->assertStatus(404);
    }

    public function test_authenticated_user_can_update_and_view_own_watchlist_only(): void
    {
        $owner = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $otherUser = User::factory()->create(['role' => 'user', 'is_active' => true]);

        $cabai = Commodity::create([
            'code' => 'CABAI_RAWIT',
            'name' => 'Cabai Rawit Merah',
            'unit' => 'kg',
            'is_active' => true,
        ]);
        $telur = Commodity::create([
            'code' => 'TELUR_AYAM',
            'name' => 'Telur Ayam Ras',
            'unit' => 'kg',
            'is_active' => true,
        ]);

        // Empty selection is rejected
        $this->actingAs($owner)
            ->putJson('/pengaturan/pantauan', ['commodity_codes' => []])
            ->assertStatus(422)
            ->assertJsonValidationErrors('commodity_codes');

        // Owner updates watchlist to TELUR_AYAM only
        $this->actingAs($owner)
            ->putJson('/pengaturan/pantauan', ['commodity_codes' => ['TELUR_AYAM']])
            ->assertStatus(200)
            ->assertJsonPath('tracked_codes', ['TELUR_AYAM']);

        $this->assertDatabaseHas('user_watchlists', [
            'user_id' => $owner->id,
            'commodity_id' => $telur->id,
        ]);
        $this->assertDatabaseMissing('user_watchlists', [
            'user_id' => $owner->id,
            'commodity_id' => $cabai->id,
        ]);

        // Other user's watchlist remains unaffected
        $this->assertDatabaseMissing('user_watchlists', [
            'user_id' => $otherUser->id,
            'commodity_id' => $telur->id,
        ]);

        // Owner sees updated watchlist on /profil
        $this->actingAs($owner)
            ->get('/profil')
            ->assertStatus(200)
            ->assertSee('Telur Ayam Ras');
    }

    public function test_authenticated_user_can_update_profile_with_validation_and_cannot_escalate_role(): void
    {
        $otherUser = User::factory()->create(['email' => 'taken@belipas.test']);
        $user = User::factory()->create([
            'name' => 'Pemilik Lama',
            'business_name' => 'Warung Lama',
            'email' => 'lama@belipas.test',
            'phone' => null,
            'role' => 'user',
            'is_active' => true,
        ]);

        // Invalid email and phone rejected
        $this->actingAs($user)
            ->putJson('/profil', [
                'business_name' => 'Warung Baru',
                'owner_name' => 'Pemilik Baru',
                'email' => 'bukan-email',
                'phone' => '123',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors(['email', 'phone']);

        // Duplicate email rejected
        $this->actingAs($user)
            ->putJson('/profil', [
                'business_name' => 'Warung Baru',
                'owner_name' => 'Pemilik Baru',
                'email' => $otherUser->email,
                'phone' => '081234567890',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email');

        // Valid update succeeds and ignores any role / is_active escalation fields
        $this->actingAs($user)
            ->putJson('/profil', [
                'business_name' => 'Warung Maju',
                'owner_name' => 'Siti Maju',
                'email' => 'maju@belipas.test',
                'phone' => '081234567890',
                'role' => 'admin',
                'is_active' => false,
            ])
            ->assertStatus(200)
            ->assertJsonPath('profile.business_name', 'Warung Maju')
            ->assertJsonPath('profile.owner_name', 'Siti Maju');

        $user->refresh();
        $this->assertSame('Warung Maju', $user->business_name);
        $this->assertSame('Siti Maju', $user->name);
        $this->assertSame('maju@belipas.test', $user->email);
        $this->assertSame('081234567890', $user->phone);
        $this->assertSame('user', $user->role);
        $this->assertTrue($user->is_active);
    }

    public function test_authenticated_user_can_update_password_after_verifying_current_password(): void
    {
        $user = User::factory()->create([
            'email' => 'pass@belipas.test',
            'password' => 'OldPass123',
            'role' => 'user',
            'is_active' => true,
        ]);

        // Wrong current password rejected
        $this->actingAs($user)
            ->putJson('/profil/password', [
                'current_password' => 'WrongPass123',
                'new_password' => 'NewPass123',
                'new_password_confirmation' => 'NewPass123',
            ])
            ->assertStatus(422)
            ->assertJsonValidationErrors('current_password');

        // Valid current password updates password hash
        $this->actingAs($user)
            ->putJson('/profil/password', [
                'current_password' => 'OldPass123',
                'new_password' => 'NewPass123',
                'new_password_confirmation' => 'NewPass123',
            ])
            ->assertStatus(200);

        $this->post('/logout');
        $this->post('/login', [
            'identity' => 'pass@belipas.test',
            'password' => 'NewPass123',
        ])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }
}
