# UWC Website v3 — Quality Pass

## Mobile & responsiveness
- Tested every page as visitor, member and admin at 320, 375, 414, 768, 1024, 1366 and 1920 px wide:
  no sideways scrolling, nothing cut off, no JavaScript errors.
- Admin event cards on phones: the Delete button was pushed off-screen. Fixed.
- Bigger tap areas on phones: top-bar Watch Live, footer links, page chips, FAQ rows and the Christmas carousel dots.
- Very small phones (≤380 px): menu button shrinks to an icon, two-column form rows stack.

## Usability & accessibility
- Every form label is now linked to its field (tapping the label focuses the field; screen readers read it).
- Buttons disable after a form is sent, so a double tap can't submit twice.
- Back-to-top button and the carousel are labelled in English like the rest of the site.

## Bugs fixed
- Times showed in UTC (8 hours behind). PHP and MySQL now both use Philippine time.
- Christmas section only worked for five fixed 2026 dates; it now shows every event in the current December.
  The 2026 poster only appears in 2026 (replace `assets/christmas-at-uwc.webp` for later years).
- Visitors saw an admin-only note on the home page and broken mixed-language text from an old find-and-replace. Fixed.
- Replaced or deleted images (events, team photos, QR code) are now removed from `uploads/`.
- The Christmas carousel built its slides with raw HTML from event titles; it now inserts plain text only (safer).

## Security
- Login: after 5 wrong passwords, that browser must wait 5 minutes.
- Security headers on every page (no MIME sniffing, no embedding in other sites, safer referrers).

## Language
- The whole site is now in English: page text, the Christmas section, the event reminder email,
  the "Morning Worship" event name, and the values stored in the database ("All", "None").

## Code cleanup
- Menu/animation script moved out of index.php into `assets/ui-enhancements.js`; duplicate code merged.
- Removed unused CSS (old tabs, stats, toast and Christmas leftovers).
