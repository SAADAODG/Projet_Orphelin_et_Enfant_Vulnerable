<?php

namespace App\Support;

use App\Models\Oev;
use Illuminate\Support\Facades\Storage;

/**
 * Pièces fictives des dossiers de démonstration : un petit PDF « DOCUMENT FICTIF » par pièce exigée manquante.
 * Utilisé par OevDemoSeeder et par la commande oev:demo-completer-pieces (jamais en production).
 */
final class PiecesDeDemonstration
{
    /**
     * Joint au dossier chaque pièce exigée qui manque.
     *
     * @return int nombre de pièces ajoutées
     */
    public static function completer(Oev $oev): int
    {
        $presentes = $oev->documents()->pluck('type')->all();
        $ajoutees = 0;
        foreach ($oev->piecesRequises() as $type => $libelle) {
            if (in_array($type, $presentes, true)) {
                continue;
            }
            $chemin = "oevs/{$oev->id}/fictif-{$type}.pdf";
            $contenu = self::pdf($libelle);
            Storage::disk('local')->put($chemin, $contenu);
            $oev->documents()->create([
                'type' => $type,
                'chemin' => $chemin,
                'nom_original' => "{$type}-fictif.pdf",
                'mime_type' => 'application/pdf',
                'taille' => strlen($contenu),
            ]);
            $ajoutees++;
        }

        return $ajoutees;
    }

    /** PDF d'une page portant le nom de la pièce et la mention « DOCUMENT FICTIF ». */
    private static function pdf(string $libelle): string
    {
        // Texte en ASCII (police standard Helvetica, sans encodage) : accents et apostrophes typographiques retirés
        $texte = str_replace(['(', ')', '\\'], ['\\(', '\\)', '\\\\'], (string) iconv('UTF-8', 'ASCII//TRANSLIT', $libelle));
        $flux = "BT /F1 18 Tf 60 760 Td (DOCUMENT FICTIF - demonstration) Tj 0 -30 Td /F1 12 Tf ({$texte}) Tj ET";
        $objets = [
            '<< /Type /Catalog /Pages 2 0 R >>',
            '<< /Type /Pages /Kids [3 0 R] /Count 1 >>',
            '<< /Type /Page /Parent 2 0 R /MediaBox [0 0 595 842] /Contents 4 0 R /Resources << /Font << /F1 5 0 R >> >> >>',
            '<< /Length ' . strlen($flux) . " >>\nstream\n{$flux}\nendstream",
            '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica >>',
        ];
        $pdf = "%PDF-1.4\n";
        $positions = [];
        foreach ($objets as $i => $objet) {
            $positions[] = strlen($pdf);
            $pdf .= ($i + 1) . " 0 obj\n{$objet}\nendobj\n";
        }
        $xref = strlen($pdf);
        $pdf .= 'xref' . "\n0 " . (count($objets) + 1) . "\n0000000000 65535 f \n";
        foreach ($positions as $position) {
            $pdf .= sprintf("%010d 00000 n \n", $position);
        }

        return $pdf . 'trailer << /Size ' . (count($objets) + 1) . " /Root 1 0 R >>\nstartxref\n{$xref}\n%%EOF\n";
    }
}
