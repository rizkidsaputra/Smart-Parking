# MyParkir TULT

Aplikasi web manajemen dan monitoring parkir **TULT** berbasis **Laravel 12** yang terintegrasi dengan gerbang IoT **ESP32** (pembaca RFID KTM dan sensor halangan IR) serta pengiriman statistik berkala ke **ThingSpeak**.

Kapasitas awal area TULT adalah **500 kendaraan** dengan zona waktu aplikasi `Asia/Jakarta`.

---

## 1. Fitur Aplikasi Web

Aplikasi web memisahkan hak akses menjadi tiga peran utama: **Publik**, **Mahasiswa**, dan **Admin**.

### Akses Publik (Tanpa Login)
- **Informasi Area Parkir (`/area-parkir`):** Menampilkan jumlah kendaraan aktif dan sisa slot TULT secara langsung, beserta daftar area parkir tambahan dan ketersediaan slotnya.

### Mahasiswa
- **Dashboard Pribadi (`/`):** Melihat ringkasan okupansi TULT dan status sesi parkir aktif milik sendiri.
- **Notifikasi Parkir Malam:** Muncul otomatis di dashboard apabila kendaraan masih tercatat parkir melewati pukul **22.00 WIB**, dan dapat ditandai sudah dibaca.
- **Riwayat Parkir (`/riwayat`):** Melihat daftar riwayat waktu masuk dan keluar pribadi dengan filter pencarian dan tanggal.
- **Catatan Denda (`/denda`):** Melihat daftar denda pribadi yang dicatat oleh admin.

### Admin
- **Manajemen Mahasiswa & KTM (`/mahasiswa`):** Menambah dan memperbarui data akun mahasiswa, NIM, UID kartu RFID KTM, nomor plat, jenis kendaraan, serta status aktif/nonaktif akun.
- **Pengaturan Kapasitas (`/pengaturan`):** Mengubah kapasitas maksimal parkir TULT dengan validasi terhadap jumlah kendaraan dan reservasi aktif.
- **Manajemen Area & Slot Tambahan (`/kelola-area`):** CRUD area parkir di luar TULT beserta slot parkir di dalamnya.
- **Manajemen Denda (`/denda`):** Mencatat, mengubah, dan menghapus data denda parkir mahasiswa.
- **Monitoring Perangkat & Audit (`/perangkat`):** Memantau status online ESP32, melihat log transaksi gerbang, melakukan koreksi transaksi bermasalah (`resolve`), serta mencatat keluar manual (`manual_exit`) yang tersimpan ke log audit.

### Daftar Route Web Utama

| Route | Akses | Fungsi |
| --- | --- | --- |
| `/area-parkir` | Publik | Ringkasan slot TULT dan area tambahan |
| `/login` | Tamu | Halaman masuk akun |
| `/` | Login | Dashboard statistik dan status parkir |
| `/riwayat` | Login | Riwayat sesi masuk dan keluar |
| `/denda` | Login | Lihat denda (Admin dapat kelola) |
| `/mahasiswa` | Admin | Kelola akun mahasiswa dan UID KTM |
| `/kelola-area` | Admin | Kelola area parkir dan slot |
| `/perangkat` | Admin | Pantau ESP32, koreksi, dan audit |

---

## 2. Arsitektur Sistem dan Database

### Arsitektur Sistem

```mermaid
flowchart LR
    U[Browser Publik Mahasiswa Admin] --> W[Aplikasi Web Laravel 12]
    E[ESP32 RFID dan Sensor IR] --> A[REST API Perangkat]
    A --> W
    W --> D[(Database SQLite atau MySQL)]
    W --> T[ThingSpeak Cloud]
```

*Figure 1. Alur integrasi aplikasi web Laravel 12, gerbang IoT ESP32, database, dan ThingSpeak.*

### Relasi Basis Data

```mermaid
erDiagram
    users ||--o{ parking_sessions : memiliki
    users ||--o{ gate_transactions : melakukan
    users ||--o{ parking_notices : menerima
    users ||--o{ parking_audits : mencatat
    users ||--o{ parking_fines : dikenai
    parking_sessions ||--o{ parking_notices : memicu
    parking_areas ||--o{ parking_slots : berisi
```

*Figure 2. Relasi antar tabel domain pada database MyParkir TULT.*

**Ringkasan 9 Tabel Domain:**
- **`users`**: Data akun `admin`/`student`, `nim`, `uid` KTM, `plate`, `vehicle`, dan status `enabled`.
- **`parking_settings`**: Konfigurasi `capacity` TULT (default `500`) dan waktu kontak terakhir perangkat (`last_seen_at`).
- **`gate_transactions`**: Tiket transaksi gerbang berformat UUID (`pending`, `confirmed`, `cancelled`, `expired`) berumur 15 detik.
- **`parking_sessions`**: Catatan kunjungan parkir (`entered_at`, `exited_at`, serta snapshot plat dan UID saat masuk).
- **`parking_notices`**: Notifikasi kendaraan melewati pukul `22.00` WIB (unik per sesi dan tanggal malam).
- **`parking_audits`**: Jejak audit admin untuk aksi koreksi transaksi (`resolve_passed`/`resolve_cancelled`) dan keluar manual (`manual_exit`).
- **`parking_areas` & `parking_slots`**: Data area parkir tambahan non-IoT beserta label dan status isi setiap slot.
- **`parking_fines`**: Catatan denda mahasiswa (`amount`, `reason`, `issued_on`).

---

## 3. Integrasi IoT (ESP32, API, dan ThingSpeak)

Agar jumlah kendaraan selalu akurat, gerbang tidak langsung mencatat masuk/keluar saat kartu ditempel. Server menerbitkan tiket `pending` terlebih dahulu, lalu sesi baru berubah setelah sensor IR memastikan kendaraan benar-benar melintas. Jika koneksi terputus saat melapor, ESP32 menyimpan status transaksi di memori *flash* (`Preferences`) untuk dikirim ulang otomatis.

```mermaid
sequenceDiagram
    participant M as Mahasiswa
    participant E as ESP32 Gerbang
    participant S as Server Laravel
    M->>E: Tap kartu KTM RFID
    E->>S: POST authorize uid dan direction
    alt Ditolak
        S-->>E: HTTP 401 atau 422
        E->>M: LED Merah dan Buzzer
    else Diizinkan
        S-->>E: HTTP 200 transaction_id pending
        E->>M: Palang terbuka dan LED Hijau
        alt Kendaraan melintas
            E->>S: POST confirm outcome passed
            S-->>E: Sesi masuk atau keluar tersimpan
        else Timeout 10 detik
            E->>S: POST confirm outcome cancelled
            S-->>E: Transaksi batal dan kuota tetap
        end
    end
```

*Figure 3. Alur komunikasi dua tahap antara gerbang ESP32 dan server Laravel.*

### Endpoint API Perangkat

Semua request memakai metode `POST` dengan header `Authorization: Bearer <IOT_DEVICE_TOKEN>` dan `Accept: application/json` (batas `throttle:120,1`).

| Endpoint | Fungsi |
| --- | --- |
| `/api/device/heartbeat` | Menandai perangkat ESP32 aktif (`last_seen_at`) |
| `/api/device/authorize` | Cek KTM, sesi, dan kapasitas lalu buat tiket `pending` |
| `/api/device/confirm` | Konfirmasi lintasan (`passed`) atau batal (`cancelled`) |

### Pemetaan Pin ESP32

| Komponen | GPIO ESP32 |
| --- | --- |
| SPI (`SCK` / `MISO` / `MOSI`) | `18` / `19` / `23` |
| RFID Reader Masuk / Keluar (`CS`) | `5` / `17` |
| RFID Reset (`RST`) | `22` |
| Sensor Obstacle IR (Active LOW) | `32` |
| Servo Palang (PWM) | `25` |
| Buzzer | `14` |
| LED Hijau / Merah | `26` / `27` |

*Catatan hardware:* Modul RC522 menggunakan `3.3V`, sedangkan servo SG90 fisik disarankan menggunakan catu daya `5V` terpisah dengan *ground* (`GND`) tersambung bersama ESP32.

### Sinkronisasi ThingSpeak (Opsional)

Command `php artisan parking:thingspeak` (atau otomatis tiap menit lewat scheduler) mengirim 4 statistik TULT ke ThingSpeak:
- `field1`: Kendaraan sedang parkir (`occupied`)
- `field2`: Slot tersedia (`available`)
- `field3`: Masuk hari ini (`entries`)
- `field4`: Keluar hari ini (`exits`)

---

## 4. Cara Menjalankan Aplikasi

### Kebutuhan Sistem
- **Website:** PHP `>= 8.2` (`mbstring`, `xml`, `curl`, `zip`, `sqlite3` atau `pdo_mysql`) dan Composer 2. Node.js tidak wajib karena aset CSS/JS sudah tersedia lokal di `website/public/assets/`.
- **Firmware ESP32:** Arduino IDE dengan board ESP32 serta library `MFRC522`, `ESP32Servo`, dan `ArduinoJson` (v7).

### Menjalankan Website Laravel (Linux / Lokal)

1. Pasang dependensi sistem (contoh Linux Mint / Ubuntu):
   ```bash
   sudo apt update
   sudo apt install unzip composer php-cli php-mbstring php-xml php-curl php-zip php-sqlite3
   ```

2. Masuk ke folder `website`, siapkan `.env`, database SQLite, dan jalankan migrasi:
   ```bash
   cd website
   cp -n .env.example .env
   touch database/database.sqlite
   composer install --no-interaction
   php artisan key:generate
   php artisan migrate
   ```

3. Isi `IOT_DEVICE_TOKEN` di `website/.env` dengan string acak, misalnya lewat:
   ```bash
   php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
   ```

4. *(Opsional)* Buat akun demo lokal (`admin@myparkir.test` & `mahasiswa@myparkir.test`) atau buat akun admin sendiri:
   ```bash
   php artisan db:seed --class=DemoSeeder
   # atau buat admin manual:
   php artisan parking:admin
   ```

5. Jalankan server Laravel:
   ```bash
   php artisan serve
   ```
   Buka `http://127.0.0.1:8000`. Jika ingin diakses oleh ESP32 dalam satu Wi-Fi, jalankan `php artisan serve --host=0.0.0.0 --port=8000` dan gunakan IP laptop (`hostname -I`).

### Pengujian Backend

Jalankan seluruh *automated test* dari folder `website/` (memakai SQLite `:memory:` sehingga tidak merusak database lokal):

```bash
php artisan test
```

### Setup Firmware ESP32 & ThingSpeak (Opsional)

1. Buka `firmware/tult_online/`, salin `config.example.h` menjadi `config.h`.
2. Isi `WIFI_SSID`, `WIFI_PASSWORD`, `API_BASE` (`http://<IP_LAPTOP>:8000/api/device`), dan `DEVICE_TOKEN` (samakan dengan `IOT_DEVICE_TOKEN`).
3. Upload `tult_online.ino` ke ESP32 dan buka Serial Monitor (`115200` baud).
4. Untuk ThingSpeak, isi `THINGSPEAK_WRITE_API_KEY` di `website/.env`, lalu jalankan `php artisan parking:thingspeak` atau `php artisan schedule:work`.

Panduan operasional lengkap untuk Windows, Linux Mint, dan detail demo tersedia di [website/PANDUAN.md](website/PANDUAN.md).

---

## 5. Struktur Repository dan Tim Pengembang

```text
Smart-Parking/
├── .gitignore
├── README.md
├── firmware/tult_online/
│   ├── config.example.h
│   ├── libraries.txt
│   └── tult_online.ino
└── website/
    ├── PANDUAN.md
    ├── app/Http/Controllers/   (ParkirController, WebproController, DeviceController)
    ├── app/Http/Middleware/    (Device, Admin, Enabled)
    ├── app/Services/           (Parking.php)
    ├── database/migrations/    (Skema tabel parkir, audit, area, slot, denda)
    ├── database/seeders/       (DemoSeeder.php)
    ├── public/assets/          (CSS & JS lokal)
    ├── resources/views/        (Tampilan Blade)
    ├── routes/                 (web.php, api.php, console.php)
    └── tests/Feature/          (ParkingTest, WebproParkingTest, ThingSpeakTest)
```

| GitHub | Kontribusi |
| --- | --- |
| `rizkidsaputra` | Firmware ESP32, core service parkir, API perangkat, & ThingSpeak |
| `rilvandio12` | Frontend layout, tampilan awal, & aset CSS/JS lokal |
| `alfarizzky` | Modul area parkir tambahan, slot, & denda |
| `FerdyAthaya` | Autentikasi, dashboard, manajemen mahasiswa, & riwayat |
| `Witt` | Monitoring perangkat, audit, middleware, & test parkir |
| `yuu-js` | Skema migrasi database, seeder demo, & `PANDUAN.md` |
