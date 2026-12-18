# UWC UI & animation improvements (December 2026)

This update builds on the editable-services / separate-login project.

## What changed
- Refined red/cream brand palette and hero typography, service highlight and spacing.
- Subtle on-scroll reveals on noncritical cards/section titles (progressive enhancement).
- Improved buttons, input focus styles, card depth, tables, responsive navigation and tablet/phone spacing.
- Mobile menu now closes when a navigation link is tapped or Escape is pressed.
- `prefers-reduced-motion` disables animations for accessibility.

## What did not change
- Member and Admin accounts, routes, services CRUD, events, RSVP, announcements, reminders, database definitions and migration.

## Installation
1. Back up existing `C:\xampp\htdocs\uwc` folder and database.
2. Copy **only** `assets/style.css` and `index.php` from this ZIP over the corresponding existing files. Preserve your existing `includes/config.php` (database credentials).
3. Refresh using Ctrl+F5. No SQL migration needed specifically for visual changes. If `uwc.services` is still missing, run the included `sql/schema.sql` in the `uwc` database.
4. Check Home, Services, Events, Member Login, Admin Login, dashboards and Manage Services at mobile and desktop widths.

## Verification
PHP CLI syntax checked; ZIP integrity checked. Actual XAMPP/MySQL browser testing was not performed in this environment.
