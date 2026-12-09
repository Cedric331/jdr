<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Les interrupteurs globaux de l'application.
 *
 * Meme principe que le registre des modeles : activer ou couper le module
 * images ou la voix payante sont des gestes d'administration, pas des
 * deploiements. Le .env ne fournit que la valeur d'amorcage, posee par la
 * migration ; ensuite, c'est cette table qui fait foi, depuis Filament.
 *
 * @property int $id
 * @property string $cle
 * @property bool $actif
 */
#[Fillable(['cle', 'actif'])]
class AppSetting extends Model
{
    protected function casts(): array
    {
        return ['actif' => 'boolean'];
    }

    /**
     * L'etat d'un interrupteur, avec repli sur une valeur par defaut.
     *
     * Resilient par construction : avant la migration, ou dans une commande
     * qui tourne sans base, l'interrupteur vaut son defaut au lieu de tout
     * casser. Le cache evite une requete par lecture, il est invalide a
     * chaque bascule.
     */
    public static function actif(string $cle, bool $defaut = false): bool
    {
        try {
            // Seul l'etat REEL se met en cache, jamais le defaut : il varie
            // selon l'appelant, et le premier figerait celui des autres.
            $valeur = Cache::rememberForever(
                "app_settings.{$cle}",
                function () use ($cle): bool|string {
                    $actif = self::query()->where('cle', $cle)->value('actif');

                    return $actif === null ? 'absent' : (bool) $actif;
                },
            );

            return $valeur === 'absent' ? $defaut : (bool) $valeur;
        } catch (Throwable) {
            return $defaut;
        }
    }

    protected static function booted(): void
    {
        static::saved(function (self $reglage): void {
            Cache::forget("app_settings.{$reglage->cle}");
        });
    }

    /** Libelle montre dans l'administration, en mots du jeu. */
    public function libelle(): string
    {
        return match ($this->cle) {
            'images_enabled' => 'Illustrations (OpenAI)',
            'voix_openai_enabled' => 'Voix du MJ payante (OpenAI)',
            'inscription_publique' => 'Inscription publique',
            'economie_active' => 'Économie des abonnés (jetons)',
            default => $this->cle,
        };
    }

    /** Ce que l'interrupteur fait, pour que la bascule soit un choix informe. */
    public function description(): string
    {
        return match ($this->cle) {
            'images_enabled' => 'Coupe ici, aucune partie ne genere d\'image, '
                .'quel que soit son reglage. Active, chaque hote decide pour sa table.',
            'voix_openai_enabled' => 'Coupe ici, la voix payante disparait de toutes '
                .'les parties et la voix locale gratuite reprend la main. '
                .'Active, chaque hote decide pour sa table.',
            'inscription_publique' => 'Active, n\'importe qui peut creer un compte '
                .'depuis l\'accueil. Coupe, on n\'entre plus que par un lien '
                .'d\'invitation, comme avant.',
            'economie_active' => 'Active, les tables dont l\'hote n\'est pas '
                .'administrateur jouent sur le modele des abonnes et chaque geste '
                .'facturable debite la bourse de l\'hote. Coupe, rien n\'est '
                .'facture et le registre des modeles s\'applique a tous.',
            default => '',
        };
    }
}
