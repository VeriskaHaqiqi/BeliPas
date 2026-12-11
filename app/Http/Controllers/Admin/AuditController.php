<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AdminActivity;
use App\Models\DataImport;
use App\Models\MlRun;
use Illuminate\View\View;

class AuditController extends Controller
{
    public function index(): View
    {
        return view('admin.audit.index', [
            'activities' => AdminActivity::with('actor')->latest('id')->paginate(20),
            'imports' => DataImport::with('uploader')->latest('id')->limit(20)->get(),
            'runs' => MlRun::latest('id')->limit(20)->get(),
        ]);
    }
}
