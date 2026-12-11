<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class AccountManagementController extends Controller
{
    public function store(Request $request): RedirectResponse
    {
        if (is_string($request->input('email'))) {
            $request->merge(['email' => strtolower(trim($request->input('email')))]);
        }
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'email' => ['required', 'email', 'max:255', Rule::unique('users', 'email')],
            'password' => ['required', 'string', 'min:12', 'confirmed'],
            'admin_role' => ['required', Rule::in(['super', 'data_ml', 'support'])],
        ]);
        $account = new User;
        $account->forceFill([...$data, 'email' => strtolower(trim($data['email'])), 'role' => 'admin', 'is_active' => true])->save();
        $request->attributes->set('audit_changes', ['account_id' => $account->id, 'role' => $account->admin_role, 'is_active' => true]);

        return back()->with('success', 'Admin berhasil ditambahkan. Sampaikan kredensial secara privat.');
    }

    public function index(Request $request): View
    {
        $admins = $request->routeIs('admin.accounts.*');
        $query = User::where('role', $admins ? 'admin' : 'user');
        $search = mb_substr(trim((string) $request->query('search')), 0, 150);
        if ($search !== '') {
            $query->where(fn ($q) => $q->whereLike('name', '%'.$search.'%')->orWhereLike('email', '%'.$search.'%')->orWhereLike('business_name', '%'.$search.'%'));
        }
        if (in_array($request->query('status'), ['active', 'inactive'], true)) {
            $query->where('is_active', $request->query('status') === 'active');
        }

        return view('admin.accounts.index', ['accounts' => $query->orderBy('name')->paginate(15)->withQueryString(), 'admins' => $admins, 'search' => $search]);
    }

    public function update(Request $request, User $account): RedirectResponse
    {
        $admins = $request->routeIs('admin.accounts.*');
        abort_unless($account->role === ($admins ? 'admin' : 'user'), 404);
        abort_if($account->id === $request->user()->id, 422, 'Akun sendiri tidak dapat diubah melalui manajemen akun.');
        $data = $request->validate([
            'is_active' => ['required', 'boolean'],
            'admin_role' => [$admins ? 'required' : 'prohibited', Rule::in(['super', 'data_ml', 'support'])],
        ]);
        DB::transaction(function () use ($data, $account, $admins) {
            // Lock the same ordered set for concurrent Super Admin changes.
            if ($admins) {
                $super = User::where('role', 'admin')->where('admin_role', 'super')->where('is_active', true)->orderBy('id')->lockForUpdate()->get();
                abort_if($account->admin_role === 'super' && $account->is_active && $super->count() <= 1
                    && (! $data['is_active'] || $data['admin_role'] !== 'super'), 422, 'Super Admin aktif terakhir harus dipertahankan.');
            }
            $account->forceFill($data)->save();
        });
        $request->attributes->set('audit_changes', ['account_id' => $account->id, 'is_active' => $account->is_active,
            'admin_role' => $admins ? $account->admin_role : null]);

        return back()->with('success', 'Akun berhasil diperbarui.');
    }
}
