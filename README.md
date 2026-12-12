# MyParkir TULT

Aplikasi web monitoring dan manajemen parkir **TULT** berbasis **Laravel 12** yang terhubung langsung dengan gerbang IoT **ESP32** (RFID KTM + sensor halangan IR). Seluruh pantauan slot tersedia, status perangkat, hingga aktivitas keluar-masuk dapat dilihat secara *real-time* langsung melalui dashboard website.

Kapasitas awal area TULT adalah **500 slot** dengan timezone `Asia/Jakarta`.

---

## 1. Fitur Aplikasi Web

Aplikasi menerapkan *role-based access* yang terbagi untuk **Public**, **Student**, dan **Admin**.

### Public (Tanpa Login)
- **Info Ketersediaan Parkir (`/area-parkir`):** Menampilkan jumlah slot tersedia, terisi, kapasitas TULT dari gerbang IoT, serta ketersediaan area parkir tambahan dan daftar slotnya.

### Student (Mahasiswa)
- **Real-Time Dashboard (`/`):** Menampilkan ketersediaan slot TULT yang melakukan *auto-refresh* setiap **10 detik** lewat endpoint `/status` (plus pembaruan panel kendaraan dan notifikasi setiap **30 detik**), beserta status sesi parkir aktif pribadi.
- **Night Parking Notification:** Muncul otomatis di dashboard jika kendaraan masih tercatat parkir lewat pukul **22.00 WIB**, dengan tombol untuk menandai sudah dibaca.
- **Parking History (`/riwayat`):** Melihat riwayat jam masuk dan keluar pribadi lengkap dengan fitur search dan filter tanggal.
- **Fine Records (`/denda`):** Melihat catatan denda pribadi yang diinput oleh admin.

### Admin
- **Student & KTM Management (`/mahasiswa`):** CRUD data mahasiswa, NIM, UID kartu RFID KTM, nomor plat, jenis kendaraan, serta status aktif/nonaktif akun.
- **Capacity Settings (`/pengaturan`):** Mengatur kapasitas maksimal TULT dengan validasi agar tidak lebih kecil dari jumlah kendaraan dan reservasi aktif.
- **Extra Area & Slot Management (`/kelola-area`):** CRUD area parkir tambahan beserta label dan status isi masing-masing slot.
- **Fine Management (`/denda`):** CRUD catatan denda mahasiswa.
- **Device Monitoring & Audit Log (`/perangkat`):** Memantau status *online/offline* ESP32, melihat log transaksi gerbang, melakukan koreksi transaksi bermasalah (`resolve`), dan mencatat keluar manual (`manual_exit`) yang tersimpan ke *audit log*.

### Daftar Route Web Utama

| Route | Akses | Fungsi |
| --- | --- | --- |
| `/area-parkir` | Public | Ringkasan slot TULT dan area tambahan |
| `/login` | Guest | Halaman login akun |
| `/` | Auth | Real-time dashboard dan status parkir |
| `/riwayat` | Auth | Riwayat sesi masuk dan keluar |
| `/denda` | Auth | Lihat denda (Admin dapat kelola) |
| `/mahasiswa` | Admin | Kelola mahasiswa dan UID KTM |
| `/kelola-area` | Admin | Kelola area parkir dan slot |
| `/perangkat` | Admin | Monitor ESP32, koreksi, dan audit |

---

## 2. Arsitektur Sistem & Database

### System Architecture

```mermaid
graph LR
    U["Browser Public Student Admin"] --> W["Web App Laravel 12"]
    E["ESP32 Gate RFID IR Servo"] --> A["Device REST API"]
    A --> W
    W --> D["Database SQLite or MySQL"]
```

*Figure 1. Arsitektur integrasi aplikasi web Laravel 12, gerbang IoT ESP32, dan database.*

### Database ERD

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

*Figure 2. Entity Relationship Diagram (ERD) pada database MyParkir TULT.*

**Ringkasan 9 Tabel Domain:**
- **`users`**: Akun `admin`/`student`, `nim`, `uid` KTM, `plate`, `vehicle`, dan status `enabled`.
- **`parking_settings`**: Pengaturan `capacity` TULT (default `500`) dan `last_seen_at` perangkat IoT.
- **`gate_transactions`**: Tiket transaksi gerbang berbasis UUID (`pending`, `confirmed`, `cancelled`, `expired`) berumur 15 detik.
- **`parking_sessions`**: Log sesi parkir (`entered_at`, `exited_at`, serta snapshot plat dan UID saat masuk).
- **`parking_notices`**: Notifikasi kendaraan melewati pukul `22.00` WIB (unik per sesi dan tanggal malam).
- **`parking_audits`**: *Audit log* admin untuk koreksi transaksi (`resolve_passed`/`resolve_cancelled`) dan keluar manual (`manual_exit`).
- **`parking_areas` & `parking_slots`**: Data area parkir tambahan beserta label dan status isi setiap slot.
- **`parking_fines`**: Catatan denda mahasiswa (`amount`, `reason`, `issued_on`).

---

## 3. Integrasi IoT (ESP32, Wiring & API)

Supaya data okupansi tetap akurat, gerbang memakai alur dua tahap: tap KTM hanya membuat tiket `pending` (`/authorize`), lalu sesi masuk/keluar baru tercatat setelah sensor IR mendeteksi kendaraan benar-benar lewat (`/confirm`). Jika Wi-Fi terputus saat melapor, ESP32 menyimpan status transaksi ke *non-volatile memory* (`Preferences`) dan mengirim ulang otomatis begitu koneksi kembali normal.

### Gate Transaction Flow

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

*Figure 3. Sequence diagram transaksi gerbang dua tahap antara ESP32 dan backend Laravel.*

### Hardware Wiring Diagram

![Wiring Diagram ESP32](docs/wiring-esp32.png)

*Figure 4. Wiring rangkaian ESP32 dengan dual RFID MFRC522, sensor deteksi kendaraan (GPIO 32), servo SG90, LED indikator, dan buzzer.*

| Komponen | GPIO ESP32 |
| --- | --- |
| SPI (`SCK` / `MISO` / `MOSI`) | `18` / `19` / `23` |
| RFID Reader Masuk / Keluar (`CS`) | `5` / `17` |
| RFID Reset (`RST`) | `22` |
| IR Obstacle Sensor (Active LOW) | `32` |
| Servo Palang (PWM) | `25` |
| Buzzer | `14` |
| LED Hijau / Merah | `26` / `27` |

*Catatan hardware:* Modul RC522 memakai `3.3V`, sedangkan servo SG90 fisik wajib memakai *external 5V power supply* dengan *common GND* tersambung ke ESP32.

### Device REST API

Semua *request* memakai method `POST` dengan header `Authorization: Bearer <IOT_DEVICE_TOKEN>` dan `Accept: application/json` (*rate limit* `throttle:120,1`).

| Endpoint | Fungsi |
| --- | --- |
| `/api/device/heartbeat` | Update `last_seen_at` status online ESP32 |
| `/api/device/authorize` | Validasi KTM, sesi, kapasitas dan buat tiket `pending` |
| `/api/device/confirm` | Konfirmasi lintasan (`passed`) atau batal (`cancelled`) |

---

## 4. Cara Menjalankan Aplikasi

### Kebutuhan Sistem
- **Website:** PHP `>= 8.2` (`mbstring`, `xml`, `curl`, `zip`, `sqlite3` atau `pdo_mysql`) dan Composer 2. Node.js tidak wajib karena aset CSS/JS sudah tersedia di `website/public/assets/`.
- **Firmware ESP32:** Arduino IDE dengan board ESP32 serta library `MFRC522`, `ESP32Servo`, dan `ArduinoJson` (v7).

### Menjalankan Website Laravel

1. Masuk ke folder `website/`, salin `.env.example` menjadi `.env`, dan buat file kosong `database/database.sqlite` (jika menggunakan SQLite).
2. Install dependency dan siapkan database:
   ```bash
   cd website
   composer install --no-interaction
   php artisan key:generate
   php artisan migrate
   ```

3. Isi `IOT_DEVICE_TOKEN` di `website/.env` dengan token acak, misalnya lewat:
   ```bash
   php -r "echo bin2hex(random_bytes(32)), PHP_EOL;"
   ```

4. *(Opsional)* Buat akun demo (`admin@myparkir.test` & `mahasiswa@myparkir.test`) atau buat akun admin sendiri:
   ```bash
   php artisan db:seed --class=DemoSeeder
   # atau buat admin manual:
   php artisan parking:admin
   ```

5. Jalankan local server:
   ```bash
   php artisan serve
   ```
   Buka `http://127.0.0.1:8000`. Jika ingin diakses perangkat ESP32 dalam satu jaringan Wi-Fi, jalankan `php artisan serve --host=0.0.0.0 --port=8000` dan gunakan IP lokal perangkat server.

### Menjalankan Automated Tests

Jalankan seluruh *feature tests* dari folder `website/` (memakai SQLite `:memory:` sehingga tidak mengubah database lokal):

```bash
php artisan test
```

### Setup Firmware ESP32 (Opsional)

1. Buka `firmware/tult_online/`, lalu salin `config.example.h` menjadi `config.h`.
2. Isi `WIFI_SSID`, `WIFI_PASSWORD`, `API_BASE` (`http://<LOCAL_IP>:8000/api/device`), dan `DEVICE_TOKEN` (samakan dengan `IOT_DEVICE_TOKEN`).
3. Upload `tult_online.ino` ke ESP32 dan pantau log melalui Serial Monitor (`115200` baud).

Panduan instalasi dan akun demo selengkapnya tersedia di [website/PANDUAN.md](website/PANDUAN.md).

---

## 5. Struktur Repository & Tim Pengembang

```text
Smart-Parking/
├── .gitignore
├── LICENSE
├── README.md
├── docs/
│   └── wiring-esp32.png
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
    ├── resources/views/        (Blade templates)
    ├── routes/                 (web.php, api.php, console.php)
    └── tests/Feature/          (Feature tests)
```

### Kontribusi Tim

| GitHub | Kontribusi |
| --- | --- |
| Mohammad Rizki Dwi Saputra `rizkidsaputra` | Arsitektur backend Laravel, core `Parking` service, Device REST API & auth middleware, dan firmware ESP32 |
| Ferdy Athaya Ramadhan `FerdyAthaya` | Web auth, dashboard utama, CRUD data mahasiswa/KTM, riwayat parkir, dan web routes |
| Muhammad Rafly Al-Farizky `alfarizzky` | Modul CRUD area parkir tambahan, slot parkir, dan catatan denda (`WebproController`) |
| Muhammad Rilvandio Febrian`rilvandio12` | Frontend layout Blade, styling CSS, dan real-time auto-refresh JS (`app.js`) |
| Witness Moses Simanjuntak`noodleayam` | Monitoring perangkat, koreksi transaksi, manual exit + audit log, middleware, dan feature tests |
| Muhammad Wahyu Firmandana `yuu-js` | Database migrations, `DemoSeeder`, dan panduan operasional (`PANDUAN.md`) |

---

## Authors

<div align="center">

<table>
<tr>
<td align="center" width="33%">
<a href="https://github.com/rizkidsaputra">
<img src="https://github.com/rizkidsaputra.png" width="100px"/><br/>
<b>Mohammad Rizki Dwi Saputra</b>
</a><br/>
<sub>Lead Backend &amp; IoT Developer</sub>
</td>
<td align="center" width="33%">
<a href="https://github.com/FerdyAthaya">
<img src="https://github.com/FerdyAthaya.png" width="100px"/><br/>
<b>Ferdy Athaya Ramahdhan</b>
</a><br/>
<sub>Web Auth &amp; Dashboard Developer</sub>
</td>
<td align="center" width="33%">
<a href="https://github.com/alfarizzky">
<img src="https://github.com/alfarizzky.png" width="100px"/><br/>
<b>Muhammad Rafly Al-Farizky</b>
</a><br/>
<sub>Area, Slot &amp; Fine Developer</sub>
</td>
</tr>
<tr>
<td align="center" width="33%">
<a href="https://github.com/rilvandio12">
<img src="https://github.com/rilvandio12.png" width="100px"/><br/>
<b>Muhammad Rilvandio Febrian</b>
</a><br/>
<sub>Frontend Developer</sub>
</td>
<td align="center" width="33%">
<a href="https://github.com/noodleayam">
<img src="https://github.com/noodleayam.png" width="100px"/><br/>
<b>Witness Moses Simanjuntak</b>
</a><br/>
<sub>Device Audit &amp; QA Developer</sub>
</td>
<td align="center" width="33%">
<a href="https://github.com/yuu-js">
<img src="https://github.com/yuu-js.png" width="100px"/><br/>
<b>Muhammad Wahyu Firmandana</b>
</a><br/>
<sub>Database &amp; Docs Developer</sub>
</td>
</tr>
</table>

</div>

---

## License

Proyek ini dirilis di bawah [MIT License](LICENSE).
