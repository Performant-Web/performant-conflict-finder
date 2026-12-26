# Roadmap

**Now: v0.1** (the free scope in SPEC §7, and every **v0.1** row of the parity table in SPEC §4). The planner fills this repo's queue with `ready` issues from SPEC.md; the developer takes the highest-priority, then oldest, pickable one (factory DECISIONS rows 90, 94 and 108).

**Build order (v0.1):** Milestone 1: `Lifecycle` and the lab (§12). Then the components of §9 in their listed order, each with the tests for the features it serves (§8): the logic before the screen that shows it. The admin screen, REST and WP-CLI follow the components they call. Copy diagnostics, the privacy tools, uninstall and the multisite suite come last. Anything in §6 Must never is tested in the same PR as the component it constrains.

**Then: v0.2** (every **v0.2** row in SPEC §4, §7, §8 F7, §9 components 16 and 17). v0.2 issues do not wait for a v0.1 release.

**Build order (v0.2), after the v0.1 milestones:** `Search\ManualSet` and its unit test first (the logic, pure); then `Admin\ManualPanel` with the `perfconflict_manual` action, its permission tests and `manual-mode.spec.ts`; then the §10 query check for the panel. The §6 tests are extended in the same PR as the component.

**Next:** feedback from the first users, then the Pro candidates in SPEC §7 (in the Pro repo, once v0.1 ships). Switching the theme stays out until Mike decides (SPEC §7).
