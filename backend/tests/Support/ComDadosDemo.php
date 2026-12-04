<?php

namespace Tests\Support;

use App\Models\User;
use Database\Seeders\DatabaseSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Spatie\Permission\PermissionRegistrar;

/** Banco de teste migrado uma vez, com os dados de demonstração recriados (e desfeitos) a cada teste. */
trait ComDadosDemo
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(DatabaseSeeder::class);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    /** Entra como um dos usuários de demonstração: admin, enfermeiro, medico ou limpeza. */
    protected function entrarComo(string $perfil): User
    {
        $usuario = User::where('email', "{$perfil}@kordis.com.br")->firstOrFail();
        Sanctum::actingAs($usuario);

        return $usuario;
    }
}
