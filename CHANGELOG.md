# Changelog

What changed in each release of Theme Selector for LibreNMS, newest first. The format follows
[Keep a Changelog](https://keepachangelog.com/en/1.1.0/) and the versions follow [Semantic Versioning](https://semver.org/):
a major version for a change that breaks skins that were valid before (the bundle format, a token's
meaning, a removed column), a minor one for something new (a skin, a token, a feature, an additive
migration), a patch for fixes, styling and documentation. How a release is made: [docs/RELEASING.md](docs/RELEASING.md).

Write what changed under **Unreleased** as part of each pull request. `scripts/release.sh prepare` turns
that section into the next version's.

## [Unreleased]

### Fixes
- Give update checks, update installs, skin uploads, and skin removals separate rate limits so one action cannot use up another's quota.

## [1.2.2] - 2026-12-11

### Fixes
- Keep maps and first-run discovery colors in sync with the December 7 LibreNMS design changes.
  Each skin's map filter is applied once, and discovery notices and badges stay readable in both modes.
- Keep the grouped search's View all button readable and show its keyboard focus.

## [1.2.1] - 2026-12-03

### Fixes
- **Graph compatibility.** Apply each skin's port colours to LibreNMS's newer image and interactive
  graphs, and give interactive plots a readable skin-coloured surface over textured backgrounds.

### Tooling
- **Signed releases.** Require a signed Git tag when creating a release.
- **Graph interaction review.** Include image and interactive graph controls, graph definitions, and RRD
  backend changes in the upstream interaction review queue.
- **Nightly update rehearsal.** Check the picker after LibreNMS updates before checking the published
  skins, and verify that a page load refreshes stale skin files. This prevents an intermittent false failure.

## [1.2.0] - 2026-11-19

### Added
- **Update from settings.** Administrators can check the configured plugin source and install an
  available update from the bottom of the Theme Selector page.

### Fixes
- **Port graph series colours on newer LibreNMS.** The plugin now supports the new RRD backend
  interface as well as the older store, preserving each skin's port colours.
- **Settings footer.** The plugin name and installed version are shown without author attribution.
- **New Alpine dialogs stay above the page in every skin.** Their full-screen backdrop and dialog no
  longer fall behind ornamented panels or the sticky navbar; tooltips and Select2 stay above the dialog,
  and a nested dialog temporarily releases its panel's clip and stacking context.
- **Settings help tooltips stay open when hovered.** Large Font Awesome tooltip icons now have a full-height
  box, so Bootstrap positions the tooltip above the visible icon instead of overlapping it and repeatedly
  opening and closing. The shared fix covers bundled and uploaded skins in both modes; a browser regression
  check exercises hover, layering and click behavior across the bundled skins and custom-skin examples.

### Tooling
- **Nightly LibreNMS compatibility checks.** The dev container waits for the image's setup under
  either legacy or native s6 initialization. The update rehearsal checks Laravel's route registry
  and an authenticated picker request, and verifies the route cache is rebuilt after removal.
- **Interaction update checklist.** A local source-tree comparison flags new, changed, removed and
  unmapped upstream page/control sources without accepting them as reviewed. Browser checks cover the
  new dialog at desktop and narrow sizes in both modes across bundled skins and custom-skin examples.

## [1.1.3] - 2026-10-23

### Tooling
- **A failed development check now fails the command.** The unit runner stops on a failed test or generated-file
  check, and the live runner stops on the first failed suite, including when run with `all`.
### Fixes
- **Clock Tower Daylight's banners, badges and validation messages stay readable at night.** Pale status
  banners now use walnut text, ignored/default badges use dark text, banner links inherit the banner's
  foreground, and success/warning form feedback follows the skin. Contrast tests cover both modes,
  contextual table rows and graph labels/outlines; a synthetic browser fixture exercises the real cascade.
- **Navigation text follows the skin in both modes.** The username no longer stays white on a light
  background, and expanded mobile menus use the skin's text and interaction colours instead of stock greys.
- **Clock Tower Daylight, Lantern and Digital Rain keep their corner brackets in place.** Each bracket now uses
  one gradient, so its arms stay together instead of spreading into other frame slots. Clock Tower's brackets
  are plain brass L-shapes; the scattered rivets and extra hairlines are removed.

## [1.1.2] - 2026-10-21

### Project
- **The nightly check failed on a stray backup file.** `dev/test-patch.sh` sets up the old two-file patch with plain
  `patch`, which leaves a `config_definitions.json.orig` whenever the hunk lands with a line offset, and the
  check that only the one-file patch is applied counted it as a local change. The newest LibreNMS image moved the
  hunk, so the check failed. The setup now passes `--no-backup-if-mismatch`. Test setup only: the plugin and the
  scripts it ships are unchanged.

### Fixes
- **Clock Tower Gotham's corner ornaments sat at random.** Each corner was drawn as a quatrefoil of five
  gradients, but a frame slot is one layer with one size and one position, so the five pieces spread over the
  other slots and turned up as loose dots along the edges. Each corner is now a single gilt stud with a dark eye: a
  small one hanging off every panel corner, a larger one inside every widget corner.
- **The arcs behind Gotham's panel headings crossed at the tip.** The tile was taller than the arch, so each curve
  was drawn on past the point where the two meet. They now meet at the point.
- **`docs/ORNAMENTS.md` said a slot could hold several gradients.** It can't; the page now says what a slot can draw.

### Skins
- **The new polling and add-device pages follow the skin.** LibreNMS's "Polling Methods & Secrets"
  ([librenms#19409](https://github.com/librenms/librenms/pull/19409), merged 2026-10-20) paints its unsaved-changes
  dot and chip, the "no availability source" notice, the hint under a secret's description, the Custom Template and
  placeholder chips on the add-device page, and the icon of the validation dialog in Tailwind's own ambers, yellows
  and purples, which no skin pointed at. In a skin's own mode that only looked off; in the other (a dark skin in the
  light slot, a light skin in the dark slot) the text sat on a stock fill at as little as 1.1:1. Those shades now come
  from the skin's warning, success, link and accent roles in both modes (purple has no role of its own, so it takes the
  accent), and the new text reads at 4.5:1 or better in every bundled skin in either mode, except the amber chips of
  Clock Tower Daylight and Paisley Dawn (3.9:1 to 4.5:1: their warning colour is only about 4.7:1 on their own surface).
  The one shade that was already unmapped on master, `green-950` (the green bar above selectable tables), is done
  too, and `harness/mockup.html` shows these pages below the dashboard.

## [1.1.1] - 2026-10-13

### Project
- **Community files.** `CONTRIBUTING.md`, a Contributor Covenant 2.1 `CODE_OF_CONDUCT.md`, issue forms and a pull request
  template. `LICENSE` is now the plain MIT text, so GitHub recognises it; the font and patch carve-outs moved to
  `NOTICE.md`. Vulnerabilities are now reported through a private advisory, not an issue.

### Fixes
- **A dialog inside a panel could not be used on skins with ornaments** (the Clock Tower, Digital Rain and Paisley
  skins, and every installed skin, Corpo Blue among them). On the alerts page, opening *Details* dimmed the page and
  left the dialog dead: no scrolling, no way to close it. LibreNMS writes that dialog inside the panel, the ornament
  rules made the panel a stacking context, and the dialog's backdrop, a child of the page, painted over the whole
  panel. A panel that holds an open dialog now stops being a stacking context until it closes.
- **The dropdowns in the alert rule builder were unreadable.** The builder's selects use select2's default variant,
  which the base stylesheet never styled, so the skin's light text sat on select2's white list (about 1.3:1). That
  variant now takes the skin's surface, text, hover and chosen colours, like the other one. Every skin was affected,
  not only Corpo Blue.
- **The alert rule builder's rows were white and yellow under the skin's light text**, so the drag handle (⇅) and
  the tree lines were all but invisible. Rows, groups, the drag placeholder, the tree lines and a row with an error
  now come from the skin's surfaces, borders and danger colour.

### Skins
- **The easter eggs got more to do, and they show on any page** (not only a device page). The white rabbit in
  Digital Rain stays three and a half seconds (it was two), and clicking it blacks the screen out for under
  five seconds with a line typed on it and a cursor that blinks three times, then it is gone as if it had not
  happened. The eye in the Paisley skins, when clicked, makes purple rain fall all over the screen for ten
  seconds, then fade. Still CSS only (no script), hidden for visitors who ask for reduced motion, and
  bundled-only. The chances are unchanged (one load in ten, one in twelve), so with every page now eligible
  they will be seen more often.

## [1.1.0] - 2026-10-12

### Skins
- **Renamed** (display names and ids): Protoss is now **Ascended** (`ascended`) and Zerg is now **Organic**
  (`organic`), in line with how the other designs inspired by something are named. A new migration carries
  every user's choice and the instance default over to the new ids, so nobody's skin changes; uploaded skins
  are unaffected. Anything of yours that names `protoss` or `zerg` (a bookmark of `?skin=zerg`, a script) needs
  the new id. The old directories are removed from the web root on the next publish.
- **Easter egg.** The Paisley skins have a rare effect of their own: on one device-page load in twelve, an eye
  in a triangle opens in the bottom-left corner, glances either way and fades after five seconds, in the
  skin's gold and violet. CSS only, hidden under reduced motion, and bundled-only like Digital Rain's rabbit
  (on the parity list in docs/ROADMAP.md).
- **Fixed:** a hovered row that carries a status colour (success, info, warning, danger) was unreadable on
  every dark skin: the cell took the full status colour and the links inside stayed the skin's bright text
  (1.4:1 to 2.3:1 on a light green, yellow or blue; white on a light red was under 3:1). It is now the status
  colour mixed into the skin's ground, with the skin's bright text: 5.6:1 or better on every bundled skin.
- Updated for how LibreNMS master now looks (it has moved on since 26.9.1): the Alerts menu state is an
  icon, not a count, and the skins' glow, pulse and danger colour now sit on it (Terran's LED, Protoss's
  pulse, Zerg's swell, the ornament skins' glow; those two are now Ascended and Organic); the new device page, filters, date picker, hover cards and
  settings pages, which paint themselves with Tailwind's own greys, blues, greens, reds and ambers, follow
  the skin's roles in dark and light mode; `.lnms-input` fields follow the skin; the light palette gains the
  shades the new markup uses. Skins written for earlier LibreNMS releases are unaffected.
- **Paisley**, a purple-led pair in one family: **Dawn** (light mode: lilac and white, peach and gold)
  and **Velvet** (dark mode: deep aubergine, white type, peach and gold trim). Soft corners (two long,
  two short) with a gold flourish at each, a lace scallop and a ribbon on every panel heading, a string
  of pearls along the navbar, and a faint computed paisley print behind the page. Inbound traffic on
  graphs is violet and outbound is peach. Both come from `scripts/make-paisley.py`, use the Playfair
  Display and Libre Baskerville files already in the package, and are valid as uploads.

### Tooling
- A weekly check of LibreNMS master for design changes (`scripts/upstream-drift.py`, the Upstream design check
  workflow): one issue when something new needs an answer, closed when the skins have caught up.
  See docs/UPSTREAM-DRIFT.md. `docs/PREVIEWING.md` says how to look at a skin before a release.

## [1.0.0] - 2026-10-09

The first release: what has been running in production, as a version a host can follow.

### Skins
- Seven bundled skins: **Terran**, **Protoss**, **Zerg**, **Digital Rain**, and **Clock Tower** in three
  moods, **Daylight** (light), **Lantern** and **Gotham** (dark). Fonts and textures are bundled; nothing
  is fetched from elsewhere.
- The plugin page says who made the plugin and links to the project, with the installed version.
- Light and dark mode: every user picks a skin for each mode, with a live preview on a sample page
  before applying; any skin can go in either slot. Admins set an instance default for each mode.
- Skins can be uploaded by an administrator as a validated `.zip`; what is served is regenerated from a
  strict parse, never the upload itself (see docs/SECURITY.md). A family label groups related skins.
- Ornament layers an upload may use too: panel frames, cut corners, motion, glow, and a drifting page layer.

### Graphs
- Graph colours follow the skin of the mode LibreNMS draws the graph in, per user, down to the colours of
  the port traffic series, without editing any LibreNMS file.

### Installing and updating
- Install and uninstall as a LibreNMS package plugin (docs/DEPLOYMENT.md). The install uses a git-mode
  Composer repository, which does not hit GitHub's API limit.
- LibreNMS's own nightly `daily.sh` updates the plugin; `lnms theme-selector:status` checks it,
  `scripts/update.sh` updates now, and `scripts/ensure-installed.sh` is an optional cron safety net.
- Releases are tags. A host that follows `^1.0` takes only what is released.

### Security and privacy
- Uploads are treated as hostile input; every control has a test, and a mutation check proves the tests
  would notice it breaking. No request leaves the host and no visitor's browser contacts anyone else.
