<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\SICA\Entities\Person;
use Tests\TestCase;

class UsuarioSyncControllerUpdateTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('people', function (Blueprint $table) {
            $table->id();
            $table->string('document_type');
            $table->unsignedBigInteger('document_number')->unique();
            $table->string('first_name');
            $table->string('first_last_name');
            $table->string('second_last_name')->nullable();
            $table->unsignedBigInteger('telephone1')->nullable();
            $table->string('personal_email')->nullable();
            $table->string('misena_email')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('nickname')->unique();
            $table->unsignedBigInteger('person_id');
            $table->string('email')->unique();
            $table->string('password');
            $table->string('estado')->nullable();
            $table->string('origen_registro')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('roles', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('slug')->unique();
            $table->string('full_access')->nullable();
            $table->softDeletes();
            $table->timestamps();
        });

        Schema::create('role_user', function (Blueprint $table) {
            $table->unsignedBigInteger('user_id');
            $table->unsignedBigInteger('role_id');
            $table->timestamps();
        });
    }

    public function test_edit_keeps_person_link_and_roles_even_if_request_tries_to_change_them(): void
    {
        $adminPersonId = $this->createPerson(1001, 'ADMIN');
        $targetPersonId = $this->createPerson(1002, 'INSTRUCTOR');
        $adminRoleId = $this->createRole('Administrador', 'controlecp.admin');
        $instructorRoleId = $this->createRole('Instructor', 'controlecp.instructor');

        $admin = $this->createUser($adminPersonId, 'admin_controlecp', 'admin@example.test');
        $target = $this->createUser($targetPersonId, 'instructor_ecp', 'instructor@example.test');
        $this->assignRole($admin->id, $adminRoleId);
        $this->assignRole($target->id, $instructorRoleId);

        $this->actingAs($admin)
            ->put(route('controlecp.administrador.usuarios.update', $target->id), [
                'document_type' => 'Cédula de ciudadanía',
                'document_number' => '1002',
                'first_name' => 'NUEVO NOMBRE',
                'first_last_name' => 'APELLIDO',
                'second_last_name' => '',
                'telephone' => '3001234567',
                'email' => 'updated@example.test',
                'nickname' => 'instructor_ecp',
                'person_id' => $adminPersonId,
                'role_slug' => 'controlecp.admin',
                'estado' => 'Inactivo',
            ])
            ->assertRedirect(route('controlecp.administrador.usuarios'))
            ->assertSessionHas('success');

        $this->assertDatabaseHas('users', [
            'id' => $target->id,
            'person_id' => $targetPersonId,
            'email' => 'updated@example.test',
            'estado' => 'Activo',
        ]);
        $this->assertDatabaseHas('people', [
            'id' => $targetPersonId,
            'first_name' => 'NUEVO NOMBRE',
        ]);
        $this->assertDatabaseHas('role_user', [
            'user_id' => $target->id,
            'role_id' => $instructorRoleId,
        ]);
        $this->assertDatabaseMissing('role_user', [
            'user_id' => $target->id,
            'role_id' => $adminRoleId,
        ]);
    }

    public function test_edit_does_not_create_a_person_when_the_existing_link_is_missing(): void
    {
        $adminPersonId = $this->createPerson(1001, 'ADMIN');
        $adminRoleId = $this->createRole('Administrador', 'controlecp.admin');
        $admin = $this->createUser($adminPersonId, 'admin_controlecp', 'admin@example.test');
        $target = $this->createUser(9999, 'user_without_person', 'user@example.test');
        $this->assignRole($admin->id, $adminRoleId);

        $this->actingAs($admin)
            ->put(route('controlecp.administrador.usuarios.update', $target->id), [
                'first_name' => 'NUEVO NOMBRE',
                'first_last_name' => 'APELLIDO',
                'email' => 'changed@example.test',
                'nickname' => 'user_without_person',
            ])
            ->assertSessionHasErrors('first_name');

        $this->assertSame(1, Person::count());
        $this->assertDatabaseHas('users', [
            'id' => $target->id,
            'person_id' => 9999,
            'email' => 'user@example.test',
        ]);
    }

    private function createPerson(int $documentNumber, string $firstName): int
    {
        return DB::table('people')->insertGetId([
            'document_type' => 'Cédula de ciudadanía',
            'document_number' => $documentNumber,
            'first_name' => $firstName,
            'first_last_name' => 'CONTROL',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createRole(string $name, string $slug): int
    {
        return DB::table('roles')->insertGetId([
            'name' => $name,
            'slug' => $slug,
            'full_access' => 'No',
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }

    private function createUser(int $personId, string $nickname, string $email): User
    {
        return User::create([
            'person_id' => $personId,
            'nickname' => $nickname,
            'email' => $email,
            'password' => 'Password123',
            'estado' => 'Activo',
        ]);
    }

    private function assignRole(int $userId, int $roleId): void
    {
        DB::table('role_user')->insert([
            'user_id' => $userId,
            'role_id' => $roleId,
            'created_at' => now(),
            'updated_at' => now(),
        ]);
    }
}
