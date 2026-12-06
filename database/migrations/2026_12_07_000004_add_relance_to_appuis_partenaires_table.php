<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Appui constaté « Non reçu » : la DGFE relance le parrain et l'indique (date, auteur). Tant qu'elle ne l'a pas fait,
 * l'appui est compté dans la pastille rouge de son menu.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appuis_partenaires', function (Blueprint $table) {
            $table->date('relance_le')->nullable()->after('constat_observation');
            $table->foreignId('relance_par')->nullable()->after('relance_le')->constrained('users')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('appuis_partenaires', function (Blueprint $table) {
            $table->dropConstrainedForeignId('relance_par');
            $table->dropColumn('relance_le');
        });
    }
};
