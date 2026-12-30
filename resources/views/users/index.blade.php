
@extends('layouts.app')

@section('title', 'Manajemen Pengguna - MDM Automation')

@section('content')

<div class="page-heading">
    <div>
        <div class="page-breadcrumb">
            Dashboard <span>/</span> Manajemen Pengguna
        </div>
        <h1>Manajemen Pengguna</h1>
        <p>Kelola akun pengguna yang memiliki akses ke aplikasi MDM Automation.</p>
    </div>
</div>

{{-- NOTIFIKASI --}}
@if (session('success'))
    <div class="user-alert success">
        {{ session('success') }}
    </div>
@endif

@if (session('error'))
    <div class="user-alert error">
        {{ session('error') }}
    </div>
@endif

@if ($errors->any())
    <div class="user-alert error">
        {{ $errors->first() }}
    </div>
@endif

{{-- DAFTAR PENGGUNA --}}
<section class="panel user-panel">

    <div class="panel-header user-header">
        <div>
            <h3>Daftar Pengguna</h3>
            <p>Kelola informasi akun dan hak akses pengguna.</p>
        </div>

        <a href="{{ route('users.create') }}" class="user-add-button">
            + Tambah Pengguna
        </a>
    </div>

    {{-- SEARCH --}}
    <form action="{{ route('users.index') }}" method="GET">
        <div class="user-toolbar">
            <div class="outlet-search">
                <span>⌕</span>
                <input
                    type="text"
                    name="search"
                    placeholder="Cari nama atau username..."
                    value="{{ request('search') }}"
                >
            </div>

            @if (request('search'))
                <a href="{{ route('users.index') }}" class="user-reset-button">
                    Reset
                </a>
            @endif

            <button type="submit" class="user-search-button">
                Cari
            </button>
        </div>
    </form>

    {{-- TABLE --}}
    <div class="table-responsive">
        <table class="outlet-table user-table">
            <thead>
                <tr>
                    <th>No.</th>
                    <th>Nama</th>
                    <th>Username</th>
                    <th>Role</th>
                    <th>Aksi</th>
                </tr>
            </thead>

            <tbody>
                @forelse ($users as $index => $user)
                    <tr>
                        <td>
                            {{ $users->firstItem() + $index }}
                        </td>

                        <td>
                            <strong>{{ $user->name }}</strong>
                        </td>

                        <td>{{ $user->username }}</td>

                        <td>
                            <span class="user-role {{ $user->role === 'Admin' ? 'admin' : 'user' }}">
                                {{ $user->role }}
                            </span>
                        </td>

                        <td>
                            <div class="user-action-buttons">
                                <a
                                    href="{{ route('users.edit', $user->id) }}"
                                    class="user-edit-button"
                                >
                                    Edit
                                </a>

                                @if ($user->id !== auth()->id())
                                    <form
                                        action="{{ route('users.destroy', $user->id) }}"
                                        method="POST"
                                        onsubmit="return confirm('Apakah Anda yakin ingin menghapus pengguna ini?')"
                                    >
                                        @csrf
                                        @method('DELETE')

                                        <button type="submit" class="user-delete-button">
                                            Hapus
                                        </button>
                                    </form>
                                @else
                                    <button
                                        type="button"
                                        class="user-delete-button"
                                        disabled
                                        title="Tidak dapat menghapus akun sendiri"
                                    >
                                        Hapus
                                    </button>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr>
                        <td colspan="5" style="text-align:center; padding:30px;">
                            Pengguna tidak ditemukan.
                        </td>
                    </tr>
                @endforelse
            </tbody>
        </table>
    </div>

    {{-- FOOTER --}}
    <div class="outlet-table-footer">
        <span>
            Menampilkan {{ $users->firstItem() ?? 0 }}–{{ $users->lastItem() ?? 0 }}
            dari {{ number_format($users->total(), 0, ',', '.') }} pengguna
        </span>

        <div class="user-pagination">
            {{ $users->links() }}
        </div>
    </div>

</section>

@endsection
