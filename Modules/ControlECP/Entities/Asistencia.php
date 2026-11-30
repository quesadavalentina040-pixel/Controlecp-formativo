<?php

namespace Modules\ControlECP\Entities;

use Illuminate\Database\Eloquent\Model;

class Asistencia extends Model
{
    protected $table = 'asistencias_control';
    protected $primaryKey = 'id_asistencias_control';
    protected $fillable = ['id_cronograma', 'id_users_registrado_por', 'estado', 'motivo_anulacion', 'registrada_en'];

    public function getIdAttribute()
    {
        return $this->getAttribute($this->primaryKey);
    }

    public function detalles()
    {
        return $this->hasMany(AsistenciaDetalle::class, 'id_asistencias_control', 'id_asistencias_control');
    }

    public function registradoPor()
    {
        return $this->belongsTo(\App\Models\User::class, 'id_users_registrado_por');
    }
}
