# Captures des guides utilisateur

Scripts Playwright qui rejouent les parcours réels de la plateforme, profil par profil, et
produisent les captures annotées de `docs/interne/guides/captures/`. Ils servent à mettre les
guides à jour après une évolution de l'interface.

## Règle de sécurité

Les scripts **réinitialisent la base** désignée (`migrate:fresh --seed`) : n'utilisez **jamais** la
base réelle. Le script refuse la base `oev` ; utilisez une base jetable (`oev_guide` par défaut).
Toutes les données saisies sont fictives (noms, pièces « DOCUMENT FICTIF », photo-silhouette).

## Utilisation

```bash
# 1. Base jetable et serveur de démonstration (terminal 1)
#    créer la base PostgreSQL « oev_guide » une fois, puis :
DB_DATABASE=oev_guide APP_URL=http://127.0.0.1:8077 php artisan serve --host=127.0.0.1 --port=8077

# 2. Dépendances (une fois) puis génération (terminal 2)
cd scripts/guides
npm install
npx playwright install chromium     # ou CHROME_PATH=<chemin de chrome.exe> si déjà installé
bash tout.sh
```

Variables : `GUIDE_URL` (défaut `http://127.0.0.1:8077`), `BASE_GUIDE` (défaut `oev_guide`),
`CHROME_PATH`.

## Organisation

| Script | Parcours |
|---|---|
| `phase1-commun-dp.js` | Connexion, compte, tableau de bord ; le DP constitue et soumet deux dossiers |
| `phase2-circuit.js` | DR : conforme / non conforme ; DP : correction ; DGFE : intégration et complément |
| `phase3a-parrains-session.js` | DGFE : parrain, engagement, nouvelle session |
| `phase3b-selection.js` | DGFE : quotas, sélection, liste définitive, passage en paiement |
| `phase3c-paiement-appuis-suivi.js` | DGFE : réception des fonds ; DP : appui, suivi de fin d'année ; DR : consultation |
| `phase4-5.js` | Plainte publique et traitement, extraction, pilotage ; administration |
| `phase4b-desactivation.js` | DP : demande de désactivation ; DGFE : décision |
| `phase6-complements.js` | Profil, filtrage détaillé et export, OEV sortants, import d'appuis, fiche parrain, paiements par région, paramètres du site, référentiels |
| `pdf.js` | PDF de chaque guide et document (`docs/interne/guides/pdf/`), téléchargeables dans l'espace agents |

**Après toute modification d'un guide** (texte ou captures), relancez `node pdf.js` pour mettre
les PDF à jour : un test signale un PDF plus ancien que son guide.

`capture.js` encadre les éléments à repérer (cadres rouges numérotés, repris dans le texte des
guides) et enregistre l'image. Si un écran change, adaptez le sélecteur du repère concerné, puis
relisez le paragraphe du guide qui le cite.
