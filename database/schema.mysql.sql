-- DoubleA — esquema MySQL 8 / MariaDB 10.4+ (InnoDB, utf8mb4)
-- Todas as datas/horas DATETIME estão em UTC. A conversão para Europe/Lisbon é feita na aplicação.
-- Horários de funcionamento (CHAR(5) "HH:MM") estão na hora local de Portugal.

SET NAMES utf8mb4;

CREATE TABLE IF NOT EXISTS settings (
  setting_key   VARCHAR(64) NOT NULL PRIMARY KEY,
  setting_value TEXT        NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS services (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name           VARCHAR(120) NOT NULL,
  description    VARCHAR(400) NOT NULL DEFAULT '',
  duration_min   SMALLINT UNSIGNED NOT NULL,
  price_cents    INT UNSIGNED NOT NULL,
  price_from     TINYINT(1) NOT NULL DEFAULT 0,
  is_featured    TINYINT(1) NOT NULL DEFAULT 0,
  is_active      TINYINT(1) NOT NULL DEFAULT 1,
  is_placeholder TINYINT(1) NOT NULL DEFAULT 0,
  sort_order     INT NOT NULL DEFAULT 0,
  created_at     DATETIME NOT NULL,
  updated_at     DATETIME NOT NULL,
  CONSTRAINT chk_services_duration CHECK (duration_min BETWEEN 5 AND 480)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staff (
  id             INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name           VARCHAR(80)  NOT NULL,
  role_title     VARCHAR(80)  NOT NULL DEFAULT '',
  bio            VARCHAR(400) NOT NULL DEFAULT '',
  is_active      TINYINT(1) NOT NULL DEFAULT 1,
  is_placeholder TINYINT(1) NOT NULL DEFAULT 0,
  sort_order     INT NOT NULL DEFAULT 0,
  created_at     DATETIME NOT NULL,
  updated_at     DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS staff_services (
  staff_id   INT UNSIGNED NOT NULL,
  service_id INT UNSIGNED NOT NULL,
  PRIMARY KEY (staff_id, service_id),
  CONSTRAINT fk_ss_staff   FOREIGN KEY (staff_id)   REFERENCES staff(id)    ON DELETE CASCADE,
  CONSTRAINT fk_ss_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- weekday: 1 = segunda ... 7 = domingo (ISO-8601)
CREATE TABLE IF NOT EXISTS business_hours (
  weekday   TINYINT UNSIGNED NOT NULL PRIMARY KEY,
  is_open   TINYINT(1) NOT NULL DEFAULT 0,
  opens_at  CHAR(5) NOT NULL DEFAULT '09:00',
  closes_at CHAR(5) NOT NULL DEFAULT '19:00',
  CONSTRAINT chk_bh_weekday CHECK (weekday BETWEEN 1 AND 7)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS breaks (
  id        INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  weekday   TINYINT UNSIGNED NOT NULL,
  starts_at CHAR(5) NOT NULL,
  ends_at   CHAR(5) NOT NULL,
  label     VARCHAR(80) NOT NULL DEFAULT '',
  INDEX idx_breaks_weekday (weekday)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- staff_id NULL = indisponibilidade de toda a barbearia (feriado, férias, formação...)
CREATE TABLE IF NOT EXISTS time_off (
  id         INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  staff_id   INT UNSIGNED NULL,
  starts_at  DATETIME NOT NULL,
  ends_at    DATETIME NOT NULL,
  reason     VARCHAR(160) NOT NULL DEFAULT '',
  created_at DATETIME NOT NULL,
  INDEX idx_timeoff_range (starts_at, ends_at),
  CONSTRAINT fk_timeoff_staff FOREIGN KEY (staff_id) REFERENCES staff(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS bookings (
  id                 INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  reference          CHAR(6) NOT NULL,
  staff_id           INT UNSIGNED NOT NULL,
  customer_name      VARCHAR(80)  NOT NULL,
  customer_phone     VARCHAR(20)  NOT NULL,
  customer_email     VARCHAR(160) NULL,
  customer_notes     VARCHAR(500) NULL,
  starts_at          DATETIME NOT NULL,
  ends_at            DATETIME NOT NULL,
  total_duration_min SMALLINT UNSIGNED NOT NULL,
  total_price_cents  INT UNSIGNED NOT NULL,
  status             VARCHAR(12) NOT NULL DEFAULT 'pending',
  manage_token_hash  CHAR(64) NOT NULL,
  source             VARCHAR(10) NOT NULL DEFAULT 'online',
  admin_notes        VARCHAR(500) NULL,
  cancelled_at       DATETIME NULL,
  cancelled_by       VARCHAR(10) NULL,
  anonymized_at      DATETIME NULL,
  created_at         DATETIME NOT NULL,
  updated_at         DATETIME NOT NULL,
  UNIQUE KEY uq_bookings_reference (reference),
  INDEX idx_bookings_staff_time (staff_id, starts_at),
  INDEX idx_bookings_time (starts_at),
  CONSTRAINT chk_bookings_status CHECK (status IN ('pending','confirmed','cancelled','completed')),
  CONSTRAINT chk_bookings_range CHECK (ends_at > starts_at),
  CONSTRAINT fk_bookings_staff FOREIGN KEY (staff_id) REFERENCES staff(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS booking_services (
  id           INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  booking_id   INT UNSIGNED NOT NULL,
  service_id   INT UNSIGNED NULL,
  service_name VARCHAR(120) NOT NULL,
  duration_min SMALLINT UNSIGNED NOT NULL,
  price_cents  INT UNSIGNED NOT NULL,
  position     TINYINT UNSIGNED NOT NULL DEFAULT 0,
  CONSTRAINT fk_bs_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE,
  CONSTRAINT fk_bs_service FOREIGN KEY (service_id) REFERENCES services(id) ON DELETE SET NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS admins (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  email         VARCHAR(160) NOT NULL,
  name          VARCHAR(80)  NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  is_active     TINYINT(1) NOT NULL DEFAULT 1,
  last_login_at DATETIME NULL,
  created_at    DATETIME NOT NULL,
  updated_at    DATETIME NOT NULL,
  UNIQUE KEY uq_admins_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Avisos no telemóvel (Web Push). audience: "a:ID" (painel) ou "c:HMAC" (cliente: telemóvel + primeiro nome).
CREATE TABLE IF NOT EXISTS push_subscriptions (
  id            INT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  audience      VARCHAR(70) NOT NULL,
  endpoint_hash CHAR(64) NOT NULL,
  endpoint      VARCHAR(1000) NOT NULL,
  p256dh        VARCHAR(100) NOT NULL,
  auth          VARCHAR(40) NOT NULL,
  device        VARCHAR(40) NOT NULL DEFAULT '',
  created_at    DATETIME NOT NULL,
  updated_at    DATETIME NOT NULL,
  UNIQUE KEY uq_push_audience_endpoint (audience, endpoint_hash),
  INDEX idx_push_endpoint (endpoint_hash)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Chaves do site para assinar os avisos (criadas automaticamente; se mudarem, todos os aparelhos têm de voltar a ligar)
CREATE TABLE IF NOT EXISTS push_keys (
  id          TINYINT UNSIGNED NOT NULL PRIMARY KEY,
  public_key  VARCHAR(100) NOT NULL,
  private_key VARCHAR(60) NOT NULL,
  created_at  DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Registos para limitar tentativas abusivas (login, marcações). key_hash = HMAC do IP/email.
CREATE TABLE IF NOT EXISTS rate_limits (
  id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
  bucket     VARCHAR(32) NOT NULL,
  key_hash   CHAR(64) NOT NULL,
  created_at DATETIME NOT NULL,
  INDEX idx_rl_lookup (bucket, key_hash, created_at),
  INDEX idx_rl_created (created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Lembretes já enviados ao cliente. Um por marcação e horário: se a hora mudar, volta a ser lembrada.
CREATE TABLE IF NOT EXISTS booking_reminders (
  booking_id INT UNSIGNED NOT NULL PRIMARY KEY,
  starts_at  DATETIME NOT NULL,
  sent_at    DATETIME NOT NULL,
  CONSTRAINT fk_br_booking FOREIGN KEY (booking_id) REFERENCES bookings(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
