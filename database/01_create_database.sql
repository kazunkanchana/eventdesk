-- first step is to create a database for the eventdesk to store data on it.
-- use character set utf8mb4. it covers all the unicodes including sinhala, tamil, emojies, etc.

-- A collation decides how text is compared and sorted. MySQL 8.4’s default is 'utf8mb4_0900_ai_ci'.
-- 'ai' means accent-insensitive. 'ci' means case-insensitive.

CREATE DATABASE IF NOT EXISTS eventdesk
  CHARACTER SET utf8mb4
  COLLATE utf8mb4_0900_ai_ci;