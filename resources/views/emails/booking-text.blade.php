{{ $heading }}

{{ $intro }}

{{ ucfirst($when) }}
Servicio: {{ $service }}
@if ($staffName)
Barbero: {{ $staffName }}
@endif
Duración: {{ $duration }}
@if ($price)
Precio: {{ $price }}
@endif
@if ($address)
Dirección: {{ $address }}
@endif

@if ($googleUrl)
Añadir a Google Calendar: {{ $googleUrl }}
@endif
@if ($manageHint)
{{ $manageHint }}
@endif
{{ $manageLabel }}: {{ $manageUrl }}
@if ($hasIcs)

Añadir a Apple/Outlook: abre el archivo adjunto (cita.ics).
@endif
@if ($unsubscribeUrl)

No quiero recibir recordatorios de esta cita: {{ $unsubscribeUrl }}
@endif
