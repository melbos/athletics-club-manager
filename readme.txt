=== Athletics Membership and Race Calendar ===
Contributors: mebo
Tags: running, club, membership, members, events
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 8.1
Stable tag: 1.0.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Membership and a race calendar for running and athletics clubs: applications, member profiles, fees and the races members go to.

== Description ==

Athletics Membership and Race Calendar runs the paperwork of a recreational running or athletics club on its own WordPress site.

**Membership**

* **Membership application** block: a form for new members. It saves an application, not an account. Spam is stopped by a hidden field, a minimum fill time, a nonce and a limit of applications per hour.
* **Approval**: in Members → Applications the club approves an application. That creates a WordPress user with the Club member role and emails a link to set a password. Rejecting deletes the application.
* **Member profile** block: members see and edit their details and see their fee payments by year. They land on it after logging in.
* **Membership fees**: the club records payments in Members → Payments. The member list shows who has paid for the current year. The fee of each membership type is set in Members → Settings.
* **Member list** block: a public list of active members who agreed to be shown, with their age category.
* **Register of members**: CSV export of the members with the date they joined and left.

**Race calendar**

* **Race calendar** block: the season's races by month, with filters. Logged-in members tell the club which races they go to and the club sees who goes.
* The club adds races itself, or imports them once a day from race portals (see below). The same race on several portals becomes one race with a link to each.
* **REST API** `athletics-club/v1`: `GET /races`, `GET /races/<id>`, `GET /races/sources`, and `POST|DELETE /races/<id>/signup` for members.

**Race portals**

Importing from portals is off until the club turns it on. In Members → Settings each portal has two checkboxes: Import, and a confirmation that the club has the portal's permission to import its race list. A portal is imported only when both are ticked.

The plugin knows five Croatian race portals. The club can add any other portal that publishes its races in a standard format:

* an iCalendar feed (.ics),
* a web page with schema.org events (JSON-LD),
* another club site running Athletics Membership and Race Calendar (its race API).

The blocks take their colours from the theme, and each has variants (card, plain, table, list) chosen in the block's Variant panel.

**Croatian sites**: on a site in Croatian, the personal ID number field is checked as an OIB (11 digits with a check digit). Elsewhere any ID number is accepted.

== External services ==

The plugin connects to an outside service only for the race calendar, and only to the portals the club turns on and confirms permission for in Members → Settings. Nothing is sent before that.

Once a day (WP-Cron), and when an admin clicks "Import races now" or runs `wp athclub import-races`, the plugin downloads each chosen portal's public race list with an HTTP GET request. The request carries the address of the club's site in its User-Agent header. No personal data of members or visitors is sent.

* **prijave.run**, race registration portal. Page read: https://prijave.run/. Privacy policy: https://prijave.run/privacy/, cookies: https://prijave.run/cookies/
* **runners.hr**, Croatian running portal. Page read: https://runners.hr/utrke?gdje=&raspon=&kada=. Privacy policy: https://runners.hr/privatnost/
* **running.hr**, Croatian running portal. Page read: https://running.hr/utrke/. Privacy policy and terms of use: https://running.hr/privacy-policy/
* **utrka.com**, race registration portal. Page read: https://www.utrka.com/. Terms of participation: https://www.utrka.com/pravila-sudjelovanja/
* **Tracey Sport**, race timing and registration. Page read: https://www.traceysport.com/eventCalendar. Terms of use: https://www.traceysport.com/policies/general-conditions, privacy policy: https://www.traceysport.com/policies/personal-data-protection
* **Portals the club adds**: the plugin reads the address the club entered, under the terms of that portal.

== Installation ==

1. Install and activate the plugin.
2. Add the Membership application block to a page, and the Member profile block to another page. Choose that page in Members → Settings → Member profile page.
3. Set the fee of each membership type in Members → Settings.
4. For the race calendar, add the Race calendar block to a page. Add races in Race calendar → Add race, or turn on portals in Members → Settings once the club has their permission.

== Frequently Asked Questions ==

= Who can approve members and record payments? =

Administrators, and any role given the `athclub_manage_members` capability.

= Where is the members' data kept? =

In the site's own database: members are WordPress users with the Club member role, their details are user meta, and payments are in the table `{prefix}athclub_payments`. Nothing is sent outside the site.

= Can I add another race portal? =

Yes, if it publishes an iCalendar feed, schema.org events in its pages, or runs this plugin: add it in Members → Settings → Add a portal. For any other portal a developer can add a `Source` class with the `athclub_race_sources` filter.

= Why is nothing imported from the portals? =

Importing starts only after you tick both Import and the permission confirmation of a portal in Members → Settings.

== Changelog ==

= 1.0.0 =
* First release.
