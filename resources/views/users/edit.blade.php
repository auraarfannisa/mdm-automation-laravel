
@extends('layouts.app')

@section('title', 'Edit Pengguna - MDM Automation')

@section('content')

<div class="page-heading">
    <div>
        <div class="page-breadcrumb">
            Dashboard <span>/</span> Manajemen Pengguna <span>/</span> Edit Pengguna
        </div>
        <h1>Edit Pengguna</h1>
        <p>Perbarui informasi akun dan hak akses pengguna.</p>
    </div>
</div>

<section class="panel user-panel">
    <div class="panel-header">
        <div>
            <h3>Informasi Pengguna</h3>
            <p>Ubah informasi akun pengguna di bawah ini.</p>
        </div>
    </div>

    <form action="{{ route('users.update', $user->id) }}" method="POST" class="user-form">
        @csrf
        @method('PUT')

        <div class="user-form-group">
            <label for="name">Nama Lengkap</label>
            <input
                type="text"
                id="name"
                name="name"
                value="{{ old('name', $user->name) }}"
                required
            >
            @error('name')
                <small class="user-field-error">{{ $message }}</small>
            @enderror
        </div>

        <div class="user-form-group">
            <label for="username">Username</label>
            <input
                type="text"
                id="username"
                name="username"
                value="{{ old('username', $user->username) }}"
                required
            >
            @error('username')
                <small class="user-field-error">{{ $message }}</small>
            @enderror
        </div>

        <div class="user-form-group">
            <label for="password">Password Baru</label>
            <input
                type="password"
                id="password"
                name="password"
                placeholder="Kosongkan jika tidak ingin mengubah password"
            >
            <small style="color:#64748b; font-size:12px;">
                Minimal 8 karakter jika ingin mengganti password.
            </small>
            @error('password')
                <small class="user-field-error">{{ $message }}</small>
            @enderror
        </div>

        <div class="user-form-group">
            <label for="password_confirmation">Konfirmasi Password Baru</label>
            <input
                type="password"
                id="password_confirmation"
                name="password_confirmation"
                placeholder="Ulangi password baru"
            >
        </div>

        <div class="user-form-group">
            <label for="role">Role Pengguna</label>
            <select id="role" name="role" required>
                <option value="Admin" {{ old('role', $user->role) == 'Admin' ? 'selected' : '' }}>
                    Admin
                </option>
                <option value="User" {{ old('role', $user->role) == 'User' ? 'selected' : '' }}>
                    User
                </option>
            </select>
            @error('role')
                <small class="user-field-error">{{ $message }}</small>
            @enderror
        </div>

        <div class="user-form-group full-width">
            <label>Hak Akses Master Data</label>

            <label class="permission-checkbox">
                <input
                    type="checkbox"
                    name="can_manage_master_data"
                    value="1"
                    {{ old('can_manage_master_data', $user->can_manage_master_data) ? 'checked' : '' }}
                >
                <span>
                    Izinkan Kelola Master Data
                    <small>
                        Pengguna dapat mengunggah, mengoreksi, mengubah,
                        menghapus, dan mengekspor Master Data.
                    </small>
                </span>
            </label>

            @error('can_manage_master_data')
                <small class="user-field-error">{{ $message }}</small>
            @enderror
        </div>

        <div class="user-form-actions">
            <a href="{{ route('users.index') }}" class="user-cancel-button">
                Batal
            </a>

            <button type="submit" class="user-add-button">
                Simpan Perubahan
            </button>
        </div>
    </form>
</section>

@endsection
