<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <title>Constancia del momento {{ $momento->nombre }} · Ficha {{ $curso->code }}</title>
    <style>
        @page { margin: 34px 42px; }
        body { font-family: DejaVu Sans, sans-serif; color: #173042; font-size: 12px; }
        .topline { height: 8px; background: #39a900; margin-bottom: 28px; }
        .brand { color: #527080; font-size: 10px; font-weight: bold; letter-spacing: 2px; }
        h1 { color: #001a29; font-size: 26px; margin: 9px 0 5px; }
        .subtitle { color: #627887; font-size: 13px; margin: 0 0 24px; }
        .summary { background: #f0f7eb; border-left: 5px solid #39a900; padding: 14px 17px; margin-bottom: 22px; }
        .summary table { width: 100%; }
        .summary td { padding: 4px 8px 4px 0; vertical-align: top; }
        .label { color: #627887; font-size: 9px; font-weight: bold; letter-spacing: 1px; text-transform: uppercase; }
        .value { color: #001a29; font-size: 14px; font-weight: bold; padding-top: 3px; }
        .intro { font-size: 13px; line-height: 1.7; margin: 0 0 18px; }
        .section-heading { color: #001a29; font-size: 14px; font-weight: bold; margin: 23px 0 9px; }
        .record { width: 100%; border-collapse: collapse; }
        .record th { color: #627887; font-size: 9px; letter-spacing: .7px; text-align: left; text-transform: uppercase; padding: 7px; border-bottom: 1px solid #dce5e9; }
        .record td { padding: 8px 7px; border-bottom: 1px solid #edf1f3; vertical-align: top; }
        .record tr:last-child td { border-bottom: 0; }
        .seal { margin: 22px auto 0; border: 2px solid #39a900; color: #247500; width: 150px; padding: 9px; text-align: center; font-size: 10px; font-weight: bold; letter-spacing: 1px; }
        .footer { margin-top: 23px; padding-top: 11px; border-top: 1px solid #dce5e9; color: #627887; font-size: 9px; line-height: 1.6; text-align: center; }
    </style>
</head>
<body>
    <div class="topline"></div>
    <div class="brand">CONTROL ECP · CULTURA DE PAZ</div>
    <h1>Comprobante de certificación</h1>
    <p class="subtitle">Seguimiento formativo por momento</p>

    <div class="summary">
        <table>
            <tr>
                <td width="30%">
                    <div class="label">Ficha</div>
                    <div class="value">{{ $curso->code }}</div>
                </td>
                <td width="45%">
                    <div class="label">Programa de formación</div>
                    <div class="value">{{ $curso->program?->name ?: 'No especificado' }}</div>
                </td>
                <td>
                    <div class="label">Momento</div>
                    <div class="value">{{ $momento->orden }} · {{ $momento->nombre }}</div>
                </td>
            </tr>
        </table>
    </div>

    <p class="intro">
        Se deja constancia de que el momento <strong>{{ $momento->nombre }}</strong> de la ficha
        <strong>{{ $curso->code }}</strong> fue certificado por las personas responsables que se relacionan a continuación.
    </p>

    <div class="section-heading">Actividades del momento</div>
    <table class="record">
        <thead>
            <tr><th width="12%">Número</th><th width="34%">Actividad</th><th>Objetivo</th></tr>
        </thead>
        <tbody>
            @forelse($actividades as $actividad)
                <tr>
                    <td>{{ $actividad->numero }}</td>
                    <td>{{ $actividad->nombre }}</td>
                    <td>{{ $actividad->objetivo ?: '—' }}</td>
                </tr>
            @empty
                <tr><td colspan="3">No hay actividades activas registradas para este momento.</td></tr>
            @endforelse
        </tbody>
    </table>

    <div class="section-heading">Registro de certificación</div>
    <table class="record">
        <thead>
            <tr><th>Fecha de certificación</th><th>Responsable</th><th>Rol</th></tr>
        </thead>
        <tbody>
            @foreach($certificaciones as $certificacion)
                <tr>
                    <td>{{ \Carbon\Carbon::parse($certificacion->fecha_certificacion, 'UTC')->timezone('America/Bogota')->format('d/m/Y g:i A') }}</td>
                    <td>{{ $certificacion->nombre_responsable ?: 'Responsable no disponible' }}</td>
                    <td>{{ $certificacion->responsable_tipo === 'instructor' ? 'Instructor' : 'Administrador' }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>

    <div class="seal">MOMENTO<br>CERTIFICADO</div>
    <div class="footer">
        Comprobante generado el {{ now()->timezone('America/Bogota')->format('d/m/Y g:i A') }} por Control ECP.<br>
        Este documento acredita el seguimiento interno del momento; no reemplaza la certificación oficial expedida en SOFIA Plus.
    </div>
</body>
</html>
