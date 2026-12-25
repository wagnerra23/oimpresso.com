<?php

declare(strict_types=1);

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\Financeiro\Services\LinhaDigitavelValidator;
use Tests\Support\CenarioDoDinheiro;

/**
 * UC-FUNI-37 — ler o PDF do boleto recebido sem IA, e a conta a pagar nascer com o valor da linha digitável. Os números
 * são montados aqui pela regra da FEBRABAN; nenhum é de boleto real.
 *
 * @covers-us US-FIN-104
 */
uses(Tests\TestCase::class, DatabaseTransactions::class, CenarioDoDinheiro::class);

beforeEach(function () {
    $this->travelTo('2031-04-15 10:00:00');
    $this->prepararDinheiro();
});
afterEach(fn () => $this->travelBack());

function lbMod10(string $b): int
{
    $s = 0;
    foreach (array_reverse(str_split($b)) as $i => $d) {
        $s += array_sum(str_split((string) ((int) $d * ($i % 2 === 0 ? 2 : 1))));
    }

    return (10 - $s % 10) % 10;
}

function lbResto11(string $b): int
{
    $s = 0;
    foreach (array_reverse(str_split($b)) as $i => $d) {
        $s += (int) $d * (2 + $i % 8);
    }

    return $s % 11;
}

/** Linha de 47 dígitos, com pontos e espaços como no papel. */
function lbBoleto(int $centavos, string $vencimento): string
{
    $fator = 1000 + (int) \Carbon\CarbonImmutable::parse('2025-02-22')->diffInDays($vencimento);
    $livre = '1234567890123456789012345';
    $sem = '9999'.$fator.str_pad((string) $centavos, 10, '0', STR_PAD_LEFT).$livre;
    $dv = 11 - lbResto11($sem);
    $dv = in_array($dv, [0, 10, 11], true) ? 1 : $dv;
    [$a, $b, $c] = ['9999'.substr($livre, 0, 5), substr($livre, 5, 10), substr($livre, 15, 10)];

    return substr($a, 0, 5).'.'.substr($a, 5).lbMod10($a).' '.substr($b, 0, 5).'.'.substr($b, 5).lbMod10($b).' '.substr($c, 0, 5).'.'.substr($c, 5).lbMod10($c)
        ." {$dv} {$fator}".str_pad((string) $centavos, 10, '0', STR_PAD_LEFT);
}

/** Conta de concessionária: 48 dígitos em 4 blocos. `$tipo` 6 usa um dígito verificador, 8 usa o outro. */
function lbConta(int $centavos, string $tipo): string
{
    $dv = fn (string $b): int => $tipo === '6' ? lbMod10($b) : (lbResto11($b) < 2 ? 0 : (lbResto11($b) === 10 ? 1 : 11 - lbResto11($b)));
    $resto = str_pad((string) $centavos, 11, '0', STR_PAD_LEFT).'0099'.'1234567890123456789012345';
    $barras = '83'.$tipo.$dv('83'.$tipo.$resto).$resto;

    return implode(' ', array_map(fn (string $bl) => $bl.'-'.$dv($bl), str_split($barras, 11)));
}

function lbPdf(string $html): UploadedFile
{
    return UploadedFile::fake()->createWithContent('boleto.pdf', \Barryvdh\DomPDF\Facade\Pdf::loadHTML($html)->output());
}

function lbLer(object $t, UploadedFile $f)
{
    return $t->como()->withHeaders(['Accept' => 'application/json'])->post('/financeiro/unificado/ocr-boleto', ['arquivo' => $f]);
}

it('UC-FUNI-37 · PDF de boleto: valor e vencimento da linha digitável, sem IA, e a conta a pagar nasce com eles', function () {
    config(['services.openai.key' => null]);
    $linha = lbBoleto(123456, '2031-05-20');
    $r = lbLer($this, lbPdf("<p>Beneficiário: Fornecedor Fictício Ltda</p><p>Vencimento 01/01/2030</p><p>{$linha}</p>"))->assertOk()->json('extracted');
    $this->flushHeaders();
    expect((float) $r['valor'])->toBe(1234.56)
        ->and($r['vencimento'])->toBe('2031-05-20')
        ->and($r['beneficiario_nome'])->toContain('Fornecedor Fictício')
        ->and($r['avisos'])->toHaveCount(1); // o vencimento impresso não era o da linha
    Http::assertNothingSent();

    // O que a gaveta envia depois da conferência.
    $this->como()->post('/financeiro/unificado', ['tipo' => 'pagar', 'cliente_descricao' => $r['beneficiario_nome'], 'valor_total' => '1234,56', 'vencimento' => $r['vencimento'],
        'forma_pagamento' => 'boleto', 'observacoes' => 'Linha digitável: '.$r['linha_digitavel']])->assertSessionHasNoErrors();
    $t = DB::table('fin_titulos')->where('business_id', $this->biz)->where('created_by', $this->eu->id)->orderByDesc('id')->first();
    expect((float) $t->valor_total)->toBe(1234.56)->and($t->tipo)->toBe('pagar')->and($t->vencimento)->toBe('2031-05-20');
});

it('UC-FUNI-37 · conta de luz, água ou telefone: 48 dígitos, com os dois tipos de dígito verificador', function (string $tipo) {
    $linha = lbConta(18790, $tipo);
    $r = lbLer($this, lbPdf("<p>Vencimento: 25/04/2031</p><p>{$linha}</p>"))->assertOk()->json('extracted');
    expect((float) $r['valor'])->toBe(187.9)->and($r['vencimento'])->toBe('2031-04-25')->and(strlen((string) $r['codigo_barras']))->toBe(44);

    // Um dígito trocado não passa.
    $digitos = (string) preg_replace('/\D/', '', $linha);
    $digitos[20] = (string) (((int) $digitos[20] + 1) % 10);
    expect(LinhaDigitavelValidator::validar($digitos))->toBeFalse();
})->with(['6', '8']);

it('UC-FUNI-37 · PDF sem a linha em texto ou estragado é recusado com o que fazer', function () {
    expect(lbLer($this, lbPdf('<p>Orçamento de papel 1234</p>'))->assertStatus(422)->json('error'))->toContain('Envie uma imagem');
    expect(lbLer($this, UploadedFile::fake()->createWithContent('x.pdf', "%PDF-1.4\nlixo"))->assertStatus(422)->json('error'))->not->toBeEmpty();
});
