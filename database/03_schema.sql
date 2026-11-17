-- 03_schema.sql
-- Creates the seven EventDesk tables from the relational schema (design report, Section 3.3).
-- Run as root in Workbench. The tables use the database's utf8mb4 character set.

USE eventdesk;

-- DEVELOPMENT ONLY: drop old tables so this script can be rerun after a change.
-- Children are dropped before parents, or the foreign keys would block the drop.
DROP TABLE IF EXISTS email_log;
DROP TABLE IF EXISTS certificates;
DROP TABLE IF EXISTS attendance;
DROP TABLE IF EXISTS registrations;
DROP TABLE IF EXISTS sessions;
DROP TABLE IF EXISTS events;
DROP TABLE IF EXISTS users;

-- One row per account. Both roles live in the same table.
CREATE TABLE users (
  user_id       INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,  -- MySQL gives each new row the next number
  full_name     VARCHAR(100) NOT NULL,
  email         VARCHAR(255) NOT NULL UNIQUE,             -- one account per email address
  password_hash VARCHAR(255) NOT NULL,                    -- never the real password
  role          ENUM('organiser', 'participant') NOT NULL,
  created_at    DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- An event belongs to the organiser who created it.
CREATE TABLE events (
  event_id              INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  organiser_id          INT UNSIGNED NOT NULL,
  title                 VARCHAR(150) NOT NULL,
  description           TEXT,
  venue                 VARCHAR(150) NOT NULL,
  capacity              INT UNSIGNED NOT NULL,
  registration_deadline DATETIME NOT NULL,
  min_attendance_pct    TINYINT UNSIGNED NOT NULL,        -- whole numbers 0 to 255; the CHECK narrows it
  status                ENUM('draft', 'published', 'completed') NOT NULL DEFAULT 'draft',
  created_at            DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_events_organiser FOREIGN KEY (organiser_id) REFERENCES users (user_id),
  CONSTRAINT chk_events_capacity CHECK (capacity > 0),
  CONSTRAINT chk_events_attendance CHECK (min_attendance_pct BETWEEN 1 AND 100)
);

-- A session cannot exist without its event, so deleting an event deletes its sessions.
CREATE TABLE sessions (
  session_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  event_id   INT UNSIGNED NOT NULL,
  title      VARCHAR(150) NOT NULL,
  start_time DATETIME NOT NULL,
  end_time   DATETIME NOT NULL,
  CONSTRAINT fk_sessions_event FOREIGN KEY (event_id) REFERENCES events (event_id) ON DELETE CASCADE,
  CONSTRAINT chk_sessions_times CHECK (end_time > start_time)
);

-- One participant registered for one event. No cascade here, so an event
-- that has registrations cannot be deleted by accident.
CREATE TABLE registrations (
  registration_id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  event_id        INT UNSIGNED NOT NULL,
  user_id         INT UNSIGNED NOT NULL,
  qr_token        CHAR(64) NOT NULL UNIQUE,               -- random token, 64 hex characters
  status          ENUM('registered', 'cancelled') NOT NULL DEFAULT 'registered',
  registered_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  cancelled_at    DATETIME NULL,                          -- empty until cancelled
  CONSTRAINT fk_registrations_event FOREIGN KEY (event_id) REFERENCES events (event_id),
  CONSTRAINT fk_registrations_user  FOREIGN KEY (user_id)  REFERENCES users (user_id),
  CONSTRAINT uq_registrations_event_user UNIQUE (event_id, user_id)  -- one registration per person per event
);

-- One row each time a registration is checked in at a session.
CREATE TABLE attendance (
  attendance_id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  registration_id INT UNSIGNED NOT NULL,
  session_id      INT UNSIGNED NOT NULL,
  method          ENUM('qr', 'manual') NOT NULL,
  checked_in_at   DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_attendance_registration FOREIGN KEY (registration_id) REFERENCES registrations (registration_id),
  CONSTRAINT fk_attendance_session      FOREIGN KEY (session_id)      REFERENCES sessions (session_id),
  CONSTRAINT uq_attendance_once UNIQUE (registration_id, session_id)  -- checked in only once per session
);

-- At most one certificate per registration (UNIQUE on the foreign key).
CREATE TABLE certificates (
  certificate_id    INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  registration_id   INT UNSIGNED NOT NULL UNIQUE,
  verification_code VARCHAR(20) NOT NULL UNIQUE,
  attendance_pct    DECIMAL(5,2) NOT NULL,                -- the figure on the day it was issued, e.g. 83.33
  issued_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_certificates_registration FOREIGN KEY (registration_id) REFERENCES registrations (registration_id)
);

-- A record of every email sent, so the reminder script never sends twice.
CREATE TABLE email_log (
  email_id        INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id         INT UNSIGNED NOT NULL,
  registration_id INT UNSIGNED NULL,                      -- some emails are not about a registration
  email_type      VARCHAR(30) NOT NULL,                   -- e.g. 'confirmation', 'reminder'
  status          ENUM('sent', 'failed') NOT NULL,
  sent_at         DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_email_log_user         FOREIGN KEY (user_id)         REFERENCES users (user_id),
  CONSTRAINT fk_email_log_registration FOREIGN KEY (registration_id) REFERENCES registrations (registration_id)
);