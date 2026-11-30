<?php

namespace Modules\ControlECP\Services;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\SICA\Entities\Course;

class CertificacionFichaService
{
    public function validarMomentoNoCertificado(int $courseId, int $momentoId): void
    {
        $momento = DB::table('momentos')
            ->whereNull('deleted_at')
            ->where('id_momentos', $momentoId)
            ->first(['id_momentos', 'orden']);

        if (!$momento) {
            abort(404);
        }

        $actividadesIds = DB::table('actividades')
            ->where('id_momentos', $momentoId)
            ->where('estado', '!=', 'Inactivo')
            ->orderBy('id_actividades')
            ->pluck('id_actividades')
            ->map(fn ($id) => (int) $id)
            ->sort()
            ->values()
            ->all();

        $certificaciones = DB::table('certificaciones')
            ->where('id_courses', $courseId)
            ->where('id_momentos', $momentoId)
            ->get();

        foreach ($certificaciones as $certificacion) {
            $snapshot = is_null($certificacion->actividades_ids)
                ? $actividadesIds
                : collect(json_decode((string) $certificacion->actividades_ids, true) ?: [])
                    ->map(fn ($id) => (int) $id)
                    ->sort()
                    ->values()
                    ->all();

            if ($snapshot === $actividadesIds) {
            throw ValidationException::withMessages([
                'certificacion' => 'Este momento ya fue certificado para la ficha.',
            ]);
            }
        }

        DB::table('certificaciones')
            ->where('id_courses', $courseId)
            ->where('id_momentos', $momentoId)
            ->delete();
    }

    public function descargarConstancia(Course $curso)
    {
        $momentos = DB::table('momentos')
            ->whereNull('deleted_at')
            ->orderBy('orden')
            ->orderBy('id_momentos')
            ->get(['id_momentos', 'nombre', 'orden']);
        $certificaciones = DB::table('certificaciones as c')
            ->join('users as u', 'u.id', '=', 'c.id_users_responsable')
            ->where('c.id_courses', $curso->id)
            ->whereIn('c.id_momentos', $momentos->pluck('id_momentos'))
            ->orderBy('c.fecha_certificacion')
            ->get([
                'c.id_momentos',
                'c.responsable_tipo',
                'c.fecha_certificacion',
                'c.actividades_ids',
                'u.nickname',
            ])
            ->groupBy('id_momentos');

        $momentoInvalido = $momentos->contains(function ($momento) use ($curso, $certificaciones) {
            $certificacionesMomento = $certificaciones->get($momento->id_momentos, collect());
            if ($certificacionesMomento->isEmpty()) {
                return true;
            }

            $actividadesIds = DB::table('actividades')
                ->where('id_momentos', $momento->id_momentos)
                ->where('estado', '!=', 'Inactivo')
                ->orderBy('id_actividades')
                ->pluck('id_actividades')
                ->map(fn ($id) => (int) $id)
                ->sort()
                ->values()
                ->all();
            $snapshotCoincide = $certificacionesMomento->contains(function ($certificacion) use ($actividadesIds) {
                $snapshot = is_null($certificacion->actividades_ids ?? null)
                    ? null
                    : collect(json_decode((string) $certificacion->actividades_ids, true) ?: [])
                        ->map(fn ($id) => (int) $id)
                        ->sort()
                        ->values()
                        ->all();
                return $snapshot === $actividadesIds;
            });
            $finalizadasIds = DB::table('cronograma')
                ->where('id_ficha', $curso->id)
                ->where('estado', 'Finalizada')
                ->whereIn('id_actividades', $actividadesIds)
                ->distinct()
                ->pluck('id_actividades')
                ->map(fn ($id) => (int) $id)
                ->sort()
                ->values()
                ->all();

            return !$snapshotCoincide || $actividadesIds !== $finalizadasIds;
        });

        if ($momentos->count() < 3 || $momentoInvalido) {
            throw ValidationException::withMessages([
                'certificacion' => 'La constancia estará disponible cuando existan y se certifiquen al menos los tres momentos de la ficha.',
            ]);
        }

        $momentos = $momentos->map(function ($momento) use ($certificaciones) {
            $momento->certificaciones = $certificaciones->get($momento->id_momentos, collect());

            return $momento;
        });

        return Pdf::loadView('controlecp::aprendiz.certificado_ficha_pdf', compact('curso', 'momentos'))
            ->setPaper('a4', 'portrait')
            ->download('constancia-ficha-' . $curso->code . '.pdf');
    }

    public function descargarConstanciaMomento(Course $curso, int $momentoId)
    {
        $momento = DB::table('momentos')
            ->whereNull('deleted_at')
            ->where('id_momentos', $momentoId)
            ->first(['id_momentos', 'nombre', 'orden']);
        abort_unless($momento, 404);

        $certificaciones = DB::table('certificaciones as c')
            ->leftJoin('users as u', 'u.id', '=', 'c.id_users_responsable')
            ->where('c.id_courses', $curso->id)
            ->where('c.id_momentos', $momentoId)
            ->where('c.estado', 'Certificada')
            ->orderBy('c.fecha_certificacion')
            ->get(['c.responsable_tipo', 'c.fecha_certificacion', 'u.nickname']);
        if ($certificaciones->isEmpty()) {
            throw ValidationException::withMessages([
                'certificacion' => 'El comprobante estará disponible cuando el momento esté certificado.',
            ]);
        }

        $actividadesIds = DB::table('actividades')
            ->where('id_momentos', $momentoId)
            ->where('estado', '!=', 'Inactivo')
            ->orderBy('id_actividades')
            ->pluck('id_actividades')
            ->map(fn ($id) => (int) $id)
            ->sort()
            ->values()
            ->all();
        $snapshotsCoinciden = $certificaciones->contains(function ($certificacion) use ($actividadesIds) {
            $snapshot = is_null($certificacion->actividades_ids ?? null)
                ? null
                : collect(json_decode((string) $certificacion->actividades_ids, true) ?: [])
                    ->map(fn ($id) => (int) $id)
                    ->sort()
                    ->values()
                    ->all();
            return $snapshot !== null && $snapshot === $actividadesIds;
        });
        $finalizadasIds = DB::table('cronograma')
            ->where('id_ficha', $curso->id)
            ->where('estado', 'Finalizada')
            ->whereIn('id_actividades', $actividadesIds)
            ->distinct()
            ->pluck('id_actividades')
            ->map(fn ($id) => (int) $id)
            ->sort()
            ->values()
            ->all();
        if (!$snapshotsCoinciden || $actividadesIds !== $finalizadasIds) {
            throw ValidationException::withMessages([
                'certificacion' => 'El comprobante no estará disponible hasta que el momento vuelva a quedar completo y sea certificado.',
            ]);
        }

        $actividades = DB::table('actividades')
            ->where('id_momentos', $momentoId)
            ->where('estado', '!=', 'Inactivo')
            ->orderBy('numero')
            ->get(['numero', 'nombre', 'objetivo']);

        return Pdf::loadView('controlecp::aprendiz.certificado_momento_pdf', compact(
            'curso',
            'momento',
            'certificaciones',
            'actividades'
        ))
            ->setPaper('a4', 'portrait')
            ->download('constancia-ficha-' . $curso->code . '-momento-' . $momento->orden . '.pdf');
    }
}
