-- Web COPM Divisi Kreatif — skema database
-- Fase 3 (kreatif_project_tracker) + perubahan PRD v2 bagian 5.5.
-- Jalankan pada database kosong: psql -f database/schema.sql

SET client_min_messages TO WARNING;

DROP SCHEMA IF EXISTS kreatif CASCADE;
CREATE SCHEMA kreatif;
SET search_path TO kreatif;

-- ---------------------------------------------------------------- master
CREATE TABLE subdivisi (
    subdivisi_id   VARCHAR(10) PRIMARY KEY,
    nama_subdivisi VARCHAR(100) NOT NULL
);

CREATE TABLE status_proyek (
    status_id   VARCHAR(10) PRIMARY KEY,
    nama_status VARCHAR(50) NOT NULL
);

CREATE TABLE divisi_peminta (
    divisi_id   VARCHAR(10) PRIMARY KEY,
    nama_divisi VARCHAR(100) NOT NULL
);

CREATE TABLE pic_peminta (
    pic_peminta_id VARCHAR(10) PRIMARY KEY,
    nama_pic       VARCHAR(100) NOT NULL,
    divisi_id      VARCHAR(10) REFERENCES divisi_peminta(divisi_id)
);

CREATE TABLE pic_kreatif (
    pic_kreatif_id VARCHAR(10) PRIMARY KEY,
    nama_pic       VARCHAR(100) NOT NULL
);

CREATE TABLE jenis_content (
    jenis_content_id VARCHAR(10) PRIMARY KEY,
    nama_jenis       VARCHAR(100) NOT NULL
);

CREATE TABLE unit_khusbang (
    unit_id      VARCHAR(10) PRIMARY KEY,
    nama_unit    VARCHAR(100) NOT NULL,
    subdivisi_id VARCHAR(10) NOT NULL REFERENCES subdivisi(subdivisi_id)
);

CREATE TABLE social_media (
    social_media_id   VARCHAR(10) PRIMARY KEY,
    nama_social_media VARCHAR(100) NOT NULL
);

-- ---------------------------------------------------------------- akun
CREATE TABLE users (
    user_id        VARCHAR(10) PRIMARY KEY,
    nama           VARCHAR(100) NOT NULL,
    username       VARCHAR(50)  NOT NULL UNIQUE,
    password_hash  VARCHAR(255) NOT NULL,
    role           VARCHAR(20)  NOT NULL
        CHECK (role IN ('anggota', 'ketua_subdiv', 'ketua_kreatif', 'divisi_peminta', 'wakorum', 'korum')),
    divisi_id      VARCHAR(10) REFERENCES divisi_peminta(divisi_id),
    subdivisi_id   VARCHAR(10) REFERENCES subdivisi(subdivisi_id),
    unit_id        VARCHAR(10) REFERENCES unit_khusbang(unit_id),
    pic_kreatif_id VARCHAR(10) REFERENCES pic_kreatif(pic_kreatif_id)
);

-- ---------------------------------------------------------------- proyek
CREATE TABLE proyek (
    project_id        VARCHAR(10) PRIMARY KEY,
    subdivisi_id      VARCHAR(10) REFERENCES subdivisi(subdivisi_id),
    nomor_project     VARCHAR(20) NOT NULL UNIQUE,
    tanggal_pengajuan DATE NOT NULL DEFAULT CURRENT_DATE,
    pdf_copm          VARCHAR(250),
    nama_proyek       VARCHAR(200) NOT NULL,
    status_id         VARCHAR(10) NOT NULL REFERENCES status_proyek(status_id),
    divisi_id         VARCHAR(10) NOT NULL REFERENCES divisi_peminta(divisi_id),
    pic_peminta_id    VARCHAR(10) NOT NULL REFERENCES pic_peminta(pic_peminta_id),
    pic_kreatif_id    VARCHAR(10) REFERENCES pic_kreatif(pic_kreatif_id),
    drive_hasil_copm  VARCHAR(250),
    deadline          DATE,
    publish_date      DATE,
    publish_time      TIME,
    jenis_content_id  VARCHAR(10) REFERENCES jenis_content(jenis_content_id),
    keterangan        TEXT,
    created_by        VARCHAR(10) REFERENCES users(user_id),
    CONSTRAINT chk_deadline_pengajuan
        CHECK (deadline IS NULL OR tanggal_pengajuan IS NULL OR deadline >= tanggal_pengajuan)
);

CREATE TABLE proyek_unit (
    project_id     VARCHAR(10) NOT NULL REFERENCES proyek(project_id) ON DELETE CASCADE,
    unit_id        VARCHAR(10) NOT NULL REFERENCES unit_khusbang(unit_id),
    work_order     INT,
    pic_kreatif_id VARCHAR(10) REFERENCES pic_kreatif(pic_kreatif_id),
    PRIMARY KEY (project_id, unit_id)
);

CREATE TABLE proyek_platform (
    project_id       VARCHAR(10) NOT NULL REFERENCES proyek(project_id) ON DELETE CASCADE,
    social_media_id  VARCHAR(10) NOT NULL REFERENCES social_media(social_media_id),
    tanggal_publikasi DATE,
    waktu_publikasi   TIME,
    link_publikasi    VARCHAR(250),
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
    UNIQUE (project_id, versi)
);

CREATE TABLE approval (
    approval_id SERIAL PRIMARY KEY,
    submisi_id  INT NOT NULL REFERENCES submisi(submisi_id) ON DELETE CASCADE,
    step        SMALLINT NOT NULL CHECK (step BETWEEN 1 AND 5),
    approver_id VARCHAR(10) NOT NULL REFERENCES users(user_id),
    decision    VARCHAR(10) NOT NULL CHECK (decision IN ('approved', 'rejected')),
    note        TEXT,
    decided_at  TIMESTAMP NOT NULL DEFAULT NOW(),
    UNIQUE (submisi_id, step)
);

-- ---------------------------------------------------------------- index
CREATE INDEX idx_proyek_status      ON proyek(status_id);
CREATE INDEX idx_proyek_subdivisi   ON proyek(subdivisi_id);
CREATE INDEX idx_proyek_divisi      ON proyek(divisi_id);
CREATE INDEX idx_proyek_pic_kreatif ON proyek(pic_kreatif_id);
CREATE INDEX idx_proyek_tanggal     ON proyek(tanggal_pengajuan);
CREATE INDEX idx_proyek_unit_project ON proyek_unit(project_id);
CREATE INDEX idx_proyek_unit_pic    ON proyek_unit(pic_kreatif_id);
CREATE INDEX idx_submisi_project    ON submisi(project_id);
CREATE INDEX idx_approval_submisi   ON approval(submisi_id);
