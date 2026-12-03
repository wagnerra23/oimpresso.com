<?php

namespace Modules\Direitos\Tests\Support;

use App\Utils\ModuleUtil;
use Illuminate\Support\Str;
use Mockery;
use Modules\LinhaCuidado\Entities\Linha;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\Plano;

/**
 * Fixtures compartilhadas pelos testes de contrato do Direitos (tenants 98 × 99 · ADR 0358). O plano e a
 * equipe são do LinhaCuidado, gravados pelos Models dele.
 */
final class DireitosFixtures
{
    /** Empresas 98 e 99 com os pacotes dados; nenhuma outra. */
    public static function pacotes(object $t, array $pacotes): void
    {
        $fake = Mockery::mock(ModuleUtil::class)->makePartial();
        $fake->shouldReceive('hasThePermissionInSubscription')
            ->andReturnUsing(fn ($biz, $perm) => in_array($perm, $pacotes, true) && in_array((int) $biz, [$t->b98, $t->b99], true));
        app()->instance(ModuleUtil::class, $fake);
    }

    public static function como(object $t, $user): void
    {
        $t->actingAs($user);
        session(['user.business_id' => (int) $user->business_id]);
    }

    public static function plano(int $biz, int $pacienteId): Plano
    {
        // SUPERADMIN: fixture grava na empresa do teste; o alcance é provado nos asserts.
        $linha = Linha::withoutGlobalScopes()->firstOrCreate(['business_id' => $biz, 'codigo' => 'fibromialgia'], ['nome' => 'Fibromialgia']);

        // SUPERADMIN: idem.
        return Plano::withoutGlobalScopes()->create([
            'business_id' => $biz, 'fhir_id' => (string) Str::uuid(), 'linha_id' => $linha->id, 'paciente_id' => $pacienteId,
            'titulo' => 'Plano Fixture', 'situacao' => 'ativo', 'inicio' => now()->subWeeks(2)->toDateString(),
        ]);
    }

    public static function membro(Plano $plano, $user, string $papel): Membro
    {
        // SUPERADMIN: idem.
        return Membro::withoutGlobalScopes()->create([
            'business_id' => $plano->business_id, 'plano_id' => $plano->id, 'tipo' => 'profissional', 'papel' => $papel,
            'user_id' => $user->id, 'conselho' => 'CRESS', 'registro' => '1234', 'uf' => 'SC', 'entrou_em' => now()->toDateString(),
        ]);
    }
}
