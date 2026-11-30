<?php

namespace Tests\Unit;

use Carbon\Carbon;
use Modules\ControlECP\Services\VentanaRegistroAsistencia;
use PHPUnit\Framework\TestCase;

class VentanaRegistroAsistenciaTest extends TestCase
{
    public function test_registration_is_allowed_on_activity_day_and_through_the_seventh_day(): void
    {
        $fechaActividad = Carbon::parse('2026-11-29 21:30');

        $this->assertTrue(VentanaRegistroAsistencia::estaAbierta($fechaActividad, Carbon::parse('2026-11-29 00:01')));
        $this->assertTrue(VentanaRegistroAsistencia::estaAbierta($fechaActividad, Carbon::parse('2026-12-06 23:59')));
    }

    public function test_registration_is_not_allowed_before_the_activity_or_after_the_seventh_day(): void
    {
        $fechaActividad = Carbon::parse('2026-11-29');

        $this->assertFalse(VentanaRegistroAsistencia::estaAbierta($fechaActividad, Carbon::parse('2026-11-28')));
        $this->assertFalse(VentanaRegistroAsistencia::estaAbierta($fechaActividad, Carbon::parse('2026-12-07')));
    }
}
