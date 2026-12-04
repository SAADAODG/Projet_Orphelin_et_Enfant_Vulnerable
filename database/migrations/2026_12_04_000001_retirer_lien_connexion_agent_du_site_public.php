<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Le site public ne signale pas l'espace agents : retrait du lien « Connexion Agent » (/login)
 * des liens rapides du pied de page, créé par l'ancien QuickLinkSeeder. Seuls les liens qui
 * pointent vers la page de connexion sont concernés.
 */
return new class extends Migration
{
    private const ADRESSES = ['/login', 'login', '/admin', '/admin/login'];

    public function up(): void
    {
        DB::table('quick_links')
            ->where(function ($q) {
                $q->whereIn('url', self::ADRESSES)->orWhere('url', 'like', '%/login');
            })
            ->delete();
    }

    public function down(): void
    {
        // Retrait volontaire : pas de restauration du lien.
    }
};
