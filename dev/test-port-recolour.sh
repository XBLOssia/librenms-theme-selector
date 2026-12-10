#!/bin/sh
# Do port traffic graphs follow a skin's port colours WITHOUT any edit to LibreNMS?
#
#   sh dev/test-port-recolour.sh        # on the WSL/Linux host, with the dev stack up
#
# RecolouringRrd (src/Graph) rewrites the six series options of generic_data.inc.php just before
# rrdtool draws, so a stock LibreNMS (no core patch) is enough. This draws port_bits as SVG for
# different skins and checks which colours are in the drawing. It also checks the separate
# device_bits ramps and stock output. Needs the fixture (run dev/test-graphs.sh once) and
# python3 on the host. Leaves no default skin set and dev-admin following the default.
set -u
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
C="${TS_CONTAINER:-theme-selector-dev-librenms-1}"
D="docker exec -i $C"
FAILED=0

check() { if [ "$2" = ok ]; then echo "  ok    $1"; else echo "  FAIL  $1"; FAILED=1; fi; }

PIDS=$($D sh -s <<'EOF'
DB="mariadb -h db -u librenms -plibrenms-dev librenms -N -e"
DID=$($DB "select device_id from devices where hostname='graphtest.example.net'")
PID=$($DB "select port_id from ports where device_id=$DID and ifIndex=1")
LAST=$(rrdtool last /data/rrd/graphtest.example.net/port-id$PID.rrd)
echo "$DID $PID $LAST"
EOF
)
set -- $PIDS
DID=${1:-}; PID=${2:-}; LAST=${3:-}
[ -n "$PID" ] || { echo "no graph fixture: run dev/test-graphs.sh once first"; exit 1; }
FROM=$((LAST - 86400))

# one logged-in session per dev user, inside the container
$D sh -s <<'EOF'
B=http://127.0.0.1:8000
for u in dev-admin dev-user; do
  rm -f /tmp/jar-rc-$u
  curl -s -o /dev/null -c /tmp/jar-rc-$u -b /tmp/jar-rc-$u -H "X-Dev-User: $u" $B/devices
done
EOF

post() { # user path data
  $D sh -s <<EOF
B=http://127.0.0.1:8000
tok=\$(curl -s -c /tmp/jar-rc-$1 -b /tmp/jar-rc-$1 -H "X-Dev-User: $1" \$B/plugin/theme-selector | grep -o 'name="_token" value="[^"]*"' | head -1 | cut -d'"' -f4)
curl -s -o /dev/null -c /tmp/jar-rc-$1 -b /tmp/jar-rc-$1 -H "X-Dev-User: $1" --data "_token=\$tok&$3" \$B$2
EOF
}
choose() { post "$1" /plugin/theme-selector "skin=$2"; }
set_default() { post dev-admin /plugin/theme-selector/default "default=$1"; }
svg() { # user [type id style]
  $D curl -s -b /tmp/jar-rc-$1 -H "X-Dev-User: $1" \
    "http://127.0.0.1:8000/graph.php?type=${2:-port_bits}&id=${3:-$PID}&from=$FROM&to=$LAST&width=500&height=200&graph_type=svg${4:+&style=$4}"
}
# Prints how many of the given hex colours are present in an SVG.
has() { # file, hex colours
  python3 - "$@" <<'PY'
import re, sys
s = open(sys.argv[1], encoding='utf-8', errors='replace').read()
present = {'%02X%02X%02X' % tuple(round(float(v) * 2.55) for v in m) for m in re.findall(r'rgb\(([\d.]+)%, ([\d.]+)%, ([\d.]+)%\)', s) for m in [m]}
print(sum(1 for c in sys.argv[2:] if c.upper() in present))
PY
}

# Render port_bits in a legacy-style CLI process (includes/init.php, as alerts.php does), the way
# an alert email or chat message gets its graph: no session, so the instance default applies.
cli_svg() {
  $D sh -c 'cat > /tmp/rc-cli.php && chmod 644 /tmp/rc-cli.php' <<PHPEOF
<?php
\$init_modules = ['laravel'];
chdir('/opt/librenms');
require '/opt/librenms/includes/init.php';
echo LibreNMS\Util\Graph::getImageData(['type' => 'port_bits', 'id' => $PID, 'from' => $FROM, 'to' => $LAST, 'width' => 500, 'height' => 200, 'graph_type' => 'svg']);
PHPEOF
  $D gosu librenms php /tmp/rc-cli.php
}

STOCK="D7FFC7 90B040 608720 E0E0FF 8080C0 606090"
CLI_STOCK="$STOCK"
if $D sh -c "cd /opt/librenms && gosu librenms php artisan tinker --execute='echo Xblossia\\ThemeSelector\\Graph\\PortSeriesSupport::backendXportCompatible() ? \"yes\" : \"no\";'" 2>/dev/null | tail -1 | grep -qx yes; then
  # The new renderer has separate dark-mode stock roles; the CLI renders light.
  STOCK="3A4D24 90B040 A0D050 35355A 8080C0 A0A0E0"
fi
ASCENDED="9CF7DC 3AD6A8 218C6E FFE7A8 E3B341 95741F"
TERRAN="9CF2B4 46C96B 26823E FFD978 E0AA1E 926C12"
T=$(mktemp -d); trap 'rm -rf "$T"' EXIT

echo "== the unmodified LibreNMS"
check "generic_data.inc.php still has its literals (no core patch)" "$($D grep -c 'graph_colours.port_in' /opt/librenms/includes/html/graphs/generic_data.inc.php | grep -qx 0 && echo ok || echo no)"
check "the graph backend reports itself recolourable" "$($D sh -c "cd /opt/librenms && gosu librenms php artisan tinker --execute='echo Xblossia\\ThemeSelector\\Graph\\PortSeriesSupport::available() ? \"yes\" : \"no\";'" 2>/dev/null | tail -1 | grep -qx yes && echo ok || echo no)"
if $D sh -c "cd /opt/librenms && gosu librenms php artisan tinker --execute='echo (Xblossia\\ThemeSelector\\Graph\\PortSeriesSupport::backendCompatible() || Xblossia\\ThemeSelector\\Graph\\PortSeriesSupport::backendXportCompatible()) ? \"yes\" : \"no\";'" 2>/dev/null | tail -1 | grep -qx yes; then
  check "the new backend delegates non-graph operations, timezone and errors" "$($D sh -c 'cd /opt/librenms && gosu librenms php /plugin/dev/test-backend-delegation.php' >/dev/null 2>&1 && echo ok || echo no)"
fi

set_default ""
echo "== per-user skins"
choose dev-admin none;    svg dev-admin > "$T/none.svg"
choose dev-admin ascended; svg dev-admin > "$T/ascended.svg"
choose dev-admin terran;  svg dev-admin > "$T/terran.svg"
check "stock: all six stock colours drawn" "$([ "$(has "$T/none.svg" $STOCK)" = 6 ] && echo ok || echo no)"
check "stock: none of ascended's port colours" "$([ "$(has "$T/none.svg" $ASCENDED)" = 0 ] && echo ok || echo no)"
check "ascended: all six of its port colours drawn" "$([ "$(has "$T/ascended.svg" $ASCENDED)" = 6 ] && echo ok || echo no)"
check "ascended: none of the stock series colours left" "$([ "$(has "$T/ascended.svg" $STOCK)" = 0 ] && echo ok || echo no)"
check "terran: all six of its port colours drawn" "$([ "$(has "$T/terran.svg" $TERRAN)" = 6 ] && echo ok || echo no)"
check "terran: none of ascended's" "$([ "$(has "$T/terran.svg" $ASCENDED)" = 0 ] && echo ok || echo no)"

echo "== Gotham single-port and Overall Traffic colours"
GOTHAM_CONF="$ROOT/skins/clock-tower-gotham/graph.conf"
GOTHAM_PORT=$(awk -F '"' '/^graph_colours[.]port_(in|out)=/ {print $2, $4, $6}' "$GOTHAM_CONF")
GOTHAM_STACK=$(awk -F '"' '/^graph_colours[.](greens|purples)=/ {print $2, $4}' "$GOTHAM_CONF")
post dev-admin /plugin/theme-selector 'skin=none&skin_light=none'
for mode in dark light; do svg dev-admin device_bits "$DID" "$mode" > "$T/stock-$mode.svg"; done
post dev-admin /plugin/theme-selector 'skin=clock-tower-gotham&skin_light=clock-tower-gotham'
for mode in dark light; do
  svg dev-admin port_bits "$PID" "$mode" > "$T/gotham-port.svg"
  svg dev-admin device_bits "$DID" "$mode" > "$T/gotham-device.svg"
  check "$mode Gotham port: all six blue and brass shades" "$([ "$(has "$T/gotham-port.svg" $GOTHAM_PORT)" = 6 ] && echo ok || echo no)"
  check "$mode Gotham aggregate: first two shades from each of the green and purple ramps" "$([ "$(has "$T/gotham-device.svg" $GOTHAM_STACK)" = 4 ] && echo ok || echo no)"
  check "$mode stock aggregate: none of Gotham's stack shades" "$([ "$(has "$T/stock-$mode.svg" $GOTHAM_STACK)" = 0 ] && echo ok || echo no)"
done
post dev-admin /plugin/theme-selector 'skin=&skin_light='

echo "== instance default"
set_default ascended
choose dev-admin none;  svg dev-admin > "$T/a.svg"
choose dev-user "";     svg dev-user  > "$T/u.svg"
check "a user who chose stock still gets stock under a ascended default" "$([ "$(has "$T/a.svg" $STOCK)" = 6 ] && echo ok || echo no)"
check "a user following the default gets ascended's colours" "$([ "$(has "$T/u.svg" $ASCENDED)" = 6 ] && echo ok || echo no)"
echo "== outside a web request (alert emails and chat messages are drawn by the alert process)"
cli_svg > "$T/cli-ascended.svg"
check "a CLI process under a ascended default draws ascended's six colours" "$([ "$(has "$T/cli-ascended.svg" $ASCENDED)" = 6 ] && echo ok || echo no)"
check "and none of the stock series colours" "$([ "$(has "$T/cli-ascended.svg" $CLI_STOCK)" = 0 ] && echo ok || echo no)"
set_default ""
choose dev-admin ""
cli_svg > "$T/cli-stock.svg"
check "with no default a CLI process draws stock" "$([ "$(has "$T/cli-stock.svg" $CLI_STOCK)" = 6 ] && echo ok || echo no)"
svg dev-user > "$T/after.svg"
check "clearing the default puts the following user back on stock" "$([ "$(has "$T/after.svg" $STOCK)" = 6 ] && echo ok || echo no)"

[ "$FAILED" = 0 ] && echo "all checks passed" || { echo "SOME CHECKS FAILED"; exit 1; }
