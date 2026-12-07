<?php

namespace App\Services\Parrainage;

use App\Http\Controllers\PaiementSessionController;
use App\Models\BeneficiaireSession;
use App\Models\SessionParrainage;
use App\Models\User;
use App\Support\Perimetre;
use App\Support\Permissions;

/**
 * Marche à suivre d'une session de parrainage, en 4 étapes (paramétrer, sélectionner, payer, suivre et clôturer) :
 * chaque étape est faite, en cours
 * (la prochaine à réaliser) ou à venir, avec un lien vers l'écran où la réaliser selon le rôle de l'utilisateur.
 * Les chiffres (établissements, RIB, paiements, suivis) sont ceux de la zone de l'utilisateur.
 */
final class EtapesSession
{
    public const FAITE = 'faite';
    public const COURANTE = 'courante';
    public const A_VENIR = 'a_venir';

    public function __construct(private readonly PaiementsParrainage $paiements)
    {
    }

    /**
     * @return array<int, array{titre: string, icone: string, texte: string, etat: string, lien: array{0: string, 1: string}|null}>
     */
    public function pour(SessionParrainage $session, User $utilisateur): array
    {
        $etat = $session->etat;
        $gere = $utilisateur->can(Permissions::GERER_SESSIONS_PARRAINAGE);
        $listeArretee = $etat !== SessionParrainage::ETAT_EN_COURS;
        $enPaiement = in_array($etat, [SessionParrainage::ETAT_PAIEMENT, SessionParrainage::ETAT_CLOTUREE], true);
        $zone = Perimetre::pour($utilisateur);

        $t = $listeArretee ? $this->paiements->totaux($session, $zone) : null;
        $aCompleter = $t ? (int) $t->sans_etablissement + (int) $t->rib_manquants : 0;
        $etablissements = (int) ($t->nombre_etablissements ?? 0);
        $payes = (int) ($t->etablissements_payes ?? 0);

        $retenus = BeneficiaireSession::retenus()->where('session_parrainage_id', $session->id)->whereHas('oev', fn ($q) => $zone->appliquer($q));
        $nbRetenus = (clone $retenus)->count();
        // Suivi de fin d'année : les OEV dont l'établissement a reçu les fonds
        $sansSuivi = $listeArretee ? (clone $retenus)->payes()->doesntHave('suivi')->count() : $nbRetenus;

        $voirPaiement = PaiementSessionController::peutConsulter($utilisateur);
        $completeListes = $utilisateur->canAny([Permissions::VALIDER_DOSSIERS, Permissions::CONSTITUER_DOSSIERS]);
        $suivre = $utilisateur->can(Permissions::SUIVRE_PARRAINAGES);

        $etapes = [
            [
                'titre' => 'Paramétrer la session',
                'texte' => 'Enveloppe, plafond par bénéficiaire, type d’appui' . ($session->quotas_actifs ? ', quotas par région.' : '.'),
                'fait' => true,
                'lien' => $gere && $session->estModifiable() ? [route('parrainage.sessions.edit', $session), 'Modifier les paramètres'] : null,
            ],
            [
                'titre' => 'Sélection des OEV et liste définitive',
                'texte' => match (true) {
                    $listeArretee => "Liste définitive arrêtée : {$nbRetenus} OEV retenus.",
                    // Quotas par région : la liste se propose automatiquement une fois les quotas enregistrés
                    $session->quotas_actifs && $nbRetenus === 0 => $session->quotas()->exists()
                        ? 'Proposez la liste selon les quotas, vérifiez-la, puis validez-la.'
                        : 'Enregistrez les quotas par région, puis proposez la liste selon les quotas.',
                    default => "{$nbRetenus} OEV retenus ; validez la liste quand elle est complète.",
                },
                'fait' => $listeArretee,
                'lien' => match (true) {
                    $gere && ! $listeArretee && $session->quotas_actifs && $session->quotas()->doesntExist()
                        => [route('parrainage.sessions.show', ['session' => $session, 'vue' => 'quotas']), 'Saisir les quotas'],
                    $gere && ! $listeArretee && $session->quotas_actifs && $nbRetenus === 0
                        => [route('parrainage.sessions.selection', $session), 'Proposer la liste'],
                    // Des OEV sont retenus : les vérifier, puis valider la liste
                    $gere && ! $listeArretee && $nbRetenus > 0
                        => [route('parrainage.sessions.selection', ['session' => $session, 'onglet' => 'liste']), 'Vérifier et valider la liste'],
                    default => [route('parrainage.sessions.selection', $session), $gere && ! $listeArretee ? 'Sélectionner les OEV' : 'Voir la sélection'],
                },
            ],
            [
                // Établissements et RIB, transmission aux services financiers, réception des fonds : une seule étape
                'titre' => 'Payer les établissements',
                'texte' => match (true) {
                    ! $listeArretee => 'Après la validation de la liste : établissements et RIB complétés par les DR, fichier de paiement transmis, réception des fonds.',
                    $aCompleter > 0 => "{$aCompleter} point(s) à compléter (OEV sans établissement, établissements sans RIB).",
                    ! $enPaiement => 'Établissements et RIB complets : transmettez le fichier de paiement aux services financiers.',
                    default => "{$payes} / {$etablissements} établissement(s) ont reçu les fonds.",
                },
                'fait' => $enPaiement && $aCompleter === 0 && $etablissements > 0 && $payes >= $etablissements,
                'lien' => match (true) {
                    ! $listeArretee => null,
                    $aCompleter > 0 && $completeListes => [route('parrainage.listes-validees', ['session' => $session->id]), 'Ouvrir les listes validées'],
                    $voirPaiement => [route('parrainage.sessions.paiements', $session), $aCompleter > 0 ? 'Voir les établissements' : ($enPaiement ? 'Enregistrer les réceptions' : 'Ouvrir le paiement')],
                    default => null,
                },
            ],
            [
                // Suivi de fin d'année puis clôture
                'titre' => 'Suivre les parrainés et clôturer',
                'texte' => match (true) {
                    $etat === SessionParrainage::ETAT_CLOTUREE => 'Session clôturée, en lecture seule.',
                    ! $listeArretee => 'Résultat de l’année et certificat de scolarité de chaque OEV parrainé, puis clôture de la session.',
                    $sansSuivi > 0 => "{$sansSuivi} suivi(s) à renseigner (résultat, certificat de scolarité), puis clôture de la session.",
                    default => 'Tous les suivis sont renseignés : la session peut être clôturée (lecture seule).',
                },
                'fait' => $etat === SessionParrainage::ETAT_CLOTUREE,
                'lien' => match (true) {
                    ! $listeArretee || $etat === SessionParrainage::ETAT_CLOTUREE => null,
                    $sansSuivi === 0 && $gere && $etat === SessionParrainage::ETAT_PAIEMENT => [route('parrainage.sessions.show', $session), 'Clôturer (fiche de la session)'],
                    default => [route('parrainage.suivis.index', ['annee' => $session->annee, 'session' => $session->id]), $suivre ? 'Renseigner les suivis' : 'Voir les suivis'],
                },
            ],
        ];

        // La prochaine étape : la première qui n'est pas faite
        $courante = collect($etapes)->search(fn ($e) => ! $e['fait']);

        $icones = ['bi-sliders', 'bi-people', 'bi-bank', 'bi-journal-check'];

        return array_map(fn ($e, $i) => [
            'titre' => $e['titre'],
            'icone' => $icones[$i] ?? 'bi-circle',
            'texte' => $e['texte'],
            'etat' => $e['fait'] ? self::FAITE : ($i === $courante ? self::COURANTE : self::A_VENIR),
            'lien' => $e['lien'],
        ], $etapes, array_keys($etapes));
    }
}
