<?php

declare(strict_types=1);

namespace Modules\LinhaCuidado\Tests\Support;

use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Mockery;
use Modules\LinhaCuidado\Entities\Linha;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Entities\RegistroConselho;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Fixtures do lote C3 (profissionais · ADR 0472): pacotes por empresa, plano, equipe, registro de
 * conselho e papel para o usuário que a associação criou pelo vínculo. Gravam sem o escopo de
 * empresa porque o teste monta duas empresas (98 e 99); o alcance é provado nos asserts, pela rota.
 * Dado fictício, nunca pessoa real.
 */
final class ProfissionaisFixtures
{
    /** Empresas dadas com os pacotes dados; nenhuma outra. @param list<string> $pacotes @param list<int> $empresas */
    public static function pacotes(array $pacotes, array $empresas): void
    {
        $fake = Mockery::mock(ModuleUtil::class)->makePartial();
        $fake->shouldReceive('hasThePermissionInSubscription')
            ->andReturnUsing(fn ($biz, $perm) => in_array($perm, $pacotes, true) && in_array((int) $biz, $empresas, true));
        app()->instance(ModuleUtil::class, $fake);
    }

    public static function como($t, User $user): void
    {
        $t->actingAs($user);
        // Cada "login" do teste começa sem a chave do seletor de empresa.
        session()->forget(\Modules\LinhaCuidado\Services\Profissional\EmpresasDoProfissional::SESSAO_ORIGEM);
        session(['user.business_id' => (int) $user->business_id]);
    }

    public static function plano(int $biz, int $pacienteId): Plano
    {
        // SUPERADMIN: fixture grava na empresa do teste.
        $linha = Linha::withoutGlobalScopes()->firstOrCreate(['business_id' => $biz, 'codigo' => 'fibromialgia'], ['nome' => 'Fibromialgia']);

        // SUPERADMIN: idem.
        return Plano::withoutGlobalScopes()->create([
            'business_id' => $biz, 'fhir_id' => (string) Str::uuid(), 'linha_id' => $linha->id, 'paciente_id' => $pacienteId,
            'titulo' => 'Plano Fixture', 'situacao' => 'ativo', 'inicio' => now()->subWeeks(2)->toDateString(),
        ]);
    }

    public static function membro(Plano $plano, User $user, string $papel, string $conselho, string $registro = '12345', string $uf = 'SC'): Membro
    {
        // SUPERADMIN: fixture grava na empresa do plano.
        return Membro::withoutGlobalScopes()->create([
            'business_id' => $plano->business_id, 'plano_id' => $plano->id, 'tipo' => 'profissional', 'papel' => $papel,
            'user_id' => $user->id, 'conselho' => $conselho, 'registro' => $registro, 'uf' => $uf, 'entrou_em' => now()->toDateString(),
        ]);
    }

    /** Registro do conselho já conferido (ou na situação dada), na empresa do usuário. */
    public static function registro(User $user, string $conselho, string $situacao = 'ativo', ?int $diasAtras = 0, string $numero = '12345', string $uf = 'SC'): RegistroConselho
    {
        // SUPERADMIN: fixture grava na empresa do usuário.
        return RegistroConselho::withoutGlobalScopes()->create([
            'business_id' => (int) $user->business_id, 'user_id' => $user->id, 'conselho' => $conselho,
            'numero' => $numero, 'uf' => $uf, 'situacao' => $situacao,
            'conferido_em' => $diasAtras === null ? null : now()->subDays($diasAtras),
            'fonte' => $diasAtras === null ? null : 'https://consulta.exemplo.invalid/conselho', 'conferido_via' => 'fixture',
        ]);
    }

    /** Papel com as permissões dadas para um usuário que já existe (ex.: o criado pelo vínculo). @param list<string> $permissoes */
    public static function darPermissoes(User $user, array $permissoes): User
    {
        $papel = Role::create(['name' => 'Teste'.uniqid().'#'.$user->business_id, 'business_id' => $user->business_id, 'guard_name' => 'web']);
        foreach ($permissoes as $p) {
            Permission::findOrCreate($p, 'web');
        }
        $papel->syncPermissions($permissoes);
        $user->assignRole($papel);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return User::query()->findOrFail($user->id);
    }

    /** @return list<int> ids dos planos que o usuário logado vê na lista do Nutricao. */
    public static function planosDoNutricao($t): array
    {
        $ids = [];
        $t->get('/nutricao')->assertOk()->assertInertia(function ($p) use (&$ids) {
            $p->component('Nutricao/Index');
            $ids = array_map(fn ($l) => (int) $l['plano_id'], $p->toArray()['props']['pacientes']);
        });
        sort($ids);

        return $ids;
    }

    public static function tabelasProntas(): bool
    {
        return DB::connection()->getDriverName() !== 'sqlite'
            && \Illuminate\Support\Facades\Schema::hasTable('lc_vinculos_profissionais')
            && \Illuminate\Support\Facades\Schema::hasTable('lc_planos')
            && \Illuminate\Support\Facades\Schema::hasTable('nut_registros')
            && \Illuminate\Support\Facades\Schema::hasTable('fisio_patients');
    }
}