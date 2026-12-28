# Rolling back Performant Plugin Conflict Finder

Use this when a new version causes a problem and you want the previous release back. Every claim below is checked against `src/Lifecycle.php` (deactivation and uninstall), `uninstall.php`, `src/Loader/LoaderFile.php` and `src/Session/Cookie.php`.

## Going back to a previous zip

1. **Deactivate the current version** on the Plugins screen. Deactivation ends every running test on the site, and removes the loader file (see below). It does not change your saved plugin list.
2. **Delete the current version** on the Plugins screen. To keep the last test result, tick "Keep the last result when the plugin is deleted" on Tools → Conflict Finder before you delete. Otherwise the result is removed too.
3. **Install the previous zip**: Plugins → Add New Plugin → Upload Plugin, or `wp plugin install <path-to-zip>`.
4. **Activate it**, open Tools → Conflict Finder and press "Install the loader". The loader is removed on deactivation, so nothing from the newer version is left to update.

Rolling back without deactivating first also works, but the loader file then belongs to the newer version. The screen says "The loader is out of date" and offers "Update the loader"; no test can start until you press it.

## What the plugin stores

Everything is per site. The plugin has no custom tables, no user, post, term or comment meta, and no scheduled events.

| What | Where | Removed by deactivation | Removed by uninstall |
| --- | --- | --- | --- |
| Site secret, used to sign the test cookie | option `perfconflict_secret` | No | Yes |
| Test records (one per running or recently expired test) | option `perfconflict_sessions` | Yes, all of them | Yes |
| Last test result | option `perfconflict_last_result` | No | Yes, unless "keep data" is ticked |
| Loader version | option `perfconflict_loader_version` | No | Yes |
| "Keep data" flag | option `perfconflict_keep_data` | No | Yes, always |
| Loader file | `WPMU_PLUGIN_DIR/performant-plugin-conflict-finder-loader.php` (normally `wp-content/mu-plugins/`) | Yes | Yes |
| Test cookie, `perfconflict_` plus `COOKIEHASH`, one hour | the administrator's browser | Cleared | Cleared |

The plugin never writes `active_plugins`, `active_sitewide_plugins`, `template` or `stylesheet`. During a test it only filters how they are read for that administrator.

## What deactivation stops

- Every running test ends (the test records are deleted) and the test cookie is cleared.
- The loader file is removed, so no plugin is switched off for anyone, and the banner, the admin-bar item and the end-test link stop appearing.
- On a network deactivation, tests end on every site.
- The saved plugin list and the options above are left as they were, except the test records.

## What uninstall removes

- The loader file, the five options above (the last result only when "keep data" is not ticked), and the test cookie.
- On multisite, the options are removed on every site, in id order, and the loader file once.
- Uninstall runs `uninstall.php`, which calls `Lifecycle::uninstall()`.
