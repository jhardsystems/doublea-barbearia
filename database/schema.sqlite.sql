-- DoubleA — esquema SQLite (apenas desenvolvimento local e testes). Produção: schema.mysql.sql
PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS settings (
  setting_key   TEXT NOT NULL PRIMARY KEY,
  setting_value TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS services (
  id             INTEGER PRIMARY KEY AUTOINCREMENT,
  name           TEXT NOT NULL,
  description    TEXT NOT NULL DEFAULT '',
  duration_min   INTEGER NOT NULL CHECK (duration_min BETWEEN 5 AND 480),
  price_cents    INTEGER NOT NULL CHECK (price_cents >= 0),
  price_from     INTEGER NOT NULL DEFAULT 0,
  is_featured    INTEGER NOT NULL DEFAULT 0,
  is_active      INTEGER NOT NULL DEFAULT 1,
  is_placeholder INTEGER NOT NULL DEFAULT 0,
  sort_order     INTEGER NOT NULL DEFAULT 0,
  created_at     TEXT NOT NULL,
  updated_at     TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS staff (
  id             INTEGER PRIMARY KEY AUTOINCREMENT,
  name           TEXT NOT NULL,
  role_title     TEXT NOT NULL DEFAULT '',
  bio            TEXT NOT NULL DEFAULT '',
  is_active      INTEGER NOT NULL DEFAULT 1,
  is_placeholder INTEGER NOT NULL DEFAULT 0,
  sort_order     INTEGER NOT NULL DEFAULT 0,
  created_at     TEXT NOT NULL,
  updated_at     TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS staff_services (
  staff_id   INTEGER NOT NULL REFERENCES staff(id) ON DELETE CASCADE,
  service_id INTEGER NOT NULL REFERENCES services(id) ON DELETE CASCADE,
  PRIMARY KEY (staff_id, service_id)
);

CREATE TABLE IF NOT EXISTS business_hours (
  weekday   INTEGER NOT NULL PRIMARY KEY CHECK (weekday BETWEEN 1 AND 7),
  is_open   INTEGER NOT NULL DEFAULT 0,
  opens_at  TEXT NOT NULL DEFAULT '09:00',
  closes_at TEXT NOT NULL DEFAULT '19:00'
);

CREATE TABLE IF NOT EXISTS breaks (
  id        INTEGER PRIMARY KEY AUTOINCREMENT,
  weekday   INTEGER NOT NULL,
  starts_at TEXT NOT NULL,
  ends_at   TEXT NOT NULL,
  label     TEXT NOT NULL DEFAULT ''
);
CREATE INDEX IF NOT EXISTS idx_breaks_weekday ON breaks(weekday);

CREATE TABLE IF NOT EXISTS time_off (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  staff_id   INTEGER NULL REFERENCES staff(id) ON DELETE CASCADE,
  starts_at  TEXT NOT NULL,
  ends_at    TEXT NOT NULL,
  reason     TEXT NOT NULL DEFAULT '',
  created_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_timeoff_range ON time_off(starts_at, ends_at);

CREATE TABLE IF NOT EXISTS bookings (
  id                 INTEGER PRIMARY KEY AUTOINCREMENT,
  reference          TEXT NOT NULL UNIQUE,
  staff_id           INTEGER NOT NULL REFERENCES staff(id) ON DELETE RESTRICT,
  customer_name      TEXT NOT NULL,
  customer_phone     TEXT NOT NULL,
  customer_email     TEXT NULL,
  customer_notes     TEXT NULL,
  starts_at          TEXT NOT NULL,
  ends_at            TEXT NOT NULL,
  total_duration_min INTEGER NOT NULL,
  total_price_cents  INTEGER NOT NULL,
  status             TEXT NOT NULL DEFAULT 'pending'
                     CHECK (status IN ('pending','confirmed','cancelled','completed')),
  manage_token_hash  TEXT NOT NULL,
  source             TEXT NOT NULL DEFAULT 'online',
  admin_notes        TEXT NULL,
  cancelled_at       TEXT NULL,
  cancelled_by       TEXT NULL,
  anonymized_at      TEXT NULL,
  created_at         TEXT NOT NULL,
  updated_at         TEXT NOT NULL,
  CHECK (ends_at > starts_at)
);
CREATE INDEX IF NOT EXISTS idx_bookings_staff_time ON bookings(staff_id, starts_at);
CREATE INDEX IF NOT EXISTS idx_bookings_time ON bookings(starts_at);

CREATE TABLE IF NOT EXISTS booking_services (
  id           INTEGER PRIMARY KEY AUTOINCREMENT,
  booking_id   INTEGER NOT NULL REFERENCES bookings(id) ON DELETE CASCADE,
  service_id   INTEGER NULL REFERENCES services(id) ON DELETE SET NULL,
  service_name TEXT NOT NULL,
  duration_min INTEGER NOT NULL,
  price_cents  INTEGER NOT NULL,
  position     INTEGER NOT NULL DEFAULT 0
);

CREATE TABLE IF NOT EXISTS admins (
  id            INTEGER PRIMARY KEY AUTOINCREMENT,
  email         TEXT NOT NULL UNIQUE,
  name          TEXT NOT NULL,
  password_hash TEXT NOT NULL,
  is_active     INTEGER NOT NULL DEFAULT 1,
  last_login_at TEXT NULL,
  created_at    TEXT NOT NULL,
  updated_at    TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS rate_limits (
  id         INTEGER PRIMARY KEY AUTOINCREMENT,
  bucket     TEXT NOT NULL,
  key_hash   TEXT NOT NULL,
  created_at TEXT NOT NULL
);
CREATE INDEX IF NOT EXISTS idx_rl_lookup ON rate_limits(bucket, key_hash, created_at);

CREATE TABLE IF NOT EXISTS push_subscriptions (
  id            INTEGER PRIMARY KEY AUTOINCREMENT,
  audience      TEXT NOT NULL,
  endpoint_hash TEXT NOT NULL,
  endpoint      TEXT NOT NULL,
  p256dh        TEXT NOT NULL,
  auth          TEXT NOT NULL,
  device        TEXT NOT NULL DEFAULT '',
  created_at    TEXT NOT NULL,
  updated_at    TEXT NOT NULL,
  UNIQUE (audience, endpoint_hash)
);
CREATE INDEX IF NOT EXISTS idx_push_endpoint ON push_subscriptions(endpoint_hash);

CREATE TABLE IF NOT EXISTS push_keys (
  id          INTEGER PRIMARY KEY,
  public_key  TEXT NOT NULL,
  private_key TEXT NOT NULL,
  created_at  TEXT NOT NULL
);

CREATE TABLE IF NOT EXISTS booking_reminders (
  booking_id INTEGER PRIMARY KEY REFERENCES bookings(id) ON DELETE CASCADE,
  starts_at  TEXT NOT NULL,
  sent_at    TEXT NOT NULL
);
