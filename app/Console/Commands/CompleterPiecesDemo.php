<?php

namespace App\Console\Commands;

use App\Models\Oev;
use App\Support\PiecesDeDemonstration;
use Illuminate\Console\Command;

/**
 * Données de démonstration : joint des pièces fictives (PDF « DOCUMENT FICTIF ») aux dossiers déjà transmis
 * (soumis, validés, en complément, intégrés) dont des pièces exigées manquent. Jamais en production.
 *
 *   php artisan oev:demo-completer-pieces --simuler   (affiche seulement ce qui serait fait)
 *   php artisan oev:demo-completer-pieces             (demande confirmation)
 */
class CompleterPiecesDemo extends Command
{
    protected $signature = 'oev:demo-completer-pieces {--simuler : N’ajoute rien, affiche seulement les dossiers concernés} {--force : Sans demande de confirmation}';

    protected $description = 'Démonstration : joint des pièces fictives aux dossiers transmis incomplets (jamais en production)';

    public function handle(): int
    {
        if ($this->laravel->environment('production')) {
            $this->error('Refusé : cette commande ajoute des pièces fictives, elle ne s’exécute jamais en production.');

            return self::FAILURE;
        }

        $transmis = [Oev::ETAT_SOUMIS, Oev::ETAT_VALIDE, Oev::ETAT_COMPLEMENT, Oev::ETAT_INTEGRE];
        $incomplets = Oev::with('documents:id,oev_id,type')->whereIn('statut_dossier', $transmis)->get()
            ->reject(fn (Oev $oev) => $oev->estComplet())->values();

        $base = config('database.connections.' . config('database.default') . '.database');
        $this->info("Base : {$base} — {$incomplets->count()} dossier(s) transmis incomplet(s).");
        foreach ($incomplets->countBy('statut_dossier') as $etat => $nombre) {
            $this->line('  · ' . (Oev::ETATS[$etat] ?? $etat) . " : {$nombre}");
        }
        if ($incomplets->isEmpty() || $this->option('simuler')) {
            return self::SUCCESS;
        }
        if (! $this->option('force') && ! $this->confirm('Joindre des pièces fictives (« DOCUMENT FICTIF ») à ces dossiers ?')) {
            $this->line('Rien n’a été modifié.');

            return self::SUCCESS;
        }

        $pieces = $incomplets->sum(fn (Oev $oev) => PiecesDeDemonstration::completer($oev));
        $this->info("{$pieces} pièce(s) fictive(s) jointe(s) à {$incomplets->count()} dossier(s).");

        return self::SUCCESS;
    }
}
