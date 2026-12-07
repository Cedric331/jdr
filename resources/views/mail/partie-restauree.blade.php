<x-mail::message>
# La table est sauvée

Bonjour {{ $prenom }},

L'hôte s'est ravisé : « {{ $titre }} » ne sera pas supprimée. Le fil, les
personnages et le journal restent exactement où ils étaient, et la partie
peut reprendre.

Oubliez le courriel précédent, il n'a plus cours.

<x-mail::button :url="$lienPartie">
Reprendre la partie
</x-mail::button>

À bientôt autour de la table,<br>
{{ config('app.name') }}
</x-mail::message>
