<?php

namespace App\Support;

use Illuminate\Support\Str;

/**
 * Affiche un document Markdown du dossier docs/ (pages légales, FAQ, documents internes).
 *
 * Les textes restent dans docs/ : les modifier suffit à mettre les pages à jour, sans toucher au
 * code. Le HTML brut des fichiers est retiré et les liens dangereux refusés : rien ne contourne
 * la CSP.
 */
class DocumentMarkdown
{
    /**
     * @param  string  $fichier  chemin relatif à docs/ (ex. « public/faq.md »)
     * @param  array<string, string>  $liens  nom de fichier .md cité dans le texte => URL de la page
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

    /**
     * Le document découpé pour une FAQ : chaque « ### » devient une question dépliable.
     *
     * @return list<array{html: string, questions: list<array{question: string, reponse: string}>}>
     */
    public function sections(): array
    {
        $sections = [];
        $courant = null; // ['md' => texte d'introduction, 'questions' => [[question, md]]]

        foreach (preg_split('/\R/u', $this->texte()) as $ligne) {
            if (str_starts_with($ligne, '## ') || $courant === null) {
                if ($courant !== null) {
                    $sections[] = $courant;
                }
                $courant = ['md' => '', 'questions' => []];
            }

            if (str_starts_with($ligne, '### ')) {
                $courant['questions'][] = ['question' => trim(substr($ligne, 4)), 'md' => ''];
            } elseif ($courant['questions'] !== []) {
                $courant['questions'][array_key_last($courant['questions'])]['md'] .= $ligne."\n";
            } else {
                $courant['md'] .= $ligne."\n";
            }
        }
        $sections[] = $courant;

        return array_values(array_filter(array_map(fn (array $section) => [
            'html' => trim($section['md']) === '' ? '' : $this->convertir($section['md']),
            'questions' => array_map(fn (array $q) => [
                'question' => $q['question'],
                'reponse' => $this->convertir($q['md']),
            ], $section['questions']),
        ], $sections), fn (array $section) => $section['html'] !== '' || $section['questions'] !== []));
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
            $html = str_replace('href="'.$fichier.'"', 'href="'.e($url).'"', $html);
        }

        if ($this->images !== null) {
            $html = str_replace('src="captures/', 'loading="lazy" src="'.e(rtrim($this->images, '/')).'/', $html);
        }

        return $html;
    }
}
