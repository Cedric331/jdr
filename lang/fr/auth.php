<?php

declare(strict_types=1);

// Memes raisons que validation.php : sans ces lignes, un echec de
// connexion affichait la cle brute « auth.failed ».
return [
    'failed' => 'Ces identifiants ne correspondent à aucun compte.',
    'password' => 'Le mot de passe est incorrect.',
    'throttle' => 'Trop de tentatives. Réessayez dans :seconds secondes.',
];
