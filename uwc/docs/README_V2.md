# UWC Website v2 — What's New

## New pages
- **About** (`index.php?p=about`): Our Story, Plan Your Visit (service times, location, FAQs), Core Values, What We Believe, Meet the Team.
- **Get Involved** (`p=involve`): ministry cards with an "I'm Interested" form (visitors don't need an account).
- **Give** (`p=give`): giving introduction, GCash/bank details and an optional QR code.
- **Contact** (`p=contact`): church details plus a message form.
- **Watch Live**: link in the menu and in the top bar (default: the UWC Facebook page).

## Site-wide
- Service-times bar at the top of every page (from Manage Services).
- New menu: Home · About · Services · Events · Connect ▾ (Get Involved, Watch Live, Contact) · Give.
- Bigger footer with Visit / Connect / Contact columns.

## Admin
- **Admin Dashboard → Edit Site Content**: edit the story, mission, values, beliefs, FAQs, Get Involved cards, team (with photos), Give details/QR, Watch Live link, church email and phone.
- **Messages & Requests** inbox on the Admin Dashboard: Contact messages and Get Involved requests, with Mark as Replied / Delete. Admins get an email notice (no details in the email).
- About sections with no content are hidden from visitors; admins see an "Admin only" hint instead.

## Fixes
- Members could not RSVP to some "All Members" events (saved with two different "everyone" values). Fixed in code, and `sql/schema.sql` corrects old rows.
- Announcements sent to all members now show correctly for everyone.

## How to update the live site
1. Back up the database and the current files.
2. Upload the new files, but **keep your own `includes/config.php`**.
3. Import `sql/schema.sql` in phpMyAdmin. It only adds the new tables and starter FAQs/cards; existing data is kept.
4. Sign in as admin → **Edit Site Content** and fill in the story, beliefs, team and giving details.
