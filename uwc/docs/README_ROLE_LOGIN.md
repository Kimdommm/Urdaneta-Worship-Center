# UWC: Separate Member and Admin Login

## Pages
- Member Login: `index.php?p=login`
- Member Register: `index.php?p=register` (creates `member` only)
- Member Dashboard: `index.php?p=member-dashboard`
- Admin Login: `index.php?p=adminlogin`
- Admin Dashboard: `index.php?p=admin-dashboard`

The old `index.php?p=dashboard` route remains a compatibility redirect to the role-specific dashboard.

## Role permissions
Members can see schedules/events, eligible announcements, and RSVP to eligible upcoming events. Admins can manage events, announcements, see member listings, and handle other existing admin functions. Both login actions verify email, password, **and** stored user role. Server-side dashboard route checks prevent a member from opening the admin dashboard by typing its URL; editing/deleting events and sending announcements also require admin authorization.

## Create an authorized admin
Public registration always creates a member. If a church-appointed admin has registered with the correct email, after verifying their identity and authorization, an authorized database manager can run:

```sql
UPDATE users SET role='admin' WHERE email='approved-admin@example.org';
```

Replace the example with the actual approved account. Do not promote all users. Existing admins remain unchanged. Keep admin credentials private.

## Setup
1. Export/backup your current database and back up the old `uwc/` folder.
2. Replace `index.php`, `includes/lib.php`, `assets/style.css` from this package (or copy the project and retain your database configuration).
3. `sql/schema.sql` is safe to import into an existing database (it only adds what is missing). No database schema changes are necessary.
4. On localhost, test a member account, admin account, and wrong-role login. Test direct URL access to `?p=admin-dashboard` from a member account, plus event/announcement editing access controls.
5. Reminder emails still depend on proper mail configuration and a scheduled `cron/cron_reminders.php` job; separate login does not make emails run automatically.

## Validation and limits
All PHP files pass syntax checks. The project has not been run against the live MySQL database or tested in a real mobile browser here. Protect the public site with HTTPS and login rate limiting before production use.
