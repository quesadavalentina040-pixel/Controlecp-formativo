<?php

namespace Modules\ControlECP\Entities;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AcompanamientoSesion extends Model
{
    protected $table = 'acompanamiento_sesiones';
    protected $primaryKey = 'id_acompanamiento_sesiones';

    public function getIdAttribute()
    {
        return $this->getAttribute($this->primaryKey);
    }

    protected $fillable = [
        'id_acompanamientos',
        'numero',
        'fecha',
        'hora_inicio',
        'hora_fin',
        'estado',
        'observaciones',
        'avances',
        'compromisos',
        'motivo',
        'registrada_en',
        'aviso_un_dia_enviado_en',
        'aviso_aprendiz_enviado_en',
        'aviso_sin_registro_enviado_en',
    ];

    protected $casts = [
        'fecha' => 'date',
        'registrada_en' => 'datetime',
        'aviso_un_dia_enviado_en' => 'datetime',
        'aviso_aprendiz_enviado_en' => 'datetime',
        'aviso_sin_registro_enviado_en' => 'datetime',
    ];

    public function acompanamiento(): BelongsTo
    {
        return $this->belongsTo(AcompanamientoPedagogico::class, 'id_acompanamientos', 'id_acompanamientos');
    }

    public function historial(): HasMany
    {
        return $this->hasMany(AcompanamientoHistorial::class, 'id_acompanamiento_sesiones', 'id_acompanamiento_sesiones');
    }

    public function evidencias(): HasMany
    {
        return $this->hasMany(AcompanamientoEvidencia::class, 'id_acompanamiento_sesiones', 'id_acompanamiento_sesiones');
    }
}
