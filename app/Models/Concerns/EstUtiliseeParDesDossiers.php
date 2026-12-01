<?php

namespace App\Models\Concerns;

use App\Models\Oev;
use App\Models\Plainte;
use Illuminate\Support\Facades\DB;

/**
 * Pour Region / Province / Commune : indique si la localité est référencée par une plainte,
 * un OEV (même supprimé logiquement) ou un signalement, auquel cas elle ne peut pas être
 * supprimée (clé étrangère en restrictOnDelete).
 *
 * Le module Signalements a été retiré de l'application, mais sa table et les signalements
 * déjà reçus restent en base : ils sont donc toujours vérifiés (lecture directe de la table).
 */
trait EstUtiliseeParDesDossiers
{
    public function estUtiliseeParDesDossiers(): bool
    {
        $colonne = $this->getForeignKey(); // region_id, province_id ou commune_id

        return DB::table('signalements')->where($colonne, $this->getKey())->exists()
            || Plainte::where($colonne, $this->getKey())->exists()
            || Oev::withTrashed()->where($colonne, $this->getKey())->exists();
    }
}
