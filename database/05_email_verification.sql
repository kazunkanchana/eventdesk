-- 05_email_verification.sql: adds email verification to user accounts (FR-01, changed).
-- Run once, after 03_schema.sql and 04_seed.sql.

USE eventdesk;

ALTER TABLE users
  ADD COLUMN email_verified_at    DATETIME NULL,          -- empty until the person clicks the link
  ADD COLUMN verification_token   CHAR(64) NULL UNIQUE,   -- the random code in the link, emptied after use
  ADD COLUMN verification_sent_at DATETIME NULL;          -- when the link was sent, for the 24-hour limit

