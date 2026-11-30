<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\ControlECP\Http\Controllers\ReporteController;
use ReflectionMethod;
use Tests\TestCase;

class ReporteAsistenciaTest extends TestCase
{
    public function test_report_lists_attendance_records_from_the_current_attendance_tables(): void
    {
        Schema::create('asistencias_control', function (Blueprint $table) {
            $table->id('id_asistencias_control');
            $table->unsignedBigInteger('id_cronograma');
            $table->unsignedBigInteger('id_users_registrado_por');
            $table->string('estado');
            $table->dateTime('registrada_en');
        });
        Schema::create('cronograma', function (Blueprint $table) {
            $table->id('id_cronograma');
            $table->unsignedBigInteger('id_ficha');
            $table->unsignedBigInteger('id_actividades');
            $table->date('fecha');
            $table->time('hora_inicio');
            $table->time('hora_fin');
        });
        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->string('code');
        });
        Schema::create('actividades', function (Blueprint $table) {
            $table->id('id_actividades');
            $table->string('numero');
            $table->string('nombre');
        });
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('nickname');
        });

        DB::table('asistencias_control')->insert([
            'id_asistencias_control' => 17,
            'id_cronograma' => 23,
            'id_users_registrado_por' => 4,
            'estado' => 'Registrada',
            'registrada_en' => '2026-11-29 10:00:00',
        ]);
        DB::table('cronograma')->insert([
            'id_cronograma' => 23,
            'id_ficha' => 8,
            'id_actividades' => 12,
            'fecha' => '2026-11-29',
            'hora_inicio' => '09:00:00',
            'hora_fin' => '11:00:00',
        ]);
        DB::table('courses')->insert(['id' => 8, 'code' => 'FICHA-8']);
        DB::table('actividades')->insert([
            'id_actividades' => 12,
            'numero' => '02',
            'nombre' => 'Actividad de prueba',
        ]);
        DB::table('users')->insert(['id' => 4, 'nickname' => 'responsable']);

        $metodo = new ReflectionMethod(ReporteController::class, 'asistencias');
        $resultado = $metodo->invoke(new ReporteController(), Request::create('/'));

        $this->assertCount(1, $resultado['filas']);
        $this->assertSame('Actividad de prueba', $resultado['filas']->first()->actividad);
        $this->assertSame('FICHA-8', $resultado['filas']->first()->ficha);
        $this->assertSame(1, $resultado['indicadores']['Registradas']);
    }
}
