# MyParkir TULT — Sistem Smart Parking Terintegrasi Berbasis ESP32, RFID, Sensor IR, Laravel 12, dan ThingSpeak

[![Framework](https://img.shields.io/badge/Laravel-12-FF2D20?logo=laravel&logoColor=white)](https://laravel.com)
[![IoT](https://img.shields.io/badge/Firmware-ESP32%20Arduino-00979D?logo=espressif&logoColor=white)](firmware/tult_online/tult_online.ino)
[![Telemetry](https://img.shields.io/badge/Cloud-ThingSpeak-0076A8)](https://thingspeak.com)
[![Timezone](https://img.shields.io/badge/Timezone-Asia%2FJakarta-blue)](#)

> **Abstrak Singkat:** **MyParkir TULT** merupakan purwarupa sistem manajemen dan pemantauan parkir cerdas (*smart parking*) yang mengintegrasikan node perangkat keras Internet of Things (IoT) berbasis mikrokontroler **ESP32** dengan aplikasi web **Laravel 12** serta layanan telemetri cloud **ThingSpeak**. Sistem ini dirancang untuk area parkir TULT dengan kapasitas awal **500 kendaraan** pada zona waktu `Asia/Jakarta`. Identitas pengguna divalidasi menggunakan Kartu Tanda Mahasiswa (KTM) berbasis **RFID (MFRC522)**, sedangkan perpindahan fisik kendaraan melewati palang diverifikasi menggunakan sensor halangan **Inframerah (IR)**. Untuk menjamin konsistensi antara kondisi fisik gerbang dan basis data, sistem menerapkan protokol transaksi dua tahap (*authorize–confirm*) dengan penguncian baris basis data (*pessimistic locking*), penyimpanan *non-volatile* (`Preferences`) pada ESP32 untuk pemulihan kegagalan jaringan maupun *reboot*, serta antarmuka web berbasis peran (*Admin*, *Mahasiswa*, dan *Publik*).

---

## Daftar Isi

1. [Latar Belakang dan Kontribusi Sistem](#1-latar-belakang-dan-kontribusi-sistem)
2. [Arsitektur Sistem](#2-arsitektur-sistem)
3. [Mekanisme Protokol Transaksi Gerbang](#3-mekanisme-protokol-transaksi-gerbang)
4. [Finite State Machine (FSM) Firmware ESP32](#4-finite-state-machine-fsm-firmware-esp32)
5. [Perancangan Basis Data](#5-perancangan-basis-data)
6. [Perancangan Perangkat Keras dan Pemetaan Pin](#6-perancangan-perangkat-keras-dan-pemetaan-pin)
7. [Ringkasan Fitur Utama](#7-ringkasan-fitur-utama)
8. [Spesifikasi Kontrak REST API Perangkat](#8-spesifikasi-kontrak-rest-api-perangkat)
9. [Struktur Repository dan Tim Pengembang](#9-struktur-repository-dan-tim-pengembang)
10. [Panduan Instalasi, Konfigurasi, dan Pengujian](#10-panduan-instalasi-konfigurasi-dan-pengujian)
11. [Batasan Sistem dan Ruang Lingkup Validasi](#11-batasan-sistem-dan-ruang-kup-validasi)

---

## 1. Latar Belakang dan Kontribusi Sistem

Sistem kontrol gerbang parkir konvensional sering menghadapi dua permasalahan utama: (1) pencatatan okupansi dilakukan langsung saat kartu dipindai (*tap*) sehingga kendaraan yang batal melintas tetap terhitung masuk, dan (2) putusnya koneksi jaringan atau daya listrik di tengah transaksi menyebabkan ketidaksinkronan antara posisi palang fisik dengan status sesi di server.

**MyParkir TULT** menyelesaikan permasalahan tersebut melalui empat kontribusi rancangan:

1. **Protokol Otorisasi–Konfirmasi Dua Tahap (`authorize`–`confirm`):** Pemindaian RFID hanya menerbitkan tiket transaksi berstatus `pending` berumur **15 detik** tanpa mengubah jumlah okupansi. Sesi parkir baru tercatat atau ditutup setelah sensor IR mengonfirmasi kendaraan benar-benar melintas (`passed`) atau dibatalkan (`cancelled`).
2. **Serialisasi Transaksi Tunggal Berbasis Penguncian Basis Data:** Seluruh perubahan gerbang dijalankan di dalam transaksi basis data dengan `lockForUpdate()` pada tabel `parking_settings`, menjamin hanya terdapat satu transaksi `pending` aktif secara global dan mencegah kondisi balap (*race condition*) akibat pemindaian ganda.
3. **Pemulihan Kegagalan Berbasis Memori Non-Volatile (NVS):** Firmware ESP32 menyimpan `transaction_id` dan `outcome` ke modul `Preferences` sebelum mengirim konfirmasi ke server. Apabila terjadi gangguan Wi-Fi atau *reboot*, perangkat melakukan pengiriman ulang otomatis maupun masuk ke mode `RECONCILE` agar petugas dapat melakukan pemeriksaan manual melalui panel `/perangkat`.
4. **Integrasi Web Programming & Telemetri Cloud:** Selain mencatat sesi IoT otomatis pada area TULT, sistem menyediakan portal informasi publik `/area-parkir`, manajemen area parkir tambahan beserta slotnya, pencatatan denda, notifikasi kendaraan melewati pukul `22:00` WIB, jejak audit petugas, serta pengiriman statistik agregat ke ThingSpeak setiap menit.

---

## 2. Arsitektur Sistem

Secara garis besar, arsitektur sistem terdiri atas tiga lapisan utama: **Lapisan Perangkat Keras (*Edge/Perception Layer*)** pada gerbang parkir, **Lapisan Layanan & Aplikasi (*Application & Data Layer*)** pada server Laravel 12, serta **Lapisan Klien & Telemetri (*Presentation & Cloud Layer*)** untuk pengguna web dan ThingSpeak.

```mermaid
flowchart LR
    subgraph EDGE["Lapisan Perangkat Keras (Gerbang TULT)"]
        KTM["KTM RFID (13.56 MHz)"] --> RDR["2x Reader RC522 (Masuk & Keluar)"]
        IR["Sensor Halangan IR (Active LOW)"] --> ESP["ESP32 DevKit V1"]
        RDR --> ESP
        ESP --> ACT["Aktuator: Servo SG90, LED, Buzzer"]
        ESP <--> NVS["NVS Preferences (Tx Recovery)"]
    end

    subgraph SERVER["Lapisan Aplikasi & Basis Data (Laravel 12)"]
        API["REST API /api/device/* (Bearer Token)"] --> SVC["Parking Service (Lock & State Machine)"]
        SVC --> DB[("Basis Data Relasional (SQLite / MySQL)")]
        WEB["Web Controller & Middleware"] <--> DB
        SCH["Laravel Scheduler (Tiap 1 Menit)"] --> SVC
    end

    subgraph CLOUD["Lapisan Presentasi & Cloud"]
        USR["Browser: Publik, Mahasiswa, Admin"] <--> WEB
        SCH -->|"HTTPS POST (4 Field Agregat)"| TS["ThingSpeak Cloud"]
    end

    ESP -->|"HTTP/JSON (authorize, confirm, heartbeat)"| API
```

*Figure 1. Arsitektur sistem MyParkir TULT yang menghubungkan perangkat gerbang ESP32, backend REST API & web Laravel 12, basis data relasional, antarmuka pengguna, dan telemetri cloud ThingSpeak.*

---

## 3. Mekanisme Protokol Transaksi Gerbang

Setiap kali pengguna menempelkan KTM pada reader masuk (*entry*) atau keluar (*exit*), perangkat ESP32 dan server menjalankan protokol sinkronisasi transaksi dua tahap sebagaimana diilustrasikan pada **Figure 2**.

```mermaid
sequenceDiagram
    actor Mhs as Mahasiswa (KTM)
    participant ESP as ESP32 (Firmware Online)
    participant NVS as NVS Preferences
    participant API as Laravel API & Parking Service
    participant DB as Database

    Mhs->>ESP: Tap KTM pada Reader (Entry / Exit)
    ESP->>ESP: Cek mode READY & sensor IR kosong
    ESP->>API: POST /api/device/authorize {uid, direction}
    API->>DB: Lock parking_settings & validasi user/kapasitas/sesi

    alt Ditolak (401 / 422 / jaringan gagal)
        API-->>ESP: HTTP 4xx atau timeout
        ESP->>ESP: Nyalakan LED Merah & Buzzer tolak (1200 ms)
    else Diizinkan (HTTP 200, allowed: true)
        DB-->>API: Buat gate_transactions (state: pending, TTL 15 dtk)
        API-->>ESP: {allowed: true, transaction_id, expires_in: 15}
        ESP->>NVS: Simpan tx = transaction_id, outcome = unknown
        ESP->>ESP: Buka palang 90 deg, LED Hijau, masuk mode WAIT_PASS

        alt Kendaraan melintas & IR kosong 700 ms
            ESP->>ESP: Tutup palang 0 deg
            ESP->>NVS: Simpan outcome = passed
            ESP->>API: POST /api/device/confirm {transaction_id, outcome: passed}
            API->>DB: Buat/tutup parking_sessions & state = confirmed
            API-->>ESP: {ok: true}
            ESP->>NVS: Hapus catatan tx & kembali ke READY
        else Tidak melintas dalam 10 detik
            ESP->>ESP: Tutup palang 0 deg
            ESP->>NVS: Simpan outcome = cancelled
            ESP->>API: POST /api/device/confirm {transaction_id, outcome: cancelled}
            API->>DB: Ubah state = cancelled (okupansi tidak berubah)
            API-->>ESP: {ok: true}
            ESP->>NVS: Hapus catatan tx & kembali ke READY
        end
    end
```

*Figure 2. Diagram sekuensial protokol otorisasi dan konfirmasi dua tahap antara node ESP32 dan backend Laravel.*

---

## 4. Finite State Machine (FSM) Firmware ESP32

Perilaku kendali waktu nyata pada [tult_online.ino](firmware/tult_online/tult_online.ino) dimodelkan sebagai *Finite State Machine* (FSM) empat keadaan (`READY`, `WAIT_PASS`, `REPORT`, dan `RECONCILE`) untuk memastikan gerbang tidak pernah melakukan permintaan jaringan saat kendaraan tepat berada di bawah palang, serta tetap aman apabila terjadi gangguan daya atau koneksi.

```mermaid
stateDiagram-v2
    [*] --> READY: Boot bersih, sensor IR kosong, tidak ada tx tertunda
    [*] --> RECONCILE: Boot dengan sensor IR terhalang atau outcome unknown
    [*] --> REPORT: Boot dengan tx tersimpan (passed / cancelled) & IR kosong

    READY --> WAIT_PASS: Tap KTM valid, server mengizinkan, simpan tx ke NVS
    WAIT_PASS --> REPORT: Kendaraan lewat lalu IR kosong 700 ms (outcome = passed)
    WAIT_PASS --> REPORT: Timeout 10 detik tanpa kendaraan (outcome = cancelled)
    REPORT --> READY: Server mengembalikan HTTP 200 ok = true (hapus NVS)
    REPORT --> REPORT: Gangguan jaringan / HTTP 5xx (coba ulang tiap 2 detik)
    REPORT --> RECONCILE: Server menolak (HTTP 401 / 403 / 422)
    RECONCILE --> READY: Petugas cek /perangkat lalu kirim RESUME serial (IR kosong)
```

*Figure 3. Finite State Machine (FSM) pengendali gerbang pada firmware ESP32 `tult_online` termasuk jalur pemulihan pasca-gangguan.*

**Mekanisme keandalan tambahan pada firmware:**
- **Isolasi Jaringan Saat Melintas:** Ketika berada pada state `WAIT_PASS`, ESP32 tidak mengirim permintaan HTTP apa pun agar latensi jaringan tidak mengganggu pembacaan sensor IR dan aktuasi servo.
- **Heartbeat Periodik:** Pada state `READY` maupun `RECONCILE`, firmware mengirim `POST /api/device/heartbeat` setiap **15 detik**; server menganggap perangkat berstatus *online* apabila `last_seen_at` berjarak kurang dari **45 detik**.
- **Pemulihan Pasca-Reboot:** Jika catu daya terputus setelah palang terbuka namun sebelum kendaraan terkonfirmasi (`outcome = unknown`), firmware sengaja masuk ke state `RECONCILE` saat menyala kembali untuk mencegah asumsi palsu terhadap okupansi.

---

## 5. Perancangan Basis Data

Skema basis data pada aplikasi Laravel didefinisikan dalam tiga file migrasi domain (`create_parking_tables`, `create_parking_audits`, dan `create_webpro_parking_tables`) yang membentuk **9 tabel domain utama**, seperti ditunjukkan pada **Figure 4**.

```mermaid
erDiagram
    users ||--o{ gate_transactions : "melakukan"
    users ||--o{ parking_sessions : "memiliki"
    users ||--o{ parking_notices : "menerima"
    users ||--o{ parking_audits : "mencatat (admin)"
    users ||--o{ parking_fines : "dikenai"
    parking_sessions ||--o{ parking_notices : "memicu"
    parking_areas ||--o{ parking_slots : "memiliki"

    users {
        bigint id PK
        string name
        string email UK
        string role
        string nim UK
        string uid UK
        string plate UK
        string vehicle
        boolean enabled
    }
    parking_settings {
        bigint id PK
        int capacity
        timestamp last_seen_at
    }
    gate_transactions {
        uuid id PK
        bigint user_id FK
        string direction
        string state
        timestamp expires_at
    }
    parking_sessions {
        bigint id PK
        bigint user_id FK
        string plate
        string uid
        timestamp entered_at
        timestamp exited_at
        uuid entry_transaction UK
        uuid exit_transaction UK
    }
    parking_notices {
        bigint id PK
        bigint user_id FK
        bigint parking_session_id FK
        date night
        timestamp read_at
    }
    parking_audits {
        bigint id PK
        bigint admin_id FK
        string action
        string reference
        text reason
        timestamp created_at
    }
    parking_areas {
        bigint id PK
        string name UK
        string location
        int capacity
    }
    parking_slots {
        bigint id PK
        bigint parking_area_id FK
        string label
        boolean occupied
    }
    parking_fines {
        bigint id PK
        bigint user_id FK
        int amount
        string reason
        date issued_on
    }
```

*Figure 4. Entity Relationship Diagram (ERD) basis data relasional sistem MyParkir TULT.*

| Tabel | Fungsi Utama dalam Sistem |
| --- | --- |
| `users` | Menyimpan akun `admin` dan `student`, identitas KTM (`nim`, `uid`, `plate`, `vehicle`), serta status aktif (`enabled`). |
| `parking_settings` | Menyimpan konfigurasi kapasitas area TULT (default `500`) dan `last_seen_at` perangkat IoT pada baris `id = 1`. |
| `gate_transactions` | Mencatat tiket otorisasi gerbang berformat UUID (`pending`, `confirmed`, `cancelled`, `expired`) dengan batas kedaluwarsa 15 detik. |
| `parking_sessions` | Mencatat riwayat masuk hingga keluar (`exited_at` kosong menandakan kendaraan sedang parkir) beserta *snapshot* plat dan UID. |
| `parking_notices` | Menyimpan notifikasi kendaraan yang masih terparkir melewati pukul `22:00` WIB secara unik per `(parking_session_id, night)`. |
| `parking_audits` | Mencatat log akuntabilitas admin saat melakukan rekonsiliasi transaksi (`resolve_passed`/`resolve_cancelled`) atau keluar manual (`manual_exit`). |
| `parking_areas` & `parking_slots` | Mengelola data area parkir tambahan non-IoT beserta label dan status okupansi tiap slotnya. |
| `parking_fines` | Mencatat riwayat denda parkir mahasiswa (`amount`, `reason`, `issued_on`) yang dikelola oleh admin. |

---

## 6. Perancangan Perangkat Keras dan Pemetaan Pin

Perangkat keras pada gerbang terdiri atas satu mikrokontroler ESP32 DevKit V1 yang terhubung ke dua modul pembaca RFID MFRC522 melalui bus SPI bersama (dipisahkan jalur *Chip Select* `CS`), satu sensor halangan inframerah (*obstacle IR*), satu motor servo SG90 sebagai palang, serta indikator LED merah/hijau dan *buzzer*.

```mermaid
flowchart LR
    subgraph PSU["Catu Daya"]
        PWR33["Regulator 3.3V ESP32"]
        PWR5["Catu Daya 5V Eksternal (Servo) + Common GND"]
    end

    subgraph ESP["ESP32 DevKit V1"]
        SPI["Bus SPI: SCK=18, MISO=19, MOSI=23, RST=22"]
        CS["CS Masuk=5 | CS Keluar=17"]
        GPIO_IN["Input IR: GPIO 32 (INPUT_PULLUP)"]
        GPIO_OUT["Aktuator: Servo=25, Buzzer=14, Hijau=26, Merah=27"]
    end

    PWR33 -->|"VCC 3.3V"| RC_IN["RFID RC522 Masuk"]
    PWR33 -->|"VCC 3.3V"| RC_OUT["RFID RC522 Keluar"]
    SPI <--> RC_IN
    SPI <--> RC_OUT
    CS --> RC_IN
    CS --> RC_OUT

    IRMOD["Sensor Obstacle IR (Active LOW)"] -->|"OUT"| GPIO_IN
    GPIO_OUT -->|"PWM 50 Hz"| SRV["Servo SG90 (Palang)"]
    PWR5 -->|"VCC 5V & GND"| SRV
    GPIO_OUT --> IND["LED Hijau, LED Merah, Buzzer"]
```

*Figure 5. Skema antarmuka perangkat keras dan distribusi jalur sinyal/daya pada node gerbang ESP32.*

| Komponen | Pin ESP32 (GPIO) | Konfigurasi / Keterangan Teknis |
| --- | --- | --- |
| Bus SPI (`SCK` / `MISO` / `MOSI`) | `18` / `19` / `23` | Bus SPI bersama untuk kedua modul RC522 |
| RFID Reader Masuk (`SS`/`CS`) | `5` | Catu daya modul `3.3V` |
| RFID Reader Keluar (`SS`/`CS`) | `17` | Catu daya modul `3.3V` |
| RFID Reset (`RST`) | `22` | Jalur reset bersama kedua modul RC522 |
| Sensor Obstacle IR (`OUT`) | `32` | `INPUT_PULLUP`, logika **Active LOW** (`IR_ACTIVE_HIGH = false`) |
| Servo Palang (`PWM`) | `25` | `50 Hz` (`0°` tutup, `90°` buka); wajib catu `5V` terpisah dengan *common GND* |
| Buzzer | `14` | Sinyal nada penolakan (`520 Hz`) dan penerimaan (`1900 Hz`) |
| LED Hijau / LED Merah | `26` / `27` | Indikator akses diizinkan (`26`) vs ditolak/rekonsiliasi (`27`) |

---

## 7. Ringkasan Fitur Utama

| Modul | Peran Akses | Fungsionalitas Utama |
| --- | --- | --- |
| **Integrasi Gerbang IoT** | Perangkat ESP32 | Otorisasi RFID masuk/keluar, penggerak servo + sensor IR, antrean pemulihan NVS, dan *heartbeat* berkala. |
| **Portal Publik (`/area-parkir`)** | Publik (Tanpa Login) | Menampilkan statistik ketersediaan TULT secara langsung beserta daftar area dan slot parkir tambahan. |
| **Dashboard & Riwayat** | Mahasiswa & Admin | Memantau jumlah kendaraan aktif, sisa slot, total masuk/keluar harian, status parkir aktif, dan pencarian riwayat. |
| **Notifikasi Parkir Malam** | Mahasiswa (Otomatis) | Memunculkan peringatan pada dashboard apabila kendaraan masih tercatat parkir melewati batas pukul `22:00` WIB. |
| **Manajemen Mahasiswa & Kapasitas** | Admin | Pendaftaran/pembaruan akun mahasiswa, UID KTM, plat nomor, jenis kendaraan, status aktif akun, dan kapasitas TULT. |
| **Area Parkir, Slot & Denda** | Admin & Mahasiswa | Admin mengelola area tambahan, slot parkir, dan pencatatan denda; mahasiswa dapat melihat riwayat denda pribadinya. |
| **Monitoring Perangkat & Audit** | Admin | Memantau transaksi gerbang, mengoreksi transaksi bermasalah (`resolve`), serta mencatat keluar manual beserta alasan audit. |
| **Telemetri ThingSpeak** | Scheduler (Latar Belakang) | Mengirim empat nilai agregat parkir TULT (`occupied`, `available`, `entries`, `exits`) setiap menit ke ThingSpeak. |

---

## 8. Spesifikasi Kontrak REST API Perangkat

Seluruh endpoint perangkat berada di bawah prefix `/api/device`, dilindungi middleware autentikasi token perangkat (`Device`), dan dibatasi lajunya dengan `throttle:120,1` (maksimal 120 permintaan per menit).

**Header Wajib:**
```http
Content-Type: application/json
Accept: application/json
Authorization: Bearer <IOT_DEVICE_TOKEN>
```

| Endpoint | Metode | Contoh Payload Request | Respons Sukses (`200 OK`) | Fungsi |
| --- | --- | --- | --- | --- |
| `/api/device/heartbeat` | `POST` | `{}` | `{"ok": true, "server_time": "..."}` | Memperbarui `last_seen_at` sebagai penanda perangkat online |
| `/api/device/authorize` | `POST` | `{"uid":"86:C9:10:4E","direction":"entry"}` | `{"allowed": true, "transaction_id": "<UUID>", "expires_in": 15}` | Memvalidasi KTM, status aktif, sesi, dan kapasitas gerbang |
| `/api/device/confirm` | `POST` | `{"transaction_id":"<UUID>","outcome":"passed"}` | `{"ok": true}` | Mengonfirmasi lintasan (`passed`) atau pembatalan (`cancelled`) |

**Kode Status Penolakan:**
- `401 Unauthorized`: Header Bearer kosong, token tidak cocok, atau `IOT_DEVICE_TOKEN` belum diatur pada `.env`.
- `422 Unprocessable Entity`: Validasi input gagal atau aturan parkir menolak (misalnya KTM tidak terdaftar, parkir penuh, masih ada sesi aktif saat masuk, tidak ada sesi aktif saat keluar, gerbang sedang sibuk, atau konfirmasi melewati batas waktu `expires_at`).
- `429 Too Many Requests`: Melebihi batas `throttle:120,1`.

**Pemetaan Field ThingSpeak (Opsional via `php artisan parking:thingspeak`):**
- `field1`: `occupied` (jumlah kendaraan sedang parkir)
- `field2`: `available` (jumlah slot tersedia)
- `field3`: `entries` (total kendaraan masuk hari ini)
- `field4`: `exits` (total kendaraan keluar hari ini)

---

## 9. Struktur Repository dan Tim Pengembang

```text
Smart-Parking/
├── .gitignore                        # Pengecualian config.h, database sqlite, dan log lokal
├── README.md                         # Dokumentasi teknis dan arsitektur sistem
├── firmware/
│   └── tult_online/
│       ├── config.example.h          # Template kredensial Wi-Fi, API_BASE, dan DEVICE_TOKEN
│       ├── libraries.txt             # Daftar library Arduino yang dibutuhkan
│       └── tult_online.ino           # Source code firmware FSM ESP32
└── website/
    ├── PANDUAN.md                    # Panduan operasional rinci (Windows, Linux, & ESP32)
    ├── app/
    │   ├── Http/Controllers/         # ParkirController, WebproController, DeviceController
    │   ├── Http/Middleware/          # Device (Bearer auth), Admin, Enabled
    │   ├── Models/                   # User
    │   └── Services/                 # Parking.php (logika inti transaksi & notifikasi)
    ├── config/                       # Konfigurasi Laravel termasuk config/parking.php
    ├── database/
    │   ├── migrations/               # Skema tabel parkir, audit, area, slot, & denda
    │   └── seeders/                  # DemoSeeder.php (khusus lokal/testing)
    ├── public/assets/                # Aset CSS/JS lokal yang dimuat langsung oleh layout
    ├── resources/views/              # Antarmuka Blade (dashboard, area, denda, perangkat, dll.)
    ├── routes/                       # api.php, web.php, dan console.php (scheduler)
    └── tests/Feature/                # ParkingTest, WebproParkingTest, ThingSpeakTest
```

### Kontribusi Tim Pengembang

| Kontributor (GitHub) | Lingkup Kontribusi Utama |
| --- | --- |
| `rizkidsaputra` | Inisialisasi proyek, firmware ESP32 (`tult_online`), core service `Parking`, REST API perangkat, & integrasi ThingSpeak |
| `rilvandio12` | Perancangan antarmuka frontend (`layout.blade.php`, `welcome.blade.php`) dan aset CSS/JS lokal |
| `alfarizzky` | Modul manajemen area parkir tambahan, slot parkir, dan pencatatan denda (`WebproController`) |
| `FerdyAthaya` | Autentikasi web, dashboard statistik, manajemen data mahasiswa/KTM, riwayat parkir, dan routing web |
| `Witt` | Modul pemantauan perangkat gerbang, mekanisme rekonsiliasi & keluar manual (`DeviceController`), middleware `Admin`/`Enabled`, dan *feature tests* |
| `yuu-js` | Skema migrasi basis data parkir (`create_parking_tables`, `create_parking_audits`, `create_webpro_parking_tables`), `DemoSeeder`, dan `PANDUAN.md` |

---

## 10. Panduan Instalasi, Konfigurasi, dan Pengujian

### A. Prasyarat Sistem
- **Backend Web:** PHP >= 8.2 (ekstensi `mbstring`, `xml`, `curl`, `zip`, `sqlite3` atau `pdo_mysql`) dan Composer 2. *(Node.js tidak wajib karena aset tampilan tersedia di `website/public/assets/`).*
- **Firmware IoT:** Arduino IDE dengan board support **ESP32** serta pustaka `MFRC522`, `ESP32Servo`, dan `ArduinoJson` (v7).

### B. Menjalankan Aplikasi Web Laravel (Linux / Lokal)

1. Pasang dependensi sistem (contoh pada Linux Mint / Ubuntu):
   ```bash
   sudo apt update
   sudo apt install unzip composer php-cli php-mbstring php-xml php-curl php-zip php-sqlite3
   ```

2. Siapkan konfigurasi lingkungan, basis data SQLite, dan jalankan migrasi dari folder `website/`:
   ```bash
   cd website
   cp -n .env.example .env
   touch database/database.sqlite
   composer install --no-interaction
   php artisan key:generate
   php artisan migrate
   ```

3. Tetapkan token autentikasi perangkat pada `website/.env` di variabel `IOT_DEVICE_TOKEN` (buat string acak yang kuat, misalnya melalui perintah berikut):
   ```bash
   php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'
   ```

4. *(Opsional)* Buat akun demo lokal (`admin@myparkir.test` & `mahasiswa@myparkir.test`) atau buat akun admin secara interaktif:
   ```bash
   # Akun demo lokal
   php artisan db:seed --class=DemoSeeder

   # Atau buat akun admin baru
   php artisan parking:admin
   ```

5. Jalankan server pengembangan lokal:
   ```bash
   # Akses lokal saja (http://127.0.0.1:8000)
   php artisan serve

   # Akses dari perangkat ESP32 / HP dalam satu jaringan Wi-Fi
   php artisan serve --host=0.0.0.0 --port=8000
   ```
   Periksa alamat IP host menggunakan `hostname -I` agar dapat diisikan ke konfigurasi firmware ESP32.

### C. Konfigurasi Firmware ESP32

1. Masuk ke direktori `firmware/tult_online/`.
2. Salin `config.example.h` menjadi `config.h` (file `config.h` telah dikecualikan oleh `.gitignore` agar kredensial tidak ikut terunggah).
3. Sesuaikan nilai `WIFI_SSID`, `WIFI_PASSWORD`, `API_BASE` (contoh: `http://192.168.1.10:8000/api/device`), dan `DEVICE_TOKEN` (harus identik dengan `IOT_DEVICE_TOKEN` pada `website/.env`).
4. Kompilasi dan unggah `tult_online.ino` ke ESP32 melalui Arduino IDE, lalu pantau keluaran diagnostik pada Serial Monitor (`115200` baud).

### D. Integrasi ThingSpeak dan Scheduler (Opsional)

1. Buat channel baru pada ThingSpeak dengan 4 field (`Occupied`, `Available`, `Entries`, `Exits`).
2. Masukkan **Write API Key** ke variabel `THINGSPEAK_WRITE_API_KEY` di `website/.env`.
3. Jalankan uji kirim satu kali dan scheduler berkala dari folder `website/`:
   ```bash
   php artisan parking:thingspeak
   php artisan schedule:work
   ```

### E. Pengujian Otomatis Backend

Seluruh pengujian fitur backend menggunakan basis data SQLite `:memory:` terisolasi dan *HTTP fake* untuk ThingSpeak (tidak mengubah data lokal dan tidak mengirim data ke server ThingSpeak nyata). Jalankan dari folder `website/`:

```bash
php artisan test
```

Detail operasional tambahan untuk lingkungan Windows, Linux Mint, dan akun demo juga tersedia pada [website/PANDUAN.md](website/PANDUAN.md).

---

## 11. Batasan Sistem dan Ruang Lingkup Validasi

Untuk menjaga objektivitas teknis dalam pelaporan tugas besar maupun penulisan karya ilmiah, perlu diperhatikan beberapa batasan sistem berikut:

1. **Topologi Gerbang dan Sensor Tunggal:** Firmware `tult_online` dirancang untuk satu gerbang dua arah dengan satu sensor halangan IR tunggal; sistem belum memiliki deteksi arah lintasan fisik independen maupun mekanisme sensor ganda untuk mencegah *tailgating* (dua kendaraan melintas berhimpitan dalam satu bukaan palang).
2. **Kebijakan Akses Offline:** Sistem memprioritaskan konsistensi basis data server. Ketika koneksi ke server terputus, pembukaan palang otomatis ditolak dan dialihkan ke prosedur pemeriksaan manual petugas.
3. **Mekanisme Notifikasi:** Peringatan kendaraan melewati pukul `22:00` WIB merupakan notifikasi berbasis aplikasi di dashboard web mahasiswa (`parking_notices`), bukan pesan dorong (*push notification*), surel, ataupun WhatsApp.
4. **Cakupan Verifikasi:** Keberhasilan `php artisan test` memverifikasi logika layanan backend, otorisasi API, hak akses web, audit, dan integrasi ThingSpeak berbasis simulasi HTTP (`Http::fake`), serta **tidak** menggantikan pengujian kompilasi firmware ESP32, pengujian perangkat keras fisik (catu daya servo SG90 5V, respons sensor IR, pemutusan Wi-Fi/reboot), maupun pengiriman nyata ke channel ThingSpeak.
