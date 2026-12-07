<x-mail::message>
# Un nouveau mot de passe

Quelqu'un, vous sans doute, a demandé à réinitialiser le mot de passe du
compte **{{ $adresse }}**.

<x-mail::button :url="$lien">
Choisir un mot de passe
</x-mail::button>

Ce lien n'est valable que {{ $minutes }} minutes. Passé ce délai,
redemandez-en un depuis la page de connexion.

Si vous n'avez rien demandé, ce message ne réclame rien de vous : sans
ce lien, personne n'entre, et votre mot de passe actuel reste le bon.

À bientôt autour de la table,<br>
{{ config('app.name') }}

<x-mail::subcopy>
Si le bouton ne répond pas, copiez ce lien dans votre navigateur :
{{ $lien }}
</x-mail::subcopy>
</x-mail::message>
