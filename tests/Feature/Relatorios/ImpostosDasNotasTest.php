<?php

declare(strict_types=1);
// Cobre UC-RIM-08 (resources/js/Pages/Relatorios/Impostos/Index.casos.md).

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\NfeBrasil\Models\NfeEmissao;
use Tests\Support\EstoqueFixture;

/** O relatório de impostos lido das notas. Cada soma tem a conta à mão ao lado. Empresas fictícias 98 e 99 (ADR 0358). */
uses(DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: notas e compras vêm do schema real.');
    }
    Storage::fake('local');
    Storage::fake('nfe_fiscal');
    $this->business = $this->seededTenant();
    $this->biz = (int) $this->business->id;
    $this->outra = (int) $this->seededSupportClientTenant()->id;
    $this->inertia = ['X-Inertia' => 'true', 'X-Requested-With' => 'XMLHttpRequest',
        'X-Inertia-Version' => app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())];
    $this->loja = EstoqueFixture::locationId($this->biz, '-RIN-'.uniqid());
    $this->lojaB = EstoqueFixture::locationId($this->biz, '-RIN-'.uniqid());
    rinEntrar($this, ['tax_report.view', 'access_all_locations']);
});

function rinEntrar($teste, array $permissoes): void
{
    $user = $teste->usuarioComPermissoes($permissoes, $teste->business);
    // A loja vale só quando dada direto à pessoa: `permitted_locations()` não lê a do papel.
    $user->givePermissionTo(array_values(array_filter($permissoes, fn (string $p) => str_starts_with($p, 'location.'))));
    $teste->actingAs($user);
    session(['user.business_id' => $teste->biz, 'user.id' => $user->id, 'business.id' => $teste->biz, 'business.date_format' => 'd/m/Y',
        'business.time_format' => 24, 'business.currency_precision' => 2, 'currency' => ['symbol' => 'R$', 'thousand_separator' => '.', 'decimal_separator' => ',']]);
}

/** @param  array<string, float>  $t  campos do ICMSTot */
function rinXml(int $n, array $t, string $tpNF = '1', string $amb = '1'): string
{
    $tot = implode('', array_map(fn ($c, $v) => "<{$c}>".number_format($v, 2, '.', '')."</{$c}>", array_keys($t), $t));

    return '<nfeProc xmlns="http://www.portalfiscal.inf.br/nfe"><NFe><infNFe Id="NFe'.str_pad((string) $n, 44, '4', STR_PAD_LEFT)."\"><ide><mod>55</mod><serie>1</serie><nNF>{$n}</nNF>"
        ."<dhEmi>2031-06-15T10:00:00-03:00</dhEmi><tpNF>{$tpNF}</tpNF><tpAmb>{$amb}</tpAmb></ide><emit><CNPJ>99888777000199</CNPJ><xNome>FORNECEDOR DE TESTE</xNome></emit>" // pii-allowlist (CNPJ fictício)
        ."<dest><CNPJ>11222333000181</CNPJ><xNome>CLIENTE DE TESTE</xNome></dest><det nItem=\"1\"><prod><cProd>1</cProd><xProd>Item</xProd><CFOP>5102</CFOP><qCom>1</qCom><vProd>1.00</vProd></prod>" // pii-allowlist (CNPJ fictício)
        ."<imposto><ICMS><ICMS00><orig>0</orig><CST>00</CST></ICMS00></ICMS></imposto></det><total><ICMSTot>{$tot}</ICMSTot></total></infNFe></NFe></nfeProc>";
}

function rinTransacao(int $biz, int $loja, string $tipo, string $status, string $data = '2031-06-15 10:00:00'): int
{
    return (int) DB::table('transactions')->insertGetId(['business_id' => $biz, 'location_id' => $loja, 'type' => $tipo, 'status' => $status, 'payment_status' => 'due',
        'transaction_date' => $data, 'total_before_tax' => 1, 'final_total' => 1, 'created_by' => EstoqueFixture::userId($biz), 'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
}

function rinEmitida(int $biz, int $loja, int $n, array $t, array $o = []): void
{
    Storage::disk('nfe_fiscal')->put("rin/{$biz}-{$n}.xml", rinXml($n, $t, $o['tpNF'] ?? '1', $o['amb'] ?? '1'));
    NfeEmissao::withoutGlobalScopes()->create(['business_id' => $biz, 'transaction_id' => rinTransacao($biz, $loja, 'sell', 'final'), 'modelo' => '55', 'serie' => '1', 'numero' => $n, // SUPERADMIN: fixture do teste
        'status' => $o['status'] ?? 'autorizada', 'chave_44' => str_pad((string) $n, 44, '4', STR_PAD_LEFT), 'valor_total' => 1, 'emitido_em' => $o['data'] ?? '2031-06-30 23:30:00',
        'xml_path' => ($o['semXml'] ?? false) ? null : "rin/{$biz}-{$n}.xml"]);
}

function rinCompra(int $biz, int $loja, int $n, array $t, string $status = 'received'): void
{
    Storage::disk('nfe_fiscal')->put("rin/c{$biz}-{$n}.xml", rinXml($n, $t));
    DB::table('nfe_dfe_recebidos')->insert(['business_id' => $biz, 'chave_44' => str_pad((string) $n, 44, '4', STR_PAD_LEFT), 'cnpj_emitente' => '99888777000199', 'nome_emitente' => 'FORNECEDOR DE TESTE', // pii-allowlist (CNPJ fictício)
        'valor_total' => 1, 'data_emissao' => '2031-05-01 10:00:00', 'xml_path' => "rin/c{$biz}-{$n}.xml", 'transaction_id' => rinTransacao($biz, $loja, 'purchase', $status), 'origem' => 'upload',
        'status_manifestacao' => 'pendente', 'created_at' => now(), 'updated_at' => now()]);
}

function rinTela($teste, array $q): array
{
    $r = $teste->flushHeaders()->withHeaders($teste->inertia)->get('/reports/tax-report?'.http_build_query($q + ['start_date' => '2031-06-01', 'end_date' => '2031-06-30']));
    $r->assertOk();

    return $r->json('props');
}

test('UC-RIM-08 [valor] notas emitidas: a soma é a do XML; teste, devolução, cancelada, sem XML e fora do período não somam', function () {
    rinEmitida($this->biz, $this->loja, 910001, ['vNF' => 1132.0, 'vICMS' => 170.0, 'vST' => 130.0, 'vFCPST' => 2.0, 'vPIS' => 6.5, 'vCOFINS' => 30.0]);
    rinEmitida($this->biz, $this->lojaB, 910002, ['vNF' => 105.0, 'vICMS' => 12.0, 'vIPI' => 5.0, 'vICMSUFDest' => 5.0, 'vFCPUFDest' => 2.0]);
    rinEmitida($this->biz, $this->loja, 910003, ['vNF' => 999.0, 'vICMS' => 99.0], ['amb' => '2']);
    rinEmitida($this->biz, $this->loja, 910004, ['vNF' => 999.0, 'vICMS' => 99.0], ['tpNF' => '0']);
    rinEmitida($this->biz, $this->loja, 910005, ['vNF' => 999.0, 'vICMS' => 99.0], ['status' => 'cancelada']);
    rinEmitida($this->biz, $this->loja, 910006, ['vNF' => 999.0, 'vICMS' => 99.0], ['semXml' => true]);
    rinEmitida($this->biz, $this->loja, 910007, ['vNF' => 999.0, 'vICMS' => 99.0], ['data' => '2031-07-01 00:00:00']);
    rinEmitida($this->outra, EstoqueFixture::locationId($this->outra), 910008, ['vNF' => 999.0, 'vICMS' => 99.0]);

    // À mão: 1.132 + 105 = 1.237; ICMS 170 + 12; ST 130 + 2; Difal 5 + 2. Sem aba escolhida, o relatório abre aqui.
    $tela = rinTela($this, []);
    expect($tela['tipo'])->toBe('nota_saida')->and($tela['resumo'])->toBeNull()
        ->and((float) $tela['rodape']['total'])->toBe(1237.0)
        ->and(array_map('floatval', $tela['rodape']['impostos']))->toBe(['icms' => 182.0, 'st' => 132.0, 'difal' => 7.0, 'ipi' => 5.0, 'pis' => 6.5, 'cofins' => 30.0]);
    $porNota = collect($tela['linhas'])->keyBy('referencia');
    expect($porNota->keys()->sort()->values()->all())->toBe(['910001/1', '910002/1', '910003/1', '910004/1', '910006/1'])
        ->and($porNota['910003/1']['aviso'])->toContain('teste')->and($porNota['910004/1']['aviso'])->toContain('devolução')->and($porNota['910006/1']['aviso'])->toContain('XML');

    // Segundo caminho: o arquivo, que lê todas as notas sem paginar.
    $csv = $this->flushHeaders()->get('/reports/tax-details?'.http_build_query(['tela' => 'nova', 'tipo' => 'nota_saida', 'formato' => 'csv', 'start_date' => '2031-06-01', 'end_date' => '2031-06-30']));
    $csv->assertOk();
    expect($csv->streamedContent())->toContain('910001/1')->toContain('1.132,00')->not->toContain('910005');

    expect((float) rinTela($this, ['location_id' => $this->lojaB])['rodape']['total'])->toBe(105.0);
});

test('UC-RIM-08 [T0] notas de compra: só a que virou compra recebida; quem é de uma loja só vê a dela; sem permissão é 403', function () {
    rinCompra($this->biz, $this->loja, 920001, ['vNF' => 500.0, 'vICMS' => 60.0, 'vIPI' => 25.0]);
    rinCompra($this->biz, $this->lojaB, 920002, ['vNF' => 200.0, 'vICMS' => 24.0]);
    rinCompra($this->biz, $this->loja, 920003, ['vNF' => 999.0, 'vICMS' => 99.0], 'pending');
    rinCompra($this->outra, EstoqueFixture::locationId($this->outra), 920004, ['vNF' => 999.0, 'vICMS' => 99.0]);

    $tela = rinTela($this, ['tipo' => 'nota_entrada']);
    expect((float) $tela['rodape']['total'])->toBe(700.0)->and((float) $tela['rodape']['impostos']['icms'])->toBe(84.0)
        ->and((float) $tela['rodape']['impostos']['ipi'])->toBe(25.0)->and($tela['linhas'][0]['contato'])->toBe('FORNECEDOR DE TESTE');

    rinEntrar($this, ['tax_report.view', 'location.'.$this->lojaB]);
    expect((float) rinTela($this, ['tipo' => 'nota_entrada'])['rodape']['total'])->toBe(200.0)
        ->and(rinTela($this, ['tipo' => 'nota_entrada', 'location_id' => $this->loja])['linhas'])->toBe([]);

    rinEntrar($this, ['access_all_locations']);
    $this->flushHeaders()->withHeaders($this->inertia)->get('/reports/tax-report?tipo=nota_entrada')->assertForbidden();
});
