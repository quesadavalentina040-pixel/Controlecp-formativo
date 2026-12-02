<?php

namespace Modules\ControlECP\Http\Controllers;

use App\Models\User;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\ControlECP\Entities\Notificacion;
use Modules\ControlECP\Services\CertificacionFichaService;
use Modules\ControlECP\Services\CertificacionNotificacionService;
use Modules\SICA\Entities\Apprentice;
use Modules\SICA\Entities\Course;

class CertificacionController extends Controller
{
    public function index(Request $request)
    {
        $this->authorizeAdmin();

        $courseIdsForListing = $this->fichasConAsistenciaRegistrada()
            ->pluck('id_ficha')
            ->merge(DB::table('certificaciones')->distinct()->pluck('id_courses'))
            ->unique()
            ->values();
        $fichas = Course::query()
            ->whereIn('id', $courseIdsForListing)
            ->orderBy('code')
            ->get(['id', 'code']);
        $momentos = DB::table('momentos')
            ->whereNull('deleted_at')
            ->orderBy('orden')
            ->orderBy('id_momentos')
            ->get(['id_momentos', 'nombre', 'orden']);
        $responsables = User::query()
            ->whereIn('id', DB::table('certificaciones')->select('id_users_responsable')->distinct())
            ->with('person')
            ->orderBy('nickname')
            ->get();

        $cursos = Course::with('program')
            ->whereIn('id', $courseIdsForListing)
            ->when($request->filled('ficha_id'), fn ($query) => $query->whereKey($request->input('ficha_id')))
            ->when(!$request->filled('ficha_id') && $request->filled('ficha'), fn ($query) => $query->where('code', 'like', '%' . trim($request->input('ficha')) . '%'))
            ->orderBy('code')
            ->get();
        $courseIds = $cursos->modelKeys();
        $momentIds = $momentos->pluck('id_momentos');

        $actividadesPorMomento = DB::table('actividades')
            ->whereIn('id_momentos', $momentIds)
            ->where('estado', '!=', 'Inactivo')
            ->orderBy('numero')
            ->get(['id_actividades', 'id_momentos', 'numero', 'nombre'])
            ->groupBy('id_momentos');

        $actividadesFinalizadas = DB::table('cronograma as c')
            ->join('actividades as a', 'a.id_actividades', '=', 'c.id_actividades')
            ->whereIn('c.id_ficha', $courseIds)
            ->whereIn('a.id_momentos', $momentIds)
            ->where('c.estado', 'Finalizada')
            ->select('c.id_ficha', 'a.id_momentos', 'a.id_actividades', 'a.numero', 'a.nombre')
            ->distinct()
            ->get()
            ->groupBy(fn ($actividad) => $actividad->id_ficha . '-' . $actividad->id_momentos);

        $certificaciones = DB::table('certificaciones as c')
            ->whereIn('c.id_courses', $courseIds)
            ->whereIn('c.id_momentos', $momentIds)
            ->where('c.estado', 'Certificada')
            ->select('c.*')
            ->get();
        $usuariosResponsables = User::with('person')
            ->whereIn('id', $certificaciones->pluck('id_users_responsable')->unique())
            ->get()
            ->keyBy('id');
        $certificaciones->each(function ($certificacion) use ($usuariosResponsables) {
            $certificacion->responsable_nombre = $usuariosResponsables
                ->get($certificacion->id_users_responsable)?->registered_name;
        });
        $certificaciones = $certificaciones
            ->groupBy(fn ($certificacion) => $certificacion->id_courses . '-' . $certificacion->id_momentos);

        $filas = collect();
        foreach ($cursos as $curso) {
            foreach ($momentos as $momento) {
                $clave = $curso->id . '-' . $momento->id_momentos;
                $actividades = $actividadesPorMomento->get($momento->id_momentos, collect())->values();
                $finalizadas = $actividadesFinalizadas->get($clave, collect())->keyBy('id_actividades');
                $certificacionesMomento = $certificaciones->get($clave, collect());
                $pendientes = $actividades->reject(fn ($actividad) => $finalizadas->has($actividad->id_actividades))->values();
                $actividadesListas = $actividades->isNotEmpty() && $pendientes->isEmpty();
                $actividadesIdsActuales = $actividades->pluck('id_actividades')->map(fn ($id) => (int) $id)->sort()->values()->all();
                $certificacionesVigentes = $certificacionesMomento->filter(function ($certificacion) use ($actividadesIdsActuales) {
                    if (is_null($certificacion->actividades_ids)) {
                        return true;
                    }
                    $actividadesCertificadas = json_decode((string) $certificacion->actividades_ids, true);
                    if (!is_array($actividadesCertificadas)) {
                        return false;
                    }
                    $actividadesCertificadas = collect($actividadesCertificadas)->map(fn ($id) => (int) $id)->sort()->values()->all();
                    return $actividadesCertificadas === $actividadesIdsActuales;
                });
                $certificacionAdmin = $certificacionesVigentes->firstWhere('responsable_tipo', 'admin');
                $certificacionInstructor = $certificacionesVigentes->firstWhere('responsable_tipo', 'instructor');
                $certificacion = $certificacionAdmin ?? $certificacionInstructor;
                $momentoCertificado = $certificacionesVigentes->isNotEmpty();
                $puedeCertificar = !$momentoCertificado && $actividadesListas;
                $estado = !$actividadesListas
                    ? 'En progreso'
                    : ($certificacionAdmin
                        ? 'Certificada'
                        : ($certificacionInstructor ? 'Certificada por instructor' : 'Pendiente de certificar'));
                $responsableNombre = $certificacion?->responsable_nombre;

                $filas->push([
                    'course_id' => $curso->id,
                    'ficha' => $curso->code,
                    'programa' => $curso->program?->name ?: 'Sin programa',
                    'id_momentos' => $momento->id_momentos,
                    'momento' => $momento->nombre,
                    'momento_orden' => $momento->orden,
                    'actividades' => $actividades,
                    'finalizadas' => $finalizadas->values(),
                    'pendientes' => $pendientes,
                    'total' => $actividades->count(),
                    'completadas' => $finalizadas->count(),
                    'porcentaje' => $actividades->isEmpty() ? 0 : (int) round($finalizadas->count() * 100 / $actividades->count()),
                    'estado' => $estado,
                    'estado_admin' => !$actividadesListas
                        ? 'En progreso'
                        : ($momentoCertificado ? 'Certificada' : 'Pendiente de certificar'),
                    'puede_certificar' => $puedeCertificar,
                    'certificacion' => $certificacion,
                    'certificaciones' => $certificacionesVigentes,
                    'certificacion_admin' => $certificacionAdmin,
                    'certificacion_instructor' => $certificacionInstructor,
                    'responsable' => $responsableNombre,
                ]);
            }
        }

        $filas = $filas
            ->groupBy('course_id')
            ->map(function ($momentosFicha) use ($request) {
                $coincideConFiltros = $momentosFicha->contains(function ($fila) use ($request) {
                    if ($request->filled('id_momentos') && (int) $request->input('id_momentos') !== (int) $fila['id_momentos']) {
                        return false;
                    }
                    if (($request->filled('id_users_responsable') || $request->filled('fecha_desde') || $request->filled('fecha_hasta'))
                        && !$fila['certificaciones']->contains(function ($certificacion) use ($request) {
                            return (!$request->filled('id_users_responsable') || (int) $certificacion->id_users_responsable === (int) $request->input('id_users_responsable'))
                                && (!$request->filled('fecha_desde') || $certificacion->fecha_certificacion >= $request->input('fecha_desde') . ' 00:00:00')
                                && (!$request->filled('fecha_hasta') || $certificacion->fecha_certificacion <= $request->input('fecha_hasta') . ' 23:59:59');
                        })) {
                        return false;
                    }

                    return true;
                });
                if (!$coincideConFiltros) {
                    return null;
                }

                $momentosFicha = $momentosFicha->sortBy('momento_orden')->values();
                $certificados = $momentosFicha->where('estado_admin', 'Certificada')->values();
                $paraCertificar = $momentosFicha->where('estado_admin', 'Pendiente de certificar')->values();
                $certificacionesFicha = $certificados->count();
                $totalActividades = $momentosFicha->sum('total');
                $actividadesCompletadas = $momentosFicha->sum('completadas');
                $estado = $certificacionesFicha === $momentosFicha->count()
                    ? 'Certificada'
                    : ($paraCertificar->isNotEmpty() ? 'Pendiente de certificar' : 'En progreso');
                if ($request->filled('estado') && $request->input('estado') !== $estado) {
                    return null;
                }

                $responsables = $certificados
                    ->flatMap(fn ($fila) => $fila['certificaciones']->map(
                        fn ($certificacion) => ($certificacion->responsable_nombre ?: 'Nombre no disponible') . ' (' . ($certificacion->responsable_tipo === 'instructor' ? 'Instructor' : 'Administrador') . ')'
                    ))
                    ->filter()
                    ->unique()
                    ->values();

                return [
                    'course_id' => $momentosFicha[0]['course_id'],
                    'ficha' => $momentosFicha[0]['ficha'],
                    'programa' => $momentosFicha[0]['programa'],
                    'momentos' => $momentosFicha,
                    'momentos_para_certificar' => $paraCertificar,
                    'certificaciones_ficha' => $certificacionesFicha,
                    'certificado_completo' => $momentosFicha->count() >= 3
                        && $certificacionesFicha === $momentosFicha->count(),
                    'completadas' => $actividadesCompletadas,
                    'total' => $totalActividades,
                    'porcentaje' => $totalActividades === 0 ? 0 : (int) round($actividadesCompletadas * 100 / $totalActividades),
                    'estado' => $estado,
                    'responsable' => $responsables->isEmpty() ? null : $responsables->implode(', '),
                ];
            })
            ->filter()
            ->sortBy('ficha')
            ->values();
        $porPagina = $request->boolean('reporte') ? max($filas->count(), 1) : 10;
        $pagina = $request->boolean('reporte') ? 1 : LengthAwarePaginator::resolveCurrentPage();
        $filasPagina = $filas->slice(($pagina - 1) * $porPagina, $porPagina)->values();
        $stats = [
            'fichas' => $filas->count(),
            'para_certificar' => $filas->where('estado', 'Pendiente de certificar')->count(),
            'certificadas' => $filas->sum(fn ($fila) => $fila['momentos']->where('estado_admin', 'Certificada')->count()),
            'pendientes' => $filas->where('estado', 'En progreso')->count(),
            'uno' => $filas->where('certificaciones_ficha', 1)->count(),
            'dos' => $filas->where('certificaciones_ficha', 2)->count(),
            'tres' => $filas->where('certificaciones_ficha', '>=', 3)->count(),
        ];
        $registros = new LengthAwarePaginator(
            $filasPagina,
            $filas->count(),
            $porPagina,
            $pagina,
            ['path' => $request->url(), 'query' => $request->query()]
        );

        return view('controlecp::administrador.certificados', compact(
            'registros',
            'fichas',
            'momentos',
            'responsables',
            'stats'
        ));
    }

    public function certificar(int $fichaId, int $momentoId)
    {
        $this->authorizeAdmin();

        $curso = Course::with('program')->findOrFail($fichaId);
        if (!$this->fichasConAsistenciaRegistrada()->where('cronograma.id_ficha', $fichaId)->exists()) {
            throw ValidationException::withMessages([
                'certificacion' => 'No se puede certificar: la ficha aún no tiene asistencias registradas.',
            ]);
        }

        $momento = DB::table('momentos')
            ->whereNull('deleted_at')
            ->where('id_momentos', $momentoId)
            ->first();
        abort_unless($momento, 404);

        $actividades = DB::table('actividades')
            ->where('id_momentos', $momentoId)
            ->where('estado', '!=', 'Inactivo')
            ->orderBy('numero')
            ->get(['id_actividades', 'nombre']);
        $finalizadasIds = DB::table('cronograma')
            ->where('id_ficha', $fichaId)
            ->where('estado', 'Finalizada')
            ->whereIn('id_actividades', $actividades->pluck('id_actividades'))
            ->distinct()
            ->pluck('id_actividades');
        $pendientes = $actividades->reject(fn ($actividad) => $finalizadasIds->contains($actividad->id_actividades));

        if ($actividades->isEmpty() || $pendientes->isNotEmpty()) {
            throw ValidationException::withMessages([
                'certificacion' => 'No se puede certificar: faltan actividades por finalizar en el momento seleccionado.',
            ]);
        }

        $certificacion = DB::transaction(function () use ($curso, $momento, $actividades) {
            Course::whereKey($curso->id)->lockForUpdate()->firstOrFail();
            app(CertificacionFichaService::class)
                ->validarMomentoNoCertificado((int) $curso->id, (int) $momento->id_momentos);

            $id = DB::table('certificaciones')->insertGetId([
                'id_courses' => $curso->id,
                'id_momentos' => $momento->id_momentos,
                'id_users_responsable' => Auth::id(),
                'responsable_tipo' => 'admin',
                'fecha_certificacion' => now(),
                'estado' => 'Certificada',
                'actividades_ids' => json_encode($actividades->pluck('id_actividades')->map(fn ($id) => (int) $id)->sort()->values()->all()),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            $this->notificarCertificacion($curso, $momento, $id);
            app(CertificacionNotificacionService::class)->notificarSiSoloFaltaUnMomento($curso);

            return $id;
        });

        return redirect()->route('controlecp.administrador.certificados')
            ->with('success', "Momento {$momento->nombre} de la ficha {$curso->code} registrado como certificado. La emisión oficial debe realizarse en SOFIA Plus.");
    }

    public function descargarConstancia(int $fichaId)
    {
        $this->authorizeAdmin();

        $curso = Course::with('program')->findOrFail($fichaId);

        return app(CertificacionFichaService::class)->descargarConstancia($curso);
    }

    public function descargarConstanciaMomento(int $fichaId, int $momentoId)
    {
        $this->authorizeAdmin();
        $curso = Course::with('program')->findOrFail($fichaId);

        return app(CertificacionFichaService::class)->descargarConstanciaMomento($curso, $momentoId);
    }

    private function notificarCertificacion(Course $curso, object $momento, int $certificacionId): void
    {
        $aprendizPersonIds = Apprentice::where('course_id', $curso->id)->pluck('person_id');
        $actividadIds = DB::table('actividades')
            ->where('id_momentos', $momento->id_momentos)
            ->pluck('id_actividades');
        $instructorIds = DB::table('cronograma')
            ->where('id_ficha', $curso->id)
            ->whereIn('id_actividades', $actividadIds)
            ->distinct()
            ->pluck('id_instructor');
        $receptores = User::query()
            ->where(function ($query) use ($aprendizPersonIds, $instructorIds) {
                $query->where(function ($aprendices) use ($aprendizPersonIds) {
                    $aprendices->whereIn('person_id', $aprendizPersonIds)
                        ->whereHas('roles', fn ($roles) => $roles->where('slug', 'controlecp.apprentice'));
                })->orWhere(function ($instructores) use ($instructorIds) {
                    $instructores->whereIn('id', $instructorIds)
                        ->whereHas('roles', fn ($roles) => $roles->where('slug', 'controlecp.instructor'));
                });
            })
            ->where('id', '!=', Auth::id())
            ->get(['id']);

        foreach ($receptores as $receptor) {
            Notificacion::crear(
                idReceptor: (int) $receptor->id,
                idCausante: (int) Auth::id(),
                titulo: 'Momento de Cultura de Paz certificado',
                mensaje: "La ficha {$curso->code} completó y certificó el momento {$momento->nombre}. La emisión oficial se realiza en SOFIA Plus.",
                referenciaTipo: 'certificacion',
                referenciaId: $certificacionId,
                claveEvento: "certificacion-{$certificacionId}-usuario-{$receptor->id}"
            );
        }
    }

    private function authorizeAdmin(): void
    {
        abort_unless(Auth::user()?->hasRole('controlecp.admin'), 403);
    }

    private function fichasConAsistenciaRegistrada(): Builder
    {
        return DB::table('cronograma')
            ->join('asistencias_control', 'asistencias_control.id_cronograma', '=', 'cronograma.id_cronograma')
            ->where('asistencias_control.estado', 'Registrada')
            ->select('cronograma.id_ficha')
            ->distinct();
    }
}
