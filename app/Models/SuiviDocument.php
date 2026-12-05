<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Pièce annuelle jointe au suivi de fin d'année d'un OEV parrainé (voir SuiviParrainage::PIECES). */
#[Fillable(['suivi_parrainage_id', 'type', 'chemin', 'nom_original', 'mime_type', 'taille', 'uploaded_by'])]
class SuiviDocument extends Model
{
    protected $table = 'suivi_documents';

    public function suivi(): BelongsTo
    {
        return $this->belongsTo(SuiviParrainage::class, 'suivi_parrainage_id');
    }

    public function libelle(): string
    {
        return SuiviParrainage::PIECES[$this->type] ?? $this->type;
    }
}
