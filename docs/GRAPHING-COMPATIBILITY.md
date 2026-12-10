# LibreNMS interactive graph compatibility investigation

Status: **compatibility changes and synthetic local checks**. This is not a claim about any
production installation.

## Upstream change

LibreNMS [added an optional browser-rendered interactive graph](https://github.com/librenms/librenms/pull/21277)
for graph types using its new definitions. Other graph types continue to use images. The graph
offers stepped, linear and smooth line styles. LibreNMS also [moved graph colors to role-based
definitions](https://github.com/librenms/librenms/pull/21382) and migrated `port_bits` to the new
graph definitions. These changes are in upstream master; the Docker `latest` image tested by this
project's nightly workflow is the latest published image, not necessarily current master.

## Observations on 2026-12-03

LibreNMS master `64e0a0c1dd8e5f538ffd824807326fe79bbfb331` was installed in a disposable
localhost-only container derived from the official 26.11.0 image. Composer dependencies came from
that revision's lock file; synthetic port counters and test users were used. The plugin working tree
was based on `89c213aabf2bd9a9bb5d0fb685623da4de5a5cc8`.

- The existing image-graph suite passed, but its comparisons are hashes of entire images; different
  backgrounds can hide a failure to apply the port-series colors. The more specific existing
  `dev/test-port-recolour.sh` failed against this upstream revision.
- An interactive `port_bits` graph returned HTTP 200 and data for two authenticated synthetic users.
  With Organic and Ascended selected in dark mode, both returned the same stock in/out series colors;
  neither matched the skins' `graph_colours.port_in` and `graph_colours.port_out` ramps.
- In one Organic dark-mode browser sample, the graph rendered and the settings, smooth-line selection,
  and zoom-in control responded. At 390px the page had no document-level horizontal overflow. The graph
  background was transparent over the skin's textured page, making the axis labels harder to read.
  This is one visual sample, not a contrast audit across skins, a touch test, or a test of uploads,
  legends, exports, alerts or every graph type.
- Current Theme Selector's per-user `GraphColours` middleware matches `/graph` and `/graph/*`, whereas
  the interactive data comes from `/graph-data`. The new `RrdBackendInterface` adds `xport()`, so the
  plugin's seven-method compatibility guard rejects it; the current legacy store has no compatible
  `graph()` fallback. The new `GraphTheme` assigns non-stacked In/Out colors by role, independently of
  `graph_colours.port_in` / `port_out`. Its image renderer also generates different RRDtool options from
  those matched by `PortSeries`. Updating only the route or the backend interface is therefore not a
  complete port-color fix.

## Compatibility and checks

The plugin supports the old RRD store, the seven-method backend, and the expanded backend with
`xport()`. It applies each user's palette on `/graph-data` and maps the new non-stacked port roles
and image drawing options to the skin's port ramps. It only changes recognized stock colors, leaving
custom colors and unrelated graph types alone. A shared plot surface keeps the transparent interactive
canvas readable on textured backgrounds; recent browsers also make translucent skin surfaces opaque.

The live suite runs `dev/test-interactive-graphs.sh` after creating its synthetic fixture. It checks
all nine bundled palettes in both modes, a real uploaded palette, separate users, and stock and default
choices. It also checks the two-port Overall Traffic stacks when LibreNMS serves `device_bits` as
interactive data. It skips releases without `graph.data`. `dev/test-port-recolour.sh` checks image
colors and percentile lines, including CLI-generated images, and checks Gotham's single-port and
Overall Traffic colors in both modes. Browser checks run with
`node dev/test-interactive-visual.cjs http://127.0.0.1:8000` against a development instance with
interactive graphs, Playwright and Chrome. They measure opaque surfaces and text contrast across bundled
and example custom skins in both modes, plus a translucent surface and a narrow viewport.

The interaction checklist classifies graph UI, definitions and backend changes. Run
`scripts/interaction-drift.py` against a fetched upstream checkout; mapped paths remain review items.
The published `latest` image is still a release image, so it is not a substitute for a separately
identified upstream-master runtime check.
