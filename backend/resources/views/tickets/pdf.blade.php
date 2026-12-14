<!DOCTYPE html>
<html lang="fr">
<head>
    <meta charset="utf-8">
    <title>Billets EVENT SECURE</title>
    <style>
        @page { margin: 28mm 22mm; }
        body { font-family: "DejaVu Sans", sans-serif; color: #0f1f1c; font-size: 11pt; }
        .ticket { page-break-after: always; border: 1.5pt solid #00463c; border-radius: 10pt; padding: 18pt; }
        .ticket:last-child { page-break-after: auto; }
        .brand { color: #00463c; font-weight: bold; letter-spacing: 1pt; font-size: 10pt; }
        h1 { font-size: 20pt; margin: 6pt 0 2pt; }
        .muted { color: #5b6b67; }
        .name { font-size: 16pt; font-weight: bold; margin-top: 14pt; }
        table { width: 100%; border-collapse: collapse; margin-top: 12pt; }
        td { padding: 4pt 0; vertical-align: top; }
        td.label { color: #5b6b67; width: 32%; }
        .qr { text-align: center; margin-top: 18pt; }
        .qr img { width: 70mm; height: 70mm; }
        .ref { font-family: "DejaVu Sans Mono", monospace; font-size: 14pt; letter-spacing: 1pt; }
        .notice { margin-top: 16pt; font-size: 8.5pt; color: #5b6b67; border-top: 0.5pt solid #d5ddda; padding-top: 8pt; }
    </style>
</head>
<body>
@foreach ($tickets as $entry)
    @php($ticket = $entry['ticket'])
    <div class="ticket">
        <div class="brand">EVENT SECURE · BILLET NOMINATIF</div>
        <h1>{{ $ticket->event->title }}</h1>
        <div class="muted">
            {{ $ticket->event->starts_at->timezone('Africa/Kinshasa')->locale('fr')->isoFormat('dddd D MMMM YYYY [à] HH[h]mm') }}
            @if ($ticket->event->venue)
                · {{ $ticket->event->venue->name }}, {{ $ticket->event->venue->city }}
            @endif
        </div>

        <div class="name">{{ $ticket->attendee_name }}</div>

        <table>
            <tr><td class="label">Catégorie</td><td>{{ $ticket->orderItem->ticketType->name }}</td></tr>
            <tr><td class="label">Référence du billet</td><td class="ref">{{ $ticket->reference }}</td></tr>
            <tr><td class="label">Commande</td><td>{{ $ticket->order->reference }}</td></tr>
            @if ($ticket->event->doors_open_at)
                <tr><td class="label">Ouverture des portes</td><td>{{ $ticket->event->doors_open_at->timezone('Africa/Kinshasa')->format('H\hi') }}</td></tr>
            @endif
        </table>

        <div class="qr"><img src="{{ $entry['qr'] }}" alt="QR Code du billet"></div>

        <div class="notice">
            Billet personnel, valable pour une seule entrée. Une pièce d'identité au nom du participant peut être demandée.
            Ne partagez pas ce QR Code : la première personne qui le présente entre, les copies sont refusées.
        </div>
    </div>
@endforeach
</body>
</html>
