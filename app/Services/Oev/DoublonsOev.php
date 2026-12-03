<?php

namespace App\Services\Oev;

use App\Models\Oev;
use Illuminate\Support\Collection;

/**
 * Contrôle des doublons à l'enregistrement d'un dossier enfant : un dossier existant (non rejeté, dans tout le
 * pays) porte les mêmes nom et prénom(s) et, en plus, la même date de naissance, ou le même nom de mère, ou le
 * même nom de père. Le DP voit ces dossiers et confirme, avec un motif, qu'il s'agit d'un autre enfant
 * (homonyme) ; sans confirmation, le dossier n'est pas enregistré.
 *
 * Comparaison sans tenir compte de la casse ni des espaces autour des noms.
 */
class DoublonsOev
{
    /**
     * @param  array  $donnees  saisie validée du formulaire (nom, prenom, date_naissance, mere_nom, pere_nom)
     * @return Collection<int, Oev>
     */
    public function semblables(array $donnees, ?int $saufId = null): Collection
    {
        $texte = fn ($v) => mb_strtolower(trim((string) $v));
        if ($texte($donnees['nom'] ?? '') === '' || $texte($donnees['prenom'] ?? '') === '') {
            return collect();
        }

        return Oev::query()
            ->with('province')
            ->where('statut_dossier', '!=', Oev::ETAT_REJETE)
            ->when($saufId, fn ($q, $id) => $q->whereKeyNot($id))
            ->whereRaw('LOWER(TRIM(nom)) = ?', [$texte($donnees['nom'])])
            ->whereRaw('LOWER(TRIM(prenom)) = ?', [$texte($donnees['prenom'])])
            ->where(function ($q) use ($donnees, $texte) {
                $q->whereDate('date_naissance', (string) ($donnees['date_naissance'] ?? '0001-01-01'));
                foreach (['mere_nom', 'pere_nom'] as $parent) {
                    if ($texte($donnees[$parent] ?? '') !== '') {
                        $q->orWhereRaw("LOWER(TRIM({$parent})) = ?", [$texte($donnees[$parent])]);
                    }
                }
            })
            ->orderBy('id')
            ->limit(10)
            ->get();
    }

    /** Ligne lisible d'un dossier semblable (sans autre donnée personnelle que celles déjà saisies). */
    public static function libelle(Oev $oev): string
    {
        return $oev->reference() . ' — ' . $oev->nomComplet()
            . ($oev->date_naissance ? ', né(e) le ' . $oev->date_naissance->format('d/m/Y') : '')
            . ($oev->mere_nom ? ', mère ' . $oev->mere_nom : '')
            . ($oev->pere_nom ? ', père ' . $oev->pere_nom : '')
            . ' — ' . ($oev->province?->nom ?? 'province non renseignée') . ' · ' . $oev->libelleEtat();
    }
}
