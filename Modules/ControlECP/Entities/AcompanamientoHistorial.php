<?php

namespace Modules\ControlECP\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AcompanamientoHistorial extends Model
{
    protected $table = 'acompanamiento_historial';
    protected $primaryKey = 'id_acompanamiento_historial';

    public function getIdAttribute()
    {
        return $this->getAttribute($this->primaryKey);
    }

    protected $fillable = [
        'id_acompanamientos',
        'id_acompanamiento_sesiones',
        'id_users',
        'accion',
        'motivo',
        'datos',
    ];

    protected $casts = [
        'datos' => 'array',
    ];

    public function acompanamiento(): BelongsTo
    {
        return $this->belongsTo(AcompanamientoPedagogico::class, 'id_acompanamientos', 'id_acompanamientos');
    }

    public function sesion(): BelongsTo
    {
        return $this->belongsTo(AcompanamientoSesion::class, 'id_acompanamiento_sesiones', 'id_acompanamiento_sesiones');
    }

    public function usuario(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_users');
    }
}
