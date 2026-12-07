@props(['url'])
{{--
    L'en-tete d'un courriel du jeu : le nom de la maison en petites
    capitales de laiton, puis le filet au losange des pages d'impression.
    Aucune image : un logo distant est bloque par defaut dans la moitie
    des clients, et une lettre qui s'ouvre sur un cadre vide fait moins
    bonne figure qu'une lettre qui s'ouvre sur son nom.
--}}
<tr>
<td class="header">
<a href="{{ $url }}" style="display: inline-block;">{!! $slot !!}</a>
<table class="filet" align="center" cellpadding="0" cellspacing="0" role="presentation">
<tr>
<td class="filet-trait">&nbsp;</td>
<td class="filet-losange">&#9674;</td>
<td class="filet-trait">&nbsp;</td>
</tr>
</table>
</td>
</tr>
