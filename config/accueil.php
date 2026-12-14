<?php

/*
|--------------------------------------------------------------------------
| Diaporama de la page d'accueil
|--------------------------------------------------------------------------
| Chaque diapositive est affichée dans l'ordre de la liste.
|
| image    : chemin de l'image dans /public
| cadrage  : 'plein'  = l'image remplit tout l'écran (les bords peuvent être coupés)
|            'gauche' = l'image est collée à gauche, le reste de l'écran est rempli par « fond »
|            'droite' = l'image est collée à droite, le reste de l'écran est rempli par « fond »
|            'haut'   = l'image est centrée en haut, sur « hauteur » de l'écran
| hauteur  : hauteur de l'image pour le cadrage 'haut' (ex : '70%')
| fond_visible : pour 'gauche' / 'droite', part de la bande de fond à garder
|            (1 = bande complète, 0.5 = moitié : l'image s'élargit et son bas est rogné)
| decalage : déplace l'image, en % de sa taille : ['x' => '-6%' (gauche), 'y' => '-5%' (haut)]
|            (penser à ajuster la limite des couleurs du « fond » si on déplace verticalement)
| position : partie de l'image à garder visible quand elle est coupée (ex : 'center top')
| fond     : couleur ou dégradé CSS derrière l'image
| slogan   : null pour ne rien afficher, sinon :
|              afficher   : true / false
|              titre      : première ligne
|              accent     : deuxième ligne (mise en valeur)
|              texte      : phrase d'accroche (petite)
|              horizontal : 'gauche' | 'centre' | 'droite'
|              vertical   : 'haut' | 'milieu' | 'bas'
|              couleur    : couleur unique de tout le texte :
|                           'blanc' | 'jaune' | 'vert' | 'rouge'
|                           (ou 'clair' = blanc + jaune, 'sombre' = vert + rouge)
|              style      : 'affiche' = grand titre, accent manuscrit souligné de rouge
|              icones     : liste de pastilles [icone (Font Awesome), libelle, couleur]
|              ornement   : true pour afficher le trait rouge ★ vert sous le slogan
|              animation  : 'glisse' = chaque ligne entre en glissant depuis la gauche
|              taille_texte : agrandit la petite phrase (1 = normal, 1.2 = 20 % plus grande)
|              couleur_texte : couleur de la petite phrase seulement ('blanc' | 'jaune' | 'vert' | 'rouge')
|              largeur    : largeur maximale du slogan sur grand écran (ex : '30%', défaut 42 %)
*/

return [
    'slides' => [
        // Visuels sans écriture (imagesDash/imageN-sans-texte.jpg) : le texte est posé ici, dans la zone blanche
        [
            'image' => 'assets/imagesDash/image1-sans-texte.jpg',
            'alt' => 'Enfants du Burkina Faso sur la carte du pays aux couleurs du drapeau, portés par deux mains',
            'cadrage' => 'plein',
            'position' => 'center',
            'fond' => '#ffffff',
            'slogan' => [
                'afficher' => true,
                'titre' => 'Au Burkina Faso,',
                'accent' => 'chaque orphelin et enfant vulnérable est pris en charge',
                'texte' => "L'État protège, soigne et scolarise ses enfants : aucun n'est laissé pour compte.",
                'horizontal' => 'gauche',
                'vertical' => 'milieu',
                'couleur' => 'sombre',
                'taille_texte' => 1.2,
                'animation' => 'glisse',
            ],
        ],
        [
            'image' => 'assets/imagesDash/image2-sans-texte.jpg',
            'alt' => 'Un enfant vulnérable regarde vers un avenir meilleur',
            'cadrage' => 'plein',
            'position' => 'center',
            'fond' => '#ffffff',
            'slogan' => [
                'afficher' => true,
                'titre' => 'Chaque enfant',
                'accent' => 'a droit à un avenir',
                'texte' => 'Le Burkina Faso se tient aux côtés de ses enfants les plus vulnérables.',
                'horizontal' => 'gauche',
                'vertical' => 'milieu',
                'couleur' => 'sombre',
                'taille_texte' => 1.2,
                'largeur' => '29%',
            ],
        ],
        [
            'image' => 'assets/imagesDash/image3-sans-texte.jpg',
            'alt' => 'Un écolier souriant devant le drapeau du Burkina Faso et son école',
            'cadrage' => 'plein',
            'position' => 'center',
            'fond' => '#ffffff',
            'slogan' => [
                'afficher' => true,
                'style' => 'affiche',
                'titre' => 'Le Burkina Faso',
                'accent' => 'soutient ses enfants',
                'texte' => 'Parce que chaque enfant a droit à un avenir meilleur.',
                'horizontal' => 'droite',
                'vertical' => 'milieu',
                'couleur' => 'vert',
                'icones' => [
                    ['icone' => 'fa-solid fa-graduation-cap', 'libelle' => 'Éducation', 'couleur' => '#127a44'],
                    ['icone' => 'fa-solid fa-heart', 'libelle' => 'Protection', 'couleur' => '#ec3348'],
                    ['icone' => 'fa-solid fa-seedling', 'libelle' => 'Épanouissement', 'couleur' => '#f4a91c'],
                ],
                'ornement' => true,
            ],
        ],
        [
            'image' => 'assets/imagesDash/image4-sans-texte.jpg',
            'alt' => 'Une mère et trois enfants souriants devant une école',
            'cadrage' => 'plein',
            'position' => 'center',
            'fond' => '#ffffff',
            'slogan' => [
                'afficher' => true,
                'titre' => 'Plateforme OEV',
                'accent' => 'Parrainage',
                'texte' => 'Un dispositif national pour protéger, accompagner et offrir des opportunités aux enfants vulnérables.',
                'horizontal' => 'gauche',
                'vertical' => 'haut',
                'couleur' => 'sombre',
                'taille_texte' => 1.2,
                'largeur' => '29%',
                'animation' => 'glisse',
            ],
        ],
    ],

    /*
    | Foire aux questions de la page d'accueil, en deux thèmes.
    | « :age » et « :age_handicap » sont remplacés par les âges limites réglés dans les paramètres OEV.
    | :lien_plainte est remplacé par un lien vers le formulaire de plainte.
    */
    'faq' => [
        'oev' => [
            'titre' => 'Les OEV',
            'icone' => 'bi-people-fill',
            'questions' => [
                [
                    'question' => 'Qu’est-ce qu’un Orphelin et autre Enfant Vulnérable (OEV) ?',
                    'reponse' => 'Un OEV est tout enfant ayant perdu un ou ses deux parents, ou se trouvant exposé à des risques sur les plans alimentaire, sanitaire, éducationnel, moral, psychosocial, matériel, juridique, du logement, etc., nécessitant une protection sociale spéciale, ponctuelle ou permanente.',
                ],
                [
                    'question' => 'Jusqu’à quel âge un enfant peut-il être pris en charge ?',
                    'reponse' => 'Un enfant garde le statut d’OEV jusqu’à :age ans. Pour un enfant en situation de handicap, la prise en charge peut se prolonger jusqu’à :age_handicap ans.',
                ],
                [
                    'question' => 'Comment faire recenser un enfant ?',
                    'reponse' => 'Rapprochez-vous du service social de l’action sociale de votre commune ou de votre province, avec l’enfant et son tuteur. Un agent remplit avec vous la fiche d’identification de l’enfant et rassemble les pièces nécessaires.',
                ],
                [
                    'question' => 'Comment le dossier est-il traité ?',
                    'reponse' => 'Le dossier constitué par l’agent est transmis à la direction régionale, qui vérifie sa conformité. Si des informations manquent, un complément est demandé. Une fois validé, l’enfant est intégré à la liste des OEV et peut bénéficier des appuis prévus.',
                ],
                [
                    'question' => 'Quand un enfant sort-il du programme ?',
                    'reponse' => 'Un enfant sort du programme lorsqu’il atteint l’âge limite, lorsqu’il n’est plus en situation de vulnérabilité, lorsqu’il est perdu de vue, ou en cas de décès.',
                ],
            ],
        ],
        'parrainage' => [
            'titre' => 'Le parrainage',
            'icone' => 'bi-hand-thumbs-up',
            'questions' => [
                [
                    'question' => 'Qu’est-ce que le parrainage ?',
                    'reponse' => "Selon le lexique des termes usuels du secteur de l’action sociale, le parrainage peut être défini comme une forme de soutien et de protection bénévolement accordée à un enfant en raison de situations particulières ou en prévision de situations difficiles.

Le parrainage peut aussi se définir comme une forme de prise en charge des enfants en difficulté qui permet à un individu ou à une organisation d’apporter bénévolement une aide ciblée, sur une période déterminée, à un enfant ou à un groupe d’enfants au sein d’une famille ou d’une institution.",
                ],
                [
                    'question' => 'Comment les enfants sont-ils choisis ?',
                    'reponse' => "La procédure de parrainage d’un enfant passe par l’identification de l’enfant, la réalisation d’une enquête sociale et la soumission du dossier aux partenaires. L’identification se fait sur la base des critères suivants :
– être un enfant vulnérable attesté par un rapport d’enquête sociale ;
– être âgé de 0 à :age ans ;
– résider au Burkina Faso ;
– ne pas être déjà bénéficiaire d’un parrainage en cours.",
                ],
                [
                    'question' => 'À qui l’argent du parrainage est-il versé ?',
                    'reponse' => 'Les fonds sont versés directement à l’établissement de l’enfant (école ou centre de formation), et non à la famille ou à un intermédiaire.',
                ],
                [
                    'question' => 'Un enfant peut-il recevoir deux fois l’appui à la scolarisation et à la formation professionnelle la même année ?',
                    'reponse' => "Non. Un enfant déjà financé par une session au cours de l’année n’est pas retenu une seconde fois, afin que l’appui profite au plus grand nombre d’enfants.

Un enfant peut en revanche être parrainé plusieurs fois la même année pour des natures d’appui différentes (scolaire, alimentaire, santé…), mais jamais deux fois pour la même nature.",
                ],
                [
                    'question' => 'Comment devenir parrain ?',
                    'reponse' => 'Les ONG, associations, entreprises, institutions et particuliers peuvent soutenir des OEV. Rapprochez-vous de la direction régionale ou provinciale en charge de la solidarité pour connaître les modalités.',
                ],
                [
                    'question' => 'Quelqu’un me demande de l’argent pour inscrire un enfant. Que faire ?',
                    'reponse' => 'Le recensement et le parrainage ne doivent donner lieu à aucun paiement. Ne versez rien et signalez la situation en :lien_plainte.',
                ],
            ],
        ],
    ],
];
