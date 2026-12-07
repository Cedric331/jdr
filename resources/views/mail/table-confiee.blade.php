<x-mail::message>
# La table vous est confiée

Bonjour {{ $prenom }},

@if ($ancienHote !== null)
**{{ $ancienHote }}** vous confie l'hospitalité de « {{ $titre }} ».
Il reste à la table, en joueur.
@else
« {{ $titre }} » vous revient : son hôte a quitté la plateforme, et la
table passe à l'un de ses joueurs plutôt que de disparaître avec lui.
@endif

Être l'hôte, c'est tenir trois choses que les autres ne peuvent pas :
**inviter**, **relancer un tour** qui n'a pas abouti, et **mettre un
terme à l'histoire** le jour venu. Vous pourrez la confier à votre tour.

<x-mail::button :url="$lienPartie">
Ouvrir la partie
</x-mail::button>

Bonne veillée,<br>
{{ config('app.name') }}
</x-mail::message>
