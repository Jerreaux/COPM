# Dokumentasi Singkat — Web COPM Divisi Kreatif

Aplikasi permintaan desain/konten (COPM) untuk Divisi Kreatif MPKMB IPB 63 × AGSN 2026 (subdivisi Desgraf, Promed, Pubkre). PHP native + PostgreSQL, tanpa framework.

## 1. Proses Bisnis Utama

**Alur: Pengajuan COPM → Verifikasi Admin → Pembagian Unit → Pengerjaan Berurutan → Approval 2 Tahap → Arsip.**

| Tahap | Pelaku | Yang terjadi | Status |
|---|---|---|---|
| 1. Pengajuan | PIC peminta / admin / anggota | Isi form COPM: nama proyek, jenis konten, platform, deadline, link brief. Divisi & PIC peminta otomatis dari akun. | `Pending` (ST002) |
| 2. Verifikasi | Admin | **Accept** (lanjut) atau **Reject** (selesai). Ubah/Hapus hanya bisa selama Pending. | `Not started` (ST006) / `Rejected` (ST005) |
| 3. Pembagian | Admin | Ambil proyek di **Manage**, pilih unit, PIC kreatif tiap unit, dan urutannya. | `In progress` (ST003) |
| 4. Pengerjaan | Anggota (PIC unit) | Submit link hasil unit **berurutan**: unit 1 harus submit dulu, baru unit 2, dst. | `In progress` |
| 5. Approval tahap 1 | Admin | **Setujui & teruskan**. | `In progress` |
| 6. Approval tahap 2 | PIC peminta | **Terima** (selesai) atau **Revisi** (hasil unit dihapus, semua unit submit ulang sebagai versi baru). | `Done` (ST001) / `Rejected` |
| 7. Arsip | Semua | Proyek Done tampil di **Archive**, bisa difilter divisi/PIC/status/periode. | `Done` |

Catatan: bila PIC peminta COPM tersebut admin atau tidak punya akun peminta, keputusan admin langsung final (approval hanya 1 tahap).

📷 **Screenshot 1 — Halaman Home** (dashboard) sebagai gambaran alur di aplikasi.

## 2. Fitur CRUD yang Diimplementasikan

| Operasi | Fitur | Halaman | Akses |
|---|---|---|---|
| **Create** | Buat COPM baru (jenis konten bisa >1, platform internal/sosmed, link brief) | `/request/create.php` | PIC peminta, admin, anggota |
| **Read** | Dashboard ringkasan + daftar COPM terbaru | `/` (Home) | Semua (sesuai hak lihat) |
| | Daftar COPM + filter, tombol Accept/Reject | `/request/index.php` | Admin (semua), peminta (miliknya) |
| | Detail COPM: brief, unit, hasil tiap unit, riwayat approval | `/request/show.php?id=...` | Yang berhak melihat |
| | Arsip proyek Done + filter divisi/PIC/status/periode | `/archive/index.php` | Semua |
| **Update** | Ubah COPM (hanya saat Pending) | `/request/edit.php?id=...` | PIC peminta / admin |
| | Ambil proyek, atur unit + PIC kreatif + urutan | `/manage/take.php?id=...` | Admin |
| | Submit/ubah link hasil unit | `/assign/submit.php?id=...` | PIC unit tersebut |
| | Keputusan approval admin & peminta | `/approve/decide.php?id=...` | Admin, PIC peminta |
| **Delete** | Hapus COPM (hanya saat Pending, konfirmasi + CSRF) | `/request/delete.php?id=...` | PIC peminta / admin |

Keamanan: login berbasis sesi, password `password_hash`, CSRF token di setiap form POST, dan query memakai prepared statement (PDO). Hak akses diatur di `includes/auth.php`.

📷 **Screenshot 2 — Daftar Request** (`/request/index.php`).
📷 **Screenshot 3 — Form Buat COPM** (`/request/create.php`).
📷 **Screenshot 4 — Detail COPM** (`/request/show.php?id=...`, terlihat tombol **Ubah** & **Hapus**).

## 3. Cara Menjalankan Aplikasi

**Kebutuhan:** PHP 8.1+ dengan ekstensi `pdo_pgsql`, PostgreSQL 13+, dan **DBeaver** sebagai klien database.

### a. Buat koneksi di DBeaver

1. **Database → New Database Connection** → pilih **PostgreSQL** → **Next**.
2. Isi:
   - Host: `127.0.0.1`
   - Port: `5432` (kalau PostgreSQL dari Docker dengan port dipublish, pakai port itu — mis. `55432`)
   - Database: `postgres`
   - Username / Password: akun PostgreSQL kamu (mis. `postgres`)
3. Klik **Test Connection** → kalau "Connected" klik **Finish**.
4. Klik kanan koneksinya → **Connect**.

### b. Buat database `copm` (lewat DBeaver)

5. Buka **SQL Editor** (ikon SQL / `F3`) pada koneksi tadi.
6. Tulis satu baris:

   ```sql
   CREATE DATABASE copm;
   ```

7. Jalankan dengan **`Ctrl+Enter`** (*Execute SQL statement*). Jangan pakai *Execute script* untuk perintah ini.
8. Refresh panel kiri (**`F5`**) → database `copm` muncul di bawah **Databases**.

### c. Jalankan `schema.sql` lalu `seed.sql`

9. **File → Open File…** → pilih `database/schema.sql`.
10. Di toolbar SQL Editor, **ganti dropdown database** dari `postgres` menjadi `copm`. (Ini langkah yang paling sering terlewat — kalau salah, tabel masuk ke database lain.)
11. Tekan **`Alt+X`** (*Execute SQL script*) dan tunggu sampai selesai. **Bukan `Ctrl+Enter`**, karena itu hanya menjalankan satu statement di posisi kursor, sedangkan file ini berisi banyak perintah.
12. Ulangi langkah 9–11 untuk `database/seed.sql` (848 baris, ±136 proyek + 45 akun). Urutan wajib: **schema dulu, seed setelahnya**.
13. Cek hasilnya: refresh (**`F5`**) → buka **Databases → copm → Schemas → kreatif → Tables** (harus ada 16 tabel: `proyek`, `submisi`, `users`, `unit_khusbang`, dst.). Atau di SQL Editor jalankan:

    ```sql
    SELECT COUNT(*) FROM kreatif.proyek;   -- 136 kalau database baru dari seed
    ```

    Catatan: `schema.sql` memakai `DROP SCHEMA IF EXISTS kreatif CASCADE`, jadi **menjalankannya ulang akan menghapus semua data** di schema itu.

### d. Konfigurasi aplikasi

14. Salin file konfigurasi, lalu isi kredensial yang sama dengan koneksi DBeaver:

    ```bash
    cp config/config.example.php config/config.php
    ```

    Isi `config/config.php`:

    ```php
    return [
        'host'     => '127.0.0.1',
        'port'     => '5432',      // sesuaikan dengan port koneksi DBeaver
        'dbname'   => 'copm',
        'user'     => 'postgres',
        'password' => 'password-postgres-kamu',
    ];
    ```

15. Alternatif tanpa file: set environment variable `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD` (dipakai saat deploy). Environment variable menang atas isi `config.php`.

### e. Jalankan aplikasi

```bash
php -S 127.0.0.1:8000 -t public
```

Buka `http://127.0.0.1:8000/login.php`.

### f. Kalau ada error

| Gejala | Penyebab & solusi |
|---|---|
| `database "copm" already exists` | Database sudah dibuat; lewati langkah b atau `DROP DATABASE copm;` bila memang mau mengulang dari nol. |
| Script "sukses" tapi tabel tidak ada di `copm` | Dropdown database di SQL Editor masih `postgres`. Jalankan ulang script dengan database `copm` terpilih. |
| Hanya 1 perintah yang jalan dari sebuah file | Memakai `Ctrl+Enter`. Pakai `Alt+X` (*Execute SQL script*). |
| `relation "proyek" does not exist` saat query manual | Tabel ada di schema `kreatif`. Tulis `kreatif.proyek`, atau jalankan `SET search_path TO kreatif;` dulu (aplikasi sudah otomatis melakukannya). |
| Data lama hilang setelah menjalankan `schema.sql` | Memang begitu: script men-`DROP SCHEMA kreatif CASCADE` sebelum membuat ulang. |
| Aplikasi error "Koneksi database gagal" padahal DBeaver tersambung | `host`/`port`/`dbname`/`user`/`password` di `config/config.php` belum sama dengan koneksi DBeaver. Kalau database di Docker, pakai host `127.0.0.1` + port publish container (mis. `55432`). |
| Error `permission denied for schema kreatif` | Pakai user pemilik database (mis. `postgres`), bukan user read-only. |

### g. Akun contoh (semua password `copm1234`)

| Username | Role |
|---|---|
| `admin` | Admin kreatif (Manage, Assign, Approve) |
| `trifena` | Divisi peminta (Approve COPM miliknya) |
| `zahra`, `najwa`, `faiz` | Anggota/PIC kreatif |

📷 **Screenshot 5 — Setup database di DBeaver:** panel kiri memperlihatkan `copm → Schemas → kreatif → Tables`, atau SQL Editor yang menampilkan hasil `SELECT COUNT(*) FROM kreatif.proyek;` = 136.
📷 **Screenshot 6 — Aplikasi jalan:** terminal `php -S 127.0.0.1:8000 -t public` + halaman login/Home.
