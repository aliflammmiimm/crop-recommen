# SPK Pemilihan Tanaman (Weighted Product & Open-Meteo)

Sistem Pendukung Keputusan (SPK) berbasis web menggunakan Laravel untuk memeringkat **22 alternatif tanaman** berdasarkan kondisi hara dan pH tanah (`N`, `P`, `K`, `pH`) serta data cuaca lokasi secara real-time.

## Deskripsi

Aplikasi ini membantu merekomendasikan tanaman yang paling sesuai untuk suatu lahan dengan menggabungkan parameter kesuburan tanah yang diinput pengguna dan parameter agroklimat otomatis dari koordinat lokasi:

1. **Pengambilan & Agregasi Cuaca (Open-Meteo)**
   - Mengambil data harian dari Open-Meteo Forecast API dengan jendela `past_days = 14` dan `forecast_days = 16`.
   - Menghitung rata-rata **14 hari** untuk suhu (`temperature_2m_mean`) dan kelembapan relatif (`relative_humidity_2m_mean`).
   - Menghitung total **30 hari** untuk curah hujan (`precipitation_sum`).
2. **Perhitungan Kesesuaian & Pemeringkatan Weighted Product (WP)**
   - Memuat profil statistik tiap tanaman (`mu` dan `sd`), rentang dataset, serta bobot kriteria hasil model Random Forest (`n_trees = 300`, `seed = 42`) dari `storage/app/spk/model_params.json`.
   - Menghitung derajat kesesuaian Gaussian (`S_ij` dengan `sigma_add = 1e-6`) pada 7 kriteria (`N`, `P`, `K`, `temperature`, `humidity`, `ph`, `rainfall`).
   - Menghitung skor Weighted Product dalam skala logaritmik (`ln P_i = sum(w_j * ln(S_ij + eps))` dengan `eps = 1e-9` dan `P_i = exp(ln P_i)`), kemudian mengurutkan 22 tanaman dari nilai `ln P_i` tertinggi.
3. **Fitur Utama Web**
   - Input manual `N`, `P`, `K`, `pH`, serta koordinat `latitude` & `longitude` (termasuk deteksi GPS perangkat) dengan pratinjau cuaca otomatis.
   - Peringatan otomatis apabila nilai input atau cuaca berada di luar rentang dataset.
   - Panel rekomendasi utama (#1), daftar peringkat teratas, modal perbandingan seluruh 22 tanaman, modal rincian kesesuaian per kriteria (kontribusi WP), fitur cetak hasil (Print/PDF), dan riwayat analisis tersimpan di database.

## Sumber Dataset

### 1. Dataset Tanaman (*Crop Recommendation*)
- **File lokal**: `research/Crop_recommendation.csv`
- **Sumber referensi** (tercantum pada `research/Model_SPK_Pemilihan_Tanaman_Final.ipynb`):
  `https://raw.githubusercontent.com/Harshv2608/Crop_Recommendation/main/data/Crop_recommendation.csv`
- **Spesifikasi dataset**:
  - **2.200 baris data**, **7 fitur** (`N`, `P`, `K`, `temperature`, `humidity`, `ph`, `rainfall`), dan **22 kelas tanaman** (masing-masing 100 data per kelas, 0 nilai hilang, 0 data duplikat).
  - Parameter hasil pra-pemrosesan dan pembobotan diekspor ke `storage/app/spk/model_params.json` agar dapat digunakan langsung oleh backend Laravel tanpa melatih ulang model di server web.
- **Rentang fitur pada dataset** (sesuai `storage/app/spk/model_params.json`):
  - `N` (Nitrogen): `0 – 140` mg/kg
  - `P` (Fosfor): `5 – 145` mg/kg
  - `K` (Kalium): `5 – 205` mg/kg
  - `temperature` (Suhu): `8,83 – 43,68` °C
  - `humidity` (Kelembapan): `14,26 – 99,98` %
  - `ph` (pH Tanah): `3,50 – 9,94`
  - `rainfall` (Curah Hujan): `20,21 – 298,56` mm

### 2. Data Cuaca Real-Time & Prakiraan
- **Sumber API**: [Open-Meteo Forecast API](https://api.open-meteo.com/v1/forecast) (`https://api.open-meteo.com/v1/forecast`).

## Dependensi

### Kebutuhan Sistem & Layanan
- **PHP**: `^8.3` (dengan ekstensi standar Laravel, `curl`/OpenSSL untuk akses API, serta driver PDO SQLite/MySQL)
- **Composer**
- **Database**: SQLite atau MySQL / TiDB Cloud
- **Koneksi Internet**: diperlukan untuk mengambil data cuaca dari Open-Meteo
- **Node.js & npm** *(opsional, hanya bila ingin menjalankan build Vite pada `package.json`; halaman utama memakai CSS & JavaScript langsung di Blade)*

### Dependensi PHP (`composer.json`)
- **Production (`require`)**:
  - `php`: `^8.3`
  - `laravel/framework`: `^13.17`
  - `laravel/tinker`: `^3.0`
- **Development (`require-dev`)**:
  - `phpunit/phpunit`: `^12.5.12`
  - `laravel/pint`: `^1.27`
  - `mockery/mockery`: `^1.6`
  - `fakerphp/faker`: `^1.23`
  - `nunomaduro/collision`: `^8.6`
  - `laravel/pail`: `^1.2.5`
  - `laravel/pao`: `^1.0.6`
  - `laravel/boost`: `*`

### Dependensi Frontend (`package.json`)
- **DevDependencies**:
  - `vite`: `^8.0.0`
  - `laravel-vite-plugin`: `^3.1`
  - `tailwindcss`: `^4.0.0`
  - `@tailwindcss/vite`: `^4.0.0`
  - `concurrently`: `^10.0.3`
- **OptionalDependencies**:
  - `@laravel/multiplex`: `^0.4.1`

### Deployment
- Konfigurasi deployment serverless tersedia pada `vercel.json` menggunakan runtime `vercel-php@0.7.4` (region `sin1`).

## Cara Menjalankan

### 1. Instalasi Awal
Masuk ke direktori proyek dan pasang dependensi Composer:

```bash
composer install
```

### 2. Konfigurasi Environment
Salin file `.env.example` menjadi `.env`, lalu buat application key:

```bash
cp .env.example .env
php artisan key:generate
```

*(Pada Windows PowerShell, gunakan `Copy-Item .env.example .env`.)*

### 3. Konfigurasi Database
Pilih salah satu konfigurasi database pada file `.env`:

- **SQLite** (default pada `.env.example`):
  Pastikan file `database/database.sqlite` sudah dibuat:
  ```bash
  touch database/database.sqlite
  ```
  *(Pada Windows PowerShell: `New-Item -ItemType File -Path database/database.sqlite -Force`.)*

- **MySQL / TiDB**:
  Sesuaikan variabel berikut di `.env`:
  ```env
  DB_CONNECTION=mysql
  DB_HOST=127.0.0.1
  DB_PORT=3306
  DB_DATABASE=crop_recommen
  DB_USERNAME=root
  DB_PASSWORD=
  ```

### 4. Migrasi & Seeding Database
Jalankan migrasi tabel beserta seeder (`DatabaseSeeder` akan menjalankan `CropSeeder` untuk mengisi 22 data tanaman dari `storage/app/spk/model_params.json`):

```bash
php artisan migrate --seed
```

### 5. Build Aset Frontend (Opsional)
Jika ingin membuild aset Vite dari `package.json`:

```bash
npm install
npm run build
```

### 6. Menjalankan Aplikasi
Jalankan server lokal Laravel:

```bash
php artisan serve
```

Buka browser dan akses `http://localhost:8000`.

### 7. Menjalankan Pengujian & Pengecekan Gaya Kode
- Menjalankan test suite (PHPUnit):
  ```bash
  php vendor/bin/phpunit
  ```
- Memeriksa standar format kode (Laravel Pint):
  ```bash
  php vendor/bin/pint --test
  ```
