# Urdaneta Worship Center — Improved PHP Website

This revision focuses on polishing existing features rather than expanding the feature set.

## Changes
- Responsive collapsible navigation on phones and tablets, better card, typography, and spacing.
- Public registration always creates a **member** account. The old behavior (first registered account becoming admin) was unsafe and is deliberately removed.
- Ministry-targeted announcements are visible only to the matching ministry or admin in the dashboard.
- Event RSVP checks the event exists, is upcoming, and is relevant to the user's ministry.
- Event date/title validation, stronger image MIME validation, secure upload filename.
- Transaction for deleting an event and its RSVP records.
- More secure session cookie defaults and restricted access to configuration files.
- Minimum registration password length increased to 8 characters (existing passwords remain valid).

## Installation
1. Back up your current `uwc/` folder and export your `uwc` MySQL database.
2. Copy the updated files into your existing website folder.
3. Keep your original `includes/config.php` database credentials. The supplied `includes/config.php` contains placeholders.
4. `sql/schema.sql` is safe to import into an existing database (it only adds what is missing).
5. Start Apache and MySQL, open `index.php` and check registration, login, events, RSVP, and admin dashboard.
6. Test the responsive menu on a phone or a small browser viewport.

## Admin account setup
Public registration now always creates `member` accounts. For **an existing authorized church administrator**, register the account normally, then use phpMyAdmin to run this SQL after confirming the correct email and approval:

```sql
UPDATE users SET role='admin' WHERE email='the-approved-admin@example.org';
```

Do not execute with a guessed email or grant admin to every user. Existing admin accounts remain admins.

## Emails and reminders
- `MAIL_FROM` and `SITE_URL` in `includes/config.php` must be changed to your organization's real values.
- PHP's `mail()` function depends on your server mail configuration. Acceptance by `mail()` is not proof of delivery; test on the intended host, including spam folders.
- The existing cron reminder script runs only when scheduled by the host; it is not automatic simply by uploading.

## Production checklist
- Deploy over HTTPS and configure a real mail service.
- Set strong database credentials and restricted DB permissions.
- Confirm Apache honors `.htaccess`; for Nginx, add equivalent server rules.
- Test registration/login, role restrictions, CRUD, image upload, RSVP, email and backups with test accounts.
- Add rate limiting/login protection and monitoring before exposing the site broadly to the public.

## Validation scope
PHP lint passed. The project was not executed against your live MySQL database or mail server in this environment; the integrations and responsive layout still require browser/device testing.
