# SPEC: Performant SEO Title Testing

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-seo-title-testing` (free on WordPress.org when checked 2026-12-06; recheck before submission) |
| Status | draft |
| Category | search-growth |
| Last updated | 2026-12-19 |
| Minimum versions | WordPress 6.8, PHP 8.0 (factory `research/PRODUCTION_PROFILE.md`). Connecting Google also needs PHP's `openssl` extension; without it the Google tab says why and no test can start |
| Research | factory `research/performant-seo-title-testing.md` (figures of 2026-12-06), rechecked in §4 and §16 |
| Taste and defaults | factory [`design-guidance.md`](https://github.com/Performant-Web/factory/blob/main/design-guidance.md) |
| Prefix | `perftitle_` (options, hooks, table, post meta `_perftitle_title`); REST `performant-title/v1`; namespace `Performant\SeoTitleTesting`; CLI `wp performant-title` |

## 1. One-liner

Try a new SEO title on a page and compare its click-through rate before and after, from your own Search Console. Honest about what that can't prove.

(148 characters.)

## 2. The problem and who has it

A site owner wonders whether a better title would bring more clicks from Google. Searchers can't be split into two groups, so the only test one site can run is over time: change the title, wait, and compare. Done by hand that means a spreadsheet filled in from Search Console every day, and a comparison that is easy to misread: clicks move with the season, with Google's updates and with the page's position, whatever the title says.

| User | Job they hire it for | How they'll judge it |
| --- | --- | --- |
| Site owner or editor | "Did the new title get more of the people who saw the page in Google to click?" | A plain answer with the numbers behind it, and one click to keep the title or put the old one back |
| SEO consultant or agency | Try a title on a client's page without touching the client's SEO plugin settings | Nothing of the SEO plugin is edited; every title change is logged; the original comes back exactly |
| Developer | Know what the plugin does to the page | Only the text inside `<title>` changes, the same for every visitor and crawler; +0 queries |

## 3. Evidence: the pains we fix

Read on the dates in §16. The factory research file's review themes come from plugins that are not title-testing tools, so they are not used here.

| # | Pain (their words) | Source links | Our answer |
| --- | --- | --- | --- |
| P1 | Doing it by hand: a guide to testing page titles says to set up a spreadsheet and record impressions, clicks and CTR from Search Console each day | [How to SEO test Page Titles](https://seotesting.com/blog/seo-test-page-titles/) | The plugin fetches both periods itself when the test period is over and its numbers are final (F5). Nothing to record by hand |
| P2 | A before-and-after comparison misleads: it is "not a controlled test"; seasonality, Google updates and competitors' changes move the numbers; a lift "might look positive but be within normal variance" | [Pitfalls of DIY SEO testing](https://www.searchpilot.com/resources/blog/pitfalls-of-diy-seo-testing), [Interpreting your test results](https://support.seotesting.com/en/article/intepreting-your-test-results-h76zao/) | The page's change is compared with the change of every other page of the site over the same days, shown with a range, and given a verdict only when the rules of F5 allow one. The limits are printed with every result (Must never 1 and 2) |
| P3 | Google may not be showing the new title: it has to recrawl the page, which "may take a few days to a few weeks", and it builds the title link from several sources, not only `<title>`; "Google will make the final decision" | [Influencing your title links](https://developers.google.com/search/docs/appearance/title-link), [Yoast help](https://yoast.com/help/the-seo-title-output-for-the-plugin-doesnt-work-as-expected/) | The test period starts only after Google's own record says it crawled the page with the new title in place (F4). The result says that Search Console does not report which title was shown |
| P4 | The title on the page isn't the one that was entered: another plugin or the theme replaces it, or an old copy is still being served | [Yoast help](https://yoast.com/help/the-seo-title-output-for-the-plugin-doesnt-work-as-expected/) | After applying a title the plugin reads the page as a visitor would and checks the `<title>`; it checks again every day until the result is stored, and stops the test if the title is lost (F2, F4) |
| P5 | The tools for this job are elsewhere or paid. The two plugins on wordpress.org that offered SEO tests are closed (§4); the one active plugin that compares a change before and after keeps that in its paid version; a hosted service starts at $50 a month with no free plan | [ab-rankings-testing-tool](https://wordpress.org/plugins/ab-rankings-testing-tool/), [Trimtab SEO](https://wordpress.org/plugins/trimtab-seo/), [SEOTesting pricing](https://seotesting.com/pricing/) | The whole test runs inside WordPress with the owner's own Search Console connection: no account with anyone but Google, and nothing sent to us (§13) |

## 4. Competitors and our angle

Among the plugins found on wordpress.org on 2026-12-19, none with 1,000 or more active installs tests SEO titles against Search Console. The three nearest live plugins:

| Plugin | Active installs | Last updated | Rating | Does well | Falls short |
| --- | --- | --- | --- | --- | --- |
| [Trimtab SEO](https://wordpress.org/plugins/trimtab-seo/) | fewer than 10 | "1 week ago" on the page copy of 2026-12-11; version 0.26.15 | no reviews yet | Reads Search Console (clicks, impressions, CTR, position); connects with a service account among other ways; applies a title change with rollback, then re-reads the page to check the new title appears | The effect of a change (clicks, CTR and position before and after, compared with the whole site) is in its paid version. Requires WordPress 6.2 and PHP 7.4 |
| [Search Console](https://wordpress.org/plugins/search-console/) | 2,000+ | "1 year ago" (2025-07-16); tested up to WordPress 6.8.13, with wordpress.org's warning that it hasn't been tested with the latest 3 major releases | 4.5/5 (8: 7 five-star, 0, 0, 0, 1 one-star) | Shows Search Console data inside WordPress, with a box on each post and a comparison with the previous period in the posts table | No title tests. Requires WordPress 5.6 and PHP 5.6 |
| [Nelio A/B Testing](https://wordpress.org/plugins/nelio-ab-testing/) | 4,000+ | "3 days ago" on 2026-12-19; version 9.0.2 | 4.8/5 (99: 92, 0, 2, 1, 4; 5% are 1–2★) | Headline tests with conversion rates and confidence levels; free for 500 tested page views a month | Measures visitors on the site, not searchers: its page does not mention search engines or Search Console |

Closed on wordpress.org: [SEO A/B Split Testing](https://wordpress.org/plugins/ab-rankings-testing-tool/) (closed 2022-08-24, "Security Issue"), [polkadot-tiger](https://ja.wordpress.org/plugins/polkadot-tiger/) (SEO metadata A/B testing; suspended 2022-05-06) and [Title Experiments Free](https://sl.wordpress.org/plugins/wp-experiments-free/) (post-title tests by page views; closed 2025-01-07, "Security Issue").

**Our angle in one sentence:** the before-and-after title test people already run by hand, done inside WordPress with their own Search Console data, compared against the rest of the site, and never dressed up as more than it is.

**Parity with the closest competitor's free version.** Read from the wordpress.org pages on the dates in §16 (descriptions only; no plugin was installed). The closest is Trimtab SEO; rows of the other two follow it.

| Their free version | Ours | Where |
| --- | --- | --- |
| Reads clicks, impressions, CTR and position from Search Console | v0.1, for the tested page and for the rest of the site | F5 |
| Connects to Google with a service account | v0.1 | F1 |
| Connects with the owner's own OAuth client, or through a helper service run by the plugin's author | not doing: one way to connect, with no service in between | F1 |
| Nothing is written until the owner applies it | v0.1 | F2, Must never 3 |
| Each applied change keeps the previous value and can be rolled back | v0.1: the original title is recorded and comes back with one click | F6 |
| Re-reads the page after a change to check the new title appears | v0.1, and again every day of the test | F2, F4 |
| Findings: low click-through pages, queries in positions 8 to 20, cannibalisation, title and description length, duplicates, H1 and thin-content checks | not doing: an SEO audit is another product. The start form shows the chosen page's own recent clicks and impressions | F2 |
| Proposes rewritten titles by rules, and takes text written by an AI tool through a JSON export and import | not doing | Must never 4 |
| Reads Yandex Webmaster | not doing: v0.1 measures Google Search only | — |
| *Trimtab SEO (paid):* clicks, CTR and position before and after a change, compared with the whole site | v0.1, free | F5 |
| *Search Console:* a chart and tables of the site's Search Console data; a box on each post | not doing: the plugin shows numbers only for a test | — |
| *Search Console:* inserts the Search Console verification tag | not doing: the property must already exist | — |
| *Nelio A/B Testing:* headline tests measured by visitors on the site | not doing: that measures a different audience, with a script on the page | — |
| *Trimtab SEO:* findings (low click-through pages and others) | v0.2, in part: a list of the site's pages with the most clicks, numbers only, with no finding, advice or proposed title | F10 |
| *Search Console:* a chart of the site's Search Console data | v0.2: a daily chart for a finished test's page and for the rest of the site, drawn when the owner asks | F11 |

## 5. Search keywords

| Field | Value |
| --- | --- |
| Head keyword phrase (in the name) | SEO Title Testing |
| Tags (up to 5) | seo, title tag, search console, ctr, ab testing |
| Other phrases for the readme | seo title a/b testing; test title tags; how to improve ctr search console; seo split testing wordpress; click-through rate |

How these were chosen: "SEO title" is what Yoast SEO and Rank Math call the field; "title test" and "SEO test" are the words of the guides in §16. The readme uses "A/B testing" only to say what the plugin is not: it compares two periods, not two groups. Volumes were not measured (METHOD.md, known limits); "search console" names a product we work with (NAMING rule 4).

## 6. Must never

On top of STANDARDS §1. Checked against §4: none leaves the product worse than the nearest free plugins.

1. **Call a result a win, or say the title caused it.** The words "winner", "winning", "significant", "proven", "proves" and "guarantee" appear in no string and no readme line (a test greps for them). The only verdict texts are the six of F5. Every result shows the limits paragraph of F5, and every `higher`, `lower` or `unclear` result shows the range.
2. **Give a direction the numbers don't support.** "Higher" or "Lower" is shown only when no earlier line of the F5 verdict table matches: with too little data, or a page whose position moved, no direction is stated.
3. **Change a title the owner didn't ask for.** A title is applied or removed only inside the request of the owner's Start or Restore (button or WP-CLI). No schedule, background job or other hook changes a title; when the plugin stops a test by itself, the test title stays until the owner chooses. Every change is written to the log (F7).
4. **Write a title.** The plugin never suggests, generates or rewrites title text, by rules or by AI (STANDARDS N5). The test title is exactly what the owner typed.
5. **Edit another plugin's data.** No write to Yoast SEO's or Rank Math's post meta or options (STANDARDS N9). The title is set through the documented filters of §9 only.
6. **Show search engines a different title from visitors.** The override reads nothing about who is asking: no user agent, cookie, IP address or login state. Google's testing guidance treats showing Googlebot something else as cloaking. A test asserts that a logged-out request and one with Googlebot's user agent get the same `<title>`.
7. **Contact anything before the owner asks.** Activation makes no request. The only hosts ever contacted are the site itself, `oauth2.googleapis.com`, `www.googleapis.com` and `searchconsole.googleapis.com`, and only after the owner saves a key or starts a test (outbound-request test, STANDARDS N4).
8. **Send the Google key anywhere but Google, or show it.** The private key is used only to sign the token request to `https://oauth2.googleapis.com/token`, a fixed address: the `token_uri` inside an uploaded key file is checked, never followed. The key is never printed, exported, logged or put in Copy diagnostics; the screen shows only the service account's address.
9. **Do unbounded work** (STANDARDS N8). One test is open at a time; the daily check makes at most 10 outside calls in a run (F4); the table and the log have row caps (§9).

**v0.3 meta description tests (F13).** These lines extend 5 and 6 to the meta description:
- Never write the description into Yoast SEO's or Rank Math's post meta or options; it is set through `wpseo_metadesc` and `rank_math/frontend/description` only, and the kept description is shown with a Copy button, never written to the SEO plugin.
- Never show search engines a different description from visitors: the description callback reads nothing about who is asking, and a test asserts that a logged-out request and one with Googlebot's user agent get the same `<meta name="description">`.

## 7. Scope

| Capability | In v0.1 |
| --- | --- |
| Connect the owner's own Search Console property | with the owner's Google service-account key, read-only |
| Test a new `<title>` on one published post, page or other public post type | one open test at a time; periods of 14 or 28 days |
| Apply the title alongside Yoast SEO, Rank Math or no SEO plugin, and check it shows | yes; checked on Start and every day until the result is stored |
| Wait for Google to crawl the page before counting | yes |
| Result: the page's click-through rate before and after, against the rest of the site, with a range and a plain verdict | yes |
| Keep the test title or restore the original, with a log of every title change | yes |
| WP-CLI, Copy diagnostics, Site Health info | yes |

The plugin does the whole job for one site: one honest title test after another. All of it is free: no account, no card, nothing sent to us.

**Not doing (v1), and why:**
- **Several tests at once:** later. The comparison group is every other page of the site, so a second test running in it would blur the first.
- **Splitting searchers, or alternating the two titles day by day:** not possible. Everyone sees the same page, and Google needs "a few days to a few weeks" to notice each change.
- **Tests across groups of similar pages (split tests):** another product. The guides in §16 describe it for sites with large groups of similar pages.
- **Meta description tests:** later; the title is the smaller, clearer first step.
- **Changing `og:title`, the Twitter title, the H1 or structured data:** v0.1 changes the `<title>` element only, and the result says so.
- **Term archives, the posts page, date and author archives:** later; v0.1 tests posts of public post types (the static front page included).
- **Writing the kept title into the SEO plugin's own field:** not doing (Must never 5). The screen shows the kept title with a Copy button.
- **Ending a test and restoring the title on a date, without a click:** later; in v0.1 every title change is the owner's click.
- **Finding which pages to test, charts, email when a test finishes:** later.
- **Sign in with Google (one-click connect):** v0.1 connects with the owner's own key, so no service of ours sits in between.
- **Other search engines:** later; each needs its own account and API.

Several of these **later** items were since answered: the posts page, finding pages and charts are v0.2 (below), and the rest were answered in #174; the table under "Not in v0.2" gives each answer and wins over "later" here.

### In v0.2

v0.2 is built from the **later** items above that fit §6 Must never and need no new outside host, no new Composer or npm dependency and no new personal data. v0.1 text above is unchanged; where a v0.2 feature changes what a v0.1 line says, the feature says so. Issues for v0.2 do not wait for the v0.1 release (Mike, 2026-12-25).

| Capability | In v0.2 | Where |
| --- | --- | --- |
| **v0.2** Test the page set as the posts page | yes, the one post meta and the one filter of v0.1; page 1 of it only | F9 |
| **v0.2** Find which pages to test | a list of the site's pages with the most clicks in the last 28 days, one Google call when the owner presses the button, nothing stored | F10 |
| **v0.2** Charts | a daily chart of a finished test's page and of the rest of the site, one pair of Google calls when the owner opens it, nothing stored | F11 |

**Not in v0.2, and not written in this SPEC.** Each is a decision for the owner of the product. Mike accepted the recommendations in #174 (2026-12-30 10:46 Toronto) and the lead confirmed them item by item (10:55 Toronto):

| Later item | Answer | Why, in short |
| --- | --- | --- |
| Several tests at once | **later**: not doing until the first users ask | a second test in the comparison group would blur the first |
| Ending a test and restoring the title on a date, without a click | **not doing** | breaks Must never 3 (no title change without the owner's click) |
| Email when a test finishes | **v0.3**: one plain-text email by `wp_mail` to the site's administrator address when a result is stored; a tickbox on the Tests tab, off by default; the verdict line and a link to the result, no other test numbers | tests run 14 or 28 days; email from the site needs the owner's decision (keep list) |
| Other search engines | **not doing** in the next version; if users ask, one engine per version, each its own SPEC change | each needs its own account, host and API |
| Term archives | **v0.3**, with its own uninstall review in the SPEC change: F12 (§8), §14 | needs term meta (§14) |
| Date and author archives | **not doing** | no object holds the title; author addresses carry usernames (personal data) |
| Meta description tests | **v0.3**, on sites with Yoast SEO or Rank Math only, through `wpseo_metadesc` and `rank_math/frontend/description`; with no SEO plugin the test is not offered: F13 (§8) | §15.9 |

None of the **later** or **not doing** items is built in v0.2. Open questions 7 and 8 (§15) belong to v0.2.

## 8. User flows and acceptance criteria

Each flow says where its code lives (namespace `Performant\SeoTitleTesting`, under `src/`), its empty and error states, and what it leaves out. Capability for every screen, route and action: `manage_options` (filter `perftitle_capability`). v0.1 is done when every box is ticked.

**Build order.** Milestone 1: `Lifecycle`, the table, the title lab (§12), `Title\Store`, `Title\Override`, `Title\Reader`, F3, and F2 and F6 with Google stubbed as connected. Milestone 2: F1 and the Google half of F2 (the preview numbers). Milestone 3: `Periods`, `Verdict`, the daily check, F4 and F5. Milestone 4: F7, the status header, WP-CLI, Copy diagnostics, the multisite suite. Open questions 1, 2 and 5 touch milestone 1; 6 touches milestone 2; 3 and 4 touch milestone 3.

**Words used below.**
- *The page*: the one post being tested, at its permalink. *The title* always means the text of the page's `<title>` element, not the post's headline.
- *Normalised*: HTML entities decoded, every run of whitespace replaced by one space, and the ends trimmed. Two titles are *the same* when their normalised texts are equal, compared exactly (case counts).
- *Applied title*: the title held in the post's meta `_perftitle_title`. The meta value is an array of two keys, `post_id` (the post it was written for) and `title`; it counts only when `post_id` is the ID of the post it is on, so a copy made by a plugin that copies posts or translations is ignored. While a post has an applied title, the plugin puts it in the page's `<title>` (F3).
- *Original title*: the page's normalised title as read just before a test title was applied.
- *A day* is a calendar day in Pacific time (`America/Los_Angeles`), the time zone of Search Console's dates. *Today* is the current Pacific date.
- *N*: the test's length in days, 14 or 28.
- *Start day*: the day the test title was applied. *Baseline period*: the N days ending the day before the start day.
- *Crawl day*: the day of the crawl by Google that the plugin first finds dated after the page was seen showing the test title. *Test period*: the N days starting the day after the crawl day. The days from the start day to the crawl day belong to neither period.
- *The rest of the site*: every other page of the connected Search Console property, taken together.
- *Running*: a test in state `unconfirmed`, `waiting` or `measuring`. *Open*: a test whose `decision` is empty. A running test is always open.
- *The daily check*: the background job of F4. *The status header*: the coloured line above the tabs (F8).

**Test states.** Stored in `state`; the label is what the screen shows.

| `state` | Shown as | When |
| --- | --- | --- |
| `unconfirmed` | Title not showing yet | the test title is applied, and the page read as a visitor does not show it yet |
| `waiting` | Waiting for Google to re-read the page | the page shows the test title; Google has not crawled it since |
| `measuring` | Measuring | Google has crawled it; the test period is not over, or its numbers are not final |
| `finished` | Finished | the result is stored |
| `stopped` | Stopped | the test ended without a result; `stop_reason` says why |

| `stop_reason` | Shown as | Set by |
| --- | --- | --- |
| `owner` | Stopped by you | Restore on a running test (F6) |
| `page-gone` | The page is no longer published | the daily check, or the post's deletion |
| `url-changed` | The page's address changed | the daily check |
| `title-lost` | The page stopped showing the test title on <date> | the daily check |
| `disconnected` | Google was disconnected | Disconnect (F1) |
| `deactivated` | The plugin was deactivated during the test | activation (§14) |

Whenever a test becomes `stopped`, for any reason, `finished_at` is set to that moment; the <date> of `title-lost` is its Pacific day. `decision` is empty, `kept` or `restored`. `applied` is 1 on the one test, if any, whose test title is the post's applied title now.

**F1 Connect Google.** Code: `Google\Credentials`, `Google\Token`, `Google\Property`, the Google tab of `Admin\Screen`. The tab explains, in numbered steps with the exact names of Google's screens, how to create a service account and key in the owner's own Google Cloud project, switch on the Search Console API, and add the account's address as a user of the property in Search Console. The owner then pastes or uploads the JSON key (16 KB at most). On save, in this order:
1. The file is checked: `type` is `service_account`; `client_email` and `private_key` are present; `token_uri` equals `https://oauth2.googleapis.com/token`. Otherwise it is refused with the reason, and nothing is stored or requested.
2. A token is requested (JWT, RS256, scope `https://www.googleapis.com/auth/webmasters.readonly`). If Google refuses or can't be reached, nothing is stored, and the message says which: "Google rejected this key (it may have been deleted or disabled)" or "Could not reach Google: <error>".
3. The key is stored in the option `perftitle_google_key` (autoload off) and the token cached in a transient for 55 minutes.
4. The properties are listed (`GET https://www.googleapis.com/webmasters/v3/sites`). A property matches the site when it is `sc-domain:<d>` and the home URL's host is `<d>` or ends in `.<d>`, or when it is a URL-prefix property and the home URL with a trailing slash starts with it (scheme and host compared exactly: `www` and non-`www`, `http` and `https` are different). One match: chosen. A domain property and prefix properties: the domain property is chosen (the longest domain when several match). Several prefix properties and no domain property: the owner picks from a list, and the pick must be one of the matching properties. None: "This key can't see a Search Console property for <home URL>. In Search Console → Settings → Users and permissions, add <client_email>." with a Retry button; the key is kept. A 403 here saying the API is disabled: "The Search Console API is not switched on in your Google project", with Retry; the key is kept. Any other failure of this call (a timeout, 5xx, 401): "Could not reach Google: <error>", with Retry; the key is kept. Retry repeats step 4, storing a single match the same way. The outcome of the latest step 4 (the message's code with its values, or the matching properties offered for a pick) is stored in `perftitle_state`; rendering the tab reads it from there and never asks Google.

There are three connection states: *no key*; *key saved* (a key and no property yet); *connected* (a key and a property). Only *connected* allows a test to start. When the owner picks a property, the list is fetched from Google again and the choice must be on it. While a key is stored the tab offers no upload: in *key saved* it shows the stored outcome of step 4 (the message or the pick list) with Retry and Disconnect, in *connected* only Disconnect. To use another key or another property the owner disconnects first; `POST /google/key` answers 409 `perftitle_has_key` while a key is stored, and `POST /google/property` answers 409 `perftitle_connected` when *connected*. Disconnect asks for confirmation when a test is running, then deletes the key, the property, the token and the stored outcome of step 4; a running test becomes `stopped` with reason `disconnected` (a running check is cancelled and gives way, F4), and its title stays applied until the owner chooses (F6). Stored results are kept. Out of scope: creating the Google project for the owner; signing in with a Google account.
- [ ] Given a valid key with access to the site's property, when it is saved, then the tab shows "Connected as <client_email> to <property>" and the key appears nowhere.
- [ ] Given a file that isn't a service-account key, or whose `token_uri` is another host, then it is refused with the reason and nothing is stored or requested.
- [ ] Given the lab's token endpoint refuses the key, then nothing is stored and the first message of step 2 is shown.
- [ ] Given a home URL of `https://www.example.com` and only the prefix property `https://example.com/`, then no property matches and the "can't see" message is shown; with `sc-domain:example.com` it matches.
- [ ] Given two matching prefix properties, then the owner is asked, and the choice is stored in `perftitle_google_property`.
- [ ] Given `openssl` is missing, then the tab says so and offers no upload.
- [ ] Given the state is *connected*, when a key is posted to `POST /google/key`, then the answer is 409 `perftitle_has_key`, the stored key and property are unchanged and no request went to Google.
- [ ] Given a test in state `measuring`, when the owner confirms Disconnect, then the options `perftitle_google_key` and `perftitle_google_property` and the token transient are gone, the test is `stopped` with reason `disconnected`, its post meta is unchanged, and a later daily check makes no request to Google.

**F2 Start a test.** Code: `Tests\Starter`, `Title\Reader`, `Title\Store`, `Tests`, the Tests tab of `Admin\Screen`. The form "New test" has three fields: the page's address (or a post ID), the test title, and the length (14 days, the default, or 28). It works in two steps.

*Step 1, Check page* (`POST /tests/preview`). In this order, stopping at the first refusal:
1. The address is resolved with `url_to_postid()`; the home URL resolves to the static front page. Refused with "This address is not a published post or page of this site" (400 `perftitle_bad_page`) when: nothing is found; the post's status isn't `publish`; its post type isn't public or is `attachment`; it has a password; it is the page set as the posts page; or, with WooCommerce active, it is the shop page (`wc_get_page_id( 'shop' )`).
2. `Title\Reader` requests the permalink as a logged-out visitor (`wp_safe_remote_get`, no cookies, `redirection` 0, 10-second timeout, the first 512 KB of the body, user agent `PerformantSeoTitleTesting/<version>`) and reads: the status code, the first `<title>` element, `<meta name="robots">` and `<meta name="googlebot">`, and `<link rel="canonical">`. Refused (502 `perftitle_fetch_failed`) with "This site could not read its own page: <error or status code>" and the fix "Site Health → Status → loopback requests" when the request fails or the answer isn't 200; with "The page has no `<title>` element" when none is found. Refused (400 `perftitle_not_testable`) with "This page asks search engines not to index it" when a robots tag has `noindex` or `none`, and with "This page names another address as its canonical: <address>. Search Console counts its clicks under that address" when the canonical differs from the permalink after lower-casing scheme and host and ignoring one trailing slash.
3. If the state is *connected*, one Search Analytics call (F5, the page query, grouped by `date`, the 28 days ending yesterday, final data only) gives the page's clicks and impressions for the last 14 and the last 28 of those days. A failure here refuses nothing: the numbers read "Search Console numbers unavailable: <reason>".

The form then shows: the original title; the two pairs of numbers; and, when the clicks for the chosen length are under 10, "This page had <n> clicks in the last <N> days. A result needs at least 10 clicks in each period, so this test is unlikely to say anything." The owner may start anyway.

*Step 2, Start test* (`POST /tests`). In this order:
1. The refusals of step 1.1, then: not *connected* (409 `perftitle_not_connected`, "Connect Search Console first", linking to the Google tab); another test is open (409 `perftitle_test_open`, "Test #<id> is still open. Keep or restore its title first"); the page's title was changed by this plugin too recently (409 `perftitle_too_soon`, "This page's title last changed on <date>. A new <N>-day test can start on <date>, when its baseline has one title throughout"). *Too recently* means: the day of the latest `started_at`, or of the latest `decided_at` with decision `restored`, among earlier tests of the same post, is on or after the baseline period's first day.
2. The test title is passed through `sanitize_text_field` and normalised. Refused (400 `perftitle_bad_title`) when it is empty or longer than 255 characters.
3. `Title\Reader` reads the page as in step 1.2, with the same refusals. The normalised title it finds is the original title (cut to 1,000 characters). Refused (400 `perftitle_same_title`, "The test title is the same as the title the page has now") when the two are the same.
4. The table is trimmed to its cap, or the start is refused with 409 `perftitle_full` (§9). The row is written: state `unconfirmed`, `applied` 1, `started_at` now, the baseline period's dates. If the post already has an applied title (kept from an earlier test), that test's id goes in `prior_test_id` and its `applied` becomes 0.
5. `Title\Store` writes the post's ID and the test title to the post's meta `_perftitle_title`, recounts the option `perftitle_applied`, calls `clean_post_cache()` for the post, and logs the change (F7).
6. `Title\Reader` reads the page once more. If its title is the same as the test title: state `waiting`, `seen_at` now. If not, the state stays `unconfirmed`. If this read fails (a missing `<title>` included), the state stays `unconfirmed`, `last_error` holds the error and `fail_count` stays 0. Whenever a read finds a title that is not the test title, that title goes in `found_title` (cut to 1,000 characters); a read that finds the test title clears it.
7. The daily check is scheduled (F4). The answer is 201 with the test.

An `unconfirmed` test shows: "The page still shows '<`found_title`>'. Either a page cache is serving an old copy (clear the cache for this page), or the theme or another plugin sets the title after this plugin does. Press Check title when it is fixed, or Restore to give up." Check title is `POST /check` (F4).

Empty state of the Tests tab: "No tests yet. A test changes one page's title, waits for Google to re-read the page, then compares <N> days of Search Console numbers with the <N> days before." with the form below it (and "Connect Search Console first" in place of the form's button while not *connected*). Out of scope: choosing a page from a list or a search box; testing several pages; scheduling a start.
- [ ] Given a published post whose page shows "Old Title – Site", when the owner checks the page and starts a 14-day test with "New Title", then a row exists with `original_title` "Old Title – Site", `test_title` "New Title", `length_days` 14 and state `waiting`; the post's meta `_perftitle_title` holds that post's ID and "New Title"; a logged-out request for the page has `<title>New Title</title>`; and exactly three requests to the site itself were made across the two steps, plus one to Google in step 1.
- [ ] Given a start on 2026-03-02 (Pacific) with N 14, then `baseline_start` is 2026-02-16 and `baseline_end` is 2026-03-01.
- [ ] Given a draft, a password-protected post, an attachment, the posts page, the WooCommerce shop page, or an address on another host, then step 1 answers 400 `perftitle_bad_page` and nothing is stored or requested.
- [ ] Given a page with `<meta name="robots" content="noindex">`, or with a canonical pointing to another post, then step 1 answers 400 `perftitle_not_testable` with the matching text.
- [ ] Given the lab's page cache serving the old HTML, when a test is started, then the state is `unconfirmed`, `found_title` holds the old title, the status header is amber, and the row shows the text above with that title.
- [ ] Given an open test, when a second is started, then the answer is 409 `perftitle_test_open` and no meta changes.
- [ ] Given a test on the same post restored on 2026-03-20, then a 14-day test is refused on 2026-04-03 with the date 2026-04-04, and accepted on 2026-04-04.
- [ ] Given a test restored on 2026-03-20, then Delete answers 409 `perftitle_too_recent` on 2026-04-17 and deletes the row on 2026-04-18.
- [ ] Given a test title of 256 characters, or one that is only spaces, then 400 `perftitle_bad_title`; given `Fish & <b>Chips</b>  "today"`, then the stored title is `Fish & Chips "today"` and the page's `<title>` holds exactly that text, with `&` written as `&amp;` and no `<b>` element.
- [ ] Given the preview's page had 4 clicks in the last 14 days, then the form shows the "unlikely to say anything" line with 4 and 14, and Start still works.

**F3 The title on the page.** Code: `Title\Override`. On front-end requests, and only when the autoloaded option `perftitle_applied` is above 0, one callback is added at priority 999 to three filters: WordPress's `pre_get_document_title`, Yoast SEO's `wpseo_title` and Rank Math's `rank_math/frontend/title`. The callback returns its input unchanged unless `is_singular()` is true and the queried post has a non-empty applied title (a meta value whose `post_id` differs from the queried post's ID is ignored); then it returns the applied title. On `pre_get_document_title` the value is returned through `esc_html()`, because WordPress prints a short-circuited title as it is; on the other two filters see §15.2. The applied title is read with `get_post_meta()`, which WordPress has already loaded for the queried post, so the page costs no extra query. Nothing else on the page changes: not the headline, `og:title`, the Twitter title, structured data, feeds or the REST API. Out of scope: themes that print their own `<title>` without `title-tag` support, and any other plugin that replaces the title later: on such a site the page never shows the test title and the test stays `unconfirmed` (F2).
- [ ] Given no SEO plugin and a block theme, given Yoast SEO active, and given Rank Math active: when a test title is applied, then the page has exactly one `<title>` and its text is the test title.
- [ ] Given a test title is applied to post A, then post B, the home page, archives and feeds have the titles they had before.
- [ ] Given a request for post A logged out, one logged in as an administrator, and one with the user agent `Googlebot`, then all three get the same `<title>` (Must never 6).
- [ ] Given `perftitle_applied` is 0, then none of the three filters has our callback; given it is 1, a front-end page adds 0 queries of ours, with or without an applied title on that page.
- [ ] Given the applied title is removed, then the next request shows the title the SEO plugin or WordPress gives the page.
- [ ] Given post A has an applied title and a plugin that copies posts copies all of A's post meta to a new post C, then C's page shows the title the SEO plugin or WordPress gives it, and C appears nowhere on our screen.

**F4 The daily check.** Code: `Jobs\DailyJob` on CORE C5, `Title\Reader`, `Google\Client`, `Periods`. A recurring job, once every 24 hours, exists only while a test is running; with none running there is no schedule and no cost. "Check now" and "Check title" on the screen (`POST /check`) and `wp performant-title check` run the same steps at once. One check runs at a time: starting a second answers 409 `perftitle_busy`. Cancel stops it between steps. For the running test, the steps run in this order, each as one batch with at most two outside calls of 10 seconds each; a step that ends the run says so.

*The owner's action wins.* A run's steps are spread over several requests, so the owner can press Restore (F6) or Disconnect (F1) while one is under way. Two rules keep the owner's choice: (a) each step starts by reading the test's row again, and ends the run if the test is no longer running or its `state` is not the one the previous step left; (b) every write the run makes to the row is one `UPDATE … WHERE id = <id> AND state = <the state read at the start of that step>`, and if it changes 0 rows the run ends there. A run ended by either rule writes nothing more: no state, no counter, no `last_error`, no `last_checked`, no log entry. Restore and Disconnect also cancel a check that is under way, as Cancel does. Their own write of `stopped` is conditioned the other way (`WHERE state IN ('unconfirmed', 'waiting', 'measuring')`), so a test the run finished a moment earlier keeps its result. The daily check never writes post meta, so the title on the page is only ever the one the owner's last action left.

1. *Page.* If the post's status isn't `publish`, it has a password, or its post type is no longer public: `stopped`, `page-gone`; the run ends. If `get_permalink()` differs from the stored `url`: `stopped`, `url-changed`; the run ends.
2. *Title.* `Title\Reader` reads the page. The read fails only when the request fails, the answer isn't 200, or the page has no `<title>`: then the run fails and the state is unchanged. The robots and canonical refusals of F2 step 1.2 apply only before a start; during a test they are not checked. `found_title` is written as in F2 step 2.6. This step runs on every check until the result is stored, also after `test_end` while the plugin waits for final numbers: checks are a day apart, so a title found lost after `test_end` may have gone before it, and the test is stopped all the same. If the title is the same as the test title: an `unconfirmed` test becomes `waiting` with `seen_at` now. If it is not: an `unconfirmed` test stays so and the run ends; a `waiting` or `measuring` test becomes `stopped`, `title-lost`, and the run ends.
3. *Crawl* (state `waiting` only). One URL inspection of the page (`POST https://searchconsole.googleapis.com/v1/urlInspection/index:inspect` with `inspectionUrl`, `siteUrl`, `languageCode: en-US`). `inspect_link` is stored from `inspectionResultLink`. If `indexStatusResult.lastCrawlTime` is later than `seen_at`: `crawl_at` is stored, `test_start` is the day after the crawl day, `test_end` is `test_start` plus N − 1 days, and the state becomes `measuring`. Otherwise the run ends.
4. *Ready?* (state `measuring`). If today is not after `test_end`, the run ends. Otherwise the finality call of F5; if it says the test period has incomplete days, the run ends.
5. *Numbers.* The four calls of F5, in two batches of two.
6. *Result.* `Verdict` computes and stores the result; the state becomes `finished`, `finished_at` is set, and the schedule is removed.

Every stop by the plugin leaves the applied title in place (Must never 3), removes the schedule, and writes a log entry.

*Failed runs.* A run *fails* when it ends on a failed read in step 2 or on any answer from Google other than 200 in steps 3 to 5 (after the run's one 401 retry). A failed run adds 1 to `fail_count` and sets `last_error`. A run cancelled with Cancel changes neither `fail_count` nor `last_error`; a run ended by the owner's action writes nothing (above). Every other run sets `fail_count` to 0 and clears `last_error`: one that reaches the end of its steps, one that ends because there is nothing to do yet (the title is not showing, no new crawl, the period is not over or not final), and one that stops the test. Completing an earlier step does not reset the count. Every run except one ended by the owner's action sets `last_checked` when it ends.

A `waiting` row shows: "Waiting for Google to re-read the page (<n> days). Google says this may take a few days to a few weeks. You can ask for it sooner: Open in Search Console, then Request indexing." The link is `inspect_link`, shown once it is known. A `measuring` row shows "Google re-read the page on <crawl day>. Measuring <test_start> to <test_end>; the result follows a few days later, when Search Console's numbers are final."

Calls to Google go through CORE C7 with C7's own retries set to 0; C7 writes one event-log entry per call (host, status, milliseconds; never the key or the token). A token older than 55 minutes is renewed before the run's first Google call, and at no other point of the run; a token that expires later in the run gets a 401, which uses the run's one retry. So a run makes at most 10 outside calls: 1 to the site, 1 token, 1 inspection, 5 Search Analytics calls, and the 401 retry's new token and repeated call. Requests to the site itself use `wp_safe_remote_get` directly and write an entry only when they fail.

| Answer from Google (steps 3 to 5) | Test | Run |
| --- | --- | --- |
| 200 | as the step says | continues |
| 400 on the inspection | unchanged; `last_error` "Google says this address isn't part of the connected property" | fails |
| 400 on a Search Analytics call | unchanged; `last_error` holds the first 200 characters of Google's message | fails |
| 401 | — | the first 401 of the run: the token is discarded, a new one requested and the call repeated once. A second 401 in the same run, on any call, is treated as 403 |
| 403, or a new token is refused | unchanged; `last_error` "The key no longer has access to this property" | fails; status header red with that text and the F1 fix |
| 429 | unchanged; `last_error` "Google's limit for this property is used up for now" | fails; status header amber: "Google's limit for this property is used up for now. The check runs again tomorrow." |
| 5xx, timeout, connection error, the token address can't be reached, any other answer | unchanged; `last_error` holds the code or error | fails |

Nothing is retried inside a run: the next daily check, or Check now, starts again at step 1. When `fail_count` reaches 3 the status header turns amber (F8).

The preview's one Google call (F2 step 1.3) is not a run. A 401 gets the same single retry; any other failure gives "Search Console numbers unavailable: <reason>" and changes no test, no `fail_count` and no header condition, except that a 403 sets the red header as above.

Days keep counting while checks fail; a late check loses nothing, because the periods are fixed dates.
- [ ] Given a test with `seen_at` 2026-03-02T18:00Z and the lab's inspection answering `lastCrawlTime` 2026-03-04T10:00:00Z, when the daily check runs, then `crawl_at` is stored, `test_start` is 2026-03-05, `test_end` is 2026-03-18 and the state is `measuring`.
- [ ] Given `lastCrawlTime` earlier than `seen_at`, or absent, then the state stays `waiting` and exactly one request went to Google in that run (plus a token request if the token was older than 55 minutes).
- [ ] Given a `measuring` test whose page now shows another title, then the state is `stopped` with reason `title-lost`, the post meta is unchanged, and no request went to Google in that run.
- [ ] Given the tested post is moved to the trash, then the next check sets `stopped`, `page-gone`; given its slug is changed, `stopped`, `url-changed`.
- [ ] Given each line of the answer table from the lab, then the test and the run behave as that line says, and `fail_count` is 1 after each line that fails and 0 after the 200 line and after a 401 followed by 200.
- [ ] Given a `waiting` test and the lab's inspection answering 500 on three checks in a row, then `fail_count` is 1, then 2, then 3, although steps 1 and 2 succeeded in each run; after the third the status header is amber: "The daily check has failed 3 times: 500". Given the fourth check's inspection answers 200 with no new crawl, then `fail_count` is 0, `last_error` is empty and that header line is gone.
- [ ] Given a `measuring` test whose page read times out, then the state is unchanged, `fail_count` is 1 and no request went to Google; given the lab's 403 during Check page, then the status header is red and the running test's `fail_count` is unchanged.
- [ ] Given no running test, then no scheduled job of ours exists; given a test becomes `finished` or `stopped`, then the schedule is gone in the same run.
- [ ] Given a check is running, when Check now is pressed, then 409 `perftitle_busy`.
- [ ] Given a `waiting` test and the lab holding the run after step 2's read of a page that shows another title, when the owner confirms Restore and the run then continues, then the test is `stopped` with reason `owner` (not `title-lost`), `decision` `restored`, `last_checked` and `fail_count` are what they were before the run, and the log has exactly two entries for it: `applied`, `restored`.
- [ ] Given a `measuring` test and the lab holding the run after step 5's number calls, when the owner confirms Disconnect and the run then continues, then the test is `stopped` with reason `disconnected`, `verdict` and `diff` are null, and no further request went to Google.
- [ ] Given a `measuring` test whose period is over, a token older than 55 minutes, and the lab answering 401 to the first number call, then the run makes exactly 9 outside calls and the test is `finished`; given a second 401 in that run, then the run fails with the 403 text and makes no further call.

**F5 The numbers and the verdict.** Code: `Google\Client`, `Periods`, `Verdict`. All Search Analytics calls are `POST https://www.googleapis.com/webmasters/v3/sites/<siteUrl, URL-encoded>/searchAnalytics/query` with `type: web`.

| Call | Body | Used for |
| --- | --- | --- |
| Finality | `startDate` `test_start`, `endDate` `test_end`, `dimensions: ["date"]`, `dataState: "all"`, no filter | the test period has incomplete days when the answer's `metadata.first_incomplete_date` exists and is on or before `test_end` |
| Page, baseline | `startDate` `baseline_start`, `endDate` `baseline_end`, no dimensions, a filter `page` `equals` the test's `url` | one row: clicks, impressions, position |
| Page, test | the same for `test_start` to `test_end` | one row |
| Rest, baseline | as "Page, baseline" with the operator `notEquals` | one row: clicks, impressions |
| Rest, test | as "Page, test" with `notEquals` | one row |

`dataState` is left out of the four number calls, so they return final data only. An answer with no rows counts as 0 clicks and 0 impressions. Clicks and impressions are stored as whole numbers, positions to two decimals.

*The method.* Write `p_b` and `p_t` for the page's click-through rate (clicks ÷ impressions) in the baseline and test periods, `r_b` and `r_t` for the rest of the site's, and `I` for each cell's impressions. The **adjusted difference** is `d = (p_t − p_b) − (r_t − r_b)`: how much more the page's rate changed than the rest of the site's did over the same days (a difference in differences). Its standard error is `SE = √( p_b(1−p_b)/I_pb + p_t(1−p_t)/I_pt + r_b(1−r_b)/I_rb + r_t(1−r_t)/I_rt )`, the textbook standard error of a difference of proportions extended to four cells, and the **range** is `d ± 1.96 × SE`, a 95% interval. `d` and the two ends of the range are stored as fractions and shown in percentage points to one decimal.

The verdict is the first matching line:

| # | `verdict` | Shown as | When | Text under it |
| --- | --- | --- | --- | --- |
| 1 | `no-data` | No Search Console data for this page | the page has 0 impressions in the baseline period or in the test period | "Search Console has no numbers for <url> in <the period>. It counts clicks under the address Google treats as canonical." |
| 2 | `too-little` | Too little data to say | any of the four cells has fewer than 10 clicks, or its `impressions − clicks` is under 10 | "The page had <clicks> clicks from <impressions> impressions before and <clicks> from <impressions> after. A comparison needs at least 10 clicks in each period, for the page and for the rest of the site." When it is the rest of the site that falls short, its two pairs of numbers are shown instead of the page's. |
| 3 | `position-moved` | The page's position changed, so the titles can't be compared | the page's average position in the two periods differs by 1.0 or more (filter `perftitle_position_tolerance`), compared in hundredths as integers: `abs(round(a × 100) − round(b × 100)) >= round(tolerance × 100)` | "Average position went from <x.x> to <y.y>. Click-through rate depends on position far more than on the title." |
| 4 | `higher` | Higher click-through rate with the test title | the low end of the range is above 0 | "<d> points higher than the rest of the site's change (range <low> to <high>)." |
| 5 | `lower` | Lower click-through rate with the test title | the high end of the range is below 0 | "<d> points lower than the rest of the site's change (range <low> to <high>)." |
| 6 | `unclear` | No clear difference | otherwise | "The range runs from <low> to <high> points, so it includes no change at all." |

For verdicts 1 and 2 no `d` or range is computed or shown. For `position-moved` they are computed and stored, and not shown: a range would state a direction (Must never 2).

*Rounding.* Positions are rounded to two decimals, and `d` and the two ends of the range to four, each with PHP's `round()`, before anything is compared; every rule of the table uses those stored values, so a verdict can be recomputed from its row. The two ends are computed from the unrounded `d` and SE (`round(d_raw − 1.96 × SE_raw, 4)` and `round(d_raw + 1.96 × SE_raw, 4)`), and only then rounded. A low end stored as 0.0000 is not above 0. *Showing points:* a stored fraction is turned into a whole number of ten-thousandths `n` (0.0190 gives 190), and the points to one decimal are `n` divided by 10, rounded half away from zero in integer arithmetic (`intdiv(abs(n) + 5, 10)`, with `n`'s sign put back); no floating-point rounding is used for display. A value that comes out as 0.0 is printed `0.0`, with no sign. In the texts of `higher` and `lower`, <d> is printed without its sign; the ends of the range keep theirs, with the minus sign `−` (U+2212).

The result panel of a finished test shows, in this order: the verdict and its text; a table with one row for the page and one for the rest of the site, and columns clicks, impressions and click-through rate for each period, plus the page's average position for each period; the two periods' dates and the days left out between them; the two titles; and always this paragraph, **the limits**:

"This compares two stretches of time, not two groups of searchers. Other things changed between them too: what people searched for, competitors' results, Google's own updates. The comparison with the rest of the site allows for changes that touched the whole site, not ones that touched only this page. The range covers counting noise alone, so the real uncertainty is wider. Google chooses the title it shows in results and may have shown another; Search Console does not report which title was shown."

Out of scope: charts, per-query numbers, device or country splits, any number for pages that are not in a test.
- [ ] Given the page had 80 clicks from 2,000 impressions in the baseline and 120 from 2,000 in the test period, the rest of the site 1,000 from 50,000 and 1,050 from 50,000, and positions 5.20 and 5.40, then `d` is 0.0190, the verdict is `higher`, and the text reads "1.9 points higher than the rest of the site's change (range 0.5 to 3.3)."
- [ ] Given the same with 90 clicks in the page's test period, then the verdict is `unclear` and the text reads "The range runs from −0.9 to 1.7 points, so it includes no change at all."
- [ ] Given 120 clicks before and 80 after for the page, and the rest of the site as in the first criterion, then `d` is −0.0210, the verdict is `lower`, and the text reads "2.1 points lower than the rest of the site's change (range −3.5 to −0.7)."
- [ ] Given the page went from 80 to 120 clicks while the rest of the site went from 1,000 to 2,000 (impressions and positions as in the first criterion), then `d` is 0.0000 and the verdict is `unclear`.
- [ ] Given 9 clicks in the page's baseline, then the verdict is `too-little`, and `diff`, `diff_low` and `diff_high` are null; given 0 impressions in the page's test period, `no-data`; given the first criterion's page with 2,000 clicks from 2,005 impressions in the rest of the site's baseline, `too-little`.
- [ ] Given the first criterion's clicks with positions 6.20 and 4.10, then the verdict is `position-moved`; with 3.10 and 4.10, `position-moved`; with 5.20 and 6.19, `higher`.
- [ ] Given a stored `diff_low` of −0.0004 and `diff_high` of 0.0150, then the text reads "The range runs from 0.0 to 1.5 points, so it includes no change at all."
- [ ] Given the finality answer has `first_incomplete_date` 2026-03-17 and `test_end` 2026-03-18, then no number call is made in that run; with 2026-03-19, or without the field, the four calls are made and the test is `finished`.
- [ ] Given any finished test, then the result panel contains the limits paragraph word for word, and no string on the screen contains a word from Must never 1.

**F6 Keep or restore.** Code: `Tests`, `Title\Store`, `Rest`. Two actions, each one click with a confirmation naming the page and the title it will show:
- **Restore the original title** (`POST /tests/<id>/restore`), offered on any test whose `applied` is 1. `Title\Store` sets the post's applied title back to the `test_title` of the test named in `prior_test_id`, whose `applied` becomes 1 again; with no `prior_test_id` it deletes the meta. Then it recounts `perftitle_applied`; calls `clean_post_cache()`; logs the change. The test's `applied` becomes 0, `decision` `restored`, `decided_at` now. A running test also becomes `stopped` with reason `owner` (written only while it is still running, F4 "The owner's action wins"), a check under way is cancelled, and the schedule is removed. On a test already decided as `kept` the button reads "Stop applying this title".
- **Keep the test title** (`POST /tests/<id>/keep`), offered on a `finished` or `stopped` test whose `decision` is empty and whose `applied` is 1. Nothing on the page changes: `decision` becomes `kept`, `decided_at` now, and the log gets an entry. The route checks in this order: an unknown id, 404; a test already `kept`, 200 with nothing changed and no log entry; a running test, 409 `perftitle_not_finished`; any other test (its `decision` is `restored`), 409 `perftitle_not_applied`.

A kept title is applied by this plugin, not saved in the SEO plugin. The Tests tab says so under every kept title: "This title is shown while the plugin is active. To make it permanent, copy it into your SEO plugin's title field for this page, then press Stop applying this title." with a Copy button and a link to edit the post.

When a post is deleted (`deleted_post`), a running test of that post becomes `stopped`, `page-gone`; a `finished` test stays `finished`. Every test of that post gets `applied` 0 and `decision` `restored`, with `decided_at` now where the decision was empty or `kept`; `perftitle_applied` is recounted. The log gets one entry, for the test whose `applied` was 1, if any (F7); the post's other tests change only in the table. Out of scope: editing a test title after the start; restoring on a schedule.
- [ ] Given a finished test with original title "Old Title – Site", when Restore is confirmed, then the post has no `_perftitle_title` meta, the page's `<title>` is "Old Title – Site", `perftitle_applied` is 0, the test has `decision` `restored`, and the log has one new entry.
- [ ] Given a finished test, when Keep is confirmed, then the page's `<title>` is still the test title, `decision` is `kept`, and no request to the site or to Google was made.
- [ ] Given a kept test #1 with "Title B" and a later test #2 on the same post with "Title C", when #2 is restored, then the applied title is "Title B", #1 has `applied` 1 and #2 has `applied` 0; when #2 is kept instead, #1 keeps `applied` 0 and its row reads "Replaced by test #2"; when Stop applying is then confirmed on #2, the applied title is "Title B" again.
- [ ] Given a `measuring` test, when Restore is confirmed, then it is `stopped` with reason `owner`, the original title is back, and no schedule of ours exists.
- [ ] Given a test with `applied` 0, then Restore answers 409 `perftitle_not_applied`; given a running test, Keep answers 409 `perftitle_not_finished`.
- [ ] Given the post of a `measuring` test is deleted permanently, then the test is `stopped`, `page-gone`, with `decision` `restored`, and a new test can start. Given the post of a `finished` test with a `kept` decision is deleted, then that test is still `finished`, with `applied` 0 and `decision` `restored`.

**F7 The change log.** Code: `ChangeLog`, a read-only view of CORE C6. `Title\Store` and `Tests` record one event-log entry of kind `title_change` for every apply, restore, keep and stop: the time, the test's id, the post's id, the action (`applied`, `restored`, `kept`, `stopped`), the title before and the title after (the same for `kept` and `stopped`), and for a stop its reason. One action writes one entry:
- Start: `applied`. Keep: `kept`.
- Restore, on any test (a running one included, although it also becomes `stopped` with reason `owner`), and Stop applying this title: `restored`, with the title after being the prior test's title or the original title.
- A stop by the daily check (`page-gone`, `url-changed`, `title-lost`), by Disconnect (`disconnected`) or by activation (`deactivated`): `stopped` with that reason.
- The post's deletion: for the test whose `applied` was 1, `stopped` with reason `page-gone` if it was running, otherwise `restored`; the title after is empty, because the page is gone. The post's other tests get no entry.

No user is recorded. The plugin's whole event log (title changes, Google calls, failed reads) is kept for 90 days and capped at 1,000 entries, oldest dropped first; the tests table keeps both titles and every date of a test for as long as the test's row exists. The Log tab shows the `title_change` entries, newest first, 50 a page. Empty state: "No title has been changed yet."
- [ ] Given a test is started, stopped by the plugin as `title-lost`, and restored, then the Log tab shows three entries in that order from the bottom up: `applied`, `stopped` with the reason, `restored`, each with both titles.
- [ ] Given a `measuring` test, when Disconnect is confirmed, then the log gets exactly one entry, `stopped` with reason `disconnected` and the test title before and after; given another `measuring` test, when Restore is confirmed, then exactly one entry, `restored`.
- [ ] Given 1,001 entries, then 1,000 remain and the oldest is gone.

**F8 Screen, WP-CLI, status.** Code: `Admin\Screen` (CORE C3), `Rest`, `Status`, `Cli`. Tools → SEO Title Testing, one screen:
- **Status header** (`Status`), above the tabs: the first matching line, top to bottom.

| Colour | Condition | Text | Cleared when |
| --- | --- | --- | --- |
| red | the table could not be created | "The plugin's table could not be created: <database error>" | creation succeeds (tried again on each visit to the screen) |
| red | Google answered 403 | "The key no longer has access to this property" + the F1 fix | a Google call succeeds, or Disconnect |
| amber | a test is open, `stopped`, with a reason other than `owner` | "The test on <url> stopped: <reason as shown>. Its test title is still on the page. Keep it or restore the original." | the owner keeps or restores |
| amber | the running test is `unconfirmed` | "The page is not showing the test title yet" + the F2 text | the test becomes `waiting`, or is restored |
| amber | Google answered 429 at the last check | the F4 text | a Google call succeeds, or 24 hours pass |
| amber | the running test's `fail_count` is 3 or more | "The daily check has failed <n> times: <last_error>" + "Check now" | a check ends without failing (F4), or the test stops |
| green | a test is `finished` and open | "The test on <url> has finished: <verdict as shown>. Keep the test title or restore the original." | the owner keeps or restores |
| green | a test is running | "Test running on <url>: <state as shown>" | the test finishes or stops |
| grey | otherwise | "No test is running." (the F2 empty state when there has never been one) | — |

`Status::header()` returns `colour`, `text`, `condition` (the line's slug above, e.g. `failing`), `test_id` (the test the line is about, or null) and `empty` (true only for the never-had-a-test text, which the screen prints with its days). `GET /status` answers with `check` and `header` holding only `colour` and `text`.

- **Tests tab:** the New test form (F2); then the tests, newest first, 20 a page: page (the post's headline and URL), test title, state (with the stop reason), verdict, "On the page now" (`Test title`, `Original title`, or `Replaced by test #<n>` for a kept test whose `applied` is 0), started. Filter by state. A row opens its panel: the F4 line for its state, the result (F5) when finished, both titles, and the buttons Check now or Check title (running), Keep, Restore (F6), Delete (a test that can be deleted, §9; removes the row).
- **Google tab:** F1.
- **Log tab:** F7.
- **Foot of the screen, every tab:** "Keep data when the plugin is deleted" (off), with the line "Deleting or deactivating the plugin removes its titles from your pages: each page goes back to the title your SEO plugin or WordPress gives it"; and Copy diagnostics (CORE C8), also in Site Health → Info: tests by state and by verdict, the number of applied titles, connected or not (never the key or the account's address), which of Yoast SEO and Rank Math is active, the running test's `fail_count`. The log lines C8 includes carry the time, kind, action or status code only, never a URL or a title.

WP-CLI (a person at the shell counts as the owner for Must never 3 and 7):
- `wp performant-title list [--state=<state>] [--format=table|json|csv]`; columns: `id`, `url`, `state`, `stop_reason`, `verdict`, `decision`, `applied`, `test_title`, `started_at`.
- `wp performant-title show <id> [--format=table|json]`: every stored field of the test.
- `wp performant-title check` runs the daily check's steps for the running test in the CLI process and prints the state afterwards.
- `wp performant-title restore <id> [--yes]` does F6's Restore, asking for confirmation without `--yes`.
- `wp performant-title cleanup --network` removes the plugin's data from every site of a network, 100 sites at a time (§14).
- Exit codes: 0 when the command finished (`list` and `show` always; `check` when it ran its steps without a failed call, or when no test is running, which it says; `cleanup --network` when every site was cleaned); 1 when `check` ended on a failed read or a failed Google call, or the test was stopped by the check, or another check was already running (the text of 409 `perftitle_busy`), or `restore` was refused, or `cleanup --network` failed on any site (it goes on with the others and lists the ones that failed); 2 for a wrong argument, an id that doesn't exist, or `cleanup --network` on a site that is not part of a network.

- [ ] Given a subscriber or a logged-out request, then the screen, every REST route and every action answer 403 or 401.
- [ ] Given each line of the status-header table, then the header shows that colour and text, and the higher line wins when two apply.
- [ ] Given 500 tests, then the Tests tab renders within §10 and paginates at 20.
- [ ] Given `wp performant-title list --state=finished --format=csv`, then the output is valid CSV with the nine columns and exactly the finished tests.
- [ ] Given a running check, when Cancel is pressed, then it stops before its next step, the test keeps the state it had reached, `fail_count` and `last_error` are unchanged, and `last_checked` is set.

### v0.2 flows

Build order for v0.2 is in ROADMAP.md. Every v0.2 feature uses the words, the states, the capability and the REST conventions above, and leaves the v0.1 flows as they are except where it says so.

**F9 Test the posts page (v0.2).** Code: `Tests\Starter`, `Title\Override`, `Title\Reader` (unchanged), `Admin\Labels`. In v0.1 the page set as the posts page is refused at F2 step 1.1. In v0.2 that one refusal is dropped: the posts page is a published page like any other, with its own post ID, so the test row, the post meta `_perftitle_title`, `Title\Store`, the daily check, the result, Keep and Restore are exactly those of F2 to F7, and nothing in the table or the options changes. What differs:
1. *Step 1.1.* The posts page is accepted when it is published, public and without a password. Everything else in step 1.1 stands, including the refusal of the WooCommerce shop page.
2. *F3.* The callback also applies the applied title when `is_home()` is true, `is_paged()` is false and the queried post's ID is the option `page_for_posts` (the option is autoloaded, so this costs no query). Page 2 and later of the posts page are other addresses in Search Console, and show the title WordPress or the SEO plugin gives them. Archives, feeds and every other page are unchanged, as in F3. The post's meta may not be loaded yet on this page (§15.7); if it is not, the callback reads it with `get_post_meta()`, which costs one query on the posts page only, and only while a title is applied there.
3. *The page's own text.* The posts page is shown as a list of posts, so its `<title>` is read by `Title\Reader` as for any page; F2's noindex and canonical refusals apply. A canonical that names another address is refused as in F2.
4. *Labels.* `Admin\Labels` shows the headline of the posts page with "(posts page)" after it, in the Tests tab and the panel.

Empty, error and permission states: those of F2 and F8; there is no new one. A site with no posts page set has nothing new: the address resolves to nothing and F2's refusal "This address is not a published post or page of this site" applies.
- [ ] Given a site whose posts page is "Blog" and a 14-day test with "New Blog Title", when the test is started, then a row exists for the post, state `waiting`, the page's `<title>` is "New Blog Title", and `/blog/page/2/` has the title it had before.
- [ ] Given the posts page has an applied title, then the front page, a post, a category archive and the feed have the titles they had before, and a logged-out request, an administrator's and one with the user agent `Googlebot` get the same `<title>`.
- [ ] Given the posts page is a draft, or has a password, then step 1 answers 400 `perftitle_bad_page`; given the WooCommerce shop page, the same.
- [ ] Given `perftitle_applied` is 0, then a request for the posts page adds no filter of ours and no query of ours.
- [ ] Given the posts page's test is restored, then the next request shows the title the SEO plugin or WordPress gives it.

**F10 Find pages to test (v0.2).** Code: `Pages\Finder` (new, §9), `Google\Client` (one new call), the Tests tab of `Admin\Screen`, `Rest`. Under the New test form, when the state is *connected*, a button "Find pages". It answers the question "which of my pages have clicks to test?" with numbers and nothing else: it gives no finding, advice, ranking beyond Search Console's own order, or title (Must never 4).

*What happens* (`POST /pages/find`, no body). One Search Analytics call to the property: `type: web`, `dimensions: ["page"]`, the 28 days ending yesterday, `rowLimit` 50, final data only (`dataState` left out), no filter. Rows come back in Google's order, most clicks first. For each row, in that order and stopping when 20 are shown: the address is resolved as F2 step 1.1 does, without any request to the site and without Check page's reads. A row is left out when it fails any refusal of step 1.1, or when a test is open for its post. The answer holds, per page shown: the permalink, the post's headline, clicks and impressions for the 28 days. Nothing is stored: not the list, not the call's answer. A token older than 55 minutes is renewed first, and a 401 gets the one retry of F4; a run is at most 1 token request and 2 Google calls.

*The screen* shows the list as a table (page, clicks, impressions, a button "Use this page") under the sentence "The pages of this site with the most clicks in the last 28 days, as Search Console reports them. This is not a list of pages to change." The button fills the form's address; nothing else happens until the owner presses Check page. 

*States.* Not *connected*: the button is absent, and the form says "Connect Search Console first" as F2 does. No rows: "Search Console has no page numbers for the last 28 days." No row survived: "None of the <n> pages Search Console listed is a published post or page this plugin can test." A failure: "Search Console numbers unavailable: <reason>", with the same table of answers as the preview in F4 (a 403 sets the red header, any other failure changes no test, count or header). While the call runs the button shows "Looking…" and is disabled. Permission: `manage_options`; a subscriber or logged-out request gets 403 or 401. Out of scope: any score, filter, search box, per-query numbers, and a list of pages Search Console does not report.
- [ ] Given the lab answers 50 rows, of which one is a draft's address, one the address of another host and one the page of an open test, when Find pages is pressed, then the list has the other rows in Google's order, at most 20, and exactly one request went to Google (plus a token request when the token was older than 55 minutes) and none to the site.
- [ ] Given the list is shown, when "Use this page" is pressed, then the form's address holds that permalink and no test, option or post meta has changed.
- [ ] Given an answer with no rows, then the text "Search Console has no page numbers for the last 28 days." is shown; given 50 rows none of which can be tested, the "None of the 50 pages" text.
- [ ] Given the lab's 403, then the header is red and the failure text is shown; given 500, the text is shown and the header is unchanged.
- [ ] Given a subscriber, then `POST /pages/find` answers 403 and no request goes out; given the state is not *connected*, 409 `perftitle_not_connected`.
- [ ] Given the list was shown, then the options and the table hold nothing from it, and no scheduled job of ours exists.

**F11 Daily chart of a finished test (v0.2).** Code: `Admin\Chart` (new, §9), `Google\Client` (one new call), `Admin\Panel`, `Rest`. The result panel of a `finished` test (F5) has a button "Show daily numbers". It draws what Search Console reported for each day of the test, so the owner can see the two periods and the days between them. It shows no direction and no verdict of its own: the verdict stays the one F5 stored.

*What happens* (`POST /tests/<id>/chart`). Two Search Analytics calls with `type: web`, `dimensions: ["date"]`, `startDate` `baseline_start`, `endDate` `test_end`, final data only: one with the filter `page` `equals` the test's `url`, one with `notEquals`. Days missing from an answer count as 0 clicks and 0 impressions. The answer holds, for each day from `baseline_start` to `test_end`, the page's and the rest of the site's clicks and impressions. Nothing is stored. Token renewal and the one 401 retry are as in F10.

*The screen* draws two small charts in inline SVG by the plugin's own script, no library: the page's daily click-through rate and the rest of the site's, one chart each, each with its own scale from 0, the two periods in one colour and the days between them (start day to crawl day) in grey with the label "not counted". Under each chart a `<details>` holds the same numbers as a table (day, clicks, impressions), which is also what a screen reader gets; the SVG has a title and a description. A day with 0 impressions has no bar. The caption: "Daily numbers as Search Console reports them. The days between the two periods are not counted. Google chooses the title it shows in results and may have shown another." A chart is never offered for a test in another state: `POST /tests/<id>/chart` answers 409 `perftitle_not_finished` for a running or stopped test.

*States.* While *not connected* (Disconnected after the result): "Connect Search Console to see the daily numbers. The stored result is unchanged." A failure: "Search Console numbers unavailable: <reason>" and the table of answers of F10 applies. Unknown id: 404. Permission: `manage_options`. Out of scope: charts on any other screen, per-query, device or country charts, exporting an image, and any chart for a page that is not in a test.
- [ ] Given a finished test with `baseline_start` 2026-02-16 and `test_end` 2026-03-18, when "Show daily numbers" is pressed, then two Google calls went out with those dates, the two filters and `dimensions` `["date"]`, the chart has one bar for every day with impressions, and the days from the start day to the crawl day are grey and labelled "not counted".
- [ ] Given the lab's answer misses 2026-03-03, then that day reads 0 clicks and 0 impressions in the table and has no bar.
- [ ] Given a `measuring` or `stopped` test, then the route answers 409 `perftitle_not_finished` and no request goes to Google; given an unknown id, 404; given a subscriber, 403.
- [ ] Given Google is disconnected after the result, then the text "Connect Search Console to see the daily numbers. The stored result is unchanged." is shown and no request goes out.
- [ ] Given the chart is open, then the options, the table and the test's row are exactly as before, and no string of the chart or its caption contains a word from Must never 1.
- [ ] Given the lab's 403 or 500, then the failure text is shown and the stored result is unchanged.

### v0.3 flows

Build order for v0.3 is in ROADMAP.md. Every v0.3 feature uses the words, the states, the capability and the REST conventions above, and leaves the v0.1 and v0.2 flows as they are except where it says so.

**F12 Test a term archive (v0.3).** Code: `Tests\Starter`, `Title\Override`, `Title\Store`, `Title\Reader` (unchanged), `Lifecycle`, `Admin\Labels`. In v0.1 and v0.2 an address that is not a post is refused at F2 step 1.1. In v0.3 page 1 of the archive of a term in a taxonomy for which `is_taxonomy_viewable()` is true can be tested: categories, tags, WooCommerce product categories and product tags, and public custom taxonomies. Date and author archives stay **not doing** (§7); the WooCommerce shop page stays refused. The daily check, the result, Keep and Restore behave exactly as in F4 to F7. What differs:
1. *Data.* The applied title of a term is the term meta `_perftitle_title`, the same key and the same plain-text rules as the post meta (F2, `Title\Store`). The table gains one column, `object_type VARCHAR(8) NOT NULL DEFAULT 'post'`, holding `post` or `term`; for a `term` row, `post_id` holds the term ID. The upgrade adds the column in one versioned, idempotent migration on `perftitle_db_version` (CORE C12, §14); existing rows read `post`.
2. *Step 1.1.* The page address field also accepts a term archive address. `Tests\Starter` resolves it to a term of a viewable taxonomy (how: open question 10); an address that resolves to neither a post nor such a term is refused with 400 `perftitle_bad_page` and the text "This address is not a published post, page or archive of this site". An address of page 2 or later of an archive (`/page/2/`) is refused the same way. Everything else in step 1.1 stands. The test's address is `get_term_link()` of the term, and Google's numbers are read for that address; the comparison group is every other page, as for a post.
3. *F3.* `Title\Override` applies the term meta through the same three filters (`pre_get_document_title` at 999, `wpseo_title`, `rank_math/frontend/title`) when `is_category() || is_tag() || is_tax()` is true, `is_paged()` is false and the queried term has the meta. Page 2 and later of the archive are other addresses in Search Console and show the title WordPress or the SEO plugin gives them, as F9 does for the posts page. It costs at most one term-meta query, on that archive's page 1 only and only while `perftitle_applied` is above 0 (open question 10 records the measurement); every other page +0 (§10).
4. *F6.* `delete_term` stops a running test on that term with reason `deleted`, as `deleted_post` does for a post, and removes the term's meta. A term whose slug changes, so that its address changes, is treated as F4 treats a post whose address changes.
5. *Labels.* `Admin\Labels` names the archive `{term name} ({taxonomy singular label} archive)`, for example "Shoes (Category archive)", in the Tests tab and the panel, as F9 adds "(posts page)".

Empty, error and permission states: those of F2 and F8; there is no new one. Out of scope: term descriptions, date and author archives, several tests at once.
- [ ] Given a category "Shoes" at `/category/shoes/` and a 14-day test with "Shoes for Every Day", when the test is started, then a row exists with `object_type` `term` and `post_id` the term ID, state `waiting`, the archive's `<title>` is "Shoes for Every Day" with Yoast SEO, with Rank Math and with neither, and `/category/shoes/page/2/` has the title it had before.
- [ ] Given the archive has an applied title, then the front page, a post, another category archive and the feed have the titles they had before, and a logged-out request, an administrator's and one with the user agent `Googlebot` get the same `<title>`.
- [ ] Given a date archive, an author archive, a term of a taxonomy that is not viewable, `/category/shoes/page/2/` or the WooCommerce shop page, then step 1 answers 400 `perftitle_bad_page` with "This address is not a published post, page or archive of this site".
- [ ] Given `perftitle_applied` is 0, then a request for the archive adds no filter of ours and no query of ours.
- [ ] Given the term is deleted during a running test, then the test is `stopped` with reason `deleted` and the term meta is gone.
- [ ] Given a table from v0.2 with rows, when the plugin is upgraded, then the column exists once, every existing row reads `post`, and running the migration again changes nothing.
- [ ] Given the term's test is restored, then the next request shows the title the SEO plugin or WordPress gives it.

**F13 Test a meta description (v0.3).** Code: `Tests\Starter`, `Title\Override`, `Title\Store`, `Title\Reader`, `Lifecycle`, `Verdict`, `Admin\Screen`, `Admin\Labels`, `Cli`, `Status`. In v0.1 and v0.2 only the `<title>` is tested. In v0.3, on a site where Yoast SEO or Rank Math is active, the meta description of a post or page (the posts page included, F9) can be tested instead. Term archives are out of scope for descriptions. The daily check, the result, Keep and Restore behave as in F4 to F7. What differs:
1. *When it is offered.* Only while `defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' )` is true (§9). The "New test" form then shows a choice, **Title** (the default) or **Meta description**; with neither plugin active the choice is not shown, and REST `POST /tests` with `kind: description` answers 400 `perftitle_no_seo_plugin`, "Meta description tests need Yoast SEO or Rank Math". The field label follows the choice: "Test title" or "Test description".
2. *One test at a time.* A description test is the one open test (§6 Must never 9, F5's comparison group): a title test and a description test never run together, and step 1's "a test is already open" refusal applies to both kinds.
3. *Data.* The table gains `kind VARCHAR(12) NOT NULL DEFAULT 'title'`, holding `title` or `description`. For a `description` row, `original_title` and `test_title` hold the description text. The test text keeps the 255-character cap and is plain text through `sanitize_text_field`. The applied description is the post meta `_perftitle_description`, written and deleted by `Title\Store` as `_perftitle_title` is. The upgrade adds the column in one versioned, idempotent migration on `perftitle_db_version` (CORE C12, §14), in the same DB version as F12's `object_type` when both ship in one release; existing rows read `title`.
4. *Steps 1.2, 3 and 6.* `Title\Reader` reads the content of `<meta name="description">` with `WP_HTML_Tag_Processor`, normalised as titles are. A page with no such tag gives an empty original description, which is allowed; the test text must differ from it (400 `perftitle_same_title`, "The test description is the same as the current one"). "Shows" means the content equals the test text after normalising.
5. *F3.* `Title\Override` returns the applied description on `wpseo_metadesc` and `rank_math/frontend/description` at priority 999, on page 1 of the tested post only, under the same `perftitle_applied` condition as titles. Both plugins strip tags and escape after their filter (§15.9), so the callback returns plain text. The plugin never prints a tag of its own (§7). The callback reads nothing about who is asking (§6).
6. *F4.* The daily check reads the description, not the title. If the SEO plugin is deactivated during a test, the check no longer finds the text and F3's `unconfirmed` rule applies unchanged.
7. *F5.* The same numbers, verdicts and comparison; no new verdict. The limits paragraph gains one sentence for description tests: "Google often shows text of its own choosing instead of the meta description, so this change may not have been shown to searchers at all."
8. *F6 and F7.* The same buttons and rules. The kept description is shown with a Copy button, with no write to the SEO plugin. The Log tab names the kind: "Description applied", "Description removed", as "Title applied", "Title removed".
9. *CLI and Status.* `wp performant-title list` and `show` print `kind`. Copy diagnostics prints which SEO plugin enables description tests, or "none".

Empty, error and permission states: those of F2 and F8, plus `perftitle_no_seo_plugin`. Out of scope: descriptions on term archives, `og:description` and Twitter descriptions, sites without Yoast SEO or Rank Math.
- [ ] Given Yoast SEO is active and a post with the description "Old text", when a 14-day description test with "New text" is started, then a row exists with `kind` `description`, state `waiting`, and the post's page 1 has `<meta name="description" content="New text">`; the same with Rank Math.
- [ ] Given neither Yoast SEO nor Rank Math is active, then the form shows no choice and `POST /tests` with `kind: description` answers 400 `perftitle_no_seo_plugin`.
- [ ] Given a description test is open, when a title test is started, then it is refused as any second test is.
- [ ] Given the description is applied, then a logged-out request, an administrator's and one with the user agent `Googlebot` get the same `<meta name="description">`, and no Yoast SEO or Rank Math post meta or option has changed.
- [ ] Given the SEO plugin is deactivated during the test, then the next daily check finds no test text and the test becomes `unconfirmed` as F3 says.
- [ ] Given a finished description test, then the result shows the limits paragraph with the description sentence, and no word from Must never 1.
- [ ] Given a table from v0.2 with rows, when the plugin is upgraded, then `kind` exists once, every existing row reads `title`, and running the migration again changes nothing.

## 9. Design

- **Components** (22, one job each; CORE excluded): `Tests` (the rows: create, change state, the one-open rule, the cap, the `deleted_post` hook), `Tests\Starter` (the checks and the order of F2's two steps), `Title\Store` (write and remove the applied title, recount, clear the post's cache, log), `Title\Override` (the three front-end filters), `Title\Reader` (the site's request to its own page; title, robots and canonical out of the HTML), `Google\Credentials` (validate, store, mask), `Google\Token` (sign, cache), `Google\Client` (the three API calls), `Google\Property` (match the site), `Periods` (Pacific days; baseline and test period dates; the "too recently" rule), `Verdict` (numbers in; difference, range and verdict out; no I/O), `Jobs\DailyJob` (steps 1 and 2 of F4 on CORE C5), `Jobs\Measure` (steps 3 to 6: crawl, ready, numbers, result), `ChangeLog` (the Log tab's view of C6), `Admin\Screen` (the menu entry, the assets, the New test form and the three tabs), `Admin\TestsTable` (the list of tests: a `WP_List_Table`, CORE C3), `Admin\Panel` (one test's panel and its buttons), `Admin\Labels` (the words for a state, stop reason and headline), `Rest` (the routes), `Status` (the status header, Site Health info, the diagnostics block's content), `Cli`, `Lifecycle` (activation, migrations, per-site tables, uninstall, the privacy-policy text).
- **CORE:** C1, C2, C3, C4, C5, C6, C7, C8, C12, C13. How CORE reaches this repo (copied in by the generator, or as the package CORE.md "Packaging" describes) is settled when the repo is created. It is our own code under this plugin's namespace.
- **How the title is set.** WordPress documents `pre_get_document_title`: "Passing a non-empty value will short-circuit wp_get_document_title()". Yoast SEO documents `wpseo_title` (one string parameter, "the current page's generated title") as the filter that changes the title tag. Rank Math documents `rank_math/frontend/title` as the "filter to change the page title". The plugin uses these three and nothing else; answered in §15.1 and §15.2 (read from the source of Yoast SEO 29.1 and Rank Math 1.0.285): both plugins hook `pre_get_document_title` at priority 15, so our callback at 999 decides the printed title and the other two filters stay registered as documented cover; on `wpseo_title` and `rank_math/frontend/title` the callback returns plain text, because both plugins escape after their filter. Other SEO plugins are not integrated: where one of them sets the title after ours, the test stays `unconfirmed` and says why.
- **HTML parsing:** `WP_HTML_Tag_Processor` for `<title>` and the `<head>` tags (§15.5); no regular expressions over HTML, no DOM extension. The text of `<title>` comes from `get_modifiable_text()`, already decoded (§15.5).
- **No Google library.** The token is a JWT built in PHP and signed with `openssl_sign` (SHA-256). Google's hosts are class constants; no filter can change them. The dev-only lab mu-plugin answers them through `pre_http_request`.
- **Table** `{prefix}perftitle_tests`, cap 500 rows (filter `perftitle_max_tests`). A test can be deleted, by the owner or by the trim, only when its `decision` is `restored` and the day of its `decided_at` is more than 28 days before today: until then a new test's "too recently" rule (F2) still needs the row. When a start would pass the cap, the oldest test that can be deleted is deleted first; if there is none, the start is refused (409 `perftitle_full`, "The list of tests is full"). A kept test's row is never deleted, so a `prior_test_id` always finds its test.

| Column | Type | Values |
| --- | --- | --- |
| `id` | BIGINT UNSIGNED, primary key, auto-increment | |
| `post_id` | BIGINT UNSIGNED | |
| `url` | TEXT | the permalink at the start |
| `original_title` | TEXT | normalised, cut to 1,000 characters |
| `test_title` | VARCHAR(255) | normalised |
| `prior_test_id` | BIGINT UNSIGNED, null | the earlier kept test whose title the post had applied when this test started |
| `length_days` | TINYINT UNSIGNED | 14, 28 |
| `state` | VARCHAR(12) | `unconfirmed`, `waiting`, `measuring`, `finished`, `stopped` |
| `stop_reason` | VARCHAR(12), null | `owner`, `page-gone`, `url-changed`, `title-lost`, `disconnected`, `deactivated` |
| `decision` | VARCHAR(8) | empty, `kept`, `restored` |
| `applied` | TINYINT(1) | 0, 1 |
| `verdict` | VARCHAR(16), null | `no-data`, `too-little`, `position-moved`, `higher`, `lower`, `unclear` |
| `started_at`, `seen_at`, `crawl_at`, `finished_at`, `decided_at`, `last_checked` | DATETIME (UTC); all but `started_at` may be null | `finished_at`: when the result was stored or the test stopped. `last_checked`: the end of the last run of the daily check's steps |
| `baseline_start`, `baseline_end` | DATE | Pacific days, set at the start |
| `test_start`, `test_end` | DATE, null | Pacific days, set when the crawl is seen |
| `page_base_clicks`, `page_base_impr`, `page_test_clicks`, `page_test_impr` | INT UNSIGNED, null | |
| `rest_base_clicks`, `rest_base_impr`, `rest_test_clicks`, `rest_test_impr` | BIGINT UNSIGNED, null | |
| `page_base_pos`, `page_test_pos` | DECIMAL(6,2), null | |
| `diff`, `diff_low`, `diff_high` | DECIMAL(7,4), null | fractions (0.0190 is 1.9 points); null for `no-data` and `too-little` |
| `inspect_link` | TEXT, null | |
| `found_title` | TEXT, null | the title last read from the page when it was not the test title; cut to 1,000 characters |
| `last_error` | VARCHAR(255), null | |
| `fail_count` | TINYINT UNSIGNED | runs of the daily check's steps that failed in a row (F4) |

Indexes: (`state`), (`post_id`), (`decision`), (`applied`), (`started_at`).

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| Applied title of a post | post meta `_perftitle_title`: an array of `post_id` and `title` (F3) | none | yes unless "Keep data" (copies on other posts included) |
| Number of posts with an applied title | option `perftitle_applied` (autoload on): the count of `_perftitle_title` meta rows; a copied row only makes the filters load, and the callback ignores it | 0 | yes unless "Keep data", so kept titles show again at once after a reinstall, on every site of a network |
| Schema version | option `perftitle_db_version` (autoload on; CORE C12) | set on activation | yes unless "Keep data", so the kept table's migrations know where to start |
| Google key (secret) | option `perftitle_google_key` (autoload off) | none | yes, always, even with "Keep data" |
| Google property | option `perftitle_google_property` (autoload off) | none | yes |
| Google access token | transient `perftitle_google_token`, 55 minutes | none | yes |
| Run state: the conditions behind the status header with their times; the outcome of the latest F1 step 4 (cleared on Disconnect); on a network, the time this site last caught up with a network deactivation (§14) | option `perftitle_state` (autoload off, one JSON object) | empty | yes |
| Job progress and the daily check's schedule | CORE C5 | none | yes |
| Tests | table `{prefix}perftitle_tests` | empty | yes unless "Keep data" |
| Event log | CORE C6, 90 days, cap 1,000 | empty | yes unless "Keep data" |
| Keep data on uninstall | option `perftitle_keep_data` (autoload off) | off | yes |
| Network cleaned (multisite only) | network option `perftitle_cleaned` | not set | yes |
| Last network deactivation (multisite only) | network option `perftitle_deactivated_at` (a UTC time) | not set | yes |

- **REST**, under `performant-title/v1`, all `manage_options` with the REST nonce. The routes are for actions and progress only: the tabs are rendered by the server (CORE C3's list table, with query arguments for page and filter) and reloaded after an action. Errors use CORE C4's shape, with the codes named in the flows.

| Method and path | Does | Refuses with |
| --- | --- | --- |
| `POST /tests/preview` (`page`) | F2 step 1 | 400 `perftitle_bad_page`, `perftitle_not_testable`; 502 `perftitle_fetch_failed` |
| `POST /tests` (`page`, `title`, `days`) | F2 step 2; answers 201 | the refusals of step 1, and 400 `perftitle_bad_title`, `perftitle_same_title`; 409 `perftitle_not_connected`, `perftitle_test_open`, `perftitle_too_soon`, `perftitle_full` |
| `POST /check` | starts the daily check's steps now; answers 202 | 409 `perftitle_busy`; 409 `perftitle_no_test` when no test is running |
| `POST /check/cancel` | stops the running check | 200 even when none runs |
| `GET /status` | the running check's step and the status header | — |
| `POST /tests/<id>/keep` | F6 Keep; 200 with nothing changed when the test is already `kept` | 404; 409 `perftitle_not_finished`, `perftitle_not_applied` |
| `POST /tests/<id>/restore` | F6 Restore | 404; 409 `perftitle_not_applied` |
| `DELETE /tests/<id>` | deletes the row of a test that can be deleted (the cap paragraph above) | 404; 409 `perftitle_not_restored`; 409 `perftitle_too_recent` ("This test's title change is less than 29 days old. Its row is needed to check the next test's baseline") |
| `POST /google/key` | F1 steps 1 to 4 | 400 with the reason; 409 `perftitle_has_key` |
| `GET /google/properties` | repeats F1 step 4 (Retry) | 409 `perftitle_no_key`; 502 with the F1 message when Google fails |
| `POST /google/property` (`siteUrl`) | lists the properties again and stores the owner's choice if it is among them | 400; 409 `perftitle_no_key`, `perftitle_connected` |
| `DELETE /google/key` | Disconnect | — |
| `POST /settings` (`keep_data`, v0.3: `email_finished`) | the Keep data box (v0.3: and the email tickbox) | 400 `perftitle_no_setting` (v0.3) |

- **Hooks for developers** (public API, STANDARDS N7). Filters: `perftitle_capability`; `perftitle_max_tests`; `perftitle_position_tolerance` (default 1.0); `perftitle_openssl_available` (default: whether `openssl_sign` exists; false shows the Google tab's openssl message). Actions: `perftitle_title_changed( int $post_id, string $before, string $after, string $action )`, fired after every apply and restore, so a cache plugin's integration can purge the page; `perftitle_test_finished( int $test_id, array $test )`.
- **Admin UI.** One submenu, Tools → SEO Title Testing (STANDARDS N2). Empty, loading and error states are in each flow of §8. No settings page (design-guidance 13). No dashboard widget, no admin-bar item, no notice outside the screen, nothing added to the post editor or the posts list.
- **Component → flows map.**

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Tests.php` | F2, F4, F6 | administrator |
| `src/Tests/Starter.php` | F2 | administrator |
| `src/Title/Store.php` | F2, F6, F7 | administrator |
| `src/Title/Override.php` | F3 | logged-out visitor, administrator |
| `src/Title/Reader.php` | F2, F4 | administrator |
| `src/Google/*` | F1, F2 (preview), F4, F5 | administrator |
| `src/Periods.php` | F2, F4, F5 | administrator |
| `src/Verdict.php` | F5 | administrator |
| `src/Jobs/DailyJob.php` | F4, F5, F8 (Cancel) | administrator |
| `src/ChangeLog.php` | F7 | administrator |
| `src/Admin/Screen.php`, `TestsTable.php`, `Panel.php`, `Labels.php` | F8, F1, and the tabs of F2, F6 and F7 | administrator, subscriber (refused) |
| `src/Rest.php` | F8 and every action of F1, F2, F4 and F6 | administrator, subscriber and logged-out (refused) |
| `src/Status.php` | F8, F2, F4 (the header conditions) | administrator |
| `src/Cli.php` | F8 | shell user |
| `src/Lifecycle.php` | §14 | administrator, network administrator |

**v0.2 additions to the design.** Two components are added (the list above is v0.1's 22; v0.2 makes 24): `Pages\Finder` (F10: the page-dimension call's rows turned into the list: resolve, leave out, cap at 20; no I/O of its own beyond the call it is handed) and `Admin\Chart` (F11: the numbers of the two date-grouped calls turned into the day-by-day series, and the script that draws it). Changed, without a new component: `Tests\Starter` (F9 drops the posts-page refusal), `Title\Override` (F9 adds one condition), `Google\Client` (two new calls: the list of pages by page, and the daily numbers by date, both read-only on the property), `Admin\Panel` and `Admin\Screen` (the buttons), `Admin\Labels` (F9's label), `Rest`. No new CORE component, option, post meta, table column, transient, scheduled job or hook; the upgrade has no migration; uninstall is unchanged.

| Method and path (v0.2) | Does | Refuses with |
| --- | --- | --- |
| `POST /pages/find` | F10; answers 200 with the list | 409 `perftitle_not_connected`; 502 with the F10 text when Google fails |
| `POST /tests/<id>/chart` | F11; answers 200 with the series | 404; 409 `perftitle_not_connected`, `perftitle_not_finished`; 502 with the F10 text when Google fails |

| Component (path), v0.2 | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Pages/Finder.php` | F10 | administrator |
| `src/Admin/Chart.php` | F11 | administrator |

**v0.3 additions to the design.** One component is added (25): `Mail\Finished` (§7's email when a test finishes: on `perftitle_test_finished`, when the option `perftitle_email_finished` is `'1'`, one plain-text `wp_mail` to `admin_email` with the verdict line and a link to the result; the outcome is recorded as an `email` event with `test_id`, `sent` and, when not sent, `reason` `no_address` or `wp_mail_failed`; no retry). The option is autoload off and absent means off; uninstall deletes it with the other `perftitle_` options. `Rest`'s `POST /settings` takes `keep_data` and `email_finished`, both optional booleans; neither is 400 `perftitle_no_setting`; it answers 200 with both current values.

| Component (path), v0.3 | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Mail/Finished.php` | §7 (email when a test finishes) | none (runs in the daily check) |

**v0.3 term archives (F12).** No new component. Changed: `Tests\Starter` (resolves a term archive address), `Title\Override` (one condition and the term meta), `Title\Store` (writes and deletes the term meta `_perftitle_title`), `Lifecycle` (the migration that adds `object_type`, and the recount of `perftitle_applied` over term meta too), `Tests` (`delete_term`), `Admin\Labels`. For a row whose `object_type` is `term`, `post_id` holds the term ID. No new option, transient, scheduled job, REST route or hook.

**v0.3 meta description tests (F13).** No new component. The check that enables them is `defined( 'WPSEO_VERSION' ) || defined( 'RANK_MATH_VERSION' )`, in `Title\Override::description_supported()`. Changed: `Title\Override` (callbacks on `wpseo_metadesc` and `rank_math/frontend/description` at 999), `Title\Store` (post meta `_perftitle_description`), `Title\Reader` (reads `<meta name="description">`), `Tests\Starter` (`kind`, `perftitle_no_seo_plugin`), `Verdict` (the limits sentence), `Lifecycle` (the migration that adds `kind`, and the recount over both meta keys), `Admin\Screen`, `Admin\Labels`, `Cli`, `Status`. For a row whose `kind` is `description`, `original_title` and `test_title` hold the description text. `POST /tests` takes an optional `kind`, `title` (default) or `description`. No new option, transient, scheduled job, REST route or hook.

## 10. Performance budget

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end page with no applied title anywhere (`perftitle_applied` 0) | +0 queries, none of our filters added, no script, style or markup of ours (PR gate); time recorded, judged nightly | QUALITY.md §5, and the org pain suite's front-end check |
| Front-end page while a title is applied, on the tested page and on any other | +0 queries; no script, style or element of ours; on the tested page the only difference in the HTML is the text inside `<title>` (PR gate) | the same harness, plus an HTML diff in `title-override.spec` |
| Check page (the preview request) | 1 request to the site itself and 1 call to Google (plus a token request when the token is older than 55 minutes); at most 5 queries of ours | a test on that request |
| Start test | 2 requests to the site itself, no call to Google; at most 12 queries of ours | a test on that request |
| Keep, Restore | no outside request; at most 8 queries of ours | a test on those requests |
| The daily check | at most 10 outside calls in one run (1 to the site, 1 inspection, 5 Search Analytics calls, 1 token request, and the one 401 retry's token request and repeated call, F4); each step one batch of at most 2 calls with 10-second timeouts | job runner test with the lab |
| No running test | no scheduled job of ours | job runner test |
| Our screen, 500 tests (the cap) | 8 queries of ours or fewer; under 300 ms server time (nightly) | product fixture `tests/fixtures/tests`, which seeds table rows directly |
| Autoloaded options | the two autoloaded values together under 50 bytes, counted as value lengths | autoload test (STANDARDS §4.3) |
| **v0.2** Front-end page while the posts page has an applied title | the posts page: at most +1 query (reading its post meta, §15.7), only while a title is applied there; every other page +0; no script, style or element of ours | the same harness, with the posts page |
| **v0.2** Find pages | at most 1 token request and 1 call to Google, no request to the site; at most 120 queries of ours (50 addresses resolved) | a test on that request |
| **v0.2** Daily chart | at most 1 token request and 2 calls to Google, no request to the site; at most 6 queries of ours; nothing stored | a test on that request |
| **v0.3** Front-end page while a term archive has an applied title | that archive's page 1: at most +1 query (reading its term meta, §15.10), only while a title is applied there; every other page +0; no script, style or element of ours | the same harness, with the archive |
| **v0.3** Front-end page while a description is applied | +0 queries on every page; the tested post's page 1 reads the post meta already primed by the main query, as F3 does for titles (the posts page pays at most the one query §15.7 measured); no script, style or element of ours | the same harness, with Yoast SEO and with Rank Math |

## 11. Compatibility

- Versions: the `PRODUCTION_PROFILE.md` floors and matrix (WordPress oldest-supported, most-common, newest).
- Runs alongside the factory conflict set, plus: Yoast SEO and Rank Math (each active alone, with the title set through its documented filter), no SEO plugin (WordPress's own title, with a block theme and a classic theme that supports `title-tag`), and LiteSpeed Cache with page caching on (the page either shows the test title at once or the test is `unconfirmed` until the cache is cleared; the suite records which). With any other SEO plugin, or a theme that prints its own `<title>`, the plugin works where the page ends up showing the applied title and says so where it doesn't (F2); nothing breaks either way.
- Multisite: supported. Each site has its own table, tests and Google connection. The table for a new site is created on `wp_initialize_site` and removed on `wp_uninitialize_site`; for a site that existed before network activation, `Lifecycle` creates it the first time our screen is opened or one of our WP-CLI commands runs on that site (never on a front-end page load; activation itself loops over nothing). No network screen in v0.1.
- Editors: block and classic; nothing is added to either.
- WooCommerce: a product is a public post type and can be tested like a post. The shop page is shown as an archive, not as a single post, so it is refused in v0.1 (F2 step 1.1).

- **v0.2:** the posts page can be tested (F9). The WooCommerce shop page stays refused. A theme that prints its own `<title>` on the posts page behaves as F3 says: the test stays `unconfirmed`.
- **v0.3:** term archives can be tested (F12): categories, tags, WooCommerce product categories and product tags, and public custom taxonomies, page 1 only. The WooCommerce shop page, date and author archives stay refused. A theme that prints its own `<title>` on an archive behaves as F3 says: the test stays `unconfirmed`.
- **v0.3:** meta description tests (F13) only with Yoast SEO or Rank Math active, through their filters (§15.9). With neither, the test is not offered. A theme or plugin that prints a second `<meta name="description">` of its own does not change what the check reads first; if the first one is not ours, the test stays `unconfirmed`.

## 12. Tests that prove it

**The title lab.** The sandbox has no network, so a dev-only mu-plugin provides, on the dev site itself: a switch that serves a stored copy of a page's HTML (the stale page cache); a switch that replaces the title late (the theme or plugin that wins); pages with noindex, with a foreign canonical, with no `<title>`; and, through `pre_http_request`, recorded answers for Google's token endpoint (issued, refused, a timeout), the `sites` list (domain, prefix, two prefixes, none, API disabled), `index:inspect` (a crawl before `seen_at`, after it, no `lastCrawlTime`, 400, 401, 403, 429, 500), and `searchAnalytics/query` (the finality answers with and without `first_incomplete_date`; the four number calls for every criterion of F5; an answer with no rows; 400, 401, 403, 429, 500). The lab sets the clock, so Pacific dates are fixed. Live APIs are never called from CI (QUALITY.md §4).

| Pain # / flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| P1, F4, F5 | PHPUnit `Jobs/DailyJobTest`; Playwright `test-run.spec` | from Start to `finished` with no step done by hand: the states follow F4, and the stored numbers equal the lab's |
| P2, Must never 1 and 2 | PHPUnit `VerdictTest`, `StringsTest`; Playwright `result.spec` | every criterion of F5 gives its verdict, difference and range to the digit; no string or readme line contains a word from Must never 1; the limits paragraph is on every result |
| P3, F4 | PHPUnit `PeriodsTest`, `Jobs/DailyJobTest` | the test period starts the day after the crawl day; no number is fetched before the crawl is seen and the period is final |
| P4, F2, F3 | PHPUnit `Title/ReaderTest`, `Title/OverrideTest`; Playwright `title-override.spec` with Yoast SEO, with Rank Math, with neither | the applied title is the page's one `<title>` in all three; the stale cache gives `unconfirmed`; a lost title gives `stopped`, `title-lost` |
| P5 | `bin/check` dependency scan; outbound-request logger | no licence or account code in the build; a whole test contacts only the site and the three Google hosts |
| Must never 3 | PHPUnit `Title/StoreTest`, `Jobs/DailyJobTest`; Playwright `no-surprise.spec` | across every stop reason and a full test run, `_perftitle_title` changes only inside Start and Restore; each change has a log entry; a Restore or Disconnect during a run is never overwritten by the run (the F4 criteria with the lab holding the run) |
| Must never 4 | PHPUnit `StringsTest`; dependency scan | no code path produces title text; no AI host or library |
| Must never 5 | PHPUnit `Title/StoreTest` with Yoast SEO and Rank Math active | after a full test, every post meta and option row not prefixed `perftitle_` or `_perftitle_` is byte-identical to before |
| Must never 6 | Playwright `title-override.spec` | logged-out, administrator and `Googlebot` requests get the same `<title>` |
| Must never 7 | outbound-request logger; Playwright `fresh-install.spec` | activation, a visit to every tab and a published post make no outbound request; only the four hosts appear in any suite |
| Must never 8 | PHPUnit `Google/CredentialsTest`; Playwright `google-connect.spec` | the key never appears in HTML, REST responses, logs, diagnostics or CLI output; a foreign `token_uri` is refused |
| Must never 9 | PHPUnit `TestsTest`; job runner test | a second open test is refused; the cap deletes only tests that can be deleted, or refuses, as §9 says; a run never exceeds 10 outside calls |
| F1 | PHPUnit `Google/TokenTest` (a fixed test key and its known signature), `PropertyTest` | the JWT verifies with the public key; the F1 matching rules |
| F2 | PHPUnit `Tests/StarterTest`; Playwright `start.spec` | every refusal with its code and text, in the order given; the "too recently" dates |
| F6 | PHPUnit `TestsTest`; Playwright `keep-restore.spec` | the F6 criteria, the `prior_test_id` chain, a deleted post |
| F7 | PHPUnit `ChangeLogTest` | one entry per change with both titles; the cap |
| F8 | Playwright `screen.spec`, `permissions.spec`; PHPUnit `StatusTest`, `RestTest`, `CliTest` | the status-header table; 401, 403, 404 and 409 answers; exit codes |
| §14 | upgrade and uninstall suites (CORE C12, C14) | the leftover scan is empty after uninstall; the Google key is gone even with "Keep data"; after deactivation the page shows its own title |
| **v0.2** F9 | PHPUnit `Title/OverrideTest`, `Tests/StarterTest`; Playwright `posts-page.spec` | the posts page shows the applied title on page 1 only and with Yoast SEO, Rank Math and neither; the same `<title>` for all three kinds of request; the other pages unchanged; the refusals that remain |
| **v0.2** F10 | PHPUnit `Pages/FinderTest`, `RestTest`; Playwright `find-pages.spec` | the list follows Google's order, drops what F2 step 1.1 refuses and the open test's page, caps at 20, stores nothing, and makes one Google call |
| **v0.2** F11 | PHPUnit `Admin/ChartTest`, `RestTest`; Playwright `chart.spec` | the series has one entry per day with missing days at 0; the grey days are the days between the periods; refused unless `finished`; nothing stored; no word from Must never 1 |
| **v0.2** Must never 7 | outbound-request logger | F10 and F11 contact only the four known hosts, and only after the owner's click |
| **v0.3** F12 | PHPUnit `Title/OverrideTest`, `Tests/StarterTest`, `UninstallTest`, `LifecycleTest` (migration); Playwright `term-archive.spec` | start a test on a category archive and see the applied title on page 1 only, with Yoast SEO, Rank Math and neither; the refusals of F12; `delete_term` stops the test; the migration adds `object_type` once and existing rows read `post`; uninstall removes the term meta, and keeps it with Keep data |
| **v0.3** F13 | PHPUnit `Title/OverrideTest`, `Title/ReaderTest`, `Tests/StarterTest`, `VerdictTest`, `UninstallTest`, `LifecycleTest` (migration), `StringsTest`; Playwright `description-test.spec` | start a description test with Yoast SEO active and see the meta tag change; the choice absent and REST 400 `perftitle_no_seo_plugin` with no SEO plugin; the same tag for Googlebot and visitors; the limits sentence; the migration adds `kind` once and existing rows read `title`; uninstall removes `_perftitle_description`, and keeps it with Keep data; no forbidden word |

Edge cases to test, each with its expected result: a range end stored as −0.0004 (shown as `0.0`, no sign); a site in a subdirectory (the permalink is fetched and sent to Google as WordPress returns it); the static front page (testable; its `url` is the home URL with a trailing slash); the page set as the posts page (refused, `perftitle_bad_page`); the WooCommerce shop page, by address or by post ID (refused, `perftitle_bad_page`); a title with non-ASCII characters and an emoji, 255 characters long (stored and shown intact); a title of 255 multibyte characters plus one (refused); a start on the day a daylight-saving change happens in Pacific time (the periods are still whole calendar days); `lastCrawlTime` with nanoseconds (parsed); a crawl at 2026-03-05T06:30:00Z (the crawl day is 2026-03-04 in Pacific time, so `test_start` is 2026-03-05); the rest of the site with 0 impressions (`too-little`); a domain property and a `www` home URL (the page filter uses the permalink exactly); the post edited during the test (nothing changes: the applied title still shows); Yoast SEO deactivated during the test (the applied title still shows through WordPress's filter; the test continues); the job runner on Action Scheduler and on plain WP-Cron (the same results).

**v0.2 edge cases.** A site where the posts page and the front page are set to the same page (WordPress then treats it as the front page, so F3's posts-page condition is false and F2 applies as in v0.1); a posts page with `/page/2/` open (unchanged title); the lab's page-dimension answer containing addresses with a different scheme or host than the site (left out); an address with a query string (resolved as WordPress resolves it, and left out if it resolves to nothing); a chart for a 28-day test whose days between the periods number 0 (no grey band); a chart when `test_end` is the day before today (final data only, so a day not yet final reads 0 and the table says nothing more: the test was `finished` only when its period was final, F4 step 4).

## 13. Privacy, security and outside connections

- **External requests**, each started by the owner (STANDARDS N4) and listed in the readme's "External services" section with what is sent:
  - *The site itself:* on Check page and Start test, and once a day while a test the owner started is running, and on Check now. The tested page's public URL, no cookies.
  - *Google*, only for these actions of the owner: saving their key, Retry and picking a property (`www.googleapis.com`, the list of properties); Check page (`www.googleapis.com`, the page's clicks and impressions); and a running test's daily check and Check now (`searchconsole.googleapis.com`, one inspection of the tested URL while waiting; `www.googleapis.com`, five Search Analytics queries when the test period is over). Before any of them, when the cached token is older than 55 minutes, a signed token request (`oauth2.googleapis.com`). What is sent: the token request, the tested page's URL, the property's name and the dates. What comes back and is stored: counts of clicks and impressions, average positions, a crawl time and a link.
  - Nothing is ever sent to us. There is no account with us, no card and no email address anywhere in the plugin. v0.3's email when a test finishes (§7) goes to the address in WordPress's own `admin_email` option, read when the email is sent; the plugin stores no address of its own.
- **Personal data:** none stored. The rows hold a post's ID, URL and titles and aggregate counts from Search Console; no user is recorded with a test or a log entry; the service account's address identifies a machine account. The stored service-account key and the Search Console property addresses belong to the site, not to a person, so no exporter or eraser is registered (decided by Mike, 2026-12-28, #156). If a field ever holds a person's data, add both then. `Lifecycle` registers privacy-policy text (CORE C13) naming Google Search Console as the one outside service the owner may connect.
- **Security beyond STANDARDS §3:** the Google key is a secret (§3.6): autoload off, write-only in the UI and REST, masked everywhere, deleted on Disconnect and always on uninstall. The token endpoint and API hosts are constants, so an uploaded file cannot point the plugin at another server. Uploaded JSON is capped at 16 KB and parsed with `json_decode`. `Title\Reader` requests only the permalink of a post of this site. The test title is plain text: stored through `sanitize_text_field`, escaped where it is printed, in the `<title>` and on our screen.

- **v0.2:** *Find pages* and *Show daily numbers* are the owner's clicks. They call `www.googleapis.com` (one page-grouped query; two date-grouped queries) and, when the cached token is older than 55 minutes, `oauth2.googleapis.com`. What is sent: the property's name, the dates and, for the chart, the tested page's URL. What comes back is shown and not stored. No new host, no new personal data: a page address is public site content and the screen shows only counts. The readme's "External services" section lists both (readme.txt, #148).
- **v0.3 term archives (F12):** no new host and no new personal data; term names and archive addresses are public site content.
- **v0.3 meta description tests (F13):** no new host and no new personal data; a meta description is public site content.

## 14. Install, upgrade, deactivate, uninstall

- **Activate:** creates and verifies the table, sets `perftitle_db_version` (failure shows on our screen, never a fatal) and recounts `perftitle_applied` from the post meta, so titles kept through an uninstall with "Keep data" show again. Makes no request, shows no notice and schedules nothing. If a test is found running (the plugin was deactivated during it), it becomes `stopped` with reason `deactivated` (on a network, when that site catches up, below): its page showed its own title for an unknown time, so the test can't be read. Its title is applied again, as before, until the owner chooses.
- **Upgrade:** versioned, idempotent migrations keyed on `perftitle_db_version` (CORE C12); v0.1 is the first version. `Lifecycle::ensure()` (our screen, REST, WP-CLI, a new site) runs the migrations only when `perftitle_db_version` is behind `DB_VERSION`; it does not check that the table still exists, so a table removed by hand while the version says done is re-created by deactivating and activating the plugin.
- **Deactivate:** stops the daily check and removes its schedule. Keeps the table, the log, the post meta and the Google key. While the plugin is inactive its filters don't run, so every page shows the title its SEO plugin or WordPress gives it; on reactivation the applied titles show again.
- **Uninstall:** drops the table, the event log, every option and transient, the post meta `_perftitle_title` and the scheduled jobs (on Action Scheduler: our actions and our `perftitle` group, the one row it keeps for us). With "Keep data" ticked, the table, the log, the post meta and the options `perftitle_applied` and `perftitle_db_version` stay; the Google key is deleted regardless. Either way the pages show their own titles from then on, which the foot of the screen says (F8).
- **Multisite:** as §11, plus:
  - *Network deactivation* runs WordPress's deactivation hook once, so it does not visit every site. It stores the time in the network option `perftitle_deactivated_at`. While the plugin is inactive, a daily-check schedule left on a site fires with no code to run, and does nothing.
  - *Catching up.* On each site, the first time after a network deactivation newer than the site's own mark in `perftitle_state` that our screen opens, one of our WP-CLI commands runs, or our daily-check hook fires, `Lifecycle` does for that site what activation does: a running test becomes `stopped` with reason `deactivated`, the site's daily-check schedule is removed, and `perftitle_applied` is recounted. Then it sets the mark. A front-end page load never does this. Titles kept through a "Keep data" uninstall show at once after network activation, because `perftitle_applied` and the meta were kept (§9).
  - *Uninstall* walks the network's sites, reading the list 100 sites at a time, in the one request WordPress gives it; `uninstall.php` sets no time limit of its own and cannot resume once the plugin's files are deleted. If PHP's own time limit stops it partway, the sites not reached keep their tables and options. So the readme says to run `wp performant-title cleanup --network` first on a large network: it does for each site what uninstall does (honouring that site's "Keep data"), then sets the network option `perftitle_cleaned`. Every step of it can be repeated harmlessly, so running it again after an interruption finishes the job. While `perftitle_cleaned` is set, no table is created on any site and uninstall skips the walk; uninstall deletes the option, and activating the plugin again clears it. In that state the plugin does nothing else: on every site our screen shows one line in place of the header and the tabs, "This plugin's data was removed from the network. Delete the plugin, or deactivate and activate it to start again"; every REST route answers 409 `perftitle_cleaned`; and the other WP-CLI commands print that line and exit 1.
- **v0.3 term archives (F12), the uninstall review** (provisional, planner, 2026-12-30, before the first release, row 111):
  - *Upgrade:* one versioned, idempotent migration on `perftitle_db_version` adds the column `object_type VARCHAR(8) NOT NULL DEFAULT 'post'`; existing rows read `post`. Alternative considered: a second table for term tests; rejected, because every reader of the one table (list, log, WP-CLI, Status) would need a second query.
  - *Activate:* the recount of `perftitle_applied` counts the term meta `_perftitle_title` too, so titles kept through a "Keep data" uninstall show again.
  - *Deactivate:* keeps the term meta, as it keeps the post meta.
  - *Uninstall:* deletes the term meta `_perftitle_title` on every site it already walks (`delete_metadata( 'term', 0, '_perftitle_title', '', true )`); with "Keep data" ticked it stays, with the post meta. `wp performant-title cleanup --network` does the same per site. Alternative considered: leave the term meta on uninstall; rejected, design-guidance 9 (uninstall cleans up).
- **v0.3 meta description tests (F13), the uninstall review** (provisional, planner, 2026-12-30, before the first release, row 111):
  - *Upgrade:* one versioned, idempotent migration on `perftitle_db_version` adds `kind VARCHAR(12) NOT NULL DEFAULT 'title'` (in the same DB version as `object_type` when both ship in one release); existing rows read `title`. Alternative considered: two new text columns for descriptions; rejected, because every reader would branch on which pair is filled anyway.
  - *Activate:* the recount of `perftitle_applied` counts the post meta `_perftitle_description` with `_perftitle_title`.
  - *Deactivate:* keeps `_perftitle_description`, as it keeps `_perftitle_title`.
  - *Uninstall:* deletes the post meta `_perftitle_description` with `_perftitle_title`; with "Keep data" ticked both stay. `wp performant-title cleanup --network` does the same per site. Alternative considered: leave the meta; rejected, design-guidance 9.

## 15. Open questions

1. **Answered (milestone 1): `pre_get_document_title` at 999 is enough.** Yoast SEO 29.1 (`src/integrations/front-end-integration.php:259`, `add_filter( 'pre_get_document_title', [ $this, 'filter_title' ], 15 )`) and Rank Math 1.0.285 (`includes/frontend/class-head.php:69`, `$this->filter( 'pre_get_document_title', 'title', 15 )`) each hook `pre_get_document_title` at priority 15, so ours at 999 runs last and its value is printed. `wpseo_title` and `rank_math/frontend/title` stay registered as documented cover. *Was: which of the three filters decides the title when Yoast SEO or Rank Math is active, and at which priority each of them hooks WordPress's own filter.* Their documentation names the filter, not the order. *The developer confirms it in the title lab with each plugin's current version, as the first task of milestone 1; the F3 criteria are the test. If one filter is enough the other stays as documented cover.*
2. **Answered (milestone 1): both escape after their filter, so the callback returns plain text there.** Yoast SEO strips tags from the `wpseo_title` result and `wpseo_title` is applied at `src/presenters/title-presenter.php:75` and tags are stripped at :76, then `front-end-integration.php:293` applies `esc_html()`; Rank Math applies `rank_math/frontend/title` at `includes/frontend/paper/class-paper.php:156`, then strips tags and applies `esc_html()` at :171-172. Versions read: Yoast SEO 29.1 (29.2 is not published on wordpress.org), Rank Math 1.0.285. *Was: whether Yoast SEO and Rank Math escape the title after their filter runs.* Decides whether the callback returns plain or escaped text on those two filters. *The developer, from each plugin's source and the F2 criterion with `&` and `<b>`, in milestone 1.*
3. **How `metadata.first_incomplete_date` behaves** for a range that is wholly final, wholly incomplete, or on a property with no traffic. Google's reference says only when it appears. *Recorded from a real property before the F5 finality step is built (milestone 3). Until then the rule stands as written: absent means final, and the lab's `final`/`incomplete` answers follow it (`Google\Client::finality()` is built on it; issue #37).*
4. **That a Search Analytics call filtered by `page` with `notEquals` and no dimensions returns one row summing all other pages,** and how it is aggregated. The reference documents the operator and that filtering by page rules out aggregation by property. *Recorded from a real property before the F5 number calls are built (milestone 3). Until then `Google\Client::numbers()` reads the first row, and no rows count as 0 and 0 with a null position (issue #37).*
5. **Answered (milestone 1): `get_modifiable_text()`, called on the `TITLE` tag, returns the element's text with entities already decoded** (a test over `&ndash;` and `&amp;amp;` shows it), so `Title\Reader` collapses whitespace and does not decode a second time. `Reader::normalise()` decodes, for text that has not been through the parser. *Was: how `WP_HTML_Tag_Processor` gives the text of a `<title>` element on WordPress 6.8.*
6. **The least Search Console permission that lets a service account read Search Analytics and inspect a URL.** Google's help page says a restricted user can view Performance data and lists URL inspection as "Fetch only"; it does not speak of the API. *Confirmed against a real property before the F1 instructions are written (milestone 2).* §15.6: Full, provisional (planner, 2026-12-20): step 5 of the Google tab's instructions names Full until a check against a real property shows Restricted is enough.

7. **(v0.2) Whether the posts page's post meta is already loaded when F3's callback runs,** so that testing it costs no query. WordPress's main query primes meta for the posts it lists, which may not include the posts page itself. *Answered (milestone 5): not primed. After the posts page's main query, reading its `_perftitle_title` costs one query (PHPUnit `Title/OverrideTest::test_the_posts_page_meta_priming_is_measured`, dev test run, 2026-12-25). So F3's callback pays at most that one query on the posts page only, as F9 and its §10 line say. Source, WordPress 7.2 (`$wp_version` in the dev image, read there): `WP_Query::get_posts()` in `wp-includes/class-wp-query.php:3677` calls `update_post_caches( $this->posts, … , $query_vars['update_post_meta_cache'] )`, and `update_post_caches()` in `wp-includes/post.php:8277` calls `update_postmeta_cache()` for those posts. The cache is primed for `$this->posts`, the posts the query lists; that list does not include the posts page, so the posts page is not primed.*
8. **(v0.2) What a Search Analytics call with `dimensions: ["page"]` returns:** the form of the address (does it match the permalink exactly, with or without the trailing slash?) and the order of the rows. The F5 calls use `page` only as a filter, and the finality call uses `date` only. *Recorded from a real property before F10 is built; until then the lab's answers follow the documentation as read, and a row whose address does not resolve is left out.*
   Lab (milestone 6): `keys[0]` is taken as the full address with scheme and host, as Google's Search Analytics reference describes the `page` dimension; rows are taken in the order returned, most clicks first; `Pages\Finder` resolves an address with or without its trailing slash, so either form works. Still to be recorded from a real property.
9. **Answered (from source, 2026-12-27): how Yoast SEO and Rank Math set the meta description.** Read from the wordpress.org zips of Yoast SEO 29.1 and Rank Math 1.0.285, and WordPress 7.2 core (`wp-includes/version.php:19`). `wp plugin install` on the dev stack failed for both (`An unexpected error occurred. Something may be wrong with WordPress.org`), so the plugins were downloaded from downloads.wordpress.org and read, not installed on the site. Paths below are inside each plugin.
   - **Yoast SEO 29.1.** (a) Filter: `wpseo_metadesc`, arguments `( $meta_description, $presentation )`, applied in `get()` at `src/presenters/meta-description-presenter.php:59`. Its own integrations hook it at the default priority 10 (`src/integrations/third-party/woocommerce.php:111`, `src/integrations/third-party/web-stories.php:63`). The tag is printed from `wp_head` at priority 1 (`src/integrations/front-end-integration.php:255`, `call_wpseo_head`). (b) After the filter the value goes through `strip_all_tags( stripslashes() )` (`meta-description-presenter.php:60`); the tag is then built with attribute escaping (`src/presenters/abstract-indexable-tag-presenter.php:29`, `$escaping = 'attribute'`). So a callback returns plain text. (c) With no description: no tag for visitors (`present()` returns `''`, `meta-description-presenter.php:42`); for users with `wpseo_manage_options` an HTML comment "Admin only notice: this page does not show a meta description…" (`meta-description-presenter.php:32`). No generated text. (d) Stored in post meta `_yoast_wpseo_metadesc` (`WPSEO_Meta::$meta_prefix = '_yoast_wpseo_'`, `inc/class-wpseo-meta.php:45`; field `metadesc` at :109); the indexable's `description` column is mapped from `metadesc` at `src/builders/indexable-post-builder.php:330`.
   - **Rank Math 1.0.285.** (a) Filter: `rank_math/frontend/description`, argument `$description`, applied in `get_description()` at `includes/frontend/paper/class-paper.php:193`. Its WooCommerce module hooks it (`includes/modules/woocommerce/class-woocommerce.php:116`, `metadesc`). The output runs on `wp_head` at priority 1 (`includes/frontend/class-head.php:48`, `head()`), and `metadesc` is registered on `rank_math/head` at priority 6 (`class-head.php:61`). (b) After the filter the value is passed through `wp_strip_all_tags( stripslashes() )` and `esc_attr()` (`class-paper.php:200-201`), and `metadesc()` escapes again on output (`class-head.php:221`). So a callback returns plain text. (c) With no description: no tag (`class-head.php:219-222` echoes only when non-empty). Before that, the post's description falls back to the excerpt, then to the Titles & Meta template truncated to 160 characters (`includes/frontend/paper/class-singular.php:222-245`), which is generated text. (d) Read with `Post::get_meta( 'description', $post->ID )` (`class-singular.php:228`; `includes/class-post.php:86-93`). The stored key is `rank_math_description`, as the REST layer builds it (`includes/rest/class-post.php:190`); the prefix is added in a parent class I did not open.
   - **WordPress 7.2 core.** A search of `wp-includes/` for `name="description"` finds no output for `<head>`; the only hit is an example string in `wp-includes/rest-api/endpoints/class-wp-rest-url-details-controller.php:102`. So core prints no meta description element; that is a grep result, not a line that prints nothing.
   - Whether to build meta description tests is decided (#174): **v0.3**, on Yoast SEO and Rank Math sites only (§7). *Was: Meta description tests are not written in yet because §9 names no filter for the description in Yoast SEO or Rank Math, and the facts about those two plugins come only from this SPEC.*
10. **(v0.3) How a term archive address resolves to a term, and what reading its term meta costs.** The way intended: WordPress's rewrite rules as `WP::parse_request()` matches them, then `get_term_by()` on the matched taxonomy and slug; and whether the queried term's meta is already loaded when F3's callback runs on its archive. *Answered (milestone 9): (a) not primed; (b) the address resolves to the term WordPress queries, so F12's one condition is enough. (a) After the main query of a category, a tag and a registered public custom taxonomy archive, reading `_perftitle_title` costs one query (PHPUnit `Title/OverrideTermTest::test_term_meta_priming_is_measured`, dev test run, 2026-12-30). So F12's callback pays at most that one query on the archive's page 1, as §10 says; `Title/OverrideTermTest::test_the_archive_costs_at_most_one_query_and_other_pages_none` pins it. (b) Source, WordPress 7.2 (`$wp_version` in the dev image, read there): `WP::parse_request()` in `wp-includes/class-wp.php` matches the request path against `$wp_rewrite->wp_rewrite_rules()` (`class-wp.php:164`, `preg_match` at `:239`) and copies the matched query vars (`:334`); `/category/shoes/page/2/` gives `category_name=shoes` and `paged=2`, a plain address gives `?cat=3` or `?tag=shoes` as the query vars directly (`:332`). `WP_Query` sets `is_category`, `is_tag` or `is_tax` from the tax query (`class-wp-query.php:997-1003`) and `is_paged` from `paged` (`:1044`). A nested path `/category/parent/child/` is reduced to its last segment, `child` (`wp_basename()` at `class-wp-query.php:1228`), and the queried object is the term `get_term_by( 'slug', … )` finds (`class-wp-query.php:4037`; `wp-includes/taxonomy.php:1127`, `'slug'` at `:1135`). `get_queried_object_id()` (`:4066`) is therefore the term whose meta F12 reads. `url_to_postid()` (`wp-includes/rewrite.php:513`) resolves posts only and is not used. PHPUnit `Title/OverrideTermTest::test_a_nested_category_path_and_plain_addresses_resolve_to_the_term` shows `/category/footwear/boots/`, `?cat=<id>` and `?tag=sale` each get the title of their own term.*

## 16. Sources

- Trimtab SEO: https://wordpress.org/plugins/trimtab-seo/ (version 0.26.15, installs, requirements, free and paid features, the three ways to connect, external services; page copy of 2026-12-11, read 2026-12-19).
- Search Console: https://wordpress.org/plugins/search-console/ (version 3.1.3, installs, ratings by star, tested-up-to warning, requirements, features; page copy of 2026-11-25, read 2026-12-19). Last-updated date 2025-07-16 from the factory research (API, 2026-12-06).
- Nelio A/B Testing: https://wordpress.org/plugins/nelio-ab-testing/ (version 9.0.2, installs, ratings by star, requirements, the free allowance, what it tests; read 2026-12-19).
- Search Engine Insights for Google Search Console: https://wordpress.org/plugins/search-engine-insights/ (version 2.6.5, 2,000+ installs, 4/5 from 4 ratings, per-page Search Console reports, no title test; read 2026-12-19).
- Closed plugins: https://wordpress.org/plugins/ab-rankings-testing-tool/ (closed 2022-08-24, "Security Issue"), https://ja.wordpress.org/plugins/polkadot-tiger/ (suspended 2022-05-06), https://sl.wordpress.org/plugins/wp-experiments-free/ (closed 2025-01-07, "Security Issue"); read 2026-12-19.
- Search Analytics query (address, read-only scope, dates in Pacific time, `dimensions`, the `page` filter and its operators, `aggregationType` and the page rule, `dataState`, `metadata.first_incomplete_date`): https://developers.google.com/webmaster-tools/v1/searchanalytics/query (read 2026-12-19).
- URL inspection result (`lastCrawlTime`: "Last time this URL was crawled by Google using the primary crawler"; RFC 3339 UTC): https://developers.google.com/webmaster-tools/v1/urlInspection.index/UrlInspectionResult (read 2026-12-19).
- Search Console API limits (Search Analytics 1,200 queries a minute per site; URL inspection 2,000 a day and 600 a minute per site; queries filtered by page cost more): https://developers.google.com/webmaster-tools/limits (read 2026-12-19).
- How Google builds title links (the sources it uses, no length limit, the cases where it shows another title, "may take a few days to a few weeks"): https://developers.google.com/search/docs/appearance/title-link (read 2026-12-19).
- Google on testing and cloaking (never show Googlebot something else; run a test only as long as necessary): https://developers.google.com/search/docs/crawling-indexing/website-testing (read 2026-12-19).
- Search Console's measures (impression, click, position as the topmost position averaged, CTR): https://support.google.com/webmasters/answer/7042828 (read 2026-12-19). By page and by property; preliminary data: https://support.google.com/webmasters/answer/17011364 (read 2026-12-19). A click on a duplicate URL "counts toward the canonical URL": https://support.google.com/webmasters/answer/17011259 (read 2026-12-19). Permissions of a restricted user: https://support.google.com/webmasters/answer/7687615 (read 2026-12-19).
- WordPress's title filter: https://developer.wordpress.org/reference/hooks/pre_get_document_title/ (read 2026-12-19).
- Yoast SEO's title filter `wpseo_title`: https://developer.yoast.com/features/seo-tags/titles/api/ (read 2026-12-19). Why a title may not show as entered: https://yoast.com/help/the-seo-title-output-for-the-plugin-doesnt-work-as-expected/ (read 2026-12-19).
- Rank Math's title filter `rank_math/frontend/title`: https://rankmath.com/kb/filters-hooks-api-developer/ (read 2026-12-19).
- The method. Difference of two proportions, its standard error, and "at least 10" successes and failures in each group: OpenIntro Statistics (Diez, Barr, Çetinkaya-Rundel), section 6.2, https://stats.libretexts.org/Bookshelves/Introductory_Statistics/Introduction_to_Statistics_4e_(Diez_et_al.)/06%3A_Inference_for_Numerical_Data/6.02%3A_Difference_of_two_proportions ; point estimate ± 1.96 × SE for 95%: section 5.2 of the same book, https://stats.libretexts.org/Bookshelves/Introductory_Statistics/Introduction_to_Statistics_4e_(Diez_et_al.)/05%3A_Foundations_for_Inference/5.02%3A_Confidence_intervals_for_a_proportion ; difference in differences and its parallel-trend assumption: https://www.publichealth.columbia.edu/research/population-health-methods/difference-difference-estimation (all read 2026-12-19). The textbook's condition that the data are independent does not hold for search impressions; this is why the limits paragraph says the real uncertainty is wider.
- Why before-and-after tests mislead: https://www.searchpilot.com/resources/blog/pitfalls-of-diy-seo-testing ; https://support.seotesting.com/en/article/intepreting-your-test-results-h76zao/ (read 2026-12-19). A single-page test normalised against the site's trend, with periods "of e.g. 2 weeks": https://support.seotesting.com/en/article/single-test-setup-instructions-11esg1/ (read 2026-12-19).
- How the job is done by hand, and for how long: https://seotesting.com/blog/seo-test-page-titles/ (a spreadsheet, daily); https://www.searchenginewatch.com/?p=142822 ("How to perform SEO A/B testing in Google Search Console", 2021-01-20: wait 7 to 14 days; at least 50 pages per group for a split test); https://www.wix.com/seo/learn/resource/seo-a-b-testing-meta-tags ("one to two weeks"); https://cxl.com/blog/time-based-seo-testing/ (2 to 4 weeks); https://rankmath.com/blog/ab-testing ("a few weeks is enough"); all read 2026-12-19. These are why the lengths offered are 14 and 28 days: whole weeks, so both periods hold the same weekdays.
- Click-through rate and position: moving up one position raised relative CTR by 32.3% on average in a study of about 4 million results (Backlinko, first published 2019-08-27, updated 2025-04-16): https://backlinko.com/google-ctr-stats (read 2026-12-19). Why a move of 1.0 position or more gives no verdict.
- Hosted service price: https://seotesting.com/pricing/ (Single Site $50 a month; a 14-day trial, no free plan; read 2026-12-19).
- Google sign-in apps that read Search Console need Google's review: see the sources of factory `specs/performant-indexing-status.md` (read 2026-12-19). Why v0.1 connects with the owner's own key.
