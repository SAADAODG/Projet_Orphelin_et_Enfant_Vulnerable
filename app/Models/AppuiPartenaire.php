<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Appui d'un parrain à un OEV pendant une année scolaire. Enregistré par la DGFE (liste d'OEV remise au
 * parrain) ; le DP ou le DR de la zone constate ensuite que l'enfant l'a bien reçu.
 */
class AppuiPartenaire extends Model
{
    protected $table = 'appuis_partenaires';

    /** Constat de remise fait par le DP ou le DR (null : à vérifier). */
    public const RECU = 'recu';
    public const RECU_EN_PARTIE = 'partiel';
    public const NON_RECU = 'non_recu';

    public const CONSTATS = [
        self::RECU => 'Reçu',
        self::RECU_EN_PARTIE => 'Reçu en partie',
        self::NON_RECU => 'Non reçu',
    ];

    public const COULEURS_CONSTAT = [
        self::RECU => 'success',
        self::RECU_EN_PARTIE => 'warning',
        self::NON_RECU => 'danger',
    ];

    protected $fillable = [
        'oev_id', 'parrain_id', 'liste_parrain_id', 'annee', 'nature_appui_id', 'nature_precision', 'montant', 'date_debut', 'date_fin',
        'observations', 'motif_doublon', 'created_by', 'updated_by',
        'constat', 'constate_le', 'constate_par', 'constat_observation', 'relance_le', 'relance_par',
    ];

    protected function casts(): array
    {
        return [
            'montant' => 'integer',
            'date_debut' => 'date',
            'date_fin' => 'date',
            'constate_le' => 'date',
            'relance_le' => 'date',
        ];
    }

    public function oev(): BelongsTo
    {
        return $this->belongsTo(Oev::class);
    }

    public function parrain(): BelongsTo
    {
        return $this->belongsTo(Parrain::class);
    }

    public function nature(): BelongsTo
    {
        return $this->belongsTo(NatureAppui::class, 'nature_appui_id');
    }

    /** Agent de la DGFE qui a relancé le parrain après un constat « Non reçu ». */
    public function relancePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'relance_par');
    }

    /** Liste d'OEV remise au parrain qui a enregistré cet appui. */
    public function liste(): BelongsTo
    {
        return $this->belongsTo(ListeParrain::class, 'liste_parrain_id');
    }

    /** Auteur du constat de remise (DP ou DR). */
    public function constatePar(): BelongsTo
    {
        return $this->belongsTo(User::class, 'constate_par');
    }

    /**
     * Appuis qui comptent pour l'enfant : tous, sauf ceux constatés « Non reçu ». Un appui non reçu ne l'exclut plus
     * des listes (autre parrain, session de l'État) ni du contrôle des doublons : l'enfant peut être aidé autrement.
     */
    public function scopeEffectifs(Builder $query): Builder
    {
        return $query->where(fn ($q) => $q->whereNull('appuis_partenaires.constat')->orWhere('appuis_partenaires.constat', '<>', self::NON_RECU));
    }

    /** Non reçus dont le parrain n'a pas encore été relancé par la DGFE (pastille du menu). */
    public function scopeARelancer(Builder $query): Builder
    {
        return $query->where('constat', self::NON_RECU)->whereNull('relance_le');
    }

    /** Appuis des OEV de la zone de l'utilisateur : sa province (DP), sa région (DR), tout le pays (central). */
    public function scopeDansLePerimetreDe(Builder $query, User $utilisateur): Builder
    {
        return $query->whereHas('oev', fn ($q) => $q->dansLePerimetreDe($utilisateur));
    }

    public function libelleNature(): string
    {
        $libelle = $this->nature?->libelle ?? '—';

        return $this->nature_precision ? "{$libelle} ({$this->nature_precision})" : $libelle;
    }
}
