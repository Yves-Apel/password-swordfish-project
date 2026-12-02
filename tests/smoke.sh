#!/usr/bin/env bash
#
# Password Swordfish Project – end-to-end smoke test (local development).
#
# Requirements: a fresh installation served by
#   php -S 127.0.0.1:8080 -t public tests/dev-router.php
# with config mail.transport = 'log', and an admin account whose
# credentials are passed in the environment:
#   PSP_URL=http://127.0.0.1:8080 PSP_EMAIL=admin@example.com \
#   PSP_PASSWORD='…' PSP_CRON='…' bash tests/smoke.sh
#
# Copyright 2026 Yves Apel – AGPL-3.0-or-later, see LICENSE;
# additional terms (AGPL section 7) and the terms for the logos: NOTICE

set -u
B="${PSP_URL:-http://127.0.0.1:8080}"
ROOT="$(cd "$(dirname "$0")/.." && pwd)"
MAIL="$ROOT/storage/logs/mail.log"
TMP="$(mktemp -d)"
J="$TMP/jar"
FAIL=0
COUNT=0

check() { # name expected actual
  COUNT=$((COUNT + 1))
  if [ "$2" = "$3" ]; then echo "  ok    $1"; else echo "  FAIL  $1 (expected '$2', got '$3')"; FAIL=$((FAIL + 1)); fi
}
status() { curl -s -o /dev/null -w '%{http_code}' "$@"; }
last_code() { grep -oE '^    [0-9]{6}$' "$MAIL" | tail -1 | tr -d ' '; }
form_csrf() { grep -oE 'name="_csrf" value="[^"]+"' | head -1 | cut -d'"' -f4; }
meta_csrf() { grep -oE 'name="csrf-token" content="[^"]+"' | cut -d'"' -f4; }

echo "Public pages"
check "login page sets no cookie" "0" "$(curl -s -D - -o /dev/null "$B/login" | grep -ci '^set-cookie')"
check "about page without login" "200" "$(curl -s -o /dev/null -w '%{http_code}' "$B/about")"
check "about page sets no cookie" "0" "$(curl -s -D - -o /dev/null "$B/about" | grep -ci '^set-cookie')"
check "imprint page sets no cookie" "0" "$(curl -s -D - -o /dev/null "$B/p/imprint" | grep -ci '^set-cookie')"
check "public generator sets no cookie" "0" "$(curl -s -D - -o /dev/null "$B/generate" | grep -ci '^set-cookie')"
check "unknown page is 404" "404" "$(curl -s -o /dev/null -w '%{http_code}' "$B/p/does-not-exist")"
check "login page has CSP" "1" "$(curl -s -D - -o /dev/null "$B/login" | grep -ci '^content-security-policy')"
check "protected page redirects" "303" "$(status "$B/history")"
check "foreign origin rejected" "403" "$(status -H 'Origin: https://evil.example.org' -d email=x -d password=y "$B/login")"
check "wrong password" "401" "$(status -H "Origin: $B" --data-urlencode "email=$PSP_EMAIL" -d password=wrong-password "$B/login")"

echo "Login"
check "password accepted" "303" "$(status -H "Origin: $B" -c "$J" -b "$J" --data-urlencode "email=$PSP_EMAIL" --data-urlencode "password=$PSP_PASSWORD" "$B/login")"
T=$(curl -s -b "$J" -c "$J" "$B/login/code" | form_csrf)
check "wrong code rejected" "401" "$(status -H "Origin: $B" -b "$J" -c "$J" --data-urlencode "_csrf=$T" -d code=000000 "$B/login/code")"
check "mail code accepted" "303" "$(status -H "Origin: $B" -b "$J" -c "$J" --data-urlencode "_csrf=$T" --data-urlencode "code=$(last_code)" "$B/login/code")"
check "generator page" "200" "$(status -b "$J" "$B/")"
check "generator opens with default profile" "1" "$(curl -s -b "$J" "$B/" | grep -A1 '<option value="[0-9]*" selected>' | grep -c '★')"
CSRF=$(curl -s -b "$J" "$B/" | meta_csrf)

echo "History"
R=$(curl -s -H "Origin: $B" -H 'Content-Type: application/json' -H "X-CSRF-Token: $CSRF" -b "$J" -d '{"passwords":["Smoke#Test#1234"]}' "$B/api/history")
check "store password" '"ok":true' "$(echo "$R" | grep -o '"ok":true')"
check "store without CSRF token" "419" "$(status -H "Origin: $B" -H 'Content-Type: application/json' -b "$J" -d '{"passwords":["x"]}' "$B/api/history")"
ITEM=$(curl -s -b "$J" "$B/history" | grep -oE 'data-reveal="[^"]+/item/[0-9]+"' | head -1 | grep -oE '[0-9]+"$' | tr -d '"')
check "reveal decrypts" '"password":"Smoke#Test#1234"' "$(curl -s -b "$J" "$B/api/history/item/$ITEM" | grep -o '"password":"[^"]*"')"
check "unknown item" "404" "$(status -b "$J" "$B/api/history/item/999999")"
R=$(curl -s -H "Origin: $B" -H 'Content-Type: application/json' -H "X-CSRF-Token: $CSRF" -b "$J" -d '{"passwords":["Batch#One#1","Batch#Two#2","Batch#Three#3"]}' "$B/api/history")
BATCH=$(echo "$R" | grep -oE '"batch":[0-9]+' | cut -d: -f2)
check "batch reveal returns all" "3" "$(curl -s -b "$J" "$B/api/history/batch/$BATCH" | grep -o '"password":"Batch#[A-Za-z]*#[0-9]"' | wc -l | tr -d ' ')"
check "batch keeps order" '"password":"Batch#One#1"' "$(curl -s -b "$J" "$B/api/history/batch/$BATCH" | grep -o '"password":"[^"]*"' | head -1)"
check "unknown batch" "404" "$(status -b "$J" "$B/api/history/batch/999999")"
check "history has batch buttons" "1" "$(curl -s -b "$J" "$B/history" | grep -c "data-batch-download=\"[^\"]*/batch/$BATCH\"")"

echo "Pages"
for u in / /history /profiles /account /admin/users /admin/settings; do
  check "GET $u" "200" "$(status -b "$J" "$B$u")"
done
check "GET unknown" "404" "$(status -b "$J" "$B/does-not-exist")"
check "GET /admin/users sorted" "200" "$(status -b "$J" "$B/admin/users?sort=login&dir=desc")"

echo "Users"
USERS=$(curl -s -b "$J" "$B/admin/users")
ALL_IDS=$(echo "$USERS" | grep -oE 'id="role-[0-9]+"' | grep -oE '[0-9]+' | sort)
DEL_IDS=$(echo "$USERS" | grep -oE 'data-confirm-delete="[^"]*/users/[0-9]+/delete"' | grep -oE '/[0-9]+/' | tr -d '/' | sort)
ME=$(comm -23 <(echo "$ALL_IDS") <(echo "$DEL_IDS") | head -1)
check "own row has no delete button" "1" "$(comm -23 <(echo "$ALL_IDS") <(echo "$DEL_IDS") | grep -c .)"
check "own delete page refused" "303" "$(status -b "$J" "$B/admin/users/$ME/delete")"
check "own delete refused" "303" "$(status -H "Origin: $B" -b "$J" --data-urlencode "_csrf=$CSRF" --data-urlencode "confirm_email=$PSP_EMAIL" "$B/admin/users/$ME/delete")"
check "still logged in after refusal" "200" "$(status -b "$J" "$B/admin/users")"
check "own role select is disabled" "1" "$(echo "$USERS" | grep -cE "id=\"role-$ME\" disabled")"
check "own role has no form" "0" "$(echo "$USERS" | grep -c "/admin/users/$ME/role")"
check "own role change refused" "303" "$(status -H "Origin: $B" -b "$J" --data-urlencode "_csrf=$CSRF" -d role=user "$B/admin/users/$ME/role")"
check "still admin after refusal" "200" "$(status -b "$J" "$B/admin/users")"

echo "Bookmarks"
R=$(curl -s -L -H "Origin: $B" -b "$J" -c "$J" --data-urlencode "_csrf=$CSRF" -d name=Smoke -d source=default "$B/bookmarks")
KEY=$(echo "$R" | grep -oE '/g#k=[A-Za-z0-9_-]{43}' | head -1 | cut -d= -f2)
BM=$(echo "$R" | grep -oE 'id="new-key" data-id="[0-9]+"' | grep -oE '[0-9]+')
check "bookmark created, link shown once" "43" "${#KEY}"
check "reload does not show the link again" "0" "$(curl -s -b "$J" "$B/bookmarks" | grep -c '/g#k=')"
check "bookmark page sets no cookie" "0" "$(curl -s -D - -o /dev/null "$B/g" | grep -ci '^set-cookie')"
R=$(curl -s -D "$TMP/h" -H "Origin: $B" -H 'Content-Type: application/json' -H "X-Bookmark-Key: $KEY" -d '{}' "$B/api/g")
check "bookmark generates without login" '"ok":true' "$(echo "$R" | grep -o '"ok":true')"
check "bookmark API sets no cookie" "0" "$(grep -ci '^set-cookie' "$TMP/h")"
check "wrong key refused" "404" "$(status -H "Origin: $B" -H 'Content-Type: application/json' -H "X-Bookmark-Key: $(printf 'x%.0s' {1..43})" -d '{}' "$B/api/g")"
check "foreign origin refused" "403" "$(status -H 'Origin: https://evil.example.org' -H "X-Bookmark-Key: $KEY" -d '{}' "$B/api/g")"
check "bookmark deleted" "303" "$(status -H "Origin: $B" -b "$J" --data-urlencode "_csrf=$CSRF" "$B/bookmarks/$BM/delete")"
check "deleted key refused" "404" "$(status -H "Origin: $B" -H 'Content-Type: application/json' -H "X-Bookmark-Key: $KEY" -d '{}' "$B/api/g")"
check "login keeps next page" "1" "$(curl -s "$B/login?next=/bookmarks" | grep -c 'name="next" value="/bookmarks"')"
check "foreign next ignored" "0" "$(curl -s "$B/login?next=//evil.example.org" | grep -c 'name="next"')"

echo "Cron"
check "cron without credentials" "401" "$(status "$B/cron")"
check "cron with credentials" "200" "$(status -u "cron:${PSP_CRON:-}" "$B/cron")"
check "cron wrong user" "401" "$(status -u "other:${PSP_CRON:-}" "$B/cron")"
check "cron password shown to admin" "1" "$(curl -s -b "$J" "$B/admin/settings" | grep -c "id=\"cron-pass\"[^>]*value=\"${PSP_CRON:-}\"")"
check "settings page not cached" "1" "$(curl -s -D - -o /dev/null -b "$J" "$B/admin/settings" | grep -ci '^cache-control:.*no-store')"

echo "Logout"
check "logout" "303" "$(status -H "Origin: $B" -b "$J" -c "$J" --data-urlencode "_csrf=$CSRF" "$B/logout")"
check "session gone" "303" "$(status -b "$J" "$B/history")"

rm -rf "$TMP"
echo
echo "$COUNT checks, $FAIL failed"
[ "$FAIL" -eq 0 ]
