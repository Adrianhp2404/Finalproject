<!DOCTYPE html>
<html lang="es" xmlns="http://www.w3.org/1999/xhtml">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<meta name="color-scheme" content="light dark">
<meta name="supported-color-schemes" content="light dark">
<title>{{ $heading }}</title>
<style>
    @media (prefers-color-scheme: dark) {
        .bp-body { background-color: #121212 !important; }
        .bp-card { background-color: #1E1E1E !important; }
        .bp-text { color: #ECECEC !important; }
        .bp-muted { color: #A8A8A8 !important; }
        .bp-line { border-color: #333333 !important; }
        .bp-when { background-color: #2A2A2A !important; }
    }
    @media only screen and (max-width: 600px) {
        .bp-wrap { width: 100% !important; }
        .bp-pad { padding-left: 18px !important; padding-right: 18px !important; }
    }
</style>
</head>
<body class="bp-body" style="margin:0;padding:0;background-color:#F3F1EE;-webkit-text-size-adjust:100%;">
<div style="display:none;max-height:0;overflow:hidden;opacity:0;">{{ $when }} · {{ $service }} · {{ $shopName }}</div>
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" class="bp-body" style="background-color:#F3F1EE;">
<tr><td align="center" style="padding:24px 12px;">
    <table role="presentation" class="bp-wrap" width="560" cellpadding="0" cellspacing="0" border="0" style="width:560px;max-width:560px;">
        <tr>
            <td align="center" bgcolor="{{ $headerBg }}" style="background-color:{{ $headerBg }};border-radius:16px 16px 0 0;padding:28px 24px;">
                @if ($logoUrl)
                    <img src="{{ $logoUrl }}" alt="{{ $shopName }}" height="56" style="display:block;margin:0 auto 10px;height:56px;width:auto;max-width:200px;border:0;">
                @endif
                <div style="font-family:Arial,Helvetica,sans-serif;font-size:20px;font-weight:bold;letter-spacing:.5px;color:{{ $headerFg }};">{{ $shopName }}</div>
            </td>
        </tr>
        <tr>
            <td class="bp-card bp-pad" bgcolor="#FFFFFF" style="background-color:#FFFFFF;padding:28px 32px;border-radius:0 0 16px 16px;font-family:Arial,Helvetica,sans-serif;">
                <h1 class="bp-text" style="margin:0 0 8px;font-size:24px;line-height:30px;color:#1A1A1A;">{{ $heading }}</h1>
                <p class="bp-text" style="margin:0 0 20px;font-size:16px;line-height:24px;color:#333333;">{{ $intro }}</p>

                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0">
                    <tr><td class="bp-when" bgcolor="#F7F4EF" align="center" style="background-color:#F7F4EF;border-left:4px solid {{ $accent }};border-radius:10px;padding:18px 16px;">
                        <div class="bp-text" style="font-size:22px;line-height:28px;font-weight:bold;color:#1A1A1A;text-transform:capitalize;">{{ $when }}</div>
                    </td></tr>
                </table>

                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:18px;">
                    @foreach (array_filter([
                        'Servicio' => $service,
                        'Barbero' => $staffName,
                        'Duración' => $duration,
                        'Precio' => $price,
                        'Dirección' => $address,
                    ], fn ($v) => filled($v)) as $label => $value)
                        <tr>
                            <td class="bp-line bp-muted" width="110" valign="top" style="padding:9px 0;border-bottom:1px solid #EEEAE4;font-size:14px;color:#777777;">{{ $label }}</td>
                            <td class="bp-line bp-text" valign="top" style="padding:9px 0;border-bottom:1px solid #EEEAE4;font-size:15px;color:#1A1A1A;">{{ $value }}</td>
                        </tr>
                    @endforeach
                </table>

                @if ($googleUrl)
                    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:24px;">
                        <tr><td align="center" bgcolor="{{ $accent }}" style="background-color:{{ $accent }};border-radius:10px;">
                            <a href="{{ $googleUrl }}" style="display:block;padding:14px 18px;font-size:16px;font-weight:bold;color:{{ $accentFg }};text-decoration:none;">Añadir a Google Calendar</a>
                        </td></tr>
                    </table>
                @endif

                @if ($manageHint)
                    <p class="bp-text" style="margin:20px 0 8px;font-size:14px;line-height:21px;color:#333333;">{{ $manageHint }}</p>
                @endif
                <table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="margin-top:{{ $manageHint ? '0' : '14px' }};">
                    <tr><td align="center" style="border:2px solid {{ $accent }};border-radius:10px;">
                        <a href="{{ $manageUrl }}" class="bp-text" style="display:block;padding:12px 18px;font-size:16px;font-weight:bold;color:#1A1A1A;text-decoration:none;">{{ $manageLabel }}</a>
                    </td></tr>
                </table>

                @if ($hasIcs)
                    <p class="bp-muted" style="margin:16px 0 0;font-size:13px;line-height:19px;color:#777777;text-align:center;">Añadir a Apple/Outlook: abre el archivo adjunto (cita.ics).</p>
                @endif
            </td>
        </tr>
        <tr>
            <td align="center" class="bp-muted" style="padding:16px 12px;font-family:Arial,Helvetica,sans-serif;font-size:12px;line-height:18px;color:#8A8A8A;">
                Correo enviado por {{ $shopName }} a través de BarberPass.
                @if ($unsubscribeUrl)
                    <br><a href="{{ $unsubscribeUrl }}" class="bp-muted" style="color:#8A8A8A;text-decoration:underline;">No quiero recibir recordatorios de esta cita</a>
                @endif
            </td>
        </tr>
    </table>
</td></tr>
</table>
</body>
</html>
