<?php

namespace Modules\ControlECP\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class AsesoriaEstadoHistorial extends Model
{
    protected $table = 'asesoria_estado_historial';
    protected $primaryKey = 'id_asesoria_estado_historial';

    protected $fillable = [
        'id_asesoria',
        'id_usuario',
        'estado_anterior',
        'estado_nuevo',
        'motivo',
        'fecha',
    ];

    protected $casts = [
        'fecha' => 'datetime',
    ];

    public function motivoParaMostrar(): ?string
    {
        $motivo = $this->motivo;

        return $motivo === 'Estado actual al migrar; no hay trazabilidad previa disponible.'
            ? 'Este es el primer estado guardado de esta asesoría. No hay cambios anteriores registrados.'
            : $motivo;
    }

    public function asesoria()
    {
        return $this->belongsTo(Asesoria::class, 'id_asesoria', 'id_asesoria');
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'id_usuario');
    }
}
