<?php

declare(strict_types=1);

// @covers-us US-NFE-006 — o cockpit mostra a situação da SEFAZ do estado da empresa, nunca uma fixa.

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Modules\Fiscal\Http\Controllers\CockpitController;
use Modules\NfeBrasil\Models\NfeSefazStatus;

uses(Tests\TestCase::class, DatabaseTransactions::class);

function situacaoSefaz(int $biz): array
{
    return (new ReflectionMethod(CockpitController::class, 'situacaoDaSefaz'))->invoke(new CockpitController(), $biz);
}

it('UC-FCKP-28 · o selo da SEFAZ vem da última verificação do estado da empresa, e sem verificação diz isso', function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: business_locations e nfe_sefaz_status vêm do schema real.');
    }
    $biz = (int) $this->seededTenant()->id;
    DB::table('business_locations')->where('business_id', $biz)->update(['state' => 'SC']);
    $grava = fn (string $uf, string $status, $quando) => NfeSefazStatus::updateOrCreate(['uf' => $uf], ['status' => $status, 'last_check_at' => $quando]);

    NfeSefazStatus::whereIn('uf', ['SC', 'SP'])->delete();
    $grava('SP', NfeSefazStatus::VERDE, now());
    expect(situacaoSefaz($biz))->toBe(['uf' => 'SC', 'operacional' => false, 'tom' => 'warn', 'label' => 'SEFAZ-SC sem verificação recente']);

    $grava('SC', NfeSefazStatus::VERDE, now()->subMinutes(5));
    expect(situacaoSefaz($biz))->toMatchArray(['operacional' => true, 'tom' => 'ok', 'label' => 'SEFAZ-SC operacional']);

    $grava('SC', NfeSefazStatus::AMARELO, now());
    expect(situacaoSefaz($biz)['label'])->toBe('SEFAZ-SC instável');
    $grava('SC', NfeSefazStatus::VERMELHO, now());
    expect(situacaoSefaz($biz))->toMatchArray(['tom' => 'bad', 'label' => 'SEFAZ-SC fora do ar']);

    // Verde de ontem não vale hoje.
    $grava('SC', NfeSefazStatus::VERDE, now()->subHours(25));
    expect(situacaoSefaz($biz)['label'])->toBe('SEFAZ-SC sem verificação recente');
});

it('UC-FCKP-29 · a gaveta de eventos do Painel mostra os eventos reais da semana, só da empresa', function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: nfe_eventos e nfe_inutilizacoes vêm do schema real.');
    }
    [$biz, $outra] = [(int) $this->seededTenant()->id, (int) $this->seededSupportClientTenant()->id];
    DB::table('nfe_eventos')->whereIn('business_id', [$biz, $outra])->delete();
    DB::table('nfe_inutilizacoes')->whereIn('business_id', [$biz, $outra])->delete();
    $evento = function (int $empresa, int $numero, $quando): void {
        $nota = (int) DB::table('nfe_emissoes')->insertGetId(['business_id' => $empresa, 'modelo' => '55', 'serie' => '77', 'numero' => $numero, 'status' => 'cancelada', 'valor_total' => 1,
            'created_at' => $quando, 'updated_at' => $quando]);
        DB::table('nfe_eventos')->insert(['business_id' => $empresa, 'emissao_id' => $nota, 'tipo' => '110111', 'status' => 'autorizado', 'cstat_evento' => '135',
            'justificativa' => 'Pedido refeito pelo cliente', 'created_at' => $quando]);
    };
    $evento($biz, 987701, now()->subDay());
    $evento($biz, 987702, now()->subDays(10)); // fora da semana
    $evento($outra, 987703, now()->subDay());
    DB::table('nfe_inutilizacoes')->insert(['business_id' => $biz, 'modelo' => '55', 'serie' => '77', 'numero_de' => 5, 'numero_ate' => 6, 'justificativa' => 'Faixa de teste sem nota',
        'status' => 'autorizado', 'cstat' => '102', 'created_at' => now(), 'updated_at' => now()]);

    session(['user.business_id' => $biz, 'business.id' => $biz]);
    $lista = (fn () => $this->eventosDaSemana($biz))->call(new CockpitController());
    expect(array_map(fn ($l) => "{$l['kind']}|{$l['nota']}|{$l['sefaz']}", $lista))->toBe(['inutilizacao|Série 77, 5 a 6|102', 'cancel|NF-e 987701|135'])
        ->and($lista[1]['descricao'])->toBe('Pedido refeito pelo cliente');
});
