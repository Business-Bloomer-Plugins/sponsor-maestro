=== Sponsor Maestro – Logo Wall, Tiers & Scheduling, Ready for AI ===
Contributors: businessbloomer
Tags: sponsors, sponsorship, sponsor wall, logos, newsletter
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Manage sponsors over time: tiers, start and end dates, limited spots and history. Show them with a block, shortcode or copy/paste email HTML.

== Description ==

Sponsor Maestro keeps track of who sponsors you, in which tier, and until when.

https://www.youtube.com/watch?v=Yqtrpail-Mw

* One sponsor per company: name, formatted description, logo, and a link to their website or to their own sponsor page (one click creates it, built with blocks, at /sponsors/company-name/).
* Logo size and shape per tier: full width for top tiers, small squares for supporters.
* Bookings: a start and end date per sponsor. Sponsors become active and expire on their own; renewals move the end date, a lapse restarts it.
* Tiers with rank, logo size and spots per month or year ("1 of 1 left").
* Show sponsors four ways: native Query Loop, Sponsor Wall block, [spag_wall] shortcode, or HTML export.
* Templates: logo grid (one block shows every tier, with headings and tier descriptions), logo strip, tier rows, cards, featured sponsor, names only, email HTML.
* Balanced logo sizes: wide and square logos get the same visual weight, no need to pad logo files by hand. Max logo height per tier.
* Greyscale or faded logos with colour on hover, tiles with border or background, left or centred.
* "Become a sponsor" card at the end of any wall or Query Loop, linking wherever you want.
* Walls for current, past or all sponsors, with or without links.
* Ready for AI: abilities to list and save sponsors, renew or end sponsorships, check availability and get wall HTML.
* Hooks for store plugins: sell tiers with any ecommerce or subscription plugin.

= Four ways to show your sponsors =

1. Query Loop: add a Query Loop block and pick the Sponsors variation. Design the layout with native blocks (Group, Columns, Featured Image, Content). The Sponsors panel picks current or past sponsors, the tier, the order and an optional "Become a sponsor" card. The Featured Image block's Height is the logo size, and it gets a Greyscale style.
2. Sponsor Wall block: every display setting in the block sidebar.
3. Shortcode: [spag_wall], for classic themes and page builders.
4. HTML export: Sponsors > Show & export builds the shortcode and the HTML (with styles, or email-safe) from the same settings, with a live preview.

= Shortcode parameters =

* status: current, past or all.
* tier: tier slug, or several separated by commas.
* template: grid, strip, rows, cards, featured, list or email.
* group: 1 = one section per tier, with headings. heading: h2, h3, h4 or p. tier_desc: 1 = tier description under the heading.
* columns: one number, or one per tier, top tier first: "3,4,6".
* logo_height: max logo height in px, one number or one per tier: "64,44,32".
* align: center or left. tile: border, background or none. greyscale: grey or dim.
* show_name, show_desc, links: 1 or 0.
* sort: tier, manual, name, newest or random. limit: max sponsors.
* cta_url, cta_title, cta_text, cta_label: the "Become a sponsor" card.

Example: [spag_wall status="past" group="1" columns="3,4,6" logo_height="48,36,26" greyscale="grey" links="0"]

= For developers =

Functions: spag_set_dates(), spag_renew(), spag_end_sponsorship(), spag_tier_availability(), spag_get_sponsor_by_ref().
Actions: spag_dates_changed, spag_sponsor_renewed, spag_sponsor_ended, spag_sponsor_started, spag_sponsor_expired.
Filters: spag_sponsor_url, spag_wall_sponsors, spag_wall_html, spag_email_html, spag_tier_availability, spag_availability_text, spag_templates.

== Changelog ==

= 1.0.3 =
* New sponsors: when a sponsor fills in their form for the first time, the details go straight into the draft. Check, edit and publish.
* Changes to review: edit the name, website and description a sponsor proposed before you approve them.
* Approving also saves your other edits on the screen. If the sponsor sent something newer in the meantime, you are asked to review again.

= 1.0.2 =
* Sponsors list: by default, scheduled sponsors come right after the active ones (soonest start first), then ended sponsors (latest end first), then sponsors without dates, then the ones set to hide.

= 1.0.1 =
* Plugin name: Sponsor Maestro – Logo Wall, Tiers & Scheduling, Ready for AI.
* Sponsor Wall block: find it by searching "logo wall".
* Promo video in the description.

= 1.0.0 =
* First release on WordPress.org.

= 0.9.19 =
* New: an email to you when a sponsor sends new details through their form, with what changed and a link to review. Switch it off in Sponsors > Settings.

= 0.9.18 =
* Security: the AI abilities list only sponsors you can edit, and saving a sponsor no longer creates a tier.
* Security: discarding a sponsor's proposed changes deletes their uploaded logo only if you may delete it and nothing else uses it.

= 0.9.17 =
* Sponsors list: active sponsors first, then newest first, by default.

= 0.9.16 =
* First release.
