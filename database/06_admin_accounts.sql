-- 06_admin_accounts.sql: admin role, organiser and event approval, password reset (FR-25 to FR-28).
-- Run once as root in Workbench, after 05_email_verification.sql. It keeps all existing data.

USE eventdesk;

-- 1. Accounts
--    role gets a third value, admin. Nobody can choose it on the sign-up page.
--    account_status says whether the account may be used:
--      active    = normal
--      pending   = a new organiser who is waiting for the admin
--      rejected  = the admin said no to a new organiser
--      suspended = the admin has switched the account off
--    Accounts that already exist become active, because that is the DEFAULT.
ALTER TABLE users
  MODIFY COLUMN role ENUM('organiser', 'participant', 'admin') NOT NULL,
  ADD COLUMN account_status      ENUM('active', 'pending', 'rejected', 'suspended') NOT NULL DEFAULT 'active',
  ADD COLUMN password_version    INT UNSIGNED NOT NULL DEFAULT 1,  -- goes up by 1 each time the password changes
  ADD COLUMN reset_token_hash    CHAR(64) NULL UNIQUE,   -- sha256 of the code in the reset link, never the code itself
  ADD COLUMN reset_sent_at       DATETIME NULL;          -- when the reset link was sent, for the 1-hour limit

-- 2. Events
--    pending = the organiser has submitted the event and the admin has not decided yet.
ALTER TABLE events
  MODIFY COLUMN status ENUM('draft', 'pending', 'published', 'completed') NOT NULL DEFAULT 'draft',
  ADD COLUMN review_note VARCHAR(500) NULL,              -- the admin's reason when an event is sent back
  ADD COLUMN reviewed_by INT UNSIGNED NULL,              -- which admin decided
  ADD COLUMN reviewed_at DATETIME NULL,                  -- and when
  ADD CONSTRAINT fk_events_reviewer FOREIGN KEY (reviewed_by) REFERENCES users (user_id);

-- 3. The two sample users from 04_seed.sql never clicked a confirmation link, so on a fresh
--    install they could not log in. Mark them as confirmed.
UPDATE users
SET email_verified_at = NOW()
WHERE email IN ('organiser@eventdesk.test', 'participant@eventdesk.test')
  AND email_verified_at IS NULL;
