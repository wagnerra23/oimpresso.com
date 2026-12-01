<?php

declare(strict_types=1);

namespace Modules\Psicologia\Tests\Support;

use App\User;
use Illuminate\Support\Str;
use Modules\LinhaCuidado\Entities\Linha;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\Psicologia\Entities\Psicologo;

/**
 * Fixtures dos testes do Psicologia: plano do LinhaCuidado, membro da equipe e perfil CRP.
 * Gravam com withoutGlobalScopes porque o teste monta as duas empresas (98 e 99); o alcance
 * é provado nos asserts, sempre pela rota.
 */
final class PsicologiaFixtures
{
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

    public static function membro(Plano $plano, User $user, string $papel, string $conselho): Membro
    {
        // SUPERADMIN: fixture grava na empresa do teste.
        return Membro::withoutGlobalScopes()->create([
            'business_id' => $plano->business_id, 'plano_id' => $plano->id, 'tipo' => 'profissional', 'papel' => $papel,
            'user_id' => $user->id, 'conselho' => $conselho, 'registro' => (string) random_int(1000, 99999), 'uf' => 'SC',
            'entrou_em' => now()->toDateString(),
        ]);
    }

    public static function perfil(User $user, string $crp = '12/34567'): Psicologo
    {
        // SUPERADMIN: fixture grava na empresa do usuário.
        return Psicologo::withoutGlobalScopes()->create([
            'business_id' => $user->business_id, 'user_id' => $user->id, 'crp' => $crp, 'uf' => 'SC', 'ativo' => true,
        ]);
    }

    public static function como($t, User $user): void
    {
        $t->actingAs($user);
        session(['user.business_id' => (int) $user->business_id]);
    }
}