# MyParkir — Area Parkir TULT

Aplikasi Laravel 12, PHP, Bootstrap 5.3.8, JavaScript, dan database persisten. TULT memiliki kapasitas awal 500 dan satu gerbang dua arah. Area tambahan dikelola manual. Parkir TULT gratis. Zona waktu Asia/Jakarta. Tidak ada CCTV.

## Membuka hasil di Windows

PHP XAMPP yang ditemukan adalah 8.0.30. Aplikasi membutuhkan PHP minimal 8.2; karena itu PHP terpisah tersedia di `.tools/php` pada direktori induk, tanpa mengubah XAMPP.

Jalankan `start-website.ps1` dari direktori induk. Buka http://localhost:8000. Jika server pratinjau masih berjalan, langsung buka alamat tersebut. Server awal hanya menerima akses dari laptop ini.

Akun demo lokal:

| Peran | Email | Kata sandi |
|---|---|---|
| Admin | admin@myparkir.test | ParkirTULT!2026 |
| Mahasiswa | mahasiswa@myparkir.test | ParkirTULT!2026 |

Data demo tidak berisi riwayat parkir fiktif. KTM contoh adalah `86:C9:10:4E`. Jangan gunakan akun demo untuk operasional. Seeder demo hanya dapat dijalankan dalam lingkungan local/testing.

Untuk menjalankan ulang pengujian di Windows, dari folder `website`:

```powershell
& ..\.tools\php\php.exe artisan test
```

## Fitur

- Login admin/mahasiswa; mahasiswa tidak dapat mengakses pengelolaan admin.
- Kapasitas dan jumlah kendaraan masuk/keluar hari ini diperbarui setiap 10 detik.
- Mahasiswa melihat kendaraan, waktu masuk, durasi, riwayat pribadi dan notifikasi. Panel kendaraan/notifikasi diperbarui setiap 30 detik.
- Admin membuat akun mahasiswa, mendaftarkan UID KTM, kendaraan dan kata sandi awal; dapat mengedit atau menonaktifkan akun.
- Tahap pertama memakai satu KTM dan satu kendaraan per mahasiswa. Tidak ada pendaftaran mandiri.
- Mahasiswa tidak dapat melihat identitas/riwayat mahasiswa lain.
- Riwayat dapat dicari dan difilter berdasarkan tanggal masuk.
- Kendaraan yang masih parkir pada/past pukul 22.00 WIB mendapatkan notifikasi dalam dashboard. Jika masuk setelah 22.00, langsung mendapat notifikasi. Kendaraan menginap beberapa malam mendapat satu notifikasi per malam. Notifikasi tetap tersimpan setelah keluar atau melewati tengah malam.
- Admin mengatur kapasitas. Kapasitas tidak bisa diturunkan di bawah jumlah kendaraan dan reservasi masuk yang aktif.
- Admin melihat transaksi gerbang dan melakukan koreksi dengan alasan yang tercatat dalam audit.
- Pendaftaran/edit UID dan kendaraan diblokir selama mahasiswa memiliki sesi atau transaksi gerbang aktif.
- Bootstrap dan aset tampilan disimpan lokal; tidak membutuhkan CDN atau Node/Vite untuk membuka website.

## Memindahkan ke Linux Mint

Salin folder `website` dan `firmware`. Jangan menyalin runtime PHP Windows `.tools` ke Linux. Gunakan database baru untuk operasional. Jika perlu memindahkan database percobaan SQLite, salin `database/database.sqlite` saat server berhenti beserta `.env` yang sesuai; jangan mengubah APP_KEY database operasional sembarangan.

Siapkan PHP **8.2 atau lebih baru**, Composer 2, serta ekstensi PHP `mbstring`, `xml`, `curl`, `zip`, `fileinfo`, `pdo_mysql` (MySQL) atau `pdo_sqlite`/`sqlite3` (SQLite). Periksa versi sebelum memasang dependensi:

```bash
php -v
composer --version
```

### Pilihan sederhana: SQLite

```bash
cd /lokasi/proyek/website
composer install --no-dev --optimize-autoloader
cp .env.example .env
touch database/database.sqlite
php artisan key:generate
```

Edit `.env`:

```dotenv
APP_NAME="MyParkir TULT"
APP_ENV=production
APP_DEBUG=false
APP_URL=http://192.168.1.10:8000
DB_CONNECTION=sqlite
DB_DATABASE=/lokasi/absolut/proyek/website/database/database.sqlite
SESSION_DRIVER=database
CACHE_STORE=database
IOT_DEVICE_TOKEN=ISI_TOKEN_ACAK_PANJANG
```

Buat token dengan `php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'` lalu simpan hasilnya di `IOT_DEVICE_TOKEN`. Jangan bagikan token kepada mahasiswa.

```bash
php artisan migrate --force
php artisan parking:admin
php artisan config:cache
php artisan view:cache
php artisan serve --host=0.0.0.0 --port=8000
```

Perintah terakhir cocok untuk pengujian laptop dalam jaringan lokal. HP membuka `http://IP_LAPTOP:8000`; contoh `http://192.168.1.10:8000`. IP tersebut hanya contoh: gunakan IP Wi-Fi laptop yang sebenarnya dari `hostname -I`. ESP32 harus memakai IP yang sama dalam `API_BASE`, bukan localhost. Jika firewall aktif, izinkan port 8000 dari jaringan lokal. Wi-Fi tidak boleh mengaktifkan isolasi antarperangkat. Matikan sleep otomatis laptop selama alat dipakai dan pastikan jam laptop benar.

Untuk penggunaan rutin, pasang Nginx/Apache dengan document root menunjuk **website/public**, PHP-FPM yang sesuai, dan izin tulis hanya pada `storage`, `bootstrap/cache`, serta database SQLite. Jangan sajikan direktori akar aplikasi karena berisi `.env`. Gunakan HTTPS jika jaringan dipakai bersama pengguna yang tidak dipercaya; HTTP contoh di atas hanya untuk uji LAN.

### Pilihan MySQL/MariaDB

Buat database `myparkir` dan pengguna database khusus, lalu ganti konfigurasi:

```dotenv
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=myparkir
DB_USERNAME=myparkir
DB_PASSWORD=KATA_SANDI_DATABASE_ANDA
```

Jalankan `php artisan config:clear`, `php artisan migrate --force`, `php artisan parking:admin`, lalu `php artisan config:cache`. Skema disiapkan untuk SQLite dan MySQL; pengujian otomatis saat pembuatan memakai SQLite, MySQL belum diuji langsung.

### Penjadwal notifikasi

Tambahkan ke `crontab -e` milik pengguna yang menjalankan aplikasi:

```cron
* * * * * cd /lokasi/proyek/website && php artisan schedule:run >> /dev/null 2>&1
```

Untuk pengujian dapat memakai `php artisan schedule:work`. Notifikasi juga dihitung saat dashboard dibuka dan saat transaksi dikonfirmasi, sehingga tetap muncul tanpa penjadwal saat demo. Ini bukan push notification dan tidak mengirim WhatsApp/email. Laptop mati berarti website dan penjadwal tidak aktif; notifikasi yang terlewat dihitung saat aplikasi aktif lagi.

## Menghubungkan ESP32

Firmware lama dibiarkan utuh. Firmware online baru: `../firmware/tult_online/tult_online.ino`.

1. Pasang board ESP32 pada Arduino IDE serta library MFRC522, ESP32Servo, ArduinoJson 7.
2. Salin `config.example.h` menjadi `config.h` di folder firmware.
3. Isi SSID/password Wi-Fi, `API_BASE` menggunakan IP laptop, dan `DEVICE_TOKEN` dengan nilai `IOT_DEVICE_TOKEN` dari `.env`.
4. Unggah firmware lalu buka Serial Monitor 115200 baud.
5. Daftarkan mahasiswa, kendaraan dan UID kartu dari akun admin.
6. Tap reader masuk → palang membuka → kendaraan melewati IR → IR kembali tidak aktif selama 700 ms → palang menutup → server mencatat masuk.
7. Tap reader keluar dengan KTM yang sama, kemudian lewati IR untuk menyelesaikan sesi.

Wiring mengikuti firmware hardware sebelumnya: SCK18, MISO19, MOSI23, CS masuk5, CS keluar17, RST22, IR32, servo25, buzzer14, LED hijau26 dan merah27. Sensor obstacle fisik aktif LOW. Servo harus diberi catu 5V terpisah dengan ground bersama, RC522 3.3V.

Firmware ini ditulis untuk alat fisik. Simulasi Wokwi lama tetap offline dan tidak otomatis berubah menjadi simulasi API. Firmware online belum dikompilasi dengan toolchain Arduino maupun diuji pada hardware dalam sesi pembuatan ini; lakukan uji di bawah sebelum penggunaan.

## API perangkat

Semua permintaan menggunakan POST, `Content-Type: application/json`, `Accept: application/json`, dan `Authorization: Bearer TOKEN`. Token hanya berada pada firmware/server.

| Endpoint | JSON | Hasil |
|---|---|---|
| `/api/device/heartbeat` | `{}` | Menandai perangkat terhubung |
| `/api/device/authorize` | `{"uid":"86:C9:10:4E","direction":"entry"}` | `allowed`, `transaction_id`, `expires_in` |
| `/api/device/authorize` | `{"uid":"86:C9:10:4E","direction":"exit"}` | Otorisasi keluar |
| `/api/device/confirm` | `{"transaction_id":"UUID","outcome":"passed"}` | Mengubah sesi setelah sensor |
| `/api/device/confirm` | `{"transaction_id":"UUID","outcome":"cancelled"}` | Membatalkan tanpa mengubah kapasitas |

Respons 401: token tidak valid. 422: kartu/sesi/kapasitas tidak sesuai, transaksi sibuk atau kedaluwarsa. 429: terlalu banyak permintaan. Konfirmasi ulang transaksi yang sudah confirmed mengembalikan sukses tanpa menggandakan sesi. Otorisasi berumur 15 detik. Hanya satu transaksi gerbang bisa menunggu pada satu waktu.

## Gangguan jaringan dan prosedur petugas

- Tanpa koneksi, kedua reader menolak pembukaan otomatis; petugas menangani keluar darurat secara lokal.
- Selama kendaraan terdeteksi IR, firmware tidak melakukan panggilan jaringan dan tidak memerintahkan palang menutup. Satu IR tetap tidak menjamin deteksi arah atau anti-tailgating.
- Jika jaringan hilang setelah kendaraan lewat, hasil disimpan dalam Preferences ESP32 lalu dicoba kirim ulang. Gerbang tidak melayani transaksi berikutnya sampai sinkronisasi berhasil.
- Jika konfirmasi terlambat lebih dari 15 detik, atau alat reboot di tengah transaksi yang tidak diketahui hasilnya, firmware masuk mode pemeriksaan petugas. Jangan menganggap catatan sudah sinkron.
- Admin membuka **Perangkat & koreksi**, memeriksa kendaraan langsung, memilih sudah/tidak lewat, dan menulis alasan. Koreksi memakai waktu pemeriksaan sebagai waktu transaksi dan menyimpan audit; bukan pemulihan waktu kejadian yang sebenarnya.
- Setelah koreksi dan sensor kosong, kirim `RESUME` melalui Serial Monitor untuk melanjutkan alat. Perintah ini merupakan tindakan petugas, bukan pengakuan otomatis server. Jangan gunakan sebelum memeriksa data.
- Jika kendaraan keluar dengan bantuan lokal tanpa transaksi API, admin membuka **Riwayat**, memilih **Catat keluar manual** pada sesi aktif, lalu mengisi alasan setelah memastikan kendaraan telah keluar.
- Firmware tidak menyediakan tombol pembuka darurat otomatis atau kendali servo dari website. Pembukaan lokal saat offline mengikuti prosedur petugas/hardware yang disiapkan di lapangan.

## Pemeriksaan sebelum demo alat

1. Uji kartu terdaftar, kartu asing, masuk dua kali, keluar tanpa sesi dan parkir penuh.
2. Tap tanpa kendaraan lewat: setelah 10 detik transaksi dibatalkan dan kapasitas tetap.
3. Tahan IR aktif: palang tidak menutup; setelah kosong 700 ms, hanya satu transaksi dicatat.
4. Putuskan Wi-Fi sebelum tap: palang tetap tertutup. Putuskan setelah kendaraan lewat: pastikan antrean tersimpan dan prosedur koreksi bekerja.
5. Reset ESP32 saat menunggu sensor: pastikan mode pemeriksaan aktif.
6. Uji login mahasiswa: riwayat mahasiswa lain dan halaman admin tidak bisa diakses.
7. Uji pukul 22.00 menggunakan pengujian otomatis atau lingkungan percobaan; jangan mengubah jam server operasional hanya untuk demo.
8. Jalankan `php artisan test` setelah `composer install` dengan dependensi pengembangan.

Cadangkan database dan `.env` secara terpisah sebelum memindahkan atau memperbarui aplikasi.

## Fitur Webpro

- Buka /area-parkir untuk melihat ketersediaan tanpa login. TULT memakai data gerbang IoT.
- Admin membuka **Kelola area** untuk menambah area manual dan memperbarui status slot. Slot yang belum dicatat ditampilkan sebagai belum memiliki data.
- Admin membuka **Denda** untuk mencatat nominal, tanggal, dan pelanggaran. Mahasiswa dapat melihat catatan denda miliknya setelah login.
- Jika memakai database dari versi sebelumnya, jalankan artisan migrate sebelum membuka halaman baru.

## Grafik ThingSpeak untuk TULT

1. Di ThingSpeak, buat channel **MyParkir TULT** dengan Field 1 **Kendaraan sedang parkir**, Field 2 **Slot tersedia**, Field 3 **Masuk hari ini**, dan Field 4 **Keluar hari ini**.
2. Di tab **API Keys**, salin **Write API Key** ke THINGSPEAK_WRITE_API_KEY dalam file website/.env. Simpan key hanya di server Laravel. Channel yang dituju ditentukan oleh key.
3. Dari folder website, jalankan php artisan parking:thingspeak untuk mencoba satu pengiriman. Buka **Private View** channel untuk memeriksa grafik.
4. Untuk demo berkelanjutan, jalankan php artisan schedule:work di terminal terpisah atau gunakan penjadwal server yang sudah disiapkan. Laravel mengirim setiap menit selama key terisi. Jika konfigurasi Laravel dicache, muat ulang cache setelah mengubah key.
5. Konfirmasi satu kendaraan lewat. Dashboard TULT berubah setelah transaksi tercatat, dan ThingSpeak menampilkan ringkasan tersebut pada pengiriman berikutnya. Data yang dikirim hanya empat angka agregat. Riwayat parkir dan pengendalian gerbang tetap berfungsi saat ThingSpeak tidak terjangkau.
