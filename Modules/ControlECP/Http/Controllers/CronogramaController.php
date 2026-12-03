<?php

namespace Modules\ControlECP\Http\Controllers;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\ControlECP\Entities\ActividadEcp;
use Modules\ControlECP\Entities\Cronograma;
use Modules\ControlECP\Entities\CronogramaHistorial;
use Modules\ControlECP\Entities\CronogramaRecurso;
use Modules\ControlECP\Entities\DisponibilidadCronograma;
use Modules\ControlECP\Entities\Inventario;
use Modules\ControlECP\Entities\Momento;
use Modules\ControlECP\Entities\Notificacion;
use Modules\ControlECP\Rules\NotWeekendOrColombianHoliday;
use Modules\ControlECP\Services\ColombianWorkingDayService;
use Modules\SICA\Entities\Course;

class CronogramaController extends Controller
{
    /**
     * HU-006: Vista principal del Cronograma para Administrador
     * Vista Calendario, Vista Lista, Semáforo y Filtros.
     */
    public function index(Request $request)
    {
        $user = Auth::user();
        if (!$user || !$user->hasRole('controlecp.admin')) {
            return /* Env�a al usuario a la ruta indicada despu�s de terminar la acci�n. */ redirect()->route('controlecp.index')
                ->with('error', 'No tienes permisos para acceder a la gestión de cronograma.');
        }

        $disponibilidadActividades = DisponibilidadCronograma::where('id_usuario', Auth::id())
            ->where('vigente', true)
            ->orderBy('dia_semana')
            ->orderBy('hora_inicio')
            ->get();

        // ── 1. Construcción de Query con Filtros ──────────────────
        $query = Cronograma::with([
            'actividad.momento',
            'ficha.program',
            'instructor.person',
            'creador.person',
            'recursos.inventario',
        ]);

        // Filtro por Ficha
        if ($request->filled('ficha_id')) {
            $query->where('id_ficha', $request->ficha_id);
        } elseif ($request->filled('ficha')) {
            $ficha = trim($request->input('ficha'));
            $query->whereHas('ficha', fn ($q) => $q->where('code', 'like', "%{$ficha}%"));
        }

        // Filtro por Instructor
        if ($request->filled('id_users_instructor')) {
            $query->where('id_instructor', $request->id_users_instructor);
        }

        // Filtro por Momento Pedagógico
        if ($request->filled('id_momentos')) {
            $query->whereHas('actividad', function ($q) use ($request) {
                $q->where('id_momentos', $request->id_momentos);
            });
        }

        // Filtro por Estado
        if ($request->filled('estado')) {
            $query->where('estado', $request->estado);
        }

        // Filtro por Rango de Fechas
        if ($request->filled('fecha_desde')) {
            $query->whereDate('fecha', '>=', $request->fecha_desde);
        }
        if ($request->filled('fecha_hasta')) {
            $query->whereDate('fecha', '<=', $request->fecha_hasta);
        }

        // Búsqueda por texto (actividad, ficha, lugar)
        if ($request->filled('search')) {
            $term = trim($request->search);
            $query->where(function ($q) use ($term) {
                $q->where('lugar', 'like', "%{$term}%")
                  ->orWhereHas('actividad', function ($qa) use ($term) {
                      $qa->where('nombre', 'like', "%{$term}%")
                         ->orWhere('numero', 'like', "%{$term}%");
                  })
                  ->orWhereHas('ficha', function ($qf) use ($term) {
                      $qf->where('code', 'like', "%{$term}%");
                  })
                  ->orWhereHas('instructor.person', function ($qp) use ($term) {
                      $qp->where('first_name', 'like', "%{$term}%")
                         ->orWhere('first_last_name', 'like', "%{$term}%");
                  });
            });
        }

        $todasSesiones = $query->orderBy('fecha', 'asc')
                               ->orderBy('hora_inicio', 'asc')
                               ->get();

        // Filtro adicional por Semáforo si se especificó
        if ($request->filled('semaforo') && $request->semaforo !== 'todos') {
            $filtroSem = $request->semaforo;
            $todasSesiones = $todasSesiones->filter(function ($item) use ($filtroSem) {
                if ($filtroSem === 'sin_color') {
                    return /* Devuelve el resultado de este m�todo. */ is_null($item->semaforo);
                }
                return /* Devuelve el resultado obtenido de la consulta o acci�n. */ $item->semaforo === $filtroSem;
            });
        }

        $paginaActual = LengthAwarePaginator::resolveCurrentPage();
        $sesionesPaginadas = new LengthAwarePaginator(
            $todasSesiones->forPage($paginaActual, 10)->values(),
            $todasSesiones->count(),
            10,
            $paginaActual,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        // ── 2. Estadísticas de Semáforo (Criterio 6) ───────────────
        $todasParaEstadisticas = Cronograma::all();
        $conteoRojo = 0;
        $conteoAmarillo = 0;
        $conteoVerde = 0;
        $conteoPospuestas = 0;
        $conteoFinalizadas = 0;
        $conteoCanceladas = 0;

        foreach ($todasParaEstadisticas as $sesion) { /* Recorre uno por uno los elementos de esta lista. */
            if ($sesion->estado === 'Pospuesta') {
                $conteoPospuestas++;
            } elseif ($sesion->estado === 'Finalizada') {
                $conteoFinalizadas++;
            } elseif ($sesion->estado === 'Cancelada') {
                $conteoCanceladas++;
            } elseif ($sesion->estado === 'Pendiente') {
                $sem = $sesion->semaforo;
                if ($sem === 'rojo') {
                    $conteoRojo++;
                } elseif ($sem === 'amarillo') {
                    $conteoAmarillo++;
                } elseif ($sem === 'verde') {
                    $conteoVerde++;
                }
            }
        }

        $stats = [
            'total'       => $todasParaEstadisticas->count(),
            'pendientes'  => $conteoRojo + $conteoAmarillo + $conteoVerde,
            'rojo'        => $conteoRojo,
            'amarillo'    => $conteoAmarillo,
            'verde'       => $conteoVerde,
            'pospuestas'  => $conteoPospuestas,
            'finalizadas' => $conteoFinalizadas,
            'canceladas'  => $conteoCanceladas,
        ];

        // ── 3. Catálogos para Modales y Filtros ───────────────────
        $fichas = Course::where('status', 'Activo')
            ->with('program')
            ->orderBy('code')
            ->get();

        $momentos = Momento::with(['actividades' => fn($q) => $q->where('estado', 'Activo')])
            ->orderBy('orden')
            ->get();

        $actividades = ActividadEcp::where('estado', 'Activo')
            ->with('momento')
            ->orderBy('id_momentos')
            ->orderBy('numero')
            ->get();

        $instructores = $this->obtenerPersonasResponsablesCronograma()
            ->map(fn (User $responsable) => [
                'id' => $responsable->id,
                'nombre' => $this->nombreResponsableCronograma($responsable),
            ]);

        // Recursos de inventario disponibles
        $recursosInventario = Inventario::where('estado', '!=', 'Inactivo')
            ->where('cantidad_disponible', '>', 0)
            ->orderBy('nombre')
            ->get();

        return /* Muestra la pantalla solicitada con los datos preparados. */ view('controlecp::administrador.cronograma', compact(
            'todasSesiones',
            'sesionesPaginadas',
            'stats',
            'fichas',
            'momentos',
            'actividades',
            'instructores',
            'recursosInventario',
            'disponibilidadActividades'
        ));
    }

    /**
     * Endpoint JSON de eventos para el calendario mensual.
     */
    public function getEventos(Request $request): JsonResponse
    {
        $query = Cronograma::with([
            'actividad.momento',
            'ficha.program',
            'instructor.person',
            'recursos.inventario',
        ]);
        $diasNoLaborales = [];

        // Filtrar por año y mes si se envían
        if ($request->filled('year') && $request->filled('month')) {
            $year = (int) $request->year;
            $month = (int) $request->month;
            $mesCalendario = Carbon::createFromDate($year, $month, 1);
            $inicioCalendario = $mesCalendario->copy()->startOfMonth()->startOfWeek(Carbon::MONDAY);
            $finCalendario = $mesCalendario->copy()->endOfMonth()->endOfWeek(Carbon::SUNDAY);
            $inicioMes = $inicioCalendario->toDateString();
            $finMes = $finCalendario->toDateString();
            $query->whereBetween('fecha', [$inicioMes, $finMes]);

            $calendarioLaboral = app(ColombianWorkingDayService::class);
            for ($fecha = $inicioCalendario->copy(); $fecha->lte($finCalendario); $fecha->addDay()) {
                if (! $calendarioLaboral->isWorkingDay($fecha->toDateString())) {
                    $diasNoLaborales[] = $fecha->toDateString();
                }
            }
        }

        if ($request->filled('ficha_id')) {
            $query->where('id_ficha', $request->ficha_id);
        } elseif ($request->filled('ficha')) {
            $ficha = trim($request->input('ficha'));
            $query->whereHas('ficha', fn ($q) => $q->where('code', 'like', "%{$ficha}%"));
        }
        if ($request->filled('id_users_instructor')) {
            $query->where('id_instructor', $request->id_users_instructor);
        }
        if ($request->filled('id_momentos')) {
            $query->whereHas('actividad', function ($q) use ($request) {
                $q->where('id_momentos', $request->id_momentos);
            });
        }
        if ($request->filled('estado')) {
            $query->where('estado', $request->estado);
        }

        $eventos = $query->get()->map(function ($sesion) {
            $p = $sesion->instructor?->person;
            $nomInstructor = $p ? "{$p->first_name} {$p->first_last_name}" : ($sesion->instructor?->nickname ?? 'Sin asignar');

            return /* Devuelve el resultado de este m�todo. */ [
                'id'                 => $sesion->id_cronograma,
                'titulo'             => $sesion->titulo_calendario, // Criterio 1: Actividad X – Momento Y
                'actividad_nombre'   => $sesion->actividad?->nombre ?? 'Actividad',
                'actividad_numero'   => $sesion->actividad?->numero ?? '',
                'momento_nombre'     => $sesion->actividad?->momento?->nombre ?? '',
                'momento_color'      => $sesion->actividad?->momento?->color ?? '#39A900',
                'ficha_codigo'       => $sesion->ficha?->code ?? 'Ficha',
                'ficha_programa'     => $sesion->ficha?->program?->name ?? '',
                'fecha'              => $sesion->fecha ? Carbon::parse($sesion->fecha)->toDateString() : '',
                'fecha_formateada'   => $sesion->fecha ? Carbon::parse($sesion->fecha)->translatedFormat('d M Y') : '',
                'hora_inicio'        => $sesion->hora_inicio,
                'hora_fin'           => $sesion->hora_fin,
                'horario'            => $sesion->horario_formateado,
                'lugar'              => $sesion->lugar,
                'estado'             => $sesion->estado,
                'semaforo'           => $sesion->semaforo, // Criterio 6: rojo, amarillo, verde o null
                'semaforo_texto'     => $sesion->semaforo_texto,
                'dias_restantes'     => $sesion->dias_restantes,
                'id_users_instructor'      => $sesion->id_instructor,
                'instructor_nombre'  => $nomInstructor,
                'recursos_count'     => $sesion->recursos->count(),
                'recursos'           => $sesion->recursos->map(fn($r) => [
                    'id_inventario' => $r->id_inventario,
                    'nombre'        => $r->inventario?->nombre ?? 'Recurso',
                    'cantidad'      => $r->cantidad,
                ]),
                'fecha_original'     => $sesion->fecha_original ? Carbon::parse($sesion->fecha_original)->toDateString() : null,
                'motivo_posposicion' => $sesion->motivo_posposicion,
            ];
        });

        return /* Devuelve los datos en formato JSON para la interfaz. */ response()->json([
            'success' => true,
            'data' => $eventos,
            'dias_no_laborales' => $diasNoLaborales,
        ]);
    }

    /**
     * Retorna detalle completo en JSON de una programación específica.
     */
    public function show($id): JsonResponse
    {
        $sesion = Cronograma::with([
            'actividad.momento',
            'ficha.program',
            'instructor.person',
            'creador.person',
            'finalizador.person',
            'recursos.inventario',
            'historial.autor.person',
            'historial.instructorAnterior.person',
            'historial.instructorNuevo.person',
        ])->find($id);

        if (!$sesion) {
            return /* Devuelve los datos en formato JSON para la interfaz. */ response()->json(['success' => false, 'message' => 'Sesión no encontrada.'], 404);
        }

        $p = $sesion->instructor?->person;
        $nomInstructor = $p ? "{$p->first_name} {$p->first_last_name}" : ($sesion->instructor?->nickname ?? 'Sin asignar');

        $c = $sesion->creador?->person;
        $nomCreador = $c ? "{$c->first_name} {$c->first_last_name}" : ($sesion->creador?->nickname ?? 'Administrador');

        return /* Devuelve los datos en formato JSON para la interfaz. */ response()->json([
            'success' => true,
            'data'    => [
                'id_cronograma'      => $sesion->id_cronograma,
                'id_actividades'       => $sesion->id_actividades,
                'actividad_nombre'   => $sesion->actividad?->nombre,
                'actividad_numero'   => $sesion->actividad?->numero,
                'id_momento'         => $sesion->actividad?->id_momentos,
                'momento_nombre'     => $sesion->actividad?->momento?->nombre,
                'id_ficha'           => $sesion->id_ficha,
                'ficha_code'         => $sesion->ficha?->code,
                'ficha_programa'     => $sesion->ficha?->program?->name,
                'id_instructor'      => $sesion->id_instructor,
                'instructor_nombre'  => $nomInstructor,
                'creador_nombre'     => $nomCreador,
                'fecha'              => $sesion->fecha ? Carbon::parse($sesion->fecha)->toDateString() : '',
                'fecha_formateada'   => $sesion->fecha ? Carbon::parse($sesion->fecha)->translatedFormat('l, d \d\e F \d\e Y') : '',
                'hora_inicio'        => substr($sesion->hora_inicio, 0, 5),
                'hora_fin'           => substr($sesion->hora_fin, 0, 5),
                'horario'            => $sesion->horario_formateado,
                'lugar'              => $sesion->lugar,
                'estado'             => $sesion->estado,
                'semaforo'           => $sesion->semaforo,
                'semaforo_texto'     => $sesion->semaforo_texto,
                'dias_restantes'     => $sesion->dias_restantes,
                'fecha_original'     => $sesion->fecha_original ? Carbon::parse($sesion->fecha_original)->toDateString() : null,
                'motivo_posposicion' => $sesion->motivo_posposicion,
                'recursos'           => $sesion->recursos->map(fn($r) => [
                    'id_cronograma_recurso' => $r->id_cronograma_recurso,
                    'id_inventario'         => $r->id_inventario,
                    'nombre'                => $r->inventario?->nombre ?? 'Recurso',
                    'cantidad'              => $r->cantidad,
                    'disponible_actual'     => $r->inventario?->cantidad_disponible ?? 0,
                ]),
                'historial'          => $sesion->historial->map(function ($h) {
                    $aut = $h->autor?->person;
                    $nomAut = $aut ? "{$aut->first_name} {$aut->first_last_name}" : ($h->autor?->nickname ?? 'Sistema');
                    $ant = $h->instructorAnterior?->person;
                    $nomAnt = $ant ? "{$ant->first_name} {$ant->first_last_name}" : null;
                    $nue = $h->instructorNuevo?->person;
                    $nomNue = $nue ? "{$nue->first_name} {$nue->first_last_name}" : null;

                    return /* Devuelve el resultado de este m�todo. */ [
                        'accion'              => $h->accion,
                        'motivo'              => $h->motivo,
                        'fecha_anterior'      => $h->fecha_anterior ? Carbon::parse($h->fecha_anterior)->toDateString() : null,
                        'fecha_nueva'         => $h->fecha_nueva ? Carbon::parse($h->fecha_nueva)->toDateString() : null,
                        'autor'               => $nomAut,
                        'instructor_anterior' => $nomAnt,
                        'instructor_nuevo'    => $nomNue,
                        'fecha_registro'      => $h->fecha ? Carbon::parse($h->fecha)->translatedFormat('d M Y, h:i A') : $h->created_at->format('d/m/Y H:i'),
                    ];
                }),
            ],
        ]);
    }

    /**
     * Criterio 1 & 2: Programar actividad y validar campos obligatorios.
     * Criterio 3: Validar disponibilidad del instructor.
     * Criterio 4: Asociar recursos con validación de disponibilidad.
     * Criterio 12: Notificar al instructor responsable.
     */
    public function store(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (!$user || !$user->hasRole('controlecp.admin')) {
            return /* Devuelve los datos en formato JSON para la interfaz. */ response()->json(['success' => false, 'message' => 'Sin permisos.'], 403);
        }

        // Criterio 2: Validar campos obligatorios
        $request->validate([
            'id_actividades'  => 'required|exists:actividades,id_actividades',
            'id_ficha'      => 'required|exists:courses,id',
            'id_instructor' => 'required|exists:users,id',
            'fecha'         => ['required', 'date', new NotWeekendOrColombianHoliday()],
            'hora_inicio'   => ['required', 'date_format:H:i', 'after_or_equal:08:00', 'before:15:00'],
            'hora_fin'      => ['required', 'date_format:H:i', 'after:hora_inicio', 'before_or_equal:15:00'],
            'lugar'         => 'required|string|max:200',
            'recursos'      => 'nullable|array',
            'recursos.*.id_inventario' => 'required|exists:inventario,id_inventario',
            'recursos.*.cantidad'      => 'required|integer|min:1',
        ], [
            'id_actividades.required'  => 'La actividad es obligatoria.',
            'id_actividades.exists'    => 'La actividad seleccionada no es válida.',
            'id_ficha.required'      => 'La ficha de formación es obligatoria.',
            'id_ficha.exists'        => 'La ficha seleccionada no existe.',
            'id_instructor.required' => 'La persona responsable es obligatoria.',
            'id_instructor.exists'   => 'La persona responsable seleccionada no existe.',
            'fecha.required'         => 'La fecha de programación es obligatoria.',
            'fecha.date'             => 'La fecha ingresada no tiene un formato válido.',
            'hora_inicio.required'   => 'La hora de inicio es obligatoria.',
            'hora_inicio.after_or_equal' => 'La actividad debe iniciar a partir de las 8:00 a. m.',
            'hora_inicio.before' => 'La actividad debe iniciar antes de las 3:00 p. m.',
            'hora_fin.required'      => 'La hora de fin es obligatoria.',
            'hora_fin.after'         => 'La hora de fin debe ser posterior a la hora de inicio.',
            'hora_fin.before_or_equal' => 'La actividad debe finalizar como máximo a las 3:00 p. m.',
            'lugar.required'         => 'El lugar o aula es obligatorio.',
        ]);

        // Criterio 3: Validar disponibilidad del instructor
        $conflicto = $this->validarDisponibilidadInstructor(
            (int) $request->id_instructor,
            $request->fecha,
            $request->hora_inicio,
            $request->hora_fin
        );

        if ($conflicto) {
            return /* Devuelve los datos en formato JSON para la interfaz. */ response()->json([
                'success' => false,
                'message' => $conflicto,
                'field'   => 'id_instructor',
            ], 422);
        }

        // Criterio 4: Validar disponibilidad de recursos
        $recursosAAsociar = $request->input('recursos', []);
        $validacionRecursos = $this->validarRecursosDisponibles($recursosAAsociar);
        if ($validacionRecursos !== true) {
            return /* Devuelve los datos en formato JSON para la interfaz. */ response()->json([
                'success' => false,
                'message' => $validacionRecursos,
                'field'   => 'recursos',
            ], 422);
        }

        DB::beginTransaction();
        try {
            // Criterio 1: Registrar con estado "Pendiente"
            $cronograma = Cronograma::create([
                'id_actividades'       => $request->id_actividades,
                'id_ficha'           => $request->id_ficha,
                'id_instructor'      => $request->id_instructor,
                'id_usuario_creador' => $user->id,
                'fecha'              => $request->fecha,
                'hora_inicio'        => $request->hora_inicio,
                'hora_fin'           => $request->hora_fin,
                'lugar'              => trim($request->lugar),
                'estado'             => 'Pendiente',
            ]);

            // Criterio 4: Asociar recursos y reservar
            foreach ($recursosAAsociar as $itemRecurso) { /* Recorre uno por uno los elementos de esta lista. */
                CronogramaRecurso::create([
                    'id_cronograma' => $cronograma->id_cronograma,
                    'id_inventario' => $itemRecurso['id_inventario'],
                    'cantidad'      => (int) $itemRecurso['cantidad'],
                ]);

                // Descontar temporalmente o reservar cantidad disponible
                $inv = Inventario::find($itemRecurso['id_inventario']);
                if ($inv && $inv->cantidad_disponible >= $itemRecurso['cantidad']) {
                    $inv->decrement('cantidad_disponible', (int) $itemRecurso['cantidad']);
                }
            }

            // Historial de auditoría
            CronogramaHistorial::create([
                'id_cronograma'    => $cronograma->id_cronograma,
                'id_usuario_autor' => $user->id,
                'accion'           => 'crear',
                'fecha_nueva'      => $request->fecha,
                'motivo'           => 'Programación inicial de actividad en cronograma.',
                'fecha'            => now(),
            ]);

            // Criterio 12: Notificar al instructor responsable
            $actividadObj = ActividadEcp::with('momento')->find($request->id_actividades);
            $fichaObj = Course::find($request->id_ficha);
            $fechaHumana = Carbon::parse($request->fecha)->format('d/m/Y');

            Notificacion::crear(
                idReceptor: (int) $request->id_instructor,
                idCausante: $user->id,
                titulo: "Nueva Actividad Programada",
                mensaje: "Se te ha programado la actividad '{$actividadObj?->nombre}' con la ficha {$fichaObj?->code} para el {$fechaHumana} de {$request->hora_inicio} a {$request->hora_fin} en {$request->lugar}.",
                referenciaTipo: 'cronograma',
                referenciaId: $cronograma->id_cronograma,
                claveEvento: 'programar'
            );

            DB::commit();

            return /* Devuelve los datos en formato JSON para la interfaz. */ response()->json([
                'success' => true,
                'message' => '¡Actividad programada exitosamente con estado Pendiente!',
                'data'    => [
                    'id_cronograma'     => $cronograma->id_cronograma,
                    'titulo_calendario' => $cronograma->titulo_calendario,
                ],
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            return /* Devuelve los datos en formato JSON para la interfaz. */ response()->json([
                'success' => false,
                'message' => 'Error al guardar la programación: ' . $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Criterio 8: Editar programación (modificar fecha, horario, lugar, ficha o recursos).
     * Notifica a los involucrados y muestra confirmación.
     */
    public function update(Request $request, $id): JsonResponse
    {
        $user = Auth::user();
        if (!$user || !$user->hasRole('controlecp.admin')) {
            return /* Devuelve los datos en formato JSON para la interfaz. */ response()->json(['success' => false, 'message' => 'Sin permisos.'], 403);
        }

        $cronograma = Cronograma::with('recursos')->find($id);
        if (!$cronograma) {
            return /* Devuelve los datos en formato JSON para la interfaz. */ response()->json(['success' => false, 'message' => 'Programación no encontrada.'], 404);
        }
        if ($cronograma->estado === 'Cancelada') {
            return response()->json(['success' => false, 'message' => 'No se puede editar una programación desactivada.'], 422);
        }

        $request->validate([
            'id_actividades'  => 'required|exists:actividades,id_actividades',
            'id_ficha'      => 'required|exists:courses,id',
            'fecha'         => ['required', 'date', new NotWeekendOrColombianHoliday()],
            'hora_inicio'   => ['required', 'date_format:H:i', 'after_or_equal:08:00', 'before:15:00'],
            'hora_fin'      => ['required', 'date_format:H:i', 'after:hora_inicio', 'before_or_equal:15:00'],
            'lugar'         => 'required|string|max:200',
            'recursos'      => 'nullable|array',
            'recursos.*.id_inventario' => 'required|exists:inventario,id_inventario',
            'recursos.*.cantidad'      => 'required|integer|min:1',
        ], [
            'hora_fin.before_or_equal' => 'La hora de fin debe ser como máximo las 3:00 p. m.',
        ]);

        // Criterio 3: Validar disponibilidad del instructor en nuevo horario
        $conflicto = $this->validarDisponibilidadInstructor(
            (int) $cronograma->id_instructor,
            $request->fecha,
            $request->hora_inicio,
            $request->hora_fin,
            (int) $cronograma->id_cronograma
        );

        if ($conflicto) {
            return /* Devuelve los datos en formato JSON para la interfaz. */ response()->json([
                'success' => false,
                'message' => $conflicto,
                'field'   => 'hora_inicio',
            ], 422);
        }

        DB::beginTransaction();
        try {
            $fechaAnterior = $cronograma->fecha;

            // Devolver cantidades anteriores de recursos a inventario
            foreach ($cronograma->recursos as $recursoViejo) { /* Recorre uno por uno los elementos de esta lista. */
                $inv = Inventario::find($recursoViejo->id_inventario);
                if ($inv) {
                    $inv->increment('cantidad_disponible', $recursoViejo->cantidad);
                }
            }
            // Eliminar recursos anteriores
            CronogramaRecurso::where('id_cronograma', $cronograma->id_cronograma)->delete();

            // Validar y asociar nuevos recursos
            $nuevosRecursos = $request->input('recursos', []);
            $valRecursos = $this->validarRecursosDisponibles($nuevosRecursos);
            if ($valRecursos !== true) {
                DB::rollBack();
                return /* Devuelve los datos en formato JSON para la interfaz. */ response()->json(['success' => false, 'message' => $valRecursos], 422);
            }

            foreach ($nuevosRecursos as $item) { /* Recorre uno por uno los elementos de esta lista. */
                CronogramaRecurso::create([
                    'id_cronograma' => $cronograma->id_cronograma,
                    'id_inventario' => $item['id_inventario'],
                    'cantidad'      => (int) $item['cantidad'],
                ]);
                $inv = Inventario::find($item['id_inventario']);
                if ($inv) {
                    $inv->decrement('cantidad_disponible', (int) $item['cantidad']);
                }
            }

            // Actualizar datos
            $cronograma->update([
                'id_actividades' => $request->id_actividades,
                'id_ficha'     => $request->id_ficha,
                'fecha'        => $request->fecha,
                'hora_inicio'  => $request->hora_inicio,
                'hora_fin'     => $request->hora_fin,
                'lugar'        => trim($request->lugar),
            ]);

            // Registrar en historial
            CronogramaHistorial::create([
                'id_cronograma'    => $cronograma->id_cronograma,
                'id_usuario_autor' => $user->id,
                'accion'           => 'editar',
                'fecha_anterior'   => $fechaAnterior,
                'fecha_nueva'      => $request->fecha,
                'motivo'           => $request->input('motivo_edicion', 'Actualización de datos de la sesión.'),
                'fecha'            => now(),
            ]);

            // Criterio 12: Notificar al instructor responsable
            $fechaFormateada = Carbon::parse($request->fecha)->format('d/m/Y');
            Notificacion::crear(
                idReceptor: (int) $cronograma->id_instructor,
                idCausante: $user->id,
                titulo: "Modificación de Actividad Programada",
                mensaje: "Se actualizaron los detalles de la actividad '{$cronograma->actividad?->nombre}'. Nueva fecha: {$fechaFormateada}, horario: {$request->hora_inicio} a {$request->hora_fin}, lugar: {$request->lugar}.",
                referenciaTipo: 'cronograma',
                referenciaId: $cronograma->id_cronograma,
                claveEvento: 'editar'
            );

            DB::commit();

            return /* Devuelve los datos en formato JSON para la interfaz. */ response()->json([
                'success' => true,
                'message' => '¡Programación actualizada correctamente!',
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            return /* Devuelve los datos en formato JSON para la interfaz. */ response()->json(['success' => false, 'message' => 'Error al actualizar: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Criterio 10: Reasignar instructor
     * Valida que el nuevo instructor esté libre, registra el cambio y notifica al anterior y al nuevo.
     */
    public function reasignar(Request $request, $id): JsonResponse
    {
        $user = Auth::user();
        if (!$user || !$user->hasRole('controlecp.admin')) {
            return /* Devuelve los datos en formato JSON para la interfaz. */ response()->json(['success' => false, 'message' => 'Sin permisos.'], 403);
        }

        $cronograma = Cronograma::with(['actividad', 'ficha'])->find($id);
        if (!$cronograma) {
            return /* Devuelve los datos en formato JSON para la interfaz. */ response()->json(['success' => false, 'message' => 'Programación no encontrada.'], 404);
        }
        if ($cronograma->estado === 'Cancelada') {
            return response()->json(['success' => false, 'message' => 'No se puede reasignar una programación desactivada.'], 422);
        }

        $request->validate([
            'nuevo_instructor_id' => 'required|exists:users,id',
            'motivo_reasignacion' => 'required|string|min:10|max:200',
        ], [
            'nuevo_instructor_id.required' => 'Debes seleccionar la nueva persona responsable.',
            'nuevo_instructor_id.exists'   => 'La persona responsable seleccionada no existe.',
            'motivo_reasignacion.required' => 'El motivo de reasignación es obligatorio.',
        ]);

        $nuevoInstructorId = (int) $request->nuevo_instructor_id;
        $instructorAnteriorId = (int) $cronograma->id_instructor;

        if ($nuevoInstructorId === $instructorAnteriorId) {
            return /* Devuelve los datos en formato JSON para la interfaz. */ response()->json([
                'success' => false,
                'message' => 'La persona seleccionada ya es la responsable actual.',
            ], 422);
        }

        // Criterio 10: Validar que el nuevo instructor esté libre en esa fecha y horario
        $conflicto = $this->validarDisponibilidadInstructor(
            $nuevoInstructorId,
            $cronograma->fecha,
            $cronograma->hora_inicio,
            $cronograma->hora_fin,
            (int) $cronograma->id_cronograma
        );

        if ($conflicto) {
            return /* Devuelve los datos en formato JSON para la interfaz. */ response()->json([
                'success' => false,
                'message' => "Conflicto: {$conflicto}",
                'field'   => 'nuevo_instructor_id',
            ], 422);
        }

        DB::beginTransaction();
        try {
            $cronograma->update([
                'id_instructor' => $nuevoInstructorId,
            ]);

            // Auditoría en historial
            CronogramaHistorial::create([
                'id_cronograma'                  => $cronograma->id_cronograma,
                'id_usuario_autor'               => $user->id,
                'id_usuario_instructor_anterior' => $instructorAnteriorId,
                'id_usuario_instructor_nuevo'    => $nuevoInstructorId,
                'accion'                         => 'reasignar',
                'fecha_nueva'                    => $cronograma->fecha,
                'motivo'                         => trim($request->motivo_reasignacion),
                'fecha'                          => now(),
            ]);

            $fechaSesion = Carbon::parse($cronograma->fecha)->format('d/m/Y');
            $actNombre = $cronograma->actividad?->nombre ?? 'Actividad';

            // Notificar al instructor anterior
            Notificacion::crear(
                idReceptor: $instructorAnteriorId,
                idCausante: $user->id,
                titulo: "Reasignación de Actividad",
                mensaje: "Has sido desasignado de la actividad '{$actNombre}' del {$fechaSesion}. Motivo: {$request->motivo_reasignacion}.",
                referenciaTipo: 'cronograma',
                referenciaId: $cronograma->id_cronograma,
                claveEvento: 'reasignar'
            );

            // Notificar al nuevo instructor
            Notificacion::crear(
                idReceptor: $nuevoInstructorId,
                idCausante: $user->id,
                titulo: "Nueva Actividad Asignada",
                mensaje: "Se te ha asignado como responsable de la actividad '{$actNombre}' para el {$fechaSesion} en el horario {$cronograma->horario_formateado}.",
                referenciaTipo: 'cronograma',
                referenciaId: $cronograma->id_cronograma,
                claveEvento: 'reasignar'
            );

            DB::commit();

            return /* Devuelve los datos en formato JSON para la interfaz. */ response()->json([
                'success' => true,
                'message' => '¡Persona responsable reasignada con éxito y notificaciones enviadas!',
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            return /* Devuelve los datos en formato JSON para la interfaz. */ response()->json(['success' => false, 'message' => 'Error al reasignar: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Criterio 11: Posponer actividad
     * Asignándole nueva fecha y motivo. Cambia a "Pospuesta", conserva fecha original, registra motivo y notifica.
     */
    public function posponer(Request $request, $id): JsonResponse
    {
        $user = Auth::user();
        if (!$user || !$user->hasRole('controlecp.admin')) {
            return /* Devuelve los datos en formato JSON para la interfaz. */ response()->json(['success' => false, 'message' => 'Sin permisos.'], 403);
        }

        $cronograma = Cronograma::with('actividad')->find($id);
        if (!$cronograma) {
            return /* Devuelve los datos en formato JSON para la interfaz. */ response()->json(['success' => false, 'message' => 'Programación no encontrada.'], 404);
        }
        if ($cronograma->estado === 'Cancelada') {
            return response()->json(['success' => false, 'message' => 'No se puede posponer una programación desactivada.'], 422);
        }

        $request->validate([
            'nueva_fecha'   => ['required', 'date', 'after_or_equal:today', new NotWeekendOrColombianHoliday()],
            'hora_inicio'   => ['nullable', 'date_format:H:i', 'after_or_equal:08:00', 'before:15:00'],
            'hora_fin'      => ['nullable', 'date_format:H:i', 'after_or_equal:08:00', 'before_or_equal:15:00'],
            'motivo'        => 'required|string|min:10|max:200',
        ], [
            'nueva_fecha.required'        => 'La nueva fecha es obligatoria.',
            'nueva_fecha.after_or_equal'  => 'La nueva fecha debe ser igual o posterior a hoy.',
            'motivo.required'             => 'El motivo de posposición es obligatorio.',
            'motivo.min'                  => 'El motivo debe tener al menos 10 caracteres.',
            'motivo.max'                  => 'El motivo no puede superar los 200 caracteres.',
        ]);

        $nuevaHoraInicio = $request->hora_inicio ?: $cronograma->hora_inicio;
        $nuevaHoraFin    = $request->hora_fin ?: $cronograma->hora_fin;
        if ($nuevaHoraInicio < '08:00' || $nuevaHoraInicio >= '15:00'
            || $nuevaHoraFin <= $nuevaHoraInicio || $nuevaHoraFin > '15:00') {
            return response()->json([
                'success' => false,
                'message' => 'El horario debe estar entre las 8:00 a. m. y las 3:00 p. m., y la hora de fin debe ser posterior al inicio.',
            ], 422);
        }

        // Validar disponibilidad del instructor en la nueva fecha y hora
        $conflicto = $this->validarDisponibilidadInstructor(
            (int) $cronograma->id_instructor,
            $request->nueva_fecha,
            $nuevaHoraInicio,
            $nuevaHoraFin,
            (int) $cronograma->id_cronograma
        );

        if ($conflicto) {
            return /* Devuelve los datos en formato JSON para la interfaz. */ response()->json([
                'success' => false,
                'message' => "No se puede posponer a esa fecha/hora: {$conflicto}",
                'field'   => 'nueva_fecha',
            ], 422);
        }

        DB::beginTransaction();
        try {
            $fechaPrevia = $cronograma->fecha;
            $fechaOriginal = $cronograma->fecha_original ?: $fechaPrevia;

            $cronograma->update([
                'fecha_original'     => $fechaOriginal,
                'fecha'              => $request->nueva_fecha,
                'hora_inicio'        => $nuevaHoraInicio,
                'hora_fin'           => $nuevaHoraFin,
                'estado'             => 'Pospuesta',
                'motivo_posposicion' => trim($request->motivo),
            ]);

            // Auditoría en historial
            CronogramaHistorial::create([
                'id_cronograma'    => $cronograma->id_cronograma,
                'id_usuario_autor' => $user->id,
                'accion'           => 'posponer',
                'fecha_anterior'   => $fechaPrevia,
                'fecha_nueva'      => $request->nueva_fecha,
                'motivo'           => trim($request->motivo),
                'fecha'            => now(),
            ]);

            // Criterio 12: Notificar al instructor responsable
            $fechaAntHum = Carbon::parse($fechaPrevia)->format('d/m/Y');
            $fechaNueHum = Carbon::parse($request->nueva_fecha)->format('d/m/Y');
            Notificacion::crear(
                idReceptor: (int) $cronograma->id_instructor,
                idCausante: $user->id,
                titulo: "Actividad Pospuesta",
                mensaje: "La actividad '{$cronograma->actividad?->nombre}' programada originalmente para el {$fechaAntHum} ha sido pospuesta para el {$fechaNueHum}. Motivo: {$request->motivo}.",
                referenciaTipo: 'cronograma',
                referenciaId: $cronograma->id_cronograma,
                claveEvento: 'posponer'
            );

            DB::commit();

            return /* Devuelve los datos en formato JSON para la interfaz. */ response()->json([
                'success' => true,
                'message' => '¡Actividad pospuesta con éxito! Estado actualizado a "Pospuesta" y reubicada en la nueva fecha.',
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            return /* Devuelve los datos en formato JSON para la interfaz. */ response()->json(['success' => false, 'message' => 'Error al posponer: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Desactiva una programación sin borrar su historial ni sus recursos asociados.
     */
    public function desactivar($id): JsonResponse
    {
        $user = Auth::user();
        if (!$user || !$user->hasRole('controlecp.admin')) {
            return /* Devuelve los datos en formato JSON para la interfaz. */ response()->json(['success' => false, 'message' => 'Sin permisos.'], 403);
        }

        $cronograma = Cronograma::with(['recursos', 'actividad'])->find($id);
        if (!$cronograma) {
            return /* Devuelve los datos en formato JSON para la interfaz. */ response()->json(['success' => false, 'message' => 'Programación no encontrada.'], 404);
        }

        if ($cronograma->estado === 'Cancelada') {
            return /* Devuelve los datos en formato JSON para la interfaz. */ response()->json([
                'success' => false,
                'message' => 'Esta programación ya está desactivada.',
            ], 422);
        }

        if ($cronograma->estado === 'Finalizada') {
            return /* Devuelve los datos en formato JSON para la interfaz. */ response()->json([
                'success' => false,
                'message' => 'No es posible desactivar una programación que ya ha sido finalizada.',
            ], 422);
        }

        if (Schema::hasTable('asistencias') && Schema::hasColumn('asistencias', 'id_cronograma')) {
            $tieneAsistencia = DB::table('asistencias')->where('id_cronograma', $cronograma->id_cronograma)->exists();
            if ($tieneAsistencia) {
                return /* Devuelve los datos en formato JSON para la interfaz. */ response()->json([
                    'success' => false,
                    'message' => 'No se puede desactivar la programación porque ya cuenta con asistencia registrada.',
                ], 422);
            }
        }

        DB::beginTransaction();
        try {
            foreach ($cronograma->recursos as $recurso) { /* Recorre uno por uno los elementos de esta lista. */
                $inv = Inventario::find($recurso->id_inventario);
                if ($inv) {
                    $inv->increment('cantidad_disponible', $recurso->cantidad);
                }
            }

            $fechaSesion = Carbon::parse($cronograma->fecha)->format('d/m/Y');
            $cronograma->estado = 'Cancelada';
            $cronograma->save();

            CronogramaHistorial::create([
                'id_cronograma'    => $cronograma->id_cronograma,
                'id_usuario_autor' => $user->id,
                'accion'           => 'desactivar',
                'fecha_anterior'   => $cronograma->fecha,
                'motivo'           => 'Programación desactivada por el administrador.',
            ]);

            Notificacion::crear(
                idReceptor: (int) $cronograma->id_instructor,
                idCausante: $user->id,
                titulo: 'Actividad desactivada',
                mensaje: "La programación de la actividad '{$cronograma->actividad?->nombre}' del {$fechaSesion} fue desactivada por el administrador.",
                referenciaTipo: 'cronograma',
                referenciaId: $cronograma->id_cronograma,
                claveEvento: 'desactivar'
            );

            DB::commit();

            return /* Devuelve los datos en formato JSON para la interfaz. */ response()->json([
                'success' => true,
                'message' => 'Programación desactivada. El registro y su historial se conservaron, y los recursos fueron liberados.',
            ]);
        } catch (\Throwable $e) {
            DB::rollBack();
            return /* Devuelve los datos en formato JSON para la interfaz. */ response()->json(['success' => false, 'message' => 'Error al desactivar: ' . $e->getMessage()], 500);
        }
    }

    /**
     * Endpoint para verificar disponibilidad del instructor en tiempo real desde la UI.
     */
    public function verificarDisponibilidad(Request $request): JsonResponse
    {
        $instructorId = (int) $request->input('id_instructor');
        $fecha = $request->input('fecha');
        $horaInicio = $request->input('hora_inicio');
        $horaFin = $request->input('hora_fin');
        $excludeId = $request->filled('exclude_id') ? (int) $request->input('exclude_id') : null;

        if (!$instructorId || !$fecha || !$horaInicio || !$horaFin) {
            return /* Devuelve los datos en formato JSON para la interfaz. */ response()->json(['disponible' => true]);
        }

        $conflicto = $this->validarDisponibilidadInstructor($instructorId, $fecha, $horaInicio, $horaFin, $excludeId);

        return /* Devuelve los datos en formato JSON para la interfaz. */ response()->json([
            'disponible' => is_null($conflicto),
            'mensaje'    => $conflicto,
        ]);
    }

    /**
     * Lista personas responsables sin cruces para la fecha y horario seleccionados.
     */
    public function instructoresDisponibles(Request $request): JsonResponse
    {
        $user = Auth::user();
        if (!$user || !$user->hasRole('controlecp.admin')) {
            return response()->json(['success' => false, 'message' => 'Sin permisos.'], 403);
        }

        $request->validate([
            'fecha'       => 'required|date',
            'hora_inicio' => ['required', 'date_format:H:i', 'after_or_equal:08:00', 'before:15:00'],
            'hora_fin'    => ['required', 'date_format:H:i', 'after:hora_inicio', 'before_or_equal:15:00'],
        ]);

        $instructores = $this->obtenerPersonasResponsablesCronograma();
        $idsInstructores = $instructores->pluck('id');
        $fechaDisponibilidad = Carbon::parse($request->fecha);
        $diaSemana = $fechaDisponibilidad->dayOfWeekIso;
        $adminTieneFranja = DisponibilidadCronograma::where('id_usuario', Auth::id())
            ->where('dia_semana', $diaSemana)
            ->where('habilitada', true)
            ->where('vigente', true)
            ->where('hora_inicio', '<=', $request->hora_inicio)
            ->where('hora_fin', '>=', $request->hora_fin)
            ->exists();

        if (!$adminTieneFranja) {
            return response()->json([
                'success' => true,
                'instructores' => [],
                'message' => 'Tu disponibilidad no cubre el día y horario seleccionados.',
            ]);
        }

        $idsConFranjaActividad = DisponibilidadCronograma::whereIn('id_usuario', $idsInstructores)
            ->where('dia_semana', $diaSemana)
            ->where('habilitada', true)
            ->where('vigente', true)
            ->where('hora_inicio', '<=', $request->hora_inicio)
            ->where('hora_fin', '>=', $request->hora_fin)
            ->distinct()
            ->pluck('id_usuario');
        $instructoresOcupados = Cronograma::whereIn('id_instructor', $idsInstructores)
            ->where('fecha', $request->fecha)
            ->whereNotIn('estado', ['Cancelada'])
            ->where('hora_inicio', '<', $request->hora_fin)
            ->where('hora_fin', '>', $request->hora_inicio)
            ->pluck('id_instructor');

        if (Schema::hasTable('asesorias') && Schema::hasColumn('asesorias', 'id_usuario_instructor')) {
            $instructoresOcupados = $instructoresOcupados->merge(
                DB::table('asesorias')
                    ->whereIn('id_usuario_instructor', $idsInstructores)
                    ->whereDate('fecha', $request->fecha)
                    ->whereNotIn('estado', ['Cancelada', 'Rechazada'])
                    ->where('hora_inicio', '<', $request->hora_fin)
                    ->where('hora_fin', '>', $request->hora_inicio)
                    ->pluck('id_usuario_instructor')
            );
        }

        $tablaAcomp = Schema::hasTable('acompaniamiento_sesiones') ? 'acompaniamiento_sesiones' :
            (Schema::hasTable('acompañamiento_sesiones') ? 'acompañamiento_sesiones' : null);

        if ($tablaAcomp && Schema::hasTable('acompañamientos')) {
            $instructoresOcupados = $instructoresOcupados->merge(
                DB::table($tablaAcomp . ' as s')
                    ->join('acompañamientos as a', 's.id_acompañamiento', '=', 'a.id_acompañamiento')
                    ->whereIn('a.id_usuario_instructor', $idsInstructores)
                    ->whereDate('s.fecha', $request->fecha)
                    ->whereNotIn('s.estado', ['Cancelada'])
                    ->where('s.hora_inicio', '<', $request->hora_fin)
                    ->where('s.hora_fin', '>', $request->hora_inicio)
                    ->pluck('a.id_usuario_instructor')
            );
        }

        $instructoresOcupados = $instructoresOcupados->merge($idsInstructores->diff($idsConFranjaActividad));

        $instructoresDisponibles = $instructores
            ->reject(fn ($responsable) => $instructoresOcupados->contains($responsable->id))
            ->map(function (User $responsable) {
                return [
                    'id' => $responsable->id,
                    'nombre' => $this->nombreResponsableCronograma($responsable),
                ];
            })
            ->values();

        return response()->json([
            'success'      => true,
            'instructores' => $instructoresDisponibles,
        ]);
    }

    // ── MÉTODOS AUXILIARES PRIVADOS ──────────────────────────────

    private function obtenerPersonasResponsablesCronograma()
    {
        $responsables = User::whereHas('roles', function ($q) {
            $q->whereIn('slug', ['controlecp.admin', 'controlecp.instructor', 'instructor']);
        })->with(['person', 'roles'])->get();

        if ($responsables->isEmpty()) {
            return User::with(['person', 'roles'])->whereNotNull('person_id')->limit(20)->get();
        }

        return $responsables;
    }

    private function nombreResponsableCronograma(User $responsable): string
    {
        $persona = $responsable->person;
        $nombre = $persona
            ? trim("{$persona->first_name} {$persona->first_last_name}")
            : ($responsable->nickname ?: "Usuario {$responsable->id}");

        $roles = [];
        if ($responsable->hasRole('controlecp.admin')) {
            $roles[] = 'Administrador';
        }
        if ($responsable->hasRole('controlecp.instructor') || $responsable->hasRole('instructor')) {
            $roles[] = 'Instructor';
        }

        return $nombre . ($roles ? ' (' . implode(' / ', $roles) . ')' : '');
    }

    /**
     * Criterio 3: Validar que el instructor no tenga otra actividad, asesoría
     * o sesión de acompañamiento en el mismo horario.
     */
    private function validarDisponibilidadInstructor(
        int $idInstructor,
        string $fecha,
        string $horaInicio,
        string $horaFin,
        ?int $excludeCronogramaId = null
    ): ?string {
        $fechaProgramacion = Carbon::parse($fecha);
        $tieneFranjaActividad = DisponibilidadCronograma::where('id_usuario', $idInstructor)
            ->where('dia_semana', $fechaProgramacion->dayOfWeekIso)
            ->where('habilitada', true)
            ->where('vigente', true)
            ->where('hora_inicio', '<=', $horaInicio)
            ->where('hora_fin', '>=', $horaFin)
            ->exists();

        if (!$tieneFranjaActividad) {
            return 'La persona responsable no tiene una franja disponible para actividades en ese día y horario.';
        }

        // 1. Validar en cronograma
        $query = Cronograma::where('id_instructor', $idInstructor)
            ->where('fecha', $fecha)
            ->whereNotIn('estado', ['Cancelada'])
            ->where(function ($q) use ($horaInicio, $horaFin) {
                // Solapamiento de rangos de tiempo
                $q->where(function ($sub) use ($horaInicio, $horaFin) {
                    $sub->where('hora_inicio', '<', $horaFin)
                        ->where('hora_fin', '>', $horaInicio);
                });
            });

        if ($excludeCronogramaId) {
            $query->where('id_cronograma', '!=', $excludeCronogramaId);
        }

        $conflictoCronograma = $query->with('actividad')->first();
        if ($conflictoCronograma) {
            $nombreAct = $conflictoCronograma->actividad?->nombre ?? 'Actividad ECP';
            $horario = $conflictoCronograma->horario_formateado;
            return /* Devuelve el resultado de este m�todo. */ "La persona responsable ya tiene la actividad '{$nombreAct}' programada en esa fecha ({$horario}).";
        }

        // 2. Validar en asesorias (si existe la tabla)
        if (Schema::hasTable('asesorias') && Schema::hasColumn('asesorias', 'id_usuario_instructor')) {
            $conflictoAsesoria = DB::table('asesorias')
                ->where('id_usuario_instructor', $idInstructor)
                ->whereDate('fecha', $fecha)
                ->whereNotIn('estado', ['Cancelada', 'Rechazada'])
                ->where(function ($q) use ($horaInicio, $horaFin) {
                    $q->where('hora_inicio', '<', $horaFin)
                      ->where('hora_fin', '>', $horaInicio);
                })
                ->first();

            if ($conflictoAsesoria) {
                return /* Devuelve el resultado de este m�todo. */ "La persona responsable tiene una Asesoría programada en ese horario ({$conflictoAsesoria->hora_inicio} - {$conflictoAsesoria->hora_fin}).";
            }
        }

        // 3. Validar en acompañamiento_sesiones (si existe la tabla)
        $tablaAcomp = Schema::hasTable('acompaniamiento_sesiones') ? 'acompaniamiento_sesiones' :
                     (Schema::hasTable('acompañamiento_sesiones') ? 'acompañamiento_sesiones' : null);

        if ($tablaAcomp && Schema::hasTable('acompañamientos')) {
            $conflictoAcomp = DB::table($tablaAcomp . ' as s')
                ->join('acompañamientos as a', 's.id_acompañamiento', '=', 'a.id_acompañamiento')
                ->where('a.id_usuario_instructor', $idInstructor)
                ->whereDate('s.fecha', $fecha)
                ->whereNotIn('s.estado', ['Cancelada'])
                ->where(function ($q) use ($horaInicio, $horaFin) {
                    $q->where('s.hora_inicio', '<', $horaFin)
                      ->where('s.hora_fin', '>', $horaInicio);
                })
                ->first();

            if ($conflictoAcomp) {
                return /* Devuelve el resultado de este m�todo. */ "La persona responsable tiene una sesión de Acompañamiento en ese horario.";
            }
        }

        return /* Indica que no hay informaci�n para devolver. */ null;
    }

    /**
     * Criterio 4: Validar disponibilidad de recursos en inventario.
     */
    private function validarRecursosDisponibles(array $recursos): bool|string
    {
        foreach ($recursos as $item) { /* Recorre uno por uno los elementos de esta lista. */
            $idInv = (int) ($item['id_inventario'] ?? 0);
            $cantRequerida = (int) ($item['cantidad'] ?? 0);

            if ($cantRequerida <= 0) {
                return /* Devuelve el resultado de este m�todo. */ "La cantidad solicitada para cada recurso debe ser mayor a 0.";
            }

            $inventario = Inventario::find($idInv);
            if (!$inventario) {
                return /* Devuelve el resultado de este m�todo. */ "Uno de los recursos seleccionados no existe en el inventario.";
            }

            if ($inventario->estado === 'Inactivo') {
                return /* Devuelve el resultado de este m�todo. */ "El recurso '{$inventario->nombre}' está inactivo y no puede asignarse.";
            }

            if ($inventario->cantidad_disponible < $cantRequerida) {
                return /* Devuelve el resultado de este m�todo. */ "El recurso '{$inventario->nombre}' no tiene suficiente disponibilidad. Disponible: {$inventario->cantidad_disponible}, solicitado: {$cantRequerida}.";
            }
        }

        return /* Indica si la operaci�n fue exitosa o no. */ true;
    }
}
