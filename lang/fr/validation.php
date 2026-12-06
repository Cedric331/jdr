<?php

declare(strict_types=1);

/*
 * Les messages de validation, en francais.
 *
 * L'application tourne en APP_LOCALE=fr depuis le debut, mais sans ce
 * fichier le traducteur rendait la CLE BRUTE : un joueur a vu
 * « validation.required » sous le champ Race (constate par Cedric le
 * 6 decembre 2026). Seules les regles employees par l'application sont
 * traduites ; en ajouter une sans sa ligne ici refera surgir une cle brute,
 * et c'est voulu : mieux vaut la voir en developpement que la deviner.
 */

return [
    'accepted' => 'Ce champ doit être accepté.',
    'array' => 'Ce champ doit être une liste.',
    'boolean' => 'Ce champ doit être vrai ou faux.',
    'confirmed' => 'La confirmation ne correspond pas.',
    'current_password' => 'Le mot de passe est incorrect.',
    'email' => 'Cette adresse électronique n\'est pas valable.',
    'exists' => 'Cette valeur est introuvable.',
    'in' => 'Cette valeur n\'est pas proposée.',
    'integer' => 'Ce champ doit être un nombre entier.',
    'lowercase' => 'Ce champ doit être en minuscules.',
    'max' => [
        'array' => 'Ce champ ne peut pas compter plus de :max éléments.',
        'numeric' => 'Ce champ ne peut pas dépasser :max.',
        'string' => 'Ce champ ne peut pas dépasser :max caractères.',
    ],
    'min' => [
        'array' => 'Ce champ doit compter au moins :min éléments.',
        'numeric' => 'Ce champ doit valoir au moins :min.',
        'string' => 'Ce champ doit compter au moins :min caractères.',
    ],
    'numeric' => 'Ce champ doit être un nombre.',
    'required' => 'Ce champ est obligatoire.',
    'required_without' => 'Ce champ est obligatoire quand :values est absent.',
    'size' => [
        'array' => 'Ce champ doit compter exactement :size éléments.',
        'numeric' => 'Ce champ doit valoir exactement :size.',
        'string' => 'Ce champ doit compter exactement :size caractères.',
    ],
    'string' => 'Ce champ doit être du texte.',
    'unique' => 'Cette valeur est déjà prise.',
    'url' => 'Cette adresse n\'est pas valable.',

    // Les libelles des champs, pour les messages qui nomment :attribute.
    'attributes' => [
        'age' => 'âge',
        'alignement' => 'alignement',
        'ambiance' => 'ambiance',
        'caracteristiques' => 'caractéristiques',
        'classe' => 'classe',
        'competences' => 'compétences',
        'current_password' => 'mot de passe actuel',
        'description' => 'description',
        'email' => 'adresse électronique',
        'historique' => 'métier',
        'motivation' => 'motivation',
        'name' => 'nom',
        'nom' => 'nom',
        'password' => 'mot de passe',
        'peuple' => 'peuple',
        'race' => 'race',
        'role' => 'rôle',
        'sous_race' => 'sous-race',
        'talents' => 'talents',
    ],
];
