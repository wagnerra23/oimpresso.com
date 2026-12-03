<?php

namespace Modules\Juridico\Tests\Support;

use App\Utils\ModuleUtil;
use Illuminate\Support\Str;
use Mockery;
use Modules\Juridico\Entities\Advogado;
use Modules\LinhaCuidado\Entities\Linha;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\Plano;

/**
 * Fixtures do Juridico nos tenants fictícios 98 e 99 (ADR 0358). Só dados inventados.
 */
final class JuridicoFixtures
{
    /** Empresas dadas com os pacotes dados; nenhuma outra. @param list<int> $empresas @param list<string> $pacotes */
    public static function pacotes(array $empresas, array $pacotes): void
    {
        $fake = Mockery::mock(ModuleUtil::class)->makePartial();
        $fake->shouldReceive('hasThePermissionInSubscription')
            ->andReturnUsing(fn ($biz, $perm) => in_array($perm, $pacotes, true) && in_array((int) $biz, $empresas, true));
        app()->instance(ModuleUtil::class, $fake);
    }

    public static function como($t, $user): void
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

    public static function membro(Plano $plano, $user, string $papel = 'assistente_social', ?string $conselho = 'CRESS'): Membro
    {
        // SUPERADMIN: idem.
        return Membro::withoutGlobalScopes()->create([
            'business_id' => $plano->business_id, 'plano_id' => $plano->id, 'tipo' => 'profissional', 'papel' => $papel,
            'user_id' => $user->id, 'conselho' => $conselho, 'registro' => '0001', 'uf' => 'SC', 'entrou_em' => now()->toDateString(),
        ]);
    }

    public static function advogado($user, string $numero = '00001'): Advogado
    {
        // SUPERADMIN: fixture grava o perfil OAB na empresa do usuário.
        return Advogado::withoutGlobalScopes()->create([
            'business_id' => (int) $user->business_id, 'user_id' => $user->id, 'oab_numero' => $numero, 'oab_uf' => 'SC', 'situacao' => 'ativo',
        ]);
    }
}
