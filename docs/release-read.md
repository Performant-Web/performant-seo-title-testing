# Release read, v0.1

Read of the code at commit `4000c41` (main, 2026-12-24) against SPEC.md, plus one use by hand in a browser. Issue #103.

## What was read

`src/` (all files), `uninstall.php`, the main plugin file's hooks, and `assets/js/screen.js` where a finding led there.

## Security look

- **REST** (`src/Rest.php`): every route registers `permission_callback => Rest::allowed`, which is `current_user_can( Plugin::capability() )`. Requests from the screen carry WordPress's REST cookie nonce, so there is no separate form handler, `admin-post` or `admin-ajax` action.
- **SQL:** values go through `$wpdb->prepare`, `$wpdb->delete` or fixed constants; table names come from `Lifecycle::table()` only. The state filter in `Tests::list` is a bound value.
- **Output:** the admin views (`Panel`, `Screen`, `TestsTable`, `views/result.php`) escape with `esc_html`, `esc_attr` and `esc_url`. The title is escaped where printed; the confirmation text is inside `esc_attr`.
- **WP-CLI** (`src/Cli.php`): reviewed for multisite handling (`--network` paths). Commands run with the operator's shell access.
- **Multisite:** read in code and in `MultisiteTest`; not run on a live network by hand.

## "Must never" (SPEC §6)

| # | Proof |
| --- | --- |
| 1 | PHPUnit `StringsTest::test_no_forbidden_word_ships`, `test_limits_paragraph_equals_the_spec`; `VerdictTest`; `tests/e2e/result.spec.ts` |
| 2 | `VerdictTest` (every F5 criterion) |
| 3 | `Title/StoreTest`, `Jobs/DailyJobTest`; `tests/e2e/no-surprise.spec.ts` |
| 4 | `StringsTest`; no code path in `src/` builds title text (read) |
| 5 | `Title/StoreTest`; the title is set only through WordPress's title filters (`Title/Override.php`, read) |
| 6 | `tests/e2e/title-override.spec.ts` (logged-out, administrator and Googlebot get the same title); `Override.php` reads no user agent, cookie or login state (read) |
| 7 | `tests/e2e/fresh-install.spec.ts`, `tests/e2e/org/no-outbound.spec.ts`; `Core/Http.php` host list (read) |
| 8 | `Google/CredentialsTest` (foreign `token_uri` refused, key not in stored data); `tests/e2e/google-connect.spec.ts` |
| 9 | `TestsTest`, `Jobs/DailyJobTest`, `Core/JobsTest` |

## Parity table (SPEC §4), v0.1 rows

| Row | Proof |
| --- | --- |
| Reads clicks, impressions, CTR, position, page and rest of site | `Jobs/DailyJobMeasureTest`, `tests/e2e/test-run.spec.ts` |
| Connects with a service account | `Google/TokenTest`, `PropertyTest`, `tests/e2e/google-connect.spec.ts` |
| Nothing written until the owner applies it | `Title/StoreTest`, `tests/e2e/no-surprise.spec.ts` |
| Original title recorded, one-click restore | `TestsTest`, `tests/e2e/keep-restore.spec.ts` |
| Re-reads the page after a change, and daily | `Title/ReaderTest`, `Jobs/DailyJobTest` |
| Before/after result against the rest of the site, free | `VerdictTest`, `tests/e2e/result.spec.ts` |

The "not doing" rows were checked by absence: no audit, proposal, import or export code in `src/`.

## Used by hand

Dev site (WordPress 7.2, PHP 8.3, Action Scheduler and Query Monitor active), Chrome via DevTools, logged in as admin. The plugin was active, with no Google key.

| Flow | 1280 px | 390 px |
| --- | --- | --- |
| Tests tab, no tests | Seen: empty-state notice, new-test form, Keep data box, diagnostics block. Nothing cut off. | Seen: one column, form fields full width, tabs fit on one line, diagnostics readable. |
| Google tab (connect form) | Seen in code and the spec only. | Seen: six steps, key box, file chooser, Connect button. Nothing cut off. |
| Log tab, Start, result, Keep, Restore, uninstall | **Not done by hand.** Starting a test needs a Search Console answer, and the sandbox has no network; the title lab specs above drive these flows. | Not done. |

Seen while using it:

- **Fixed here:** on the Tests tab the browser console showed an uncaught `TypeError` from `screen.js` on every load. The form's "Check page" button carries `data-perftitle-check`, so `initCheck` ran on it, found no progress block and threw, which stopped the setup that follows in the same script. Test: `tests/e2e/screen-script.spec.ts`.
- The page also logs one `ERR_NAME_NOT_RESOLVED`, a request to an outside host from WordPress admin itself (the avatar in the admin bar); it is not ours.
- With no key connected, the Tests tab still shows the new-test form with no pointer to the Google tab. Not changed: it is a wording question, not a defect.

## Not checked

- Starting, running and finishing a test in a browser, and Keep and Restore by hand.
- Uninstall by hand; `UninstallTest` and `tests/e2e/org/lifecycle.spec.ts` cover it.
- A real network install, and any live Google API.
- Yoast SEO and Rank Math by hand (covered by `title-override.spec.ts`).
