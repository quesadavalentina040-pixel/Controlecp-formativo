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

        if (DB::table('certificaciones')
            ->where('id_courses', $courseId)
            ->where('id_momentos', $momentoId)
            ->exists()) {
            throw ValidationException::withMessages([
                'certificacion' => 'Este momento ya fue certificado para la ficha.',
            ]);
        }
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
                'u.nickname',
            ])
            ->groupBy('id_momentos');

        if ($momentos->count() < 3 || $momentos->contains(
            fn ($momento) => $certificaciones->get($momento->id_momentos, collect())->isEmpty()
        )) {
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
