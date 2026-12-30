-- 08_login_attempts.sql: remembers wrong passwords, so guessing can be stopped (FR-30).
-- Run once as root in Workbench, after 07_event_changes.sql. It keeps all existing data.

USE eventdesk;

-- One row for each failed login. The email is the text that was typed, not a link to the users table,
-- because an address with no account must be treated in exactly the same way.
CREATE TABLE login_attempts (
  attempt_id   INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email        VARCHAR(255) NOT NULL,
  attempted_at DATETIME NOT NULL,
  INDEX idx_login_attempts_email (email, attempted_at)   -- makes the count on the login page fast
);
