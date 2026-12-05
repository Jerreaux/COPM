# Web COPM — Divisi Kreatif MPKMB IPB 63 × AGSN 2026

Satu tempat untuk permintaan desain/konten (COPM), pembagian unit, approval dua tahap, arsip, dan publikasi Divisi Kreatif (Desgraf, Promed, Pubkre). PHP native + PostgreSQL, tanpa framework.

![Matriks fitur CRUD](docs/fitur-crud.png)

## Daftar isi

- [1. Nama proses bisnis utama](#1-nama-proses-bisnis-utama)
- [2. Fitur CRUD yang diimplementasikan](#2-fitur-crud-yang-diimplementasikan)
- [3. Tampilan aplikasi](#3-tampilan-aplikasi)
- [4. Cara menjalankan aplikasi](#4-cara-menjalankan-aplikasi)
- [5. Akun contoh](#5-akun-contoh)
- [6. Struktur folder](#6-struktur-folder)
- [7. Catatan keamanan](#7-catatan-keamanan)

---

## 1. Nama proses bisnis utama

Enam proses bisnis yang berjalan di aplikasi, semuanya berurutan dalam satu alur:

| # | Proses bisnis | Halaman | Pelaku | Hasil |
|---|---|---|---|---|
| 1 | **Pengajuan COPM** (Request) | `/request/create.php` | PIC peminta, admin, anggota kreatif | COPM baru, status **Pending** |
| 2 | **Verifikasi pengajuan** (Accept / Reject) | `/request/index.php` | Admin divisi kreatif | **Not started** atau **Rejected** |
| 3 | **Pembagian unit kerja** (Manage) | `/manage/take.php` | Admin divisi kreatif | Unit + PIC + urutan, status **In progress** |
| 4 | **Pengerjaan & submit hasil unit** (Assign) | `/assign/submit.php` | Anggota kreatif / PIC unit | Link hasil per unit, berurutan |
| 5 | **Approval dua tahap** (Approve) | `/approve/decide.php` | Admin → PIC peminta | **Done** atau **Rejected** (revisi) |
| 6 | **Arsip & publikasi** (Archive) | `/archive/index.php` | Semua peran | Daftar proyek Done + platformnya |

Alur ringkasnya:

```
Pengajuan COPM → Verifikasi admin → Pembagian unit → Pengerjaan berurutan
      Pending        Accept/Reject      In progress        Submit link
                                                              ↓
                                          Arsip  ←  Done  ←  Approval 2 tahap
                                                              (admin → peminta)
```

Status proyek yang dipakai: `ST002` Pending, `ST006` Not started, `ST003` In progress, `ST005` Rejected, `ST001` Done, `ST004` Skipped.

**Aturan penting yang berlaku di semua proses:**

- Divisi & PIC peminta otomatis mengikuti akun pengaju (form tidak menanyakan divisi/PIC). Admin dan anggota kreatif tercatat sebagai Divisi Kreatif.
- Jenis konten boleh lebih dari satu; subdivisi diambil dari gabungan jenis yang dipilih.
- Platform: Internal (tidak dipublikasikan) atau satu/lebih sosial media; rencana publikasi hanya untuk proyek yang dipublikasikan.
- Submit hasil unit harus berurutan (unit 1 dulu). Hanya submit unit terakhir yang membentuk submisi final dan masuk ke Approve.
- Approval 2 tahap hanya bila PIC peminta punya akun peminta; kalau pemintanya admin/akun internal, keputusan admin langsung final (1 tahap).
- Revisi di tahap mana pun: status Rejected, hasil per unit dihapus, semua unit submit ulang dari urutan pertama sebagai versi baru.

---

## 2. Fitur CRUD yang diimplementasikan

Matriks lengkap per entitas dan per peran ada di gambar paling atas (`docs/fitur-crud.png`). Ringkasan operasinya:

| Operasi | Fitur | Halaman / aksi | Peran |
|---|---|---|---|
| **Create** | Ajukan COPM (nama proyek, jenis konten ≥1, platform, deadline, link PDF, keterangan) | `/request/create.php` | Semua peran |
| | Ambil COPM + tentukan unit, PIC kreatif, dan urutan pengerjaan | `/manage/take.php` | Admin |
| | Submit link hasil unit (berurutan) | `/assign/submit.php` | PIC unit (anggota/admin) |
| **Read** | Papan status + COPM terbaru di Home | `/index.php` | Semua (sesuai hak lihat) |
| | Daftar COPM + filter divisi/status + tombol Accept/Reject | `/request/index.php` | Admin (semua), peminta (miliknya), anggota (unitnya) |
| | Detail COPM: brief, unit, hasil tiap unit, riwayat submisi | `/request/show.php?id=…` | Yang berhak melihat |
| | Antrian approval + riwayat versi | `/approve/index.php` | Admin, PIC peminta |
| | Arsip proyek Done + filter divisi/PIC/status/periode | `/archive/index.php` | Semua |
| **Update** | Ubah COPM (hanya selama Pending, oleh pembuat atau admin) | `/request/edit.php?id=…` | Pembuat, admin |
| | Ubah/atur ulang unit, PIC, dan urutan | `/manage/take.php?id=…` | Admin |
| | Keputusan admin (accept/reject) dan approval (terima/revisi) | `/request/accept.php`, `/approve/decide.php?submisi=…` | Admin, PIC peminta |
| **Delete** | Hapus COPM (hanya selama Pending, dengan konfirmasi + CSRF) | `/request/delete.php?id=…` | Pembuat, admin |
| **Tidak tersedia** | Hapus unit yang sudah ditugaskan, ubah/hapus hasil yang sudah disubmit, kelola master data (divisi, unit, user, jenis konten, sosmed) | — | — |

Master data (divisi, unit, PIC, jenis konten, sosial media, status) hanya dibaca aplikasi; isinya berasal dari `database/seed.sql`.

---

## 3. Tampilan aplikasi

### 3.1 Halaman masuk

<img src="docs/screenshots/01-login.png" alt="Halaman login COPM" width="880">

### 3.2 Home — papan status & COPM terbaru

Ringkasan sebaran COPM per status, pengingat tugas/approval yang menunggu, dan daftar COPM terbaru.

<img src="docs/screenshots/02-home.png" alt="Halaman Home dengan papan status" width="880">

### 3.3 Daftar COPM (Read + Accept/Reject)

Filter divisi dan status, pencarian nama/nomor. Tombol **Accept**/**Reject** hanya muncul untuk COPM Pending.

<img src="docs/screenshots/03-request.png" alt="Daftar COPM dengan filter dan tombol Accept Reject" width="880">

### 3.4 Form Buat COPM (Create)

Divisi & PIC peminta otomatis dari akun, jenis konten bisa lebih dari satu, pilihan Internal atau publikasi ke sosial media.

<img src="docs/screenshots/04-create.png" alt="Form buat COPM" width="880">

### 3.5 Detail COPM (Read + Update + Delete)

Selama masih Pending, tombol **Ubah** dan **Hapus** tersedia di kanan atas. Halaman ini juga menampilkan unit pekerjaan, platform, hasil tiap unit, dan riwayat submisi.

<img src="docs/screenshots/05-detail.png" alt="Detail COPM dengan tombol Ubah dan Hapus" width="880">

### 3.6 Manage — ambil COPM & bagi unit (Update)

Admin memilih unit (hanya unit dari subdivisi jenis konten proyek), PIC kreatif tiap unit (hanya anggota unit itu), dan urutan pengerjaan.

<img src="docs/screenshots/06-manage-take.png" alt="Halaman ambil COPM dan pembagian unit" width="880">

### 3.7 Assign — daftar tugas anggota

Tab **Aktif** berisi proyek yang sedang dikerjakan, tab **Historik** berisi proyek Done/Skipped.

<img src="docs/screenshots/07-assign.png" alt="Daftar tugas anggota kreatif" width="880">

### 3.8 Submit hasil unit (Create)

PIC unit menempelkan link Drive hasil kerjanya. Hasil unit sebelumnya bisa dibuka PIC unit berikutnya (submit berurutan).

<img src="docs/screenshots/08-submit.png" alt="Form submit hasil unit" width="880">

### 3.9 Approve — antrian persetujuan

Submisi final yang menunggu keputusan. Admin memutuskan tahap 1, PIC peminta memutuskan tahap 2.

<img src="docs/screenshots/09-approve.png" alt="Antrian approval" width="880">

### 3.10 Tinjau submisi (Update — keputusan)

**Setujui & teruskan** (tahap 1) atau **Terima** (final) dan **Revisi** (wajib catatan). Revisi mengembalikan COPM ke anggota dan semua unit submit ulang dari urutan pertama.

<img src="docs/screenshots/10-decide.png" alt="Halaman keputusan approval" width="880">

### 3.11 Archive — arsip proyek Done

Filter divisi, PIC kreatif, status, dan periode pengajuan; platform publikasi tiap proyek ikut tampil.

<img src="docs/screenshots/11-archive.png" alt="Halaman arsip proyek" width="880">

---

## 4. Cara menjalankan aplikasi

### 4.1 Kebutuhan

- **PHP 8.1+** dengan ekstensi `pdo_pgsql` (cek: `php -m | grep pgsql`)
- **PostgreSQL 13+** (lokal, Docker, atau server lain)
- **DBeaver** untuk mengelola database (opsional, tapi langkah di bawah memakai DBeaver)
- Tidak perlu web server tambahan; server bawaan PHP (`php -S`) cukup untuk pengembangan

### 4.2 Siapkan database

#### a. Buat koneksi di DBeaver

1. **Database → New Database Connection** → pilih **PostgreSQL** → **Next**.
2. Isi kredensial PostgreSQL-mu:

   | Field | Isi |
   |---|---|
   | Host | `127.0.0.1` |
   | Port | `5432` (kalau PostgreSQL jalan di Docker dengan port dipublish, pakai port itu — mis. `55432`) |
   | Database | `postgres` (database bawaan, hanya untuk membuat database baru) |
   | Username / Password | akun PostgreSQL-mu (mis. `postgres`) |

3. **Test Connection** → kalau "Connected", **Finish**, lalu klik kanan koneksinya → **Connect**.

#### b. Buat database `copm`

4. Buka **SQL Editor** (`F3`) pada koneksi tadi, lalu jalankan satu baris ini dengan **`Ctrl+Enter`** (*Execute SQL statement*):

   ```sql
   CREATE DATABASE copm;
   ```

5. Refresh panel kiri (`F5`) sampai database `copm` muncul di bawah **Databases**.

Lewat terminal sama saja: `createdb copm`.

#### c. Impor skema lalu data awal

6. **File → Open File…** → pilih `database/schema.sql`.
7. **Ganti dropdown database di toolbar SQL Editor dari `postgres` ke `copm`.** Ini langkah yang paling sering terlewat — kalau salah, semua tabel masuk ke database lain.
8. Tekan **`Alt+X`** (*Execute SQL script*), bukan `Ctrl+Enter`. `Ctrl+Enter` hanya menjalankan satu statement di posisi kursor, sedangkan file ini berisi banyak perintah.
9. Ulangi langkah 6–8 untuk `database/seed.sql`.

   Urutan wajib: **`schema.sql` dulu, baru `seed.sql`**.

10. Cek hasilnya — jalankan di SQL Editor (database `copm`):

    ```sql
    SELECT COUNT(*) FROM kreatif.proyek;   -- 136 kalau database baru dari seed
    ```

    Atau cek di panel kiri: **Databases → copm → Schemas → kreatif → Tables** harus ada **16 tabel** (`proyek`, `proyek_unit`, `submisi`, `submisi_unit`, `users`, `users_admin`, `users_peminta`, `users_anggota`, `unit_khusbang`, dst.).

Lewat terminal:

```bash
psql -d copm -f database/schema.sql
psql -d copm -f database/seed.sql
```

> **Penting:** `schema.sql` diawali `DROP SCHEMA IF EXISTS kreatif CASCADE`. Menjalankannya ulang **menghapus seluruh data** di schema `kreatif` (termasuk proyek yang sudah dibuat lewat aplikasi).

Isi `seed.sql`: 3 subdivisi, 6 status proyek, 8 divisi peminta, 3 jenis konten, 9 unit dengan 43 anggota, 5 social media (SM003 = Internal), 136 proyek Done beserta unit & platformnya, dan 66 akun pengguna.

#### d. Pahami schema `kreatif`

Semua tabel aplikasi ada di schema `kreatif`, bukan `public`. Karena itu:

- Query manual di DBeaver harus menulis nama tabel lengkap dengan schema-nya (`kreatif.proyek`), atau jalankan `SET search_path TO kreatif;` dulu di SQL Editor.
- Aplikasi sendiri sudah otomatis menjalankan `SET search_path TO kreatif` setiap kali koneksi dibuat (`config/database.php`), jadi tidak perlu diubah di kode.

### 4.3 Konfigurasi aplikasi

```bash
cp config/config.example.php config/config.php
```

Isi `config/config.php` dengan kredensial yang **sama persis** dengan koneksi DBeaver:

```php
<?php
return [
    'host'     => '127.0.0.1',
    'port'     => '5432',      // 55432 kalau PostgreSQL dari Docker
    'dbname'   => 'copm',
    'user'     => 'postgres',
    'password' => 'password-postgres-kamu',
];
```

- `config/config.php` sudah masuk `.gitignore` — jangan sampai ikut ter-commit.
- Alternatif tanpa file: isi environment variable `DB_HOST`, `DB_PORT`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`. Environment variable **menang** atas isi `config.php` (dipakai saat deploy, mis. `DB_HOST=… DB_PORT=55432 php -S …`).
- Kalau aplikasi menampilkan "Koneksi database gagal" padahal DBeaver tersambung, berarti salah satu dari lima nilai di atas belum sama (paling sering: port Docker yang bukan `5432`).

### 4.4 Jalankan aplikasi

```bash
php -S 127.0.0.1:8000 -t public
```

Buka <http://127.0.0.1:8000/login.php>, lalu masuk dengan akun contoh di [bagian 5](#5-akun-contoh).

### 4.5 Kalau ada masalah

| Gejala | Penyebab & solusi |
|---|---|
| `database "copm" already exists` | Database sudah ada; lewati langkah 4.2.b, atau `DROP DATABASE copm;` kalau memang mau mengulang dari nol. |
| Script "sukses" tapi tabel tidak ada di `copm` | Dropdown database di SQL Editor masih `postgres`. Jalankan ulang script dengan database `copm` terpilih. |
| Hanya 1 perintah yang jalan dari satu file | Memakai `Ctrl+Enter`. Pakai `Alt+X` (*Execute SQL script*). |
| `relation "proyek" does not exist` saat query manual | Tabel ada di schema `kreatif`; tulis `kreatif.proyek` atau `SET search_path TO kreatif;`. |
| Data lama hilang setelah menjalankan `schema.sql` | Memang begitu: script men-`DROP SCHEMA kreatif CASCADE` sebelum membuat ulang. |
| `permission denied for schema kreatif` | Pakai user pemilik database (mis. `postgres`), bukan user read-only. |
| Aplikasi "Koneksi database gagal" | `host`/`port`/`dbname`/`user`/`password` di `config/config.php` belum sama dengan koneksi DBeaver (cek port Docker, mis. `55432`). |
| `php: command not found` / ekstensi `pdo_pgsql` tidak ada | Pasang PHP 8.1+ beserta ekstensi `pdo_pgsql`, lalu cek `php -m \| grep pgsql`. |

---

## 5. Akun contoh

Semua akun memakai password **`copm1234`**. Seed berisi 66 akun: 1 admin, 23 peminta, dan 43 anggota kreatif (`muhamad2` terdaftar sebagai peminta sekaligus anggota unit).

| Username | Peran |
|---|---|
| `admin` | Admin divisi kreatif (Request, Manage, Approve, Archive) |
| `trifena`, `salsa`, `jonathan`, `faiz`, `daffa`, `rafa`, `muhamad2`, `pr001`–`pr010`, `pr016`–`pr021` | Divisi peminta (approval tahap 2 untuk COPM miliknya) |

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

---

## 6. Struktur folder

```
config/    config.example.php, database.php
database/  schema.sql, seed.sql
docs/      dokumentasi singkat, gambar matriks CRUD, screenshot aplikasi
includes/  auth.php, csrf.php, header.php, footer.php, copm_form.php
public/    index.php, login.php, logout.php, assets/
public/request/   index.php, create.php, show.php, edit.php, delete.php, accept.php
public/manage/    index.php, take.php
public/assign/    index.php, submit.php
public/approve/   index.php, decide.php
public/archive/   index.php
scripts/   db-snapshot.sh, db-restore.sh
```

---

## 7. Catatan keamanan

- Password disimpan dengan `password_hash` (bcrypt) dan diverifikasi dengan `password_verify`.
- Semua output melewati `htmlspecialchars` (helper `e()`).
- Form pengubah data memakai POST + token CSRF.
- Hak akses dicek di server pada setiap halaman dan aksi (`require_role`, `can_view_project`, `can_edit_copm`, `can_accept_copm`, `can_approve_copm`), bukan hanya menyembunyikan menu.
- Semua query memakai prepared statement; error database hanya masuk `error_log`.
- `config/config.php` tidak masuk repository (lihat `.gitignore`).
