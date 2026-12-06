<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Liste d'OEV remise à un parrain : téléchargée par la DGFE, elle enregistre un appui par OEV et par nature.
 * Gardée pour être retéléchargée à l'identique (mêmes OEV, mêmes données) sans créer de nouvel appui.
 */
class ListeParrain extends Model
{
    protected $table = 'listes_parrain';

    protected $fillable = ['parrain_id', 'annee', 'natures', 'montant', 'donnees', 'nombre_oev', 'created_by'];

    protected function casts(): array
    {
        return [
            'natures' => 'array',
            'donnees' => 'array',
            'montant' => 'integer',
            'nombre_oev' => 'integer',
        ];
    }

    public function parrain(): BelongsTo
    {
        return $this->belongsTo(Parrain::class);
    }

    public function appuis(): HasMany
    {
        return $this->hasMany(AppuiPartenaire::class);
    }

    public function auteur(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    /** Natures d'appui de la liste, dans l'ordre du référentiel. */
    public function naturesAppui(): Collection
    {
        return NatureAppui::whereIn('id', $this->natures ?? [])->orderBy('ordre')->get();
    }
}
