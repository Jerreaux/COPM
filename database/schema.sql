-- Web COPM Divisi Kreatif — skema database (PRD v4)
-- Basis: skrip Fase 3 (kreatif_project_tracker), skema `kreatif`.
-- Jalankan pada database kosong: psql -f database/schema.sql

SET client_min_messages TO WARNING;

DROP SCHEMA IF EXISTS kreatif CASCADE;
CREATE SCHEMA kreatif;
SET search_path TO kreatif;

-- ---------------------------------------------------------------- master
CREATE TABLE subdivisi (
    subdivisi_id   VARCHAR(10) PRIMARY KEY,
    nama_subdivisi VARCHAR(100) NOT NULL UNIQUE
);

CREATE TABLE status_proyek (
    status_id   VARCHAR(10) PRIMARY KEY,
    nama_status VARCHAR(50) NOT NULL UNIQUE
);

CREATE TABLE divisi_peminta (
    divisi_id   VARCHAR(10) PRIMARY KEY,
    nama_divisi VARCHAR(100) NOT NULL UNIQUE
);

CREATE TABLE pic_peminta (
    pic_peminta_id VARCHAR(10) PRIMARY KEY,
    nama_pic       VARCHAR(100) NOT NULL UNIQUE,
    divisi_id      VARCHAR(10) NOT NULL REFERENCES divisi_peminta(divisi_id)
);

CREATE TABLE pic_kreatif (
    pic_kreatif_id VARCHAR(10) PRIMARY KEY,
    nama_pic       VARCHAR(100) NOT NULL UNIQUE
);

CREATE TABLE jenis_content (
    jenis_content_id VARCHAR(10) PRIMARY KEY,
    nama_jenis       VARCHAR(100) NOT NULL UNIQUE,
    subdivisi_id     VARCHAR(10) NOT NULL REFERENCES subdivisi(subdivisi_id),
    UNIQUE (jenis_content_id, subdivisi_id)
);

CREATE TABLE unit_khusbang (
    unit_id      VARCHAR(10) PRIMARY KEY,
    nama_unit    VARCHAR(100) NOT NULL UNIQUE,
    subdivisi_id VARCHAR(10) NOT NULL REFERENCES subdivisi(subdivisi_id)
);

CREATE TABLE social_media (
    social_media_id   VARCHAR(10) PRIMARY KEY,
    nama_social_media VARCHAR(100) NOT NULL UNIQUE
);

-- ---------------------------------------------------------------- akun
CREATE TABLE users (
    user_id         VARCHAR(10) PRIMARY KEY,
    nama            VARCHAR(100) NOT NULL,
    username        VARCHAR(50)  NOT NULL UNIQUE,
    password_hash   VARCHAR(255) NOT NULL,
    pic_kreatif_id  VARCHAR(10) REFERENCES pic_kreatif(pic_kreatif_id),
    pic_peminta_id  VARCHAR(10) REFERENCES pic_peminta(pic_peminta_id),
    CONSTRAINT chk_user_pic CHECK (
        (pic_kreatif_id IS NULL AND pic_peminta_id IS NULL)
     OR (pic_kreatif_id IS NOT NULL AND pic_peminta_id IS NULL)
     OR (pic_peminta_id IS NOT NULL AND pic_kreatif_id IS NULL)
    )
);

-- Subclass akun berdasarkan peran (inheritance). Peran ditentukan dari
-- keanggotaan tabel subclass, bukan kolom role.
CREATE TABLE users_admin () INHERITS (users);
ALTER TABLE users_admin ADD CONSTRAINT users_admin_pkey PRIMARY KEY (user_id);

CREATE TABLE users_peminta () INHERITS (users);
ALTER TABLE users_peminta ADD CONSTRAINT users_peminta_pkey PRIMARY KEY (user_id);

CREATE TABLE users_anggota () INHERITS (users);
ALTER TABLE users_anggota ADD CONSTRAINT users_anggota_pkey PRIMARY KEY (user_id);

-- Subclass akun berdasarkan peran (inheritance). Tidak menambah kolom baru;
-- peran ditentukan dari keanggotaan tabel subclass.
CREATE TABLE users_admin () INHERITS (users);
ALTER TABLE users_admin ADD CONSTRAINT users_admin_pkey PRIMARY KEY (user_id);

CREATE TABLE users_peminta () INHERITS (users);
ALTER TABLE users_peminta ADD CONSTRAINT users_peminta_pkey PRIMARY KEY (user_id);

CREATE TABLE users_anggota () INHERITS (users);
ALTER TABLE users_anggota ADD CONSTRAINT users_anggota_pkey PRIMARY KEY (user_id);

-- ---------------------------------------------------------------- proyek
-- Anggota kreatif yang tergabung pada tiap unit khusbang. Satu anggota
-- boleh berada di lebih dari satu unit; PIC pada proyek_unit hanya boleh
-- dipilih dari anggota unit tersebut.
CREATE TABLE user_unit (
    user_id VARCHAR(10) NOT NULL REFERENCES users(user_id) ON DELETE CASCADE,
    unit_id VARCHAR(10) NOT NULL REFERENCES unit_khusbang(unit_id),
    PRIMARY KEY (user_id, unit_id)
);

-- ---------------------------------------------------------------- proyek
CREATE TABLE proyek (
    project_id        VARCHAR(10) PRIMARY KEY,
    subdivisi_id      VARCHAR(10) NOT NULL REFERENCES subdivisi(subdivisi_id),
    nomor_project     VARCHAR(20) NOT NULL,
    tanggal_pengajuan DATE NOT NULL DEFAULT CURRENT_DATE,
    pdf_copm          VARCHAR(250),
    nama_proyek       VARCHAR(250) NOT NULL,
    status_id         VARCHAR(10) NOT NULL DEFAULT 'ST002' REFERENCES status_proyek(status_id),
    divisi_id         VARCHAR(10) NOT NULL REFERENCES divisi_peminta(divisi_id),
    pic_peminta_id    VARCHAR(10) NOT NULL REFERENCES pic_peminta(pic_peminta_id),
    pic_kreatif_id    VARCHAR(10) REFERENCES pic_kreatif(pic_kreatif_id),
    drive_hasil_copm  VARCHAR(250),
    deadline          DATE,
    publish_date      DATE,
    publish_time      TIME,
    jenis_content_id  VARCHAR(10) NOT NULL,
    keterangan        TEXT,
    created_by        VARCHAR(10) REFERENCES users(user_id),
    CONSTRAINT chk_nama_proyek CHECK (LENGTH(TRIM(nama_proyek)) > 0),
    CONSTRAINT chk_publish_time_date CHECK (publish_time IS NULL OR publish_date IS NOT NULL),
    CONSTRAINT fk_proyek_jenis_subdivisi
        FOREIGN KEY (jenis_content_id, subdivisi_id)
        REFERENCES jenis_content (jenis_content_id, subdivisi_id)
);

CREATE TABLE proyek_unit (
    project_id     VARCHAR(10) NOT NULL REFERENCES proyek(project_id) ON DELETE CASCADE,
    unit_id        VARCHAR(10) NOT NULL REFERENCES unit_khusbang(unit_id),
    work_order     INT NOT NULL CHECK (work_order > 0),
    pic_kreatif_id VARCHAR(10) NOT NULL REFERENCES pic_kreatif(pic_kreatif_id),
    PRIMARY KEY (project_id, unit_id),
    CONSTRAINT uq_proyek_unit_urutan UNIQUE (project_id, work_order)
        DEFERRABLE INITIALLY DEFERRED
);

-- Jenis konten yang dipilih pada satu COPM (boleh lebih dari satu).
-- proyek.jenis_content_id tetap menyimpan jenis utama (pilihan pertama)
-- agar daftar/laporan lama tetap kompatibel.
CREATE TABLE proyek_jenis (
    project_id       VARCHAR(10) NOT NULL REFERENCES proyek(project_id) ON DELETE CASCADE,
    jenis_content_id VARCHAR(10) NOT NULL REFERENCES jenis_content(jenis_content_id),
    PRIMARY KEY (project_id, jenis_content_id)
);

CREATE TABLE proyek_platform (
    project_id      VARCHAR(10) NOT NULL REFERENCES proyek(project_id) ON DELETE CASCADE,
    social_media_id VARCHAR(10) NOT NULL REFERENCES social_media(social_media_id),
    PRIMARY KEY (project_id, social_media_id)
);

-- ---------------------------------------------------------------- alur kerja
CREATE TABLE submisi (
    submisi_id   SERIAL PRIMARY KEY,
    project_id   VARCHAR(10) NOT NULL REFERENCES proyek(project_id) ON DELETE CASCADE,
    versi        INT NOT NULL DEFAULT 1,
    drive_link   VARCHAR(250) NOT NULL,
    submitted_by VARCHAR(10) NOT NULL REFERENCES users(user_id),
    submitted_at TIMESTAMP NOT NULL DEFAULT NOW(),
    -- Tahap 1 approval oleh admin; keputusan akhir tetap di kolom keputusan.
    admin_id         VARCHAR(10) REFERENCES users(user_id),
    admin_decided_at TIMESTAMP,
    keputusan    VARCHAR(10) CHECK (keputusan IN ('approved', 'rejected')),
    catatan      TEXT,
    approver_id  VARCHAR(10) REFERENCES users(user_id),
    decided_at   TIMESTAMP,
    UNIQUE (project_id, versi),
    CONSTRAINT chk_submisi_keputusan CHECK (
        (keputusan IS NULL AND approver_id IS NULL AND decided_at IS NULL)
     OR (keputusan IS NOT NULL AND approver_id IS NOT NULL AND decided_at IS NOT NULL)
    ),
    CONSTRAINT chk_submisi_penolakan CHECK (keputusan IS DISTINCT FROM 'rejected' OR LENGTH(TRIM(COALESCE(catatan, ''))) > 0)
);

-- Hasil submit tiap unit. Unit boleh submit berurutan: unit urutan 1 dulu,
-- hasilnya terlihat oleh unit berikutnya, dan hanya submit unit terakhir yang
-- membuat baris `submisi` (masuk ke Approve).
CREATE TABLE submisi_unit (
    submisi_unit_id SERIAL PRIMARY KEY,
    project_id      VARCHAR(10) NOT NULL REFERENCES proyek(project_id) ON DELETE CASCADE,
    unit_id         VARCHAR(10) NOT NULL REFERENCES unit_khusbang(unit_id),
    work_order      INT NOT NULL CHECK (work_order > 0),
    drive_link      VARCHAR(250) NOT NULL,
    submitted_by    VARCHAR(10) NOT NULL REFERENCES users(user_id),
    submitted_at    TIMESTAMP NOT NULL DEFAULT NOW(),
    UNIQUE (project_id, unit_id)
);

-- ---------------------------------------------------------------- index
CREATE INDEX idx_proyek_status       ON proyek(status_id);
CREATE INDEX idx_proyek_subdivisi    ON proyek(subdivisi_id);
CREATE INDEX idx_proyek_divisi       ON proyek(divisi_id);
CREATE INDEX idx_proyek_jenis        ON proyek(jenis_content_id);
CREATE INDEX idx_proyek_created_by   ON proyek(created_by);
CREATE INDEX idx_proyek_pic_kreatif  ON proyek(pic_kreatif_id);
CREATE INDEX idx_proyek_tanggal      ON proyek(tanggal_pengajuan);
CREATE INDEX idx_proyek_jenis_jenis   ON proyek_jenis(jenis_content_id);
CREATE INDEX idx_user_unit_unit       ON user_unit(unit_id);
CREATE INDEX idx_proyek_unit_project ON proyek_unit(project_id);
CREATE INDEX idx_proyek_unit_pic     ON proyek_unit(pic_kreatif_id);
CREATE INDEX idx_submisi_project     ON submisi(project_id);
CREATE INDEX idx_submisi_unit_project ON submisi_unit(project_id);
