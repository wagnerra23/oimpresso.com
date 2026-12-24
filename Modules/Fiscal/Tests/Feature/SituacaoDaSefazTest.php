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
