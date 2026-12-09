<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Parrain : partenaire qui appuie directement des OEV (les sessions de parrainage sont financées par l'État).
 * L'État lui-même est un parrain unique (type « etat », créé d'office) quand il remet un appui ponctuel à
 * certains OEV (ex. kits scolaires) : il n'a ni protocole ni convention, et ne se supprime pas.
 * L'accord signé avec un parrain dépend de son type : « engagement » pour un particulier, « protocole d'entente
 * ou convention de partenariat » pour une ONG, une association, une entreprise ou une institution.
 */
class Parrain extends Model
{
    public const TYPE_ETAT = 'etat';
    public const TYPE_PARTICULIER = 'particulier';

    public const TYPES = [
        'ong' => 'ONG',
        'association' => 'Association',
        'entreprise' => 'Entreprise',
        'institution' => 'Institution',
        self::TYPE_PARTICULIER => 'Particulier',
        self::TYPE_ETAT => 'État',
    ];

    /** Types proposés à la création d'un parrain (l'État existe déjà, en un seul exemplaire). */
    public const TYPES_SAISIE = [
        'ong' => 'ONG',
        'association' => 'Association',
        'entreprise' => 'Entreprise',
        'institution' => 'Institution',
        self::TYPE_PARTICULIER => 'Particulier',
    ];

    public const NOM_ETAT = 'État burkinabè';

    protected $fillable = [
        'type', 'nom', 'contact_nom', 'telephone', 'email', 'adresse', 'actif', 'created_by', 'updated_by',
    ];

    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }

    public function engagements(): HasMany
    {
        return $this->hasMany(EngagementParrain::class)->latest('date_engagement');
    }

    public function appuis(): HasMany
    {
        return $this->hasMany(AppuiPartenaire::class);
    }

    public function createur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function scopeActifs(Builder $query): Builder
    {
        return $query->where('actif', true);
    }

    public function libelleType(): string
    {
        return self::TYPES[$this->type] ?? $this->type;
    }

    public function estEtat(): bool
    {
        return $this->type === self::TYPE_ETAT;
    }

    /** Le parrain « État » (créé d'office par la migration, recréé au besoin). */
    public static function etat(): self
    {
        return static::firstOrCreate(['type' => self::TYPE_ETAT], ['nom' => self::NOM_ETAT, 'actif' => true]);
    }

    /** L'État n'a ni protocole ni convention. */
    public function aDesAccords(): bool
    {
        return ! $this->estEtat();
    }

    /**
     * Libellés de l'accord signé, selon le type : [titre, pluriel, avec article].
     * Particulier : « Engagement » ; organisation : « Protocole d'entente ou convention de partenariat ».
     */
    public function accord(): array
    {
        return $this->type === self::TYPE_PARTICULIER
            ? ['titre' => 'Engagement', 'pluriel' => 'Engagements', 'article' => 'l’engagement', 'un' => 'un engagement', 'court' => 'engagement']
            : ['titre' => 'Protocole d’entente ou convention de partenariat', 'pluriel' => 'Protocoles d’entente et conventions de partenariat',
                'article' => 'le protocole d’entente ou la convention de partenariat', 'un' => 'un protocole ou une convention', 'court' => 'protocole ou convention'];
    }

    /** Un parrain qui a des appuis se désactive, il ne se supprime pas ; l'État ne se supprime jamais. */
    public function estSupprimable(): bool
    {
        return ! $this->estEtat() && ! $this->appuis()->exists();
    }
}
