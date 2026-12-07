# Sistem Pendukung Keputusan Pemilihan Tanaman Berbasis Data Cuaca Real-Time dengan *Weighted Product*

Aplikasi web berbasis Laravel untuk memeringkat **22 alternatif tanaman** berdasarkan kondisi kesuburan dan pH tanah masukan pengguna (`N`, `P`, `K`, `pH`) serta data cuaca *real-time* dan prakiraan dari **API Open-Meteo**.

Proyek ini merupakan implementasi sistem dari artikel penelitian:
> **Sistem Pendukung Keputusan Pemilihan Tanaman Berbasis Data Cuaca Real-Time dengan Weighted Product**  
> *A Decision Support System for Crop Selection Based on Real-Time Weather Data Using the Weighted Product Method*  
> Nur Amalia, Irgadiel Pabisa, Muhammad Ali Asfar, Dewi Fatmarani Surianto, dan Nur Azizah Eka Budiarti — Universitas Negeri Makassar

---

## Deskripsi

Pemilihan jenis tanaman sering masih bergantung pada intuisi, sementara model klasifikasi umumnya hanya menghasilkan satu label dari masukan statis dan banyak SPK multikriteria mengandalkan bobot subjektif pakar tanpa validasi empiris akurasi peringkat. Sistem ini menggabungkan pembobotan objektif berbasis data, pemodelan kesesuaian *fuzzy Gaussian*, integrasi data cuaca *real-time*, dan pemeringkatan *Weighted Product* (WP) dalam aplikasi web tiga lapisan (antarmuka pengguna, logika perhitungan, dan penyimpanan data).

### Alur Kerja & Metode Perhitungan

1. **Masukan Tanah & Lokasi**
   - Pengguna mengisi kandungan Nitrogen (`N`), Fosfor (`P`), Kalium (`K`), dan `pH` tanah, serta koordinat lokasi (`latitude` dan `longitude`, baik secara manual maupun melalui tombol GPS perangkat).
   - Bila nilai masukan atau cuaca berada di luar rentang dataset, sistem menampilkan kotak peringatan namun tetap melanjutkan perhitungan dengan pengaman numerik.
2. **Pengambilan & Agregasi Data Cuaca (Open-Meteo)**
   - Sistem memanggil Open-Meteo Forecast API (`past_days = 14`, `forecast_days = 16`).
   - Suhu (`temperature_2m_mean`) dan kelembapan relatif (`relative_humidity_2m_mean`) dirata-ratakan selama **14 hari** ($n = 14$: 7 hari terakhir dan 7 hari prakiraan):
     $$\bar{x}_j = \frac{1}{n} \sum_{d=1}^{n} x_{j,d}, \quad j \in \{\text{suhu}, \text{kelembapan}\}$$
   - Curah hujan (`precipitation_sum`) dijumlahkan selama **30 hari** ($m = 30$: 14 hari terakhir dan 16 hari prakiraan):
     $$R = \sum_{d=1}^{m} r_d$$
   - Jika API gagal diakses atau data tidak lengkap, sistem menampilkan pesan galat dan tidak melanjutkan perhitungan.
3. **Pembobotan Kriteria dengan *Random Forest***
   - Bobot objektif $w_j$ ($\sum w_j = 1$) diturunkan dari *feature importance* Gini *Random Forest* (`300` pohon keputusan, kriteria pemisahan `Gini`, kedalaman maksimum tanpa batas, `random_state = 42`) pada seluruh 2.200 data dan diekspor ke `storage/app/spk/model_params.json` agar server web tidak perlu melatih ulang model pada setiap permintaan:
     | Kriteria | Bobot Global (2.200 Data) | Persentase Global |
     |---|---|---|
     | Curah hujan (*rainfall*) | `0,225530` | `22,55%` |
     | Kelembapan (*humidity*) | `0,216988` | `21,70%` |
     | Kalium (`K`) | `0,177599` | `17,76%` |
     | Fosfor (`P`) | `0,150277` | `15,03%` |
     | Nitrogen (`N`) | `0,103244` | `10,32%` |
     | Suhu (*temperature*) | `0,073691` | `7,37%` |
     | pH tanah | `0,052671` | `5,27%` |
4. **Penilaian Kesesuaian dengan Fungsi Keanggotaan *Gaussian***
   - Derajat kesesuaian $S_{ij} \in [0, 1]$ untuk tiap tanaman ke-$i$ terhadap kriteria ke-$j$ dihitung terhadap profil rata-rata ($\mu_{ij}$) dan simpangan baku ($\sigma_{ij}$) pada dataset:
     $$S_{ij} = \exp\left(-\frac{(x_j - \mu_{ij})^2}{2\sigma_{ij}^2}\right)$$
   - Konstanta penambahan $\sigma_{\text{add}} = 10^{-6}$ diterapkan pada simpangan baku untuk mencegah pembagian dengan nol.
5. **Pemeringkatan dengan *Weighted Product* (WP)**
   - Untuk menjaga kestabilan numerik dan menghindari *underflow*, skor WP dihitung dalam bentuk logaritma dengan konstanta pengaman $\varepsilon = 10^{-9}$:
     $$\ln P_i = \sum_{j=1}^{7} w_j \cdot \ln(S_{ij} + \varepsilon), \qquad P_i = \exp(\ln P_i)$$
   - Ke-22 alternatif tanaman diurutkan menurun berdasarkan nilai $\ln P_i$ / $P_i$.

### Fitur Aplikasi Web

- **Panel Masukan & Pratinjau Cuaca**: input `N`, `P`, `K`, `pH`, koordinat lintang/bujur, deteksi GPS perangkat, serta pratinjau agregasi cuaca 14h/30h dan kondisi cuaca sesaat.
- **Hasil Rekomendasi**: rekomendasi utama (#1) dan 5 peringkat teratas lengkap dengan skor WP ($P_i$) serta nilai logaritma ($\ln P_i$).
- **Peringkat Lengkap 22 Tanaman & Modal Detail**: tabel seluruh 22 alternatif tanaman beserta rincian nilai masukan/cuaca terhadap profil ($\mu, \sigma$), derajat kesesuaian *Gaussian* ($S_{ij}$), bobot kriteria ($w_j$), dan kontribusi terhadap skor WP.
- **Cetak Laporan & Riwayat Analisis**: fitur cetak hasil (Print/PDF) serta penyimpanan dan pemuatan kembali riwayat analisis terakhir di database.

### Ringkasan Hasil Evaluasi pada Artikel

- **Stratified 10-Fold Cross-Validation** (2.200 data):
  - `Acc@1` = `0,992 ± 0,004` (`99,18%`)
  - `Acc@3` = `1,000 ± 0,000` (`100%`)
  - `Mean Rank (MR)` = `1,008 ± 0,004`
  - **Analisis Sensitivitas Bobot** (skenario S0–S3): kestabilan pilihan peringkat teratas (Top-1) terhadap perturbasi bobot acak $\pm 20\%$ (100 pengulangan) mencapai `99,95%`.
- **Pengujian Sistem**:
  - **Pengujian *Black Box***: seluruh 8 skenario utama (`B1`–`B8`) berhasil `100%`.
  - **Pengujian Pengguna (*User Testing*)**: survei terhadap 28 responden dengan skala Likert 1–5 memperoleh skor rata-rata `4,26` dari `5,00` (kelayakan `85,1%`).
- *Catatan*: label evaluasi berasal dari dataset, sehingga validasi lapangan bersama praktisi pertanian masih diperlukan untuk menguji kesesuaian terhadap hasil budidaya nyata.

---

## Sumber Dataset

### 1. Dataset Sekunder *Crop Recommendation*
- **File lokal**: `research/Crop_recommendation.csv`
- **Sumber dataset** (digunakan dalam notebook `research/Model_SPK_Pemilihan_Tanaman_Final.ipynb`):  
  `https://raw.githubusercontent.com/Harshv2608/Crop_Recommendation/main/data/Crop_recommendation.csv`
- **Spesifikasi**: **2.200 baris data**, **7 variabel lingkungan**, dan **22 kelas tanaman** dengan distribusi seimbang (100 data per tanaman, 0 nilai hilang, dan 0 data duplikat).
- **Artefak parameter model**: hasil pra-pemrosesan, profil $(\mu_{ij}, \sigma_{ij})$, rentang dataset, dan bobot global disimpan di `storage/app/spk/model_params.json`.

#### Variabel Dataset & Sumber Masukan Sistem

| Variabel | Keterangan | Rentang Nilai Dataset | Sumber Masukan pada Sistem |
|---|---|---|---|
| Nitrogen (`N`) | Kandungan nitrogen tanah | `0 – 140` | Input pengguna |
| Fosfor (`P`) | Kandungan fosfor tanah | `5 – 145` | Input pengguna |
| Kalium (`K`) | Kandungan kalium tanah | `5 – 205` | Input pengguna |
| `pH` | Derajat keasaman tanah | `3,50 – 9,94` | Input pengguna |
| Suhu (`temperature`) | Suhu udara (°C) | `8,83 – 43,68` | API cuaca (rata-rata 14 hari) |
| Kelembapan (`humidity`) | Kelembapan relatif (%) | `14,26 – 99,98` | API cuaca (rata-rata 14 hari) |
| Curah hujan (`rainfall`) | Curah hujan (mm) | `20,21 – 298,56` | API cuaca (total 30 hari) |

#### Daftar 22 Alternatif Tanaman

| Kode | Tanaman | Kode | Tanaman |
|---|---|---|---|
| `A1` | Padi (*rice*) | `A12` | Mangga (*mango*) |
| `A2` | Jagung (*maize*) | `A13` | Anggur (*grapes*) |
| `A3` | Kacang arab (*chickpea*) | `A14` | Semangka (*watermelon*) |
| `A4` | Kacang merah (*kidneybeans*) | `A15` | Melon (*muskmelon*) |
| `A5` | Kacang gude (*pigeonpeas*) | `A16` | Apel (*apple*) |
| `A6` | Kacang mat (*mothbeans*) | `A17` | Jeruk (*orange*) |
| `A7` | Kacang hijau (*mungbean*) | `A18` | Pepaya (*papaya*) |
| `A8` | Kacang hitam (*blackgram*) | `A19` | Kelapa (*coconut*) |
| `A9` | Lentil (*lentil*) | `A20` | Kapas (*cotton*) |
| `A10` | Delima (*pomegranate*) | `A21` | Rami (*jute*) |
| `A11` | Pisang (*banana*) | `A22` | Kopi (*coffee*) |

### 2. Data Cuaca *Real-Time* & Prakiraan
- **Sumber API**: [Open-Meteo Forecast API](https://api.open-meteo.com/v1/forecast) (`https://api.open-meteo.com/v1/forecast`).

---

## Dependensi

### Kebutuhan Sistem & Layanan
- **PHP**: `^8.3` (dengan ekstensi standar Laravel, `curl`/OpenSSL untuk permintaan HTTP, dan driver PDO MySQL/SQLite)
- **Composer**
- **Database**: MySQL / TiDB Cloud atau SQLite
- **Koneksi Internet**: diperlukan untuk mengambil data cuaca dari Open-Meteo API
- **Node.js & npm** *(opsional, hanya dibutuhkan bila ingin membangun ulang aset Vite dari `package.json`; antarmuka utama menggunakan CSS & JavaScript langsung di view Blade)*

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
- Konfigurasi deployment *serverless* tersedia pada `vercel.json` menggunakan runtime `vercel-php@0.7.4` (region `sin1`).

---

## Cara Menjalankan

### 1. Instalasi Dependensi PHP
Masuk ke direktori proyek dan jalankan:

```bash
composer install
```

### 2. Konfigurasi Environment
Salin `.env.example` menjadi `.env`, lalu buat *application key*:

```bash
cp .env.example .env
php artisan key:generate
```

*(Di Windows PowerShell, gunakan `Copy-Item .env.example .env`.)*

### 3. Konfigurasi Database
Atur koneksi database di file `.env`:

- **MySQL / TiDB**:
  ```env
  DB_CONNECTION=mysql
  DB_HOST=127.0.0.1
  DB_PORT=3306
  DB_DATABASE=crop_recommen
  DB_USERNAME=root
  DB_PASSWORD=
  ```
- **SQLite** *(default pada `.env.example`)*:  
  Buat file database kosong sebelum migrasi:
  ```bash
  touch database/database.sqlite
  ```
  *(Di Windows PowerShell: `New-Item -ItemType File -Path database/database.sqlite -Force`.)*

### 4. Migrasi & Seeding Database
Jalankan migrasi tabel dan seeder (`DatabaseSeeder` menjalankan `CropSeeder` untuk mengisi 22 data tanaman dari `storage/app/spk/model_params.json`):

```bash
php artisan migrate --seed
```

### 5. Build Aset Frontend (Opsional)
Jika ingin menjalankan build Vite:

```bash
npm install
npm run build
```

### 6. Menjalankan Server Lokal
Jalankan server pengembangan Laravel:

```bash
php artisan serve
```

Akses aplikasi melalui browser di `http://localhost:8000`.

### 7. Menjalankan Pengujian & Pemeriksaan Kode
- Menjalankan test suite PHPUnit:
  ```bash
  php vendor/bin/phpunit
  ```
- Memeriksa standar format kode dengan Laravel Pint:
  ```bash
  php vendor/bin/pint --test
  ```
