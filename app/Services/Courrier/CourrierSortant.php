<?php

declare(strict_types=1);

namespace App\Services\Courrier;

/**
 * Le transport peut-il vraiment porter un courriel ?
 *
 * Constate en production le 9 decembre 2026 : la machine tourne en
 * `MAIL_MAILER=log`, qui ecrit dans un fichier et ne part nulle part. Un
 * code qui annonce « un courriel vous attend pour confirmer votre
 * adresse » dans ce cas ment au joueur ET le laisse avec un compte non
 * verifie qu'il ne pourra jamais verifier, puisque le lien n'arrivera
 * jamais.
 *
 * La verification d'adresse se branche donc d'elle-meme : sans transport,
 * le compte nait verifie comme avant ; le jour ou un SMTP est renseigne,
 * elle s'applique sans toucher une ligne de code.
 *
 * `array` n'est volontairement PAS traite comme muet : c'est le transport
 * des tests, ou l'envoi est observable, et la suite doit parcourir le vrai
 * chemin. La commande `jdr:courrier-essai` pose une question differente,
 * plus stricte (« cela atteindra-t-il une VRAIE boite ? »), et garde donc
 * sa propre liste.
 */
final class CourrierSortant
{
    public static function peutPartir(): bool
    {
        return config('mail.default') !== 'log';
    }
}
