<x-mail::message>
# L'histoire est close

Bonjour {{ $prenom }},

« {{ $titre }} » a trouvé sa fin. Le maître du jeu en a écrit l'épilogue,
et il vous attend dans la salle.

@if ($chroniqueAConfirmer)
Une page vous revient : ce que votre personnage laisse au monde. Elle
n'entrera dans la Chronique que si vous l'acceptez, et les tables qui
joueront après vous en hériteront.
@endif

<x-mail::button :url="$lienPartie">
Lire l'épilogue
</x-mail::button>

La partie reste lisible pour toujours : rien n'en sera supprimé. Vous
pouvez aussi la **relier en livre**, chapitre par chapitre, pour la lire
d'une traite ou l'imprimer.

<x-mail::button :url="$lienLivre" color="success">
Relier le livre
</x-mail::button>

Merci d'avoir tenu la table jusqu'au bout,<br>
{{ config('app.name') }}

<x-mail::subcopy>
Si les boutons ne répondent pas, copiez ce lien dans votre navigateur :
{{ $lienPartie }}
</x-mail::subcopy>
</x-mail::message>
