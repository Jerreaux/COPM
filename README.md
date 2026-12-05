# Web COPM — Divisi Kreatif MPKMB IPB 63 × AGSN 2026

Satu tempat untuk permintaan (COPM), pembagian unit, satu tahap approval, arsip, dan publikasi Divisi Kreatif (Desgraf, Promed, Pubkre). PHP native + PostgreSQL, tanpa framework.

## Kebutuhan

- PHP 8.1+ dengan ekstensi `pdo_pgsql`
- PostgreSQL 13+
- Tidak perlu web server lain; `php -S` cukup untuk pengembangan

## Instalasi

1. Salin konfigurasi lalu isi kredensial database:

   ```bash
   cp config/config.example.php config/config.php
   ```

2. Buat database kosong (contoh nama `copm`):

   ```bash
   createdb copm
   ```

3. Jalankan skema lalu data awal. **`schema.sql` menghapus dan membuat ulang skema `kreatif`**, jadi hanya jalankan pada database yang boleh di-reset.

   ```bash
   psql -d copm -f database/schema.sql
   psql -d copm -f database/seed.sql
   ```

   Seed memuat seluruh data Fase 3 sesuai PRD v4: 3 subdivisi, 5 status (ST002 = Pending), 8 divisi peminta, 22 PIC peminta, 43 PIC kreatif, 3 jenis konten yang masing-masing terhubung ke subdivisi, 9 unit berisi 39 anggota, 5 social media (SM003 = Internal), dan 136 proyek Done beserta unit dan platformnya. Ditambah 45 akun pengguna.

4. Jalankan aplikasi dengan document root `public/`:

   ```bash
   php -S 127.0.0.1:8000 -t public
   ```

   Buka http://127.0.0.1:8000/login.php

## Akun contoh

Semua akun memakai password **`copm1234`**.

| Username | Role |
|---|---|
| `admin` | Admin divisi kreatif (semua halaman: Manage, Assign, Approve) |
| `zahra`, `alika`, `puspa`, `ravy` | Anggota G1 — Illustrator Sosial Media |
| `khoirunisa`, `irvalinka` | Anggota G2 — LayVEC Sosial Media |
| `sufiah`, `early`, `cikal`, `kaisya`, `zuhra` | Anggota G3 — Illustrator Freelance |
| `gibran`, `anastasya`, `alya`, `daffa2` | Anggota G4 — LayVEC Freelance |
| `najwa`, `aisyah`, `muhamad`, `umar`, `jibril` | Anggota M1 |
| `salman`, `billal`, `arjuna` | Anggota M2 |
| `fathan`, `muhammad`, `farhan`, `muhammad2`, `muhammad3` | Anggota M3 |
| `ghealatik`, `namira`, `riadi`, `reihan`, `najwa2`, `faqiha` | Anggota K1 |
| `kaylila`, `muhamad2`, `putri`, `fayza`, `amira` | Anggota K2 |
| `faiz`, `trifena`, `salsa`, `jonathan`, `daffa` | Divisi Peminta (Approve COPM miliknya) |

Username memakai nama depan; bila nama depan sama dipakai akhiran angka (`daffa2`, `najwa2`, `muhammad2`, `muhammad3`, `muhamad2`).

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
includes/  auth.php, csrf.php, header.php, footer.php, copm_form.php
public/    index.php, login.php, logout.php, assets/
public/request/   index.php, create.php, show.php, edit.php, delete.php
public/manage/    index.php, take.php
public/assign/    index.php, submit.php
public/approve/   index.php, decide.php
public/archive/   index.php
```

## Deploy ke Dokploy

Repo sudah menyertakan `Dockerfile` (PHP 8.4 Apache + `pdo_pgsql`, document root `public/`). Kredensial database dibaca dari environment variable, jadi `config/config.php` tidak diperlukan di server.

1. **Buat database**: di Dokploy, buka Project → *Create Service* → **Database → PostgreSQL**. Catat *Internal Host*, port (5432), user, password, dan nama database.
2. **Impor skema & seed**: aktifkan *External Port* pada database (misal 15432), lalu dari komputermu:

   ```bash
   export PGPASSWORD='password-dari-dokploy'
   psql "host=<IP-VPS> port=15432 dbname=<db> user=<user>" -f database/schema.sql
   psql "host=<IP-VPS> port=15432 dbname=<db> user=<user>" -f database/seed.sql
   ```

   `schema.sql` menghapus dan membuat ulang skema `kreatif`. Matikan kembali *External Port* setelah impor selesai.
3. **Buat aplikasi**: *Create Service* → **Application** → hubungkan GitHub, pilih repo dan branch `main`.
4. **Build**: *Build Type* = **Dockerfile**, *Dockerfile Path* = `Dockerfile`, *Docker Context Path* = `.`, dan port container **80**.
5. **Environment** (tab Environment):

   ```
   DB_HOST=<internal host database>
   DB_PORT=5432
   DB_NAME=<nama database>
   DB_USER=<user database>
   DB_PASSWORD=<password database>
   ```
6. **Domain**: tab Domains → *Add Domain*, isi host (mis. `copm.domain.com`), *Container Port* `80`, aktifkan HTTPS dengan sertifikat Let's Encrypt. Arahkan DNS A record ke IP VPS.
7. Klik **Deploy**, pantau tab *Deployments*, lalu buka domainnya.

Catatan operasional:

- Sesi login disimpan sebagai file di container. Aman untuk 1 replika; bila memakai lebih dari satu replika, perlu sticky session atau penyimpanan sesi bersama.
- Ganti password seluruh akun contoh (`copm1234`) sebelum dipakai sungguhan.
- Aplikasi berjalan pada port 80 tanpa TLS; HTTPS ditangani Traefik milik Dokploy.

## Catatan keamanan

- Password disimpan dengan `password_hash` (bcrypt) dan diverifikasi dengan `password_verify`.
- Semua output melewati `htmlspecialchars`.
- Form pengubah data memakai POST + token CSRF.
- Hak akses dicek di server pada setiap halaman dan aksi, bukan hanya menyembunyikan menu.
- Semua query memakai prepared statement; error database hanya masuk `error_log`.
- `config/config.php` tidak masuk repository (lihat `.gitignore`).
