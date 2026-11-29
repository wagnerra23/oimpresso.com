<?php

declare(strict_types=1);

namespace Modules\DiagnosticoFibro\Tests\Support;

use App\Utils\ModuleUtil;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Modules\DiagnosticoFibro\Entities\Avaliacao;
use Modules\DiagnosticoFibro\Entities\CrmDeclaracao;
use Modules\DiagnosticoFibro\Services\DfibModos;

/**
 * Arranjo comum dos testes da confirmação e do registro (US-DFIB-010/013): pacote liberado para
 * 98 e 99, modo pesquisa gravado pela regra real (DfibModos::trocar) e avaliações com respostas
 * do paciente. A fixture cria só o ESTADO INICIAL; conta, recusa e registro saem do código sob teste.
 * Tenant 98 contra 99 (ADR 0358). Mora fora de Tests/Feature para não virar arquivo de teste.
 */
final class DfibCenario
{
    /** WPI 7, SSS 6, 4 regiões, 3 meses → critérios atendidos. Zerar o item 12 derruba o limiar e a dor generalizada (WPI 6, 3 regiões). */
    public const PACIENTE = [
        1 => 0, 2 => 1, 3 => 1, 4 => 0, 5 => 0, 6 => 1, 7 => 1, 8 => 0, 9 => 1, 10 => 1, 11 => 0, 12 => 1, 13 => 0,
        14 => 0, 15 => 0, 16 => 0, 17 => 0, 18 => 0, 19 => 0, 20 => 2, 21 => 2, 22 => 1, 23 => 1, 24 => 0, 25 => 0, 26 => 1,
    ];

    public static function motivoDeSkip(): ?string
    {
        return DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('dfib_registros')
            ? 'Exige MySQL com as migrations do Modules/DiagnosticoFibro (ADR 0358).' : null;
    }

    /** Pacote para as empresas dadas; plano não cobrado. */
    public static function liberar(array $bizs): DfibModos
    {
        $fake = Mockery::mock(ModuleUtil::class)->makePartial();
        $fake->shouldReceive('hasThePermissionInSubscription')
            ->andReturnUsing(fn ($biz, $perm) => $perm === DfibModos::PACOTE && in_array((int) $biz, $bizs, true));
        app()->instance(ModuleUtil::class, $fake);
        $modos = Mockery::mock(DfibModos::class)->makePartial();
        $modos->shouldReceive('planoCobrado')->andReturn(false);
        app()->instance(DfibModos::class, $modos);

        return $modos;
    }

    public static function pesquisa(DfibModos $modos, int $biz): void
    {
        $modos->trocar($biz, DfibModos::PESQUISA, ['cep_parecer' => 'CAAE 0000-FIXTURE', 'protocolo' => 'PROTOCOLO-FIXTURE'], null);
    }

    public static function avaliacao(int $biz, array $paciente = self::PACIENTE): Avaliacao
    {
        // SUPERADMIN: fixture grava na empresa do argumento; o escopo é provado nos asserts.
        return Avaliacao::withoutGlobalScopes()->create(['business_id' => $biz, 'itens_paciente' => $paciente]);
    }

    /** CRM declarado pela clínica (driver manual, US-DFIB-005). Número fictício. */
    public static function crm(int $biz, int $userId, string $situacao = 'ativo'): CrmDeclaracao
    {
        // SUPERADMIN: fixture grava na empresa do argumento; o escopo é provado nos asserts.
        return CrmDeclaracao::withoutGlobalScopes()->create([
            'business_id' => $biz, 'user_id' => $userId, 'crm_numero' => '000000', 'crm_uf' => 'SC',
            'situacao' => $situacao, 'fonte' => 'manual', 'conferido_em' => now()->toDateString(), 'declarado_por' => $userId,
        ]);
    }

    /** Itens como a tela envia: valor + confirmado, a partir das respostas do paciente. */
    public static function itens(array $valores = self::PACIENTE, array $semConfirmar = []): array
    {
        $itens = [];
        foreach ($valores as $n => $v) {
            $itens[$n] = ['valor' => $v, 'confirmado' => ! in_array($n, $semConfirmar, true)];
        }

        return $itens;
    }

    public static function diferenciais(): array
    {
        return array_fill_keys(array_keys((array) config('diagnosticofibro.diferenciais')), 'excluido');
    }
}
