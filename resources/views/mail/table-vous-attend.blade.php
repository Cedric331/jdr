<x-mail::message>
# La table vous attend

Bonjour {{ $prenom }},

Dans « {{ $titre }} », le tour est ouvert depuis {{ $depuis }} et le
maître du jeu attend votre action pour continuer le récit.

@if ($dejaPrets > 0)
{{ $dejaPrets === 1 ? 'Un de vos compagnons a déjà joué' : "{$dejaPrets} de vos compagnons ont déjà joué" }} :
il ne manque plus que vous, ou presque.
@endif

<x-mail::button :url="$lienPartie">
Reprendre la partie
</x-mail::button>

Quelques lignes suffisent : dites ce que fait votre personnage, et le
récit repartira.

À tout de suite autour de la table,<br>
{{ config('app.name') }}

<x-mail::subcopy>
Si le bouton ne répond pas, copiez ce lien dans votre navigateur :
{{ $lienPartie }}
</x-mail::subcopy>
</x-mail::message>
