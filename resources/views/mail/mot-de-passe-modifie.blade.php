<x-mail::message>
# Votre mot de passe a changé

Bonjour {{ $prenom }},

Le mot de passe de votre compte vient d'être modifié. Si c'est vous, il
n'y a rien à faire : ce message n'est qu'une trace.

**Si ce n'est pas vous**, reprenez la main tout de suite en demandant un
nouveau mot de passe depuis la page de connexion : le lien qui vous sera
envoyé arrivera dans cette boîte, et lui seul permet d'entrer.

<x-mail::button :url="$lienOubli" color="error">
Reprendre la main
</x-mail::button>

{{ config('app.name') }}
</x-mail::message>
