<?php

declare(strict_types=1);

use App\Contracts\Ia\LimiteDeIa;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Financeiro\Services\BoletoOcrService;
use Modules\Financeiro\Services\LinhaDigitavelValidator;

/**
 * US-FIN-098 — valor e vencimento do boleto fotografado saem da linha digitável, não do que a IA leu.
 *
 * Pela rota que a gaveta "Ler boleto pela foto" usa; a resposta da IA é simulada, nada sai para fora.
 *
 * @covers-us US-FIN-098
 */
uses(Tests\TestCase::class, DatabaseTransactions::class);

/** Linha digitável válida (dígitos por campo em módulo 10 e geral em módulo 11) com este fator e valor. */
function blcLinha(int $fator, int $centavos): string
{
    $mod10 = function (string $s): int {
        $soma = 0;
        foreach (array_reverse(str_split($s)) as $i => $d) {
            $p = (int) $d * ($i % 2 === 0 ? 2 : 1);
            $soma += $p > 9 ? $p - 9 : $p;
        }

        return (10 - $soma % 10) % 10;
    };
    [$c1, $c2, $c3] = ['001900000', '0123456789', '0123456789'];
    $fim = sprintf('%04d%010d', $fator, $centavos);
    $soma = 0;
    foreach (array_reverse(str_split('0019'.$fim.substr($c1, 4).$c2.$c3)) as $i => $d) {
        $soma += (int) $d * (2 + $i % 8);
    }
    $dv = 11 - $soma % 11;

    return $c1.$mod10($c1).$c2.$mod10($c2).$c3.$mod10($c3).($dv > 9 ? 1 : $dv).$fim;
}

it('US-FIN-098 · a IA errou o valor e o vencimento: a tela recebe os da linha digitável', function () {
    if (DB::connection()->getDriverName() !== 'mysql') {
        $this->markTestSkipped('Requer MySQL.');
    }
    $this->travelTo('2031-01-05 10:00:00');
    $this->withoutMiddleware(\App\Http\Middleware\VerifyCsrfToken::class);
    $this->actingAs($this->usuarioComPermissoes(['financeiro.dashboard.view', 'financeiro.lancamentos.create', 'financeiro.contas_pagar.view'], $this->seededTenant()));
    config(['services.openai.key' => 'teste']);
    $this->mock(LimiteDeIa::class, fn ($m) => $m->shouldReceive('estado')->andReturn(['conversa_parada' => false]));

    // 1.500,00 na linha; a IA leu 150,00. Vence em 10/01/2031: 22/02/2025 + 2148 dias, fator 1000 + 2148 = 3148.
    $linha = blcLinha(3148, 150000);
    expect(LinhaDigitavelValidator::validar($linha))->toBeTrue();
    Http::fake(['api.openai.com/*' => Http::response(['choices' => [['message' => ['content' => json_encode(['linha_digitavel' => $linha,
        'valor' => 150.0, 'vencimento' => '2031-10-01', 'beneficiario_nome' => 'Fornecedor', 'beneficiario_cnpj' => '1', 'confidence' => 0.3])]]],
        'usage' => ['prompt_tokens' => 1, 'completion_tokens' => 1]])]);
    $foto = UploadedFile::fake()->image('boleto.jpg');

    foreach ([1, 2] as $vez) { // a 2ª vem da leitura guardada
        $r = $this->postJson('/financeiro/unificado/ocr-boleto', ['arquivo' => $foto])->assertOk();
        expect($r->json('extracted.valor'))->toEqual(1500)->and($r->json('extracted.vencimento'))->toBe('2031-01-10')
            ->and($r->json('from_cache'))->toBe($vez === 2);
    }
    Http::assertSentCount(1);
});

it('US-FIN-098 · a leitura guardada antes desta regra também é conferida, e a diferença vira aviso', function () {
    $r = BoletoOcrService::conferirComALinha(['linha_digitavel' => blcLinha(3148, 150000), 'valor' => 150.0, 'vencimento' => '2031-01-10'], CarbonImmutable::parse('2031-01-05'));

    expect($r['valor'])->toBe(1500.0)->and($r['avisos'])->toHaveCount(1)->and($r['avisos'][0])->toContain('valor');
});

it('US-FIN-098 · boleto sem valor ou sem vencimento na linha fica com o que foi lido, e a virada do fator é respeitada', function () {
    $ler = fn (int $fator, int $centavos, string $hoje) => BoletoOcrService::conferirComALinha(
        ['linha_digitavel' => blcLinha($fator, $centavos), 'valor' => 12.5, 'vencimento' => '2020-02-02'], CarbonImmutable::parse($hoje));

    expect($ler(0, 0, '2031-01-05'))->toMatchArray(['valor' => 12.5, 'vencimento' => '2020-02-02', 'avisos' => []])
        // Datas publicadas pela FEBRABAN: 9999 é 21/02/2025 e 1000 recomeça em 22/02/2025.
        ->and($ler(9999, 100, '2025-02-20')['vencimento'])->toBe('2025-02-21')
        ->and($ler(1000, 100, '2025-02-20')['vencimento'])->toBe('2025-02-22')
        ->and($ler(1000, 100, '2000-07-01')['vencimento'])->toBe('2000-07-03');
});
