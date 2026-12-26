# Roadmap

**v0.1** (the free scope in SPEC §7, and every **v0.1** row of the parity table in SPEC §4). The planner fills this repo's queue with `ready` issues from SPEC.md; the developer takes the highest-priority, then oldest, pickable one (factory DECISIONS rows 90, 94 and 108).

**Build order:** Milestone 1: `Lifecycle` and the lab (§12). Then the components of §9 in their listed order, each with the tests for the features it serves (§8): the logic before the screen that shows it. The admin screen, REST and WP-CLI follow the components they call. Copy diagnostics, the privacy tools, uninstall and the multisite suite come last. Anything in §6 Must never is tested in the same PR as the component it constrains.

**v0.2** (written 2026-12-26 from the **later** lines of SPEC §4 and §7: SPEC §8 F7 and F8, the components 16 to 19 of §9). v0.2 issues do not wait for a v0.1 release (Mike, 2026-12-25).

**v0.2 build order:** after the v0.1 milestones, since it reuses their parts. 1) `Manual\ManualSet` with its unit test (it needs `Plugins\Dependencies`). 2) The session record's new fields (`mode`, `off`, `toggles`) in `Session\SessionStore`, with the v0.1-record-reads-as-search test. 3) `Admin\ManualActions` with the permission and one-use tests. 4) `Admin\ManualPanel` and the manual wording of `Admin\Banner`. 5) `Report\ManualNote` and the F8 result. 6) The e2e specs of SPEC §12 marked v0.2 (never-writes, exit, permissions). Each §6 rule is tested in the PR of the component it constrains.

**Next:** (after v0.2) feedback from the first users, then any new **later** rows, then the Pro candidates in SPEC §7 (in the Pro repo, once v0.1 ships).
