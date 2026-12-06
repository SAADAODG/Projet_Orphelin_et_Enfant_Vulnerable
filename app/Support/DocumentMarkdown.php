<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Affiche un document Markdown du dossier docs/ (pages légales, documents internes).
 *
 * Les textes restent dans docs/ : les modifier suffit à mettre les pages à jour, sans toucher au
 * code. Le HTML brut des fichiers est retiré et les liens dangereux refusés : rien ne contourne
 * la CSP.
 */
class DocumentMarkdown
{
    /**
     * @param  string  $fichier  chemin relatif à docs/ (ex. « public/mentions-legales.md »)
     * @param  array<string, string|null>  $liens  nom de fichier .md cité dans le texte => URL de la page
     *                                             (null : document non accessible, le lien devient du texte simple)
     * @param  array<string, scalar>  $valeurs  {cle} du texte => valeur (ex. âge limite)
     * @param  string|null  $images  URL qui sert les images « captures/… » citées dans le texte
     */
    public function __construct(
        private readonly string $fichier,
        private readonly array $liens = [],
        private readonly array $valeurs = [],
        private readonly ?string $images = null,
    ) {}

    /** Le document entier en HTML, sans son titre « # » (affiché par la page). */
    public function html(): string
    {
        return $this->convertir($this->texte());
    }

    private function texte(): string
    {
        $texte = file_get_contents(base_path('docs/'.$this->fichier));

        // Commentaires d'édition <!-- … --> et titre principal retirés.
        $texte = preg_replace('/<!--.*?-->/su', '', $texte);
        $texte = preg_replace('/\A\s*# [^\n]*\n/u', '', $texte, 1);

        return strtr($texte, collect($this->valeurs)->mapWithKeys(fn ($v, $k) => ['{'.$k.'}' => (string) $v])->all());
    }

    private function convertir(string $markdown): string
    {
        $html = Str::markdown($markdown, [
            'html_input' => 'strip',
            'allow_unsafe_links' => false,
        ]);

        foreach ($this->liens as $fichier => $url) {
            $html = $url === null
                ? preg_replace('#<a href="'.preg_quote($fichier, '#').'(?:\#[^"]*)?">(.*?)</a>#su', '$1', $html)
                : str_replace('href="'.$fichier.'"', 'href="'.e($url).'"', $html);
        }

        if ($this->images !== null) {
            $html = str_replace('src="captures/', 'loading="lazy" src="'.e(rtrim($this->images, '/')).'/', $html);
        }

        return $html;
    }
}
