<?php

namespace Database\Seeders;

use App\Http\Controllers\Api\Admin\RoleController;
use App\Models\Role;
use Illuminate\Database\Seeder;

class RolesSeeder extends Seeder
{
    public function run(): void
    {
        $all = RoleController::ALL_PERMISSIONS;

        $roles = [
            ['name' => 'Admin', 'type' => 'admin', 'level' => 100, 'description' => 'Full access', 'permissions' => $all],
            ['name' => 'Official', 'type' => 'official', 'level' => 50, 'description' => 'Staff', 'permissions' => ['users.view', 'matches.view', 'payments.view', 'customer-support.view']],
            ['name' => 'Agent', 'type' => 'agent', 'level' => 20, 'description' => 'Agent', 'permissions' => ['payments.view']],
            ['name' => 'Player', 'type' => 'player', 'level' => 0, 'description' => 'Player', 'permissions' => []],
        ];

        foreach ($roles as $r) {
            Role::updateOrCreate(['name' => $r['name']], $r);
        }
    }
}
