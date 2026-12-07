<x-mail::message>
# Le courrier sort bien

Ce message est l'essai envoyé par `jdr:courrier-essai`, par le transport
**{{ $transport }}**.

S'il vous est parvenu, les courriels du jeu partiront aussi : la
récupération de mot de passe, l'avertissement avant la suppression d'une
partie, et la relance des joueurs qu'une table attend.

<x-mail::button :url="config('app.url')">
Ouvrir le jeu
</x-mail::button>

Vérifiez aussi qu'il n'a pas atterri dans les indésirables : un domaine
tout neuf y passe souvent les premiers jours.

Bonne veillée,<br>
{{ config('app.name') }}
</x-mail::message>
