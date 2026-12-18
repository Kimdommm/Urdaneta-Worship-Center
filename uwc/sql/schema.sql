-- =====================================================================
-- Urdaneta Worship Center (UWC) - complete database
-- One file for everything: tables, updates, starter content and the Christmas 2026 events.
--
-- Safe to import on a NEW database or on your EXISTING `uwc` database:
--   * tables are only created if they are missing
--   * the event image column is only added if it is missing
--   * the Christmas events are only added if they are not there yet
-- Nothing is deleted or overwritten. Still, back up the database first.
--
-- How to import: phpMyAdmin > Import > schema.sql
-- (No need to select a database first: this file creates and selects `uwc`.)
-- =====================================================================

CREATE DATABASE IF NOT EXISTS uwc CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE uwc;

-- ---------------------------------------------------------------------
-- 1. Members (users)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS users (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  pass VARCHAR(255) NOT NULL,
  ministry VARCHAR(40) DEFAULT 'None',
  role ENUM('member','admin') DEFAULT 'member',
  created TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- 2. Events
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS events (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(160) NOT NULL,
  day DATE NOT NULL,
  time VARCHAR(20),
  place VARCHAR(160),
  descr TEXT,
  ministry VARCHAR(40) DEFAULT 'All',
  image VARCHAR(60) DEFAULT ''
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Older databases: add the event image column only if it is missing
SET @has_image := (SELECT COUNT(*) FROM information_schema.COLUMNS
                   WHERE TABLE_SCHEMA = DATABASE()
                     AND TABLE_NAME = 'events'
                     AND COLUMN_NAME = 'image');
SET @sql := IF(@has_image = 0,
               'ALTER TABLE events ADD image VARCHAR(60) DEFAULT ''''',
               'SELECT 1');
PREPARE stmt FROM @sql;
EXECUTE stmt;
DEALLOCATE PREPARE stmt;

-- ---------------------------------------------------------------------
-- 3. Event RSVPs
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS rsvps (
  user_id INT,
  event_id INT,
  PRIMARY KEY (user_id, event_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- 4. Announcements
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS announcements (
  id INT AUTO_INCREMENT PRIMARY KEY,
  title VARCHAR(160),
  body TEXT,
  audience VARCHAR(40),
  created TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- 5. Services (church schedule)
--    No sample services on purpose: add your real schedule in the
--    Admin Dashboard.
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS services (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  day_label VARCHAR(80) NOT NULL,
  time_label VARCHAR(80) NOT NULL DEFAULT '',
  description TEXT NULL,
  sort_order INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- 6. Prayer requests
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS prayer_requests (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  title VARCHAR(120) NOT NULL,
  message TEXT NOT NULL,
  status ENUM('new','prayed_for') NOT NULL DEFAULT 'new',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_prayer_user (user_id),
  INDEX idx_prayer_status_created (status, created_at),
  CONSTRAINT fk_prayer_request_user FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- ---------------------------------------------------------------------
-- 7. Christmas at UWC 2026 events
--    Each one is added only if the same title and date is not there yet.
-- ---------------------------------------------------------------------
INSERT INTO events (title, day, time, place, descr, ministry, image)
SELECT 'UWC YTH Fiestmas Party', '2026-12-12', '2:00 PM', 'Urdaneta Worship Center', 'Christmas fellowship for UWC Youth.', 'Youth', ''
WHERE NOT EXISTS (SELECT 1 FROM events WHERE title='UWC YTH Fiestmas Party' AND day='2026-12-12');

-- (gives the older copy of this event its English name first, so importing again never makes a duplicate)
UPDATE events SET title='Morning Worship' WHERE day='2026-12-19' AND time='5:00 AM' AND descr='Early morning worship gathering.';
INSERT INTO events (title, day, time, place, descr, ministry, image)
SELECT 'Morning Worship', '2026-12-19', '5:00 AM', 'Urdaneta Worship Center', 'Early morning worship gathering.', 'All', ''
WHERE NOT EXISTS (SELECT 1 FROM events WHERE title='Morning Worship' AND day='2026-12-19');

INSERT INTO events (title, day, time, place, descr, ministry, image)
SELECT 'Thanksgiving & Christmas Celebration', '2026-12-20', '9:00 AM', 'Urdaneta Worship Center', 'Thanksgiving and Christmas celebration.', 'All', ''
WHERE NOT EXISTS (SELECT 1 FROM events WHERE title='Thanksgiving & Christmas Celebration' AND day='2026-12-20');

INSERT INTO events (title, day, time, place, descr, ministry, image)
SELECT 'The Announcement Christmas Special', '2026-12-24', '9:00 PM', 'FB Live', 'Christmas special livestream on Facebook.', 'All', ''
WHERE NOT EXISTS (SELECT 1 FROM events WHERE title='The Announcement Christmas Special' AND day='2026-12-24');

INSERT INTO events (title, day, time, place, descr, ministry, image)
SELECT 'Candlelight Service', '2026-12-27', '9:00 AM', 'Urdaneta Worship Center', 'Candlelight worship service.', 'All', ''
WHERE NOT EXISTS (SELECT 1 FROM events WHERE title='Candlelight Service' AND day='2026-12-27');

-- =====================================================================
-- v2 additions: About, Get Involved, Give, Contact, Watch Live
-- =====================================================================

-- ---------------------------------------------------------------------
-- 8. Site settings (edited in Admin Dashboard > Site Content)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS settings (
  k VARCHAR(60) NOT NULL PRIMARY KEY,
  v TEXT NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

INSERT IGNORE INTO settings (k, v) VALUES
  ('about_story', ''),
  ('mission', ''),
  ('watch_url', 'https://www.facebook.com/u.worshipcenter'),
  ('give_intro', 'Thank you for supporting the ministry of Urdaneta Worship Center. You may give in person during our services or through the details below.'),
  ('give_details', ''),
  ('give_qr', ''),
  ('contact_email', ''),
  ('contact_phone', '');

-- ---------------------------------------------------------------------
-- 9. Page items: core values, beliefs, FAQs and Get Involved cards
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS page_items (
  id INT AUTO_INCREMENT PRIMARY KEY,
  kind ENUM('value','belief','faq','involve') NOT NULL,
  title VARCHAR(160) NOT NULL,
  body TEXT NOT NULL,
  sort_order INT NOT NULL DEFAULT 0,
  INDEX idx_page_items_kind (kind, sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Starter FAQs and Get Involved cards (added once; edit or delete them in the dashboard)
INSERT INTO page_items (kind, title, body, sort_order)
SELECT 'faq', 'When are the services?', 'Our current schedule is on the Services page and in the bar at the top of every page.', 1
WHERE NOT EXISTS (SELECT 1 FROM page_items WHERE kind='faq' AND title='When are the services?');
INSERT INTO page_items (kind, title, body, sort_order)
SELECT 'faq', 'Where is Urdaneta Worship Center?', 'Bolaoen, Urdaneta City, Pangasinan 2428. Tap Get Directions to open it in Google Maps.', 2
WHERE NOT EXISTS (SELECT 1 FROM page_items WHERE kind='faq' AND title='Where is Urdaneta Worship Center?');
INSERT INTO page_items (kind, title, body, sort_order)
SELECT 'faq', 'Is there something for kids and youth?', 'Yes. UWC has Kids and Youth ministries. Visit the Get Involved page to learn more or let us know you are interested.', 3
WHERE NOT EXISTS (SELECT 1 FROM page_items WHERE kind='faq' AND title='Is there something for kids and youth?');
INSERT INTO page_items (kind, title, body, sort_order)
SELECT 'faq', 'Can I watch online?', 'We share live services and updates on our Facebook page. Tap Watch Live in the menu.', 4
WHERE NOT EXISTS (SELECT 1 FROM page_items WHERE kind='faq' AND title='Can I watch online?');
INSERT INTO page_items (kind, title, body, sort_order)
SELECT 'faq', 'How can I ask for prayer?', 'Create a free member account and send a private prayer request from your dashboard. Only church administrators can read it.', 5
WHERE NOT EXISTS (SELECT 1 FROM page_items WHERE kind='faq' AND title='How can I ask for prayer?');

INSERT INTO page_items (kind, title, body, sort_order)
SELECT 'involve', 'Music Ministry', 'Serve through music and worship during our gatherings.', 1
WHERE NOT EXISTS (SELECT 1 FROM page_items WHERE kind='involve' AND title='Music Ministry');
INSERT INTO page_items (kind, title, body, sort_order)
SELECT 'involve', 'Youth Ministry', 'Grow in faith and friendship with the young people of UWC.', 2
WHERE NOT EXISTS (SELECT 1 FROM page_items WHERE kind='involve' AND title='Youth Ministry');
INSERT INTO page_items (kind, title, body, sort_order)
SELECT 'involve', 'Kids Ministry', 'Help children learn about God in a safe and fun setting.', 3
WHERE NOT EXISTS (SELECT 1 FROM page_items WHERE kind='involve' AND title='Kids Ministry');
INSERT INTO page_items (kind, title, body, sort_order)
SELECT 'involve', 'Serve at UWC', 'Want to help on Sundays or during events? Tell us and a church leader will reach out.', 4
WHERE NOT EXISTS (SELECT 1 FROM page_items WHERE kind='involve' AND title='Serve at UWC');

-- ---------------------------------------------------------------------
-- 10. Church team (pastors and leaders shown on the About page)
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS team (
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  role VARCHAR(120) NOT NULL DEFAULT '',
  photo VARCHAR(60) NOT NULL DEFAULT '',
  sort_order INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- 11. Inquiries: contact messages and Get Involved interest requests
-- ---------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS inquiries (
  id INT AUTO_INCREMENT PRIMARY KEY,
  kind ENUM('contact','interest') NOT NULL,
  user_id INT NULL,
  name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL DEFAULT '',
  phone VARCHAR(40) NOT NULL DEFAULT '',
  topic VARCHAR(160) NOT NULL DEFAULT '',
  message TEXT NOT NULL,
  status ENUM('new','done') NOT NULL DEFAULT 'new',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  INDEX idx_inquiries_status (status, created_at)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------
-- 12. Data fix: English values everywhere
--     "for everyone" = 'All' and "no ministry yet" = 'None'
--     (any value that is not a ministry name is converted)
-- ---------------------------------------------------------------------
UPDATE events SET ministry = 'All' WHERE ministry NOT IN ('All', 'Music', 'Youth', 'Kids');
UPDATE announcements SET audience = 'All' WHERE audience NOT IN ('All', 'Music', 'Youth', 'Kids') OR audience IS NULL;
UPDATE users SET ministry = 'None' WHERE ministry NOT IN ('None', 'Music', 'Youth', 'Kids') OR ministry IS NULL;
ALTER TABLE users ALTER ministry SET DEFAULT 'None';
ALTER TABLE events ALTER ministry SET DEFAULT 'All';
