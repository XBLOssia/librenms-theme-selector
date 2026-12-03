# Dev instance

A throwaway LibreNMS in Docker, with this repo installed as a package plugin.
Not for production.

- Image `librenms/librenms:26.9.1.1`: a release newer than `63e0394`, the commit the skins
  were first verified against. Install, uninstall, coverage and the live skin audit were
  re-run on it on 2026-10-02.
- The repo is bind-mounted **read-only** at `/plugin` and installed via a Composer path
  repository with symlinks, so edits to `src/`, `resources/` and `skins/` show
  on the next request. There's no rebuild; OPcache revalidates on every request.
- State lives in Docker named volumes. `docker compose -f dev/compose.yml down -v`
  gives a fresh instance.

## One-time: Docker in WSL

Run the shell commands from WSL Debian. Either Docker Desktop with Debian integration enabled or
Docker Engine inside Debian works; use one engine. The live suites also need Git and GNU patch on
the WSL host, even though PHP runs in containers:

```bash
sudo apt-get update && sudo apt-get install -y git patch curl python3
docker version
docker compose version
```

With Docker Desktop, enable Debian under Settings -> Resources -> WSL integration. No separate
Docker Engine installation in Debian is needed. This route was checked on 2026-10-21.

For Docker Engine inside Debian instead (Debian 13's `docker-compose` package provides Compose v2):

```bash
sudo apt-get update && sudo apt-get install -y docker.io docker-compose docker-buildx
sudo usermod -aG docker "$USER"
```

Then from Windows, restart the distro so the group change applies:

```bash
wsl --terminate Debian
```

To regenerate the skin textures, install the optional development dependencies `python3-numpy` and
`python3-pil` in Debian. The generated-file checks do not need them.

## Run

From the repo root, inside WSL (`/mnt/c/Users/<you>/LibreNMS Theme`):

```bash
docker compose -f dev/compose.yml up -d --build
```

First start takes a few minutes: migrations, then `lnms plugin:add`. Follow it
with `docker compose -f dev/compose.yml logs -f librenms` and wait for
`[theme-selector] users`. Then open http://localhost:8000.

## Login

There are no passwords. The instance uses LibreNMS's `http-auth` mechanism, and
nginx supplies the username from an `X-Dev-User` request header:

| Who | How |
|---|---|
| `dev-admin` (admin) | any request with no header, i.e. the browser |
| `dev-user` (user) | `curl -H 'X-Dev-User: dev-user' http://localhost:8000/...` |

A session sticks to the user it started as. To switch in the browser, clear
the `librenms_session` cookie. This is why port 8000 is published on
`127.0.0.1` only.

## Testing per-user graph colours

```bash
docker exec theme-selector-dev-librenms-1 sh /plugin/dev/test-graphs.sh
```

Builds a dummy device, port and synthetic RRD, then checks that users with
different skins get different graphs, that an explicit "stock" choice stays
stock under any default, and that nothing leaks into the persistent config.

## Tests

```bash
sh dev/test.sh            # PHP lint, unit tests, token catalog check
sh dev/test.sh mutate     # break each defence in turn; every one must be caught
sh dev/test.sh live       # end to end against this instance: the legacy patch tooling, graphs, port colours, then uploads
sh dev/test.sh all
sh dev/test.sh update     # install, the nightly update, a night the source is unreachable, update.sh, status, uninstall: on a clean LibreNMS of its own
```

Run from WSL/Linux with Docker. **The unit and mutation runs are sealed**: a
throwaway container with the repository mounted read-only, a read-only root
filesystem and a RAM-only `/tmp`. They include hostile archives and code that
is deliberately broken, so they must never be able to reach the repository. (A
mutation run once followed a symlink to `/` in the old, writable setup and
deleted a bind-mounted copy of this repository, so don't loosen this.) The live
tests need this stack up; its container mounts the repository read-only as well.

**On GitHub** the same suites run as workflows (`.github/workflows/`, see
[docs/RELEASING.md](../docs/RELEASING.md)): unit and mutation on every pull request, the live suites and the
rehearsal on every push to `main`, and a nightly run against the newest LibreNMS. `LIBRENMS_VERSION=latest`
(or any LibreNMS release tag) builds either stack on that release instead of the pinned one.
The dev image supports both the older container's legacy init scripts and the newer native s6 services;
it waits for the upstream configuration and migrations before installing the test plugin. The update
rehearsal checks routes through Laravel's registry and logs in to the picker, because some newer images'
`route:list` command only shows Restify API routes. Set `COMPOSE_PROJECT_NAME` to give the clean rehearsal
its own Docker project and container names when running it alongside another test.

For tooltip hover regressions, with Node.js, PHP, Playwright and Chrome available:

```bash
node dev/test-tooltips.cjs --url http://127.0.0.1:8000
```

This browser check uses the dev instance's real Bootstrap and Font Awesome assets,
then replaces the page in the browser with a synthetic settings fixture. It checks
all bundled skins and the three custom-skin examples in both modes, using the working
tree's CSS and the publisher's mirror generation. Help must stay visible when hovering
the top, centre and bottom of the icon, paint above neighbouring panels, toggle on click
and close on mouseleave. No settings are saved. Run it against the pinned and newest
LibreNMS dev builds when changing tooltip styles. `--skin clock-tower-gotham --mode dark`
limits a run; `--base-css /path/to/base.css` compares an earlier stylesheet.

The Alpine dialog regression uses a LibreNMS dev instance with the newer dependency
dialog (26.10.2 was tested). It exercises the real page, a nested-panel fixture and an
existing Bootstrap modal in both modes, at desktop and narrow viewport sizes:

```bash
node dev/test-dialogs.cjs --url http://127.0.0.1:8000
node dev/test-dialogs.cjs --url http://127.0.0.1:8000 --skin clock-tower-gotham --mode dark --viewport desktop
```

Both browser checks load the working tree's CSS into the browser and leave saved
settings alone. `test-dialogs.cjs` also accepts `--base-css /path/to/base.css` to
compare a previous shared stylesheet. These browser checks are separate from
`dev/test.sh`; install Playwright and Chrome in the development environment first.
The [interaction checklist](../docs/INTERACTION-CHECKLIST.md) records their scope and
how to compare upstream changes with the list.

**The update rehearsal** (`sh dev/test.sh update`) is the one test that does not use this stack. It
starts a clean LibreNMS of its own (`dev/compose-clean.yml`: no plugin, no bind mount, nothing like this
instance's path repository) and installs the plugin from a local git repository the test builds from
the working tree. Then it moves `main` forward and runs LibreNMS's real `daily.sh post-pull`, as the
nightly update does, and checks the lock, the migration, the route cache, the publish and the log line;
it makes the source unreachable for a night and checks what that does; it runs `scripts/update.sh` and
the status command; and it follows the uninstall steps in DEPLOYMENT.md and checks nothing is left.

**Speed.** `all` takes about two and a half minutes: unit first, then the mutation
check and the live suites at the same time (the mutation check is sealed and never
touches this stack, so they don't interfere; its output is held and printed after the
live output). The mutation check runs its mutations eight at a time
(`MUTATE_JOBS=12 sh dev/test.sh mutate` for more). The upload route is rate limited
per user to 12 a minute; `test-upload.sh` spreads its uploads over seven extra admins
it creates (`dev-up1` to `dev-up7`), each with a bucket of its own, instead of sleeping
out the window, and only the test of the limit itself bursts one admin. The two live
suites can't run side by side: they share the database, the default skin, the graph
colours and the skins directory.

## Port series colours without a core patch

`sh dev/test-port-recolour.sh` (WSL/Linux, stack up) draws `port_bits` as SVG under different skins
and defaults on an **unmodified** LibreNMS and checks which colours are in the drawing: the
plugin's `RecolouringRrd` is what puts a skin's six series colours there. See
`docs/PLUGIN.md`, "Port traffic series without a core patch".

For LibreNMS builds with interactive graphs, `docker exec theme-selector-dev-librenms-1 sh
/plugin/dev/test-interactive-graphs.sh` checks the actual `graph-data` port-series colors for bundled and
uploaded skins, synthetic users, stock, and instance defaults in both modes. The live suite runs it after
`dev/test-graphs.sh` creates the fixture; it skips releases without that route. Browser readability checks
and the tested upstream revision are documented in [GRAPHING-COMPATIBILITY.md](../docs/GRAPHING-COMPATIBILITY.md).

## The port-graph change to LibreNMS, as a diff and as a test

`dev/port-colours-diff.py` prints the change (two files: the six series lines of
`generic_data.inc.php` read `graph_colours.port_in.0..2` and `.port_out.0..2`, and the
two palettes are declared in `config_definitions.json` with the old literals as their
defaults) against any LibreNMS checkout. It never writes inside the checkout.

```bash
python dev/port-colours-diff.py /path/to/librenms                 # the diff
python dev/port-colours-diff.py /path/to/librenms --out /tmp/new  # also write the two changed files
sh dev/test-port-colours.sh                                       # prove it on the dev stack (WSL/Linux)
python scripts/helper-audit.py /path/to/librenms                  # which helpers hard-code what
```

`test-port-colours.sh` swaps the changed files into the dev container, draws `port_bits`
over a fixed window before and after, checks the hashes are equal with default config,
that a configured palette changes the graph, and restores the originals.

**Checking that a graph is unchanged, on any install.** Open a port graph in the
browser, copy its request as cURL (developer tools, Network), pin `from=` and `to=` in the
URL to fixed numbers so the data window cannot move, and hash the response before and
after the change:

```bash
curl -s '<the copied URL, with from= and to= pinned>' -H 'Cookie: ...' | sha256sum
```

Equal hashes with the same bytes means the change draws exactly what it drew before.

## Resetting the plugin install

`vendor/` is part of the container, not a volume. Recreating the container
(`up -d --build`, `down` then `up`) reinstalls the plugin's *code* (a `plugin:add` from the
path repository), but the database and `/data` are named volumes, so the tables, config rows,
users and the `plugins` row survive it. A plain `restart` keeps everything. `down -v` is the
real reset.

To test the real install and uninstall (a Composer VCS repository, no dev shortcuts), start a
second, clean `librenms/librenms:26.9.1.1` container with no bind mount and run the commands in
the README and `docs/DEPLOYMENT.md` there, as `librenms` in `/opt/librenms`; that is how the
uninstall steps were checked. Repeated installs from one address can hit GitHub's anonymous API
limit (Composer then fails with "Host key verification failed"); see DEPLOYMENT.md, "If something
looks wrong"
