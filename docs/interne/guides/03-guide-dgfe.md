# Guide du niveau central (agents et responsables DGFE)

Profils : **agent DGFE** et **responsable DGFE**. Version 1.0 – 4 décembre 2026

> Lisez d'abord la [prise en main](00-prise-en-main.md). Les captures utilisent des données
> **fictives**.

---

## Votre rôle

Vous travaillez sur **tout le pays** :

1. **intégrer** les enfants dont le dossier a été validé par le DR : ils deviennent OEV et
   reçoivent leur code OEV ;
2. gérer le **parrainage** : répertoire des parrains, sessions, quotas régionaux, sélection des
   OEV, paiements aux établissements, suivi de fin d'année ;
3. traiter les **plaintes** venues du site public ;
4. décider des **désactivations** d'OEV.

Le **responsable DGFE** dispose en plus de la consultation des comptes utilisateurs.

![Tableau de bord du niveau central](captures/dgfe-00-tableau-de-bord.jpg)

### Tout ce que vous pouvez faire

| Fonctionnalité | Menu | Section |
|---|---|---|
| Intégrer un OEV, demander un complément, rejeter | Intégration des OEV | 1 |
| Créer, modifier, désactiver ou supprimer un parrain ; gérer ses engagements et conventions | Parrains → Répertoire | 2 |
| Enregistrer, modifier, supprimer ou importer les appuis des partenaires (tout le pays) | Parrains → Appuis enregistrés | 2 |
| Créer, modifier ou supprimer une session ; session de rattrapage | Sessions | 3.1 |
| Répartir les quotas régionaux | Sessions → Quotas | 3.2 |
| Sélectionner les OEV, ajuster les frais, retirer un OEV, valider la liste définitive | Sessions → Sélection des OEV | 3.3 |
| Passer en paiement, enregistrer ou annuler la réception des fonds, exporter, clôturer | Sessions → Paiement | 3.4 à 3.6 |
| Renseigner le suivi de fin d'année ; piloter et extraire | Suivi des parrainés, Pilotage | 3.7 |
| Traiter les plaintes | Gestion de plainte | 4 |
| Décider des désactivations, désactiver ou réactiver un OEV | Liste des OEV → OEV sortants | 5 |
| Consulter les comptes utilisateurs (responsable DGFE) | Gestion utilisateur | 6 |
| Filtrer et extraire les dossiers | Filtrage et extraction | [Prise en main](00-prise-en-main.md) |

## 1. Intégrer les OEV

Menu **Intégration des OEV** : les dossiers validés par les DR attendent votre décision. Cliquez
sur un dossier (repère 1).

![Dossiers à intégrer](captures/dgfe-01-integration-liste.jpg)

Après examen de la fiche et des pièces, trois décisions sont possibles :

![Décisions du niveau central](captures/dgfe-02-fiche-a-integrer.jpg)

| Repère | Bouton | Effet |
|---|---|---|
| 1 | **Intégrer comme OEV** | L'enfant devient OEV et reçoit son code (ex. OEV-2026-0101). |
| 2 | **Demander un complément** | Le dossier retourne au DR avec votre demande. |
| 3 | **Rejeter** | Rejet **définitif**, avec motif. |

### Intégrer

Cliquez sur **Intégrer comme OEV** et confirmez.

![Confirmation de l'intégration](captures/dgfe-03-confirmer-integration.jpg)

La notification (repère 1) indique le **code OEV** attribué, qui figure désormais sur la fiche.

![OEV intégré](captures/dgfe-04-oev-integre.jpg)

### Demander un complément

1. Cliquez sur **Demander un complément**.
2. Décrivez précisément ce qui est attendu (repère 1), puis **Envoyer la demande au DR**
   (repère 2).

![Demande de complément](captures/dgfe-05-demande-complement.jpg)

Le DR complète lui-même le dossier puis vous le renvoie, ou le retourne au DP si seul celui-ci
peut répondre.

## 2. Répertoire des parrains

Menu **Parrains** → onglet **Répertoire des parrains**.

### Ajouter un parrain

1. Cliquez sur **Nouveau parrain**.
2. Choisissez le **type** (repère 1 : ONG, association, entreprise, institution, particulier) et
   saisissez le **nom ou la raison sociale** (repère 2), puis le contact.
3. Enregistrez.

![Nouveau parrain](captures/dgfe-10-nouveau-parrain.jpg)

### Enregistrer un engagement

Sur la fiche du parrain, ajoutez ses **engagements** : date, durée, nombre d'OEV prévus, montant,
**natures d'appui** couvertes (repère 1) et la **convention** signée (repère 2 : PDF, Word ou
image, 5 Mo au plus).

![Engagement d'un parrain](captures/dgfe-11-engagement.jpg)

![Fiche du parrain](captures/dgfe-12-fiche-parrain.jpg)

### Gérer un parrain

La fiche d'un parrain présente ses coordonnées, ses appuis par année et ses engagements.

![Fiche d'un parrain](captures/dgfe-36-fiche-parrain-actions.jpg)

| Repère | Action |
|---|---|
| 1 | **Modifier** : coordonnées, type, et l'interrupteur **Parrain actif**. |
| 2 | **Ses appuis** : liste des appuis enregistrés pour ce parrain. |
| 3 | **Convention** : télécharger la convention jointe à l'engagement. |
| 4 | **Supprimer l'engagement** (après confirmation). |

Un parrain qui cesse son soutien se **désactive** (interrupteur « Parrain actif », repère 1
ci-dessous) : il n'est plus proposé pour de nouveaux appuis, mais son historique est conservé. Le
bouton **Supprimer** n'apparaît que pour un parrain **sans aucun appui** (par exemple une fiche
créée par erreur).

![Modifier un parrain](captures/dgfe-37-modifier-parrain.jpg)

### Appuis des partenaires

L'onglet **Appuis enregistrés** liste les appuis directs des parrains aux OEV. Le niveau central
les enregistre pour tout le pays, les DP pour leur province : saisie unitaire, modification,
suppression d'un appui erroné et import Excel fonctionnent de la même façon (voir le [guide du DP](01-guide-dp.md), § 5).

## 3. Sessions de parrainage

Une session est le parrainage de l'État pour **une année scolaire et un type d'appui**. Son cycle :

**En cours** → **Validée** (liste définitive arrêtée) → **Paiement en cours** → **Clôturée**
(lecture seule).

### 3.1 Créer une session

Menu **Sessions** → **Nouvelle session** :

| Repère | Champ | Remarque |
|---|---|---|
| 1 | **Type d'appui** | Scolaire, formation professionnelle, ou les deux. Détermine les OEV éligibles. |
| 2 | **Enveloppe budgétaire** | Facultative à la création ; obligatoire pour répartir des quotas. Les OEV retenus ne la dépassent jamais. |
| 3 | **Plafond par bénéficiaire** | Montant maximal pris en charge par enfant (laisser vide : frais réels). |
| 4 | **Quotas par région** | Répartit l'enveloppe entre les régions. |

Une option permet aussi d'**exclure les OEV déjà appuyés** par un partenaire pour la même nature
d'appui. Une **session de rattrapage** se rattache à une session d'origine.

![Nouvelle session](captures/dgfe-13-nouvelle-session.jpg)

**Modifier une session** (bouton *Modifier* de la session) : la description et l'enveloppe restent
modifiables ; le plafond, les options et les quotas sont **figés** dès que la session est validée.

**Supprimer une session** (bouton *Supprimer*) : possible tant qu'elle est *En cours* ou
*Validée* ; sa sélection et ses quotas sont supprimés avec elle (le journal d'audit les conserve).
Au-delà, seul un administrateur peut la supprimer.

### 3.2 Répartir les quotas régionaux

Onglet **Quotas** de la session. Saisissez un montant par région, ou cliquez sur la proposition
**au prorata** (repère 1) du nombre d'OEV de chaque région.

![Onglet Quotas](captures/dgfe-14-quotas.jpg)

Vérifiez que le **total** ne dépasse pas l'enveloppe (repère 1), ajustez si besoin, puis
**Enregistrer les quotas** (repère 2). Une région à 0 n'a pas de quota.

![Quotas au prorata](captures/dgfe-15-quotas-prorata.jpg)

### 3.3 Sélectionner les OEV

Onglet **Sélection des OEV** → **Rechercher et ajouter des OEV**. Les OEV sont présentés **du
besoin le plus urgent au moins urgent**.

1. **Filtrez** : localité (repère 1, régions entières ou certaines provinces), priorité du cas,
   scolarité, sexe, âge, statut, vulnérabilité, handicap… Les filtres s'appliquent
   automatiquement.

![Filtre par localité](captures/dgfe-16-filtre-localite.jpg)

![Filtres de sélection](captures/dgfe-17-filtres-selection.jpg)

2. **Montants estimatifs** (repère 1) : pour les enfants non scolarisés d'âge scolaire (6 à 16 ans)
   à inscrire à l'école, ou en formation, indiquez le montant estimatif par enfant ; il est
   enregistré automatiquement. Pour les enfants scolarisés, ce sont les frais de scolarité de la
   fiche, dans la limite du plafond.

![Estimation du coût](captures/dgfe-18-estimation.jpg)

3. **Cochez** les OEV à retenir (repère 1) : les OEV éligibles sont cochés par défaut, les autres
   affichent le **motif** de leur inéligibilité (ex. « Non scolarisé et hors de l'âge scolaire »).
   Le bas de l'écran indique le coût des OEV cochés et le reste de l'enveloppe. Cliquez sur
   **Ajouter à la session** (repère 2).

![OEV éligibles](captures/dgfe-19-oev-eligibles.jpg)

> **Règle importante :** un ajout qui ferait dépasser l'enveloppe ou le **quota d'une région**
> est **refusé en entier**, avec le nom de la région en cause. Décochez des OEV de cette région ou
> affinez les filtres, puis recommencez.

4. La **Liste de la session** (repère 1) montre les OEV retenus et le montant retenu pour chacun
   (le plus petit des frais réels et du plafond ; le montant estimatif quand les frais manquent).
   Tant que la liste n'est pas validée, vous pouvez y **modifier les frais** d'un OEV ou le
   **retirer** de la sélection. Le bouton **Tout ajouter (N)** de la recherche ajoute en une fois
   tous les OEV éligibles correspondant aux filtres. Quand la liste est arrêtée, cliquez sur
   **Valider la liste définitive** (repère 2) et confirmez.

![Liste de la session](captures/dgfe-20-liste-session.jpg)

![Confirmation de la liste définitive](captures/dgfe-21-confirmer-validation.jpg)

La session passe à l'état **Validée** : le plafond, les options et les quotas sont figés.

### 3.4 Passer en paiement

Sur la session validée, cliquez sur **Passer en paiement** (repère 1) une fois l'extraction de
paiement transmise aux services financiers.

![Session validée](captures/dgfe-22-session-validee.jpg)

### 3.5 Suivre les paiements

Onglet **Paiement** : montant à verser, fonds reçus, reste à verser, **RIB manquants**. Les
établissements sont listés avec leur banque, leur RIB, le nombre d'OEV et le montant. Le
récapitulatif est aussi disponible **par région**.

![Onglet Paiement](captures/dgfe-23-paiements.jpg)

> Un OEV **sans établissement** sur sa fiche ne peut pas être payé : le bandeau jaune en indique
> le nombre. Faites compléter les fiches par les DP. La **banque et le RIB** d'un établissement se
> renseignent dans *Paramètres → Écoles et centres* (administrateur).

Lorsque les fonds sont parvenus à un établissement :

1. Cochez l'établissement (repère 1).
2. Indiquez la date de réception et, si vous l'avez, la **référence du virement** (repère 2).
3. Cliquez sur **Marquer comme reçus** (repère 3). En vue **par région**, le bouton **Toute la
   région a reçu** traite tous ses établissements d'un coup.

![Réception des fonds](captures/dgfe-24-marquer-recus.jpg)

![Paiement enregistré](captures/dgfe-25-paiement-enregistre.jpg)

**Annuler une réception** enregistrée par erreur : lien **Annuler** (repère 1) sous la mention
« Reçu le … » de l'établissement.

![Annuler une réception](captures/dgfe-39-annuler-reception.jpg)

**Vue par région** : le choix **Afficher par → Région** (repère 1) récapitule chaque région
(établissements payés, OEV, montant à verser, reçu, reste). Le bouton **Toute la région a reçu**
(repère 2) enregistre la réception pour tous ses établissements pas encore payés.

![Paiements par région](captures/dgfe-38-paiements-region.jpg)

**Exporter (Excel)** produit le fichier de paiement ; choisissez les feuilles et les colonnes à
inclure.

![Export du paiement](captures/dgfe-26-export-paiement.jpg)

### 3.6 Clôturer la session

Quand tous les paiements sont faits, cliquez sur **Clôturer la session** (en haut de la session) et
confirmez : elle passe en **lecture seule**. Seul un administrateur peut ramener une session à un
état antérieur, avec un motif.

### 3.7 Suivi de fin d'année et pilotage

- **Suivi des parrainés** : résultat de l'année et recommandation de chaque OEV retenu, renseignés
  par les DP et par vous (voir le [guide du DP](01-guide-dp.md), § 6).
- **Pilotage → Tableau de bord** : pour une année (et, au choix, une session, un type d'appui, un
  sexe, une région) : enveloppe, montant engagé et taux de consommation ; **couverture** (OEV
  éligibles, bénéficiaires de l'État, appuyés par un partenaire) ; **profil des OEV appuyés** (âge,
  cycle ou filière, principales vulnérabilités) ; partenaires et natures d'appui ; **résultats**
  (réussite, redoublement, abandon).
- **Pilotage → Extractions** : liste de paiement d'une session, liste des OEV appuyés par un
  parrain. Les extractions sont tracées dans le journal d'audit.

![Pilotage](captures/dgfe-32-pilotage.jpg)

![Extractions du pilotage](captures/dgfe-33-pilotage-extractions.jpg)

## 4. Traiter les plaintes

Menu **Gestion de plainte** : les plaintes et avis déposés sur le site public (contribution,
mécontentement, reconnaissance, appréciation), anonymes ou non.

![Liste des plaintes](captures/dgfe-30-plaintes.jpg)

Ouvrez une plainte : message, lieu, coordonnées du plaignant s'il les a laissées. Faites-la
avancer avec **Marquer en cours** (repère 1) puis **Marquer comme traitée** (repère 2) ; une
plainte traitée peut être rouverte.

![Fiche d'une plainte](captures/dgfe-31-plainte-fiche.jpg)

Dans la liste, les onglets **Toutes / Nouvelle / En cours / Traitée** (repère 1) filtrent par
statut et le champ de recherche (repère 2) retrouve une plainte par référence, mot-clé ou lieu.
Les compteurs du haut indiquent les plaintes nouvelles à prendre en charge.

![Filtres des plaintes](captures/dgfe-40-plaintes-filtres.jpg)

> Une plainte signalant une **demande d'argent** pour un dossier doit être remontée sans délai à
> la hiérarchie : toutes les démarches du programme sont gratuites.

## 5. Désactivations d'OEV

Menu **Liste des OEV** → onglet **OEV sortants** → **Demandes en attente** (repère 1) : les
demandes des DP (décès, majorité, sortie de la vulnérabilité, perdu de vue). Ouvrez une demande
(repère 2).

![Demandes de désactivation](captures/dgfe-34-oev-sortants.jpg)

- **Valider la désactivation** (repère 1) : l'OEV ne bénéficie plus d'aucune aide.
- **Refuser la demande** (repère 2) : indiquez le motif, transmis au DP.

![Décision sur une désactivation](captures/dgfe-35-decision-desactivation.jpg)

Vous pouvez aussi :

- **désactiver directement** un OEV depuis sa fiche (bouton *Désactiver l'OEV*, motif
  obligatoire) : la désactivation est immédiate ;
- **réactiver** un OEV désactivé par erreur : onglet *Désactivés*, ouvrir la fiche, **Réactiver**,
  avec le motif de la réactivation.

## 6. Responsable DGFE : consulter les comptes

Le responsable DGFE consulte la liste des comptes utilisateurs (nom, rôle, rattachement, état).
La création et la modification des comptes relèvent de l'administrateur.

![Liste des utilisateurs](captures/resp-01-utilisateurs.jpg)
