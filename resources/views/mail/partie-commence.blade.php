<x-mail::message>
# Le récit commence

Bonjour {{ $prenom }},

La partie « {{ $titre }} » est lancée : le maître du jeu a posé la
première scène, et il attend maintenant ce que fait votre personnage.

@if ($scene !== '')
<x-mail::panel>
{{ $scene }}
</x-mail::panel>
@endif

<x-mail::button :url="$lienPartie">
Entrer dans la partie
</x-mail::button>

Le tour se résout quand chacun a joué : quelques lignes suffisent, et
rien ne presse. Vous serez relancé si la table vous attend trop longtemps.

Bonne veillée,<br>
{{ config('app.name') }}

<x-mail::subcopy>
Si le bouton ne répond pas, copiez ce lien dans votre navigateur :
{{ $lienPartie }}
</x-mail::subcopy>
</x-mail::message>
