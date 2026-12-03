<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Brouillon du formulaire « Constituer dossier enfant » : saisie enregistrée à une étape, reprise plus tard
 * par son auteur. Rien n'est vérifié à l'enregistrement d'un brouillon ; le dossier n'est créé (et vérifié en
 * entier) qu'à l'enregistrement final. Les pièces jointes ne sont pas conservées.
 */
class BrouillonOev extends Model
{
    protected $table = 'brouillons_oev';

    /** Taille maximale de la saisie enregistrée (JSON), pour éviter tout abus. */
    public const TAILLE_MAX_OCTETS = 65_535;

    protected $fillable = ['user_id', 'libelle', 'etape', 'donnees'];

    protected function casts(): array
    {
        return [
            'etape' => 'integer',
            'donnees' => 'array',
        ];
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'user_id');
    }

    public function appartientA(User $utilisateur): bool
    {
        return $this->user_id === $utilisateur->id;
    }
}
