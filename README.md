# Web COPM — Divisi Kreatif MPKMB IPB 63 × AGSN 2026

Satu tempat untuk permintaan (COPM), pembagian unit, approval berantai, arsip, dan publikasi Divisi Kreatif (Desgraf, Promed, Pubkre). PHP native + PostgreSQL, tanpa framework.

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

   Seed memuat seluruh data Fase 3: 3 sub divisi, 6 status, 8 divisi peminta, 22 PIC peminta, 13 PIC kreatif, 5 jenis content, 9 unit, 5 social media, dan 136 proyek Done beserta unit dan publikasinya. Ditambah 18 akun pengguna.

4. Jalankan aplikasi dengan document root `public/`:

   ```bash
   php -S 127.0.0.1:8000 -t public
   ```

   Buka http://127.0.0.1:8000/login.php

## Akun contoh

Semua akun memakai password **`copm1234`**.

| Username | Role |
|---|---|
| `ketua.kreatif` | Ketua divisi kreatif (approval tahap 2, melihat semua) |
| `ketua.desgraf` | Ketua sub divisi Desgraf (Manage, approval tahap 1) |
| `ketua.promed` | Ketua sub divisi Promed |
| `ketua.pubkre` | Ketua sub divisi Pubkre |
| `fikri`, `nadya`, `dimas` | Anggota Desgraf |
| `kevin`, `alya`, `zahra` | Anggota Promed |
| `bagas`, `tiara`, `yoga` | Anggota Pubkre |
| `faiz`, `nadia.puspita` | Divisi peminta Acara (approval tahap 3) |
| `alya.rahmawati` | Divisi peminta Komunikasi dan Informasi |
| `wakorum` | Wakil koordinator umum (approval tahap 4) |
| `korum` | Koordinator umum (approval tahap 5) |

Ganti password akun contoh sebelum dipakai sungguhan.

## Alur kerja

1. Role apa pun mengajukan COPM dari **Request** (sub divisi belum dipilih).
2. Ketua sub divisi membuka **Manage**, mengambil COPM, memilih unit, PIC kreatif tiap unit, dan urutannya.
3. Anggota melihat tugasnya di **Assign**. PIC unit dengan urutan terakhir men-submit link hasil.
4. Approval berurutan: ketua sub divisi → ketua divisi kreatif → divisi peminta → wakorum → korum. Setiap approver melihat antreannya di **Approve**.
5. Ditolak di tahap mana pun: status Rejected. Submit ulang membuat versi baru dan approval mulai dari tahap 1.
6. Tahap 5 disetujui: status Done, link hasil terakhir disimpan sebagai hasil akhir, dan proyek masuk **Archive**.
7. Publikasi per platform dicatat dari halaman detail COPM setelah Done.

Status: `ST002` Not started, `ST003` In progress, `ST006` In review, `ST005` Rejected, `ST001` Done, `ST004` Skipped.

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

## Catatan keamanan

- Password disimpan dengan `password_hash` (bcrypt) dan diverifikasi dengan `password_verify`.
- Semua output melewati `htmlspecialchars`.
- Form pengubah data memakai POST + token CSRF.
- Hak akses dicek di server pada setiap halaman dan aksi, bukan hanya menyembunyikan menu.
- Semua query memakai prepared statement; error database hanya masuk `error_log`.
- `config/config.php` tidak masuk repository (lihat `.gitignore`).
