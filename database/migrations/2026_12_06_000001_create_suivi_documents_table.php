<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Pièces annuelles d'un OEV parrainé, jointes au suivi de fin d'année (certificat de scolarité, bulletin, fiche des
 * frais) : rangées par suivi, donc par année, sans écraser les pièces du dossier initial.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('suivi_documents', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('suivi_parrainage_id')->constrained('suivis_parrainage')->cascadeOnDelete();
            $table->string('type', 40);
            $table->string('chemin');
            $table->string('nom_original');
            $table->string('mime_type', 100)->nullable();
            $table->unsignedBigInteger('taille')->default(0);
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['suivi_parrainage_id', 'type']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('suivi_documents');
    }
};
