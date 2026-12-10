<x-mail::layout>
<x-slot:header>
<x-mail::header :url="url('/')">{{ $nombreCondominio }}</x-mail::header>
</x-slot:header>

# {{ $greeting }}

@foreach ($introLines as $line)
{{ $line }}

@endforeach
<x-mail::button :url="$actionUrl">{{ $actionText }}</x-mail::button>

@foreach ($outroLines as $line)
{{ $line }}

@endforeach
<x-slot:subcopy>
También puedes copiar este enlace en tu navegador: [{{ $displayableActionUrl }}]({{ $actionUrl }})
</x-slot:subcopy>

<x-slot:footer>
<x-mail::footer>Administración · {{ $nombreCondominio }}@if(!empty($contactEmail)) · {{ $contactEmail }}@endif</x-mail::footer>
</x-slot:footer>
</x-mail::layout>
