@php
    $user = auth()->user();
    $operasional = [
        ['pembayaran.index', 'pembayaran.*', '#0f766e', 'Pembayaran', 'Kasir QRIS / tunai / cadangan'],
        ['pengambilan.index', 'pengambilan.*', '#b45309', 'Pengambilan', 'Siapkan & serahkan peralatan'],
        ['pengembalian.index', 'pengembalian.*', '#be123c', 'Pengembalian', 'Inspeksi & biaya tambahan'],
        ['pelaporan.index', 'pelaporan.*', '#4338ca', 'Pelaporan', 'Laporan untuk Pemilik'],
    ];
    $opsAktif = request()->routeIs('pembayaran.*', 'pengambilan.*', 'pengembalian.*', 'pelaporan.*', 'jaringan.*');
@endphp
<header class="topbar">
    <div class="topbar-inner">
        <a href="{{ $user ? route('dashboard') : route('home') }}" class="brand">
            @include('partials.brand-mark')
            <span>CampRent<small>Outdoor Rental</small></span>
        </a>

        <button class="nav-toggle" type="button" data-nav-toggle aria-label="Buka menu">☰</button>

        <nav class="nav" data-nav>
            @guest
                <a href="{{ route('home') }}" class="{{ request()->routeIs('home') ? 'aktif' : '' }}">Beranda</a>
                <a href="{{ route('publik.pesan') }}" class="{{ request()->routeIs('publik.pesan') ? 'aktif' : '' }}">Pesan Peralatan</a>
                <a href="{{ route('publik.cari') }}" class="{{ request()->routeIs('publik.cari', 'publik.booking') ? 'aktif' : '' }}">Cek Booking</a>
                <a href="{{ route('alur') }}" class="{{ request()->routeIs('alur') ? 'aktif' : '' }}">Diagram Alur</a>
                <a href="{{ route('login') }}" class="{{ request()->routeIs('login') ? 'aktif' : '' }}">Masuk</a>
            @endguest

            @auth
                @if ($user->isPetugas())
                    <a href="{{ route('petugas.dashboard') }}" class="{{ request()->routeIs('petugas.dashboard') ? 'aktif' : '' }}">Dashboard</a>
                    <a href="{{ route('pemesanan.index') }}" class="{{ request()->routeIs('pemesanan.*') ? 'aktif' : '' }}">Pemesanan</a>
                    <div class="dropdown" data-dropdown>
                        <button type="button" class="nav-btn {{ $opsAktif ? 'aktif' : '' }}" data-dropdown-btn aria-haspopup="true" aria-expanded="false">
                            Operasional <span aria-hidden="true">▾</span>
                        </button>
                        <div class="dropdown-menu" role="menu">
                            @foreach ($operasional as [$rute, $pola, $warna, $judul, $ket])
                                <a href="{{ route($rute) }}" role="menuitem" class="{{ request()->routeIs($pola) ? 'aktif' : '' }}">
                                    <span class="dot" style="background: {{ $warna }}"></span>
                                    <span><strong>{{ $judul }}</strong><small>{{ $ket }}</small></span>
                                </a>
                            @endforeach
                        </div>
                    </div>
                    <a href="{{ route('inventaris.index') }}" class="{{ request()->routeIs('inventaris.*') ? 'aktif' : '' }}">Inventaris</a>
                    <a href="{{ route('alur') }}" class="{{ request()->routeIs('alur') ? 'aktif' : '' }}">Alur</a>
                @else
                    @php $baru = \App\Models\Report::where('status', \App\Enums\ReportStatus::DISERAHKAN->value)->count(); @endphp
                    <a href="{{ route('pemilik.laporan.index') }}" class="{{ request()->routeIs('pemilik.laporan.*') ? 'aktif' : '' }}">
                        Laporan Masuk @if ($baru) <span class="badge badge-warn">{{ $baru }}</span> @endif
                    </a>
                    <a href="{{ route('pemilik.cadangan.index') }}" class="{{ request()->routeIs('pemilik.cadangan.*') ? 'aktif' : '' }}">Cadangan DP</a>
                    <a href="{{ route('alur') }}" class="{{ request()->routeIs('alur') ? 'aktif' : '' }}">Alur</a>
                @endif

                <div class="user-chip">
                    <span>
                        <span class="role">{{ $user->role->value }}</span>
                        <span class="small">{{ $user->name }}</span>
                    </span>
                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button class="btn btn-sm btn-ghost" style="color:#d6e8d8" type="submit">Keluar</button>
                    </form>
                </div>
            @endauth
        </nav>
    </div>
</header>
