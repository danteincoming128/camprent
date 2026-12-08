<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Menentukan alamat yang dimasukkan ke dalam QR.
 *
 * Ponsel pelanggan tidak bisa membuka 127.0.0.1 / localhost / camprent.test milik laptop,
 * jadi QR harus berisi IP LAN laptop, misal http://192.168.1.5:8000.
 *
 * Urutan prioritas:
 *  1. CAMPRENT_PUBLIC_URL di .env
 *  2. Alamat yang dipilih Petugas di halaman Cek Jaringan (disimpan di cache)
 *  3. Host yang sedang dipakai browser, jika sudah berupa IP/host LAN
 *  4. IP LAN hasil deteksi + port yang sedang dipakai
 */
class NetworkService
{
    public const CACHE_KEY = 'camprent.public_base_url';

    public function baseUrlUntukQr(Request $request): string
    {
        return $this->analisis($request)['dipakai'];
    }

    /**
     * URL lengkap yang ditanam di QR, misal http://192.168.1.5:8000/qris/abc...
     * Jika aplikasi dibuka dari sub-folder (http://host/camprent/public), sub-folder ikut dibawa.
     */
    public function urlUntukPath(Request $request, string $pathRelatif): string
    {
        $base = $this->baseUrlUntukQr($request);
        $punyaPath = trim((string) parse_url($base, PHP_URL_PATH), '/') !== '';
        $prefix = $punyaPath ? '' : rtrim($request->getBaseUrl(), '/');

        return rtrim($base, '/').$prefix.'/'.ltrim($pathRelatif, '/');
    }

    public function analisis(Request $request): array
    {
        $env = rtrim((string) config('camprent.public_url'), '/');
        $pilihan = rtrim((string) Cache::get(self::CACHE_KEY, ''), '/');
        $hostSekarang = $request->getHost();
        $port = (int) $request->getPort();
        $skema = $request->getScheme();
        $loopback = $this->hostLokal($hostSekarang);
        $kandidat = $this->kandidatIp();

        $portStr = in_array($port, [80, 443], true) ? '' : ':'.$port;
        $saranOtomatis = $kandidat !== [] ? $skema.'://'.$kandidat[0].$portStr : null;

        [$dipakai, $sumber] = match (true) {
            $env !== '' => [$env, 'CAMPRENT_PUBLIC_URL (.env)'],
            $pilihan !== '' => [$pilihan, 'Dipilih di halaman Cek Jaringan'],
            ! $loopback => [rtrim($request->getSchemeAndHttpHost(), '/'), 'Host yang sedang dibuka di browser'],
            $saranOtomatis !== null => [$saranOtomatis, 'Deteksi otomatis IP LAN'],
            default => [rtrim($request->getSchemeAndHttpHost(), '/'), 'Fallback (belum bisa dibuka dari ponsel)'],
        };

        $peringatan = [];
        if ($this->hostLokal((string) parse_url($dipakai, PHP_URL_HOST))) {
            $peringatan[] = 'Alamat QR masih "'.$dipakai.'" yang hanya bisa dibuka dari laptop ini. Pilih IP LAN di bawah atau isi CAMPRENT_PUBLIC_URL.';
        }
        if ($loopback && str_ends_with($hostSekarang, '.test')) {
            $peringatan[] = 'Anda membuka lewat '.$hostSekarang.' (virtual host Laragon). Ponsel tidak mengenal nama ini. Untuk demo QR, jalankan "php artisan serve --host=0.0.0.0 --port=8000" lalu buka lewat IP LAN.';
        }
        if ($kandidat === []) {
            $peringatan[] = 'IP LAN tidak terdeteksi. Pastikan laptop terhubung ke Wi-Fi/hotspot yang sama dengan ponsel.';
        }

        return [
            'dipakai' => $dipakai,
            'sumber' => $sumber,
            'host_sekarang' => $request->getSchemeAndHttpHost(),
            'host_lokal' => $loopback,
            'port' => $port,
            'kandidat' => array_map(fn ($ip) => ['ip' => $ip, 'url' => $skema.'://'.$ip.$portStr], $kandidat),
            'env' => $env,
            'pilihan' => $pilihan,
            'peringatan' => $peringatan,
        ];
    }

    public function simpanPilihan(?string $url): void
    {
        $url = rtrim(trim((string) $url), '/');
        $url === '' ? Cache::forget(self::CACHE_KEY) : Cache::forever(self::CACHE_KEY, $url);
    }

    public function hostLokal(string $host): bool
    {
        $host = strtolower(trim($host, '[]'));

        return $host === ''
            || $host === 'localhost'
            || $host === '::1'
            || str_starts_with($host, '127.')
            || $host === '0.0.0.0'
            || str_ends_with($host, '.test')
            || str_ends_with($host, '.localhost');
    }

    /** @return list<string> IP LAN, yang paling mungkin dipakai di urutan pertama. */
    public function kandidatIp(): array
    {
        $ips = [];

        // 1) Trik UDP: sistem operasi memilih antarmuka untuk rute default (tidak ada paket terkirim).
        $sock = @stream_socket_client('udp://8.8.8.8:53', $errno, $errstr, 1);
        if ($sock !== false) {
            $nama = @stream_socket_get_name($sock, false);
            fclose($sock);
            if (is_string($nama)) {
                $ips[] = explode(':', $nama)[0];
            }
        }

        // 2) Nama host komputer.
        $host = @gethostname();
        if (is_string($host) && $host !== '') {
            foreach ((array) @gethostbynamel($host) as $ip) {
                $ips[] = $ip;
            }
        }

        // 3) Perintah sistem (ipconfig di Windows/Laragon, hostname -I di Linux).
        if ($this->bolehShellExec()) {
            if (PHP_OS_FAMILY === 'Windows') {
                $out = (string) @shell_exec('ipconfig');
                preg_match_all('/IPv4[^:\r\n]*:\s*([0-9.]+)/i', $out, $m);
                $ips = array_merge($ips, $m[1] ?? []);
            } else {
                $out = (string) @shell_exec('hostname -I 2>/dev/null');
                $ips = array_merge($ips, preg_split('/\s+/', trim($out)) ?: []);
            }
        }

        $ips = array_values(array_unique(array_filter($ips, fn ($ip) => $this->ipLanValid((string) $ip))));
        $pertama = $ips[0] ?? null;
        usort($ips, fn ($a, $b) => $this->skorIp($b, $pertama) <=> $this->skorIp($a, $pertama));

        return $ips;
    }

    private function ipLanValid(string $ip): bool
    {
        if (! filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return false;
        }

        return ! str_starts_with($ip, '127.')
            && ! str_starts_with($ip, '169.254.')
            && ! str_starts_with($ip, '0.')
            && $ip !== '255.255.255.255';
    }

    private function skorIp(string $ip, ?string $pertama): int
    {
        $skor = 0;
        if ($ip === $pertama) {
            $skor += 10;
        }
        if (str_starts_with($ip, '192.168.')) {
            $skor += 5;
        } elseif (str_starts_with($ip, '10.')) {
            $skor += 4;
        } elseif (preg_match('/^172\.(1[6-9]|2\d|3[01])\./', $ip)) {
            $skor += 3;
        }
        // Adaptor virtual VirtualBox/WSL biasanya bukan jaringan Wi-Fi.
        if (str_starts_with($ip, '192.168.56.') || str_starts_with($ip, '172.17.')) {
            $skor -= 6;
        }

        return $skor;
    }

    private function bolehShellExec(): bool
    {
        if (! function_exists('shell_exec')) {
            return false;
        }
        $dimatikan = array_map('trim', explode(',', (string) ini_get('disable_functions')));

        return ! in_array('shell_exec', $dimatikan, true);
    }
}
