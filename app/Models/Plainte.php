<?php

namespace App\Models;

use App\Models\Concerns\AppartientALocalite;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Str;

class Plainte extends Model
{
    use AppartientALocalite;

    // Une plainte n'est pas « traitée » : elle est reçue, puis lue (ouverte par un agent)
    public const NON_LUE = 'non_lue';
    public const LUE = 'lue';

    public const LECTURES = [
        self::NON_LUE => 'Non lues',
        self::LUE => 'Lues',
    ];

    // Nature des plaintes déposées par les usagers
    public const OBJETS = [
        'fraude' => "Fraude ou tentative d'arnaque",
        'abus' => 'Abus, mauvais traitement ou corruption',
        'confidentialite' => 'Atteinte à la confidentialité',
        'contestation' => 'Contestation liée à une demande',
        'autre' => 'Autre plainte',
    ];

    public const OBJETS_DESCRIPTIONS = [
        'fraude' => "Une personne demande de l'argent ou se fait passer pour un agent",
        'abus' => "Un enfant maltraité, un abus de pouvoir ou une demande de pot-de-vin",
        'confidentialite' => 'Des informations personnelles divulguées sans autorisation',
        'contestation' => 'Un désaccord sur une décision concernant une demande ou un dossier',
        'autre' => 'Toute autre situation à signaler',
    ];

    public const OBJETS_ICONES = [
        'fraude' => 'bi-exclamation-octagon',
        'abus' => 'bi-shield-exclamation',
        'confidentialite' => 'bi-incognito',
        'contestation' => 'bi-hand-index',
        'autre' => 'bi-chat-left-text',
    ];

    public const OBJETS_COULEURS = [
        'fraude' => 'danger',
        'abus' => 'danger',
        'confidentialite' => 'warning',
        'contestation' => 'info',
        'autre' => 'secondary',
    ];

    // Anciens motifs, conservés pour afficher les plaintes déjà enregistrées
    private const ANCIENS_OBJETS = [
        'contribution' => 'Contribution',
        'mecontentement' => 'Mécontentement',
        'reconnaissance' => 'Reconnaissance',
        'appreciation' => 'Appréciation',
    ];

    protected $fillable = [
        'reference',
        'objet',
        'description',
        'region_id',
        'province_id',
        'commune_id',
        'localite',
        'anonyme',
        'nom',
        'telephone',
        'email',
    ];

    protected function casts(): array
    {
        return [
            'anonyme' => 'boolean',
            'lu_at' => 'datetime',
        ];
    }

    /**
     * Génère une référence unique (ex : PL-2026-K7Q2ZP).
     */
    public static function genererReference(): string
    {
        do {
            $reference = 'PL-'.now()->year.'-'.Str::upper(Str::random(6));
        } while (static::where('reference', $reference)->exists());

        return $reference;
    }

    public function scopeNonLues(Builder $query): Builder
    {
        return $query->whereNull('lu_at');
    }

    public function scopeLues(Builder $query): Builder
    {
        return $query->whereNotNull('lu_at');
    }

    public function getObjetLibelleAttribute(): string
    {
        return self::OBJETS[$this->objet] ?? self::ANCIENS_OBJETS[$this->objet] ?? $this->objet;
    }

    public function getPeutEtreContacteAttribute(): bool
    {
        return filled($this->telephone) || filled($this->email);
    }
}
