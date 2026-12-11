<?php

namespace App\Console\Commands;

use App\Models\AdminActivity;
use App\Models\Commodity;
use App\Models\Market;
use App\Models\PriceRecord;
use App\Models\User;
use App\Services\Admin\ModelReleaseService;
use App\Services\Admin\PriceCsvImportService;
use Illuminate\Console\Command;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

class PrepareLocalV2 extends Command
{
    protected $signature = 'belipas:prepare-local-v2 {--csv= : Private observed_v2.csv path} {--as-of=2026-11-27}';

    protected $description = 'Prepare the dedicated local SQLite v2 rehearsal, without modifying external databases';

    public function handle(ModelReleaseService $releases, PriceCsvImportService $imports): int
    {
        $expected = storage_path('app/private/local-v2.sqlite');
        if (! app()->environment('local') || config('database.default') !== 'sqlite'
            || realpath((string) config('database.connections.sqlite.database')) !== realpath($expected)
            || ! is_file($expected) || filled(config('database.connections.sqlite.url'))) {
            $this->error('Only the dedicated local storage/app/private/local-v2.sqlite database is permitted.');

            return self::FAILURE;
        }
        $release = $releases->read();
        $csv = $this->option('csv');
        if ($release['model_version'] !== 'belipas-xgb-v2' || ! is_string($csv) || ! is_file($csv)
            || ! hash_equals($release['input_sha256'], hash_file('sha256', $csv))) {
            $this->error('The original v2 CSV and matching v2 release are required.');

            return self::FAILURE;
        }
        if (PriceRecord::exists() || User::whereIn('email', ['tya@belipas.local', 'umkm@belipas.local'])->exists()) {
            $this->error('Local rehearsal is already populated. Open the app; do not re-import or reset accounts.');

            return self::FAILURE;
        }
        foreach ($release['series'] as $series) {
            Commodity::firstOrCreate(['code' => $series['commodity_code']], ['name' => Str::title(str_replace('_', ' ', $series['commodity_code'])), 'unit' => $series['unit'], 'is_active' => true]);
            Market::firstOrCreate(['code' => $series['market_code']], ['name' => 'Pasar Tradisional Jawa Timur (Agregat)', 'province' => 'Jawa Timur', 'scope_type' => $series['market_scope_type'], 'is_active' => true]);
        }
        $access = "BeliPas — akun percobaan lokal saja\nURL: http://127.0.0.1:8012/login\nData: 27 November 2026, REPLAY HISTORIS\n\n";
        foreach (['admin' => ['tya@belipas.local', 'Tya Lokal'], 'user' => ['umkm@belipas.local', 'UMKM Lokal']] as $role => [$email, $name]) {
            $password = Str::password(24);
            $account = new User;
            $account->forceFill(['email' => $email, 'name' => $name, 'password' => $password, 'role' => $role, 'admin_role' => 'super', 'is_active' => true])->save();
            if ($role === 'admin') {
                $admin = $account;
            }
            $access .= strtoupper($role)."\nEmail: ".$email."\nPassword: ".$password."\n\n";
        }
        file_put_contents(storage_path('app/private/AKUN_LOKAL.txt'), $access);
        $import = $imports->import(new UploadedFile($csv, 'observed_v2.csv', 'text/csv', null, true), $admin->id);
        if ($import->status !== 'success') {
            $this->error($import->error_summary);

            return self::FAILURE;
        }
        AdminActivity::create(['actor_id' => $admin->id, 'action' => 'local.v2.setup', 'details' => ['import_id' => $import->id, 'inserted_rows' => $import->inserted_rows]]);
        $result = $this->call('ml:refresh', ['--historical-replay' => true, '--as-of' => $this->option('as-of')]);
        if ($result !== self::SUCCESS) {
            return self::FAILURE;
        }
        $this->info('Local v2 ready. Credentials are in storage/app/private/AKUN_LOKAL.txt. No GitHub or Supabase writes.');

        return self::SUCCESS;
    }
}
