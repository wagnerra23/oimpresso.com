<?php

declare(strict_types=1);

namespace Modules\EducacaoFisica\Tests\Support;

use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Support\Str;
use Mockery;
use Modules\LinhaCuidado\Entities\Linha;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\Plano;

/**
 * Fixtures dos testes do EducacaoFisica (US-EF-004/005): pacotes das empresas 98 e 99, plano do
 * LinhaCuidado e membro da equipe. Gravam com withoutGlobalScopes porque o teste monta as duas
 * empresas; o alcance é provado nos asserts, sempre pela rota.
 */
final class EducacaoFisicaFixtures
{
    /** @param list<string> $pacotes @param list<int> $empresas */
    public static function pacotes(array $pacotes, array $empresas): void
    {
        $fake = Mockery::mock(ModuleUtil::class)->makePartial();
        $fake->shouldReceive('hasThePermissionInSubscription')
            ->andReturnUsing(fn ($biz, $perm) => in_array($perm, $pacotes, true) && in_array((int) $biz, $empresas, true));
        app()->instance(ModuleUtil::class, $fake);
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

    public static function membro(Plano $plano, User $user, string $papel, string $conselho, ?string $registro, ?string $uf): Membro
    {
        // SUPERADMIN: fixture grava na empresa do teste.
        return Membro::withoutGlobalScopes()->create([
            'business_id' => $plano->business_id, 'plano_id' => $plano->id, 'tipo' => 'profissional', 'papel' => $papel,
            'user_id' => $user->id, 'conselho' => $conselho, 'registro' => $registro, 'uf' => $uf, 'entrou_em' => now()->toDateString(),
        ]);
    }

    public static function como($t, User $user): void
    {
        $t->actingAs($user);
        session(['user.business_id' => (int) $user->business_id]);
    }
}
