-- 04_seed.sql
-- Sample data for development and the demo.
-- Run straight after 03_schema.sql, which empties every table, so the ids below start at 1.

USE eventdesk;

-- One organiser and one participant to start with. Make the admin with scripts/create-admin.php.
-- The .test domain is reserved for testing, so these addresses can never belong to anyone.
INSERT INTO users (user_id, full_name, email, password_hash, role) VALUES
  (1, 'Nimal Perera',     'organiser@eventdesk.test',   'PASTE_ORGANISER_HASH_HERE',   'organiser'),
  (2, 'Sachini Fernando', 'participant@eventdesk.test', 'PASTE_PARTICIPANT_HASH_HERE', 'participant');

-- Event 1 is published (for browsing). Event 2 is a draft (for the delete demo).
INSERT INTO events (event_id, organiser_id, title, description, venue, capacity,
                    registration_deadline, min_attendance_pct, status) VALUES
  (1, 1, 'Good Agricultural Practices Workshop',
      'Two-day training for extension officers on GAP certification.',
      'Peradeniya Training Centre', 40, '2026-12-01 17:00:00', 75, 'published'),
  (2, 1, 'Introduction to Drip Irrigation',
      'Half-day session planned for January. Still being prepared.',
      'Online (Zoom)', 25, '2027-01-10 17:00:00', 100, 'draft');

-- session_id is left out, so AUTO_INCREMENT numbers them.
INSERT INTO sessions (event_id, title, start_time, end_time) VALUES
  (1, 'Day 1 morning: GAP standards',    '2026-12-05 09:00:00', '2026-12-05 12:30:00'),
  (1, 'Day 1 afternoon: Record keeping', '2026-12-05 13:30:00', '2026-12-05 16:30:00'),
  (1, 'Day 2 morning: Field visit',      '2026-12-06 08:30:00', '2026-12-06 12:00:00'),
  (2, 'Drip system basics',              '2027-01-15 09:00:00', '2027-01-15 12:00:00');

UPDATE users SET password_hash = 'PASTE_ORGANISER_HASH' WHERE user_id = 1;
UPDATE users SET password_hash = 'PASTE_PARTICIPANT_HASH' WHERE user_id = 2;

SELECT user_id, email, password_hash FROM users WHERE user_id IN (1, 2);