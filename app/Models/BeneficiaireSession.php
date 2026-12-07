<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * OEV retenu sur la liste d'une session de parrainage (module « Sélection »), avec l'établissement à payer
 * (figé à la validation de la liste). Il n'y a pas de liste d'attente.
 */
class BeneficiaireSession extends Model
{
    public const RETENU = 'retenu';

    /**
     * Retenu mais pas payé à la clôture de la session (son établissement n'a pas reçu les fonds) : reversé, il ne
     * compte plus comme financé et peut être retenu par une session ultérieure.
     */
    public const REPORTE = 'reporte';

    protected $table = 'beneficiaires_session';

    protected $fillable = [
        'session_parrainage_id', 'oev_id', 'type_appui', 'statut', 'score', 'region_id', 'etablissement_id',
        'frais_reels', 'frais_estimes', 'montant_retenu', 'derogation', 'created_by',
    ];

    protected function casts(): array
    {
        return [
            'frais_estimes' => 'boolean',
            'score' => 'integer',
            'frais_reels' => 'integer',
            'montant_retenu' => 'integer',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(SessionParrainage::class, 'session_parrainage_id');
    }

    public function oev(): BelongsTo
    {
        return $this->belongsTo(Oev::class);
    }

    /** Suivi de fin d'année (OEV retenu sur une liste définitive). */
    public function suivi(): HasOne
    {
        return $this->hasOne(SuiviParrainage::class, 'beneficiaire_session_id');
    }

    /**
     * Parrainés : retenus sur la liste définitive d'une session validée (ou au-delà), qui doivent avoir un suivi.
     */
    public function scopeParraines(Builder $query): Builder
    {
        return $query->retenus()->whereHas('session', fn ($q) => $q->where('etat', '!=', SessionParrainage::ETAT_EN_COURS));
    }

    /** École ou centre de formation payé pour ce bénéficiaire. */
    public function etablissement(): BelongsTo
    {
        return $this->belongsTo(Ecole::class, 'etablissement_id');
    }

    public function region(): BelongsTo
    {
        return $this->belongsTo(Region::class);
    }

    /** Établissement payé : la réception des fonds est enregistrée pour cet établissement dans cette session. */
    public function scopePayes(Builder $query): Builder
    {
        return $query->whereExists($this->paiementRecu());
    }

    /** Établissement pas (encore) payé, ou OEV sans établissement. */
    public function scopeNonPayes(Builder $query): Builder
    {
        return $query->whereNotExists($this->paiementRecu());
    }

    public function estPaye(): bool
    {
        return $this->etablissement_id !== null && PaiementEtablissement::where('session_parrainage_id', $this->session_parrainage_id)
            ->where('etablissement_id', $this->etablissement_id)->exists();
    }

    private function paiementRecu(): \Closure
    {
        return fn ($q) => $q->selectRaw('1')->from('paiements_etablissement as pe')
            ->whereColumn('pe.session_parrainage_id', 'beneficiaires_session.session_parrainage_id')
            ->whereColumn('pe.etablissement_id', 'beneficiaires_session.etablissement_id');
    }

    public function scopeRetenus(Builder $query): Builder
    {
        return $query->where($query->qualifyColumn('statut'), self::RETENU);
    }

    /**
     * Montant retenu : le plus petit des frais réels et du plafond ; le plafond quand les frais manquent.
     * Session sans plafond : les frais réels (0 s'ils manquent).
     */
    public static function montantPour(?int $frais, ?int $plafond): int
    {
        return match (true) {
            $frais === null => $plafond ?? 0,
            $plafond === null => $frais,
            default => min($frais, $plafond),
        };
    }
}
