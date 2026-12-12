# Panduan Operasional — MyParkir TULT

Aplikasi web monitoring dan manajemen parkir **TULT** berbasis **Laravel 12**, **Bootstrap 5.3.8** (aset lokal tanpa wajib Node.js/CDN), dan database **SQLite** atau **MySQL**. Kapasitas awal area TULT adalah **500 slot** dengan satu gerbang dua arah, gratis, dan menggunakan timezone `Asia/Jakarta`. Area parkir tambahan dikelola secara manual melalui halaman admin.

---

## 1. Instalasi & Menjalankan Website

### Prasyarat Sistem
- **PHP `>= 8.2`** dengan ekstensi: `mbstring`, `xml`, `curl`, `zip`, `fileinfo`, serta `pdo_sqlite`/`sqlite3` (SQLite) atau `pdo_mysql` (MySQL).
- **Composer 2**

Cek versi di terminal sebelum setup:
```bash
php -v
composer --version
```

### Opsi 1: SQLite (Cepat untuk Lokal / Demo)

1. Masuk ke folder `website/`, salin `.env.example` menjadi `.env`, dan buat file kosong `database/database.sqlite`.
2. Install dependency PHP dan generate application key:
   ```bash
   cd website
   composer install --no-interaction
   php artisan key:generate
   ```
3. Sesuaikan `website/.env` (contoh pengaturan dasar):
   ```dotenv
   APP_NAME="MyParkir TULT"
   APP_ENV=local
   APP_URL=http://127.0.0.1:8000
   DB_CONNECTION=sqlite
   SESSION_DRIVER=database
   CACHE_STORE=database
   IOT_DEVICE_TOKEN=ISI_TOKEN_ACAK_PANJANG
   ```
   Buat nilai acak untuk `IOT_DEVICE_TOKEN` dengan perintah:
   ```bash
   php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
   ```
   *(Simpan token ini di server dan firmware saja; jangan bagikan ke mahasiswa.)*

4. Jalankan migrasi database dan buat akun admin atau akun demo:
   ```bash
   php artisan migrate
   # Buat akun admin secara interaktif:
   php artisan parking:admin
   ```

5. Jalankan server pengembangan:
   ```bash
   # Akses lokal saja (http://127.0.0.1:8000)
   php artisan serve

   # Akses dari perangkat lain atau ESP32 dalam satu jaringan Wi-Fi:
   php artisan serve --host=0.0.0.0 --port=8000
   ```
   Jika memakai `--host=0.0.0.0`, gunakan IP lokal perangkat server pada browser dan konfigurasi `API_BASE` ESP32 (bukan `127.0.0.1`). Pastikan firewall mengizinkan port `8000` dan jaringan Wi-Fi tidak mengaktifkan *AP/client isolation*.

### Opsi 2: MySQL / MariaDB

1. Buat database (misalnya `myparkir`) dan user database khusus.
2. Ubah konfigurasi koneksi database di `website/.env`:
   ```dotenv
   DB_CONNECTION=mysql
   DB_HOST=127.0.0.1
   DB_PORT=3306
   DB_DATABASE=myparkir
   DB_USERNAME=myparkir
   DB_PASSWORD=KATA_SANDI_DATABASE_ANDA
   ```
3. Jalankan:
   ```bash
   php artisan config:clear
   php artisan migrate
   php artisan parking:admin
   ```
   *(Catatan: skema migrasi mendukung SQLite dan MySQL, sedangkan automated tests bawaan dijalankan memakai SQLite `:memory:`.)*

### Akun Demo Lokal (`DemoSeeder`)

Untuk kebutuhan demo di environment `local` atau `testing`, jalankan:
```bash
php artisan db:seed --class=DemoSeeder
```

| Role | Email | Password |
| --- | --- | --- |
| Admin | `admin@myparkir.test` | `ParkirTULT!2026` |
| Mahasiswa | `mahasiswa@myparkir.test` | `ParkirTULT!2026` |

- Mahasiswa demo terdaftar dengan KTM UID contoh `86:C9:10:4E` dan tanpa riwayat parkir fiktif.
- `DemoSeeder` otomatis menolak berjalan di environment `production`. Jangan gunakan akun demo untuk operasional nyata.

### Scheduler Notifikasi Parkir Malam

Untuk menjalankan penjadwal notifikasi (`parking:notify`) tiap menit selama demo, jalankan di terminal terpisah:
```bash
php artisan schedule:work
```
Pada server produksi, jadwalkan `php artisan schedule:run` setiap menit melalui task scheduler / cron sistem. Notifikasi juga dihitung otomatis setiap kali dashboard dibuka dan setiap kali transaksi gerbang dikonfirmasi, sehingga tetap muncul saat demo meski scheduler tidak dijalankan terpisah.

---

## 2. Ringkasan Fitur Web & Real-Time Monitoring

- **Halaman Publik (`/area-parkir`):** Bisa dibuka tanpa login untuk melihat sisa slot TULT dari gerbang IoT serta ketersediaan area dan slot parkir tambahan.
- **Real-Time Dashboard (`/`):** Statistik kapasitas, slot tersedia, jumlah masuk/keluar harian, dan indikator *online/offline* ESP32 melakukan *auto-refresh* setiap **10 detik** melalui endpoint JSON `/status`. Panel kendaraan aktif dan notifikasi di-refresh setiap **30 detik**.
- **Role Mahasiswa:** Melihat kendaraan aktif, durasi parkir, riwayat masuk/keluar pribadi (search & filter tanggal), catatan denda pribadi (`/denda`), serta notifikasi jika masih parkir melewati pukul **22.00 WIB** (1 notifikasi unik per sesi per malam).
- **Role Admin:**
  - CRUD akun mahasiswa, NIM, UID KTM, nomor plat, jenis kendaraan, dan status aktif akun (`/mahasiswa`). Edit identitas otomatis ditahan selama mahasiswa punya sesi atau transaksi gerbang aktif.
  - Mengatur kapasitas maksimal TULT (`/pengaturan`), divalidasi agar tidak di bawah jumlah kendaraan + reservasi aktif.
  - CRUD area parkir tambahan, label slot, dan status okupansinya (`/kelola-area`).
  - CRUD catatan denda mahasiswa (`/denda`).
  - Monitoring status ESP32, log transaksi gerbang, koreksi transaksi bermasalah, dan keluar manual dengan *audit log* (`/perangkat` & `/riwayat`).

---

## 3. Menghubungkan Hardware ESP32 (`firmware/tult_online`)

1. Siapkan Arduino IDE dengan board **ESP32** serta library `MFRC522`, `ESP32Servo`, dan `ArduinoJson` (v7).
2. Buka folder `firmware/tult_online/`, salin `config.example.h` menjadi `config.h` (jangan commit `config.h` ke Git).
3. Isi `WIFI_SSID`, `WIFI_PASSWORD`, `API_BASE` (`http://<LOCAL_IP>:8000/api/device`), dan `DEVICE_TOKEN` (samakan persis dengan `IOT_DEVICE_TOKEN` di `website/.env`).
4. Upload `tult_online.ino` ke ESP32 dan buka Serial Monitor pada `115200` baud.
5. Daftarkan mahasiswa beserta UID KTM di halaman `/mahasiswa` sebagai admin.
6. **Alur uji normal:**
   - Tap KTM di reader masuk → palang terbuka `90°` → kendaraan melewati sensor IR → IR kembali kosong selama `700 ms` → palang menutup → server mencatat sesi masuk.
   - Tap KTM yang sama di reader keluar → lewati sensor IR → sesi parkir ditutup.

### Pemetaan Pin ESP32

| Komponen | GPIO ESP32 |
| --- | --- |
| SPI (`SCK` / `MISO` / `MOSI`) | `18` / `19` / `23` |
| RFID Reader Masuk / Keluar (`CS`) | `5` / `17` |
| RFID Reset (`RST`) | `22` |
| IR Obstacle Sensor (Active LOW) | `32` |
| Servo Palang (PWM 50 Hz) | `25` |
| Buzzer | `14` |
| LED Hijau / Merah | `26` / `27` |

*Catatan kelistrikan:* Modul RC522 memakai catu `3.3V`, sedangkan servo SG90 fisik wajib menggunakan *external 5V power supply* terpisah dengan *common GND* terhubung ke ESP32.

---

## 4. Device REST API

Semua request memakai metode `POST` dengan header `Content-Type: application/json`, `Accept: application/json`, dan `Authorization: Bearer <IOT_DEVICE_TOKEN>` (*rate limit* `throttle:120,1`).

| Endpoint | Contoh Payload | Fungsi |
| --- | --- | --- |
| `/api/device/heartbeat` | `{}` | Update `last_seen_at` perangkat online |
| `/api/device/authorize` | `{"uid":"86:C9:10:4E","direction":"entry"}` | Validasi akses & buat tiket `pending` |
| `/api/device/confirm` | `{"transaction_id":"UUID","outcome":"passed"}` | Catat `passed` atau `cancelled` |

- **Kode status:** `200` sukses, `401` token salah/belum diatur, `422` aturan parkir menolak (KTM tidak dikenal, kapasitas penuh, sesi ganda, transaksi sibuk/kedaluwarsa), `429` batas request tercapai.
- Masa berlaku tiket `pending` adalah **15 detik**, dan hanya ada satu transaksi gerbang yang dapat menunggu dalam satu waktu. Konfirmasi ulang pada transaksi `confirmed` bersifat *idempotent* (tidak menggandakan sesi).

---

## 5. Penanganan Gangguan Jaringan & Prosedur Petugas

- **Saat offline:** Kedua reader menolak pembukaan palang otomatis; petugas menangani akses darurat di lapangan sesuai prosedur operasional.
- **Selama kendaraan di bawah palang:** Ketika sensor IR aktif, ESP32 tidak memanggil request jaringan dan menahan palang tetap terbuka.
- **Putus koneksi setelah melintas:** Hasil lintasan disimpan di *non-volatile memory* (`Preferences`) ESP32 dan dicoba kirim ulang setiap `2 detik`. Gerbang menahan transaksi baru sampai sinkronisasi berhasil.
- **Mode rekonsiliasi (`RECONCILE`):** Jika konfirmasi melewati batas 15 detik atau perangkat *reboot* di tengah transaksi yang hasilnya belum pasti (`unknown`), firmware masuk ke mode `RECONCILE` (LED merah menyala).
  1. Admin membuka menu **Perangkat** (`/perangkat`), memeriksa kondisi kendaraan di lapangan, lalu memilih koreksi sudah lewat atau batal disertai alasan (minimal 10 karakter) yang tersimpan ke `parking_audits`.
  2. Setelah koreksi selesai dan sensor IR kosong, petugas mengirim perintah `RESUME` melalui Serial Monitor ESP32 untuk membersihkan catatan lokal dan mengembalikan alat ke mode `READY`.
- **Manual Exit:** Jika kendaraan keluar tanpa melewati transaksi API (misal saat gangguan listrik/jaringan), admin membuka `/riwayat`, memilih **Catat keluar manual** pada sesi aktif, dan mengisi alasan audit.

---

## 6. Checklist Pengujian & Automated Tests

### Automated Feature Tests
Jalankan seluruh test suite dari folder `website/` (menggunakan SQLite `:memory:` sehingga aman terhadap database lokal):
```bash
php artisan test
```

### Checklist Uji Skenario Demo
1. Uji tap kartu terdaftar, kartu tidak dikenal, *double entry*, keluar tanpa sesi aktif, dan kondisi parkir penuh.
2. Tap kartu lalu tahan agar kendaraan tidak melintas: setelah **10 detik** palang menutup otomatis (`cancelled`) dan slot tidak berkurang.
3. Tahan sensor IR aktif: palang tetap terbuka; setelah sensor kosong `700 ms`, hanya satu sesi yang tercatat.
4. Putuskan Wi-Fi sebelum tap (palang tetap tertutup) dan setelah kendaraan lewat (hasil antre di `Preferences` terkirim ulang saat Wi-Fi pulih).
5. Reboot ESP32 saat menunggu sensor IR: pastikan firmware masuk mode `RECONCILE`.
6. Uji login mahasiswa: pastikan riwayat mahasiswa lain dan seluruh route admin tidak bisa diakses (`403`).

*Tips operasional:* Cadangkan database dan file `.env` secara terpisah sebelum memperbarui aplikasi atau menjalankan migrasi versi baru.
