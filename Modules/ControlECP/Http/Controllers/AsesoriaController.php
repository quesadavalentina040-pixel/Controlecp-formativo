<?php

namespace Modules\ControlECP\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Modules\ControlECP\Entities\Asesoria;
use Modules\ControlECP\Entities\AsesoriaHistorial;
use Modules\ControlECP\Entities\AsesoriaRecurso;
use Modules\ControlECP\Entities\AsesoriaSeguimiento;
use Modules\ControlECP\Entities\CategoriaAsesoria;
use Modules\ControlECP\Entities\DisponibilidadInstructor;
use Modules\ControlECP\Entities\InstructorCategoria;
use Modules\ControlECP\Http\Requests\AsignarRecursoRequest;
use Modules\ControlECP\Http\Requests\CancelarAsesoriaRequest;
use Modules\ControlECP\Http\Requests\CorregirSeguimientoRequest;
use Modules\ControlECP\Http\Requests\ProgramarAsesoriaRequest;
use Modules\ControlECP\Http\Requests\ReprogramarAsesoriaRequest;
use Modules\ControlECP\Http\Requests\StoreSeguimientoRequest;
use Modules\ControlECP\Rules\NotWeekendOrColombianHoliday;
use Modules\ControlECP\Services\AsesoriaEstadoService;
use Modules\ControlECP\Services\AsesoriaExcelExport;
use Modules\ControlECP\Services\AsesoriaHistorialExcelExport;
use Modules\ControlECP\Services\AsesoriaHistorialService;
use Modules\SICA\Entities\Apprentice;
use Modules\SICA\Entities\Course;
use Modules\SICA\Entities\Inventory;

class AsesoriaController extends Controller // Controlador administrativo para solicitudes, programaciÃ³n y seguimiento de asesorÃ­as.
{
    private function verificarAccesoAdmin() // Verifica acceso del rol Administrador | verificarAccesoAdmin(): Valida el rol administrador antes de permitir operaciones administrativas; se usa al entrar a cada acciÃ³n protegida.
    {
        $usuario = Auth::user(); // Auth::user devuelve el usuario de la sesiÃ³n actual o null cuando no hay sesiÃ³n.
        if (!$usuario || !$usuario->hasRole('controlecp.admin')) { // hasRole comprueba el rol y, si falta, se devuelve una redirecciÃ³n; null significa que puede continuar.
            return /* Devuelve el resultado de este mï¿½todo. */ redirect()
                ->route('controlecp.index')
                ->with('error', 'No tienes permisos para acceder al mÃ³dulo de AsesorÃ­as.');
        }
        return /* Indica que no hay informaciï¿½n para devolver. */ null;
    }

    public function index(Request $request) // Listado principal con indicadores, filtros, tabla y grÃ¡ficas | index(): Prepara el panel con asesorÃ­as, indicadores, filtros y relaciones; se usa al abrir el listado administrativo.
    {
        if ($res = $this->verificarAccesoAdmin()) return /* Devuelve el resultado de este método. */ $res; // Guarda la respuesta del control de acceso para detener la acciÃ³n solo si fue denegada.

        $solicitudesRecibidas = Asesoria::where('id_usuario_instructor', Auth::id())
            ->whereHas('usuarioRegistro.roles', fn ($query) => $query->where('slug', 'controlecp.apprentice'));
        $indicadores = [
            'solicitadas' => (clone $solicitudesRecibidas)->where('estado', 'Solicitada')->count(),
            'programadas' => (clone $solicitudesRecibidas)->where('estado', 'Programada')->count(),
            'realizadas'  => (clone $solicitudesRecibidas)->where('estado', 'Realizada')->count(),
            'rechazadas'  => (clone $solicitudesRecibidas)->where('estado', 'Rechazada')->count(),
            'canceladas'  => (clone $solicitudesRecibidas)->where('estado', 'Cancelada')->count(),
        ];

        $query = (clone $solicitudesRecibidas)->with([
            'categoria',
            'aprendiz.person',
            'instructor.person',
            'usuarioRegistro.person',
            'usuarioCancelador.person',
            'calificacion.aprendiz',
            'historial',
            'seguimientos',
            'recursos.inventario.element',
        ]);

        if ($request->filled('categoria_id')) { // Filtro por categorÃ­a | filled solo activa el filtro si categorÃ­a_id existe y tiene un valor no vacÃ­o.
            $query->where('id_categoria_asesoria', $request->categoria_id); // where agrega a la consulta la igualdad entre la columna y el filtro recibido.
        }

        if ($request->filled('estado')) { // Filtro por estado | Solo incorpora la condiciÃ³n de estado cuando el formulario enviÃ³ un valor.
            $query->where('estado', $request->estado);
        }

        if ($request->filled('fecha_desde')) { // Filtro por rango de fechas | whereDate compara Ãºnicamente la parte de fecha; >= incluye el lÃ­mite inicial.
            $query->whereDate('fecha', '>=', $request->fecha_desde);
        }
        if ($request->filled('fecha_hasta')) { // El lÃ­mite final tambiÃ©n es inclusivo, pues se compara con <=.
            $query->whereDate('fecha', '<=', $request->fecha_hasta);
        }

        if ($request->filled('aprendiz')) { // Filtro buscador por nombre, apellido, correo o documento del aprendiz | filled evita aplicar una bÃºsqueda vacÃ­a; trim quita espacios sobrantes al principio y al final.
            $buscar = trim($request->aprendiz);
            $query->whereHas('aprendiz', function ($q) use ($buscar) { // whereHas limita asesorÃ­as segÃºn columnas de su aprendiz relacionado.
                $q->where('nickname', 'like', "%{$buscar}%") // where inicia el grupo; orWhere permite que cualquiera de los campos coincida con el texto parcial.
                  ->orWhere('email', 'like', "%{$buscar}%")
                  ->orWhereHas('person', function ($qp) use ($buscar) { // orWhereHas incluye coincidencias en la relaciÃ³n persona asociada al aprendiz.
                      $qp->where('first_name', 'like', "%{$buscar}%")
                         ->orWhere('first_last_name', 'like', "%{$buscar}%")
                         ->orWhere('second_last_name', 'like', "%{$buscar}%")
                         ->orWhere('document_number', 'like', "%{$buscar}%");
                  });
            });
        }

        $asesorias = $query->orderBy('fecha', 'desc') // orderBy ordena primero por fecha y luego por hora, paginate consulta una pÃ¡gina y withQueryString conserva filtros en los enlaces.
            ->orderBy('hora_inicio', 'desc')
            ->paginate(10)
            ->withQueryString();

        $asesorias->getCollection()->each(function ($asesoria) {
            $asesoria->setAttribute('hora_inicio_formateada', str_replace(['am', 'pm'], ['a. m.', 'p. m.'], Carbon::parse($asesoria->hora_inicio)->format('g:i a')));
            $asesoria->setAttribute('hora_fin_formateada', str_replace(['am', 'pm'], ['a. m.', 'p. m.'], Carbon::parse($asesoria->hora_fin)->format('g:i a')));
        });
        $calendarioAsesorias = (clone $solicitudesRecibidas)
            ->where('estado', '!=', 'Rechazada')
            ->with(['categoria', 'aprendiz.person'])
            ->orderBy('fecha')->orderBy('hora_inicio')->get()
            ->map(fn (Asesoria $asesoria) => [
                'id' => $asesoria->id_asesoria,
                'fecha' => $asesoria->fecha?->format('Y-m-d'),
                'inicio' => substr($asesoria->hora_inicio, 0, 5),
                'fin' => substr($asesoria->hora_fin, 0, 5),
                'aprendiz' => $asesoria->aprendiz?->full_name ?? 'No registrado',
                'categoria' => $asesoria->categoria?->nombre ?? 'Sin categoría',
                'estado' => $asesoria->estado,
                'motivo' => $asesoria->motivo,
            ]);

        $graficas = $this->obtenerDatosGraficas();

        $categorias = CategoriaAsesoria::where(function ($query) {
            $query->whereNull('id_administrador')->orWhere('id_administrador', Auth::id());
        })->orderBy('nombre')->get(); // Incluye las categorÃ­as heredadas y las propias del administrador actual.
        $categoriasDisponibilidad = CategoriaAsesoria::where('estado', 'Activa')
            ->orderBy('nombre')->get();
        $categoriaDisponibilidadSeleccionada = DB::table('disponibilidad_categoria_usuario')
            ->where('id_usuario', Auth::id())
            ->value('id_categoria_asesoria')
            ?? DisponibilidadInstructor::where('id_usuario', Auth::id())
                ->where('vigente', true)->orderByDesc('id_disponibilidad_instructor')
                ->value('id_categoria_asesoria');

        $instructores = User::whereHas('roles', function ($q) { // whereHas limita usuarios por su relaciÃ³n de roles; el callback agrega la condiciÃ³n sobre slug. | with carga la persona asociada y get obtiene la colecciÃ³n de instructores.
            $q->where('slug', 'controlecp.instructor');
        })->with('person')->get();

        $aprendices = User::whereHas('roles', function ($q) { // Construye del mismo modo la lista de usuarios que tienen el rol de aprendiz.
            $q->where('slug', 'controlecp.apprentice');
        })->with('person')->get();

        $inventarios = Inventory::with('element')->orderBy('id')->get(); // Carga el elemento relacionado, ordena por id y get obtiene los registros para el selector.
        $fichas = \Modules\SICA\Entities\Course::orderBy('code')->get(['id', 'code']);

        return /* Muestra la pantalla solicitada con los datos preparados. */ view('controlecp::administrador.asesoria', compact( // EnvÃ­a el conjunto de datos ya preparado a la vista administrativa.
            'indicadores',
            'asesorias',
            'calendarioAsesorias',
            'graficas',
            'categorias',
            'categoriasDisponibilidad',
            'categoriaDisponibilidadSeleccionada',
            'instructores',
            'aprendices',
            'inventarios',
            'fichas'
        ));
    }

    public function historial(Request $request, AsesoriaHistorialService $historialService)
    {
        if ($res = $this->verificarAccesoAdmin()) return $res;

        $filtros = $request->validate([
            'categoria_id' => ['nullable', 'integer', 'exists:categorias_asesoria,id_categoria_asesoria'],
            'estado' => ['nullable', 'in:Solicitada,Programada,Rechazada,Realizada,Cancelada'],
            'ficha_id' => ['nullable', 'integer', 'exists:courses,id'],
            'ficha' => ['nullable', 'string', 'max:100'],
            'periodo' => ['nullable', 'in:dia,semana,mes'],
            'fecha' => ['nullable', 'date'],
            'agrupar_por' => ['nullable', 'in:dia,semana,mes,ficha'],
        ]);

        if ($request->boolean('exportar_excel') || $request->boolean('modal')) {
            $datos = $historialService->buscar(
                Asesoria::query(),
                $filtros,
                $request->boolean('exportar_excel')
            );
            $datosModal = $historialService->prepararDatosModal(
                array_merge($datos, ['filtros' => $filtros]),
                'controlecp.administrador.asesorias.evidencia',
                'controlecp.administrador.repositorio.evidencias'
            );

            if ($request->boolean('exportar_excel')) {
                return app(AsesoriaHistorialExcelExport::class)->descargar(
                    $datosModal,
                    'historial_asesorias_' . now()->format('Ymd_His') . '.xlsx'
                );
            }

            return response()->json($datosModal);
        }

        return redirect()->route('controlecp.administrador.asesorias.index');
    }

    public function evidencia(Request $request, int $id)
    {
        if ($res = $this->verificarAccesoAdmin()) return $res;

        $asesoria = Asesoria::findOrFail($id);
        abort_unless(
            $asesoria->evidencia_ruta && Storage::disk('local')->exists($asesoria->evidencia_ruta),
            404
        );

        if ($request->boolean('inline')) {
            $mimeType = Storage::disk('local')->mimeType($asesoria->evidencia_ruta);
            abort_unless(in_array($mimeType, ['image/jpeg', 'image/png', 'application/pdf'], true), 404);

            return response()->file(Storage::disk('local')->path($asesoria->evidencia_ruta), [
                'Content-Type' => $mimeType,
                'X-Content-Type-Options' => 'nosniff',
            ]);
        }

        return Storage::disk('local')->download($asesoria->evidencia_ruta);
    }

    public function show($id) // Retorna datos de una asesorÃ­a para el modal de detalle | show(): Carga y serializa una asesorÃ­a con sus relaciones; se usa al solicitar el detalle para el modal.
    {
        if ($res = $this->verificarAccesoAdmin()) return /* Devuelve el resultado de este método. */ $res; // Evita consultar detalles si el usuario no pasÃ³ la comprobaciÃ³n administrativa.

        $asesoria = Asesoria::with([ // with precarga relaciones y findOrFail busca por id o genera una respuesta 404.
            'categoria',
            'aprendiz.person',
            'instructor.person',
            'usuarioRegistro.person',
            'usuarioCancelador.person',
            'historial.usuario.person',
            'historialEstados.usuario.person',
            'seguimientos.usuario.person',
            'seguimientos.seguimientoOriginal',
            'recursos.inventario.element',
        ])->findOrFail($id);

        return /* Devuelve los datos en formato JSON para la interfaz. */ response()->json([ // json serializa el arreglo como respuesta HTTP para que la interfaz lo consuma.
            'success' => true,
            'asesoria' => [
                'id_asesoria'        => $asesoria->id_asesoria,
                'estado'             => $asesoria->estado,
                'motivo'             => $asesoria->motivo,
                'motivo_cancelacion' => $asesoria->motivo_cancelacion,
                'fecha_realizacion' => $asesoria->fecha_realizacion?->format('d/m/Y g:i a'),
                'evidencia_descripcion' => $asesoria->evidencia_descripcion,
                'evidencia_url' => $asesoria->evidencia_ruta
                    ? route('controlecp.administrador.asesorias.evidencia', $asesoria->id_asesoria)
                    : null,
                'fecha'              => $asesoria->fecha ? $asesoria->fecha->format('Y-m-d') : null,
                'fecha_formateada'   => $asesoria->fecha ? $asesoria->fecha->format('d/m/Y') : null,
                'hora_inicio'        => substr($asesoria->hora_inicio, 0, 5),
                'hora_fin'           => substr($asesoria->hora_fin, 0, 5),
                'horario_formateado' => str_replace(['am', 'pm'], ['a. m.', 'p. m.'], Carbon::parse($asesoria->hora_inicio)->format('g:i a')) . ' - ' . str_replace(['am', 'pm'], ['a. m.', 'p. m.'], Carbon::parse($asesoria->hora_fin)->format('g:i a')),
                'fecha_solicitud'    => $asesoria->fecha_solicitud ? str_replace(['am', 'pm'], ['a. m.', 'p. m.'], $asesoria->fecha_solicitud->format('d/m/Y g:i a')) : null,
                'categoria'          => $asesoria->categoria ? $asesoria->categoria->nombre : 'Sin categorÃ­a',
                'id_categoria_asesoria' => $asesoria->id_categoria_asesoria,
                'aprendiz'           => [
                    'id'     => $asesoria->aprendiz ? $asesoria->aprendiz->id : null,
                    'nombre' => $asesoria->aprendiz ? $asesoria->aprendiz->full_name : 'No registrado',
                    'email'  => $asesoria->aprendiz ? $asesoria->aprendiz->email : '',
                ],
                'instructor'         => [
                    'id'     => $asesoria->instructor ? $asesoria->instructor->id : null,
                    'nombre' => $asesoria->instructor ? $asesoria->instructor->full_name : 'Sin asignar',
                    'email'  => $asesoria->instructor ? $asesoria->instructor->email : '',
                ],
                'registro_por'       => $asesoria->usuarioRegistro ? $asesoria->usuarioRegistro->full_name : 'Sistema',
                'cancelado_por'      => $asesoria->usuarioCancelador ? $asesoria->usuarioCancelador->full_name : null,
                'historial'          => $asesoria->historial->map(function ($h) { // map recorre la colecciÃ³n relacionada y transforma cada fila a los campos que necesita el modal.
                    return /* Devuelve el resultado de este mï¿½todo. */ [
                        'accion'         => $h->accion,
                        'motivo'         => $h->motivo,
                        'fecha_anterior' => $h->fecha_anterior ? $h->fecha_anterior->format('d/m/Y') : null,
                        'hora_anterior'  => $h->hora_anterior ? str_replace(['am', 'pm'], ['a. m.', 'p. m.'], Carbon::parse($h->hora_anterior)->format('g:i a')) : null,
                        'fecha_nueva'    => $h->fecha_nueva ? $h->fecha_nueva->format('d/m/Y') : null,
                        'hora_nueva'     => $h->hora_nueva ? str_replace(['am', 'pm'], ['a. m.', 'p. m.'], Carbon::parse($h->hora_nueva)->format('g:i a')) : null,
                        'usuario'        => $h->usuario ? $h->usuario->full_name : 'Usuario',
                        'fecha'          => $h->fecha ? str_replace(['am', 'pm'], ['a. m.', 'p. m.'], $h->fecha->format('d/m/Y g:i a')) : null,
                    ];
                }),
                'historial_estados' => $asesoria->historialEstados->map(fn ($evento) => [
                    'estado_anterior' => $evento->estado_anterior,
                    'estado_nuevo' => $evento->estado_nuevo,
                    'motivo' => $evento->motivoParaMostrar(),
                    'usuario' => $evento->usuario?->full_name ?? 'Sistema',
                    'fecha' => $evento->fecha?->format('d/m/Y g:i a'),
                ]),
                'seguimientos'       => $asesoria->seguimientos->map(function ($s) { // Convierte los seguimientos a un arreglo simple; las relaciones opcionales se protegen con ternarios.
                    return /* Devuelve el resultado de este mï¿½todo. */ [
                        'id_seguimiento'    => $s->id_asesoria_seguimiento,
                        'avances'           => $s->avances,
                        'compromisos'       => $s->compromisos,
                        'observaciones'     => $s->observaciones,
                        'motivo_correccion' => $s->motivo_correccion,
                        'es_correccion'     => !is_null($s->id_asesoria_seguimiento_corrige),
                        'usuario'           => $s->usuario ? $s->usuario->full_name : 'Usuario',
                        'fecha'             => $s->fecha ? str_replace(['am', 'pm'], ['a. m.', 'p. m.'], $s->fecha->format('d/m/Y g:i a')) : null,
                    ];
                }),
                'recursos'           => $asesoria->recursos->map(function ($r) { // Recorre recursos y usa la relaciÃ³n inventario.element para mostrar el nombre disponible.
                    return /* Devuelve el resultado de este mï¿½todo. */ [
                        'id_recurso' => $r->id_asesoria_recurso,
                        'nombre'     => $r->inventario && $r->inventario->element ? $r->inventario->element->name : 'Recurso #'.$r->id_inventario,
                        'cantidad'   => $r->cantidad,
                    ];
                }),
            ],
        ]);
    }

    private function obtenerDatosGraficas() // Calcula datos para las grÃ¡ficas simples (dÃ­a, semana, trimestre) | obtenerDatosGraficas(): Calcula las series resumidas de asesorÃ­as; se usa para alimentar las grÃ¡ficas del panel.
    {
        $solicitudesRecibidas = Asesoria::where('id_usuario_instructor', Auth::id())
            ->whereHas('usuarioRegistro.roles', fn ($query) => $query->where('slug', 'controlecp.apprentice'));
        $hoy = Carbon::today(); // today crea una fecha de hoy sin hora; year extrae el aÃ±o que se usarÃ¡ en los conteos trimestrales.
        $anioActual = $hoy->year;

        $diasLabels = []; // 1. Por dÃ­a (Ãºltimos 7 dÃ­as)
        $diasValores = [];
        for ($i = 6; $i >= 0; $i--) { // El for itera del sexto dÃ­a atrÃ¡s hasta hoy para formar una serie de siete dÃ­as.
            $f = $hoy->copy()->subDays($i);
            $diasLabels[] = $f->translatedFormat('D d');
            $diasValores[] = (clone $solicitudesRecibidas)->whereDate('fecha', $f->format('Y-m-d'))->count();
        }

        $inicioSemana = $hoy->copy()->startOfWeek(); // 2. Por semana (dÃ­as Lunes a SÃ¡bado de la semana actual)
        $semanaLabels = ['Lun', 'Mar', 'MiÃ©', 'Jue', 'Vie', 'SÃ¡b'];
        $semanaValores = [];
        for ($d = 0; $d < 6; $d++) { // Repite el conteo para lunes a sÃ¡bado, calculando la fecha de cada dÃ­a desde el inicio de semana.
            $diaFecha = $inicioSemana->copy()->addDays($d);
            $semanaValores[] = (clone $solicitudesRecibidas)->whereDate('fecha', $diaFecha->format('Y-m-d'))->count();
        }

        $trimestres = [ // 3. Por trimestre del aÃ±o actual (T1 a T4) | Cada cadena whereYear/whereMonth agrega lÃ­mites de aÃ±o y meses antes de ejecutar count.
            'T1 (Ene-Mar)' => (clone $solicitudesRecibidas)->whereYear('fecha', $anioActual)->whereMonth('fecha', '>=', 1)->whereMonth('fecha', '<=', 3)->count(),
            'T2 (Abr-Jun)' => (clone $solicitudesRecibidas)->whereYear('fecha', $anioActual)->whereMonth('fecha', '>=', 4)->whereMonth('fecha', '<=', 6)->count(),
            'T3 (Jul-Sep)' => (clone $solicitudesRecibidas)->whereYear('fecha', $anioActual)->whereMonth('fecha', '>=', 7)->whereMonth('fecha', '<=', 9)->count(),
            'T4 (Oct-Dic)' => (clone $solicitudesRecibidas)->whereYear('fecha', $anioActual)->whereMonth('fecha', '>=', 10)->whereMonth('fecha', '<=', 12)->count(),
        ];

        return /* Devuelve el resultado de este mï¿½todo. */ [ // Devuelve etiquetas y series con la forma que espera el componente de grÃ¡ficas.
            'dias'       => ['labels' => $diasLabels, 'valores' => $diasValores],
            'semana'     => ['labels' => $semanaLabels, 'valores' => $semanaValores],
            'trimestres' => $trimestres,
        ];
    }

    public function instructoresDisponibles(Request $request) // Busca instructores habilitados por categorÃ­a, disponibilidad y sin cruce de horarios (AJAX) | instructoresDisponibles(): Busca instructores elegibles segÃºn categorÃ­a y disponibilidad; se usa al asignar o programar una asesorÃ­a.
    {
        if ($res = $this->verificarAccesoAdmin()) return /* Devuelve el resultado de este método. */ $res; // Un rechazo de acceso se retorna antes de leer parÃ¡metros o consultar instructores.

        $categoriaId = $request->get('categoria_id'); // get lee los valores recibidos (incluidos parÃ¡metros de consulta) sin aplicar reglas de validaciÃ³n.
        $fechaInput  = $request->get('fecha');
        $horaInicio  = $request->get('hora_inicio');
        $horaFin     = $request->get('hora_fin');
        $asesoriaId  = $request->get('id_asesoria');

        if (!$categoriaId || !$fechaInput || !$horaInicio || !$horaFin) { // La condiciÃ³n comprueba que todos los datos mÃ­nimos tengan valor antes de procesar fechas.
            return /* Devuelve los datos en formato JSON para la interfaz. */ response()->json([ // json devuelve los datos y el mensaje en un formato consumible por la llamada AJAX.
                'success'      => false,
                'mensaje'      => 'Debes proporcionar categorÃ­a, fecha y rango de horas.',
                'instructores' => [],
            ]);
        }

        $fecha = Carbon::parse($fechaInput); // parse convierte el texto de fecha a Carbon; se extraen aÃ±o, trimestre y dÃ­a ISO para cruzarlos con la agenda.
        $anio = $fecha->year;
        $trimestre = ceil($fecha->month / 3);
        $diaSemana = $fecha->dayOfWeekIso; // 1 Lunes a 7 Domingo
        $hInicio = substr($horaInicio, 0, 5);
        $hFin = substr($horaFin, 0, 5);

        $categoria = CategoriaAsesoria::find($categoriaId);
        $instructoresIds = $categoria && $categoria->id_administrador
            ? collect([$categoria->id_administrador])
            : InstructorCategoria::where('id_categoria_asesoria', $categoriaId)->pluck('id_usuario');

        if ($instructoresIds->isEmpty()) { // Si la categorÃ­a aÃºn no tiene instructores vinculados, permitimos a los instructores del sistema | isEmpty detecta colecciÃ³n vacÃ­a; whereHas filtra usuarios por rol y pluck trae Ãºnicamente sus ids.
            $instructoresIds = User::whereHas('roles', function ($q) {
                $q->where('slug', 'controlecp.instructor');
            })->pluck('id');
        }

        $conFranjaQuery = DisponibilidadInstructor::whereIn('id_usuario', $instructoresIds) // 2. Instructores que tienen franja de disponibilidad habilitada y vigente para este horario | whereIn limita a los ids candidatos; las demÃ¡s condiciones cotejan vigencia y que la franja cubra todo el horario.
            ->where('anio', $anio)
            ->where('trimestre', $trimestre)
            ->where('dia_semana', $diaSemana)
            ->where('habilitada', true)
            ->where('vigente', true)
            ->where('hora_inicio', '<=', $hInicio)
            ->where('hora_fin', '>=', $hFin);
        if ($categoria?->id_administrador) {
            $conFranjaQuery->where('id_categoria_asesoria', $categoria->id_categoria_asesoria);
        }
        $conFranjaIds = $conFranjaQuery->pluck('id_usuario');

        $ocupadosIds = Asesoria::whereIn('id_usuario_instructor', $instructoresIds) // 3. Filtrar instructores que tengan un cruce real de horario con otra asesorÃ­a activa | when aÃ±ade una condiciÃ³n solo si ya se estÃ¡ editando una asesorÃ­a; el grupo de where verifica solapamiento.
            ->whereDate('fecha', $fecha->format('Y-m-d'))
            ->whereNotIn('estado', ['Cancelada', 'Rechazada'])
            ->when($asesoriaId, function ($q) use ($asesoriaId) {
                $q->where('id_asesoria', '!=', $asesoriaId);
            })
            ->where(function ($q) use ($hInicio, $hFin) {
                $q->where('hora_inicio', '<', $hFin)
                  ->where('hora_fin', '>', $hInicio);
            })
            ->pluck('id_usuario_instructor');

        $candidatosSinCruce = $instructoresIds->diff($ocupadosIds); // Instructores libres sin cruce de horario | diff resta de la colecciÃ³n de candidatos los ids que aparecen ocupados.
        if ($categoria?->id_administrador) {
            $candidatosSinCruce = $candidatosSinCruce->intersect($conFranjaIds);
        }

        $instructores = User::whereIn('id', $candidatosSinCruce)->with('person')->get()->map(function ($u) use ($conFranjaIds) { // Se construye el listado dando prioridad a los instructores con franja habilitada | whereIn consulta los candidatos, with precarga la persona, get ejecuta la bÃºsqueda y map adapta cada usuario.
            $tieneFranja = $conFranjaIds->contains($u->id); // contains comprueba si el id estÃ¡ entre quienes tienen una franja coincidente.
            return /* Devuelve el resultado de este mï¿½todo. */ [
                'id'              => $u->id,
                'nombre'          => $u->full_name . ($tieneFranja ? ' [Franja disponible]' : ''),
                'email'           => $u->email,
                'franja_coincide' => $tieneFranja,
            ];
        })->sortByDesc('franja_coincide')->values();

        return /* Devuelve los datos en formato JSON para la interfaz. */ response()->json([ // Responde a AJAX con la lista final y el nÃºmero de opciones disponibles.
            'success'      => true,
            'dia_semana'   => $diaSemana,
            'trimestre'    => $trimestre,
            'instructores' => $instructores,
            'total'        => $instructores->count(),
        ]);
    }

    public function update(Request $request, $id) // Actualiza los datos de una asesorÃ­a existente | update(): Actualiza los datos permitidos de una asesorÃ­a existente; se usa al guardar cambios administrativos.
    {
        if ($res = $this->verificarAccesoAdmin()) return /* Devuelve el resultado de este método. */ $res; // Comprueba autorizaciÃ³n y recupera la asesorÃ­a; findOrFail responde 404 para un id desconocido.

        $asesoria = Asesoria::findOrFail($id);

        $validator = Validator::make($request->all(), [ // all reÃºne entradas para Validator; make define reglas y mensajes personalizados sin guardarlos todavÃ­a.
            'id_usuario_aprendiz'   => 'required|exists:users,id',
            'id_categoria_asesoria' => 'required|exists:categorias_asesoria,id_categoria_asesoria',
            'fecha'                 => ['required', 'date', new NotWeekendOrColombianHoliday()],
            'hora_inicio'           => ['required', 'date_format:H:i', 'after_or_equal:08:00', 'before:15:00'],
            'hora_fin'              => ['required', 'date_format:H:i', 'after:hora_inicio', 'before_or_equal:15:00'],
            'id_usuario_instructor' => 'nullable|exists:users,id',
            'motivo'                => 'required|string|min:10|max:200',
        ], [
            'id_usuario_aprendiz.required'   => 'El aprendiz es obligatorio.',
            'id_categoria_asesoria.required' => 'La categorÃ­a temÃ¡tica es obligatoria.',
            'fecha.required'                 => 'La fecha es obligatoria.',
            'hora_inicio.required'           => 'La hora de inicio es obligatoria.',
            'hora_inicio.after_or_equal'     => 'La asesoría debe iniciar a partir de las 8:00 a. m.',
            'hora_inicio.before'              => 'La asesoría debe iniciar antes de las 3:00 p. m.',
            'hora_fin.required'              => 'La hora de fin es obligatoria.',
            'hora_fin.after'                 => 'La hora de fin debe ser posterior a la hora de inicio.',
            'hora_fin.before_or_equal'       => 'La asesoría debe finalizar como máximo a las 3:00 p. m.',
            'motivo.required'                => 'El motivo es obligatorio.',
            'motivo.min'                     => 'El motivo debe tener al menos 5 caracteres.',
        ]);

        if ($validator->fails()) { // fails detecta errores; flash conserva el modal e id, y back devuelve errores y datos previamente ingresados.
            session()->flash('modal_abrir', 'modalEditarAsesoria');
            session()->flash('modal_id', $id);
            return /* Regresa a la pantalla anterior para continuar el proceso. */ back()->withInput()->withErrors($validator)->with('error', 'Corrige los errores del formulario de ediciÃ³n.');
        }

        $idInstructor = $request->filled('id_usuario_instructor') ? $request->id_usuario_instructor : null; // filled distingue un instructor elegido de un campo vacÃ­o y normaliza este Ãºltimo a null.

        if ($idInstructor) { // Si se asignÃ³ un instructor, validar que no tenga cruce de horario con otra asesorÃ­a activa
            $hInicio = substr($request->hora_inicio, 0, 5); // Normaliza los valores de hora a cinco caracteres antes de comparar intervalos.
            $hFin = substr($request->hora_fin, 0, 5);

            $hayCruce = Asesoria::where('id_usuario_instructor', $idInstructor) // where aplica los criterios SQL y exists solo comprueba si el solapamiento existe.
                ->whereDate('fecha', $request->fecha)
                ->where('id_asesoria', '!=', $id)
                ->whereNotIn('estado', ['Cancelada', 'Rechazada'])
                ->where(function ($q) use ($hInicio, $hFin) {
                    $q->where('hora_inicio', '<', $hFin)
                      ->where('hora_fin', '>', $hInicio);
                })
                ->exists();

            if ($hayCruce) {
                session()->flash('modal_abrir', 'modalEditarAsesoria'); // Mantiene abierto el modal de ediciÃ³n y devuelve el mensaje asociado al campo conflictivo.
                session()->flash('modal_id', $id);
                return /* Regresa a la pantalla anterior para continuar el proceso. */ back()->withInput()->withErrors([
                    'id_usuario_instructor' => 'El instructor seleccionado tiene un cruce de horario con otra asesorÃ­a.'
                ])->with('error', 'Existe un cruce con otra asesorÃ­a o sesiÃ³n en ese horario.');
            }
        }

        $estadoAnterior = $asesoria->estado;
        $asesoria->id_categoria_asesoria = $request->id_categoria_asesoria; // Copia los campos aceptados al modelo que ya fue consultado; no cambia aquÃ­ la identidad del registro.
        $asesoria->id_usuario_aprendiz   = $request->id_usuario_aprendiz;
        $asesoria->id_usuario_instructor = $idInstructor;
        $asesoria->motivo                = $request->motivo;
        $asesoria->fecha                 = $request->fecha;
        $asesoria->hora_inicio           = $request->hora_inicio;
        $asesoria->hora_fin              = $request->hora_fin;

        if ($asesoria->estado === 'Solicitada' && $idInstructor) { // Si estaba en Solicitada y ahora tiene instructor, pasa a Programada
            $asesoria->estado = 'Programada'; // Al asignar un instructor, la solicitud deja de estar pendiente y pasa a programaciÃ³n.
        } elseif ($asesoria->estado === 'Programada' && !$idInstructor) {
            $asesoria->estado = 'Solicitada'; // Si se retira el instructor, vuelve al estado pendiente de asignaciÃ³n.
        }

        DB::transaction(function () use ($asesoria, $estadoAnterior) {
            $asesoria->save();
            app(AsesoriaEstadoService::class)->registrar(
                $asesoria,
                $estadoAnterior,
                $asesoria->estado,
                (int) Auth::id(),
                'Estado actualizado desde la administración.'
            );
        });

        return /* Envï¿½a al usuario a la ruta indicada despuï¿½s de terminar la acciï¿½n. */ redirect()->route('controlecp.administrador.asesorias.index') // Redirige al listado y agrega un mensaje de Ã©xito de un solo uso.
            ->with('success', 'AsesorÃ­a #' . $id . ' actualizada exitosamente.');
    }

    public function programar(ProgramarAsesoriaRequest $request, $id) // Asigna y programa una asesorÃ­a validando cruces de horario | programar(): Asigna fecha, horario e instructor a una asesorÃ­a; se usa al confirmar su programaciÃ³n.
    {
        if ($res = $this->verificarAccesoAdmin()) return /* Devuelve el resultado de este método. */ $res; // El request dedicado ya validÃ³ campos; el helper comprueba adicionalmente que sea administrador.

        $asesoria = Asesoria::findOrFail($id); // Busca la asesorÃ­a objetivo o genera 404 antes de actualizarla.

        $hInicio = substr($request->hora_inicio, 0, 5); // Normaliza ambas horas al formato HH:MM que se emplea en el cruce de intervalos.
        $hFin = substr($request->hora_fin, 0, 5);

        $hayCruce = Asesoria::where('id_usuario_instructor', $request->id_usuario_instructor) // ValidaciÃ³n de cruce con otra asesorÃ­a activa del mismo instructor | La consulta excluye el registro actual y las canceladas; exists solo necesita saber si hay coincidencia.
            ->whereDate('fecha', $request->fecha)
            ->where('id_asesoria', '!=', $id)
            ->whereNotIn('estado', ['Cancelada', 'Rechazada'])
            ->where(function ($q) use ($hInicio, $hFin) {
                $q->where('hora_inicio', '<', $hFin)
                  ->where('hora_fin', '>', $hInicio);
            })
            ->exists();

        if ($hayCruce) {
            session()->flash('modal_abrir', 'modalProgramar'); // Guarda quÃ© modal reabrir y devuelve el formulario con el error de horario.
            session()->flash('modal_programar_id', $id);
            return /* Regresa a la pantalla anterior para continuar el proceso. */ back()->withInput()->withErrors([
                'id_usuario_instructor' => 'Existe un cruce con otra asesorÃ­a o sesiÃ³n para este instructor en ese horario.'
            ])->with('error', 'Existe un cruce con otra asesorÃ­a o sesiÃ³n en ese horario.');
        }

        DB::transaction(function () use ($asesoria, $request) { // transaction agrupa cambios y notificaciones: si una operaciÃ³n lanza error, la base de datos revierte el bloque.
            $estadoAnterior = $asesoria->estado;
            $asesoria->id_usuario_instructor = $request->id_usuario_instructor; // Asigna instructor, fecha y horas recibidas, cambia estado y persiste el modelo.
            $asesoria->fecha                 = $request->fecha;
            $asesoria->hora_inicio           = $request->hora_inicio;
            $asesoria->hora_fin              = $request->hora_fin;
            $asesoria->estado                = 'Programada';
            $asesoria->save();
            app(AsesoriaEstadoService::class)->registrar(
                $asesoria,
                $estadoAnterior,
                $asesoria->estado,
                (int) Auth::id(),
                'Asesoría programada por la administración.'
            );

            $this->notificarUsuario($asesoria->aprendiz, 'Tu asesoría ha sido programada.'); // Notifica a las dos personas relacionadas después de guardar la programación.
            $this->notificarUsuario($asesoria->instructor, 'Se te ha asignado una asesoría para acompañamiento.');
        });

        return /* Envï¿½a al usuario a la ruta indicada despuï¿½s de terminar la acciï¿½n. */ redirect()->route('controlecp.administrador.asesorias.index') // Devuelve al listado con una confirmaciÃ³n temporal de la asignaciÃ³n.
            ->with('success', 'AsesorÃ­a asignada y programada exitosamente.');
    }

    private function notificarUsuario($usuario, $mensaje, $asesoria = null, $tipoAccion = 'actualizacion') // Registra notificaciÃ³n en la base de datos para el usuario destinatario | notificarUsuario(): EnvÃ­a al usuario la notificaciÃ³n asociada a un cambio; se usa despuÃ©s de acciones sobre la asesorÃ­a.
    {
        if (!$usuario) return /* Devuelve el resultado de este método. */; // Evita intentar notificar una relaciÃ³n opcional que no tiene usuario asociado.

        try {
            $servicio = app(\Modules\ControlECP\Services\NotificacionService::class); // app resuelve el servicio desde el contenedor de Laravel para crear la notificaciÃ³n.
            $claveEvento = $asesoria // El identificador de evento diferencia cada aviso; se deriva de la asesorÃ­a o del usuario.
                ? "asesoria_{$asesoria->id_asesoria}_{$tipoAccion}_" . time()
                : "notif_user_{$usuario->id}_" . uniqid();

            $servicio->crear([ // crear recibe los datos para persistir destinatario, causante, mensaje y referencia al evento.
                'id_usuario_receptor' => $usuario->id,
                'id_usuario_causante' => Auth::id(),
                'modulo'              => 'Asesorías',
                'titulo'              => 'Novedad en Asesoría ECP',
                'mensaje'             => $mensaje,
                'referencia_tipo'     => 'asesoria',
                'referencia_id'       => $asesoria ? $asesoria->id_asesoria : null,
                'clave_evento'        => $claveEvento,
                'clave_agrupacion'    => $asesoria ? "asesoria_{$asesoria->id_asesoria}" : null,
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("No se pudo registrar notificaciÃ³n: " . $e->getMessage()); // Registra el fallo en el log sin detener la operaciÃ³n principal de asesorÃ­a.
        }
    }

    public function reprogramar(ReprogramarAsesoriaRequest $request, $id) // reprogramar(): Valida y guarda una nueva programaciÃ³n; se usa cuando se modifica la fecha o el horario asignado.
    {
        if ($res = $this->verificarAccesoAdmin()) return /* Devuelve el resultado de este método. */ $res; // Valida rol y datos mediante el helper y el request especializado.

        $asesoria = Asesoria::findOrFail($id); // Recupera la asesorÃ­a o retorna un 404 si no existe.

        if ($asesoria->estado === 'Cancelada' || $asesoria->estado === 'Realizada') { // No permite modificar una asesorÃ­a que ya terminÃ³ o fue cancelada.
            return /* Regresa a la pantalla anterior para continuar el proceso. */ back()->with('error', 'No se puede reprogramar una asesorÃ­a cancelada o realizada.');
        }

        if ($asesoria->id_usuario_instructor) { // Si tiene instructor asignado, validar cruces en la nueva fecha y horario
            $hInicio = substr($request->hora_inicio, 0, 5); // Normaliza las horas recibidas para comparar correctamente el intervalo nuevo.
            $hFin = substr($request->hora_fin, 0, 5);

            $hayCruce = Asesoria::where('id_usuario_instructor', $asesoria->id_usuario_instructor) // Busca otra asesorÃ­a activa del mismo instructor en la fecha nueva y con horas superpuestas.
                ->whereDate('fecha', $request->fecha)
                ->where('id_asesoria', '!=', $id)
                ->whereNotIn('estado', ['Cancelada', 'Rechazada'])
                ->where(function ($q) use ($hInicio, $hFin) {
                    $q->where('hora_inicio', '<', $hFin)
                      ->where('hora_fin', '>', $hInicio);
                })
                ->exists();

            if ($hayCruce) {
                session()->flash('modal_abrir', 'modalReprogramar'); // Mantiene el formulario con los datos ingresados y aÃ±ade el error sobre la hora de inicio.
                session()->flash('modal_id', $id);
                return /* Regresa a la pantalla anterior para continuar el proceso. */ back()->withInput()->withErrors([
                    'hora_inicio' => 'El instructor tiene un cruce de horario con otra asesorÃ­a en esa fecha y horario.'
                ])->with('error', 'Existe un cruce de horario con otra sesiÃ³n del instructor.');
            }
        }

        DB::transaction(function () use ($asesoria, $request, $id) { // La transacciÃ³n hace atÃ³micos el registro histÃ³rico, el cambio de fecha/hora y los avisos.
            $hist = new AsesoriaHistorial(); // Guardar trazabilidad en asesoria_historial sin perder el historial anterior | Crea una nueva fila de historial con usuario, motivo y valores de antes/despuÃ©s.
            $hist->id_asesoria    = $id;
            $hist->id_usuario     = Auth::id();
            $hist->accion         = 'Reprogramo';
            $hist->motivo         = $request->motivo;
            $hist->fecha_anterior = $asesoria->fecha;
            $hist->hora_anterior  = $asesoria->hora_inicio;
            $hist->fecha_nueva    = $request->fecha;
            $hist->hora_nueva     = $request->hora_inicio;
            $hist->fecha          = Carbon::now();
            $hist->save(); // save conserva el evento histÃ³rico como registro independiente.

            $asesoria->fecha       = $request->fecha; // Actualizar asesorÃ­a
            $asesoria->hora_inicio = $request->hora_inicio;
            $asesoria->hora_fin    = $request->hora_fin;
            $asesoria->save(); // Persiste los datos nuevos en la asesorÃ­a original.

            $this->notificarUsuario($asesoria->aprendiz, 'Tu asesorÃ­a ha sido reprogramada.'); // Avisa al aprendiz e instructor; el segundo aviso solo se envÃ­a si hay instructor relacionado.
            if ($asesoria->instructor) {
                $this->notificarUsuario($asesoria->instructor, 'Una de tus asesorÃ­as ha sido reprogramada.');
            }
        });

        return /* Envï¿½a al usuario a la ruta indicada despuï¿½s de terminar la acciï¿½n. */ redirect()->route('controlecp.administrador.asesorias.index') // Al terminar la transacciÃ³n, regresa al panel indicando que el cambio y su historial se guardaron.
            ->with('success', 'AsesorÃ­a reprogramada exitosamente. Se guardÃ³ el historial del cambio.');
    }

    public function cancelar(CancelarAsesoriaRequest $request, $id) // cancelar(): Registra la cancelaciÃ³n y su motivo; se usa al cancelar una asesorÃ­a.
    {
        if ($res = $this->verificarAccesoAdmin()) return /* Devuelve el resultado de este método. */ $res; // El request ya valida el motivo y el helper restringe la acciÃ³n al administrador.

        $asesoria = Asesoria::findOrFail($id); // Recupera la asesorÃ­a que se cancelarÃ¡; si no existe, findOrFail responde 404.

        if ($asesoria->estado === 'Cancelada') { // Evita duplicar el evento de cancelaciÃ³n para una asesorÃ­a que ya estÃ¡ cancelada.
            return /* Regresa a la pantalla anterior para continuar el proceso. */ back()->with('error', 'La asesorÃ­a ya se encuentra cancelada.');
        }

        DB::transaction(function () use ($asesoria, $request, $id) { // La transacciÃ³n garantiza que historial, estado y notificaciones se procesen como una sola operaciÃ³n.
            $estadoAnterior = $asesoria->estado;
            $hist = new AsesoriaHistorial(); // Registrar acciÃ³n en asesoria_historial | Crea una fila de auditorÃ­a con el estado horario previo y quiÃ©n ejecutÃ³ la acciÃ³n.
            $hist->id_asesoria    = $id;
            $hist->id_usuario     = Auth::id();
            $hist->accion         = 'Cancelo';
            $hist->motivo         = $request->motivo;
            $hist->fecha_anterior = $asesoria->fecha;
            $hist->hora_anterior  = $asesoria->hora_inicio;
            $hist->fecha_nueva    = null;
            $hist->hora_nueva     = null;
            $hist->fecha          = Carbon::now();
            $hist->save(); // Inserta el registro de historial antes de cambiar la asesorÃ­a.

            $asesoria->estado                = 'Cancelada'; // Actualizar asesorÃ­a con motivo y cancelador
            $asesoria->motivo_cancelacion    = $request->motivo;
            $asesoria->id_usuario_cancelador = Auth::id();
            $asesoria->save(); // Guarda el nuevo estado, el motivo y el id del usuario que cancelÃ³.
            app(AsesoriaEstadoService::class)->registrar(
                $asesoria,
                $estadoAnterior,
                $asesoria->estado,
                (int) Auth::id(),
                $request->motivo
            );

            $this->notificarUsuario($asesoria->aprendiz, 'Tu asesorÃ­a ha sido cancelada.'); // EnvÃ­a el aviso al aprendiz y, si existe, a la persona instructora asignada.
            if ($asesoria->instructor) {
                $this->notificarUsuario($asesoria->instructor, 'Una asesorÃ­a que tenÃ­as asignada ha sido cancelada.');
            }
        });

        return /* Envï¿½a al usuario a la ruta indicada despuï¿½s de terminar la acciï¿½n. */ redirect()->route('controlecp.administrador.asesorias.index') // Regresa al listado con una confirmaciÃ³n persistida solo para la siguiente peticiÃ³n.
            ->with('success', 'AsesorÃ­a cancelada exitosamente y registrada en el historial.');
    }

    public function finalizar(Request $request, $id) // finalizar(): Marca como realizada una asesorÃ­a y registra su cierre; se usa al confirmar que la sesiÃ³n terminÃ³.
    {
        if ($res = $this->verificarAccesoAdmin()) return /* Devuelve el resultado de este método. */ $res; // Comprueba permisos antes de modificar el estado.

        $asesoria = Asesoria::findOrFail($id); // Busca la asesorÃ­a objetivo y falla con 404 si no existe.

        if ($asesoria->estado !== 'Programada') {
            return back()->with('error', 'Solo se puede finalizar una asesoría aceptada y programada.');
        }

        $request->validate([
            'avances'       => ['nullable', 'string', 'min:10', 'max:200'],
            'compromisos'   => ['nullable', 'string', 'min:10', 'max:200'],
            'observaciones' => ['nullable', 'string', 'min:10', 'max:200'],
        ]);

        DB::transaction(function () use ($asesoria, $request, $id) { // La transacciÃ³n mantiene consistente el cierre, el seguimiento opcional y las notificaciones.
            $estadoAnterior = $asesoria->estado;
            $asesoria->estado = 'Realizada'; // Cambiar estado a Realizada
            $asesoria->fecha_realizacion = now();
            $asesoria->save(); // Persiste el cierre antes de generar sus avisos relacionados.
            app(AsesoriaEstadoService::class)->registrar(
                $asesoria,
                $estadoAnterior,
                $asesoria->estado,
                (int) Auth::id(),
                'Asesoría marcada como realizada desde la administración.'
            );

            if ($request->filled('observaciones')) { // Si se suministraron observaciones o notas de finalizaciÃ³n, se registra el seguimiento correspondiente | filled exige un valor no vacÃ­o, por lo que un formulario sin observaciones no crea seguimiento.
                $seg = new AsesoriaSeguimiento(); // new prepara un registro de seguimiento en memoria y las asignaciones completan sus columnas.
                $seg->id_asesoria                     = $id;
                $seg->id_usuario                      = Auth::id();
                $seg->id_asesoria_seguimiento_corrige = null;
                $seg->avances                         = $request->input('avances', 'AsesorÃ­a finalizada y completada con Ã©xito.');
                $seg->compromisos                     = $request->input('compromisos', 'Cierre formal de la asesorÃ­a.');
                $seg->observaciones                   = $request->observaciones;
                $seg->fecha                           = Carbon::now();
                $seg->save(); // Inserta la nota de cierre relacionada con esta asesorÃ­a.
            }

            $this->notificarUsuario($asesoria->aprendiz, 'Tu asesorÃ­a ha sido marcada como finalizada exitosamente.', $asesoria, 'finalizada'); // Avisa a las personas relacionadas; la notificaciÃ³n al instructor depende de que haya asignaciÃ³n.
            if ($asesoria->instructor) {
                $this->notificarUsuario($asesoria->instructor, 'La asesorÃ­a asignada ha sido completada y finalizada.', $asesoria, 'finalizada');
            }
        });

        return /* Envï¿½a al usuario a la ruta indicada despuï¿½s de terminar la acciï¿½n. */ redirect()->route('controlecp.administrador.asesorias.index') // Redirige al panel con el identificador de la asesorÃ­a cerrada en el mensaje.
            ->with('success', "AsesorÃ­a #{$id} marcada como finalizada exitosamente.");
    }

    public function storeSeguimiento(StoreSeguimientoRequest $request, $id) // storeSeguimiento(): Valida y guarda una nota de seguimiento; se usa al documentar avances de la asesorÃ­a.
    {
        if ($res = $this->verificarAccesoAdmin()) return /* Devuelve el resultado de este método. */ $res; // El request especializado valida los campos y el helper comprueba el rol antes de continuar.

        $asesoria = Asesoria::findOrFail($id); // Asegura que la nota se asocie con una asesorÃ­a existente.
        if ($asesoria->estado !== 'Programada') {
            return back()->with('error', 'Solo se puede registrar el seguimiento final de una asesoría programada.');
        }

        DB::transaction(function () use ($asesoria, $request, $id) { // Agrupa la creaciÃ³n de la nota y el cambio de estado en una sola transacciÃ³n.
            $estadoAnterior = $asesoria->estado;
            $seg = new AsesoriaSeguimiento(); // Crea una nueva fila de seguimiento y vincula su autor y asesorÃ­a.
            $seg->id_asesoria                     = $id;
            $seg->id_usuario                      = Auth::id();
            $seg->id_asesoria_seguimiento_corrige = null;
            $seg->avances                         = $request->avances;
            $seg->compromisos                     = $request->compromisos;
            $seg->observaciones                   = $request->observaciones;
            $seg->fecha                           = Carbon::now();
            $seg->save(); // Inserta la nota validada en la tabla de seguimientos.

            $asesoria->estado = 'Realizada'; // Pasa a estado Realizada
            $asesoria->fecha_realizacion = now();
            $asesoria->save(); // Guarda el nuevo estado junto con la nota, dentro de la misma transacciÃ³n.
            app(AsesoriaEstadoService::class)->registrar(
                $asesoria,
                $estadoAnterior,
                $asesoria->estado,
                (int) Auth::id(),
                'Seguimiento final registrado desde la administración.'
            );
        });

        return /* Envï¿½a al usuario a la ruta indicada despuï¿½s de terminar la acciï¿½n. */ redirect()->route('controlecp.administrador.asesorias.index') // Informa al usuario que se guardÃ³ el seguimiento y se cerrÃ³ la asesorÃ­a.
            ->with('success', 'Seguimiento registrado exitosamente. La asesorÃ­a pasÃ³ a estado Realizada.');
    }

    public function corregirSeguimiento(CorregirSeguimientoRequest $request, $id) // corregirSeguimiento(): Registra la correcciÃ³n de un seguimiento previo; se usa al rectificar una nota existente.
    {
        if ($res = $this->verificarAccesoAdmin()) return /* Devuelve el resultado de este método. */ $res; // El formulario llega validado por el request especializado; el helper comprueba el rol administrador.

        $original = AsesoriaSeguimiento::findOrFail($id); // $id es el id_asesoria_seguimiento original a corregir | findOrFail localiza la nota base sin modificarla y devuelve 404 si no existe.

        DB::transaction(function () use ($original, $request) { // Envuelve la nueva correcciÃ³n en una transacciÃ³n para evitar una fila parcial.
            $nuevo = new AsesoriaSeguimiento(); // Crea un registro NUEVO que apunta al original, nunca borra ni sobrescribe | El nuevo modelo conserva la trazabilidad enlazando su id con el seguimiento original.
            $nuevo->id_asesoria                     = $original->id_asesoria;
            $nuevo->id_usuario                      = Auth::id();
            $nuevo->id_asesoria_seguimiento_corrige = $original->id_asesoria_seguimiento;
            $nuevo->avances                         = $request->avances;
            $nuevo->compromisos                     = $request->compromisos;
            $nuevo->observaciones                   = $request->observaciones;
            $nuevo->motivo_correccion               = $request->motivo_correccion;
            $nuevo->fecha                           = Carbon::now();
            $nuevo->save(); // Inserta la correcciÃ³n como una fila independiente.
        });

        return /* Envï¿½a al usuario a la ruta indicada despuï¿½s de terminar la acciï¿½n. */ redirect()->route('controlecp.administrador.asesorias.index') // Regresa al listado sin alterar la nota anterior y comunica el resultado.
            ->with('success', 'CorrecciÃ³n de seguimiento registrada exitosamente sin alterar el registro original.');
    }

    public function agregarRecurso(AsignarRecursoRequest $request, $id) // agregarRecurso(): Asocia un recurso de inventario a una asesorÃ­a; se usa al asignar materiales necesarios.
    {
        if ($res = $this->verificarAccesoAdmin()) return /* Devuelve el resultado de este método. */ $res; // El request valida cantidad y recurso; aquÃ­ se verifica permiso administrativo.

        $asesoria = Asesoria::findOrFail($id); // Recupera ambos modelos y devuelve 404 si la asesorÃ­a o el inventario no existen.
        $inventario = Inventory::findOrFail($request->id_inventario);

        if ($inventario->stock < $request->cantidad) { // Compara disponibilidad antes de iniciar el descuento para evitar asignar mÃ¡s de lo existente.
            session()->flash('modal_abrir', 'modalRecursos'); // Preserva el modal y los valores del formulario para que el usuario corrija la cantidad.
            session()->flash('modal_id', $id);
            return /* Regresa a la pantalla anterior para continuar el proceso. */ back()->withInput()->withErrors([
                'cantidad' => "Stock insuficiente en inventario. Stock disponible: {$inventario->stock}"
            ])->with('error', 'Stock insuficiente para este recurso.');
        }

        DB::transaction(function () use ($asesoria, $inventario, $request, $id) { // Agrupa descuento y vÃ­nculo del recurso: ambos cambios se confirman juntos o ninguno queda aplicado.
            $inventario->stock -= $request->cantidad; // Descontar del inventario | Ajusta la existencia disponible y evita que amount resulte negativo.
            $inventario->amount = max(0, $inventario->amount - $request->cantidad);
            $inventario->save(); // Persiste los nuevos valores del inventario.

            $recurso = AsesoriaRecurso::where('id_asesoria', $id) // Vincular recurso en asesoria_recursos | where limita por asesorÃ­a e inventario; first obtiene la primera relaciÃ³n o null.
                ->where('id_inventario', $inventario->id)
                ->first();

            if ($recurso) { // Si el vÃ­nculo ya existe, suma la cantidad; si no, crea y guarda uno nuevo.
                $recurso->cantidad += $request->cantidad;
                $recurso->save(); // Guarda el total acumulado de este recurso para la asesorÃ­a.
            } else {
                $recurso = new AsesoriaRecurso(); // Prepara un vÃ­nculo nuevo entre la asesorÃ­a y el artÃ­culo de inventario.
                $recurso->id_asesoria   = $id;
                $recurso->id_inventario = $inventario->id;
                $recurso->cantidad      = $request->cantidad;
                $recurso->save(); // Inserta la relaciÃ³n con la cantidad solicitada.
            }
        });

        return /* Envï¿½a al usuario a la ruta indicada despuï¿½s de terminar la acciï¿½n. */ redirect()->route('controlecp.administrador.asesorias.index') // Regresa al panel y confirma la cantidad descontada.
            ->with('success', "Recurso vinculado exitosamente. Stock descontado: {$request->cantidad}.");
    }

    public function consultarDisponibilidad($usuario) // consultarDisponibilidad(): Consulta los horarios disponibles de un instructor; se usa al mostrar opciones de agenda.
    {
        if ($res = $this->verificarAccesoAdmin()) return /* Devuelve el resultado de este método. */ $res; // Solo los administradores pueden consultar la agenda de otros instructores.

        $nombresDias = [ // Esta tabla traduce el nÃºmero de dÃ­a de la base de datos a un nombre legible.
            1 => 'Lunes',
            2 => 'Martes',
            3 => 'Miércoles',
            4 => 'Jueves',
            5 => 'Viernes',
            6 => 'SÃ¡bado',
            7 => 'Domingo',
        ];

        $disponibilidades = DisponibilidadInstructor::with('categoria')->where('id_usuario', $usuario) // Filtra las franjas vigentes, las ordena por calendario y get ejecuta la consulta. | map convierte cada modelo a un arreglo simple para la respuesta, usando relaciones/valores formateados.
            ->where('vigente', true)
            ->orderBy('anio', 'desc')
            ->orderBy('trimestre', 'asc')
            ->orderBy('dia_semana', 'asc')
            ->orderBy('hora_inicio', 'asc')
            ->get()
            ->map(function ($d) use ($nombresDias) {
                return /* Devuelve el resultado de este mï¿½todo. */ [
                    'id'          => $d->id_disponibilidad_instructor,
                    'categoria_id' => $d->id_categoria_asesoria,
                    'categoria'   => $d->categoria?->nombre ?? 'Sin categoría',
                    'anio'        => $d->anio,
                    'trimestre'   => 'T' . $d->trimestre,
                    'dia_semana'  => $d->dia_semana,
                    'dia_nombre'  => $nombresDias[$d->dia_semana] ?? "DÃ­a {$d->dia_semana}",
                    'hora_inicio' => str_replace(['am', 'pm'], ['a. m.', 'p. m.'], Carbon::parse($d->hora_inicio)->format('g:i a')),
                    'hora_fin'    => str_replace(['am', 'pm'], ['a. m.', 'p. m.'], Carbon::parse($d->hora_fin)->format('g:i a')),
                    'hora_inicio_raw' => substr($d->hora_inicio, 0, 5),
                    'hora_fin_raw'    => substr($d->hora_fin, 0, 5),
                    'habilitada'  => (bool)$d->habilitada,
                ];
            });

        return /* Devuelve los datos en formato JSON para la interfaz. */ response()->json([ // Devuelve JSON con el resultado transformado para el consumidor de la interfaz.
            'success'          => true,
            'disponibilidades' => $disponibilidades,
        ]);
    }

    public function guardarCategoriaDisponibilidad(Request $request)
    {
        if ($res = $this->verificarAccesoAdmin()) return $res;

        $data = $request->validate([
            'id_categoria_asesoria' => ['required', 'integer', 'exists:categorias_asesoria,id_categoria_asesoria'],
        ]);
        $categoriaActiva = CategoriaAsesoria::where('id_categoria_asesoria', $data['id_categoria_asesoria'])
            ->where('estado', 'Activa')->exists();
        if (!$categoriaActiva) {
            return back()->withErrors(['id_categoria_asesoria' => 'Selecciona una categoría activa.'])
                ->withInput()->with('modal_abrir', 'modalDisponibilidad');
        }

        DB::transaction(function () use ($data) {
            DB::table('disponibilidad_categoria_usuario')->updateOrInsert(
                ['id_usuario' => Auth::id()],
                ['id_categoria_asesoria' => (int) $data['id_categoria_asesoria']]
            );
            DisponibilidadInstructor::where('id_usuario', Auth::id())
                ->where('vigente', true)
                ->update(['id_categoria_asesoria' => (int) $data['id_categoria_asesoria']]);
        });

        return back()->with('success', 'La categoría de tu disponibilidad fue guardada; tus días y horarios no cambiaron.')
            ->with('modal_abrir', 'modalDisponibilidad');
    }

    public function guardarDisponibilidad(Request $request) // guardarDisponibilidad(): Valida y guarda la disponibilidad horaria de instructores; se usa al actualizar sus franjas disponibles.
    {
        if ($res = $this->verificarAccesoAdmin()) return /* Devuelve el resultado de este método. */ $res; // No procesa el formulario de agenda hasta confirmar el rol administrador.

        $validator = Validator::make($request->all(), [ // all recoge los datos enviados y Validator::make aplica reglas junto a textos de error legibles.
            'anio'        => ['required', 'integer', 'min:2024', 'max:2035'],
            'trimestre'   => ['required', 'integer', 'min:1', 'max:4'],
            'dia_semana'  => ['required', 'integer', 'min:1', 'max:5'],
            'hora_inicio' => ['required', 'date_format:H:i', 'after_or_equal:08:00', 'before:15:00'],
            'hora_fin'    => ['required', 'date_format:H:i', 'after:hora_inicio', 'before_or_equal:15:00'],
        ], [
            'hora_inicio.required'=> 'La hora de inicio es requerida.',
            'hora_fin.required'   => 'La hora de fin es requerida.',
            'hora_fin.after'      => 'La hora de fin debe ser posterior a la de inicio.',
            'hora_inicio.after_or_equal' => 'La disponibilidad debe iniciar a partir de las 8:00 a. m.',
            'hora_inicio.before' => 'La disponibilidad debe iniciar antes de las 3:00 p. m.',
            'hora_fin.before_or_equal' => 'La disponibilidad debe finalizar como máximo a las 3:00 p. m.',
        ]);

        if ($validator->fails()) { // fails detecta entradas invÃ¡lidas; flash permite reabrir el modal y back devuelve errores y datos.
            session()->flash('modal_abrir', 'modalDisponibilidad');
            return /* Regresa a la pantalla anterior para continuar el proceso. */ back()->withErrors($validator)->withInput();
        }

        $categoriaId = DB::table('disponibilidad_categoria_usuario')
            ->where('id_usuario', Auth::id())->value('id_categoria_asesoria');
        if (!$categoriaId || !CategoriaAsesoria::where('id_categoria_asesoria', $categoriaId)->where('estado', 'Activa')->exists()) {
            session()->flash('modal_abrir', 'modalDisponibilidad');
            return back()->withErrors(['id_categoria_asesoria' => 'Selecciona y guarda una categoría activa antes de agregar franjas.'])->withInput();
        }

        $hayCruce = DisponibilidadInstructor::where('id_usuario', Auth::id())
            ->where('anio', $request->anio)
            ->where('trimestre', $request->trimestre)
            ->where('dia_semana', $request->dia_semana)
            ->where('vigente', true)
            ->where('habilitada', true)
            ->where('hora_inicio', '<', $request->hora_fin)
            ->where('hora_fin', '>', $request->hora_inicio)
            ->exists();
        if ($hayCruce) {
            session()->flash('modal_abrir', 'modalDisponibilidad');
            return back()->withErrors(['hora_inicio' => 'La franja se cruza con otra disponibilidad activa de ese día.'])->withInput();
        }

        DB::transaction(function () use ($request) { // Una transacciÃ³n protege la invalidaciÃ³n de franjas antiguas y el alta de la nueva.
            DisponibilidadInstructor::where('id_usuario', Auth::id()) // Las franjas anteriores del administrador para ese periodo y día pasan al historial.
                ->where('anio', $request->anio)
                ->where('trimestre', $request->trimestre)
                ->where('dia_semana', $request->dia_semana)
                ->where('id_categoria_asesoria', $categoriaId)
                ->update(['vigente' => false]);

            $disp = new DisponibilidadInstructor(); // Construye una franja nueva marcada como vigente y habilitada.
            $disp->id_usuario     = Auth::id();
            $disp->id_categoria_asesoria = $categoriaId;
            $disp->anio           = $request->anio;
            $disp->trimestre      = $request->trimestre;
            $disp->dia_semana     = $request->dia_semana;
            $disp->hora_inicio    = $request->hora_inicio;
            $disp->hora_fin       = $request->hora_fin;
            $disp->habilitada     = true;
            $disp->vigente        = true;
            $disp->fecha_registro = Carbon::now();
            $disp->save(); // save inserta la franja y conserva las anteriores como historial.
        });

        return redirect()->route('controlecp.administrador.asesorias.index')
            ->with('success', 'Tu franja de disponibilidad para la categoría seleccionada fue guardada.')
            ->with('modal_abrir', 'modalDisponibilidad');
    }

    public function actualizarDisponibilidad(Request $request, $id)
    {
        if ($res = $this->verificarAccesoAdmin()) return $res;

        $disponibilidad = DisponibilidadInstructor::where('id_disponibilidad_instructor', $id)
            ->where('id_usuario', Auth::id())
            ->where('vigente', true)
            ->firstOrFail();

        $validator = Validator::make($request->all(), [
            'hora_inicio' => ['required', 'date_format:H:i', 'after_or_equal:08:00', 'before:15:00'],
            'hora_fin' => ['required', 'date_format:H:i', 'after:hora_inicio', 'before_or_equal:15:00'],
        ], [
            'hora_inicio.after_or_equal' => 'La disponibilidad debe iniciar a partir de las 8:00 a. m.',
            'hora_inicio.before' => 'La hora de inicio debe ser antes de las 3:00 p. m.',
            'hora_fin.after' => 'La hora de fin debe ser posterior a la de inicio.',
            'hora_fin.before_or_equal' => 'La disponibilidad debe finalizar como máximo a las 3:00 p. m.',
        ]);

        if ($validator->fails()) {
            session()->flash('modal_abrir', 'modalEditarDisponibilidad');
            session()->flash('modal_id', $disponibilidad->id_disponibilidad_instructor);
            return back()->withErrors($validator)->withInput();
        }

        $hayCruce = DisponibilidadInstructor::where('id_usuario', Auth::id())
            ->where('anio', $disponibilidad->anio)
            ->where('trimestre', $disponibilidad->trimestre)
            ->where('dia_semana', $disponibilidad->dia_semana)
            ->where('vigente', true)
            ->where('habilitada', true)
            ->where('id_disponibilidad_instructor', '!=', $disponibilidad->id_disponibilidad_instructor)
            ->where('hora_inicio', '<', $request->hora_fin)
            ->where('hora_fin', '>', $request->hora_inicio)
            ->exists();
        if ($hayCruce) {
            session()->flash('modal_abrir', 'modalEditarDisponibilidad');
            session()->flash('modal_id', $disponibilidad->id_disponibilidad_instructor);
            return back()->withErrors(['hora_inicio' => 'La franja se cruza con otra disponibilidad activa de ese día.'])->withInput();
        }

        $disponibilidad->hora_inicio = $request->hora_inicio;
        $disponibilidad->hora_fin = $request->hora_fin;
        $disponibilidad->save();

        return redirect()->route('controlecp.administrador.asesorias.index')
            ->with('success', 'El horario de disponibilidad fue actualizado.')
            ->with('modal_abrir', 'modalDisponibilidad');
    }

    public function cambiarEstadoDisponibilidad(Request $request, $id)
    {
        if ($res = $this->verificarAccesoAdmin()) return $res;

        $data = $request->validate([
            'habilitada' => ['required', 'boolean'],
        ]);
        $disponibilidad = DisponibilidadInstructor::where('id_disponibilidad_instructor', $id)
            ->where('id_usuario', Auth::id())
            ->where('vigente', true)
            ->firstOrFail();
        $disponibilidad->habilitada = (bool) $data['habilitada'];
        $disponibilidad->save();

        return redirect()->route('controlecp.administrador.asesorias.index')
            ->with('success', $disponibilidad->habilitada
                ? 'La franja de disponibilidad fue activada.'
                : 'La franja de disponibilidad fue desactivada.')
            ->with('modal_abrir', 'modalDisponibilidad');
    }

    public function storeCategoria(Request $request) // storeCategoria(): Valida y crea una categorÃ­a de asesorÃ­a; se usa al registrar una nueva opciÃ³n de clasificaciÃ³n.
    {
        if ($res = $this->verificarAccesoAdmin()) return /* Devuelve el resultado de este método. */ $res; // Impide que perfiles sin permisos administrativos modifiquen el catÃ¡logo.

        $validator = Validator::make($request->all(), [ // all entrega los campos enviados; Validator construye las reglas y mensajes personalizados.
            'nombre'         => ['required', 'string', 'max:100', 'unique:categorias_asesoria,nombre'],
        ], [
            'nombre.required' => 'El nombre de la categorÃ­a es obligatorio.',
            'nombre.unique'   => 'Ya existe una categorÃ­a con ese nombre.',
        ]);

        if ($validator->fails()) { // Si hay errores, conserva los datos y solicita reabrir el modal de categorÃ­as.
            session()->flash('modal_abrir', 'modalCategorias');
            return /* Regresa a la pantalla anterior para continuar el proceso. */ back()->withErrors($validator)->withInput();
        }

        $categoria = new CategoriaAsesoria(); // Crea el modelo en memoria, limpia el nombre y asigna estado inicial.
        $categoria->id_administrador = Auth::id();
        $categoria->nombre = trim($request->nombre);
        $categoria->estado = 'Activa';
        $categoria->save(); // save inserta la nueva categorÃ­a.

        return /* Envï¿½a al usuario a la ruta indicada despuï¿½s de terminar la acciï¿½n. */ redirect()->route('controlecp.administrador.asesorias.index') // Vuelve a la pantalla administrativa con un aviso temporal.
            ->with('success', "CategorÃ­a '{$categoria->nombre}' creada exitosamente.");
    }

    public function updateCategoria(Request $request, $id) // updateCategoria(): Valida y actualiza una categorÃ­a existente; se usa al guardar su ediciÃ³n.
    {
        if ($res = $this->verificarAccesoAdmin()) return /* Devuelve el resultado de este método. */ $res; // Requiere el rol administrador para cambiar categorÃ­as.

        $categoria = CategoriaAsesoria::where(function ($query) {
            $query->whereNull('id_administrador')->orWhere('id_administrador', Auth::id());
        })->findOrFail($id); // Busca una categorÃ­a propia o heredada.

        $validator = Validator::make($request->all(), [ // Valida campos y excluye el id actual de la regla unique para permitir que conserve su mismo nombre.
            'nombre'         => ['required', 'string', 'max:100', 'unique:categorias_asesoria,nombre,'.$id.',id_categoria_asesoria'],
        ], [
            'nombre.required' => 'El nombre de la categorÃ­a es obligatorio.',
            'nombre.unique'   => 'Ya existe una categorÃ­a con ese nombre.',
        ]);

        if ($validator->fails()) { // Si la validaciÃ³n falla, preserva la entrada y devuelve al modal con los errores.
            session()->flash('modal_abrir', 'modalCategorias');
            return /* Regresa a la pantalla anterior para continuar el proceso. */ back()->withErrors($validator)->withInput();
        }

        DB::transaction(function () use ($categoria, $request) {
            $categoria->id_administrador = Auth::id();
            $categoria->nombre = trim($request->nombre);
            $categoria->save();
        });

        return /* Envï¿½a al usuario a la ruta indicada despuï¿½s de terminar la acciï¿½n. */ redirect()->route('controlecp.administrador.asesorias.index') // Regresa al panel para mostrar la confirmaciÃ³n de actualizaciÃ³n.
            ->with('success', "CategorÃ­a '{$categoria->nombre}' actualizada exitosamente.");
    }

    public function toggleCategoriaEstado($id) // toggleCategoriaEstado(): Alterna el estado activo de una categorÃ­a; se usa al habilitarla o deshabilitarla desde el catÃ¡logo.
    {
        if ($res = $this->verificarAccesoAdmin()) return /* Devuelve el resultado de este método. */ $res; // Solo una cuenta administradora puede activar o desactivar categorÃ­as.

        $categoria = CategoriaAsesoria::where(function ($query) {
            $query->whereNull('id_administrador')->orWhere('id_administrador', Auth::id());
        })->findOrFail($id); // Recupera una categorÃ­a propia o heredada.
        DB::transaction(function () use ($categoria) {
            $categoria->id_administrador = Auth::id();
            $categoria->estado = ($categoria->estado === 'Activa') ? 'Inactiva' : 'Activa';
            $categoria->save();
        });

        return /* Envï¿½a al usuario a la ruta indicada despuï¿½s de terminar la acciï¿½n. */ redirect()->route('controlecp.administrador.asesorias.index') // Vuelve al catÃ¡logo y muestra cuÃ¡l estado quedÃ³ aplicado.
            ->with('success', "Estado de la categorÃ­a cambiado a '{$categoria->estado}'.");
    }

    public function reporte(Request $request) // reporte(): Genera los datos de asesorÃ­as segÃºn filtros; se usa al consultar o exportar el reporte administrativo.
    {
        if ($res = $this->verificarAccesoAdmin()) return /* Devuelve el resultado de este método. */ $res; // Rechaza perfiles no administrativos antes de preparar o exportar datos.

        $request->validate([
            'formato' => ['nullable', 'in:csv,xlsx,pdf,print'],
            'categoria_id' => ['nullable', 'integer', 'exists:categorias_asesoria,id_categoria_asesoria'],
            'id_users_instructor' => ['nullable', 'regex:/^(sin_asignar|\d+)$/'],
            'estado' => ['nullable', 'in:Solicitada,Programada,Rechazada,Realizada,Cancelada'],
            'ficha_id' => ['nullable', 'integer', 'exists:courses,id'],
            'trimestre' => ['nullable', 'integer', 'between:1,4'],
            'fecha_desde' => ['nullable', 'date'],
            'fecha_hasta' => ['nullable', 'date', 'after_or_equal:fecha_desde'],
        ]);

        $query = Asesoria::with([ // with carga las relaciones que se imprimirÃ¡n junto con cada asesorÃ­a.
            'categoria',
            'aprendiz.person',
            'instructor.person',
            'usuarioRegistro.person',
            'usuarioCancelador.person',
        ]);

        if ($request->filled('categoria_id')) { // Cada bloque filled aplica su filtro solo cuando la peticiÃ³n contiene un valor no vacÃ­o.
            $query->where('id_categoria_asesoria', $request->categoria_id); // where agrega una igualdad a la consulta que se ejecutarÃ¡ al final.
        }
        if ($request->filled('id_users_instructor')) {
            if ($request->id_users_instructor === 'sin_asignar') {
                $query->whereNull('id_usuario_instructor'); // whereNull selecciona asesorÃ­as sin instructor.
            } else {
                $query->where('id_usuario_instructor', $request->id_users_instructor); // En los demÃ¡s casos se filtra por el id del instructor solicitado.
            }
        }
        if ($request->filled('estado')) {
            $query->where('estado', $request->estado); // AÃ±ade la condiciÃ³n del estado solicitado.
        }
        if ($request->filled('ficha_id')) {
            $aprendicesDeFicha = Apprentice::query()
                ->select('person_id')
                ->where('course_id', $request->ficha_id);
            $usuariosDeFicha = User::query()
                ->select('id')
                ->whereIn('person_id', $aprendicesDeFicha);
            $query->whereIn('id_usuario_aprendiz', $usuariosDeFicha);
        }
        if ($request->filled('trimestre')) {
            $t = (int)$request->trimestre; // Convierte el trimestre a entero para usarlo como selector de los lÃ­mites de mes.
            $meses = match($t) { // match elige el rango de meses; el caso default cubre todo el aÃ±o si el valor no coincide.
                1 => [1, 3],
                2 => [4, 6],
                3 => [7, 9],
                4 => [10, 12],
                default => [1, 12],
            };
            $query->whereMonth('fecha', '>=', $meses[0])->whereMonth('fecha', '<=', $meses[1]); // whereMonth agrega los lÃ­mites inclusivos de inicio y fin para ese trimestre.
        }
        if ($request->filled('fecha_desde')) {
            $query->whereDate('fecha', '>=', $request->fecha_desde); // whereDate compara la fecha calendario con el lÃ­mite inicial.
        }
        if ($request->filled('fecha_hasta')) {
            $query->whereDate('fecha', '<=', $request->fecha_hasta); // Aplica el lÃ­mite final inclusivo.
        }

        $asesorias = $query->orderBy('fecha', 'desc')->orderBy('hora_inicio', 'desc')->get(); // orderBy define el orden de salida y get ejecuta la consulta, cargando todas las filas que cumplen los filtros.
        $personasAprendices = $asesorias->pluck('aprendiz.person_id')->filter()->unique();
        $aprendicesPorPersona = Apprentice::with('course')
            ->whereIn('person_id', $personasAprendices)
            ->get()
            ->keyBy('person_id');
        $fichasPorUsuario = $asesorias->mapWithKeys(function ($asesoria) use ($aprendicesPorPersona) {
            $curso = $asesoria->aprendiz
                ? $aprendicesPorPersona->get($asesoria->aprendiz->person_id)?->course
                : null;

            return [$asesoria->id_usuario_aprendiz => $curso?->code ?? 'Sin ficha'];
        });

        if ($request->get('formato') === 'xlsx') {
            $filasExcel = $asesorias->map(function ($asesoria) use ($fichasPorUsuario) {
                return [
                    $asesoria->id_asesoria,
                    $asesoria->aprendiz?->full_name ?? 'No registrado',
                    $asesoria->aprendiz?->person?->document_number ?? '',
                    $asesoria->aprendiz?->email ?? '',
                    $fichasPorUsuario->get($asesoria->id_usuario_aprendiz, 'Sin ficha'),
                    $asesoria->categoria?->nombre ?? 'Sin categoría',
                    $asesoria->instructor?->full_name ?? 'Sin asignar',
                    $asesoria->fecha?->format('d/m/Y') ?? '',
                    str_replace(['am', 'pm'], ['a. m.', 'p. m.'], Carbon::parse($asesoria->hora_inicio)->format('g:i a')),
                    str_replace(['am', 'pm'], ['a. m.', 'p. m.'], Carbon::parse($asesoria->hora_fin)->format('g:i a')),
                    $asesoria->estado,
                    $asesoria->motivo,
                    $asesoria->fecha_solicitud?->format('d/m/Y g:i a') ?? '',
                    $asesoria->fecha_realizacion?->format('d/m/Y g:i a') ?? '',
                    $asesoria->evidencia_descripcion ?? '',
                    $asesoria->usuarioCancelador?->full_name ?? '',
                    $asesoria->motivo_cancelacion ?? '',
                ];
            });

            $categoriaFiltro = $request->filled('categoria_id')
                ? (CategoriaAsesoria::find($request->categoria_id)?->nombre ?? 'Categoría seleccionada')
                : 'Todas';
            $instructorFiltro = 'Todos';
            if ($request->input('id_users_instructor') === 'sin_asignar') {
                $instructorFiltro = 'Sin asignar';
            } elseif ($request->filled('id_users_instructor')) {
                $instructorFiltro = User::with('person')->find($request->id_users_instructor)?->full_name
                    ?? 'Instructor seleccionado';
            }
            $fichaFiltro = $request->filled('ficha_id')
                ? (Course::find($request->ficha_id)?->code ?? 'Ficha seleccionada')
                : 'Todas';
            $trimestres = [
                1 => 'T1 (Ene - Mar)',
                2 => 'T2 (Abr - Jun)',
                3 => 'T3 (Jul - Sep)',
                4 => 'T4 (Oct - Dic)',
            ];
            $filtrosReporte = [
                'Categoría' => $categoriaFiltro,
                'Instructor' => $instructorFiltro,
                'Ficha' => $fichaFiltro,
                'Estado' => $request->input('estado') ?: 'Todos',
                'Trimestre' => $request->filled('trimestre')
                    ? $trimestres[(int) $request->trimestre]
                    : 'Todo el año',
                'Desde' => $request->filled('fecha_desde')
                    ? Carbon::parse($request->fecha_desde)->format('d/m/Y')
                    : 'Sin límite',
                'Hasta' => $request->filled('fecha_hasta')
                    ? Carbon::parse($request->fecha_hasta)->format('d/m/Y')
                    : 'Sin límite',
            ];

            return app(AsesoriaExcelExport::class)->descargar(
                $filasExcel,
                'reporte_asesorias_' . now()->format('Ymd_His') . '.xlsx',
                $filtrosReporte
            );
        }

        if ($request->get('formato') === 'csv') { // 1. ExportaciÃ³n a CSV compatible con Excel | get recupera formato de la peticiÃ³n para seleccionar la representaciÃ³n de salida.
            $filename = 'reporte_asesorias_' . date('Ymd_His') . '.csv'; // Genera un nombre Ãºnico con fecha y hora para el archivo descargable.

            $headers = [ // Estos encabezados indican al navegador el tipo, nombre y polÃ­tica de cachÃ© del archivo.
                'Content-Type'        => 'text/csv; charset=UTF-8',
                'Content-Disposition' => "attachment; filename=\"{$filename}\"",
                'Pragma'              => 'no-cache',
                'Cache-Control'       => 'must-revalidate, post-check=0, pre-check=0',
                'Expires'             => '0',
            ];

            $callback = function () use ($asesorias, $fichasPorUsuario) { // La respuesta ejecuta este callback al transmitir el archivo en lugar de guardarlo en el servidor.
                $file = fopen('php://output', 'w'); // fopen abre el flujo de salida HTTP en modo escritura.
                fputs($file, "\xEF\xBB\xBF"); // BOM UTF-8 para visualizaciÃ³n correcta de caracteres especiales en Excel | fputs escribe la marca de codificaciÃ³n al inicio del CSV.

                fputcsv($file, [ // Encabezados con separador punto y coma (estÃ¡ndar Excel en espaÃ±ol) | fputcsv escribe una fila escapando separadores y comillas segÃºn el formato CSV.
                    'ID Asesoria',
                    'Aprendiz',
                    'Documento Aprendiz',
                    'Correo Aprendiz',
                    'Ficha',
                    'Categoria Tematica',
                    'Instructor',
                    'Fecha',
                    'Hora Inicio',
                    'Hora Fin',
                    'Estado',
                    'Motivo',
                    'Fecha Solicitud',
                    'Fecha Realizacion',
                    'Descripcion Evidencia',
                    'Cancelado Por',
                    'Motivo Cancelacion',
                ], ';');

                foreach ($asesorias as $a) { /* Recorre uno por uno los elementos de esta lista. */ // foreach recorre cada asesorÃ­a y escribe una fila con sus datos y valores relacionados.
                    fputcsv($file, [
                        $a->id_asesoria,
                        $a->aprendiz ? $a->aprendiz->full_name : 'No registrado',
                        $a->aprendiz && $a->aprendiz->person ? $a->aprendiz->person->document_number : '',
                        $a->aprendiz ? $a->aprendiz->email : '',
                        $fichasPorUsuario->get($a->id_usuario_aprendiz, 'Sin ficha'),
                        $a->categoria ? $a->categoria->nombre : 'Sin categoria',
                        $a->instructor ? $a->instructor->full_name : 'Sin asignar',
                        $a->fecha ? $a->fecha->format('d/m/Y') : '',
                        str_replace(['am', 'pm'], ['a. m.', 'p. m.'], Carbon::parse($a->hora_inicio)->format('g:i a')),
                        str_replace(['am', 'pm'], ['a. m.', 'p. m.'], Carbon::parse($a->hora_fin)->format('g:i a')),
                        $a->estado,
                        $a->motivo,
                        $a->fecha_solicitud ? str_replace(['am', 'pm'], ['a. m.', 'p. m.'], $a->fecha_solicitud->format('d/m/Y g:i a')) : '',
                        $a->fecha_realizacion ? str_replace(['am', 'pm'], ['a. m.', 'p. m.'], $a->fecha_realizacion->format('d/m/Y g:i a')) : '',
                        $a->evidencia_descripcion ?? '',
                        $a->usuarioCancelador ? $a->usuarioCancelador->full_name : '',
                        $a->motivo_cancelacion ?? '',
                    ], ';');
                }

                fclose($file); // Cierra el flujo al terminar de escribir todas las filas.
            };

            return /* Devuelve una respuesta HTTP con su contenido y estado. */ response()->stream($callback, 200, $headers); // stream envÃ­a el contenido generado por el callback con cÃ³digo HTTP y encabezados de descarga.
        }

        if ($request->get('formato') === 'pdf' || $request->get('formato') === 'print') { // 2. Vista de impresiÃ³n limpia / PDF con window.print() | get lee el formato y la condiciÃ³n acepta tanto la exportaciÃ³n PDF imprimible como la vista print.
            $filasHtml = ''; // Acumula el HTML que se insertarÃ¡ como cuerpo de la tabla.
            foreach ($asesorias as $a) { /* Recorre uno por uno los elementos de esta lista. */ // El foreach crea una fila por asesorÃ­a; e escapa texto dinÃ¡mico para evitar que se interprete como HTML.
                $aprendizNom = e($a->aprendiz ? $a->aprendiz->full_name : 'No registrado');
                $fichaNom = e($fichasPorUsuario->get($a->id_usuario_aprendiz, 'Sin ficha'));
                $catNom = e($a->categoria ? $a->categoria->nombre : 'Sin categorÃ­a');
                $instNom = e($a->instructor ? $a->instructor->full_name : 'Sin asignar');
                $fechaStr = $a->fecha ? $a->fecha->format('d/m/Y') : '-';
                $realizacionStr = $a->fecha_realizacion ? $a->fecha_realizacion->format('d/m/Y g:i a') : '-';
                $evidenciaStr = e($a->evidencia_descripcion ?: 'Sin evidencia adjunta');
                $horasStr = str_replace(['am', 'pm'], ['a. m.', 'p. m.'], Carbon::parse($a->hora_inicio)->format('g:i a')) . ' - ' . str_replace(['am', 'pm'], ['a. m.', 'p. m.'], Carbon::parse($a->hora_fin)->format('g:i a'));
                $motivoStr = e($a->motivo);

                $filasHtml .= "<tr> // Concatena la fila ya preparada a la cadena de salida.
                    <td style='border:1px solid #cbd5e1; padding:6px; font-weight:bold;'>#{$a->id_asesoria}</td>
                    <td style='border:1px solid #cbd5e1; padding:6px;'>{$aprendizNom}</td>
                    <td style='border:1px solid #cbd5e1; padding:6px;'>{$fichaNom}</td>
                    <td style='border:1px solid #cbd5e1; padding:6px;'>{$catNom}</td>
                    <td style='border:1px solid #cbd5e1; padding:6px;'>{$instNom}</td>
                    <td style='border:1px solid #cbd5e1; padding:6px; white-space:nowrap;'>{$fechaStr} ({$horasStr})</td>
                    <td style='border:1px solid #cbd5e1; padding:6px; text-align:center;'><strong>{$a->estado}</strong></td>
                    <td style='border:1px solid #cbd5e1; padding:6px;'>{$motivoStr}</td>
                    <td style='border:1px solid #cbd5e1; padding:6px;'>{$realizacionStr}</td>
                    <td style='border:1px solid #cbd5e1; padding:6px;'>{$evidenciaStr}</td>
                </tr>";
            }

            $html = "<!DOCTYPE html>
            <html lang='es'>
            <head>
                <meta charset='UTF-8'>
                <title>Reporte de AsesorÃ­as - ECP</title>
                <style>
                    body { font-family: Arial, sans-serif; margin: 20px; color: #001A29; font-size: 12px; }
                    .header { display: flex; justify-content: space-between; align-items: center; border-bottom: 2px solid #39A900; padding-bottom: 10px; margin-bottom: 15px; }
                    h2 { color: #001A29; margin: 0; font-size: 18px; }
                    table { width: 100%; border-collapse: collapse; margin-top: 10px; }
                    th { background-color: #001A29; color: #ffffff; border: 1px solid #cbd5e1; padding: 8px; text-align: left; }
                    @media print { .no-print { display: none; } body { margin: 0; } }
                </style>
            </head>
            <body onload='window.print()'>
                <div class='no-print' style='margin-bottom: 15px;'>
                    <button onclick='window.print()' style='background:#39A900; color:white; border:none; padding:8px 16px; border-radius:6px; cursor:pointer; font-weight:bold;'>Imprimir / Guardar como PDF</button>
                    <button onclick='window.close()' style='background:#64748b; color:white; border:none; padding:8px 16px; border-radius:6px; cursor:pointer; margin-left:8px;'>Cerrar</button>
                </div>
                <div class='header'>
                    <div>
                        <h2>Escuela Cultura de Paz - Reporte de AsesorÃ­as</h2>
                        <small>Generado el: " . str_replace(['am', 'pm'], ['a. m.', 'p. m.'], Carbon::now()->format('d/m/Y g:i a')) . " | Total asesorÃ­as listadas: " . $asesorias->count() . "</small>
                    </div>
                    <div style='color: #39A900; font-weight: bold; font-size: 16px;'>Control ECP</div>
                </div>
                <table>
                    <thead>
                        <tr>
                            <th>#</th>
                            <th>Aprendiz</th>
                            <th>Ficha</th>
                            <th>CategorÃ­a</th>
                            <th>Instructor</th>
                            <th>Fecha y Horario</th>
                            <th>Estado</th>
                            <th>Motivo</th>
                            <th>Fecha de realización</th>
                            <th>Evidencia</th>
                        </tr>
                    </thead>
                    <tbody>
                        {$filasHtml}
                    </tbody>
                </table>
            </body>
            </html>";

            return /* Devuelve una respuesta HTTP con su contenido y estado. */ response($html); // Devuelve el documento generado como respuesta HTTP para que el navegador lo imprima o guarde como PDF.
        }

        return /* Envï¿½a al usuario a la ruta indicada despuï¿½s de terminar la acciï¿½n. */ redirect()->route('controlecp.administrador.asesorias.index'); // Si no se solicita exportaciÃ³n, vuelve al listado principal de asesorÃ­as.
    }
}
