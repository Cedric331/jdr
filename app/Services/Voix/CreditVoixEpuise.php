<?php

declare(strict_types=1);

namespace App\Services\Voix;

use RuntimeException;

/**
 * Plus de credit pour la voix payante.
 *
 * Deux causes, un seul message : notre plafond mensuel de caracteres est
 * atteint, ou le fournisseur refuse pour une raison de facturation. Dans les
 * deux cas, le joueur doit le LIRE plutot que d'entendre la voix du
 * navigateur sans comprendre pourquoi la bonne s'est tue : c'est a l'hote de
 * recharger, ou de couper la voix payante dans les reglages de la partie.
 */
class CreditVoixEpuise extends RuntimeException {}
