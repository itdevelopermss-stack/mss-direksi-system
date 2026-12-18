import Echo from 'laravel-echo';
import Pusher from 'pusher-js';

/*
 * Koneksi Laravel Echo ke server Reverb bersama (berjalan di aplikasi SSO). Konfigurasinya dari prop bersama
 * "realtime" (App\Support\Realtime::konfigurasi); satu koneksi dipakai seluruh halaman (Components/Realtime.jsx).
 */

let echo = null;
let kunciKoneksi = null;

/** Nilai cookie (mis. XSRF-TOKEN untuk permintaan POST di luar router Inertia). */
export const cookie = (nama) => decodeURIComponent(document.cookie.split('; ').find((c) => c.startsWith(`${nama}=`))?.split('=')[1] ?? '');

/** POST JSON ke aplikasi ini sendiri (sesi + CSRF lewat cookie XSRF-TOKEN). */
export const kirimJson = (url, data = {}) => fetch(url, {
    method: 'POST',
    credentials: 'same-origin',
    headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': cookie('XSRF-TOKEN') },
    body: JSON.stringify(data),
});

export function sambungkan(konfigurasi) {
    const kunci = [konfigurasi.key, konfigurasi.host, konfigurasi.port, konfigurasi.scheme].join('|');
    if (echo && kunciKoneksi === kunci) return echo;

    putuskan();
    window.Pusher = Pusher;
    echo = new Echo({
        broadcaster: 'reverb',
        key: konfigurasi.key,
        wsHost: konfigurasi.host,
        wsPort: konfigurasi.port,
        wssPort: konfigurasi.port,
        forceTLS: konfigurasi.scheme === 'https',
        enabledTransports: ['ws', 'wss'],
        // Jaringan putus (event offline): ping dikirim, tanpa balasan 6 detik dianggap terputus -> indikator merah/kuning
        pongTimeout: 6000,
        // Otorisasi saluran private / presence lewat routes/channels.php aplikasi ini
        authorizer: (channel) => ({
            authorize: (socketId, callback) => {
                kirimJson('/broadcasting/auth', { socket_id: socketId, channel_name: channel.name })
                    .then((r) => (r.ok ? r.json() : Promise.reject(new Error(`Otorisasi ${channel.name} ditolak (${r.status})`))))
                    .then((data) => callback(null, data))
                    .catch((error) => callback(error, null));
            },
        }),
    });
    kunciKoneksi = kunci;

    return echo;
}

export function putuskan() {
    echo?.disconnect();
    echo = null;
    kunciKoneksi = null;
}

/** Socket ID koneksi ini; dikirim sebagai X-Socket-Id agar perubahan dari tab ini tidak memuat ulang tab ini sendiri. */
export const socketIdSaatIni = () => echo?.socketId() ?? null;
