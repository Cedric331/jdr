<x-mail::message>
# Une place vous est gardée

**{{ $hote }}** vous invite à rejoindre sa table, « {{ $titre }} »,
une partie de **{{ $jeu }}**.

Chacun joue de chez soi, à son rythme ; le maître du jeu est tenu par
Claude, une intelligence artificielle qui décrit le monde, arbitre les
règles et se souvient de tout, pendant que les dés sont tirés par le
serveur. Vous créerez votre personnage en répondant à quelques questions,
ou en laissant le maître du jeu s'en charger.

<x-mail::button :url="$lien">
Rejoindre la table
</x-mail::button>

Ce lien n'est valable que pour vous, et jusqu'au {{ $expireLe }}. Si vous
n'avez pas encore de compte, il vous le fera créer au passage.

À très vite autour de la table,<br>
{{ config('app.name') }}

<x-mail::subcopy>
Si le bouton ne répond pas, copiez ce lien dans votre navigateur :
{{ $lien }}
</x-mail::subcopy>
</x-mail::message>
