<?php

namespace Tests\Unit;

use App\Models\User;
use PHPUnit\Framework\TestCase;

class UserRegisteredNameTest extends TestCase
{
    public function test_registered_name_uses_person_name_instead_of_username(): void
    {
        $user = new User(['nickname' => 'admin_controlecp']);
        $user->setRelation('person', (object) [
            'first_name' => 'Carla',
            'first_last_name' => 'Vargas',
            'second_last_name' => 'Lopez',
        ]);

        $this->assertSame('Carla Vargas Lopez', $user->registered_name);
    }

    public function test_registered_name_does_not_fall_back_to_username(): void
    {
        $user = new User(['nickname' => 'admin_controlecp']);
        $user->setRelation('person', null);

        $this->assertSame('Nombre no disponible', $user->registered_name);
    }
}
