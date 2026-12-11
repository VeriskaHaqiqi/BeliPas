<?php

namespace App\Services\Admin;

use App\Models\Commodity;
use App\Models\DataImport;
use App\Models\Market;
use App\Models\PriceRecord;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use RuntimeException;
use Throwable;

final class PriceCsvImportService
{
    public const HEADER = ['date', 'commodity_code', 'market_code', 'price', 'unit', 'source_name'];

    public function __construct(private readonly ModelReleaseService $releases) {}

    public function import(UploadedFile $file, int $actor): DataImport
    {
        $import = DataImport::create(['uploaded_by' => $actor, 'original_filename' => mb_substr(basename($file->getClientOriginalName()), 0, 255), 'status' => 'pending']);
        $handle = null;
        $rows = [];
        $errors = [];
        $total = 0;
        try {
            $release = $this->releases->read();
            $handle = fopen($file->getRealPath(), 'r');
            $header = fgetcsv($handle, 0, ',', '"', '');
            if (is_array($header)) {
                $header[0] = preg_replace('/^\xEF\xBB\xBF/', '', $header[0]);
            }
            if ($header !== self::HEADER) {
                throw new RuntimeException('Header CSV harus tepat: '.implode(',', self::HEADER));
            }
            $commodities = Commodity::where('is_active', true)->get()->keyBy('code');
            $markets = Market::where('is_active', true)->get()->keyBy('code');
            $seen = [];
            while (($cells = fgetcsv($handle, 0, ',', '"', '')) !== false) {
                if ($cells === [null]) {
                    continue;
                }
                $total++;
                if ($total > 50000) {
                    throw new RuntimeException('Maksimal 50.000 baris per impor.');
                }
                try {
                    if (count($cells) !== 6) {
                        throw new RuntimeException('Jumlah kolom tidak sesuai.');
                    }
                    $row = array_combine(self::HEADER, $cells);
                    $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $row['date']);
                    if (! $date || $date->format('Y-m-d') !== $row['date'] || $row['date'] > now('Asia/Jakarta')->format('Y-m-d')) {
                        throw new RuntimeException('Tanggal harus YYYY-MM-DD dan tidak boleh di masa depan.');
                    }
                    if (! preg_match('/^\d{1,12}(\.\d{1,2})?$/D', $row['price']) || (float) $row['price'] <= 0) {
                        throw new RuntimeException('Harga harus positif, tanpa pemisah ribuan, maksimal dua angka desimal.');
                    }
                    $commodity = $commodities->get($row['commodity_code']);
                    $market = $markets->get($row['market_code']);
                    $series = $this->releases->series($release, $row['commodity_code'], $row['market_code']);
                    if (! $commodity || ! $market || ! $series) {
                        throw new RuntimeException('Kode tidak aktif/tidak dikenal atau kombinasi seri tidak didukung model.');
                    }
                    if ($row['unit'] !== $commodity->unit || $row['unit'] !== $series['unit']
                        || $row['source_name'] !== $series['source_name'] || $market->scope_type !== $series['market_scope_type']) {
                        throw new RuntimeException('Satuan, sumber, atau cakupan pasar berbeda dari release. Jangan mengganti nama sumber untuk melewati validasi.');
                    }
                    $key = $commodity->id.'|'.$market->id.'|'.$row['date'];
                    if (isset($seen[$key]) || PriceRecord::where('commodity_id', $commodity->id)->where('market_id', $market->id)->whereDate('price_date', $row['date'])->exists()) {
                        throw new RuntimeException('Duplikat tanggal + komoditas + pasar. Harga lama tidak ditimpa otomatis.');
                    }
                    if (PriceRecord::where('commodity_id', $commodity->id)->where('market_id', $market->id)->where('source_name', '!=', $row['source_name'])->exists()) {
                        throw new RuntimeException('Sumber berbeda dari riwayat seri yang sudah tersimpan.');
                    }
                    $seen[$key] = true;
                    $rows[] = ['commodity_id' => $commodity->id, 'market_id' => $market->id, 'price_date' => $row['date'], 'price' => $row['price'], 'source_name' => $row['source_name'], 'data_import_id' => $import->id, 'created_at' => now(), 'updated_at' => now()];
                } catch (RuntimeException $error) {
                    if (count($errors) < 20) {
                        $errors[] = 'Baris '.($total + 1).': '.$error->getMessage();
                    }
                }
            }
            if ($total === 0 || $errors !== []) {
                throw new RuntimeException($total === 0 ? 'CSV tidak memiliki baris data.' : implode("\n", $errors));
            }
            DB::transaction(function () use ($rows, $import, $total) {
                foreach (array_chunk($rows, 100) as $chunk) {
                    PriceRecord::insert($chunk);
                }
                $import->update(['status' => 'success', 'total_rows' => $total, 'inserted_rows' => $total, 'completed_at' => now()]);
            });
        } catch (Throwable $error) {
            report($error);
            $import->update(['status' => 'failed', 'total_rows' => $total, 'inserted_rows' => 0, 'rejected_rows' => $total,
                'error_summary' => $error instanceof RuntimeException ? $error->getMessage() : 'Impor gagal. Periksa format CSV atau log sistem; tidak ada harga yang disimpan.', 'completed_at' => now()]);
        } finally {
            if (is_resource($handle)) {
                fclose($handle);
            }
        }

        return $import->fresh();
    }
}
