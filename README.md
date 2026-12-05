# Web COPM — Divisi Kreatif MPKMB IPB 63 × AGSN 2026

Satu tempat untuk permintaan desain/konten (COPM), pembagian unit, approval dua tahap, arsip, dan publikasi Divisi Kreatif (Desgraf, Promed, Pubkre). PHP native + PostgreSQL, tanpa framework.

## Kebutuhan

- PHP 8.1+ dengan ekstensi `pdo_pgsql`
- PostgreSQL 13+
- DBeaver (Disarankan) atau `psql` untuk mengelola database
- Tidak perlu web server lain; `php -S` cukup untuk pengembangan

## Menjalankan Aplikasi

### 1. Buat database `copm`

**Lewat DBeaver:**

1. **Database → New Database Connection** → **PostgreSQL** → isi *Host* `127.0.0.1`, *Port* `5432`, *Database* `postgres`, lalu username & password PostgreSQL-mu → **Test Connection** → **Finish**.
2. Buka **SQL Editor** (`F3`) pada koneksi tersebut, lalu jalankan:

   ```sql
   CREATE DATABASE copm;
   ```

   Pakai **`Ctrl+Enter`** (*Execute SQL statement*). Refresh (`F5`) sampai database `copm` muncul di panel kiri.

**Lewat terminal (alternatif):**

```bash
createdb copm
```

### 2. Impor skema dan data awal

**Lewat DBeaver:**

1. **File → Open File…** → pilih `database/schema.sql`.
2. Di toolbar SQL Editor, **ganti dropdown database dari `postgres` ke `copm`**.
3. Tekan **`Alt+X`** (*Execute SQL script*) dan tunggu sampai selesai. Jangan pakai `Ctrl+Enter`, karena itu hanya menjalankan satu statement di posisi kursor.
4. Ulangi langkah 1–3 untuk `database/seed.sql`.
5. Cek: `F5` di panel kiri → **Databases → copm → Schemas → kreatif → Tables** (harus ada 16 tabel), atau jalankan `SELECT COUNT(*) FROM kreatif.proyek;` (hasilnya 136).

**Lewat terminal (alternatif):**

```bash
psql -d copm -f database/schema.sql
psql -d copm -f database/seed.sql
```

> **Penting:** `schema.sql` menjalankan `DROP SCHEMA IF EXISTS kreatif CASCADE`, jadi menjalankannya ulang akan **menghapus seluruh data** di schema `kreatif`. Urutan wajib: `schema.sql` dulu, baru `seed.sql`.

Data yang diisi seed: 3 subdivisi, 6 status proyek, 8 divisi peminta, 3 jenis konten, 9 unit dengan 43 anggota, 5 social media (SM003 = Internal), 136 proyek Done beserta unit & platformnya, dan 66 akun pengguna.

### 3. Konfigurasi

```bash
cp config/config.example.php config/config.php
```

Isi `config/config.php` sesuai koneksi database-mu:

```php
return [
    'host'     => '127.0.0.1',
    'port'     => '5432',      // sesuaikan dengan port PostgreSQL-mu
    'dbname'   => 'copm',
    'user'     => 'postgres',
    'password' => 'password-postgres-kamu',
];
```

Bisa juga tanpa file, lewat environment variable `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD` (environment variable menang atas isi file). `config/config.php` sudah masuk `.gitignore`, jangan sampai ter-commit.

### 4. Jalankan

```bash
php -S 127.0.0.1:8000 -t public
```

Buka <http://127.0.0.1:8000/login.php> dan masuk dengan akun contoh di bawah.

## Akun contoh

Semua akun memakai password **`copm1234`**. Seed berisi 66 akun: 1 admin, 23 peminta, dan 43 anggota kreatif (`muhamad2` terdaftar sebagai peminta sekaligus anggota unit).

| Username | Role |
|---|---|
| `admin` | Admin divisi kreatif (Manage, Assign, Approve) |
| `trifena`, `salsa`, `jonathan`, `faiz`, `daffa`, `rafa`, `muhamad2`, `pr001`–`pr010`, `pr016`–`pr021` | Divisi peminta (approve COPM miliknya) |
| Daftar di tabel bawah | Anggota kreatif / PIC unit |

Anggota per unit:

| Unit | Anggota |
|---|---|
| UN001 `[G1] ILLUSTRATOR SOSIAL MEDIA` | `alika`, `pc001`, `puspa`, `ravy`, `zahra` |
| UN002 `[G2] LAYVEC SOSIAL MEDIA` | `irvalinka`, `khoirunisa`, `pc005` |
| UN003 `[G4] LAYVEC FREELANCE` | `alya`, `anastasya`, `daffa2`, `gibran`, `pc006` |
| UN004 `[G3] ILLUSTRATOR FREELANCE` | `cikal`, `early`, `kaisya`, `pc013`, `sufiah`, `zuhra` |
| UN005 `[M2] POST-PRODUKSI` | `arjuna`, `billal`, `salman` |
| UN006 `[M3] VISUAL MEDSOS` | `farhan`, `fathan`, `muhammad`, `muhammad2`, `muhammad3` |
| UN007 `[M1] PRODUKSI` | `aisyah`, `jibril`, `muhamad`, `najwa`, `umar` |
| UN008 `[K1] KONTEN KREATOR` | `faqiha`, `ghealatik`, `najwa2`, `namira`, `reihan`, `riadi` |
| UN009 `[K2] ADMIN` | `amira`, `fayza`, `kaylila`, `muhamad2`, `putri` |

Ganti password akun contoh sebelum dipakai sungguhan.

## Alur kerja

1. COPM diajukan dari **Request** oleh akun PIC peminta, admin, atau anggota kreatif. Divisi dan PIC peminta otomatis mengikuti akun yang mengajukan (tidak ada pilihan divisi/PIC di form): akun PIC peminta memakai divisinya sendiri, sedangkan admin dan anggota kreatif tercatat sebagai **Divisi Kreatif** dengan nama akunnya sebagai PIC peminta. Jenis konten (Graphic design / Media production / Content creation) boleh dipilih lebih dari satu; subdivisi diambil dari gabungan jenis yang dipilih, status awal **Pending**.
2. Proyek platform dipilih di form: **Internal** (tidak dipublikasikan, tersimpan sebagai SM003) atau satu/lebih sosial media. Rencana publikasi opsional dan hanya untuk proyek yang dipublikasikan.
3. Admin memberi keputusan di daftar **Request**: **Accept** (status **Not started**) atau **Reject** (status **Rejected**). Tombol Ubah/Hapus hanya ada di halaman detail proyek selama masih Pending.
4. COPM berstatus **Not started** baru muncul di **Manage**. Pilihan unitnya gabungan unit dari semua subdivisi jenis konten yang dipilih (mis. Desgraf + Promed → unit G dan M). Admin mengambilnya, memilih unit (hanya unit subdivisi proyek), PIC kreatif tiap unit (hanya anggota unit itu), dan urutannya. Status jadi **In progress**.
5. Anggota melihat tugasnya di tab **Aktif** pada **Assign**; tab **Historik** memisahkan proyek Done/Skipped. Setiap PIC unit men-submit link hasil unitnya secara berurutan: unit urutan 1 dulu, hasilnya bisa dibuka PIC unit berikutnya (juga tampil di kolom **Hasil unit** pada halaman detail COPM), begitu seterusnya. Hanya submit **unit terakhir** yang membuat submisi final dan masuk ke **Approve**; status tetap In progress selama belum diputuskan.
6. **Approve dua tahap**: tahap 1 admin (**Setujui & teruskan**), tahap 2 PIC peminta (**Terima**/**Revisi**). Bila PIC peminta COPM tersebut admin atau tidak punya akun peminta (mis. COPM yang diajukan admin/anggota kreatif), keputusan admin langsung final sehingga hanya 1 tahap. Revisi di tahap mana pun: status Rejected, hasil per unit dihapus dan semua unit submit ulang dari urutan pertama sebagai versi baru. Terima final: status Done, link hasil unit terakhir disimpan, proyek masuk **Archive**.
7. Archive menampilkan proyek Done beserta platform/publikasinya, dengan filter divisi, PIC, status, dan periode.

Status: `ST002` Pending, `ST006` Not started, `ST003` In progress, `ST005` Rejected, `ST001` Done, `ST004` Skipped.

## Struktur folder

```
config/    config.example.php, database.php
database/  schema.sql, seed.sql
docs/      dokumentasi singkat (proses bisnis, CRUD, cara menjalankan)
includes/  auth.php, csrf.php, header.php, footer.php, copm_form.php
public/    index.php, login.php, logout.php, assets/
public/request/   index.php, create.php, show.php, edit.php, delete.php, accept.php
public/manage/    index.php, take.php
public/assign/    index.php, submit.php
public/approve/   index.php, decide.php
public/archive/   index.php
scripts/   db-snapshot.sh, db-restore.sh
```

## Catatan keamanan

- Password disimpan dengan `password_hash` (bcrypt) dan diverifikasi dengan `password_verify`.
- Semua output melewati `htmlspecialchars`.
- Form pengubah data memakai POST + token CSRF.
- Hak akses dicek di server pada setiap halaman dan aksi, bukan hanya menyembunyikan menu.
- Semua query memakai prepared statement; error database hanya masuk `error_log`.
- `config/config.php` tidak masuk repository (lihat `.gitignore`).
