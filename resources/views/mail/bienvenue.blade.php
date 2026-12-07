<x-mail::message>
# Bienvenue, {{ $prenom }}

Votre compte est ouvert. Il n'y a rien d'autre à faire pour commencer :
le maître du jeu est déjà là.

Deux chemins s'offrent à vous. **Créer votre table** et inviter qui vous
voulez, chacun jouant de chez soi. Ou **attendre une invitation** : le
lien qu'un hôte vous enverra vous fera entrer directement dans sa partie.

<x-mail::button :url="$lien">
Ouvrir mon registre
</x-mail::button>

Votre personnage se crée en répondant à quelques questions, et rien n'est
obligatoire : ce que vous ne choisissez pas, le maître du jeu le compose
pour vous, puis vous dit ce qu'il a choisi.

Bonne veillée,<br>
{{ config('app.name') }}
</x-mail::message>
