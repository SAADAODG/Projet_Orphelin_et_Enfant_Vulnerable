#!/usr/bin/env bash
# Régénère toutes les captures des guides utilisateur (docs/interne/guides/captures).
# Prérequis : serveur de démonstration sur une base JETABLE (jamais la base réelle), par exemple :
#   DB_DATABASE=oev_guide php artisan serve --port=8077
# et « npm install playwright » dans ce dossier. Voir README.md.
set -e
ICI="$(cd "$(dirname "$0")" && pwd)"
RACINE="$(cd "$ICI/../.." && pwd)"
BASE_GUIDE="${BASE_GUIDE:-oev_guide}"
if [ "$BASE_GUIDE" = "oev" ]; then echo "Refusé : la base « oev » n'est pas une base jetable." >&2; exit 1; fi
(cd "$RACINE" && DB_DATABASE="$BASE_GUIDE" php artisan migrate:fresh --seed --force >/dev/null && echo "Base $BASE_GUIDE réinitialisée")
rm -f "$RACINE"/docs/interne/guides/captures/*.jpg
cd "$ICI"
for phase in phase1-commun-dp phase2-circuit phase3a-parrains-session phase3b-selection phase3c-paiement-appuis-suivi phase4-5 phase4b-desactivation phase6-complements; do
  echo "== $phase"
  node "$phase.js"
done
ls "$RACINE"/docs/interne/guides/captures | wc -l
echo "== PDF des guides"
node pdf.js
