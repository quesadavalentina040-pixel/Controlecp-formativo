<?php

namespace Modules\ControlECP\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\ControlECP\Services\CertificacionFichaService;
use Modules\SICA\Entities\Apprentice;
use Modules\SICA\Entities\Course;

class AprendizCertificadoController extends Controller
{
    public function index()
    {
        abort_unless(Auth::user()?->hasRole('controlecp.apprentice'), 403);
        abort_unless(Auth::user()->person_id, 404, 'No se encontró la ficha del aprendiz.');

        $courseIds = Apprentice::where('person_id', Auth::user()->person_id)
            ->pluck('course_id')
            ->unique()
            ->values();
        $courses = Course::with('program')
            ->whereIn('id', $courseIds)
            ->orderByDesc('id')
            ->get();
        $moments = DB::table('momentos')
            ->whereNull('deleted_at')
            ->orderBy('orden')
            ->orderBy('id_momentos')
            ->get(['id_momentos', 'nombre', 'orden', 'color']);
        $certifications = DB::table('certificaciones')
            ->whereIn('id_courses', $courses->modelKeys())
            ->whereIn('id_momentos', $moments->pluck('id_momentos'))
            ->where('estado', 'Certificada')
            ->get(['id_courses', 'id_momentos', 'fecha_certificacion'])
            ->groupBy(fn ($certification) => $certification->id_courses . '-' . $certification->id_momentos);
        $activities = DB::table('actividades')
            ->whereIn('id_momentos', $moments->pluck('id_momentos'))
            ->where('estado', '!=', 'Inactivo')
            ->orderBy('numero')
            ->get(['id_actividades', 'id_momentos'])
            ->groupBy('id_momentos');
        $activityIds = $activities->flatten(1)->pluck('id_actividades')->unique();
        $finishedActivities = $activityIds->isEmpty()
            ? collect()
            : DB::table('cronograma')
                ->whereIn('id_ficha', $courses->modelKeys())
                ->whereIn('id_actividades', $activityIds)
                ->where('estado', 'Finalizada')
                ->distinct()
                ->get(['id_ficha', 'id_actividades'])
                ->mapWithKeys(fn ($row) => [$row->id_ficha . '-' . $row->id_actividades => true]);

        $records = $courses->map(function (Course $course) use ($moments, $certifications, $activities, $finishedActivities) {
            $courseMoments = $moments->map(function ($moment) use ($course, $certifications, $activities, $finishedActivities) {
                $certified = $certifications->get($course->id . '-' . $moment->id_momentos, collect())->isNotEmpty();
                $momentActivityIds = $activities->get($moment->id_momentos, collect())->pluck('id_actividades');
                $completedActivities = $momentActivityIds->filter(
                    fn ($activityId) => $finishedActivities->has($course->id . '-' . $activityId)
                )->count();
                $totalActivities = $momentActivityIds->count();

                return [
                    'id' => $moment->id_momentos,
                    'nombre' => $moment->nombre,
                    'orden' => $moment->orden,
                    'color' => $moment->color ?: '#39A900',
                    'certificada' => $certified,
                    'fecha' => $certifications->get($course->id . '-' . $moment->id_momentos, collect())
                        ->first()?->fecha_certificacion,
                    'actividades_completadas' => $completedActivities,
                    'actividades_total' => $totalActivities,
                    'porcentaje' => $totalActivities > 0
                        ? intdiv($completedActivities * 100, $totalActivities)
                        : 0,
                ];
            });
            $completedCount = $courseMoments->where('certificada', true)->count();

            return [
                'course' => $course,
                'momentos' => $courseMoments,
                'completados' => $completedCount,
                'total' => $courseMoments->count(),
                'completo' => $courseMoments->count() >= 3 && $completedCount === $courseMoments->count(),
            ];
        });

        return view('controlecp::aprendiz.certificado', compact('records'));
    }

    public function descargar(int $fichaId, CertificacionFichaService $certificacionService)
    {
        abort_unless(Auth::user()?->hasRole('controlecp.apprentice'), 403);
        abort_unless(Auth::user()->person_id, 404, 'No se encontró la ficha del aprendiz.');
        abort_unless(
            Apprentice::where('person_id', Auth::user()->person_id)
                ->where('course_id', $fichaId)
                ->exists(),
            404
        );

        $course = Course::with('program')->findOrFail($fichaId);

        return $certificacionService->descargarConstancia($course);
    }

    public function descargarMomento(
        int $fichaId,
        int $momentoId,
        CertificacionFichaService $certificacionService
    ) {
        abort_unless(Auth::user()?->hasRole('controlecp.apprentice'), 403);
        abort_unless(Auth::user()->person_id, 404, 'No se encontró la ficha del aprendiz.');
        abort_unless(
            Apprentice::where('person_id', Auth::user()->person_id)
                ->where('course_id', $fichaId)
                ->exists(),
            404
        );

        $course = Course::with('program')->findOrFail($fichaId);

        return $certificacionService->descargarConstanciaMomento($course, $momentoId);
    }
}
