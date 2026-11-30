<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;

abstract class Controller
{
    // Les policies sont la seule barriere entre deux parties : un joueur ne
    // voit que les siennes, et ses propres messages prives.
    use AuthorizesRequests;
}
