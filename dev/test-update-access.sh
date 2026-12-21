#!/bin/sh
# Run in the localhost-only development instance. No update is installed.
set -eu
b=http://127.0.0.1:8000
admin=/tmp/ts-update-admin.jar
user=/tmp/ts-update-user.jar
page=/tmp/ts-update-access.html
trap 'rm -f "$admin" "$user" "$page"' EXIT

get() { curl -fsS -b "$2" -c "$2" -H "X-Dev-User: $1" "$b/plugin/theme-selector" > "$page"; }
post() {
    token=$(grep -o 'name="_token" value="[^"]*"' "$page" | head -1 | cut -d '"' -f4)
    [ -n "$token" ] || { echo "FAIL: no CSRF token for $1" >&2; return 1; }
    curl -sS -o /dev/null -w '%{http_code}' -b "$2" -c "$2" -H "X-Dev-User: $1" \
        --data-urlencode "_token=$token" "$b/plugin/theme-selector/$3"
}
expect_status() {
    [ "$2" = "$3" ] || { echo "FAIL: $1 returned HTTP $3 (expected $2)" >&2; exit 1; }
}
rm -f "$admin" "$user"
get dev-user "$user"
if grep -q 'id="ts-update"' "$page"; then
    echo 'FAIL: non-admin can see the update panel' >&2
    exit 1
fi
for action in check install; do
    expect_status "non-admin update $action" 403 "$(post dev-user "$user" "update/$action")"
done
get dev-admin "$admin"
grep -q 'Check for update' "$page"
grep -q 'class="btn btn-primary" disabled>Install update' "$page"
for action in check install; do
    code=$(curl -sS -o /dev/null -w '%{http_code}' -b "$admin" -H 'X-Dev-User: dev-admin' \
        -X POST "$b/plugin/theme-selector/update/$action")
    expect_status "admin update $action without a CSRF token" 419 "$code"
done
# These uploads without a bundle only reach form validation. Three requests
# are enough to exhaust the install limit if both routes share a counter.
for attempt in 1 2 3; do
    expect_status "admin upload without a bundle ($attempt)" 302 "$(post dev-admin "$admin" skins)"
done
expect_status 'admin install without a prior check after three upload attempts' 302 "$(post dev-admin "$admin" update/install)"
get dev-admin "$admin"
grep -q 'Check for updates again' "$page"
echo 'update authorization, CSRF, unchecked installation and separate upload limit passed'
