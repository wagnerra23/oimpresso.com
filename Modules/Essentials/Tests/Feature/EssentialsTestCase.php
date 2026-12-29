<?php

namespace Modules\Essentials\Tests\Feature;

use App\Business;
use App\User;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

/**
 * Base para feature tests do módulo Essentials.
 *
 * Não usa RefreshDatabase (100+ migrations + triggers MySQL do UltimatePOS): usa
 * DatabaseTransactions, e o tenant é o FICTÍCIO 98 (ADR 0358). Até 2026-12-22 era
 * `Business::first()` — a empresa 1 real — com cleanup manual.
 */
abstract class EssentialsTestCase extends TestCase
{
    use DatabaseTransactions;

    /** Tenant canônico de teste (ADR 0358). NUNCA 4 nem 1. */
    protected const TENANT = 98;

    protected ?User $admin = null;
    protected ?Business $business = null;

    protected function actAsAdmin(): User
    {
        // Começa cada teste com sessão limpa — SetSessionData popula o resto
        session()->flush();
        auth()->logout();

        if (!$this->business) {
            $this->business = Business::find(self::TENANT);
        }
        if (!$this->business) {
            $this->markTestSkipped('Tenant 98 ausente — o seed canônico (pest-mysql-setup) não rodou.');
        }

        if (!$this->admin) {
            $this->admin = User::where('business_id', $this->business->id)->first();
        }
        if (!$this->admin) {
            $this->markTestSkipped('Nenhum user no tenant 98.');
        }

        $this->ensureEssentialsPermissions($this->business->id);
        $this->admin = $this->comPapelDeAdmin($this->admin);

        $this->actingAs($this->admin);
        return $this->admin;
    }

    /**
     * O usuário que o seed cria no 98 não tem papel nenhum, e o papel `Admin#98` nem existe
     * (medido no CT 100 em 2026-12-28). Enquanto o guard de Tarefas estava invertido isso não
     * aparecia; com pacote E permissão valendo, o "admin" destes testes levava 403.
     */
    private function comPapelDeAdmin(User $user): User
    {
        $papel = Role::firstOrCreate(
            ['name' => 'Admin#'.$user->business_id, 'guard_name' => 'web'],
            ['business_id' => $user->business_id]
        );
        $user->assignRole($papel);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return User::findOrFail($user->id);
    }

    protected function ensureEssentialsPermissions(int $businessId): void
    {
        $perms = [
            'essentials.assign_todos',
            'essentials.add_todos',
            'essentials.edit_todos',
            'essentials.delete_todos',
            'essentials.create_message',
            'essentials.view_message',
        ];
        foreach ($perms as $name) {
            Permission::firstOrCreate(['name' => $name, 'guard_name' => 'web']);
        }
        $role = Role::where('name', "Admin#{$businessId}")->first();
        if ($role) {
            foreach ($perms as $name) {
                $p = Permission::where('name', $name)->first();
                if ($p && !$role->hasPermissionTo($p)) {
                    $role->givePermissionTo($p);
                }
            }
        }
    }

    protected function assertInertiaComponent($response, string $component): void
    {
        $response->assertStatus(200);
        $response->assertHeader('X-Inertia', 'true')
            ->assertJsonPath('component', $component);
    }

    protected function inertiaGet(string $url, array $queryParams = [])
    {
        if (!empty($queryParams)) {
            $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($queryParams);
        }

        // Inertia retorna 409 se X-Inertia-Version do request não bate com a
        // versão real do servidor (hash do manifest). Pega a versão atual
        // via middleware pra evitar falsos 409.
        $version = $this->currentInertiaVersion();

        return $this->withHeaders([
            'X-Inertia'         => 'true',
            'X-Inertia-Version' => $version ?? '',
            'Accept'            => 'text/html',
        ])->get($url);
    }

    protected function currentInertiaVersion(): ?string
    {
        $middleware = new \App\Http\Middleware\HandleInertiaRequests;
        try {
            return $middleware->version(request());
        } catch (\Throwable $e) {
            return null;
        }
    }
}
