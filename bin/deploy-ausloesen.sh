#!/bin/bash
# Warleek – die Live-Seite anstoßen, sich die neueste Veröffentlichung zu holen.
#
#   bin/deploy-ausloesen.sh [version]
#
# Ruft den Endpunkt `warleek/v1/deploy` so lange auf, bis nichts mehr offen ist.
# Mehrere Aufrufe sind kein Umweg, sondern Absicht: Nach dem Selbst-Update liegt
# im Speicher noch der alte Code, und Shared Hosting bricht lange Anfragen ab.
#
# Zugangsdaten stehen in einer Datei **außerhalb des Repositories**, damit kein
# Schlüssel je in einen Commit rutscht:
#
#   ~/.warleek/deploy          (oder $WARLEEK_DEPLOY_ENV)
#   ---------------------------------------------------
#   URL=https://warleek.de/wp-json/warleek/v1/deploy
#   KEY=…
#
# Fehlt die Datei, bricht das Skript nicht ab – es sagt nur, dass nichts
# ausgelöst wurde. Eine Veröffentlichung soll nicht daran scheitern, dass die
# Fernauslösung noch nicht eingerichtet ist.
set -uo pipefail

VERSION=${1:-}
ENVFILE=${WARLEEK_DEPLOY_ENV:-$HOME/.warleek/deploy}

if [[ -z "${WARLEEK_DEPLOY_URL:-}" || -z "${WARLEEK_DEPLOY_KEY:-}" ]]; then
  if [[ -r "$ENVFILE" ]]; then
    # shellcheck disable=SC1090
    set -a; source "$ENVFILE"; set +a
    WARLEEK_DEPLOY_URL=${WARLEEK_DEPLOY_URL:-${URL:-}}
    WARLEEK_DEPLOY_KEY=${WARLEEK_DEPLOY_KEY:-${KEY:-}}
  fi
fi

if [[ -z "${WARLEEK_DEPLOY_URL:-}" || -z "${WARLEEK_DEPLOY_KEY:-}" ]]; then
  echo "· Fernauslösung nicht eingerichtet ($ENVFILE fehlt) – die Seite holt sich das Update beim nächsten Update-Lauf selbst."
  exit 0
fi

echo "→ Fernauslösung: $WARLEEK_DEPLOY_URL${VERSION:+  (erwartet $VERSION)}"

for runde in $(seq 1 20); do
  BODY=$(printf '{"version":"%s","neu":%s}' "$VERSION" "$([[ $runde -eq 1 ]] && echo true || echo false)")
  ANTWORT=$(curl -sS --max-time 120 -X POST "$WARLEEK_DEPLOY_URL" \
    -H "X-Warleek-Key: $WARLEEK_DEPLOY_KEY" \
    -H 'Content-Type: application/json' \
    -d "$BODY" -w '\n%{http_code}') || { echo "✗ Aufruf fehlgeschlagen."; exit 1; }

  CODE=$(tail -n1 <<<"$ANTWORT")
  JSON=$(sed '$d' <<<"$ANTWORT")

  if [[ "$CODE" != "200" ]]; then
    echo "✗ HTTP $CODE: $JSON"
    exit 1
  fi

  python3 -c '
import json,sys
d=json.load(sys.stdin)
for z in d.get("getan",[]):
    print("   %-10s %s" % (z.get("phase",""), z.get("msg","")))
print("   ·", d.get("meldung",""))
sys.exit(0 if d.get("fertig") else 7)
' <<<"$JSON"
  STATUS=$?
  [[ $STATUS -eq 0 ]] && { echo "✓ Live-Seite steht auf dem neuen Stand."; exit 0; }
  [[ $STATUS -ne 7 ]] && { echo "✗ Antwort nicht lesbar: $JSON"; exit 1; }
done

echo "✗ Nach 20 Runden immer noch nicht fertig."
exit 1
