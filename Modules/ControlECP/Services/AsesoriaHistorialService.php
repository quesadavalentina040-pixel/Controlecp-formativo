<?php

namespace Modules\ControlECP\Services;

use App\Models\User;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Modules\SICA\Entities\Apprentice;
use Modules\SICA\Entities\Course;

class AsesoriaHistorialService
{
    private const ESTADOS = ['Solicitada', 'Programada', 'Rechazada', 'Realizada', 'Cancelada'];

    public function buscar(Builder $consultaBase, array $filtros, bool $incluirTodos = false): array
    {
        $consulta = clone $consultaBase;

        if (!empty($filtros['categoria_id'])) {
            $consulta->where('id_categoria_asesoria', $filtros['categoria_id']);
        }

        if (!empty($filtros['estado'])) {
            $consulta->where('estado', $filtros['estado']);
        }

        if (!empty($filtros['ficha_id'])) {
            $usuariosDeFicha = User::query()
                ->select('id')
                ->whereIn('person_id', Apprentice::query()
                    ->select('person_id')
                    ->where('course_id', $filtros['ficha_id']));
            $consulta->whereIn('id_usuario_aprendiz', $usuariosDeFicha);
        }

        if (!empty($filtros['ficha'])) {
            $codigoFicha = trim($filtros['ficha']);
            $usuariosDeFichasCoincidentes = User::query()
                ->select('id')
                ->whereIn('person_id', Apprentice::query()
                    ->select('person_id')
                    ->whereIn('course_id', Course::query()
                        ->select('id')
                        ->where('code', 'like', '%' . $codigoFicha . '%')));
            $consulta->whereIn('id_usuario_aprendiz', $usuariosDeFichasCoincidentes);
        }

        if (!empty($filtros['periodo'])) {
            $fecha = Carbon::parse($filtros['fecha'] ?? today()->toDateString());
            if ($filtros['periodo'] === 'dia') {
                $consulta->whereDate('fecha', $fecha->toDateString());
            } elseif ($filtros['periodo'] === 'semana') {
                $consulta->whereBetween('fecha', [
                    $fecha->copy()->startOfWeek(Carbon::MONDAY)->toDateString(),
                    $fecha->copy()->endOfWeek(Carbon::SUNDAY)->toDateString(),
                ]);
            } elseif ($filtros['periodo'] === 'mes') {
                $consulta->whereBetween('fecha', [
                    $fecha->copy()->startOfMonth()->toDateString(),
                    $fecha->copy()->endOfMonth()->toDateString(),
                ]);
            }
        }

        $datosResumen = (clone $consulta)->get(['fecha', 'id_usuario_aprendiz']);
        $usuariosResumen = collect();
        $cursosPorPersona = collect();

        if (($filtros['agrupar_por'] ?? 'mes') === 'ficha' && $datosResumen->isNotEmpty()) {
            $usuariosResumen = User::query()
                ->whereIn('id', $datosResumen->pluck('id_usuario_aprendiz')->unique())
                ->get(['id', 'person_id'])
                ->keyBy('id');
            $cursosPorPersona = Apprentice::with('course')
                ->whereIn('person_id', $usuariosResumen->pluck('person_id')->filter()->unique())
                ->get()
                ->keyBy('person_id');
        }

        $grupos = $datosResumen->groupBy(function ($fila) use ($filtros, $cursosPorPersona, $usuariosResumen) {
            if (($filtros['agrupar_por'] ?? 'mes') === 'ficha') {
                $personId = $usuariosResumen->get($fila->id_usuario_aprendiz)?->person_id;
                $curso = $personId ? $cursosPorPersona->get($personId)?->course : null;
                return $curso ? 'ficha:' . $curso->id : 'ficha:sin-ficha';
            }

            $fecha = Carbon::parse($fila->fecha);
            return match ($filtros['agrupar_por'] ?? 'mes') {
                'dia' => 'dia:' . $fecha->toDateString(),
                'semana' => 'semana:' . $fecha->copy()->startOfWeek(Carbon::MONDAY)->toDateString(),
                default => 'mes:' . $fecha->format('Y-m'),
            };
        });

        $total = $datosResumen->count();
        $estadisticas = $grupos->map(function ($filas, $clave) use ($total, $cursosPorPersona) {
            if (str_starts_with($clave, 'ficha:')) {
                if ($clave === 'ficha:sin-ficha') {
                    $etiqueta = 'Sin ficha';
                } else {
                    $cursoId = (int) substr($clave, strlen('ficha:'));
                    $etiqueta = $cursosPorPersona->first(
                        fn ($aprendiz) => (int) $aprendiz->course_id === $cursoId
                    )?->course?->code ?? 'Ficha sin código';
                }
            } else {
                [$tipo, $valor] = explode(':', $clave, 2);
                $fecha = Carbon::parse($valor);
                $etiqueta = match ($tipo) {
                    'dia' => $fecha->format('d/m/Y'),
                    'semana' => 'Semana del ' . $fecha->format('d/m') . ' al ' . $fecha->copy()->endOfWeek(Carbon::SUNDAY)->format('d/m/Y'),
                    default => $this->nombreMes((int) $fecha->format('n')) . ' ' . $fecha->format('Y'),
                };
            }

            $cantidad = $filas->count();

            return [
                'etiqueta' => $etiqueta,
                'total' => $cantidad,
                'porcentaje' => $total > 0 ? round(($cantidad / $total) * 100, 1) : 0,
            ];
        })->sortBy('etiqueta')->values();

        $consultaAsesorias = (clone $consulta)
            ->with(['categoria', 'aprendiz.person', 'instructor.person', 'historialEstados.usuario.person'])
            ->orderByDesc('fecha')
            ->orderByDesc('hora_inicio');
        if ($incluirTodos) {
            $coleccionAsesorias = $consultaAsesorias->get();
            $asesorias = new LengthAwarePaginator(
                $coleccionAsesorias,
                $coleccionAsesorias->count(),
                max($coleccionAsesorias->count(), 1),
                1
            );
        } else {
            $asesorias = $consultaAsesorias->paginate(10)->withQueryString();
        }
        $personasPagina = $asesorias->getCollection()->pluck('aprendiz.person_id')->filter()->unique();
        $aprendicesPagina = Apprentice::with('course')
            ->whereIn('person_id', $personasPagina)
            ->get()
            ->keyBy('person_id');
        $fichasPorUsuario = $asesorias->getCollection()->mapWithKeys(function ($asesoria) use ($aprendicesPagina) {
            $curso = $asesoria->aprendiz
                ? $aprendicesPagina->get($asesoria->aprendiz->person_id)?->course
                : null;

            return [$asesoria->id_usuario_aprendiz => $curso?->code ?? 'Sin ficha'];
        });

        return [
            'asesorias' => $asesorias,
            'categorias' => \Modules\ControlECP\Entities\CategoriaAsesoria::orderBy('nombre')->get(),
            'fichas' => \Modules\SICA\Entities\Course::orderBy('code')->get(['id', 'code']),
            'fichasPorUsuario' => $fichasPorUsuario,
            'estadisticas' => $estadisticas,
            'totalFiltrado' => $total,
            'agrupacion' => $filtros['agrupar_por'] ?? 'mes',
            'estados' => self::ESTADOS,
        ];
    }

    public function prepararDatosModal(array $datos, string $evidenciaRouteName, string $repositorioRouteName): array
    {
        return [
            'categorias' => $datos['categorias']
                ->map(fn ($categoria) => [
                    'id' => $categoria->id_categoria_asesoria,
                    'nombre' => $categoria->nombre,
                ])->values(),
            'fichas' => $datos['fichas']
                ->map(fn ($ficha) => [
                    'id' => $ficha->id,
                    'codigo' => $ficha->code,
                ])->values(),
            'estados' => $datos['estados'],
            'filtros' => $datos['filtros'],
            'agrupacion' => $datos['agrupacion'],
            'estadisticas' => $datos['estadisticas'],
            'totalFiltrado' => $datos['totalFiltrado'],
            'asesorias' => $datos['asesorias']->getCollection()
                ->map(function ($asesoria) use ($datos, $evidenciaRouteName) {
                    return [
                        'fecha' => $asesoria->fecha?->format('d/m/Y') ?? '—',
                        'horaInicio' => $this->formatearHora($asesoria->hora_inicio),
                        'horaFin' => $this->formatearHora($asesoria->hora_fin),
                        'aprendiz' => $asesoria->aprendiz?->person?->full_name ?? $asesoria->aprendiz?->nickname ?? 'No registrado',
                        'ficha' => $datos['fichasPorUsuario']->get($asesoria->id_usuario_aprendiz, 'Sin ficha'),
                        'categoria' => $asesoria->categoria?->nombre ?? 'Sin categoría',
                        'instructor' => $asesoria->instructor?->person?->full_name ?? $asesoria->instructor?->nickname ?? 'Sin asignar',
                        'estado' => $asesoria->estado,
                        'evidencia' => $asesoria->evidencia_ruta ? [
                            'url' => route($evidenciaRouteName, $asesoria->id_asesoria),
                            'repositoryUrl' => route($repositorioRouteName, [
                                'categoria' => 'Asesorías',
                                'asesoria_id' => $asesoria->id_asesoria,
                            ]),
                            'descripcion' => $asesoria->evidencia_descripcion,
                            'fecha' => $asesoria->fecha_realizacion?->format('d/m/Y g:i a'),
                        ] : null,
                        'historial' => $asesoria->historialEstados->map(fn ($evento) => [
                            'anterior' => $evento->estado_anterior,
                            'nuevo' => $evento->estado_nuevo,
                            'fecha' => $evento->fecha?->format('d/m/Y g:i a'),
                            'motivo' => $evento->motivoParaMostrar(),
                            'usuario' => $evento->usuario?->full_name ?? 'Sistema',
                        ])->values(),
                    ];
                })->values(),
            'paginacion' => [
                'pagina' => $datos['asesorias']->currentPage(),
                'ultimaPagina' => $datos['asesorias']->lastPage(),
                'total' => $datos['asesorias']->total(),
            ],
        ];
    }

    private function nombreMes(int $numero): string
    {
        return [
            1 => 'Enero', 2 => 'Febrero', 3 => 'Marzo',
            4 => 'Abril', 5 => 'Mayo', 6 => 'Junio',
            7 => 'Julio', 8 => 'Agosto', 9 => 'Septiembre',
            10 => 'Octubre', 11 => 'Noviembre', 12 => 'Diciembre',
        ][$numero];
    }

    private function formatearHora(?string $hora): string
    {
        if (!$hora) {
            return '';
        }

        return str_replace(['am', 'pm'], ['a. m.', 'p. m.'], Carbon::parse($hora)->format('g:i a'));
    }
}
