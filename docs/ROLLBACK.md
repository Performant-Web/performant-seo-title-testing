# Rollback

How to go back to a previous version of Performant SEO Title Testing, and what the plugin leaves in the database when it is turned off or removed. Each claim names the code that does it, so you can check it against the version you run.

## Going back to a previous zip

- **From 0.1.0:** there is no earlier version. Rolling back means turning the plugin off (deactivate) and then removing it (delete). Choose "Keep data" first if you may want the tests back later (see below).
- **From a later version:** keep the zip of the version you are on. To go back, deactivate the plugin, delete it, install the older zip and activate it. The older version does not undo database changes a newer version made: its migrations run only upwards from the stored version, and `Lifecycle::table_ready()` treats a stored version at or above its own as ready, so it does not try to reshape the table. (`src/Lifecycle.php`)

## What deactivating does

- Stops the daily check and removes its schedule. (`Lifecycle::deactivate()`, `src/Lifecycle.php`)
- Stops showing the applied titles. The plugin's title filters are only added while it is active, so each page shows the title its SEO plugin or WordPress gives it. (`Title\Override::register()`, `src/Title/Override.php`)
- Does not delete anything: the tests table, the event log, the titles stored on the posts (post meta), the applied-title count and the Google key all stay.
- A test that was running is not changed on deactivation. When the plugin is activated again, a running test is stopped with the reason `deactivated`, and its title is applied again until you choose. (`Lifecycle::activate()` and `recount_and_stop()`, `src/Lifecycle.php`)
- On a network, deactivation stores the time in the network option `perftitle_deactivated_at`. Each site catches up the next time you open the plugin's screen or run its WP-CLI commands. (`Lifecycle::deactivate()`, `Lifecycle::catch_up()`)

## What deleting does

Deleting runs `uninstall.php`, which calls `Lifecycle::uninstall()`. Unless "Keep data when the plugin is deleted" is ticked on that site, it removes:

- the tests table, `{prefix}perftitle_tests`, and the test rows in it;
- the titles stored on the posts, the post meta `_perftitle_title`;
- every option whose name starts with `perftitle_` (settings, state, the event log `perftitle_events`, the applied-title count `perftitle_applied`, the database version `perftitle_db_version`), and the "Keep data" setting itself;
- the transient `perftitle_google_token` (the Google access token) and any other `perftitle_` transient;
- the daily-check schedule: the WP-Cron event `perftitle_daily_check` and the Action Scheduler actions in the `perftitle` group.

The Google key and its property choice (`perftitle_google_key`, `perftitle_google_property`) are deleted in every case. (`Lifecycle::uninstall_site()`, `src/Lifecycle.php`)

With "Keep data" ticked, the tests table, the post meta, the event log `perftitle_events`, the applied-title count `perftitle_applied` and the database version `perftitle_db_version` stay. Installing the plugin again then shows the kept titles again, and the tests and log are there. The Google key is still deleted. (`Lifecycle::KEPT_OPTIONS`, `Lifecycle::uninstall_site()`)

On a network, each site is handled on its own, with its own "Keep data". Run `wp performant-title cleanup --network` before deleting on a large network; it does the same work for each site and records that it finished in the network option `perftitle_cleaned`. (`src/Cli.php`, `Lifecycle::uninstall()`)

## Checking what is left

Run these on the site, with the plugin deleted, to confirm nothing remains:

```sh
wp option list --search='perftitle_*'
wp db query "SHOW TABLES LIKE '%perftitle_tests'"
wp eval 'global $wpdb; echo $wpdb->get_var( "SELECT COUNT(*) FROM $wpdb->postmeta WHERE meta_key = '"'"'_perftitle_title'"'"'" ), "\n";'
wp cron event list | grep perftitle
```

Each should print nothing (or `0` for the count) unless "Keep data" was ticked.
