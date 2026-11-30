<?php

namespace Modules\ControlECP\Services;

use App\Models\User;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Modules\ControlECP\Entities\Notificacion;
use Modules\SICA\Entities\Apprentice;
use Modules\SICA\Entities\Course;

class CertificacionNotificacionService
{
    public function notificarSiSoloFaltaUnMomento(Course $curso, bool $exigirListoParaCertificar = false): void
    {
        $momentos = DB::table('momentos')
            ->whereNull('deleted_at')
            ->orderBy('orden')
            ->get(['id_momentos', 'nombre']);
        $certificadosIds = DB::table('certificaciones')
            ->where('id_courses', $curso->id)
            ->whereIn('id_momentos', $momentos->pluck('id_momentos'))
            ->pluck('id_momentos');
        $momentosPendientes = $momentos->reject(
            fn ($momento) => $certificadosIds->contains($momento->id_momentos)
        );

        if ($momentosPendientes->count() !== 1) {
            return;
        }

        $momentoPendiente = $momentosPendientes->first();
        if ($exigirListoParaCertificar) {
            $actividadIds = DB::table('actividades')
                ->where('id_momentos', $momentoPendiente->id_momentos)
                ->where('estado', '!=', 'Inactivo')
                ->pluck('id_actividades');
            $actividadesFinalizadas = DB::table('cronograma')
                ->where('id_ficha', $curso->id)
                ->where('estado', 'Finalizada')
                ->whereIn('id_actividades', $actividadIds)
                ->distinct()
                ->count('id_actividades');

            if ($actividadIds->isEmpty() || $actividadesFinalizadas < $actividadIds->count()) {
                return;
            }
        }

        $claveEvento = "certificacion-un-momento-{$curso->id}-{$momentoPendiente->id_momentos}";
        $administradores = User::query()
            ->whereHas('roles', fn ($query) => $query->where('slug', 'controlecp.admin'))
            ->get(['id']);

        foreach ($administradores as $administrador) {
            $yaNotificado = DB::table('notificaciones')
                ->where('id_usuario_receptor', $administrador->id)
                ->where('clave_evento', $claveEvento)
                ->exists();
            if ($yaNotificado) {
                continue;
            }

            Notificacion::crear(
                idReceptor: (int) $administrador->id,
                idCausante: Auth::id(),
                titulo: 'Ficha con un momento pendiente de certificar',
                mensaje: "A la ficha {$curso->code} solo le falta certificar el momento {$momentoPendiente->nombre}. Revisa el avance para completar el proceso.",
                referenciaTipo: 'certificacion_pendiente',
                referenciaId: (int) $curso->id,
                claveEvento: $claveEvento
            );
        }
    }

    public function notificarAprendicesSiMomentoCompleto(Course $curso, int $momentoId): void
    {
        Course::whereKey($curso->id)->lockForUpdate()->first();

        $momento = DB::table('momentos')
            ->whereNull('deleted_at')
            ->where('id_momentos', $momentoId)
            ->first(['id_momentos', 'nombre']);
        if (!$momento) {
            return;
        }

        $actividadIds = DB::table('actividades')
            ->where('id_momentos', $momentoId)
            ->where('estado', '!=', 'Inactivo')
            ->pluck('id_actividades');
        if ($actividadIds->isEmpty()) {
            return;
        }

        $actividadesFinalizadas = DB::table('cronograma')
            ->where('id_ficha', $curso->id)
            ->where('estado', 'Finalizada')
            ->whereIn('id_actividades', $actividadIds)
            ->distinct()
            ->count('id_actividades');
        if ($actividadesFinalizadas < $actividadIds->count()) {
            return;
        }

        $aprendices = User::query()
            ->whereIn('person_id', Apprentice::where('course_id', $curso->id)->select('person_id'))
            ->whereHas('roles', fn ($query) => $query->where('slug', 'controlecp.apprentice'))
            ->get(['id']);

        foreach ($aprendices as $aprendiz) {
            $claveEvento = "certificacion-actividades-100-{$curso->id}-{$momentoId}-{$aprendiz->id}";
            $yaNotificado = DB::table('notificaciones')
                ->where('id_usuario_receptor', $aprendiz->id)
                ->where('clave_evento', $claveEvento)
                ->exists();
            if ($yaNotificado) {
                continue;
            }

            Notificacion::crear(
                idReceptor: (int) $aprendiz->id,
                idCausante: Auth::id(),
                titulo: 'Actividades del momento completadas',
                mensaje: "Se completó el 100% de las actividades del momento {$momento->nombre} en tu ficha {$curso->code}. El momento está listo para certificación.",
                referenciaTipo: 'certificacion_pendiente',
                referenciaId: (int) $curso->id,
                claveEvento: $claveEvento
            );
        }
    }
}
