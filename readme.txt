=== Sponsorship Agent – Sponsor Wall, Tiers & Bookings, Ready for AI ===
Contributors: businessbloomer
Tags: sponsors, sponsorship, sponsor wall, logos, newsletter
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 0.9.7
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Manage sponsors over time: tiers, start and end dates, limited spots and history. Show them with a block, shortcode or copy/paste email HTML.

== Description ==

Sponsorship Agent keeps track of who sponsors you, in which tier, and until when.

* One sponsor per company: name, formatted description, logo, and a link to their website or to their own sponsor page (one click creates it, built with blocks, at /sponsors/company-name/).
* Logo size and shape per tier: full width for top tiers, small squares for supporters.
* Bookings: a start and end date per sponsor. Sponsors become active and expire on their own; renewals move the end date, a lapse restarts it.
* Tiers with rank, logo size and spots per month or year ("1 of 1 left").
* Sponsor Wall block and [spag_wall] shortcode: logo grid, cards, spotlight, text list.
* Walls for current, past or all sponsors.
* Email HTML per tier, ready to paste into any newsletter tool.
* Ready for AI: abilities to list and save sponsors, renew or end sponsorships, check availability and get wall HTML.
* Hooks for store plugins: sell tiers with any ecommerce or subscription plugin.

= For developers =

Functions: spag_set_dates(), spag_renew(), spag_end_sponsorship(), spag_tier_availability(), spag_get_sponsor_by_ref().
Actions: spag_dates_changed, spag_sponsor_renewed, spag_sponsor_ended, spag_sponsor_started, spag_sponsor_expired.
Filters: spag_sponsor_url, spag_wall_sponsors, spag_wall_html, spag_email_html, spag_tier_availability, spag_availability_text, spag_templates.

== Changelog ==

= 1.0.0 =
* First release.
