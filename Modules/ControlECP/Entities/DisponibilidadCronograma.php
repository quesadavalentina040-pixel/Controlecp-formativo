<?php

namespace Modules\ControlECP\Entities;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;

class DisponibilidadCronograma extends Model
{
    protected $table = 'disponibilidades_cronograma';
    protected $primaryKey = 'id_disponibilidad_cronograma';
    public $timestamps = false;

    protected $fillable = [
        'id_usuario',
        'dia_semana',
        'hora_inicio',
        'hora_fin',
        'habilitada',
        'vigente',
        'fecha_registro',
    ];

    protected $casts = [
        'habilitada' => 'boolean',
        'vigente' => 'boolean',
        'fecha_registro' => 'datetime',
    ];

    public function usuario()
    {
        return $this->belongsTo(User::class, 'id_usuario');
    }
}
