<?php

declare(strict_types=1);

use App\Services\Loja\RegrasDaLoja;
use Illuminate\Foundation\Testing\DatabaseTransactions;

/** Chaves por empresa das regras de loja: nascem desligadas e não vazam para a vizinha (UC-VLOJ-00). *
 * @covers-us US-VEST-033
 */
uses(DatabaseTransactions::class);

it('UC-VLOJ-00 · [T0] regra nasce desligada, liga só na empresa pedida e desliga de volta', function () {
    $empresa = (int) $this->seededTenant()->id;
    $vizinha = (int) $this->seededSupportClientTenant()->id;
    $regras = app(RegrasDaLoja::class);
    foreach (array_keys(RegrasDaLoja::REGRAS) as $regra) {
        expect($regras->ligada($empresa, $regra))->toBeFalse();
    }

    $this->artisan("loja:regras {$empresa} --ligar=bloqueio_por_atraso --valor=30")->assertSuccessful();
    $this->artisan("loja:regras {$empresa} --ligar=promocao_no_caixa")->assertSuccessful();
    expect($regras->valor($empresa, 'bloqueio_por_atraso'))->toBe(30)->and($regras->ligada($empresa, 'promocao_no_caixa'))->toBeTrue();
    expect($regras->todas($vizinha))->toBe([]);

    $this->artisan("loja:regras {$empresa} --desligar=promocao_no_caixa")->assertSuccessful();
    expect($regras->todas($empresa))->toBe(['bloqueio_por_atraso' => 30]);
    $this->artisan("loja:regras {$empresa} --ligar=nao_existe")->assertFailed();
    $this->artisan('loja:regras 999999')->assertFailed();
});
