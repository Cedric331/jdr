<x-mail::message>
# La partie « {{ $titre }} » part à la corbeille

Bonjour {{ $prenom }},

L'hôte de la table a demandé la suppression de la partie
« {{ $titre }} ». Elle sera effacée pour de bon le
**{{ $suppressionLe }}** : le fil, les personnages, le journal et les
résumés disparaîtront pour tous les joueurs.

D'ici là, vous pouvez télécharger tout ce qui vous appartient : vos
personnages, le récit, vos messages et votre carnet.

<x-mail::button :url="$lienExport">
Télécharger mes données
</x-mail::button>

L'hôte peut encore se raviser et restaurer la partie depuis son
registre, jusqu'au dernier jour.

À bientôt autour de la table,<br>
{{ config('app.name') }}

<x-mail::subcopy>
Si le bouton ne répond pas, copiez ce lien dans votre navigateur :
{{ $lienExport }} — ou retrouvez la partie ici : {{ $lienPartie }}
</x-mail::subcopy>
</x-mail::message>
