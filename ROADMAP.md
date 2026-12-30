# Roadmap

**Now: v0.1** (the free scope in SPEC §7, and every **v0.1** row of the parity table in SPEC §4). The planner fills this repo's queue with `ready` issues from SPEC.md; the developer takes the highest-priority, then oldest, pickable one (factory DECISIONS rows 90, 94 and 108).

**Build order:** Milestone 1: `Lifecycle`, the table, the title lab (§12), `Title\Store`, `Title\Override`, `Title\Reader`, F3, and F2 and F6 with Google stubbed as connected. Milestone 2: F1 and the Google half of F2 (the preview numbers). Milestone 3: `Periods`, `Verdict`, the daily check, F4 and F5. Milestone 4: F7, the status header, WP-CLI, Copy diagnostics, the multisite suite. Open questions 1, 2 and 5 touch milestone 1; 6 touches milestone 2; 3 and 4 touch milestone 3.

**Then: v0.2** (the **v0.2** lines of SPEC §4 and §7, and F9 to F11 in §8). v0.2 issues do not wait for the v0.1 release (Mike, 2026-12-25); they are pickable as soon as the part of v0.1 they build on exists.

**v0.2 build order:** Milestone 5 (needs milestone 1): F9, the posts page in `Tests\Starter` and `Title\Override`, with open question 7 answered first in the title lab. Milestone 6 (needs milestone 2): `Google\Client`'s page-grouped call, `Pages\Finder` and F10, with open question 8 recorded first. Milestone 7 (needs milestone 3): `Google\Client`'s date-grouped call, `Admin\Chart` and F11. The three are independent of each other.

**v0.3 build order** (SPEC §7 and §8 v0.3 flows): Milestone 8: the email when a test finishes (`Mail\Finished`). Milestone 9 (needs milestone 8, and milestones 1 and 4 on which it builds): term archives, F12: open question 10 recorded first in the title lab, then the `object_type` migration in `Lifecycle`, `Tests\Starter`, `Title\Store`, `Title\Override`, `delete_term`, `Admin\Labels`, and the §14 uninstall and recount lines. Then meta description tests.

**Later:** feedback from the first users, then the answers to the seven later items in SPEC §7 (decided in #174, 2026-12-30): **v0.3**, in this order: email when a test finishes (opt-in tickbox, `wp_mail`), term archives (with its uninstall review), meta description tests (Yoast SEO and Rank Math sites only). **Not doing:** ending a test on a date without a click; other search engines (one per version, if users ask); date and author archives. **Later:** several tests at once, until the first users ask. Then the Pro candidates in SPEC §7 (in the Pro repo, once v0.1 ships).
