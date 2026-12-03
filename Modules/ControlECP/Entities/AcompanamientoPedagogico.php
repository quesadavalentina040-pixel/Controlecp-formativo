<?php

namespace Modules\ControlECP\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AcompanamientoPedagogico extends Model
{
    protected $table = 'acompanamientos';
    protected $primaryKey = 'id_acompanamientos';

    public function getIdAttribute()
    {
        return $this->getAttribute($this->primaryKey);
    }

    protected $fillable = [
        'id_users_instructor',
        'id_users_aprendiz',
        'categoria',
        'motivo',
        'fecha_inicio',
        'intervalo_dias',
        'sesiones_planeadas',
        'estado',
        'resumen_final',
        'objetivo_cumplido',
        'cerrado_en',
    ];

    protected $casts = [
        'fecha_inicio' => 'date',
        'objetivo_cumplido' => 'boolean',
        'cerrado_en' => 'datetime',
    ];

    public function instructor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_users_instructor');
    }

    public function aprendiz(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_users_aprendiz');
    }

    public function sesiones(): HasMany
    {
        return $this->hasMany(AcompanamientoSesion::class, 'id_acompanamientos', 'id_acompanamientos')->orderBy('numero');
    }

    public function recursos(): HasMany
    {
        return $this->hasMany(AcompanamientoRecurso::class, 'id_acompanamientos', 'id_acompanamientos');
    }

    public function historial(): HasMany
    {
        return $this->hasMany(AcompanamientoHistorial::class, 'id_acompanamientos', 'id_acompanamientos')->latest();
    }
}
