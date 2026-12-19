=== Kafé Memberships for HelloAsso ===
Contributors: fabiendst
Tags: helloasso, membership, association, members, nonprofit
Requires at least: 6.2
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 1.0.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Show your HelloAsso forms and get your up-to-date members in WordPress automatically, without copying any list.

== Description ==

Your organization collects its membership fees on HelloAsso? No more copying the list by hand every season to know who is up to date. The plugin connects your site to your HelloAsso account and keeps the list for you, from one year and one volunteer to the next.

* **HelloAsso forms in your pages**: membership, event tickets, donation, shop. "HelloAsso form" block or shortcode, as a full form (its height follows the form when HelloAsso reports its size), a button or a card. Optional box explaining the voluntary contribution to HelloAsso.
* **Members synced automatically** through the official HelloAsso API, twice a day, and **live** thanks to HelloAsso notifications: a paid membership shows up within seconds.
* **List of up-to-date members** in the dashboard: up to date, expired, search, filter by form, a record for each person with their membership history and their answers to your questions.
* **End date computed** from the validity of your HelloAsso form (rolling year or fixed period), or with your own rule: end of season, specific date, no end date.
* **One record per person**, even when a parent signs up the whole family, and the same record from one season to the next.
* **Step-by-step setup guide** to create the HelloAsso API key, enter it and connect the notifications.
* **Translation-ready**: the plugin follows the site language, or the language you choose in its settings among the translations installed on your site (language packs from translate.wordpress.org).

Nothing is locked: everything described above is free.

= Security and personal data =

* Your API client secret is encrypted before it is saved.
* HelloAsso notifications arrive at a secret address, and their content is never taken at face value: each membership is read again directly from HelloAsso.
* No data goes through Kafé Studio. Records are only visible to administrators, and the WordPress "Export / Erase personal data" tools apply to members.

= Pro version =

The Pro version (from €49 per year) adds a member area:

* member login with a link sent by e-mail, no password;
* pages, posts and documents reserved for up-to-date members;
* automatic renewal reminders before and after the end date;
* member directory (with their consent);
* export for your federation or your insurer.

This plugin is neither published nor endorsed by HelloAsso.

== External services ==

This plugin relies on **HelloAsso** (https://www.helloasso.com), the French payment platform used by your organization to collect its memberships. It is the only external service the plugin uses. Nothing goes through Kafé Studio or any other server.

**1. HelloAsso API** (api.helloasso.com, or api.helloasso-sandbox.com when you choose the test environment)

* What for: to read your organization, your forms and your memberships, so that the list of members stays up to date. The plugin only reads; it never writes anything to HelloAsso.
* When: only after you have entered your organization's API key in **Members › HelloAsso connection**. Then when you test the connection or click "Sync now", twice a day (WordPress scheduled task), and each time HelloAsso notifies a new payment (see 3.).
* Data sent: your API client ID and client secret (to get an access token), your organization's identifier, and the identifiers of the forms and orders to read. No data about your site's visitors is sent.
* Data received: your forms, and for each membership the member's name, e-mail, the answers to your form questions (phone, address, date of birth… if your form asks for them), the amount, the date and the state of the payment. They are stored in your WordPress database only.

**2. HelloAsso forms in your pages** (www.helloasso.com, or www.helloasso-sandbox.com for a form of the test environment)

* What for: to show your membership, ticketing or donation form in a page, with the "HelloAsso form" block or the shortcode.
* When: each time a visitor views a page that contains such a form. Their browser loads the form directly from HelloAsso in a frame, and HelloAsso collects the payment.
* Data sent: what any web page sends (the visitor's IP address, browser, page address), and what the visitor types in the HelloAsso form.

**3. Notifications sent by HelloAsso to your site**

* What for: so that a new membership appears within seconds instead of waiting for the next sync.
* How: you copy a secret notification address (https://your-site/wp-json/ksha/v1/helloasso/…, with a random 32-character key) into your HelloAsso account. This REST route is public by design, because the caller is HelloAsso and not a logged-in user: without the secret key it refuses every request, and the content of a notification is never stored as is. Each membership it mentions is read again from the HelloAsso API with your organization's credentials before anything is saved. The address can be renewed at any time.

HelloAsso terms of use for organizations: https://info.helloasso.com/cgu-associations
HelloAsso terms of use for payers: https://info.helloasso.com/cgu-utilisateurs
HelloAsso privacy policy: https://info.helloasso.com/politique-de-confidentialite

== Installation ==

1. Install and activate the plugin.
2. Open **Members › HelloAsso connection** and follow the four steps (about 5 minutes): API key, connection test, choice of the membership forms, notification address.
3. Your members appear in **Members › Member list**.
4. To show a form in a page, add the **HelloAsso form** block.

== Frequently Asked Questions ==

= Do I have to pay HelloAsso to use the API? =

No, the API key is free for organizations.

= Where do I find my API key? =

In your HelloAsso organization account, under My account › Integrations and API. The plugin's setup guide walks you through it.

= Are the memberships of past years imported? =

Yes, as long as the forms still exist on HelloAsso, even closed. That is how the plugin knows who has not renewed.

= My site is local or behind a password: does it work? =

Sync, yes (your site calls HelloAsso). Live notifications, no: HelloAsso must be able to reach your site over https. The twice-daily sync then takes over.

= Can I use the plugin in another language than the site? =

Yes. In **Members › HelloAsso connection › Options**, choose the language of the plugin's screens: site language (default), English, or one of the translations installed on your site.

= What happens if I delete the plugin? =

Your members stay saved, unless you ticked "Delete members and settings when the plugin is deleted". Your memberships stay on HelloAsso anyway.

= Is it compatible with the official HelloAsso plugin? =

Yes, both can be used together: their shortcodes are different.

== Screenshots ==

1. The list of members, synced from HelloAsso: up to date, expired, renewals coming soon.
2. The four-step HelloAsso connection guide, with the sync status and the plugin language.
3. A member record: contact details, membership history and answers to your form.
4. The "Upgrade to Pro" page, which presents the Pro version and its three yearly prices.
5. Pro version (not included in this plugin): the member area, as a member sees it after logging in with the link received by email.
6. Pro version (not included in this plugin): automatic renewal reminders, with the email template.

== Changelog ==

= 1.0.2 =
* Fewer messages in the admin: the Pro banner is removed, and the "connect your HelloAsso account" notice only appears on the Plugins screen.

= 1.0.1 =
* Membership end dates and birth dates no longer shift by one day on sites outside Europe (dates are read as HelloAsso writes them).
* Only membership forms are listed, even if HelloAsso returns another form type.
* Checked against the real HelloAsso sandbox: family orders, rolling year, extra donation, declined card, refund, live notifications.

= 1.0.0 =
* First stable release. Same features as 0.1.5, no functional change.

= 0.1.5 =
* Plugin language: the languages offered are those whose translation is installed on the site.
* Data received from HelloAsso is sanitized before it is saved; HTML output escaped everywhere.
* The "connect your HelloAsso account" notice can be dismissed for good.
* The HelloAsso API address can no longer be changed (it is always api.helloasso.com, or the HelloAsso sandbox).
* Unused code removed.

= 0.1.4 =
* The "Upgrade to Pro" page only presents the Pro version; its styles are loaded from the plugin's stylesheet.
* Translations are no longer bundled: they come from translate.wordpress.org.
* HelloAsso forms: size set by the stylesheet instead of inline styles.
* Readme: "External services" section.

= 0.1.3 =
* Translation updates.

= 0.1.2 =
* Plugin renamed: Kafé Memberships for HelloAsso (formerly HelloAsso Memberships). Nothing else changes: same settings, same data.

= 0.1.1 =
* Plugin Check: database table names passed as identifiers, inputs sanitized, direct file access blocked in every file.

= 0.1.0 =
* First version: HelloAsso forms in pages, member sync (API v5 and notifications), list of up-to-date members.
