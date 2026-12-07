<x-mail::message>
# Confirmez votre adresse

Il ne manque qu'un geste pour que votre compte soit complet : nous
assurer que cette adresse est bien la vôtre. C'est par elle que
passeront les relances de votre table et les avertissements avant la
suppression d'une partie.

<x-mail::button :url="$lien">
Confirmer mon adresse
</x-mail::button>

Si vous n'avez créé aucun compte, vous pouvez ignorer ce message.

À bientôt autour de la table,<br>
{{ config('app.name') }}

<x-mail::subcopy>
Si le bouton ne répond pas, copiez ce lien dans votre navigateur :
{{ $lien }}
</x-mail::subcopy>
</x-mail::message>
