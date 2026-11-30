<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\ControlECP\Entities\Asesoria;
use Modules\ControlECP\Services\AsesoriaHistorialService;
use Tests\TestCase;

class AsesoriaHistorialServiceTest extends TestCase
{
    public function test_history_filters_and_statistics_respect_period_category_state_and_course(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('person_id')->nullable();
            $table->string('nickname')->nullable();
            $table->string('email')->nullable();
            $table->softDeletes();
        });
        Schema::create('people', function (Blueprint $table) {
            $table->id();
            $table->string('first_name')->nullable();
            $table->string('first_last_name')->nullable();
            $table->string('second_last_name')->nullable();
            $table->string('personal_email')->nullable();
            $table->softDeletes();
        });
        Schema::create('courses', function (Blueprint $table) {
            $table->id();
            $table->string('code');
            $table->softDeletes();
        });
        Schema::create('apprentices', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('person_id');
            $table->unsignedBigInteger('course_id');
            $table->softDeletes();
        });
        Schema::create('categorias_asesoria', function (Blueprint $table) {
            $table->id('id_categoria_asesoria');
            $table->string('nombre');
            $table->string('estado')->nullable();
        });
        Schema::create('asesorias', function (Blueprint $table) {
            $table->id('id_asesoria');
            $table->unsignedBigInteger('id_categoria_asesoria');
            $table->unsignedBigInteger('id_usuario_aprendiz');
            $table->unsignedBigInteger('id_usuario_instructor')->nullable();
            $table->string('estado');
            $table->date('fecha');
            $table->time('hora_inicio');
            $table->time('hora_fin');
            $table->string('motivo')->nullable();
            $table->dateTime('fecha_solicitud')->nullable();
            $table->dateTime('fecha_realizacion')->nullable();
            $table->string('evidencia_ruta')->nullable();
            $table->text('evidencia_descripcion')->nullable();
        });
        Schema::create('asesoria_estado_historial', function (Blueprint $table) {
            $table->id('id_asesoria_estado_historial');
            $table->unsignedBigInteger('id_asesoria');
            $table->unsignedBigInteger('id_usuario')->nullable();
            $table->string('estado_anterior')->nullable();
            $table->string('estado_nuevo');
            $table->text('motivo')->nullable();
            $table->dateTime('fecha');
            $table->timestamps();
        });

        DB::table('people')->insert([
            ['id' => 101, 'first_name' => 'Aprendiz', 'first_last_name' => 'Prueba'],
            ['id' => 102, 'first_name' => 'Instructor', 'first_last_name' => 'Prueba'],
        ]);
        DB::table('users')->insert([
            ['id' => 1, 'person_id' => 101, 'nickname' => 'aprendiz', 'email' => 'aprendiz@example.test'],
            ['id' => 2, 'person_id' => 102, 'nickname' => 'instructor', 'email' => 'instructor@example.test'],
        ]);
        DB::table('courses')->insert(['id' => 50, 'code' => 'FICHA-50']);
        DB::table('apprentices')->insert(['person_id' => 101, 'course_id' => 50]);
        DB::table('categorias_asesoria')->insert([
            'id_categoria_asesoria' => 7,
            'nombre' => 'Psicológica',
            'estado' => 'Activa',
        ]);
        DB::table('asesorias')->insert([
            [
                'id_asesoria' => 10,
                'id_categoria_asesoria' => 7,
                'id_usuario_aprendiz' => 1,
                'id_usuario_instructor' => 2,
                'estado' => 'Realizada',
                'fecha' => '2026-11-03',
                'hora_inicio' => '09:00:00',
                'hora_fin' => '10:00:00',
                'motivo' => 'Seguimiento',
            ],
            [
                'id_asesoria' => 11,
                'id_categoria_asesoria' => 7,
                'id_usuario_aprendiz' => 1,
                'id_usuario_instructor' => 2,
                'estado' => 'Solicitada',
                'fecha' => '2026-11-04',
                'hora_inicio' => '10:00:00',
                'hora_fin' => '11:00:00',
                'motivo' => 'Seguimiento pendiente',
            ],
        ]);

        $resultado = app(AsesoriaHistorialService::class)->buscar(Asesoria::query(), [
            'categoria_id' => 7,
            'estado' => 'Realizada',
            'ficha_id' => 50,
            'periodo' => 'semana',
            'fecha' => '2026-11-03',
            'agrupar_por' => 'ficha',
        ]);

        $this->assertSame(1, $resultado['totalFiltrado']);
        $this->assertSame(1, $resultado['asesorias']->total());
        $this->assertSame('FICHA-50', $resultado['estadisticas']->first()['etiqueta']);
        $this->assertSame(1, $resultado['estadisticas']->first()['total']);
        $this->assertSame(100.0, $resultado['estadisticas']->first()['porcentaje']);
        $this->assertSame('FICHA-50', $resultado['fichasPorUsuario']->get(1));

        $datosModal = app(AsesoriaHistorialService::class)->prepararDatosModal(
            array_merge($resultado, ['filtros' => []]),
            'unused.evidence',
            'unused.repository'
        );
        $this->assertSame('9:00 a. m.', $datosModal['asesorias']->first()['horaInicio']);
        $this->assertSame('10:00 a. m.', $datosModal['asesorias']->first()['horaFin']);

        $resultadoBusquedaFicha = app(AsesoriaHistorialService::class)->buscar(Asesoria::query(), [
            'ficha' => '50',
        ]);
        $this->assertSame(2, $resultadoBusquedaFicha['totalFiltrado']);

        $resultadoFichaSinCoincidencias = app(AsesoriaHistorialService::class)->buscar(Asesoria::query(), [
            'ficha' => '999',
        ]);
        $this->assertSame(0, $resultadoFichaSinCoincidencias['totalFiltrado']);

        DB::table('asesorias')->insert(array_map(fn ($id) => [
            'id_asesoria' => $id,
            'id_categoria_asesoria' => 7,
            'id_usuario_aprendiz' => 1,
            'id_usuario_instructor' => 2,
            'estado' => 'Solicitada',
            'fecha' => '2026-11-05',
            'hora_inicio' => '10:00:00',
            'hora_fin' => '11:00:00',
            'motivo' => 'Seguimiento',
        ], range(12, 20)));

        $resultadoPaginado = app(AsesoriaHistorialService::class)->buscar(Asesoria::query(), []);
        $this->assertCount(10, $resultadoPaginado['asesorias']->items());
        $this->assertSame(2, $resultadoPaginado['asesorias']->lastPage());

        $resultadoSinPaginar = app(AsesoriaHistorialService::class)->buscar(Asesoria::query(), [], true);
        $this->assertCount(11, $resultadoSinPaginar['asesorias']->items());
        $this->assertSame(11, $resultadoSinPaginar['totalFiltrado']);
    }
}
