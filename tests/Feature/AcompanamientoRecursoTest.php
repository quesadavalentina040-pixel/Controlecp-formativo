<?php

namespace Tests\Feature;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\ControlECP\Entities\AcompanamientoPedagogico;
use Modules\ControlECP\Http\Controllers\AcompanamientoInstructorController;
use Tests\TestCase;

class AcompanamientoRecursoTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('acompanamientos', function (Blueprint $table) {
            $table->id('id_acompanamientos');
            $table->unsignedBigInteger('id_users_instructor');
            $table->string('estado');
            $table->timestamps();
        });
        Schema::create('inventario', function (Blueprint $table) {
            $table->id('id_inventario');
            $table->string('nombre');
            $table->string('estado');
            $table->unsignedInteger('cantidad_disponible');
            $table->softDeletes();
            $table->timestamps();
        });
        Schema::create('movimientos_inventario', function (Blueprint $table) {
            $table->id('id_movimiento_inventario');
            $table->unsignedBigInteger('id_inventario');
            $table->unsignedBigInteger('id_usuario');
            $table->string('tipo');
            $table->unsignedInteger('cantidad');
            $table->string('estado_anterior')->nullable();
            $table->string('estado_nuevo')->nullable();
            $table->text('observacion')->nullable();
            $table->dateTime('fecha');
            $table->timestamps();
        });

        $migration = require base_path('Modules/ControlECP/Database/Migrations/2026_12_03_000001_create_acompanamiento_recursos_table.php');
        $migration->up();
    }

    public function test_assigning_a_resource_updates_stock_and_records_the_accompaniment(): void
    {
        DB::table('acompanamientos')->insert([
            'id_acompanamientos' => 8,
            'id_users_instructor' => 10,
            'estado' => 'Activo',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('inventario')->insert([
            'id_inventario' => 4,
            'nombre' => 'Baloncesto',
            'estado' => 'Disponible',
            'cantidad_disponible' => 5,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Auth::shouldReceive('user')->andReturn(new class
        {
            public function hasRole(string $role): bool
            {
                return $role === 'controlecp.instructor';
            }
        });
        Auth::shouldReceive('id')->andReturn(10);

        $response = app(AcompanamientoInstructorController::class)->agregarRecurso(
            Request::create('/control-ecp/instructor/acompaniamiento/8/recursos', 'POST', [
                'id_inventario' => 4,
                'cantidad' => 2,
            ]),
            8
        );

        $this->assertSame(3, (int) DB::table('inventario')->where('id_inventario', 4)->value('cantidad_disponible'));
        $this->assertDatabaseHas('acompanamiento_recursos', [
            'id_acompanamientos' => 8,
            'id_inventario' => 4,
            'cantidad' => 2,
        ]);
        $this->assertDatabaseHas('movimientos_inventario', [
            'id_acompanamientos' => 8,
            'id_inventario' => 4,
            'tipo' => 'Salida',
            'cantidad' => 2,
        ]);
        $acompanamiento = AcompanamientoPedagogico::with('recursos.inventario')->findOrFail(8);
        $this->assertSame('Baloncesto', $acompanamiento->recursos->first()->inventario->nombre);
        $this->assertSame('mis-acompanamientos', $response->getSession()->get('active_tab'));
    }

    public function test_assigning_more_than_the_available_stock_does_not_change_inventory(): void
    {
        DB::table('acompanamientos')->insert([
            'id_acompanamientos' => 8,
            'id_users_instructor' => 10,
            'estado' => 'Activo',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
        DB::table('inventario')->insert([
            'id_inventario' => 4,
            'nombre' => 'Baloncesto',
            'estado' => 'Disponible',
            'cantidad_disponible' => 1,
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        Auth::shouldReceive('user')->andReturn(new class
        {
            public function hasRole(string $role): bool
            {
                return $role === 'controlecp.instructor';
            }
        });
        Auth::shouldReceive('id')->andReturn(10);

        $response = app(AcompanamientoInstructorController::class)->agregarRecurso(
            Request::create('/control-ecp/instructor/acompaniamiento/8/recursos', 'POST', [
                'id_inventario' => 4,
                'cantidad' => 2,
            ]),
            8
        );

        $this->assertSame(1, (int) DB::table('inventario')->where('id_inventario', 4)->value('cantidad_disponible'));
        $this->assertDatabaseCount('acompanamiento_recursos', 0);
        $this->assertDatabaseCount('movimientos_inventario', 0);
        $this->assertSame(8, (int) $response->getSession()->get('abrir_modal_recurso'));
    }
}
