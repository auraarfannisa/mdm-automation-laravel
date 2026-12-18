
@extends('layouts.app')

@section('title', 'Tambah Pengguna - MDM Automation')

@section('content')

<div class="page-heading">
    <div>
        <div class="page-breadcrumb">
            Dashboard <span>/</span> Manajemen Pengguna <span>/</span> Tambah Pengguna
        </div>
        <h1>Tambah Pengguna</h1>
        <p>Tambahkan akun baru untuk mengakses aplikasi MDM Automation.</p>
    </div>
</div>

<section class="panel user-panel">
    <div class="user-form-panel">

        <div class="user-form-header">
            <div class="user-form-icon">👤</div>
            <div>
                <h2>Informasi Pengguna</h2>
                <p class="form-description">
                    Lengkapi informasi akun pengguna berikut.
                </p>
            </div>
        </div>

        <form action="{{ route('users.store') }}" method="POST" class="user-form">
            @csrf

            <div class="form-group">
                <label for="name">Nama Lengkap</label>
                <input type="text" id="name" name="name"
                    value="{{ old('name') }}"
                    placeholder="Masukkan nama lengkap" required>
                @error('name')
                    <small class="form-error">{{ $message }}</small>
                @enderror
            </div>

            <div class="form-group">
                <label for="username">Username</label>
                <input type="text" id="username" name="username"
                    value="{{ old('username') }}"
                    placeholder="Masukkan username" required>
                @error('username')
                    <small class="form-error">{{ $message }}</small>
                @enderror
            </div>

            <div class="form-group">
                <label for="password">Password</label>
                <input type="password" id="password" name="password"
                    placeholder="Minimal 8 karakter" required>
                <small>Gunakan minimal 8 karakter.</small>
                @error('password')
                    <small class="form-error">{{ $message }}</small>
                @enderror
            </div>

            <div class="form-group">
                <label for="password_confirmation">Konfirmasi Password</label>
                <input type="password" id="password_confirmation"
                    name="password_confirmation"
                    placeholder="Ulangi password" required>
            </div>

            <div class="form-group full-width">
                <label for="role">Role Pengguna</label>
                <select id="role" name="role" required>
                    <option value="">Pilih role pengguna</option>
                    <option value="Admin" {{ old('role') == 'Admin' ? 'selected' : '' }}>Admin</option>
                    <option value="User" {{ old('role') == 'User' ? 'selected' : '' }}>User</option>
                </select>
                @error('role')
                    <small class="form-error">{{ $message }}</small>
                @enderror
            </div>

            <div class="form-group full-width">
                <label>Hak Akses Master Data</label>

                <label class="permission-checkbox">
                    <input
                        type="checkbox"
                        name="can_manage_master_data"
                        value="1"
                        {{ old('can_manage_master_data') ? 'checked' : '' }}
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
                    <small class="form-error">{{ $message }}</small>
                @enderror
            </div>

            <div class="form-actions">
                <a href="{{ route('users.index') }}" class="btn-cancel">
                    Batal
                </a>

                <button type="submit" class="btn-save">
                    Simpan Pengguna
                </button>
            </div>
        </form>

    </div>
</section>

@endsection
