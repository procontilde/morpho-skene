<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Workspace;
use App\Models\User;
use App\Models\VirtualEntity;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class BusinessProfileSeeder extends Seeder
{
    public function run(): void
    {
        // 1. DEMO WORKSPACE — retail
        $demoWorkspace = Workspace::updateOrCreate(
            ['slug' => 'demo'],
            ['name' => 'Demo Store', 'settings' => [
                'sector'        => 'retail',
                'primary_color' => '#0e7490',
                'font_family'   => 'Inter, sans-serif',
                'logo_url'      => null,
            ]]
        );

        User::updateOrCreate(
            ['email' => 'admin@demo.test', 'workspace_id' => $demoWorkspace->id],
            ['name' => 'Admin Demo', 'password' => Hash::make('password123'), 'workspace_id' => $demoWorkspace->id]
        );

        VirtualEntity::updateOrCreate(
            ['workspace_id' => $demoWorkspace->id, 'slug' => 'client'],
            [
                'display_name' => 'Clientes',
                'schema_definition' => [
                    ['name' => 'full_name', 'type' => 'string', 'required' => true],
                    ['name' => 'notes', 'type' => 'longtext'],
                    ['name' => 'status', 'type' => 'select', 'options' => ['active', 'inactive', 'vip']]
                ],
                'relationships' => [
                    ['type' => 'hasMany', 'target' => 'orders'],
                ]
            ]
        );

        // 2. ACME WORKSPACE — logistics
        $bizWorkspace = Workspace::updateOrCreate(
            ['slug' => 'acme'],
            ['name' => 'Acme Corp', 'settings' => [
                'sector'        => 'logistics',
                'primary_color' => '#b45309',
                'font_family'   => 'Georgia, serif',
                'logo_url'      => null,
            ]]
        );

        User::updateOrCreate(
            ['email' => 'admin@acme.test', 'workspace_id' => $bizWorkspace->id],
            ['name' => 'Admin Acme', 'password' => Hash::make('password123'), 'workspace_id' => $bizWorkspace->id]
        );

        VirtualEntity::updateOrCreate(
            ['workspace_id' => $bizWorkspace->id, 'slug' => 'inventory'],
            [
                'display_name' => 'Inventario de Productos',
                'schema_definition' => [
                    ['name' => 'sku', 'type' => 'string'],
                    ['name' => 'stock_level', 'type' => 'integer'],
                    ['name' => 'price', 'type' => 'decimal']
                ],
                'relationships' => [
                    ['type' => 'belongsTo', 'target' => 'supplier']
                ]
            ]
        );
    }
}
