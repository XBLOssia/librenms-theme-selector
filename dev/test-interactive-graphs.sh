#!/bin/sh
# Check the real browser-graph data route against bundled and uploaded skins.
# Run inside the localhost-only dev instance after dev/test-graphs.sh has made
# its synthetic device, ports, RRDs and dev-user permission. A missing graph.data
# route is a skip for older LibreNMS; a broken or incorrectly colored route fails.
set -eu
cd /opt/librenms
routes=$(gosu librenms php /plugin/dev/count-theme-routes.php graph.data) || exit 1
if [ "$routes" = 0 ]; then
  echo 'skip: this LibreNMS has no interactive graph-data route'
  exit 0
fi
[ "$routes" = 1 ] || { echo 'FAIL: graph.data route is ambiguous' >&2; exit 1; }
# Some releases expose graph.data while device_bits is still image-only.
interactive_device=no
if [ -f app/Graphs/Device/BitsGraph.php ]; then interactive_device=yes; fi

db='mariadb -h db -u librenms -plibrenms-dev librenms -N -e'
did=$($db "select device_id from devices where hostname='graphtest.example.net'")
[ -n "$did" ] || { echo 'Run dev/test-graphs.sh to create the fixture first' >&2; exit 1; }
pid=$($db "select port_id from ports where device_id=$did and ifIndex=1")
[ -n "$pid" ] || { echo 'Synthetic port missing' >&2; exit 1; }
last=$(rrdtool last "/data/rrd/graphtest.example.net/port-id$pid.rrd")
from=$((last - 86400))
b=http://127.0.0.1:8000
tmp=$(mktemp -d)
trap 'rm -rf "$tmp"' EXIT
failed=0

for user in dev-admin dev-user; do
  jar="$tmp/$user.jar"
  curl -fsS -c "$jar" -b "$jar" -H "X-Dev-User: $user" "$b/devices" > /dev/null
  token=$(curl -fsS -c "$jar" -b "$jar" -H "X-Dev-User: $user" "$b/plugin/theme-selector" \
    | grep -o 'name="_token" value="[^"]*"' | head -1 | cut -d '"' -f4)
  [ -n "$token" ] || { echo "FAIL: no CSRF token for $user" >&2; exit 1; }
  printf '%s' "$token" > "$tmp/$user.token"
done

choose() {
  user=$1; skin=$2
  curl -fsS -o /dev/null -b "$tmp/$user.jar" -c "$tmp/$user.jar" -H "X-Dev-User: $user" \
    --data-urlencode "_token=$(cat "$tmp/$user.token")" --data-urlencode "skin=$skin" \
    --data-urlencode "skin_light=$skin" "$b/plugin/theme-selector"
}
check_graph() {
  user=$1; skin=$2; mode=$3; conf=$4; graph_type=${5:-port_bits}
  case "$graph_type" in device_bits) id=$did ;; *) id=$pid ;; esac
  code=$(curl -sS -o "$tmp/response.json" -w '%{http_code}' -b "$tmp/$user.jar" -H "X-Dev-User: $user" \
    "$b/graph-data?type=$graph_type&id=$id&from=$from&to=$last&width=500&style=$mode")
  if [ "$code" != 200 ]; then
    echo "FAIL: interactive $graph_type for $skin ($mode) returned HTTP $code" >&2
    failed=1
  elif ! python3 /plugin/dev/assert-interactive-colours.py "$tmp/response.json" "$conf" "$user $skin $mode" "$graph_type"; then
    failed=1
  fi
}

# Exercise both users and both modes, including mirrored skin styles.
choose dev-user ascended
for conf in /plugin/skins/*/graph.conf; do
  skin=$(basename "$(dirname "$conf")")
  choose dev-admin "$skin"
  for mode in dark light; do
    check_graph dev-admin "$skin" "$mode" "$conf"
    if [ "$interactive_device" = yes ]; then
      check_graph dev-admin "$skin" "$mode" "$conf" device_bits
    fi
  done
done
for mode in dark light; do check_graph dev-user ascended "$mode" /plugin/skins/ascended/graph.conf; done

# A stock choice must not inherit another user's or the instance default's colors.
printf '%s\n' 'graph_colours.port_in=["3A4D24","90B040","A0D050"]' 'graph_colours.port_out=["35355A","8080C0","A0A0E0"]' > "$tmp/stock-dark.conf"
printf '%s\n' 'graph_colours.port_in=["D7FFC7","90B040","608720"]' 'graph_colours.port_out=["E0E0FF","8080C0","606090"]' > "$tmp/stock-light.conf"
if [ "$interactive_device" = yes ]; then
  for ramp in greens purples; do
    palette=$(gosu librenms php lnms config:get "graph_colours.$ramp")
    printf 'graph_colours.%s=%s\n' "$ramp" "$(printf '%s' "$palette" | tr -d '\n')" >> "$tmp/stock-device.conf"
  done
fi
curl -fsS -o /dev/null -b "$tmp/dev-admin.jar" -H 'X-Dev-User: dev-admin' \
  --data-urlencode "_token=$(cat "$tmp/dev-admin.token")" --data-urlencode 'default=ascended' \
  --data-urlencode 'default_light=ascended' "$b/plugin/theme-selector/default"
choose dev-admin none
choose dev-user ''
for mode in dark light; do
  check_graph dev-admin stock "$mode" "$tmp/stock-$mode.conf"
  check_graph dev-user default "$mode" /plugin/skins/ascended/graph.conf
  if [ "$interactive_device" = yes ]; then
    check_graph dev-admin stock "$mode" "$tmp/stock-device.conf" device_bits
    check_graph dev-user default "$mode" /plugin/skins/ascended/graph.conf device_bits
  fi
done
curl -fsS -o /dev/null -b "$tmp/dev-admin.jar" -H 'X-Dev-User: dev-admin' \
  --data-urlencode "_token=$(cat "$tmp/dev-admin.token")" --data-urlencode 'default=' \
  --data-urlencode 'default_light=' "$b/plugin/theme-selector/default"

# Use the actual upload route rather than treating a bundled skin as an upload.
php /plugin/dev/make-fixtures.php "$tmp/fixtures"
code=$(curl -sS -o /dev/null -w '%{http_code}' -b "$tmp/dev-admin.jar" -c "$tmp/dev-admin.jar" \
  -H 'X-Dev-User: dev-admin' -F "_token=$(cat "$tmp/dev-admin.token")" \
  -F "bundle=@$tmp/fixtures/good-port-graph.zip;type=application/zip" "$b/plugin/theme-selector/skins")
if [ "$code" != 302 ] || [ "$($db "select count(*) from theme_selector_skins where id='slate-port-graph'")" != 1 ]; then
  echo "FAIL: custom graph skin upload returned HTTP $code or was not installed" >&2
  failed=1
else
  printf '%s\n' 'graph_colours.port_in=["123456","234567","345678"]' 'graph_colours.port_out=["765432","654321","543210"]' > "$tmp/upload.conf"
  choose dev-admin slate-port-graph
  for mode in dark light; do check_graph dev-admin slate-port-graph "$mode" "$tmp/upload.conf"; done
  curl -fsS -o /dev/null -b "$tmp/dev-admin.jar" -H 'X-Dev-User: dev-admin' \
    --data-urlencode "_token=$(cat "$tmp/dev-admin.token")" "$b/plugin/theme-selector/skins/slate-port-graph/delete"
fi
choose dev-admin ''
choose dev-user ''
exit "$failed"
