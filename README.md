# Athletics Membership and Race Calendar

WordPress plugin for recreational running and athletics clubs: membership applications, approval, member profiles, membership fees, a public member list, and a race calendar where members tell the club which races they go to. Made to go with the [Athletics Club](https://github.com/melbos/athletics-club) block theme, and works with any theme.

- **Membership application** (block `athletics-membership-race-calendar/registration`): the form saves an application, not an account. Spam is stopped by a hidden field, a minimum fill time, a nonce and 5 applications an hour per connection.
- **Approval** (Members → Applications): approving makes a WordPress user with the role `athclub_member` and emails a link to set a password. Rejecting deletes the application.
- **Member profile** (block `athletics-membership-race-calendar/profile`): the member sees and edits their details and sees fee payments by year. Members land there after login and get no admin bar.
- **Fees** (Members → Payments): payments in the table `{prefix}athclub_payments`. The members list shows who has paid this year. Fees per membership type are set in Members → Settings.
- **Public member list** (block `athletics-membership-race-calendar/member-list`): only active members who agreed, with name and age category.
- **Race calendar** (block `athletics-membership-race-calendar/race-calendar`, post type `athclub_race`): races the club adds, and races imported once a day from race portals. A portal is imported only when the club turns it on **and** confirms it has the portal's permission (Members → Settings). Five Croatian portals are built in (prijave.run, runners.hr, running.hr, utrka.com, Tracey Sport); the club can add any portal with an iCalendar feed, schema.org events, or another site running this plugin; developers add others with the `athclub_race_sources` filter. The same race on several portals becomes one race with a link to each. `wp athclub import-races` imports on demand.
- **REST API** `athletics-club/v1`: `GET /races` (from, to, status, source, search), `GET /races/<id>`, `GET /races/sources`, `POST|DELETE /races/<id>/signup` (members).
- **Register of members**: CSV export. On sites in Croatian the personal ID is checked as an OIB, and the export holds the fields the Croatian Associations Act asks for.

Code: OOP PHP 8.1 in `src/` (namespace `AthleticsClubManager`, PSR-4), blocks in `blocks/*/` (block.json + render.php), SCSS/BEM in `resources/` built by `bin/build` (Dart Sass) into `public/`. Colours come from the theme's `--wp--custom--ui--*` tokens, so each style variation restyles the blocks. Prefix for everything global: `athclub_`.

License: GPL-2.0-or-later.
