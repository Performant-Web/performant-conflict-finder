# SPEC: Performant Conflict Finder

<!-- This file moves to a public repo. Facts about other plugins only: nothing about the companies behind them, and nothing about our plans. -->

| Field | Value |
| --- | --- |
| Slug | `performant-conflict-finder` (free on WordPress.org: yes, "Plugin not found" from the API on 2026-12-24; recheck before submission) |
| Status | approved 2026-12-25 |
| Category | site-health-performance |
| Last updated | 2026-12-28 |
| Minimum versions | WordPress 6.8, PHP 8.0 (factory `research/PRODUCTION_PROFILE.md`) |
| Research | factory `research/performant-conflict-finder.md` (figures of 2026-12-24) |
| Prefix | `perfconflict_` (options, hooks, cookie, query arguments); namespace `Performant\ConflictFinder`; menu Tools → Conflict Finder |

## 1. One-liner

Find which plugin causes a problem by switching plugins off in halves, for your own session only. Visitors never see the change.

(128 characters.)

## 2. The problem and who has it

Something on a site is broken after an update or a new plugin, and the usual advice is "disable all plugins, then turn them on one by one". Doing that by hand on a live site takes the site down for visitors; the existing tools that automate it have a record of leaving sites stuck in test mode or broken.

| User | Job they hire it for | How they'll judge it |
| --- | --- | --- |
| Site owner or administrator | Name the plugin that causes a problem without taking the site down | The plugin is named; visitors saw nothing; the site is exactly as before |
| Developer or agency | Do the same on a client's site in minutes, and hand over evidence | Few steps; always a way out; a plain-text note to paste into a support ticket |
| Plugin support staff (answering a user) | Ask the user for one tool that gives a clear answer | The result says what was tested and what was found |

## 3. Evidence: the pains we fix

Titles read from the review pages on 2026-12-24. Counts by keyword are approximate.

| # | Pain (their words) | Source links | Our answer |
| --- | --- | --- | --- |
| P1 | The test mode broke the site: "Troubleshooting mode will screw your website", "Bricked my site", "Killed my WooCommerce shop on Enfold" | [Health Check & Troubleshooting reviews](https://wordpress.org/support/plugin/health-check/reviews/?filter=1) | The saved list of active plugins is never written (F2, §6.1) |
| P2 | The test mode never ends: "IT STUCKS IN TROUBLESHOOTING MODE", "Even after deactivation, it makes all plugins and theme stop work" | same | An exit on every page, a short cookie, and an automatic end (F4) |
| P3 | Locked out: "I lost access to my admin page", "Dumped me to a 403 page" | [Health Check](https://wordpress.org/support/plugin/health-check/reviews/?filter=1), [Plugin Detective reviews](https://wordpress.org/support/plugin/plugin-detective/reviews/?filter=1) | An end-test URL that works without opening our screen (F4) |
| P4 | Data lost: "CORRUPTS DATABASE", "It deleted data!!", "Deleted my theme data" | both review pages | No data is written, and the theme is never switched (§6.1, §6.2) |
| P5 | Instant crash: "Instantly crashed my site", "Wrecked my site" (8 of the 12 low-star titles of Plugin Detective) | [Plugin Detective reviews](https://wordpress.org/support/plugin/plugin-detective/reviews/?filter=1) | A fatal error in a test ends it by itself (F4); dependencies are kept together (F3) |
| P6 | Not maintained: "Nobody seems to care", "Authors are slow to fix issues" | [Health Check reviews](https://wordpress.org/support/plugin/health-check/reviews/?filter=1) | The plugin is small and covered by tests in CI on every WordPress release |

Not found: forum threads asking for a "plugin conflict" tool were not counted (research open question). The need is shown by Health Check & Troubleshooting's 200,000+ installs and by four newer tools doing the same job; a count of requests is not.

## 4. Competitors and our angle

Figures from the plugins' wordpress.org pages and the WordPress.org API, 2026-12-24.

| Plugin | Active installs | Last updated | Rating | Does well | Falls short |
| --- | --- | --- | --- | --- | --- |
| [Health Check & Troubleshooting](https://wordpress.org/plugins/health-check/) | 200,000+ | 2024-07-25 | 3.6/5 (181; 63 at 1–2★) | Widely known; site-health checks plus a troubleshooting mode for your own session | Not updated since 2024-07 (tested up to 6.6.12); reviews say the mode broke or stuck on |
| [Plugin Detective](https://wordpress.org/plugins/plugin-detective/) | 5,000+ | 2026-12-15 | 4.0/5 (49; 12 at 1–2★) | Automated conflict search | 8 of 12 low-star titles say it crashed the site; one says it deleted data |
| [WP Safe Mode](https://wordpress.org/plugins/wp-safe-mode/) | 2,000+ | 2026-09-24 | 4.3/5 (8) | Maintained | One 1★ review: "Had to restore my website because of this thing" |
| [Troubleshooting](https://wordpress.org/plugins/troubleshooting/) | 1,000+ | 2026-11-10 | 1.0/5 (1) | Health Check's troubleshooting mode on its own | One rating, 1★ |
| [Tahhan Conflict Detective](https://wordpress.org/plugins/tahhan-conflict-detective/) | 0 | 2026-12-22 | none | New | No installs yet |

**Our angle in one sentence:** the same job, done so that it cannot change the site for anyone else and always has a way out.

**Parity with the closest competitor's free version.** Health Check & Troubleshooting and Plugin Detective, read from their wordpress.org pages on 2026-12-24 (the research did not read Health Check's readme in full; the table stands for v0.1, and both readmes are re-read before the WordPress.org submission, where any missing free feature becomes a row).

| Their free version | Ours (v0.1 / later / not doing) | Where (§ or F-number) |
| --- | --- | --- |
| Troubleshooting mode: plugins off for your own session only | v0.1 | F1, F2 |
| Automated search for the plugin that causes a problem (Plugin Detective) | v0.1 | F2 |
| Choose which plugins stay on during a test | v0.1 | F1 |
| Switch the theme to a default theme during a test | not doing | §7 |
| Turn plugins on one by one by hand in the mode | later | §7 |
| Site Health checks (PHP info, file integrity, mail test) | not doing (WordPress core's Site Health does these) | §7 |
| A result you can paste into a support request | v0.1 | F5 |
| Turn plugins on or off one by one by hand in the mode (the row marked later above) | **v0.2** | F7, F8 |

## 5. Search keywords

| Field | Value |
| --- | --- |
| Head keyword phrase (in the name) | plugin conflict |
| Tags (up to 5) | plugin conflict, troubleshooting, debug, deactivate plugins, find problem |
| Other phrases for the readme | "which plugin is causing the problem", "disable all plugins one by one", "white screen", "troubleshooting mode", "plugin compatibility" |

How these were chosen: NAMING.md rule 2; the phrases people type are the ones in the existing tools' names and reviews. No search volumes were measured. No competitor name is used as a tag.

## 6. Must never

On top of STANDARDS.md §1. Each has a test in §12.

1. **Never write the saved list of active plugins** (`active_plugins`, `active_sitewide_plugins`) or activate or deactivate any plugin. A test only changes what is loaded for one session. Writes to those options by any code during a test are discarded (F2).
2. **Never switch themes, and never change any data.** The only things written during a test are our own cookie and our own session record.
3. **Never affect anyone but the person testing.** Visitors and other administrators get the normal site on every request.
4. **Never leave a test with no exit.** Every admin page shows the banner with the end button, the front end shows an exit item in the admin bar, an end-test URL works with no screen, the cookie is short-lived, and a logout or a fatal error in the test ends it.
5. **Never accept the plugin list from the browser.** The cookie holds a signed token only; the list lives on the server.
6. **Never start a test while a plugin update or a database upgrade is pending,** and never run an update, install, activation, deactivation or deletion while a test is on (F3).
7. **Never leave our must-use file behind.** Deactivation and uninstall remove it (F6).
8. **Never guess.** If the problem is not in a plugin, or needs two plugins together, say so plainly rather than name one (F2).
9. **Never send anything anywhere.** No outside request, no report upload (§13).

## 7. Scope

All of it free (STANDARDS.md §2). No trialware.

| Capability | In v0.1 |
| --- | --- |
| Install of the one must-use file, by the administrator's own action, with a plain explanation | yes |
| Test for the administrator's own session only (plugins only) | yes |
| Automatic search in halves, "Still broken / Fixed" at each step | yes |
| Baseline steps: all optional plugins off, then back on | yes |
| Choose plugins to keep on during the test | yes |
| Dependencies kept together (`Requires Plugins`) | yes |
| Refuse while updates or a database upgrade are pending | yes |
| "Needs two plugins together" and "not a plugin" results, stated plainly | yes |
| Banner on every admin page, admin-bar exit item, end-test URL, short cookie, end on logout or fatal | yes |
| Page-cache bypass for test requests | yes |
| Result as plain text to copy, made on the site | yes |
| Multisite (super administrator; see §11) | yes |

**v0.2** (written from the lines above marked later; all of it free):

| Capability | In v0.2 |
| --- | --- |
| **v0.2:** Manual test: start by hand, or switch from the search, then turn plugins off and on one at a time, with their dependencies moving together | yes |
| **v0.2:** Mark "Fixed" in a manual test, and a plain result that never names a plugin the tester did not isolate | yes |

**v0.2 not in, and why:** switching the theme stays "not doing" (it is a separate decision for Mike, see the PR description); returning from a manual test to the automatic search is not offered, because the search's steps would no longer match what the tester did by hand (end the test and start a new one).

**Not doing (v1), and why:**
- Switching the theme: theme settings (customizer values) are stored per theme, and a wrong switch reads as lost data (P4). A later version would be a separate decision.
- Testing pairs of plugins automatically: v0.1 says plainly when two are needed and lists the candidates.
- Fixing the conflict, or changing the saved list of active plugins for the owner: the owner does that on the Plugins screen after the test.
- Site Health checks, PHP info, file checks: WordPress core does these.
- Any report sent to anyone, and any outside service.

## 8. User flows and acceptance criteria

v1 is done when every box is checked. "The tester" is a user with `activate_plugins` (on multisite, a super administrator).

1. **F1. Install the loader and start a test:** Tools → Conflict Finder → read what the must-use file is and does → "Install the loader" → tick plugins to keep on (optional) → "Start the test".
   - [ ] Given the tester presses "Install the loader" and `wp-content/mu-plugins/` is writable, when it finishes, then one file `performant-conflict-finder-loader.php` exists there, written whole (to a temporary name, then renamed), and the screen shows its path.
   - [ ] Given the folder does not exist, when the tester presses the button, then the folder is created; given it cannot be written, then the screen says so, shows the file's text to place by hand, and no test can start.
   - [ ] Given a file with that name already exists that we did not write (it lacks our marker line), when the tester presses the button, then nothing is overwritten and the screen says so.
   - [ ] Given the loader is not installed, when the tester looks at "Start the test", then it is disabled with the reason.
   - [ ] Given a user without `activate_plugins`, when they request any of our actions, then it is refused; a request without a valid nonce is refused.
   - [ ] Given the tester starts a test, when it begins, then a cookie is set with `HttpOnly`, `SameSite=Lax` and `Secure` on HTTPS, valid for one hour, and only the tester's browser has it.
   - [ ] Given the plugins the tester ticked "keep on", when any step runs, then those plugins are on in every step, with their required plugins.

2. **F2. Find the plugin:** the screen asks the tester to look at the problem (a link opens their site or admin page inside the test) → "Still broken" or "Fixed" → next step → … → one plugin named.
   - [ ] Given a test starts, when the first step runs, then all optional plugins are off (the baseline). If the tester answers "Still broken", then the result is "Not a plugin: the problem remains with every optional plugin off", with the likely other causes (theme, WordPress core, server, a plugin kept on or a must-use plugin) and the test ends.
   - [ ] Given the baseline answer is "Fixed", when the next step runs, then half of the suspects are switched off and the rest are on.
   - [ ] Given 24 suspects and a single culprit, when the tester answers truthfully, then the culprit is named in at most ⌈log₂ 24⌉ = 5 levels, with at most two questions at a level.
   - [ ] Given a step with half A switched off, when the tester answers "Fixed", then the culprit is in A and the next step splits A; when "Still broken", then half B is tried next; when B is also "Still broken", then the result is "Needs two plugins together", listing the plugins of A and B, and the test ends.
   - [ ] Given one suspect remains, when it is reached, then the result names it, its version, and the steps taken (a list of step number, plugins off, answer).
   - [ ] Given a test is running, when any code writes `active_plugins`, `active_sitewide_plugins`, `template` or `stylesheet`, then the write is discarded and the stored values are unchanged afterwards (checked by reading the database).
   - [ ] Given a test is running and another administrator, or a visitor, loads any page, then the page loads exactly the saved set of plugins.
   - [ ] Given a test request, when it is a front-end or admin page load, then it is sent with `Cache-Control: no-store`, and `DONOTCACHEPAGE` is defined, so a page cache serves no stored copy and stores none.
   - [ ] Given the tester answers, when the next step loads, then the answer is accepted only once per step (a repeated or old answer is refused).

3. **F3. Safe to test:** checks before a test and during one.
   - [ ] Given a plugin update is pending (`update_plugins` shows one), or a WordPress database upgrade is pending (the stored `db_version` differs from the code's), when the tester opens the screen, then "Start the test" is disabled with the reason and a link to the Updates screen.
   - [ ] Given a plugin has `Requires Plugins: woocommerce` and WooCommerce is a suspect, when a step is built, then no step has the plugin on and WooCommerce off. The units that move together are shown on the screen.
   - [ ] Given a chain of plugins where each requires the next, when a step cannot split the suspects without breaking a dependency, then the result names the group ("these plugins depend on each other") and the test ends.
   - [ ] Given a test is on, when the tester or a plugin tries to install, update, activate, deactivate, delete a plugin or theme, switch a theme or update core, then the action is refused with "End the test first".
   - [ ] Given the plugin that is us, when any step runs, then it is on, and it is not a suspect.

4. **F4. Always an exit:** the way out of a test, however it goes.
   - [ ] Given a test is on, when the tester loads any admin page, then a banner shows "Testing: n of m plugins on" with "Still broken", "Fixed" and "End test", above all content.
   - [ ] Given a test is on, when the tester views the front end with the admin bar showing, then it has an item "Testing: end" that ends the test.
   - [ ] Given a test is on and the tester loads `/?perfconflict_end=1` on their own site (no screen needed, no plugin from the test set needed), when the request is handled, then the cookie is removed, the session is deleted, and the tester is sent to Tools → Conflict Finder; the same request without the cookie does nothing.
   - [ ] Given one hour passes, when the cookie expires or the session record is older than that, then the next request loads the saved set of plugins and the stale record is deleted on the next visit to our screen.
   - [ ] Given the tester logs out, when `wp_logout` runs, then the test ends.
   - [ ] Given a plugin in the test set causes a fatal error on a request, when the request ends, then the test ends, the next request loads the normal site, and our screen says a fatal error ended the test and names the file and plugin from the error (when it can).
   - [ ] Given the tester's browser holds a cookie for a test that no longer exists, when any request arrives, then the cookie is removed and the saved set loads.
   - [ ] Given the tester deactivates or deletes our plugin during no test, when it is done, then no test can be left running (see F6).

5. **F5. The result:** what the tester takes away.
   - [ ] Given a plugin is named, when the result shows, then it says the plugin's name and version, that nothing was changed on the site, and links to the Plugins screen and, from the plugin's header, its support page.
   - [ ] Given any result, when the tester presses "Copy", then a plain-text note is offered in a text area that works with no JavaScript, with: WordPress, PHP and plugin versions, the step list, and the result. It holds no email, no URL beyond the home URL's scheme and host, and no option values (CORE C8).
   - [ ] Given a result has been shown, when the tester leaves the screen and returns within the same session, then the last result is still there until the next test starts or the plugin is uninstalled.

6. **F6. Install, deactivate, uninstall:** the file is ours and leaves with us.
   - [ ] Given our plugin is deactivated from the Plugins screen, when it finishes, then every running test is ended, the loader file is removed, and the saved set of plugins is unchanged.
   - [ ] Given our plugin is deleted, when uninstall runs, then the loader file, our options and our cookie are gone (a leftover scan finds nothing).
   - [ ] Given the plugin files are removed by hand (FTP) and the loader file is still there, when any request arrives, then the loader does nothing (it checks our plugin's main file exists) and removes itself where it can.
   - [ ] Given the loader file's version differs from the plugin's, when the tester opens the screen, then it says "The loader is out of date" and offers "Update the loader" (same safe write).

7. **F7. Test by hand (v0.2):** the tester turns plugins off and on one at a time. Tools → Conflict Finder → "Start by hand", or "Switch to manual" in the search. Component: `Manual\ManualSet`, `Admin\ManualPanel`, `Admin\ManualActions` (§9). Same safety as F1 to F6: nothing is saved, only the tester is affected, and every exit of F4 works.
   - [ ] Given the loader is installed, current and nothing is pending (F3), when the tester presses "Start by hand", then a manual test begins with every plugin on (the saved set) and the panel lists each plugin with its version and a "Turn off" button. Given any of those checks fails, then "Start by hand" is disabled with the same reason as "Start the test".
   - [ ] Given a search is running, when the tester presses "Switch to manual", then the plugins that are on in the current step stay as they are, the mode becomes manual, and the search is not resumable (the screen says so before the button is pressed).
   - [ ] Given a manual test, when the tester presses "Turn off" on one plugin, then exactly that plugin, and any plugin that requires it (`Requires Plugins`), are off on the next request; the panel names the plugins that went with it ("also off: …"). When the tester presses "Turn on" on a plugin, then it and the plugins it requires are on, and the panel names them.
   - [ ] Given the plugins the tester ticked "keep on", and our plugin, when the panel is shown, then they show as "Kept on" with no button, and no request can turn them off.
   - [ ] Given a toggle request, when it arrives, then it carries one plugin identifier and a nonce; the identifier must match a plugin in the server's own inventory, else nothing changes and the screen says "Unknown plugin". The new set is built on the server from the stored one; the browser never sends a list (§6.5).
   - [ ] Given a toggle has been accepted, when the same request is sent again, or one from an earlier view of the panel, then it is refused (one use per view, as F2).
   - [ ] Given a manual test is on, when the tester loads any admin page, then the banner shows "Testing by hand: n of m plugins on" with "Fixed" and "End test", and no "Still broken" button; the admin-bar item and the end-test URL work as in F4.
   - [ ] Given a manual test is on, when a plugin that is on causes a fatal error, then the test ends as in F4, and the screen names the last plugin the tester turned on, as a hint, not as a finding.
   - [ ] Given a plugin file is removed from disk during a manual test, when the panel is next built, then it is dropped from the list and the set is rebuilt without it.
   - [ ] Given the tester has made more than 100 toggles, when the next one is accepted, then the oldest history entry is dropped and the note says "earlier toggles omitted" (the session record stays small).
   - [ ] Empty state: given zero or one optional plugin, when the panel is built, then it says there is nothing to turn off by hand and offers "End test". Error state: a refused toggle (unknown plugin, kept on, repeated, test ended) keeps the set as it was and says why. Permission state: a user without `activate_plugins` (on multisite, a site administrator who is not a super administrator) is refused on every manual action, and a request without a valid nonce is refused.

8. **F8. Result of a manual test (v0.2):** what the tester takes away. Component: `Report\ManualNote` (§9).
   - [ ] Given a manual test, when the tester presses "Fixed" and exactly one optional plugin is off compared with the saved set, then the result says "With this plugin off the problem was fixed", names its name and version, and says the tester found it by hand and that nothing was changed on the site.
   - [ ] Given "Fixed" is pressed while more than one optional plugin is off, then the result lists the plugins that were off, says the cause is one of them or a combination, and names none. It offers "Keep testing" (the test stays on) and "End test". It never guesses (§6.8).
   - [ ] Given "Fixed" is pressed while no optional plugin is off, then the result says the problem is gone with everything on, so no plugin can be named, and the test can be ended.
   - [ ] Given any manual result, when the tester presses "Copy", then the plain-text note has the same fields and limits as F5 (versions, no email, no path, no URL past the host, no option value) plus the list of toggles in order, with "by hand" in place of the step list.
   - [ ] Given the result has been shown, when the tester returns within the session, then it is still there until the next test starts or the plugin is uninstalled (it replaces the stored last result, with a `mode` field; a v0.1 result without the field is read as automatic).

## 9. Design

**Components** (one job each):

| # | Component | Job | Depends on |
| --- | --- | --- | --- |
| 1 | `Loader\LoaderFile` | Builds the text of the loader and knows its path, marker line and version | — |
| 2 | `Loader\LoaderInstaller` | Writes the file whole and renames it; removes it; checks it is ours; reports if the folder can't be written | 1 |
| 3 | `loader/loader.php` (the file itself, ~100 lines, no classes from the plugin) | Before plugins load: verifies the cookie, filters the active plugin options to the step's set, discards writes to them, sets cache-bypass headers, handles the end-test URL, ends the test on logout and on fatal error | 5, 6 |
| 4 | `Session\Cookie` | Signs and verifies the token (HMAC with a site secret, bound to the user id and expiry) | secret |
| 5 | `Session\SessionStore` | The test's server-side record: user, suspects, step, history, expiry; at most 5 records | — |
| 6 | `Plugins\Inventory` | Lists installed and active plugins with headers (name, version, `Requires Plugins`), network-active ones on multisite | — |
| 7 | `Plugins\Dependencies` | Groups plugins that must move together (uses WordPress's own dependency data) | 6 |
| 8 | `Search\Bisect` | Pure function: given suspects and answers, returns the next set to switch off, or the result | 7 |
| 9 | `Checks\Preflight` | Pending plugin updates, pending database upgrade, loader present and current | 2 |
| 10 | `Guard\ActionGuard` | During a test, refuses plugin and theme changes and core updates (via `map_meta_cap`) | 5 |
| 11 | `Admin\Banner` | The banner on every admin page and the admin-bar exit item, only during the tester's own test | 5 |
| 12 | `Admin\Screen` | Tools → Conflict Finder: install, start, steps, result, copy | 2, 8, 9 |
| 13 | `Admin\Actions` | `admin-post` handlers (install, start, answer, end), each with capability and nonce | 5, 8 |
| 14 | `Report\Note` | Builds the plain-text result (CORE C8 rules) | 8 |
| 15 | `Lifecycle` | Deactivation (end tests, remove file) and uninstall (CORE C12) | 2, 5 |

**v0.2 components** (added in v0.2; the 15 above do not change, except that `Admin\Banner` (11) shows the manual wording of F7 and `Session\SessionStore` (5) holds the three fields below):

| # | Component | Job | Depends on |
| --- | --- | --- | --- |
| 16 | `Manual\ManualSet` | Pure function: given the current set, one plugin and on or off, returns the new set with dependency groups moved together and the plugins that moved with it | 7 |
| 17 | `Admin\ManualPanel` | Draws the list of plugins with their buttons, the "also off" notice and the empty and error states | 16, 12 |
| 18 | `Admin\ManualActions` | `admin-post` handlers `perfconflict_manual`, `perfconflict_toggle`, `perfconflict_mark`, each with capability, nonce and one-use check | 5, 16 |
| 19 | `Report\ManualNote` | Builds the plain-text result of F8 (CORE C8 rules) | 16 |

CORE components: no new ones. The loader (3) is unchanged: a manual set is stored in the session like a step's set, and its fatal record also keeps the session's `mode` and `toggles` (F7's hint).

CORE components used: C1 bootstrap, C3 admin UI kit, C8 copy diagnostics, C12 lifecycle. Not used: C5, C6, C7, C11 (no job runner, no log, no outside call, no licence).

**Data:**

| Setting / stored data | Where stored | Default | Removed on uninstall? |
| --- | --- | --- | --- |
| Site secret for signing | option `perfconflict_secret`, autoload off, created on first install of the loader | none | yes |
| Sessions (token, user id, suspects, kept-on list, step, answers, expiry) | option `perfconflict_sessions`, autoload off; at most 5; an ended one is deleted at once, an expired one at the next test start or screen visit | empty | yes |
| Last result (plugin names, versions, steps, time) | option `perfconflict_last_result`, autoload off; replaced by the next test | none | yes |
| Loader version | option `perfconflict_loader_version`, autoload off | none | yes |
| Keep data (on uninstall, keeps only the last result) | option `perfconflict_keep_data`, autoload off; set by the checkbox on the screen | off | yes |
| Loader file | `wp-content/mu-plugins/performant-conflict-finder-loader.php` | not written | yes (also on deactivation) |
| Cookie | `perfconflict_` + `COOKIEHASH`, HttpOnly, one hour | not set | cleared when the test ends |

**v0.2 data:** no new option, table or cookie. The session record (option `perfconflict_sessions`) gains `mode` (`search` or `manual`; a record without it is `search`), `off` (plugin files turned off by hand) and `toggles` (at most 100 entries of plugin file, on or off, time). The last result gains `mode`. Plugin files and times are not personal data. Records last at most one hour, so no migration is needed; a v0.1 record is read as `search`. Removed on uninstall with the options above.

No custom tables. Multisite: options are per site; the loader file is network-wide (one file serves every site).

**Hooks and REST:** no REST routes in v0.1. `admin-post` actions `perfconflict_install`, `perfconflict_start`, `perfconflict_answer`, `perfconflict_end`, `perfconflict_keep_data`, each requiring `activate_plugins` (super administrator on multisite) and a nonce, except the end-test URL, which needs only the valid cookie (ending a test can only help). One developer filter: `perfconflict_keep_on` (array of plugin files always kept on, for hosts and agencies).

**v0.2 hooks:** `admin-post` actions `perfconflict_manual` (start by hand or switch), `perfconflict_toggle` (one plugin identifier) and `perfconflict_mark` (the "Fixed" of a manual test), same capability and nonce rules. No REST routes and no new filter.

**Admin UI:** one submenu, Tools → Conflict Finder. The status header shows one of: "Ready", "Loader not installed", "Loader out of date", "Not safe to test: updates pending", "Testing". Empty state: the introduction. Error state: the reason and the fix. Loading: steps are full page loads, no JavaScript is needed. The banner and the admin-bar item show only during the tester's own test; they are the one feature that appears outside our screen (STANDARDS N1: an owner-started feature, listed here).

**Component → flows map:**

| Component (path) | Flows (§8) | Roles |
| --- | --- | --- |
| `src/Loader/*`, `loader/loader.php` | F1, F2, F4, F6 | administrator |
| `src/Session/*` | F1, F2, F4 | administrator |
| `src/Plugins/*` | F2, F3 | administrator |
| `src/Search/*` | F2, F3 | administrator |
| `src/Checks/*` | F1, F3 | administrator |
| `src/Guard/*` | F3 | administrator |
| `src/Admin/Banner` | F4 | administrator, editor (must not see it) |
| `src/Admin/Screen`, `src/Admin/Actions` | F1, F2, F4, F5 | administrator, editor (refused), super administrator (multisite) |
| `src/Report/*` | F5 | administrator |
| `src/Lifecycle` | F6 | administrator |
| `src/Manual/*` (v0.2) | F7 | administrator |
| `src/Admin/ManualPanel`, `src/Admin/ManualActions` (v0.2) | F7, F8 | administrator, editor (refused), super administrator (multisite) |
| `src/Report/ManualNote` (v0.2) | F8 | administrator |

## 10. Performance budget

| Context | Budget | How measured |
| --- | --- | --- |
| Front-end page, no test cookie (active vs inactive) | +0 queries, 0 bytes of our output; the loader does one `isset` on the cookie | QUALITY.md §5, PR gate |
| Any request with a valid test cookie | +1 query (reading our sessions option, autoload off); the saved options are only filtered | a test that counts queries |
| Our admin screen (starting budget, set after the first measurement) | ≤ 15 queries on the large fixture | QUALITY.md §5 |
| Banner on other admin pages | 0 queries when there is no cookie; reuses the one read when there is | a test |
| Background work | none | — |
| **v0.2:** a request with a valid cookie in manual mode | same +1 query as above; the toggle history rides in the same record | a test that counts queries |
| **v0.2:** the manual panel | ≤ 15 queries on the large fixture, and ≤ 200 plugins listed without a second query per plugin | QUALITY.md §5 |

Time budgets are measured nightly or at release, not as a PR gate (DECISIONS row 109).

## 11. Compatibility

- Versions: `research/PRODUCTION_PROFILE.md` floors and matrix (PHP 8.0 to 8.5, WordPress 6.8 to trunk). `Requires Plugins` is core from 6.5, so no fallback is needed.
- Runs alongside: the conflict set, including a page-cache plugin (LiteSpeed Cache), a security plugin that blocks unknown cookies or watches file changes, an object cache, WooCommerce and an add-on that requires it, and a page builder.
- Page caches and CDNs: a test request carries `Cache-Control: no-store` and `DONOTCACHEPAGE`. A CDN that ignores both and serves a stored page is a known limit; the screen says so on its help text.
- Object cache: only the value read is filtered; nothing is written, so the real site's cached options are unchanged.
- Multisite: supported for a super administrator, from a site's own Tools screen. The test covers that site's active plugins and the network-active ones, filtering both options. The loader file is network-wide. A site administrator who is not a super administrator cannot start a test. Network activation is required (the plugin is activated for the network or its screen is unavailable).
- Block editor, classic editor, shortcodes, widgets: not used.
- WooCommerce: nothing is stored in orders; no HPOS declaration is needed beyond declaring compatibility. It is declared compatible with HPOS and block checkout because it touches neither.

## 12. Tests that prove it

| Pain # / flow # | Test (type, file) | Passes when |
| --- | --- | --- |
| §6.1, P1, F2 | e2e, `tests/e2e/never-writes-plugin-list.spec.ts` | Through a whole test, and with a plugin that calls `update_option('active_plugins')`, the stored value is byte-identical before and after |
| §6.3, F2 | e2e, `tests/e2e/other-users-unaffected.spec.ts` | A second browser context, and a logged-out visitor, load the saved plugin set at every step |
| F2 | unit, `tests/phpunit/Search/BisectTest.php` | For every suspect count 1 to 64 and every single culprit, the culprit is found within the stated number of levels; with one culprit in each half the result is "needs two plugins together"; "all off still broken" gives "not a plugin" |
| F2 | e2e, `tests/e2e/find-the-plugin.spec.ts` | With a fixture plugin that echoes a marker or throws, the test names it using only the answer buttons |
| F3, P5 | unit, `tests/phpunit/Plugins/DependenciesTest.php` | No step ever puts a dependent on with its required plugin off, for chains, diamonds and a plugin that requires a missing one |
| F3 | e2e, `tests/e2e/refuse-when-pending.spec.ts` | A pending plugin update or a lower stored `db_version` disables the start with the reason |
| F3 | e2e, `tests/e2e/actions-refused-during-test.spec.ts` | Plugin install, update, activate, deactivate, delete, theme switch and core update are refused during a test |
| P2, P3, F4 | e2e, `tests/e2e/exit.spec.ts` | The banner is on every admin screen and the admin-bar item is on the front end; the end URL ends the test with no screen; logout ends it; the cookie expires with the clock moved one hour; an editor never sees the banner |
| P5, F4 | e2e, `tests/e2e/fatal-ends-test.spec.ts` | A fixture plugin that fatals in the test set ends the test and the next request is the normal site |
| F1 | unit and e2e, `tests/e2e/loader-install.spec.ts` | Written whole; a foreign file of the same name is not overwritten; a read-only folder shows the text; a stale loader is detected |
| F1 | e2e, `tests/e2e/permissions.spec.ts` | Editor, subscriber and logged-out requests to every action fail; no nonce fails; on multisite a site administrator is refused |
| F2 | e2e, `tests/e2e/cache-bypass.spec.ts` | With a page cache active, a test request is not served from, and not stored in, the cache |
| §6.9 | e2e, the org zero-outbound test | No outside request on any page load or action |
| F6 | e2e, `tests/e2e/lifecycle.spec.ts` | Deactivate removes the file and ends tests; uninstall passes the leftover scan; an orphaned loader does nothing |
| F5 | unit, `tests/phpunit/Report/NoteTest.php` | The note contains none of: an email, a path, a URL past the host, an option value |
| P4 | e2e, `tests/e2e/no-data-change.spec.ts` | A database comparison before and after a whole test shows only our options changed |
| **v0.2:** F7 | unit, `tests/phpunit/Manual/ManualSetTest.php` | For chains, diamonds and a missing requirement, every toggle leaves no plugin on with a required plugin off; turning off then on returns the same set; the "also off" list is exact |
| **v0.2:** F7, §6.5 | e2e, `tests/e2e/manual-toggle.spec.ts` | The panel turns a fixture plugin off and on with its marker appearing and disappearing; an unknown identifier, a kept-on plugin, a repeated request and a missing nonce change nothing |
| **v0.2:** F7, §6.1, §6.3 | e2e, `tests/e2e/manual-never-writes.spec.ts` | In a manual test the stored plugin list is byte-identical before and after, and a second browser context loads the saved set at every toggle |
| **v0.2:** F7, F4 | e2e, `tests/e2e/manual-exit.spec.ts` | The banner (manual wording), the admin-bar item, the end URL, logout, cookie expiry and a fatal all end a manual test; an editor never sees the banner |
| **v0.2:** F7 | e2e, `tests/e2e/manual-permissions.spec.ts` | Editor, subscriber, logged-out requests and a multisite site administrator are refused on the three new actions |
| **v0.2:** F8 | unit, `tests/phpunit/Report/ManualNoteTest.php` | One plugin off names it; two or more name none; none off says no plugin can be named; the note has no email, path, URL past the host or option value |

Edge cases to test: zero or one active plugins; 200 active plugins; a plugin with a missing dependency; a must-use plugin that breaks; the tester's own login plugin as a suspect (offer "keep on"); a fatal on the very first step; two tabs of the same test; a cookie from a deleted test; multisite with a network-active suspect; a read-only `mu-plugins` folder; a site where `wp-content` is relocated (`WPMU_PLUGIN_DIR`).

**v0.2 edge cases:** a manual test started from the search; 100 or more toggles; a plugin deleted from disk mid-test; a dependency group of three turned off from its last member; "Fixed" with everything on.

## 13. Privacy, security and outside connections

- **External requests:** none. No telemetry, no report upload. The readme's "External services" section says "None".
- **Personal data:** none stored beyond a user id inside a session record, deleted when the test ends. An expired record is ignored by the loader at once and deleted at the next test start, the next visit to our screen, deactivation or uninstall (F4). Nothing for the exporter or eraser; the session record holds no personal data other than the id. The privacy-policy text says the plugin stores a short-lived cookie for the person testing.
- **Security:** capability and nonce on every action (STANDARDS §3.1); the end-test URL needs the valid cookie only. The cookie is signed with HMAC-SHA256 over token, user id and expiry, compared in constant time. The plugin list is never read from the browser. During a test the user id in the session must match the logged-in user once WordPress has authenticated the request; if not, the test ends. The written file is built from constants, never from input, and written to a fixed path.
- **The loader file:** the screen says plainly what it is and why. The security-plugin warning: some security plugins flag a new file in `mu-plugins/`; tell the plugin's owner this is ours.
- **Escaping:** all plugin names and error text escaped late; file paths in the fatal-error message are shown relative to `wp-content`.

## 14. Install, upgrade, deactivate, uninstall

- **Install (activation):** creates nothing on disk. The loader is written only when the administrator presses "Install the loader" (F1), so activation can never be the cause of a problem on a page load.
- **Upgrade:** a new version marks the loader as out of date if its text changed; no test is ever started on an out-of-date loader. A running test survives an upgrade only if the loader is current; otherwise it ends. No stored data changes shape in v0.1; a later change adds a versioned migration with a test from every released version.
- **Deactivate:** ends every test, removes the loader file, changes nothing else (not the saved plugin list).
- **Uninstall:** removes the loader file, our five options (`perfconflict_secret`, `perfconflict_sessions`, `perfconflict_loader_version`, `perfconflict_last_result`, `perfconflict_keep_data`) and the cookie. With "keep data" ticked, only the last result is kept; the keep flag and the other four options are removed in every case, and the loader file is always removed.

## 15. Open questions

1. ~~Re-read both readmes and complete §4's parity table.~~ Closed 2026-12-27 (lead decision, issue #63): read enough for v0.1; both readmes are re-read before the WordPress.org submission, and any missing free feature becomes a row then.
2. Does WordPress.org plugin review accept a plugin that writes one file to `mu-plugins/` on the owner's request? Open. Read 2026-12-28 through a summarising fetch only, not verbatim (developer, issue #143): the Detailed Plugin Guidelines (developer.wordpress.org/plugins/wordpress-org/detailed-plugin-guidelines/, last modified March 11, 2026) do not mention `mu-plugins`, drop-ins or loader files. No guideline found bars the loader. The nearest are guideline 2 (developers are responsible for their plugin's contents and actions; circumventing the guidelines is prohibited), guideline 7 (no external contact without explicit consent) and guideline 8 (no executing outside code unless acting as a service), all paraphrased. The loader is built from the plugin's own file on the owner's button press and contacts no server. Plugin Check on the built zip (`bin/check --gate`, 2026-12-28) reports nothing on `src/Loader/LoaderFile.php` or `src/Loader/LoaderInstaller.php`. Stays open until Mike reads the guidelines verbatim at the release gate (#145).
3. The cookie lifetime (one hour is a default from the research, not measured) and how a test ends if the tester is locked out by a fatal error in the admin: needs a test on a real fatal (`fatal-ends-test.spec.ts`). Resolver: developer.
   - Provisional (developer, 2026-12-30): the cookie and the server record both last one hour (`HOUR_IN_SECONDS` in `src/Session/SessionStore.php` `create()`, the cookie's expiry is the record's; `tests/phpunit/Session/SessionStoreTest.php` `test_expires_is_one_hour_from_now`). A tester locked out by a fatal in the admin is let out by the fatal itself: the loader's shutdown handler ends the test on the request that fatals, so the next request loads the saved set (`loader/loader.php` `perfconflict_loader_shutdown`; `tests/e2e/fatal-ends-test.spec.ts` "a real fatal ends the test, the next load is normal, and the screen names the file and plugin", which fatals a `/wp-admin/` request). The hour is still a default, not measured against real test runs.
   - Alternative: a shorter lifetime (for example 15 minutes) renewed on each step, so an abandoned test ends sooner.
4. Does `Requires Plugins` cover every dependency a real add-on has, or is a manual "keep together" list needed? Resolver: developer, with WooCommerce and two add-ons in the fixture; if needed, a filter `perfconflict_keep_on`-style list.
   - Provisional (developer, 2026-12-30): `Requires Plugins` edges plus the tester's "Keep on during the test" ticks and the `perfconflict_keep_on` filter; a plugin and the plugins it requires move together (`src/Plugins/Dependencies.php` `plan()`; `tests/phpunit/Plugins/DependenciesTest.php` `test_keeping_the_add_on_keeps_its_base_and_ourselves`, `test_no_plugin_is_on_with_a_required_plugin_off_for_any_subset_of_units`). Not yet checked with WooCommerce and real add-ons: the tests use synthetic inventories, and no WooCommerce fixture exists, so an add-on that needs WooCommerce but does not declare `Requires Plugins` is not grouped unless the tester ticks it or a site adds it through the filter.
   - Alternative: a built-in list of known add-on families (per-plugin code), or reading each add-on's own "requires" notice.
5. How to detect a pending database upgrade by a plugin other than core (for example WooCommerce's own upgrade notice) without per-plugin code. v0.1 checks core's `db_version` and `update_plugins` only. Resolver: developer.
   - Provisional (developer, 2026-12-30): only core is checked: a pending plugin update (the `update_plugins` site transient) and a core database upgrade (`db_version` against `$wp_db_version`) (`src/Checks/Preflight.php` `updates_pending()`, `db_upgrade_pending()`; `tests/phpunit/Checks/PreflightTest.php` `test_a_pending_plugin_update_is_a_reason_with_a_link`, `test_a_pending_database_upgrade_is_a_reason_with_a_link`). Another plugin's own upgrade notice (for example WooCommerce's) is not detected.
   - Alternative: a public filter, for example `perfconflict_pending_upgrade`, that a plugin (or Pro) answers, keeping per-plugin code out of the free plugin.
6. Whether the user-id check can happen early enough that a stolen cookie yields no filtered plugin list at all (the loader runs before authentication). Resolver: developer, with a test.
   - Provisional (developer, 2026-12-30): the loader filters only when both our cookie and a sign-in cookie (`LOGGED_IN_COOKIE`) are present, and the cookie's HMAC, its expiry, the record's expiry and the record's user id all match (`loader/loader.php` `perfconflict_loader_boot`, `perfconflict_loader_find_session`). The signed-in user is compared at `init` (priority `PHP_INT_MIN`); a mismatch ends the test and, for GET and HEAD, reloads the page on the saved set (`perfconflict_loader_check_user`). Tests: `tests/phpunit/Loader/LoaderTest.php` `test_a_cookie_without_the_sign_in_cookie_filters_nothing`, `test_init_with_a_different_user_ends_the_test`, `test_a_user_mismatch_redirects_to_the_request_path_on_the_home_origin`. A stolen test cookie with no sign-in cookie yields nothing: the loader returns after one `isset`. With any sign-in cookie present (the loader checks only that it exists, since authentication has not run yet), the filtered plugin list applies to everything loaded before `init`: the other active plugins, the theme's `functions.php`, `plugins_loaded`, `setup_theme` and `after_setup_theme`. At `init` the test ends for a different or signed-out user. So the user-id check is not early enough to yield no filtered list at all; what the holder sees before `init` is only the site with some plugins off, and the test ends on that request.
   - Alternative: validate the sign-in cookie in the loader (`wp_validate_auth_cookie()` needs pluggable functions that load after plugins, so this means reading the session token from the user meta directly), at the cost of more queries on a test request.
7. Cookie scope on a multisite with subdomains: one cookie per site, or one for the network. Resolver: developer.
   - Provisional (developer, 2026-12-30): the cookie's name comes from `COOKIEHASH`, so one network shares one name, but its value is signed with the site's blog id and the loader ignores a cookie for another site without clearing it; the domain is `COOKIE_DOMAIN` and the path is the site's home path (`src/Session/Cookie.php` `name()`, `issue()`, `attributes()`; `loader/loader.php` `perfconflict_loader_find_session`). Tests: `tests/phpunit/Session/CookieTest.php` `test_a_changed_user_id_or_blog_id_is_refused`; `tests/phpunit/Multisite/MultisiteFlowTest.php` `test_the_same_cookie_on_site_one_changes_nothing`; `tests/phpunit/Loader/LoaderTest.php` `test_network_plugins_are_hidden_on_that_site_only`. So a test runs on one site at a time; where two sites share a cookie domain and path, starting a test on the second replaces the first's cookie.
   - Alternative: a cookie name per site (adding the blog id to the name), so a tester can run tests on two sites at once.
8. **v0.2:** Whether `Requires Plugins` data alone is enough to move a dependency group in the manual panel when the tester turns on a plugin whose required plugin is not installed (open question 4 applies). Resolver: developer, with a fixture. Until then the panel refuses to turn it on and says why.
   - Provisional (developer, 2026-12-30): a plugin whose required plugin is not installed and active cannot be turned on in the panel; the toggle is refused with the reason `missing_requirement` (`src/Manual/ManualSet.php` `toggle()`; `tests/phpunit/Manual/ManualSetTest.php` `test_refusals`). `Requires Plugins` data alone is not used to move anything that is not installed.
   - Alternative: offer to turn on the required plugin when it is installed but inactive on the saved set.
9. **v0.2:** Whether 100 toggles is a sensible cap, and whether the history should be kept in the loader's one query or a second. Resolver: developer, from the query-count test.
   - Provisional (developer, 2026-12-30): 100 toggles, kept in the same session record, so the loader's one query reads them and a manual test request is still +1 query; past 100 the oldest is dropped, not refused (`src/Session/SessionStore.php` `MAX_TOGGLES`, `add_toggle()`; `tests/phpunit/Loader/LoaderTest.php` `test_a_manual_test_with_100_toggles_adds_one_query`; `tests/phpunit/Session/SessionStoreTest.php` `test_add_toggle_keeps_the_last_100_numbered_from_2_to_101`).
   - Alternative: keep the history in a second option read only by the admin screen, which allows a longer history without growing the loader's read.

## 16. Sources

- [Health Check & Troubleshooting](https://wordpress.org/plugins/health-check/) and [its reviews](https://wordpress.org/support/plugin/health-check/reviews/?filter=1), checked 2026-12-24
- [Plugin Detective](https://wordpress.org/plugins/plugin-detective/) and [its reviews](https://wordpress.org/support/plugin/plugin-detective/reviews/?filter=1), checked 2026-12-24
- [WP Safe Mode](https://wordpress.org/plugins/wp-safe-mode/), [Troubleshooting](https://wordpress.org/plugins/troubleshooting/), [Tahhan Conflict Detective](https://wordpress.org/plugins/tahhan-conflict-detective/), checked 2026-12-24
- WordPress.org plugin API, fetched 2026-12-24
- [Plugin dependencies (`Requires Plugins`)](https://make.wordpress.org/core/2024/03/05/introducing-plugin-dependencies-in-wordpress-6-5/)
