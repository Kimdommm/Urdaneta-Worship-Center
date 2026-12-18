# Editable Church Services — UWC

## Updating an existing XAMPP installation

1. Back up the UWC project and its MySQL database in phpMyAdmin (Export).
2. Copy **index.php** and **assets/style.css** from this update into the existing UWC folder. Keep your existing **includes/config.php**.
3. Open phpMyAdmin, select the existing UWC database (check DB_NAME in includes/config.php), then use SQL / Import with **sql/schema.sql** ONCE. It is safe to import into an existing database.
4. Log in via **index.php?p=adminlogin** with your authorized admin account. Open Admin Dashboard > **Manage Services**.
5. The Add Service form suggests **9:00 AM**, per the church schedule clarification; select the correct service name and day. Add only the church services you actually hold. Update or delete them there. Members and visitors see the changes on the **Services** page, and the homepage panel shows the first configured service.

## Design decisions

- Removed the four hardcoded demo services: Sunday Worship, Kids Church, Youth Fellowship, Midweek Prayer. They will **not** be automatically seeded.
- Only administrators can create, edit or delete schedules; checking a role in the PHP POST handlers prevents unauthorized modification.
- Event management, event reminders, announcements and member/admin login stay unchanged. **Services are schedules, not RSVP events**, and do not automatically generate reminders.
- This package is syntax-checked but not end-to-end tested against your local MySQL database.
