<?php

namespace Tests\Feature\User;

use App\Models\Commodity;
use App\Models\Market;
use App\Models\PriceRecord;
use App\Models\User;
use App\Services\UserMarketDataService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class CommodityPhotoTest extends TestCase
{
    use RefreshDatabase;

    public function test_eggs_with_ayam_in_the_name_keep_egg_photos_on_all_user_pages(): void
    {
        $user = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $egg = Commodity::create([
            'code' => 'TELUR_AYAM_RAS_SEGAR',
            'name' => 'Telur Ayam Ras Segar',
            'unit' => 'kg',
            'is_active' => true,
        ]);
        $chicken = Commodity::create([
            'code' => 'DAGING_AYAM_RAS_SEGAR',
            'name' => 'Daging Ayam Ras Segar',
            'unit' => 'kg',
            'is_active' => true,
        ]);
        $market = Market::create([
            'code' => 'JATIM_TRADISIONAL',
            'name' => 'Pasar Tradisional Jawa Timur (Agregat)',
            'province' => 'Jawa Timur',
            'scope_type' => 'province',
            'is_active' => true,
        ]);
        PriceRecord::create([
            'commodity_id' => $egg->id,
            'market_id' => $market->id,
            'price_date' => '2026-11-27',
            'price' => 23450,
            'source_name' => 'PIHPS Bank Indonesia',
        ]);

        $eggDetail = UserMarketDataService::detail($egg->code);
        $this->assertSame('Telur', $eggDetail['category']);
        $this->assertSame('dashboard-eggs.svg', $eggDetail['icon']);
        $this->assertSame('Ayam', UserMarketDataService::detail($chicken->code)['category']);

        foreach (['/dashboard', '/komoditas/'.$egg->code, '/komoditas/'.$egg->code.'/prakiraan', '/rekomendasi'] as $url) {
            $this->actingAs($user)->get($url)
                ->assertOk()
                ->assertSee('Telur Ayam Ras Segar')
                ->assertSee('images/belipas-beranda/telur.webp', false);
        }
    }
}
