# PRD — Web COPM Divisi Kreatif

**Produk:** Web COPM Divisi Kreatif MPKMB IPB 63 × AGSN 2026
**Versi:** PRD v4 (diperbarui 5 Des 2026)
**Stack:** PHP native + PostgreSQL (skema `kreatif`), tanpa framework
**Document root:** `public/`

---

## 1. Ringkasan

Web COPM adalah sistem internal untuk mengelola siklus hidup permintaan konten (COPM — Content Order / Permintaan Media) dari pengajuan oleh divisi peminta hingga arsip hasil karya Divisi Kreatif (Desgraf, Promed, Pubkre). Sistem mencakup:

- Pengajuan COPM oleh PIC peminta / admin / anggota kreatif.
- Keputusan admin (Accept / Reject).
- Pembagian unit kerja kreatif dan penugasan PIC.
- Submit hasil per unit secara berurutan.
- Approval dua tahap (admin → PIC peminta) dengan status Rejected → revisi.
- Arsip proyek Done beserta platform publikasinya.

## 2. Tujuan & Latar Belakang

- Menyatukan permintaan, pembagian tugas, approval, dan arsip dalam satu tempat.
- Menggantikan pelacakan manual (chat/email) yang rentan kehilangan link hasil dan status.
- Menjamin hasil setiap unit dapat ditelusuri (link per unit) dan hanya submit unit terakhir yang membentuk submisi final.
- Menjaga hak akses per peran (admin, anggota kreatif, peminta).

## 3. Ruang Lingkup

**Dalam lingkup (in scope):**
- CRUD COPM (create/edit/delete selama Pending).
- Accept/Reject oleh admin.
- Manage: pengambilan COPM Not started, pemilihan unit + PIC + urutan.
- Assign: tampilan tugas per PIC, submit hasil per unit berurutan.
- Approve: keputusan dua tahap (Terima / Revisi) + arsip.
- Archive: daftar proyek Done dengan filter.
- Autentikasi session berbasis password (bcrypt).

**Di luar lingkup (out of scope):**
- Notifikasi email/push.
- Upload file langsung (hanya link Google Drive).
- Multi-tenant / multi-organisasi.
- API publik.

## 4. Persona & Peran

| Peran | Kode | Hak akses utama |
|---|---|---|
| Admin Divisi Kreatif | `admin` | Semua halaman: Request (accept/reject), Manage, Assign, Approve, Archive. Bisa mengajukan COPM (tercatat Divisi Kreatif). |
| Anggota Kreatif | `anggota` | Mengajukan COPM (Divisi Kreatif), melihat tugas di Assign (unit yang ditugaskan), submit hasil unit. |
| Divisi Peminta | `peminta` | Mengajukan COPM (divisi sendiri), melihat COPM miliknya, menyetujui tahap 2 (Terima/Revisi) pada COPM yang diajukannya. |

Autentikasi: username unik, password bcrypt (`password_hash`/`password_verify`). Sesi disimpan server-side (file session).

## 5. Fitur Utama

### 5.1 Request (Pengajuan COPM)
- Form COPM tanpa field divisi & PIC peminta — keduanya otomatis dari akun pengaju.
  - Akun peminta: divisi & PIC peminta dari akunnya.
  - Admin & anggota kreatif: Divisi Kreatif (`DV005`), PIC peminta = nama akun (helper `internal_pic_peminta_id`).
- Field: nama proyek, jenis konten (multi-pilih), subdivisi (gabungan dari jenis), deadline, link PDF COPM, keterangan, platform (Internal SM003 atau 1+ sosmed), rencana publikasi (opsional, hanya untuk publikasi).
- Status awal `ST002` Pending.
- Semua role boleh mengajukan; tombol "+ Buat COPM" tampil untuk semua.
- Edit/Hapus hanya selama Pending dan oleh pembuat (atau admin).

### 5.2 Accept / Reject (admin)
- Admin memutuskan COPM Pending:
  - Accept → status `ST006` Not started (masuk Manage).
  - Reject → status `ST005` Rejected.
- Setelah diproses, tidak bisa diubah ulang via halaman ini.

### 5.3 Manage (Pengambilan & Penugasan Unit)
- COPM Not started muncul di Manage.
- Admin mengambil COPM, memilih unit (hanya unit subdivisi proyek), PIC kreatif tiap unit (hanya anggota unit itu), dan urutan (work_order).
- Unit yang tersedia = gabungan unit dari semua subdivisi jenis konten yang dipilih (mis. Desgraf + Promed → unit G dan M).
- Status berubah `ST003` In progress.

### 5.4 Assign (Eksekusi Unit)
- Tab Aktif: proyek In progress / Rejected yang melibatkan PIC.
- Tab Historik: proyek Done / Skipped.
- PIC unit submit link hasil secara berurutan (unit urutan 1 dulu).
- Hasil unit sebelumnya bisa dibuka PIC unit berikutnya; tampil di kolom "Hasil unit" pada detail COPM.
- Hanya submit unit terakhir yang membentuk baris `submisi` final (masuk Approve).
- Status tetap In progress selama belum diputuskan.

### 5.5 Approve (Persetujuan Dua Tahap)
- Tahap 1 (admin): tombol "Setujui & teruskan" (forward) atau "Revisi".
  - Forward: simpan `admin_id`, `admin_decided_at`, status tetap In progress; menunggu tahap 2.
  - Revisi: langsung final Rejected (status `ST005`), hasil unit dihapus, semua unit submit ulang dari urutan pertama (versi baru).
- Tahap 2 (PIC peminta): tombol "Terima" (final approved) atau "Revisi".
  - Terima: status `ST001` Done, link hasil unit terakhir disimpan (`drive_hasil_copm`), proyek masuk Archive.
  - Revisi: status `ST005` Rejected, reset submit unit.
- Jika PIC peminta adalah admin atau tidak punya akun peminta (COPM diajukan admin/anggota kreatif): hanya 1 tahap (keputusan admin langsung final).
- Tahap 1 hanya boleh "Terima & teruskan"; Revisi dari admin langsung final.

### 5.6 Archive
- Daftar proyek Done beserta platform/publikasinya.
- Filter: divisi, PIC, status, periode.

## 6. Alur Kerja (State Machine)

Status proyek (`status_proyek`):

| Kode | Nama | Arti |
|---|---|---|
| `ST002` | Pending | Baru diajukan, menunggu keputusan admin. |
| `ST006` | Not started | Di-accept, belum dikelola unit. |
| `ST003` | In progress | Unit sedang dikerjakan / menunggu approval. |
| `ST005` | Rejected | Ditolak (request) atau diminta revisi (approve). |
| `ST001` | Done | Disetujui final, masuk arsip. |
| `ST004` | Skipped | Dilewati (legacy). |

Transisi:

```
ST002 (Pending)
  ├─ Accept  → ST006 (Not started)
  └─ Reject  → ST005 (Rejected)

ST006 (Not started)
  └─ Manage (ambil + assign unit) → ST003 (In progress)

ST003 (In progress)
  ├─ Submit unit terakhir → submisi final (status tetap ST003)
  ├─ Approve final (Terima) → ST001 (Done)
  └─ Revisi (admin/PIC) → ST005 (Rejected)  [reset submisi_unit]

ST005 (Rejected)
  └─ Anggota submit ulang dari unit 1 → ST003 (In progress) [versi baru]
```

## 7. Aturan Bisnis

1. Divisi & PIC peminta ditentukan otomatis dari akun; form tidak menampilkan pilihan.
2. PIC peminta dari akun peminta memakai divisinya sendiri; admin & anggota kreatif tercatat Divisi Kreatif (`DV005`) dengan nama akun sebagai PIC peminta (helper `internal_pic_peminta_id`, reuse jika nama sudah ada).
3. Semua role boleh mengajukan COPM.
4. Jenis konten boleh >1; subdivisi = gabungan subdivisi dari jenis yang dipilih.
5. Platform: Internal (`SM003`) atau 1+ sosmed; rencana publikasi hanya untuk publikasi.
6. Submit unit harus berurutan; hanya unit terakhir membentuk submisi final.
7. Approval 2 tahap hanya bila PIC peminta punya akun role `peminta` (`needs_pic_approval`); bila tidak, 1 tahap.
8. Admin tidak boleh memutuskan final bila tahap 2 ada; peminta tidak boleh memutuskan sebelum admin.
9. Revisi wajib menyertakan catatan (`chk_submisi_penolakan`).
10. Revisi menghapus `submisi_unit` dan menaikkan versi (`submisi.versi`).
11. COPM Pending: edit/hapus oleh pembuat atau admin.
12. Visibilitas daftar proyek sesuai role (`visibility_sql`).

## 8. Model Data

Skema: `kreatif`. Seluruh PK/FK menggunakan ID string 10 karakter kecuali `submisi.submisi_id` dan `submisi_unit.submisi_unit_id` (SERIAL).

### 8.1 Master

- **subdivisi** `(subdivisi_id PK, nama_subdivisi UNIQUE)`
- **status_proyek** `(status_id PK, nama_status UNIQUE)`
- **divisi_peminta** `(divisi_id PK, nama_divisi UNIQUE)`
- **pic_peminta** `(pic_peminta_id PK, nama_pic UNIQUE, divisi_id FK)`
- **pic_kreatif** `(pic_kreatif_id PK, nama_pic UNIQUE)`
- **jenis_content** `(jenis_content_id PK, nama_jenis UNIQUE, subdivisi_id FK, UNIQUE(jenis_content_id, subdivisi_id))`
- **unit_khusbang** `(unit_id PK, nama_unit UNIQUE, subdivisi_id FK)`
- **social_media** `(social_media_id PK, nama_social_media UNIQUE)` — `SM003` = Internal.

### 8.2 Akun & Penugasan Unit

- **users** `(user_id PK, nama, username UNIQUE, password_hash, pic_kreatif_id FK nullable, pic_peminta_id FK nullable, chk_user_pic)` — peran ditentukan dari tabel subclass biasa (PK/FK): `users_admin`, `users_peminta`, `users_anggota`.
- **users_anggota** `(user_id PK FK, unit_id FK NOT NULL)` — anggota kreatif dan unitnya (satu staff = satu unit). Tabel `user_unit` tidak dipakai lagi.

### 8.3 Proyek

- **proyek** `(project_id PK, subdivisi_id FK, nomor_proyek, tanggal_pengajuan, brief_copm, nama_proyek, status_id FK, divisi_id FK, pic_peminta_id FK, pic_kreatif_id FK nullable, drive_hasil_copm, deadline, publish_date, publish_time, jenis_content_id FK (jenis utama), keterangan, chk_nama_proyek, chk_publish_time_date, fk_proyek_jenis_subdivisi)`
- **proyek_unit** `(project_id FK, unit_id FK, PK(project_id,unit_id), work_order, pic_kreatif_id FK, uq_proyek_unit_urutan UNIQUE(project_id,work_order))`
- **proyek_jenis** `(project_id FK, jenis_content_id FK, PK(project_id,jenis_content_id))` — jenis terpilih (>1).
- **proyek_platform** `(project_id FK, social_media_id FK, PK(project_id,social_media_id))`.

### 8.4 Alur Kerja (Approval)

- **submisi** `(submisi_id SERIAL PK, project_id FK, versi, hasil_link, submitted_by FK, submitted_at, admin_id FK nullable, admin_decided_at nullable, keputusan CHECK (approved/rejected) nullable, catatan, approver_id FK nullable, decided_at nullable, UNIQUE(project_id,versi), chk_submisi_keputusan, chk_submisi_penolakan)`
- **submisi_unit** `(submisi_unit_id SERIAL PK, project_id FK, unit_id FK, work_order, hasil_link, submitted_by FK, submitted_at, UNIQUE(project_id,unit_id))`.

### 8.5 Index

`idx_proyek_status`, `idx_proyek_subdivisi`, `idx_proyek_divisi`, `idx_proyek_jenis`, `idx_proyek_pic_kreatif`, `idx_proyek_tanggal`, `idx_proyek_jenis_jenis`, `idx_users_anggota_unit`, `idx_proyek_unit_project`, `idx_proyek_unit_pic`, `idx_submisi_project`, `idx_submisi_unit_project`.

## 9. Hak Akses & Keamanan

- Password: bcrypt (`password_hash`), verifikasi `password_verify`.
- Semua output: `htmlspecialchars` (helper `e()`).
- Form mutating: POST + token CSRF (`csrf_verify`).
- Hak akses dicek server-side setiap halaman/aksi (`require_role`, `can_view_project`, `can_edit_copm`, `can_accept_copm`, `can_approve_copm`).
- Query: prepared statement; error DB hanya `error_log`.
- `config/config.php` tidak masuk repo (`.gitignore`); produksi pakai env var DB_*.

## 10. Non-Fungsional

- PHP 8.1+ (ekstensi `pdo_pgsql`), PostgreSQL 13+.
- Tanpa framework; `php -S` cukup untuk dev.
- Dockerfile: PHP 8.4 Apache + pdo_pgsql, document root `public/`, port 80.
- Sesi file-based: aman untuk 1 replika; multi-replika butuh sticky session / shared session store.
- Validasi input server-side (panjang nama proyek ≤250, deadline format, dsb).

## 11. Deployment (Dokploy)

1. Buat DB PostgreSQL di Dokploy; catat host/port/user/password/db.
2. Impor skema & seed: `psql ... -f database/schema.sql` lalu `seed.sql` (schema.sql menghapus & membuat ulang skema `kreatif`).
3. Buat Application, hubungkan GitHub, Build Type Dockerfile (path `Dockerfile`, context `.`), port container 80.
4. Env: `DB_HOST`, `DB_PORT=5432`, `DB_NAME`, `DB_USER`, `DB_PASSWORD`.
5. Domain + HTTPS (Let's Encrypt).
6. Deploy.

Catatan: ganti password akun contoh (`copm1234`) sebelum produksi; matikan external port DB setelah impor.

## 12. Konvensi ID

- `project_id`: `P` + nomor (mis. `P1`).
- `user_id`: `U` + nomor.
- `pic_peminta_id`: `PR` + nomor (internal: `PR` + user_id).
- `pic_kreatif_id`, `unit_id`, `subdivisi_id`, `divisi_id`, `status_id`, `social_media_id`, `jenis_content_id`: kode 2–4 huruf + nomor (mis. `DV005`, `ST003`, `SM003`).

## 13. Lampiran: Struktur Folder

```
config/    config.example.php, database.php
database/  schema.sql, seed.sql
includes/  auth.php, csrf.php, header.php, footer.php, copm_form.php
public/    index.php, login.php, logout.php, assets/
public/request/   index.php, create.php, show.php, edit.php, delete.php, accept.php
public/manage/    index.php, take.php
public/assign/    index.php, submit.php
public/approve/   index.php, decide.php
public/archive/   index.php
```

## 14. Akun Contoh (seed)

Semua akun password `copm1234` (bcrypt). Peran: admin (`admin` / Syakila), anggota kreatif (G1–K2), peminta (faiz, trifena, salsa, jonathan, daffa, rafa, dll). Lihat README untuk daftar lengkap.

---

_Dokumen ini mencerminkan implementasi aktual repo per 5 Des 2026, termasuk fitur approval dua tahap dan label status `ST005 = Rejected`._