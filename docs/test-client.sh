#!/usr/bin/env bash
#
# Phase 2 reception smoke test — the "scripted test client" the roadmap calls
# for, exercising the agent API before the C# agent exists.
#
# Usage:
#   1. php artisan migrate --seed   # prints an enrollment code
#   2. BASE=http://localhost:8000 CODE=XXXXXX-YYYYYY ./docs/test-client.sh
#
set -euo pipefail

BASE="${BASE:-http://localhost:8000}"
CODE="${CODE:?Set CODE to the enrollment code printed by the seeder}"
API="$BASE/api/v1"

echo "→ Enrolling agent..."
ENROLL=$(curl -sS -X POST "$API/agent/enroll" \
  -H 'Accept: application/json' \
  -F "code=$CODE" -F 'name=Test Agent' -F 'hostname=dev-box' -F 'app_version=0.1.0')
echo "$ENROLL"
TOKEN=$(echo "$ENROLL" | sed -n 's/.*"token":"\([^"]*\)".*/\1/p')
[ -n "$TOKEN" ] || { echo "No token returned — is the code valid/unexpired?"; exit 1; }
AUTH="Authorization: Bearer $TOKEN"

echo; echo "→ Fetching configuration..."
curl -sS "$API/agent/configuration" -H 'Accept: application/json' -H "$AUTH"; echo

echo; echo "→ Sending a heartbeat..."
curl -sS -X POST "$API/agent/heartbeat" -H 'Accept: application/json' -H "$AUTH" \
  -F 'applied_config_version=0' -F 'pending_local_files=3' -F 'uptime_seconds=120'; echo

echo; echo "→ Uploading a document (new uuid each run)..."
UUID=$(cat /proc/sys/kernel/random/uuid 2>/dev/null || uuidgen | tr 'A-Z' 'a-z')
TMP=$(mktemp --suffix=.pdf)
printf '%%PDF-1.4\n1 0 obj<</Type/Catalog>>endobj\ntrailer<<>>\n%%%%EOF\n' > "$TMP"
curl -sS -X POST "$API/documents" -H 'Accept: application/json' -H "$AUTH" \
  -F "uuid=$UUID" -F "original_filename=EXP-TEST.pdf" -F "extension=pdf" \
  -F "file=@$TMP;type=application/pdf"; echo

echo; echo "→ Re-uploading the SAME uuid (should be idempotent → duplicate:true)..."
curl -sS -X POST "$API/documents" -H 'Accept: application/json' -H "$AUTH" \
  -F "uuid=$UUID" -F "original_filename=EXP-TEST.pdf" -F "extension=pdf" \
  -F "file=@$TMP;type=application/pdf"; echo

echo; echo "→ Batch status lookup..."
curl -sS -X POST "$API/documents/status" -H 'Accept: application/json' -H "$AUTH" \
  -H 'Content-Type: application/json' -d "{\"uuids\":[\"$UUID\"]}"; echo

rm -f "$TMP"
echo; echo "Done."
