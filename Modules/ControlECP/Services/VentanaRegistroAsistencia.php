<?php

namespace Modules\ControlECP\Services;

use Carbon\Carbon;
use Carbon\CarbonInterface;

class VentanaRegistroAsistencia
{
    public static function estaAbierta(?CarbonInterface $fechaActividad, ?CarbonInterface $hoy = null): bool
    {
        if (!$fechaActividad) {
            return false;
        }

        $fechaActividad = $fechaActividad->copy()->startOfDay();
        $hoy = ($hoy ?? Carbon::today())->copy()->startOfDay();

        return $hoy->greaterThanOrEqualTo($fechaActividad)
            && $hoy->lessThanOrEqualTo($fechaActividad->copy()->addDays(7));
    }
}
