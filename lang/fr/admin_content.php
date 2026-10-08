<?php

declare(strict_types=1);

/* Admin > Contenu : statistiques publiques et médiathèque. */
return [
    'save' => 'Enregistrer',
    'stats' => [
        'title' => 'Statistiques publiques',
        'eyebrow' => 'Contenu',
        'intro' => 'Chiffres affichés sur l’accueil, la page À propos, l’Adhésion et les services numériques. « En direct » calcule le chiffre à partir des données réelles (entreprises membres actives, régions représentées, secteurs, programmes, partenaires actifs) ; « Manuel » affiche la valeur saisie, avec sa date. Si un décompte en direct vaut zéro, la valeur éditoriale par défaut s’affiche.',
        'mode' => 'Mode',
        'live' => 'En direct (données réelles)',
        'manual' => 'Manuel',
        'value' => 'Valeur manuelle (ex. 2 500+, 95 %)',
        'as_of' => 'Au',
        'shown' => 'Affiché :',
        'live_now' => 'Décompte en direct : :n',
        'no_live' => 'Pas de source en direct : saisie manuelle.',
        'members' => 'Membres',
        'regions' => 'Régions',
        'sectors' => 'Secteurs',
        'programmes' => 'Programmes',
        'partnerships' => 'Partenaires',
        'years' => 'Années d’engagement',
        'satisfaction' => 'Satisfaction',
        'secure' => 'Sécurité / disponibilité',
    ],
    'media' => [
        'title' => 'Médiathèque',
        'eyebrow' => 'Contenu',
        'intro' => 'Remplacez les photos PROVISOIRES des pages publiques, emplacement par emplacement. Les images sont redimensionnées (≤ 1920 px) et ré-encodées. Indiquez pour chacune le crédit/la licence afin de mettre à jour docs/design/photo-credits.md (copiez le tableau en bas).',
        'image' => 'Image',
        'credit' => 'Crédit / licence',
        'upload' => 'Téléverser le remplacement',
        'reset' => 'Revenir à la photo provisoire',
        'replaced' => 'Remplacée',
        'interim' => 'PROVISOIRE',
        'saved' => 'Photo remplacée.',
        'reset_done' => 'Emplacement remis à la photo provisoire.',
        'credits_title' => 'Crédits des photos remplacées (pour docs/design/photo-credits.md)',
        'credits_help' => 'Tableau Markdown de chaque emplacement remplacé avec son crédit/sa licence.',
    ],
];
