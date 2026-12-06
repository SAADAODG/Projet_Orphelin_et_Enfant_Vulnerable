# Guide de l'administrateur

Profils : **administrateur** et **superAdmin**. Version 1.1 – 4 décembre 2026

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

### Tout ce que vous pouvez faire (en plus des modules métier)

| Fonctionnalité | Menu | Section |
|---|---|---|
| Créer, modifier, désactiver ou supprimer un compte | Gestion utilisateur | 1 |
| Créer, modifier ou supprimer un rôle et ses permissions | Gestion role et permission | 2 |
| Identité, contact, police et liens du site public | Paramètres généraux | 3 |
| Écoles et centres de formation (banque, RIB) | Écoles et centres | 3 |
| Âge limite des OEV | Âge des OEV | 3 |
| Régions, provinces, communes, villages | Localités | 3 |
| Listes du formulaire (groupes, tuteurs, conditions de vie, vulnérabilités) | Paramètres | 3 |
| Natures d'appui | Natures d'appui | 3 |
| Consulter et exporter le journal d'audit | Journal d'audit | 4 |
| Ramener une session à un état antérieur, supprimer une session à tout état | Sessions | 5 |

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

**Désactivez** le compte d'un agent dès qu'il quitte ses fonctions ou change d'affectation : il
ne peut plus se connecter. Une session déjà ouverte reste toutefois active jusqu'à sa déconnexion
ou son expiration : en cas de départ conflictuel, demandez aussi à la DSI de fermer ses sessions. La
**suppression** d'un compte (bouton corbeille de la liste) est réservée aux comptes créés par
erreur ; préférez toujours la désactivation, qui garde l'historique attaché au nom de l'agent dans
le journal.

## 2. Rôles et permissions

Menu **Gestion role et permission**. Les rôles prévus :

| Rôle | Périmètre | Principales permissions |
|---|---|---|
| DP | Sa province | Constituer les dossiers, constater la remise des appuis des parrains, suivre les parrainés |
| DR | Sa région | Valider les dossiers (conformité), compléter les listes validées, constater la remise des appuis, demander les désactivations |
| agent DGFE | Tout le pays | Intégrer les OEV, plaintes, parrains, sessions, appuis (liste d'OEV d'un parrain), suivis |
| responsable DGFE | Tout le pays | Comme l'agent DGFE, plus la consultation des utilisateurs |
| administrateur, superAdmin | Tout le pays | Toutes les permissions |

![Rôles](captures/admin-05-roles.jpg)

Le bouton de modification d'un rôle affiche ses permissions, cochables une à une. Le bouton **+**
crée un nouveau rôle ; un rôle encore attribué à des comptes ne doit pas être supprimé.

![Permissions d'un rôle](captures/admin-06-permissions-role.jpg)

> Modifier un rôle change immédiatement les droits de **tous** les comptes qui l'ont. Ne donnez
> une permission qu'en cas de besoin réel, et consignez la raison.

## 3. Paramètres

### Paramètres généraux

Identité du site public (nom, slogan), structure en charge, ministère de tutelle, description,
coordonnées de contact, **liens rapides** et **services** du pied de page public. L'aperçu à droite
montre le rendu pour les visiteurs.

![Paramètres généraux](captures/admin-07-parametres-generaux.jpg)

Le bloc **Apparence** règle la police de caractères, séparément pour l'espace agents et pour le
site public. Cliquez sur **Enregistrer les paramètres** après modification.

**Liens rapides** (repère 1) et **Services** (repère 2) alimentent les colonnes du pied de page
public, dans l'ordre affiché : modifiez un libellé ou une adresse puis validez avec ✓, supprimez
avec la corbeille, ajoutez en bas avec **Ajouter**. Une adresse peut être un chemin du site
(`/plainte`), une adresse complète (`https://…`) ou `#` si aucune page n'existe.

![Liens rapides et services](captures/admin-15-liens-services.jpg)

> Le pied de page public ne doit pas signaler l'espace agents : évitez un lien « Connexion
> agent » vers `/login`.

### Écoles et centres de formation

Répertoire des établissements proposés dans le formulaire du dossier, par commune. Renseignez la
**banque** et le **RIB** de chaque établissement : sans eux, les paiements des sessions de
parrainage sont bloqués (compteur « RIB manquants » de l'onglet Paiement).

![Écoles et centres](captures/admin-08-ecoles.jpg)

Pour **ajouter un établissement** : région, province, commune, nature (école ou centre de
formation), nom, et si possible CEB, statut (public, privé, communautaire), type, **banque**
(repère 1), **RIB** (repère 2) et **mode de paiement** : virement, ou **chèque trésor** pour un
établissement sans compte bancaire. Il est aussitôt proposé dans le formulaire du dossier pour sa
commune.

Les DP (et les DR) peuvent aussi ajouter un établissement absent depuis le formulaire du dossier,
et les DR renseigner un RIB manquant ou choisir le chèque trésor dans les **Listes validées**. Ces
ajouts sont tracés dans le journal. Un **RIB déjà enregistré** ne se modifie qu'ici.

![Ajouter une école](captures/admin-16-nouvelle-ecole.jpg)

### Âge des OEV

Âge limite de prise en charge (18 ans par défaut) et âge limite pour un enfant en situation de
handicap (25 ans par défaut), réglables entre 10 et 30 ans. Au-delà, l'OEV sort des bénéficiaires.
Ces valeurs sont aussi affichées dans la FAQ du site public.

![Âge des OEV](captures/admin-09-age-oev.jpg)

### Localités

Régions, provinces, communes et villages, utilisés dans les formulaires et pour le cloisonnement
des DR et DP.

![Localités](captures/admin-10-localites.jpg)

Chaque niveau (régions, provinces, communes, villages) a sa liste, avec ajout, modification et
suppression. Une province est rattachée à une région, une commune à une province, un village à une
commune.

![Provinces](captures/admin-18-provinces.jpg)

> Ne supprimez pas une localité utilisée par des dossiers : renommez-la si besoin.

### Listes de référence

Les choix proposés dans le formulaire du dossier : groupes de population, « Qui s'occupe de
l'enfant ? », conditions de vie, situations de vulnérabilité.

![Listes de référence](captures/admin-11-listes-reference.jpg)

Dans chaque liste :

- **Ajouter** (repère 1) un nouveau choix par son libellé ;
- modifier l'**ordre** d'affichage et le **libellé** d'une ligne (repère 2), puis valider avec ✓ ;
- **désactiver** un choix (interrupteur *Actif*) : il n'est plus proposé à la saisie mais reste
  affiché dans les dossiers qui l'ont déjà ;
- un choix marqué d'un **cadenas** 🔒 est utilisé par les règles de l'application (cases cochées
  automatiquement, score de besoin du parrainage) : son libellé est modifiable, mais il ne peut
  être ni supprimé ni désactivé.

![Détail d'une liste de référence](captures/admin-17-liste-reference-detail.jpg)

### Natures d'appui

Natures utilisées pour les engagements des parrains et les appuis (scolaire, formation
professionnelle, santé, alimentaire, matériel…).

![Natures d'appui](captures/admin-12-natures-appui.jpg)

## 4. Journal d'audit

Menu **Journal d'audit** : toutes les actions significatives (création, modification, validation,
intégration, extraction, changement d'état d'une session…), avec leur auteur et leur date.
Filtrez-le (module, utilisateur, période, mot-clé) pour un contrôle, et exportez-le avec le bouton d'export si
nécessaire.

![Journal d'audit](captures/admin-13-journal.jpg)

Consultez-le régulièrement, en particulier les **extractions**, qui font sortir des données
d'enfants de la plateforme.

## 5. Sessions : retour arrière et suppression

Seuls les administrateurs peuvent ramener une session de parrainage à un état antérieur (par
exemple de « Paiement en cours » à « Validée »), avec un **motif obligatoire**. À utiliser
uniquement pour corriger une erreur.

L'administrateur peut aussi **supprimer une session à tout état** (le niveau central seulement tant
qu'elle est en cours ou validée). La sélection, les quotas et les paiements enregistrés sont alors
perdus : réservez-le à une session créée par erreur.

![Retour à un état antérieur](captures/admin-14-retour-etat-session.jpg)

## 6. Sécurité : vos responsabilités

- Un compte par personne, jamais de compte partagé ni générique.
- Désactivation **le jour même** du départ d'un agent.
- Revue trimestrielle des comptes actifs et des rôles avec la DGFE.
- Aucune donnée réelle sur une plateforme de test ou de formation.
- Tout incident (accès anormal, perte d'identifiants, fuite) est signalé à la DSI et à la DGFE.
