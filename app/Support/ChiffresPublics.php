<?php

namespace App\Support;

use App\Models\BeneficiaireSession;
use App\Models\Oev;
use App\Models\Parrain;
use App\Models\Province;
use Illuminate\Support\Facades\Cache;

/**
 * Chiffres clés du programme affichés sur l'accueil public (volet « Impact »).
 *
 * Uniquement des totaux nationaux, jamais de détail par localité fine : aucun enfant ne peut être
 * identifié. Mis en cache une heure pour que l'accueil public ne relance pas ces comptages à chaque
 * visite.
 */
class ChiffresPublics
{
    public const CLE_CACHE = 'accueil.chiffres-publics';

    public const DUREE_CACHE = 3600;

    /**
     * @return array{indicateurs: list<array{valeur: string, libelle: string}>, date: string}
     */
    public static function actuels(): array
    {
        return Cache::remember(self::CLE_CACHE, self::DUREE_CACHE, fn () => self::calculer());
    }

    /**
     * @return array{indicateurs: list<array{valeur: string, libelle: string}>, date: string}
     */
    public static function calculer(): array
    {
        $accompagnes = Oev::beneficiaires()->count();
        $provincesCouvertes = Oev::beneficiaires()->whereNotNull('province_id')->distinct()->count('province_id');
        $parraines = BeneficiaireSession::parraines()->distinct()->count('oev_id');
        // Parrains et partenaires : l'État (parrain de ses appuis ponctuels) n'en fait pas partie
        $parrains = Parrain::where('actif', true)->where('type', '!=', Parrain::TYPE_ETAT)->count();

        $indicateurs = array_values(array_filter([
            ['nombre' => $accompagnes, 'libelle' => 'Enfants accompagnés'],
            ['nombre' => $parraines, 'libelle' => 'Enfants parrainés'],
            ['nombre' => $provincesCouvertes, 'libelle' => 'Provinces couvertes sur '.Province::count()],
            ['nombre' => $parrains, 'libelle' => 'Parrains et partenaires'],
        ], fn (array $i) => $i['nombre'] > 0));

        return [
            // Un indicateur à zéro n'est pas affiché ; sans aucun chiffre, le volet est masqué.
            'indicateurs' => array_map(fn (array $i) => [
                'valeur' => Montant::nombre($i['nombre']),
                'libelle' => $i['libelle'],
            ], $indicateurs),
            'date' => now()->locale('fr')->isoFormat('D MMMM YYYY'),
        ];
    }
}
