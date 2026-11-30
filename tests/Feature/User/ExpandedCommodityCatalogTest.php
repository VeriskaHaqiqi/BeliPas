<?php

namespace Tests\Feature\User;

use App\Models\Commodity;
use App\Models\User;
use App\Services\UserMarketDataService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class ExpandedCommodityCatalogTest extends TestCase
{
    use RefreshDatabase;

    public function test_expanded_catalog_keeps_distinct_variants_categories_and_food_photos(): void
    {
        $user = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $names = [
            'Beras Kualitas Bawah I', 'Beras Kualitas Bawah II', 'Beras Kualitas Medium I',
            'Beras Kualitas Medium II', 'Beras Kualitas Super I', 'Beras Kualitas Super II',
            'Daging Ayam Ras Segar', 'Daging Sapi Kualitas 1', 'Daging Sapi Kualitas 2',
            'Telur Ayam Ras Segar', 'Bawang Merah Ukuran Sedang', 'Bawang Putih Ukuran Sedang',
            'Cabai Merah Besar', 'Cabai Merah Keriting', 'Cabai Rawit Hijau', 'Cabai Rawit Merah',
            'Minyak Goreng Curah', 'Minyak Goreng Kemasan Bermerk 1', 'Minyak Goreng Kemasan Bermerk 2',
            'Gula Pasir Kualitas Premium', 'Gula Pasir Lokal',
        ];
        foreach ($names as $name) {
            Commodity::create([
                'code' => strtoupper(str_replace(' ', '_', $name)),
                'name' => $name,
                'unit' => str_starts_with($name, 'Minyak') ? 'liter' : 'kg',
                'is_active' => true,
            ]);
        }

        $dashboard = $this->actingAs($user)->get('/dashboard')->assertOk();
        $this->assertSame(21, substr_count($dashboard->getContent(), 'data-bp-commodity-photo'));
        foreach (['beras', 'daging-sapi', 'gula-pasir', 'bawang', 'cabai', 'minyak-goreng', 'ayam', 'telur'] as $filter) {
            $dashboard->assertSee('data-category-filter="'.$filter.'"', false);
        }
        foreach ($names as $name) {
            $dashboard->assertSee($name);
        }

        foreach ([
            ['BERAS_KUALITAS_MEDIUM_I', 'Beras', 'beras.jpg'],
            ['DAGING_SAPI_KUALITAS_1', 'Daging Sapi', 'sapi.jpg'],
            ['GULA_PASIR_LOKAL', 'Gula Pasir', 'gula.jpg'],
            ['BAWANG_PUTIH_UKURAN_SEDANG', 'Bawang', 'bawang-putih.jpg'],
        ] as [$code, $category, $photo]) {
            $this->assertSame($category, UserMarketDataService::detail($code)['category']);
            foreach (['/komoditas/'.$code, '/komoditas/'.$code.'/prakiraan', '/rekomendasi'] as $url) {
                $this->actingAs($user)->get($url)->assertOk()
                    ->assertSee('images/belipas-beranda/'.$photo, false);
            }
        }
        $this->actingAs($user)->get('/komoditas/BERAS_KUALITAS_MEDIUM_I/prakiraan')
            ->assertSee('Beras Kualitas Bawah I')
            ->assertSee('Minyak Goreng Kemasan Bermerk 2')
            ->assertSee('Gula Pasir Kualitas Premium');
    }
}
