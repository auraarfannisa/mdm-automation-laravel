<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;

class UserController extends Controller
{
    // Menampilkan daftar pengguna
    public function index(Request $request)
    {
        $users = User::query()
            ->when($request->search, function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('name', 'ILIKE', "%{$search}%")
                      ->orWhere('username', 'ILIKE', "%{$search}%");
                });
            })
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        return view('users.index', compact('users'));
    }

    // Menampilkan form tambah pengguna
    public function create()
    {
        return view('users.create');
    }

    // Menyimpan pengguna baru
    public function store(Request $request)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => ['required', 'string', 'max:255', 'alpha_dash', 'unique:users,username'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
            'role' => ['required', Rule::in(['Admin', 'User'])],
            'can_manage_master_data' => ['nullable', 'boolean'],
        ]);

        User::create([
            'name' => $validated['name'],
            'username' => $validated['username'],
            'password' => Hash::make($validated['password']),
            'role' => $validated['role'],
            'can_manage_master_data' => $validated['role'] === 'Admin'
                ? true
                : $request->boolean('can_manage_master_data'),
        ]);

        return redirect()
            ->route('users.index')
            ->with('success', 'Pengguna berhasil ditambahkan.');
    }

    // Menampilkan form edit pengguna
    public function edit(User $manajemen_pengguna)
    {
        return view('users.edit', [
            'user' => $manajemen_pengguna,
        ]);
    }

    // Memperbarui pengguna
    public function update(Request $request, User $manajemen_pengguna)
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'username' => [
                'required',
                'string',
                'max:255',
                'alpha_dash',
                Rule::unique('users', 'username')->ignore($manajemen_pengguna->id),
            ],
            'password' => ['nullable', 'string', 'min:8', 'confirmed'],
            'role' => ['required', Rule::in(['Admin', 'User'])],
            'can_manage_master_data' => ['nullable', 'boolean'],
        ]);

        $manajemen_pengguna->name = $validated['name'];
        $manajemen_pengguna->username = $validated['username'];
        $manajemen_pengguna->role = $validated['role'];

        // Admin otomatis memiliki akses penuh.
        // User mengikuti pilihan checkbox.
        $manajemen_pengguna->can_manage_master_data =
            $validated['role'] === 'Admin'
                ? true
                : $request->boolean('can_manage_master_data');

        if (!empty($validated['password'])) {
            $manajemen_pengguna->password = Hash::make($validated['password']);
        }

        $manajemen_pengguna->save();

        return redirect()
            ->route('users.index')
            ->with('success', 'Data pengguna berhasil diperbarui.');
    }

    // Menghapus pengguna
    public function destroy(User $manajemen_pengguna)
    {
        $currentUserId = Auth::id();

        if ($manajemen_pengguna->id == $currentUserId) {
            return redirect()
                ->route('users.index')
                ->with('error', 'Anda tidak dapat menghapus akun sendiri.');
        }

        $manajemen_pengguna->delete();

        return redirect()
            ->route('users.index')
            ->with('success', 'Pengguna berhasil dihapus.');
    }
}
