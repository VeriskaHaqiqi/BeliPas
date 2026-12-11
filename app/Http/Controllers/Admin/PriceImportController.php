<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\DataImport;
use App\Models\PriceRecord;
use App\Services\Admin\ModelReleaseService;
use App\Services\Admin\PriceCsvImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PriceImportController extends Controller
{
    public function index(ModelReleaseService $releases): View
    {
        $release = null;
        $releaseError = null;
        try {
            $release = $releases->read();
        } catch (\Throwable $error) {
            $releaseError = $error->getMessage();
        }

        return view('admin.prices.index', [
            'imports' => DataImport::with('uploader')->latest('id')->paginate(10),
            'prices' => PriceRecord::with(['commodity', 'market'])->orderByDesc('price_date')->limit(20)->get(),
            'release' => $release, 'releaseError' => $releaseError,
        ]);
    }

    public function store(Request $request, PriceCsvImportService $service): RedirectResponse
    {
        $request->validate(['csv' => ['required', 'file', 'max:10240', 'extensions:csv,txt']]);
        $import = $service->import($request->file('csv'), $request->user()->id);

        return back()->with($import->status === 'success' ? 'success' : 'error', $import->status === 'success'
            ? 'Impor berhasil: '.$import->inserted_rows.' baris. Forecast dapat diperbarui setelah seluruh data release lengkap.'
            : 'Impor #'.$import->id.' gagal. Tidak ada harga yang disimpan. Lihat riwayat impor.');
    }

    public function template(): StreamedResponse
    {
        return response()->streamDownload(function () {
            $stream = fopen('php://output', 'w');
            fputcsv($stream, PriceCsvImportService::HEADER, ',', '"', '');
            fclose($stream);
        }, 'belipas-operational-template.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
