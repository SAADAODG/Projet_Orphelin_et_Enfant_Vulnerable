# Guide de l'administrateur

Profils : **administrateur** et **superAdmin**. Version 1.0 – 4 décembre 2026

> Lisez d'abord la [prise en main](00-prise-en-main.md). Les captures utilisent des données
> **fictives**.

---

## Votre rôle

Vous disposez de **toutes les permissions**, sur tout le pays. Vous gérez :

- les **comptes utilisateurs** et leur rattachement géographique ;
- les **rôles et permissions** ;
- les **paramètres** : site public, écoles et centres (avec banque et RIB), âge des OEV,
  localités, listes de référence, natures d'appui ;
- le **journal d'audit**.

Vous pouvez aussi intervenir dans tous les modules métier : voir les guides
[DP](01-guide-dp.md), [DR](02-guide-dr.md) et [niveau central](03-guide-dgfe.md). Réservez ces
interventions aux cas exceptionnels : chaque action est tracée à votre nom.

## 1. Comptes utilisateurs

Menu **Gestion utilisateur**. La liste présente chaque compte avec son rôle, son rattachement et
son état.

![Gestion des utilisateurs](captures/admin-01-utilisateurs.jpg)

### Créer un compte

1. Cliquez sur **Ajouter un utilisateur** (repère 1 ci-dessus).
2. Saisissez le nom, l'adresse électronique **professionnelle**, un mot de passe provisoire et sa
   confirmation.
3. Choisissez le **rôle** (repère 1). Le rattachement est demandé selon le rôle (repère 2) :
   - **DR** : la **région** ;
   - **DP** : la **province** ;
   - niveau central et administrateurs : aucun (tout le pays).
4. Enregistrez, puis remettez le mot de passe provisoire à l'agent **en main propre ou par un
   canal distinct** de l'adresse électronique. Demandez-lui de le changer dès la première
   connexion.

![Nouvel utilisateur](captures/admin-02-nouvel-utilisateur.jpg)

![Utilisateur créé](captures/admin-03-utilisateur-cree.jpg)

> Un DR sans région ou un DP sans province **ne voit aucun dossier**. Vérifiez le rattachement à
> chaque création et à chaque mutation.

### Modifier, désactiver un compte

Le bouton de modification d'une ligne ouvre la fiche du compte : nom, adresse, rôle,
rattachement, et l'état **actif / inactif**.

![Modifier un utilisateur](captures/admin-04-modifier-utilisateur.jpg)

**Désactivez** le compte d'un agent dès qu'il quitte ses fonctions ou change d'affectation,
plutôt que de le supprimer : son historique reste attaché à son nom dans le journal.

## 2. Rôles et permissions

Menu **Gestion role et permission**. Les rôles prévus :

| Rôle | Périmètre | Principales permissions |
|---|---|---|
| DP | Sa province | Constituer les dossiers, enregistrer les appuis, suivre les parrainés |
| DR | Sa région | Valider les dossiers (conformité) |
| agent DGFE | Tout le pays | Intégrer les OEV, plaintes, parrains, sessions, appuis, suivis |
| responsable DGFE | Tout le pays | Comme l'agent DGFE, plus la consultation des utilisateurs |
| administrateur, superAdmin | Tout le pays | Toutes les permissions |

![Rôles](captures/admin-05-roles.jpg)

Le bouton de modification d'un rôle affiche ses permissions, cochables une à une.

![Permissions d'un rôle](captures/admin-06-permissions-role.jpg)

> Modifier un rôle change immédiatement les droits de **tous** les comptes qui l'ont. Ne donnez
> une permission qu'en cas de besoin réel, et consignez la raison.

## 3. Paramètres

### Paramètres généraux

Identité du site public (nom, slogan), structure en charge, ministère de tutelle, description,
coordonnées de contact, **liens rapides** et **services** du pied de page public. L'aperçu à droite
montre le rendu pour les visiteurs.

![Paramètres généraux](captures/admin-07-parametres-generaux.jpg)

### Écoles et centres de formation

Répertoire des établissements proposés dans le formulaire du dossier, par commune. Renseignez la
**banque** et le **RIB** de chaque établissement : sans eux, les paiements des sessions de
parrainage sont bloqués (compteur « RIB manquants » de l'onglet Paiement).

![Écoles et centres](captures/admin-08-ecoles.jpg)

### Âge des OEV

Âge limite de prise en charge (18 ans par défaut) et âge limite pour un enfant en situation de
handicap (25 ans par défaut), réglables entre 10 et 30 ans. Au-delà, l'OEV sort des bénéficiaires.
Ces valeurs sont aussi affichées dans la FAQ du site public.

![Âge des OEV](captures/admin-09-age-oev.jpg)

### Localités

Régions, provinces, communes et villages, utilisés dans les formulaires et pour le cloisonnement
des DR et DP.

![Localités](captures/admin-10-localites.jpg)

> Ne supprimez pas une localité utilisée par des dossiers : renommez-la si besoin.

### Listes de référence

Les choix proposés dans le formulaire du dossier : groupes de population, « Qui s'occupe de
l'enfant ? », conditions de vie, situations de vulnérabilité.

![Listes de référence](captures/admin-11-listes-reference.jpg)

### Natures d'appui

Natures utilisées pour les engagements des parrains et les appuis (scolaire, formation
professionnelle, santé, alimentaire, matériel…).

![Natures d'appui](captures/admin-12-natures-appui.jpg)

## 4. Journal d'audit

Menu **Journal d'audit** : toutes les actions significatives (création, modification, validation,
intégration, extraction, changement d'état d'une session…), avec leur auteur et leur date.
Filtrez-le pour un contrôle, et exportez-le si nécessaire.

![Journal d'audit](captures/admin-13-journal.jpg)

Consultez-le régulièrement, en particulier les **extractions**, qui font sortir des données
d'enfants de la plateforme.

## 5. Revenir à un état antérieur d'une session

Seuls les administrateurs peuvent ramener une session de parrainage à un état antérieur (par
exemple de « Paiement en cours » à « Validée »), avec un **motif obligatoire**. À utiliser
uniquement pour corriger une erreur.

![Retour à un état antérieur](captures/admin-14-retour-etat-session.jpg)

## 6. Sécurité : vos responsabilités

- Un compte par personne, jamais de compte partagé ni générique.
- Désactivation **le jour même** du départ d'un agent.
- Revue trimestrielle des comptes actifs et des rôles avec la DGFE.
- Aucune donnée réelle sur une plateforme de test ou de formation.
- Tout incident (accès anormal, perte d'identifiants, fuite) est signalé à la DSI et à la DGFE.
