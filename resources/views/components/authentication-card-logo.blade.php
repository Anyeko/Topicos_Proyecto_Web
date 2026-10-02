{{-- Logo de la municipalidad: usa public/images/logo-municipalidad.png si existe; si no, un logo de respaldo. --}}
@php($logo = file_exists(public_path('images/logo-municipalidad.png')) ? 'images/logo-municipalidad.png' : 'images/logo-placeholder.svg')
<a href="/">
    <img src="{{ asset($logo) }}" alt="Municipalidad José Leonardo Ortiz" style="display:block; height: 58px; width: auto; max-width: 100%;">
</a>
