=== Sponsor Maestro – Logo Wall, Tiers & Scheduling, Ready for AI ===
Contributors: businessbloomer
Tags: sponsors, sponsor logos, sponsor wall, sponsorship, event sponsors
Requires at least: 6.9
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.0.3
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Show sponsor logos by tier with start and end dates. A sponsor wall for event sponsors, newsletters and podcasts, as a block, shortcode or email HTML.

== Description ==

Sponsor Maestro shows your sponsors on your website and keeps track of who sponsors you, in which tier, and until when. Add each sponsor once, with a logo, a link and dates. Their logo appears on the start date and leaves after the end date, so your sponsors page is always up to date.

https://www.youtube.com/watch?v=Yqtrpail-Mw

= Who it is for =

* Event sponsors: conferences, WordCamps, meetups and festivals. Group sponsor logos by tier (Gold, Silver, Bronze or your own names), limit the spots in each tier, and show last year's sponsors on a separate wall.
* Newsletter sponsors: book sponsors by month, see which spots are free, and copy the sponsor wall as email HTML into your newsletter tool.
* Podcast sponsors: add the wall to your episode template, so every episode shows the current sponsors, and give each sponsor their own page.
* Nonprofits, clubs and sports teams: thank donors and local sponsors with a logo wall, and get a reminder before a sponsorship ends.

= Features =

* One sponsor per company: name, formatted description, logo, and a link to their website or to their own sponsor page (one click creates it, built with blocks, at /sponsors/company-name/).
* Logo size and shape per tier: full width for top tiers, small squares for supporters.
* Bookings: a start and end date per sponsor. Sponsors become active and expire on their own; renewals move the end date, a lapse restarts it.
* Tiers with rank, logo size and spots per month or year ("1 of 1 left").
* Reminder email to you before a sponsorship ends (7 days by default), so you can ask for the renewal in time.
* Sponsor form: send each sponsor a private link where they enter their own logo, description and website. No account needed, and you review everything before it goes live.
* Show sponsors four ways: native Query Loop, Sponsor Wall block, [spag_wall] shortcode, or HTML export.
* Templates: logo grid (one block shows every tier, with headings and tier descriptions), logo strip, tier rows, cards, featured sponsor, names only, email HTML.
* Balanced logo sizes: wide and square logos get the same visual weight, no need to pad logo files by hand. Max logo height per tier.
* Greyscale or faded logos with colour on hover, tiles with border or background, left or centred.
* "Become a sponsor" card at the end of any wall or Query Loop, linking wherever you want.
* Walls for current, past or all sponsors, with or without links.
* Ready for AI: abilities to list and save sponsors, renew or end sponsorships, check availability and get wall HTML.
* Hooks for store plugins: sell tiers with any ecommerce or subscription plugin.

= Four ways to show sponsor logos =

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

= Sponsor Maestro Pro =

[Sponsor Maestro Pro](https://www.businessbloomer.com/plugins/sponsor-maestro-pro/) adds:

* Clicks for every sponsor, on your website and in your newsletter (with Metorik Engage), without cookies.
* Renewal emails to sponsors before their sponsorship ends, with their clicks and a renew link.
* Sponsorship sales: connect a product to a tier, and each paid order starts or extends a sponsorship. Works with WooCommerce, Easy Digital Downloads, SureCart and Stripe Payment Links.
* A Sponsorships tab in WooCommerce My Account, where buyers edit their own sponsor details.

= For developers =

Functions: spag_set_dates(), spag_renew(), spag_end_sponsorship(), spag_tier_availability(), spag_get_sponsor_by_ref().
Actions: spag_dates_changed, spag_sponsor_renewed, spag_sponsor_ended, spag_sponsor_started, spag_sponsor_expired.
Filters: spag_sponsor_url, spag_wall_sponsors, spag_wall_html, spag_email_html, spag_tier_availability, spag_availability_text, spag_templates.

== Installation ==

1. Go to Plugins > Add New, search for "Sponsor Maestro", install and activate it.
2. Go to Sponsors > Tiers and rename the sample tiers, or add your own.
3. Go to Sponsors > Add sponsor: enter the name, logo, website and tier. Under "Show on walls", choose "Between the start and end dates" and set the dates.
4. Edit any page, add the Sponsor Wall block and publish.

== Frequently Asked Questions ==

= How do I show sponsor logos by tier? =

Add the Sponsor Wall block to a page and turn on "Group by tier, with headings". Each tier gets its own heading, with the highest rank first. Set the logo size of each tier in Sponsors > Tiers. With a shortcode, use [spag_wall group="1"].

= Can sponsor logos appear and disappear on their own? =

Yes. In the sponsor's settings choose "Between the start and end dates" and set both. The logo shows from the start date until the end of the last day, in your site's timezone.

= Can I use it for event sponsors? =

Yes. Create a tier for each sponsorship package, set how many spots each one has, and add the wall to your event page. After the event, show the same sponsors as past sponsors with the status setting.

= How do I add sponsors to my email newsletter? =

Go to Sponsors > Show & export, choose the Email HTML template and copy the code into your newsletter tool. It uses tables and inline styles, which email apps support.

= Can sponsors send me their own logo and text? =

Yes. Every sponsor has a private form link on their edit screen. Send it to them and they fill in their details without an account. You get an email, and nothing changes on your site until you approve it.

= Are sponsor links nofollow? =

By default, links are marked sponsored and nofollow and open in a new tab. Change this for all sponsors in Sponsors > Settings, or for one sponsor on their edit screen.

= Can I limit how many sponsors a tier has? =

Yes. Set the spots per month or year in Sponsors > Tiers. Show what is left with [spag_availability tier="gold"], for example "1 of 3 left".

= Does it work with classic themes and page builders? =

Yes. Use the [spag_wall] shortcode, or copy the HTML from Sponsors > Show & export.

= Can I sell sponsorships with it? =

The plugin manages and shows sponsors. It does not take payments. Developers can connect any store with the functions and hooks listed above.

== Screenshots ==

1. Sponsor logos grouped by tier on a page. Higher tiers get bigger logos.
2. All your sponsors in one list, with status, end date and tier.
3. Start and end dates, link settings and the private form link of a sponsor.
4. The Sponsor Wall block and its settings.
5. Show & export: build the shortcode or HTML with a live preview.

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
