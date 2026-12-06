-- =====================================================================
-- RisTI - skema database MySQL/MariaDB
-- Sesuai Kamus Data (Appendix B) SRS RisTI.
-- 9 tabel: universitas, users, reviewer, karya, kategori, jenis_karya,
--          koleksi, karya_pilihan, refresh_tokens.
-- Import lewat phpMyAdmin (tab Import).
-- File ini aman dijalankan ulang: tabel lama dihapus lalu dibuat lagi.
-- =====================================================================

CREATE DATABASE IF NOT EXISTS risti
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_unicode_ci;

USE risti;

SET FOREIGN_KEY_CHECKS = 0;
DROP TABLE IF EXISTS refresh_tokens;
DROP TABLE IF EXISTS karya_pilihan;
DROP TABLE IF EXISTS koleksi;
DROP TABLE IF EXISTS karya;
DROP TABLE IF EXISTS reviewer;
DROP TABLE IF EXISTS users;
DROP TABLE IF EXISTS jenis_karya;
DROP TABLE IF EXISTS kategori;
DROP TABLE IF EXISTS universitas;
SET FOREIGN_KEY_CHECKS = 1;

-- ---------------------------------------------------------------------
-- universitas: perguruan tinggi terdaftar dan aktif di PDDikti (BR-15)
-- ---------------------------------------------------------------------
CREATE TABLE universitas (
  id         INT          NOT NULL AUTO_INCREMENT,
  kode_pt    CHAR(6)      NOT NULL,
  nama       VARCHAR(150) NOT NULL,
  singkatan  VARCHAR(20)  NOT NULL,
  kota       VARCHAR(50)  NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_universitas_kode_pt (kode_pt),
  UNIQUE KEY uq_universitas_nama (nama)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- kategori: kategori karya, sekaligus keahlian reviewer
-- ---------------------------------------------------------------------
CREATE TABLE kategori (
  id    INT         NOT NULL AUTO_INCREMENT,
  nama  VARCHAR(50) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_kategori_nama (nama)
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- jenis_karya: Skripsi, Jurnal, Makalah
-- ---------------------------------------------------------------------
CREATE TABLE jenis_karya (
  id    INT         NOT NULL AUTO_INCREMENT,
  nama  VARCHAR(30) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_jenis_karya_nama (nama)
) ENGINE=InnoDB;


-- ---------------------------------------------------------------------
-- users: akun mahasiswa dan admin (dibedakan lewat role)
-- universitas_id dan nim boleh NULL untuk admin.
-- ---------------------------------------------------------------------
CREATE TABLE users (
  id              INT          NOT NULL AUTO_INCREMENT,
  universitas_id  INT          NULL,
  nama            VARCHAR(100) NOT NULL,
  nim             CHAR(11)     NULL,
  email           VARCHAR(100) NOT NULL,
  password_hash   VARCHAR(255) NOT NULL,
  role            ENUM('mahasiswa', 'admin') NOT NULL DEFAULT 'mahasiswa',
  PRIMARY KEY (id),
  UNIQUE KEY uq_users_email (email),
  UNIQUE KEY uq_users_nim (nim),
  KEY idx_users_universitas (universitas_id),
  CONSTRAINT fk_users_universitas
    FOREIGN KEY (universitas_id) REFERENCES universitas (id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- reviewer: dosen penilai karya beserta akun login-nya
-- kategori_id = keahlian reviewer
-- ---------------------------------------------------------------------
CREATE TABLE reviewer (
  id              INT          NOT NULL AUTO_INCREMENT,
  universitas_id  INT          NOT NULL,
  kategori_id     INT          NOT NULL,
  nama            VARCHAR(100) NOT NULL,
  nidn            CHAR(10)     NOT NULL,
  email           VARCHAR(100) NOT NULL,
  password_hash   VARCHAR(255) NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_reviewer_email (email),
  UNIQUE KEY uq_reviewer_nidn (nidn),
  KEY idx_reviewer_universitas (universitas_id),
  KEY idx_reviewer_kategori (kategori_id),
  CONSTRAINT fk_reviewer_universitas
    FOREIGN KEY (universitas_id) REFERENCES universitas (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_reviewer_kategori
    FOREIGN KEY (kategori_id) REFERENCES kategori (id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;


-- ---------------------------------------------------------------------
-- karya: karya riset yang diunggah mahasiswa
-- reviewer_id diisi server saat unggah (REQ-24).
-- RESTRICT pada reviewer, kategori, dan jenis mewujudkan BR-10.
-- ---------------------------------------------------------------------
CREATE TABLE karya (
  id                INT          NOT NULL AUTO_INCREMENT,
  user_id           INT          NOT NULL,
  reviewer_id       INT          NOT NULL,
  kategori_id       INT          NOT NULL,
  jenis_id          INT          NOT NULL,
  judul             VARCHAR(255) NOT NULL,
  abstrak           TEXT         NOT NULL,
  tahun             YEAR         NOT NULL,
  berkas            VARCHAR(255) NOT NULL,
  status            ENUM('Menunggu', 'Disetujui', 'Ditolak') NOT NULL DEFAULT 'Menunggu',
  alasan_penolakan  TEXT         NULL,
  created_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP,
  updated_at        DATETIME     NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  KEY idx_karya_user (user_id),
  KEY idx_karya_reviewer_status (reviewer_id, status),
  KEY idx_karya_status_created (status, created_at),
  KEY idx_karya_kategori (kategori_id),
  KEY idx_karya_jenis (jenis_id),
  CONSTRAINT fk_karya_user
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_karya_reviewer
    FOREIGN KEY (reviewer_id) REFERENCES reviewer (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_karya_kategori
    FOREIGN KEY (kategori_id) REFERENCES kategori (id)
    ON UPDATE CASCADE ON DELETE RESTRICT,
  CONSTRAINT fk_karya_jenis
    FOREIGN KEY (jenis_id) REFERENCES jenis_karya (id)
    ON UPDATE CASCADE ON DELETE RESTRICT
) ENGINE=InnoDB;


-- ---------------------------------------------------------------------
-- koleksi: karya yang disimpan mahasiswa + catatan pribadi
-- UNIQUE(user_id, karya_id) = BR-05; ikut terhapus bersama karya (BR-06)
-- ---------------------------------------------------------------------
CREATE TABLE koleksi (
  id          INT      NOT NULL AUTO_INCREMENT,
  user_id     INT      NOT NULL,
  karya_id    INT      NOT NULL,
  catatan     TEXT     NULL,
  created_at  DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  PRIMARY KEY (id),
  UNIQUE KEY uq_koleksi_user_karya (user_id, karya_id),
  KEY idx_koleksi_karya (karya_id),
  CONSTRAINT fk_koleksi_user
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON UPDATE CASCADE ON DELETE CASCADE,
  CONSTRAINT fk_koleksi_karya
    FOREIGN KEY (karya_id) REFERENCES karya (id)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- karya_pilihan: banner di Beranda, satu karya satu banner (BR-08)
-- warna = salah satu dari 5 warna tetap, format #RRGGBB
-- ---------------------------------------------------------------------
CREATE TABLE karya_pilihan (
  id        INT         NOT NULL AUTO_INCREMENT,
  karya_id  INT         NOT NULL,
  label     VARCHAR(50) NOT NULL,
  warna     VARCHAR(7)  NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_karya_pilihan_karya (karya_id),
  CONSTRAINT fk_karya_pilihan_karya
    FOREIGN KEY (karya_id) REFERENCES karya (id)
    ON UPDATE CASCADE ON DELETE CASCADE
) ENGINE=InnoDB;

-- ---------------------------------------------------------------------
-- refresh_tokens: tabel teknis JWT, hanya dipakai backend
-- Tepat satu dari user_id / reviewer_id terisi.
-- token_hash = SHA-256 dari refresh token (token asli tidak disimpan).
-- Tanpa ON UPDATE CASCADE: MariaDB tidak mengizinkan CHECK pada kolom
-- yang ikut di-cascade saat update, dan id memang tidak pernah berubah.
-- ---------------------------------------------------------------------
CREATE TABLE refresh_tokens (
  id           INT          NOT NULL AUTO_INCREMENT,
  user_id      INT          NULL,
  reviewer_id  INT          NULL,
  token_hash   VARCHAR(255) NOT NULL,
  expires_at   DATETIME     NOT NULL,
  PRIMARY KEY (id),
  UNIQUE KEY uq_refresh_tokens_hash (token_hash),
  KEY idx_refresh_tokens_user (user_id),
  KEY idx_refresh_tokens_reviewer (reviewer_id),
  CONSTRAINT fk_refresh_tokens_user
    FOREIGN KEY (user_id) REFERENCES users (id)
    ON DELETE CASCADE,
  CONSTRAINT fk_refresh_tokens_reviewer
    FOREIGN KEY (reviewer_id) REFERENCES reviewer (id)
    ON DELETE CASCADE,
  CONSTRAINT ck_refresh_tokens_pemilik
    CHECK ((user_id IS NULL) <> (reviewer_id IS NULL))
) ENGINE=InnoDB;