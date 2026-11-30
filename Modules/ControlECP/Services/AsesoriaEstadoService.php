<?php

namespace Modules\ControlECP\Services;

use Modules\ControlECP\Entities\Asesoria;
use Modules\ControlECP\Entities\AsesoriaEstadoHistorial;

class AsesoriaEstadoService
{
    public function registrar(
        Asesoria $asesoria,
        ?string $estadoAnterior,
        string $estadoNuevo,
        ?int $usuarioId,
        ?string $motivo = null
    ): void {
        if ($estadoAnterior === $estadoNuevo) {
            return;
        }

        AsesoriaEstadoHistorial::create([
            'id_asesoria' => $asesoria->id_asesoria,
            'id_usuario' => $usuarioId,
            'estado_anterior' => $estadoAnterior,
            'estado_nuevo' => $estadoNuevo,
            'motivo' => $motivo,
            'fecha' => now(),
        ]);
    }
}
