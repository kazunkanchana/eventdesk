-- 07_event_changes.sql: remembers what was changed in an event after the admin approved it (FR-29).
-- Run once as root in Workbench, after 06_admin_accounts.sql. It keeps all existing data.

USE eventdesk;

ALTER TABLE events
  ADD COLUMN change_note TEXT NULL;   -- one line for each change since the last approval, emptied when approved
