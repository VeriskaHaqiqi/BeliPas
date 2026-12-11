<?php

namespace Tests\Feature\Admin;

use App\Models\AdminActivity;
use App\Models\Commodity;
use App\Models\DataImport;
use App\Models\Market;
use App\Models\User;
use App\Services\Admin\ForecastHealthService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Process;
use Tests\TestCase;

class AdminOperationsTest extends TestCase
{
    use RefreshDatabase;

    private string $release;

    protected function setUp(): void
    {
        parent::setUp();
        $this->withoutVite();
        $this->release = storage_path('framework/testing/release-'.bin2hex(random_bytes(6)));
        File::makeDirectory($this->release.'/models/CABAI__JATIM', 0755, true);
        file_put_contents($this->release.'/models/CABAI__JATIM/metadata.json', '{}');
        $files = ['models/CABAI__JATIM/metadata.json' => hash('sha256', '{}')];
        foreach (range(1, 7) as $horizon) {
            file_put_contents($this->release.'/models/CABAI__JATIM/h'.$horizon.'.json', '{}');
            $files['models/CABAI__JATIM/h'.$horizon.'.json'] = hash('sha256', '{}');
        }
        file_put_contents($this->release.'/release.json', json_encode([
            'schema' => 'belipas.model-release.v1', 'model_version' => 'test-only',
            'files' => $files,
            'series' => [['commodity_code' => 'CABAI', 'market_code' => 'JATIM', 'unit' => 'kg', 'source_name' => 'Sumber Tim Terverifikasi', 'market_scope_type' => 'province']],
        ]));
        config(['belipas.ml.training_path' => $this->release]);
        Commodity::create(['code' => 'CABAI', 'name' => 'Cabai', 'unit' => 'kg', 'is_active' => true]);
        Market::create(['code' => 'JATIM', 'name' => 'Jawa Timur', 'scope_type' => 'province', 'is_active' => true]);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->release);
        parent::tearDown();
    }

    private function admin(string $role = 'super'): User
    {
        return User::factory()->create(['role' => 'admin', 'admin_role' => $role, 'is_active' => true]);
    }

    private function csv(string $rows): UploadedFile
    {
        return UploadedFile::fake()->createWithContent('operational.csv', "date,commodity_code,market_code,price,unit,source_name\n".$rows);
    }

    private function row(string $date = '2026-11-01'): string
    {
        return $date.',CABAI,JATIM,10000.50,kg,Sumber Tim Terverifikasi';
    }

    public function test_import_persists_real_rows_and_actor_and_can_be_read_by_user(): void
    {
        $admin = $this->admin('data_ml');
        $this->actingAs($admin)->post(route('admin.prices.import'), ['csv' => $this->csv($this->row())])->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('price_records', ['price' => 10000.50, 'source_name' => 'Sumber Tim Terverifikasi']);
        $this->assertDatabaseHas('data_imports', ['uploaded_by' => $admin->id, 'status' => 'success', 'inserted_rows' => 1]);
        $this->assertDatabaseHas('admin_activities', ['actor_id' => $admin->id, 'action' => 'admin.prices.import']);
        $this->actingAs(User::factory()->create(['role' => 'user', 'is_active' => true]))->get('/komoditas/CABAI')->assertOk()->assertSee('10.000');
    }

    public function test_invalid_rows_rollback_the_entire_file_and_explain_errors(): void
    {
        $invalid = [
            '2026-02-30,CABAI,JATIM,10,kg,Sumber Tim Terverifikasi',
            '2099-01-01,CABAI,JATIM,10,kg,Sumber Tim Terverifikasi',
            '2026-10-01,CABAI,JATIM,-1,kg,Sumber Tim Terverifikasi',
            '2026-10-01,CABAI,JATIM,NaN,kg,Sumber Tim Terverifikasi',
            '2026-10-01,CABAI,JATIM,10,liter,Sumber Tim Terverifikasi',
            '2026-10-01,CABAI,JATIM,10,kg,Sumber Berbeda',
            '2026-10-01,UNKNOWN,JATIM,10,kg,Sumber Tim Terverifikasi',
            '2026-10-01,CABAI,UNKNOWN,10,kg,Sumber Tim Terverifikasi',
            '2026-10-01,CABAI,JATIM,10.123,kg,Sumber Tim Terverifikasi',
        ];
        $this->actingAs($this->admin());
        foreach ($invalid as $row) {
            $this->post(route('admin.prices.import'), ['csv' => $this->csv($this->row()."\n".$row)])->assertRedirect()->assertSessionHas('error');
            $this->assertDatabaseCount('price_records', 0);
            $this->assertSame('failed', DataImport::latest('id')->first()->status);
            $this->assertStringContainsString('Baris 3:', DataImport::latest('id')->first()->error_summary);
        }
    }

    public function test_duplicates_within_file_and_against_database_never_overwrite_prices(): void
    {
        $this->actingAs($this->admin());
        $this->post(route('admin.prices.import'), ['csv' => $this->csv($this->row()."\n".$this->row())])->assertSessionHas('error');
        $this->assertDatabaseCount('price_records', 0);
        $this->post(route('admin.prices.import'), ['csv' => $this->csv($this->row())])->assertSessionHas('success');
        $this->post(route('admin.prices.import'), ['csv' => $this->csv($this->row())])->assertSessionHas('error');
        $this->assertDatabaseCount('price_records', 1);
    }

    public function test_bad_header_empty_file_and_missing_or_corrupt_release_fail_closed(): void
    {
        $this->actingAs($this->admin());
        foreach (['wrong,header', "date,commodity_code,market_code,price,unit,source_name\n"] as $text) {
            $this->post(route('admin.prices.import'), ['csv' => UploadedFile::fake()->createWithContent('x.csv', $text)])->assertSessionHas('error');
        }
        file_put_contents($this->release.'/models/CABAI__JATIM/metadata.json', 'changed');
        $this->post(route('admin.prices.import'), ['csv' => $this->csv($this->row())])->assertSessionHas('error');
        config(['belipas.ml.training_path' => null]);
        $this->post(route('admin.prices.import'), ['csv' => $this->csv($this->row())])->assertSessionHas('error');
        $this->assertDatabaseCount('price_records', 0);
    }

    public function test_role_permissions_are_enforced_on_direct_requests(): void
    {
        foreach (['super', 'data_ml', 'support'] as $role) {
            $this->actingAs($this->admin($role));
            foreach (['admin.prices.index', 'admin.ml.forecasts', 'admin.audit.index'] as $route) {
                $this->get(route($route))->assertOk();
            }
            $response = $this->get(route('admin.accounts.index'));
            $role === 'super' ? $response->assertOk() : $response->assertForbidden();
            $response = $this->get(route('admin.users.index'));
            $role === 'data_ml' ? $response->assertForbidden() : $response->assertOk();
            $response = $this->get(route('admin.commodities.create'));
            $role === 'support' ? $response->assertForbidden() : $response->assertOk();
        }
        $this->actingAs($this->admin('support'))->post(route('admin.prices.import'), ['csv' => $this->csv($this->row())])->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'user', 'is_active' => true]))->get(route('admin.prices.index'))->assertForbidden();
        $this->actingAs(User::factory()->create(['role' => 'admin', 'is_active' => false]))->get(route('admin.users.index'))->assertForbidden();
    }

    public function test_support_can_deactivate_user_but_cannot_edit_admin_or_elevate_roles(): void
    {
        $user = User::factory()->create(['role' => 'user', 'is_active' => true]);
        $admin = $this->admin();
        $this->actingAs($this->admin('support'));
        $this->patch(route('admin.users.update', $user), ['is_active' => false, 'admin_role' => 'super'])->assertSessionHasErrors('admin_role');
        $this->patch(route('admin.users.update', $admin), ['is_active' => false])->assertNotFound();
        $this->patch(route('admin.users.update', $user), ['is_active' => false])->assertRedirect();
        $this->assertFalse($user->fresh()->is_active);
        $this->actingAs($user->fresh())->get('/dashboard')->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_super_admin_can_change_other_admin_but_cannot_demote_self(): void
    {
        $super = $this->admin();
        $other = $this->admin();
        $this->actingAs($super)->patch(route('admin.accounts.update', $other), ['is_active' => true, 'admin_role' => 'data_ml'])->assertRedirect();
        $this->assertSame('data_ml', $other->fresh()->admin_role);
        $this->patch(route('admin.accounts.update', $super), ['is_active' => false, 'admin_role' => 'support'])->assertUnprocessable();
        $this->assertTrue($super->fresh()->is_active);
        $this->assertStringNotContainsString('password', AdminActivity::latest('id')->first()->toJson());
    }

    public function test_import_history_audit_search_and_template_render(): void
    {
        $this->actingAs($this->admin());
        $this->post(route('admin.prices.import'), ['csv' => $this->csv($this->row())]);
        $this->get(route('admin.prices.index'))->assertOk()->assertSee('operational.csv');
        $this->get(route('admin.audit.index'))->assertOk()->assertSee('admin.prices.import');
        $this->get(route('admin.prices.template'))->assertDownload('belipas-operational-template.csv');
        User::factory()->create(['name' => 'Toko Unik']);
        $this->get(route('admin.users.index', ['search' => 'toko unik']))->assertOk()->assertSee('Toko Unik');
    }

    public function test_batch_uses_release_source_and_records_success_and_failure_without_touching_prices(): void
    {
        $this->actingAs($this->admin())->post(route('admin.prices.import'), ['csv' => $this->csv($this->row(now('Asia/Jakarta')->format('Y-m-d')))]);
        config(['belipas.ml.mode' => 'batch']);
        Process::fake(function ($process) {
            $this->assertStringContainsString('Sumber Tim Terverifikasi', file_get_contents($process->command[3]));

            return Process::result(output: 'fixture-only batch success');
        });
        $this->artisan('ml:refresh')->assertSuccessful();
        $this->assertDatabaseHas('ml_runs', ['status' => 'success']);
        Process::assertRan(fn ($process) => in_array('--data', $process->command, true));
        $this->assertDatabaseCount('price_records', 1);
        config(['belipas.ml.mode' => 'unconfigured']);
        $this->artisan('ml:refresh')->assertFailed();
        $this->assertDatabaseHas('ml_runs', ['status' => 'failed']);
    }

    public function test_super_can_create_admin_with_hashed_password_and_support_cannot(): void
    {
        $payload = ['name' => 'Admin Baru', 'email' => 'NEW@example.test', 'password' => 'PrivatePassword123!',
            'password_confirmation' => 'PrivatePassword123!', 'admin_role' => 'data_ml'];
        $this->actingAs($this->admin('support'))->post(route('admin.accounts.store'), $payload)->assertForbidden();
        $this->actingAs($this->admin())->post(route('admin.accounts.store'), $payload)->assertSessionHas('success');
        $account = User::where('email', 'new@example.test')->firstOrFail();
        $this->assertSame('admin', $account->role);
        $this->assertTrue(Hash::check($payload['password'], $account->password));
        $this->assertStringNotContainsString($payload['password'], AdminActivity::latest('id')->first()->toJson());
        $this->post(route('admin.accounts.store'), $payload)->assertSessionHasErrors('email');
    }

    public function test_catalog_identity_with_recorded_prices_cannot_be_reinterpreted(): void
    {
        $this->actingAs($this->admin())->post(route('admin.prices.import'), ['csv' => $this->csv($this->row())]);
        $commodity = Commodity::first();
        $market = Market::first();
        $this->put(route('admin.commodities.update', $commodity), ['code' => $commodity->code, 'name' => $commodity->name, 'unit' => 'liter', 'is_active' => true])->assertSessionHasErrors('code');
        $this->put(route('admin.markets.update', $market), ['code' => $market->code, 'name' => $market->name, 'scope_type' => 'market', 'is_active' => true])->assertSessionHasErrors('code');
        $this->assertSame('kg', $commodity->fresh()->unit);
        $this->assertSame('province', $market->fresh()->scope_type);
    }

    public function test_release_evaluation_and_missing_series_render_without_live_forecasts(): void
    {
        $this->actingAs($this->admin());
        $this->get(route('admin.ml.evaluations'))->assertOk()->assertSee('test-only')->assertSee('Tidak dicatat');
        $this->get(route('admin.ml.forecasts'))->assertOk()->assertSee('CABAI')->assertSee('Belum tersedia');
        $this->assertDatabaseCount('price_records', 0);
    }

    public function test_corrupt_stale_and_missing_bundles_have_distinct_diagnostics(): void
    {
        $path = $this->release.'/bundle.json';
        config(['belipas.ml.mode' => 'batch', 'belipas.ml.bundle_path' => $path]);
        $health = app(ForecastHealthService::class);
        $this->assertSame('Bundle tidak tersedia', $health->status());
        file_put_contents($path, '{invalid');
        $this->assertStringContainsString('rusak', $health->status());
        file_put_contents($path, json_encode(['schema' => 'belipas.forecast-bundle.v1', 'series' => [], 'mode' => 'live', 'generated_at' => now()->subDays(5)->toIso8601String()]));
        $this->assertSame('Bundle stale / kedaluwarsa', $health->status());
    }
}
