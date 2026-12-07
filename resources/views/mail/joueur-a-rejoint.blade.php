<x-mail::message>
# Un joueur de plus

Bonjour {{ $prenom }},

**{{ $arrivant }}** vient d'accepter votre invitation et a pris place à
la table de « {{ $titre }} ».

@if ($partieLancee)
La partie est déjà lancée : il entre en spectateur le temps de créer son
personnage, et le maître du jeu l'introduira dans la fiction au tour qui
suit sa validation. Aucun tour n'est bloqué en attendant.
@else
Vous pourrez lancer la partie dès que chacun aura validé sa fiche : la
salle vous dira qui manque encore.
@endif

<x-mail::button :url="$lienPartie">
Ouvrir la partie
</x-mail::button>

À bientôt autour de la table,<br>
{{ config('app.name') }}
</x-mail::message>
