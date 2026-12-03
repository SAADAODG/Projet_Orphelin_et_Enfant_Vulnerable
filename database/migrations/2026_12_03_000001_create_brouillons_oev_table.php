<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Brouillons du formulaire « Constituer dossier enfant » : la saisie d'un DP, enregistrée à n'importe quelle
 * étape et reprise plus tard. Le dossier (table oevs) n'est créé qu'à l'enregistrement final, validé en entier ;
 * le brouillon est alors supprimé. Les pièces jointes ne sont pas conservées dans un brouillon.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('brouillons_oev', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
            $table->string('libelle', 255)->nullable()->comment('Nom et prénom(s) saisis, pour la liste des brouillons');
            $table->unsignedTinyInteger('etape')->default(1)->comment('Étape du formulaire où reprendre');
            $table->json('donnees')->comment('Saisie du formulaire (sans les fichiers)');
            $table->timestamps();

            $table->index(['user_id', 'updated_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('brouillons_oev');
    }
};
