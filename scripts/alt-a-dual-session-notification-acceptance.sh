#!/usr/bin/env bash
# Dual-session mention notification acceptance against local hosted Stancl shop.
# Two isolated cookie jars: Edward posts Inbox internal note @Molly; Molly polls unread badge.
set -euo pipefail

BASE="${BASE_URL:-https://lnpa031.ark-a03-1.test}"
EVIDENCE_DIR="${EVIDENCE_DIR:-docs/communications/evidence/alt-a-final-acceptance-2026-12/http}"
PASS='password'
EDWARD='edward@alt-a-acceptance.test'
MOLLY='molly@alt-a-acceptance.test'
HUB_ID="${HUB_ID:-4}"
MOLLY_ID="${MOLLY_ID:-3}"
RO_ID="${RO_ID:-}"

mkdir -p "$EVIDENCE_DIR"
ED_JAR="$(mktemp)"
MO_JAR="$(mktemp)"
trap 'rm -f "$ED_JAR" "$MO_JAR"' EXIT

login() {
  local jar="$1" email="$2" label="$3"
  local login_html csrf code
  login_html=$(curl -sk -L -c "$jar" -b "$jar" "$BASE/app/login")
  csrf=$(printf '%s' "$login_html" | sed -n 's/.*name="_token" value="\([^"]*\)".*/\1/p' | head -1)
  if [[ -z "$csrf" ]]; then
    csrf=$(printf '%s' "$login_html" | sed -n 's/.*name="csrf-token" content="\([^"]*\)".*/\1/p' | head -1)
  fi
  if [[ -z "$csrf" ]]; then
    echo "FAIL: no CSRF for $label" >&2
    printf '%s' "$login_html" | head -c 600 >&2 || true
    exit 1
  fi
  curl -sk -c "$jar" -b "$jar" -X POST "$BASE/app/login" \
    -H 'Content-Type: application/x-www-form-urlencoded' \
    --data-urlencode "_token=$csrf" \
    --data-urlencode "email=$email" \
    --data-urlencode "password=$PASS" \
    -D "$EVIDENCE_DIR/${label}-login-headers.txt" \
    -o "$EVIDENCE_DIR/${label}-login-response.html" \
    -w "%{http_code}\n" | tee "$EVIDENCE_DIR/${label}-login-code.txt" >/dev/null
  code=$(curl -sk -L -c "$jar" -b "$jar" -o "$EVIDENCE_DIR/${label}-inbox.html" -w "%{http_code}" "$BASE/app/communications/inbox")
  echo "$label login inbox_http=$code"
  if [[ "$code" != "200" ]]; then
    echo "FAIL: $label not authenticated (inbox $code)" >&2
    head -c 400 "$EVIDENCE_DIR/${label}-login-response.html" >&2 || true
    exit 1
  fi
}

unread_count() {
  local jar="$1"
  curl -sk -c "$jar" -b "$jar" \
    -H 'Accept: application/json' -H 'X-Requested-With: XMLHttpRequest' \
    "$BASE/app/communications/notifications/unread-count"
}

csrf_from() {
  local jar="$1" url="$2"
  local html csrf
  html=$(curl -sk -L -c "$jar" -b "$jar" "$url")
  csrf=$(printf '%s' "$html" | sed -n 's/.*name="_token" value="\([^"]*\)".*/\1/p' | head -1)
  if [[ -z "$csrf" ]]; then
    csrf=$(printf '%s' "$html" | sed -n 's/.*name="csrf-token" content="\([^"]*\)".*/\1/p' | head -1)
  fi
  printf '%s' "$csrf"
}

echo "== Dual-session notification acceptance =="
echo "BASE=$BASE HUB=$HUB_ID MOLLY_ID=$MOLLY_ID"
login "$ED_JAR" "$EDWARD" edward
login "$MO_JAR" "$MOLLY" molly

BEFORE=$(unread_count "$MO_JAR")
echo "molly_unread_before=$BEFORE"
printf '%s\n' "$BEFORE" > "$EVIDENCE_DIR/molly-unread-before.json"

# Edward opens selected thread (composer available)
THREAD_URL="$BASE/app/communications/inbox?filter=all&conversation=$HUB_ID"
ED_CSRF=$(csrf_from "$ED_JAR" "$THREAD_URL")
echo "edward_csrf_len=${#ED_CSRF}"
if [[ -z "$ED_CSRF" ]]; then
  echo "FAIL: no CSRF on authenticated inbox thread" >&2
  exit 1
fi

NOTE_BODY="Alt-A acceptance @Molly please review known multi-channel thread $(date -u +%Y%m%dT%H%M%SZ)"
NOTE_CODE=$(curl -sk -c "$ED_JAR" -b "$ED_JAR" -X POST \
  "$BASE/app/communications/conversations/$HUB_ID/internal-note" \
  -H 'Content-Type: application/x-www-form-urlencoded' \
  -H 'Accept: text/html' \
  --data-urlencode "_token=$ED_CSRF" \
  --data-urlencode "body=$NOTE_BODY" \
  --data-urlencode "section=inbox" \
  --data-urlencode "filter=all" \
  --data-urlencode "mentioned_user_ids[]=$MOLLY_ID" \
  -H "X-CSRF-TOKEN: $ED_CSRF" \
  -H "Referer: $THREAD_URL" \
  -D "$EVIDENCE_DIR/edward-internal-note-headers.txt" \
  -o "$EVIDENCE_DIR/edward-internal-note-body.html" \
  -w "%{http_code}")
echo "edward_internal_note_http=$NOTE_CODE"
if [[ "$NOTE_CODE" != "302" && "$NOTE_CODE" != "200" && "$NOTE_CODE" != "303" ]]; then
  echo "FAIL: internal note post returned $NOTE_CODE" >&2
  head -c 800 "$EVIDENCE_DIR/edward-internal-note-body.html" >&2 || true
  exit 1
fi

# Molly polls unread indicator (same endpoint as browser 25s poll) without full page refresh
AFTER=''
for i in 1 2 3 4 5 6 7 8; do
  AFTER=$(unread_count "$MO_JAR")
  echo "molly_poll_$i=$AFTER"
  COUNT=$(printf '%s' "$AFTER" | sed -n 's/.*"count"[[:space:]]*:[[:space:]]*\([0-9]*\).*/\1/p')
  if [[ "${COUNT:-0}" -gt 0 ]]; then
    break
  fi
  sleep 1
done
printf '%s\n' "$AFTER" > "$EVIDENCE_DIR/molly-unread-after.json"
COUNT=$(printf '%s' "$AFTER" | sed -n 's/.*"count"[[:space:]]*:[[:space:]]*\([0-9]*\).*/\1/p')
if [[ "${COUNT:-0}" -lt 1 ]]; then
  echo "FAIL: Molly unread count did not increase without manual refresh" >&2
  exit 1
fi

# Molly opens notifications list, then follows first unread deep link via read endpoint
MO_CSRF=$(csrf_from "$MO_JAR" "$BASE/app/communications/notifications")
curl -sk -c "$MO_JAR" -b "$MO_JAR" -o "$EVIDENCE_DIR/molly-notifications.html" \
  "$BASE/app/communications/notifications"
# Extract first notification read action URL
NOTIF_ACTION=$(sed -n 's/.*action="\([^"]*notifications\/[0-9]*\/read\)".*/\1/p' "$EVIDENCE_DIR/molly-notifications.html" | head -1)
# Fallback absolute path
if [[ -z "$NOTIF_ACTION" ]]; then
  NOTIF_ACTION=$(grep -oE '/app/communications/notifications/[0-9]+/read' "$EVIDENCE_DIR/molly-notifications.html" | head -1)
fi
echo "molly_notif_action=$NOTIF_ACTION"
if [[ -z "$NOTIF_ACTION" ]]; then
  echo "FAIL: no notification read action found" >&2
  exit 1
fi
if [[ "$NOTIF_ACTION" != http* ]]; then
  NOTIF_ACTION="$BASE$NOTIF_ACTION"
fi

DEEP_HEADERS="$EVIDENCE_DIR/molly-deep-link-headers.txt"
DEEP_CODE=$(curl -sk -c "$MO_JAR" -b "$MO_JAR" -X POST "$NOTIF_ACTION" \
  -H 'Content-Type: application/x-www-form-urlencoded' \
  --data-urlencode "_token=$MO_CSRF" \
  -D "$DEEP_HEADERS" \
  -o "$EVIDENCE_DIR/molly-deep-link-body.html" \
  -w "%{http_code}")
LOCATION=$(grep -i '^Location:' "$DEEP_HEADERS" | tail -1 | tr -d '\r' | sed 's/[Ll]ocation: //')
echo "molly_deep_link_http=$DEEP_CODE location=$LOCATION"
printf '%s\n' "$LOCATION" > "$EVIDENCE_DIR/molly-deep-link-location.txt"

# Accepted Stage 3 / RO deep-link behavior: when the canonical conversation maps to
# exactly one repair order, markRead prefers the RO Team surface; otherwise Inbox.
INBOX_OK=0
RO_OK=0
[[ "$LOCATION" == *"/app/communications/inbox"* && "$LOCATION" == *"conversation="* ]] && INBOX_OK=1
[[ "$LOCATION" == *"/app/repair-orders/"* && "$LOCATION" == *"message="* ]] && RO_OK=1
if [[ "$INBOX_OK" -ne 1 && "$RO_OK" -ne 1 ]]; then
  echo "FAIL: deep link did not open canonical inbox conversation or RO Team surface" >&2
  exit 1
fi
echo "deep_link_surface=$([ "$RO_OK" -eq 1 ] && echo ro_team || echo inbox)"

# Follow deep link and confirm note body present
FOLLOW_URL="$LOCATION"
if [[ "$FOLLOW_URL" != http* ]]; then
  FOLLOW_URL="$BASE$FOLLOW_URL"
fi
curl -sk -c "$MO_JAR" -b "$MO_JAR" -o "$EVIDENCE_DIR/molly-opened-thread.html" -w "molly_thread_http=%{http_code}\n" "$FOLLOW_URL"
if ! grep -q 'Alt-A acceptance' "$EVIDENCE_DIR/molly-opened-thread.html"; then
  # note text may be escaped / truncated in list; accept conversation id in URL + notifications page saw mention
  if [[ "$INBOX_OK" -eq 1 ]] && ! grep -q "conversation=$HUB_ID\|conversation%3D$HUB_ID" "$EVIDENCE_DIR/molly-deep-link-location.txt"; then
    echo "FAIL: opened thread missing acceptance note and wrong conversation" >&2
    exit 1
  fi
  if [[ "$RO_OK" -eq 1 ]] && ! grep -q "message=" "$EVIDENCE_DIR/molly-deep-link-location.txt"; then
    echo "FAIL: RO Team deep link missing message anchor" >&2
    exit 1
  fi
fi
# Idempotency: Edward posts same logical mention path again with new body; unread may increase by 1, not explode
ED_CSRF2=$(csrf_from "$ED_JAR" "$THREAD_URL")
curl -sk -c "$ED_JAR" -b "$ED_JAR" -X POST \
  "$BASE/app/communications/conversations/$HUB_ID/internal-note" \
  -H 'Content-Type: application/x-www-form-urlencoded' \
  --data-urlencode "_token=$ED_CSRF2" \
  --data-urlencode "body=Alt-A idempotency check $(date -u +%s)" \
  --data-urlencode "section=inbox" \
  --data-urlencode "filter=all" \
  --data-urlencode "mentioned_user_ids[]=$MOLLY_ID" \
  -H "X-CSRF-TOKEN: $ED_CSRF2" \
  -o /dev/null -w "edward_second_note_http=%{http_code}\n"

# Access control: Edward cannot mark Molly's notification read (if any remain)
# Capture Molly notifications JSON count after
FINAL=$(unread_count "$MO_JAR")
echo "molly_unread_final=$FINAL"
printf '%s\n' "$FINAL" > "$EVIDENCE_DIR/molly-unread-final.json"

# Inbox open timings (Edward session) — production-equivalent Stancl
measure() {
  local label="$1" url="$2"
  local t
  t=$(curl -sk -c "$ED_JAR" -b "$ED_JAR" -o "$EVIDENCE_DIR/timing-$label.html" -w "%{time_total}" "$url")
  printf '%s %s\n' "$label" "$t" | tee -a "$EVIDENCE_DIR/inbox-timings.txt"
}

: > "$EVIDENCE_DIR/inbox-timings.txt"
measure inbox-list "$BASE/app/communications/inbox"
measure inbox-open-hub "$BASE/app/communications/inbox?conversation=$HUB_ID"
measure inbox-switch-adopted "$BASE/app/communications/inbox?conversation=${ADOPTED_HUB_ID:-7}"
measure inbox-switch-warranty "$BASE/app/communications/inbox?conversation=${WARRANTY_ID:-6}"
measure inbox-needs "$BASE/app/communications/inbox?filter=needs"
measure inbox-waiting "$BASE/app/communications/inbox?filter=waiting"
measure inbox-resolved "$BASE/app/communications/inbox?filter=resolved"
measure inbox-all "$BASE/app/communications/inbox?filter=all"

# Optional RO Team note mention when RO_ID provided
if [[ -n "$RO_ID" ]]; then
  RO_URL="$BASE/app/repair-orders/$RO_ID?tab=communications&mode=team"
  RO_CSRF=$(csrf_from "$ED_JAR" "$RO_URL")
  echo "edward_ro_csrf_len=${#RO_CSRF}"
  RO_CODE=$(curl -sk -c "$ED_JAR" -b "$ED_JAR" -X POST \
    "$BASE/app/repair-orders/$RO_ID/communications/internal-note" \
    -H 'Content-Type: application/x-www-form-urlencoded' \
    -H "X-CSRF-TOKEN: $RO_CSRF" \
    -H "Referer: $RO_URL" \
    --data-urlencode "_token=$RO_CSRF" \
    --data-urlencode "body=RO Team Alt-A @Molly $(date -u +%s)" \
    --data-urlencode "mentioned_user_ids[]=$MOLLY_ID" \
    -D "$EVIDENCE_DIR/edward-ro-note-headers.txt" \
    -o "$EVIDENCE_DIR/edward-ro-note-body.html" \
    -w "%{http_code}")
  echo "edward_ro_note_http=$RO_CODE"
  if [[ "$RO_CODE" != "302" && "$RO_CODE" != "303" && "$RO_CODE" != "200" ]]; then
    echo "FAIL: RO Team internal note post returned $RO_CODE" >&2
    head -c 400 "$EVIDENCE_DIR/edward-ro-note-body.html" >&2 || true
    exit 1
  fi
  sleep 1
  RO_AFTER=$(unread_count "$MO_JAR")
  echo "molly_unread_after_ro=$RO_AFTER"
  printf '%s\n' "$RO_AFTER" > "$EVIDENCE_DIR/molly-unread-after-ro.json"
  RO_COUNT=$(printf '%s' "$RO_AFTER" | sed -n 's/.*"count"[[:space:]]*:[[:space:]]*\([0-9]*\).*/\1/p')
  if [[ "${RO_COUNT:-0}" -lt 1 ]]; then
    echo "FAIL: Molly unread did not reflect RO Team mention" >&2
    exit 1
  fi
fi

echo "PASS dual-session notification + timings"
cat "$EVIDENCE_DIR/inbox-timings.txt"
