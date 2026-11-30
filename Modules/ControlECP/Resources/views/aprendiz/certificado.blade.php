@extends('controlecp::components.layouts.dashboard')

@push('styles')
<style>
    .apr-cert-header { padding:1.35rem 1.5rem; border-radius:20px; background:linear-gradient(120deg,#001A29,#00324D); color:#fff; }
    .apr-cert-header h1 { color:#fff; }
    .apr-cert-header p { color:#c7d4da; }
    .apr-cert-card { overflow:hidden; border:1px solid #e0ece4; border-radius:16px; background:#fff; box-shadow:0 2px 10px rgba(0,26,41,.05); }
    .apr-cert-kpi { min-height:125px; padding:1.1rem 1.25rem; border:1px solid; border-radius:16px; background:#fff; box-shadow:0 2px 10px rgba(0,26,41,.05); transition:transform .18s ease, box-shadow .18s ease; }
    .apr-cert-kpi:hover { transform:translateY(-2px); box-shadow:0 8px 22px rgba(0,26,41,.1); }
    .apr-cert-kpi-label { color:#475569; font-size:.9rem; font-weight:600; }
    .apr-cert-kpi-value { margin-top:.4rem; font-size:2rem; font-weight:800; line-height:1; }
    .apr-cert-kpi-icon { display:flex; width:42px; height:42px; align-items:center; justify-content:center; border-radius:50%; font-size:1rem; }
    .apr-cert-card-header { display:flex; flex-wrap:wrap; align-items:center; justify-content:space-between; gap:1rem; padding:1.1rem 1.25rem; border-bottom:1px solid #edf1f3; }
    .apr-cert-moments-grid { display:grid; grid-template-columns:repeat(auto-fit,minmax(min(100%,290px),1fr)); gap:1rem; padding:1.25rem; }
    .apr-cert-moment-card { display:block; min-height:220px; padding:1.15rem; border:2px solid var(--momento-color,#e0e8ed); border-top-width:5px; border-radius:15px; background:#fff; color:#173042; text-decoration:none; transition:transform .18s ease, box-shadow .18s ease; }
    .apr-cert-moment-card--certified { background:linear-gradient(145deg,#fff 65%,#f0fbf4); }
    .apr-cert-moment-card--ready { background:linear-gradient(145deg,#fff 65%,#fffaf0); }
    .apr-cert-moment-card--downloadable:hover,.apr-cert-moment-card--downloadable:focus-visible { transform:translateY(-2px); box-shadow:0 8px 22px rgba(0,26,41,.12); color:#173042; }
    .apr-cert-moment-card-top { display:flex; align-items:center; justify-content:space-between; gap:.75rem; margin-bottom:1rem; }
    .apr-cert-moment-order { color:#64748b; font-size:.78rem; font-weight:800; letter-spacing:.04em; text-transform:uppercase; }
    .apr-cert-moment-card h3 { min-height:3rem; margin:0 0 .55rem; font-size:1.1rem; font-weight:800; }
    .apr-cert-progress { height:9px; overflow:hidden; margin-top:.65rem; border-radius:999px; background:#e8eef1; }
    .apr-cert-progress span { display:block; height:100%; border-radius:inherit; background:#f59e0b; transition:width .25s ease; }
    .apr-cert-progress--certified span { background:#16a34a; }
    .apr-cert-moment-hint { display:flex; align-items:center; gap:.4rem; margin-top:1rem; font-size:.84rem; font-weight:700; }
    .apr-cert-moment-card--certified .apr-cert-moment-hint { color:#168653; }
    .apr-cert-moment-card--ready .apr-cert-moment-hint { color:#a16207; }
    .apr-cert-moment-card--pending .apr-cert-moment-hint { color:#64748b; }
    .apr-cert-status { display:inline-flex; align-items:center; gap:.35rem; padding:.3rem .65rem; border:1px solid transparent; border-radius:999px; font-size:.72rem; font-weight:800; white-space:nowrap; }
    .apr-cert-status--done { border-color:#a7e4c5; background:#d1fae5; color:#168653; }
    .apr-cert-status--pending { border-color:#f8e3b2; background:#fff7e6; color:#a16207; }
    .apr-cert-empty { padding:3rem 1.5rem; border:1px solid #e0ece4; border-radius:16px; background:#fff; text-align:center; }
    .apr-cert-empty-icon { display:grid; width:72px; height:72px; place-items:center; margin:0 auto 1rem; border-radius:50%; background:#fff7e6; color:#c47a00; font-size:1.8rem; }
    @media (max-width:575px) {
        .apr-cert-kpi { min-height:110px; }
    }
</style>
@endpush

@section('dashboard-content')
<div class="container-fluid px-3 py-3">
    <header class="apr-cert-header mb-4">
        <div class="small fw-semibold mb-1" style="color:#62E31D">Control ECP · Aprendiz</div>
        <h1 class="h3 fw-bold mb-1"><i class="fas fa-award me-2" style="color:#62E31D" aria-hidden="true"></i>Mi certificado</h1>
        <p class="mb-0 small">Consulta el avance de las actividades por momento y descarga el comprobante al certificarlo.</p>
    </header>

    @php
        $momentosCertificados = $records->sum('completados');
        $constanciasDisponibles = $momentosCertificados;
        $momentosPendientes = $records->sum(fn ($record) => $record['total'] - $record['completados']);
    @endphp
    <div class="row g-3 mb-4" aria-label="Resumen de certificación">
        <div class="col-12 col-md-4">
            <div class="apr-cert-kpi h-100" style="border-color:rgba(2,132,199,.35)">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <span class="apr-cert-kpi-label">Comprobantes disponibles</span>
                    <span class="apr-cert-kpi-icon" style="background:#e0f2fe;color:#0284c7"><i class="fas fa-file-pdf" aria-hidden="true"></i></span>
                </div>
                <div class="apr-cert-kpi-value" style="color:#0284c7">{{ $constanciasDisponibles }}</div>
                <div class="small text-muted mt-2">Un comprobante por cada momento certificado</div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="apr-cert-kpi h-100" style="border-color:rgba(22,163,74,.35)">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <span class="apr-cert-kpi-label">Momentos certificados</span>
                    <span class="apr-cert-kpi-icon" style="background:#dcfce7;color:#16a34a"><i class="fas fa-circle-check" aria-hidden="true"></i></span>
                </div>
                <div class="apr-cert-kpi-value" style="color:#16a34a">{{ $momentosCertificados }}</div>
            </div>
        </div>
        <div class="col-12 col-md-4">
            <div class="apr-cert-kpi h-100" style="border-color:rgba(245,158,11,.4)">
                <div class="d-flex justify-content-between align-items-start gap-2">
                    <span class="apr-cert-kpi-label">Momentos pendientes</span>
                    <span class="apr-cert-kpi-icon" style="background:#fff7e6;color:#c47a00"><i class="fas fa-hourglass-half" aria-hidden="true"></i></span>
                </div>
                <div class="apr-cert-kpi-value" style="color:#c47a00">{{ $momentosPendientes }}</div>
            </div>
        </div>
    </div>

    @if($records->isEmpty())
        <div class="apr-cert-empty">
            <div class="apr-cert-empty-icon"><i class="fas fa-id-card" aria-hidden="true"></i></div>
            <h2 class="h5 fw-bold">No encontramos una ficha asociada a tu usuario</h2>
            <p class="text-muted mb-0">Solicita al administrador que revise tu inscripción para consultar el avance de certificación.</p>
        </div>
    @else
        <div class="d-flex flex-column gap-4">
            @foreach($records as $record)
                <section class="apr-cert-card">
                    <div class="apr-cert-card-header">
                        <div>
                            <div class="small text-muted">Ficha {{ $record['course']->code }}</div>
                            <h2 class="h5 fw-bold mb-1">{{ $record['course']->program?->name ?: 'Programa de formación' }}</h2>
                            <div class="small text-muted">{{ $record['completados'] }} de {{ $record['total'] }} momentos certificados</div>
                        </div>
                    </div>
                    <div class="apr-cert-moments-grid">
                        @forelse($record['momentos'] as $momento)
                            @php
                                $cardState = $momento['certificada']
                                    ? 'certified'
                                    : ($momento['porcentaje'] === 100 ? 'ready' : 'pending');
                                $cardClasses = "apr-cert-moment-card apr-cert-moment-card--{$cardState}";
                            @endphp
                            @if($momento['certificada'])
                                <a class="{{ $cardClasses }} apr-cert-moment-card--downloadable"
                                   style="--momento-color:{{ $momento['color'] }};"
                                   href="{{ route('controlecp.aprendiz.certificado.descargar_momento', [$record['course']->id, $momento['id']]) }}"
                                   aria-label="Descargar comprobante PDF del momento {{ $momento['nombre'] }}">
                            @else
                                <article class="{{ $cardClasses }}" style="--momento-color:{{ $momento['color'] }};">
                            @endif
                                    <div class="apr-cert-moment-card-top">
                                        <span class="apr-cert-moment-order">Momento {{ $momento['orden'] }}</span>
                                        <span class="apr-cert-status {{ $momento['certificada'] ? 'apr-cert-status--done' : 'apr-cert-status--pending' }}">
                                            <i class="fas {{ $momento['certificada'] ? 'fa-check-circle' : ($momento['porcentaje'] === 100 ? 'fa-clipboard-check' : 'fa-hourglass-half') }}" aria-hidden="true"></i>
                                            {{ $momento['certificada'] ? 'Certificado' : ($momento['porcentaje'] === 100 ? 'Listo para aval' : 'En progreso') }}
                                        </span>
                                    </div>
                                    <h3>{{ $momento['nombre'] }}</h3>
                                    <div class="small text-muted">
                                        {{ $momento['actividades_completadas'] }} de {{ $momento['actividades_total'] }} actividades completadas
                                    </div>
                                    <div class="apr-cert-progress {{ $momento['certificada'] ? 'apr-cert-progress--certified' : '' }}"
                                         role="progressbar"
                                         aria-label="Avance del momento {{ $momento['nombre'] }}"
                                         aria-valuemin="0"
                                         aria-valuemax="100"
                                         aria-valuenow="{{ $momento['porcentaje'] }}">
                                        <span style="width:{{ $momento['porcentaje'] }}%"></span>
                                    </div>
                                    <div class="d-flex justify-content-between small mt-1">
                                        <span>Avance</span><strong>{{ $momento['porcentaje'] }}%</strong>
                                    </div>
                                    <div class="apr-cert-moment-hint">
                                        @if($momento['certificada'])
                                            <i class="fas fa-file-pdf" aria-hidden="true"></i>
                                            <span>Haz clic para descargar el comprobante PDF</span>
                                        @elseif($momento['actividades_total'] === 0)
                                            <i class="fas fa-circle-info" aria-hidden="true"></i>
                                            <span>Este momento aún no tiene actividades activas</span>
                                        @elseif($momento['porcentaje'] === 100)
                                            <i class="fas fa-bell" aria-hidden="true"></i>
                                            <span>Actividades completas; pendiente de certificación</span>
                                        @else
                                            <i class="fas fa-list-check" aria-hidden="true"></i>
                                            <span>Completa las actividades para avanzar</span>
                                        @endif
                                    </div>
                            @if($momento['certificada'])
                                </a>
                            @else
                                </article>
                            @endif
                        @empty
                            <div class="p-4 text-center text-muted">Aún no hay momentos configurados para consultar.</div>
                        @endforelse
                        </div>
                </section>
            @endforeach
        </div>
    @endif
</div>
@endsection
