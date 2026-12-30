=== Performant SEO Title Testing ===
Contributors: performantweb
Tags: seo, title tag, search console, ctr, ab testing
Requires at least: 6.8
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 0.1.0
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Try a new SEO title on a page and compare its click-through rate before and after, from your own Search Console. Honest about what that can't prove.

== Description ==

Performant SEO Title Testing applies a new title to one page or post, waits for Google to read it again, and compares that page's clicks and click-through rate with the rest of your site over the same days. You see the numbers, a plain verdict and what the result can't prove.

It changes only the page's title element (the one in the browser tab and search results), and only when you press the button for it. It reads your own Search Console through a Google service-account key you create. Nothing is sent to the plugin's authors, and the plugin stores no personal data about your visitors.

* Optional: an email to the site's administrator when a test finishes, off until you tick it.

== Frequently Asked Questions ==

= What happens when I delete the plugin? =

Deleting or deactivating the plugin removes its titles from your pages: each page goes back to the title your SEO plugin or WordPress gives it. Its stored titles stay in the database, and activating the plugin again shows them again.

Deleting the plugin also removes its data: its table of tests, its event log, its settings and the titles it stored. With "Keep data when the plugin is deleted" ticked, the tests, the event log and the stored titles stay, so they come back if you install the plugin again. Your Google key is deleted either way.

On a large network, run `wp performant-title cleanup --network` first: deleting the plugin cleans every site in one request, which can run out of time. If it is interrupted, run it again: each step can be repeated safely, so the run finishes the sites it did not reach.

= Does the plugin send email? =

Only if you tick "Email me when a test finishes" on the Tests tab. Then it sends one plain-text email per finished test to your site's administrator address (Settings → General), through your site's own mail: the verdict and a link to the result, nothing else.

= How do I get help? =

Open Tools → SEO Title Testing, press Copy under Copy diagnostics and paste the block in the support forum. It holds versions and counts, never your Google key, your pages' addresses or titles.

== External services ==

This plugin contacts Google Search Console only if you connect it with your own service-account key, and only when you ask: when you save the key, press Retry or pick a property on the Google tab, check a page for a test, press Check now or Check title on a test, when you press Show daily numbers on a finished test (that page's and the rest of the site's daily clicks and impressions for the test's dates, shown and not stored), when you press Find pages on the Tests tab (the site's pages with the most clicks in the last 28 days, shown and not stored), and while a title test you started runs. It sends the address of the page being tested, the name of your Search Console property and the dates being compared, and gets back counts of clicks and impressions, average positions and the time Google last crawled the page. Nothing is sent to the plugin's authors.

Service hosts: oauth2.googleapis.com (to exchange your key for a short-lived access token), www.googleapis.com (the Search Console API: your properties, clicks, impressions and positions, the pages with the most clicks for Find pages, and the daily clicks and impressions of a finished test's dates for Show daily numbers) and searchconsole.googleapis.com (one inspection of the tested page while a test waits for Google to crawl it, which returns the crawl time and a link to Google's report). The page's address and the property's name are sent; the crawl time and the link are stored with the test.

Google's terms of service: https://policies.google.com/terms

Google's privacy policy: https://policies.google.com/privacy

== Changelog ==

= Unreleased =
* Upgrades the plugin's table to database version 2 (a new `object_type` column; existing tests read `post`), and deleting the plugin also removes the applied titles of category and tag archives unless "Keep data" is ticked. Nothing you see changes yet.
* The plugin's table gains a `kind` column in the same database version 2 (existing tests read `title`), ready for meta description tests; deleting the plugin also removes applied descriptions unless "Keep data" is ticked. Nothing you see changes yet.
* You can test the title of a category, tag or other public taxonomy archive. The applied title shows on page 1 of the archive only.
* With Yoast SEO or Rank Math active, you can test a page's meta description instead of its title. Google often shows text of its own choosing, so the result says so.

= 0.1.0 =
* Adds "Email me when a test finishes" on the Tests tab, off by default: one plain-text email to the site's administrator address when a result is ready.
* The release zip leaves out the internal review notes in `docs/`.
* Fixes an upgrade being skipped: a site whose stored database version is behind now runs its migrations when it next loads the Tests tab, REST, WP-CLI or a new site.
* The Tests tab stays within 8 database queries of ours with 500 tests on a single site.
* You can test the posts page. Its applied title shows on page 1 of the posts page only; page 2 and later keep their own titles.
* Adds Find pages on the Tests tab: the site's pages with the most clicks in the last 28 days, from Search Console. It is shown, not stored, and makes one request to Google when you press it.
* Adds Show daily numbers on a finished test: a daily chart of the test's page and of the rest of the site, from Search Console. It is shown, not stored, and makes two requests to Google when you press it.
* On a phone, a test's numbers table scrolls inside its box instead of widening the page, and the tests list no longer draws the "Page" label over the page's name.
* Adds `wp performant-title list`, `show`, `check` and `restore` for the shell, with exit codes 0 (done), 1 (failed) and 2 (wrong argument).
* Deleting the plugin removes its data on every site, unless "Keep data" is ticked; the Google key is always deleted.
* Adds suggested privacy-policy text (Settings → Privacy → Policy Guide) naming Google Search Console.
* Adds the Google tab (Tools → SEO Title Testing → Google): step-by-step instructions for a service-account key, paste or choose the key, see which Search Console property it connected to, pick one when several match, Retry and Disconnect. The key is never shown.
* Check page shows the page's Search Console clicks and impressions for the last 14 and 28 days, and says when a test is unlikely to say anything. It sends the page address and dates to Google.
* A test's panel shows where it waits (waiting for Google, measuring), has Check now / Check title with progress and Cancel, and shows a finished result: the verdict, the numbers for the page and the rest of the site, the periods, and the limits.
* Adds the Log tab (Tools → SEO Title Testing → Log): every title applied, restored, kept or stopped, newest first, 50 a page, keeping the last 1,000 entries from the last 90 days. It shows the titles and the stop reason, never a user name.
