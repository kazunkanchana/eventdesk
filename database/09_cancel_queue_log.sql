-- 09_cancel_queue_log.sql: cancelling events, waiting emails and a record of who did what (FR-31 to FR-34).
-- Run once as root in Workbench, after 08_login_attempts.sql. It keeps all existing data.

USE eventdesk;

-- 1. An event can be cancelled. The reason is shown to everyone who registered.
ALTER TABLE events
  MODIFY COLUMN status ENUM('draft', 'pending', 'published', 'completed', 'cancelled') NOT NULL DEFAULT 'draft',
  ADD COLUMN cancel_reason VARCHAR(500) NULL,
  ADD COLUMN cancelled_at  DATETIME NULL;

-- 2. Who checked each person in. Older rows stay empty, because nobody wrote it down then.
ALTER TABLE attendance
  ADD COLUMN checked_in_by INT UNSIGNED NULL,
  ADD CONSTRAINT fk_attendance_checked_in_by FOREIGN KEY (checked_in_by) REFERENCES users (user_id);

-- 3. Emails that wait to be sent. A page writes one row for each person, which takes a moment,
--    and scripts/send-emails.php sends them in the background.
CREATE TABLE email_queue (
  queue_id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id    INT UNSIGNED NOT NULL,
  email_type VARCHAR(30) NOT NULL,
  subject    VARCHAR(255) NOT NULL,
  message    TEXT NOT NULL,                              -- one sentence on each line
  link_text  VARCHAR(100) NOT NULL,
  link_page  VARCHAR(100) NOT NULL,                      -- for example event.php?id=3
  attempts   TINYINT UNSIGNED NOT NULL DEFAULT 0,        -- after 3 failed attempts the script gives up
  created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_email_queue_user FOREIGN KEY (user_id) REFERENCES users (user_id)
);

-- 4. Who did what, and when, for the actions that matter most
CREATE TABLE activity_log (
  log_id     INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  user_id    INT UNSIGNED NOT NULL,                      -- the person who did it
  action     VARCHAR(40) NOT NULL,                       -- for example 'Event cancelled'
  details    VARCHAR(500) NOT NULL,
  created_at DATETIME NOT NULL,
  CONSTRAINT fk_activity_log_user FOREIGN KEY (user_id) REFERENCES users (user_id),
  INDEX idx_activity_log_created (created_at)            -- the newest rows are read first
);
