<?php

declare(strict_types=1);

// @covers-us US-FISCAL-008 — o ICMS devido aqui na compra de fornecedor de outro estado.

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Fiscal\Services\DifalDaCompra;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/** Empresas fictícias 98 (a da sessão, em SC) e 99 (a vizinha). Só calcula: nada é pago nem gravado. */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: notas recebidas e tabela de ICMS por estado.');
    }
    Storage::fake('nfe_fiscal');
    $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
    $this->biz = (int) $this->seededTenant()->id;
    $this->outra = (int) $this->seededSupportClientTenant()->id;
    DB::table('business_locations')->whereIn('business_id', [$this->biz, $this->outra])->update(['state' => 'SC']);
    DB::table('nfe_icms_uf')->where('business_id', $this->biz)->delete();
    DB::table('nfe_icms_uf')->insert(['business_id' => $this->biz, 'uf_origem' => 'PR', 'uf_destino' => 'SC', 'aliquota_interestadual' => 0.12, 'aliquota_interna' => 0.17, 'created_at' => now(), 'updated_at' => now()]);
    DB::table('nfe_business_configs')->updateOrInsert(['business_id' => $this->biz], ['regime' => 'simples', 'tributacao_default' => '{}', 'created_at' => now(), 'updated_at' => now()]);
});

/** Nota de um fornecedor do estado (código do IBGE), com os itens dados: [imposto do ICMS, valor, IPI]. */
function dcNota(int $biz, string $cuf, array $itens): int
{
    $det = '';
    foreach ($itens as $k => [$icms, $valor, $ipi]) {
        $det .= '<det nItem="' . ($k + 1) . "\"><prod><cProd>{$k}</cProd><xProd>Item {$k}</xProd><CFOP>6102</CFOP><uCom>UN</uCom><qCom>1</qCom><vProd>{$valor}</vProd></prod><imposto><ICMS>{$icms}</ICMS>"
            . ($ipi === '' ? '' : "<IPI><IPITrib><CST>50</CST><vIPI>{$ipi}</vIPI></IPITrib></IPI>") . '</imposto></det>';
    }
    $chave = $cuf . str_pad((string) random_int(1, 999999999), 42, '3', STR_PAD_LEFT);
    Storage::disk('nfe_fiscal')->put("dc/{$chave}.xml", "<nfeProc><NFe><infNFe Id=\"NFe{$chave}\"><ide><tpNF>1</tpNF><dhEmi>2026-12-08T10:00:00-03:00</dhEmi></ide><emit><CNPJ>99888777000199</CNPJ></emit>{$det}<total><ICMSTot><vNF>1</vNF></ICMSTot></total></infNFe></NFe></nfeProc>"); // pii-allowlist (CNPJ fictício)

    return (int) DB::table('nfe_dfe_recebidos')->insertGetId(['business_id' => $biz, 'chave_44' => $chave, 'cnpj_emitente' => '99888777000199', 'nome_emitente' => 'FORNECEDOR DE TESTE', // pii-allowlist (CNPJ fictício)
        'valor_total' => 1, 'data_emissao' => '2026-12-08 10:00:00', 'xml_path' => "dc/{$chave}.xml", 'origem' => 'upload', 'status_manifestacao' => 'pendente', 'created_at' => now(), 'updated_at' => now()]);
}

const DC_ITENS = [
    ['<ICMS00><orig>0</orig><CST>00</CST><vBC>1000.00</vBC><pICMS>12.00</pICMS><vICMS>120.00</vICMS></ICMS00>', '1000.00', ''],
    ['<ICMS00><orig>1</orig><CST>00</CST><vBC>500.00</vBC><pICMS>4.00</pICMS><vICMS>20.00</vICMS></ICMS00>', '500.00', '50.00'],
    ['<ICMS60><orig>0</orig><CST>60</CST></ICMS60>', '300.00', ''],
    ['<ICMSSN102><orig>0</orig><CSOSN>102</CSOSN></ICMSSN102>', '100.00', ''],
];

it('UC-FDFE-23 · a diferença de ICMS da compra de outro estado, item por item, conferida à mão', function () {
    // Alíquota daqui 17%. Uso próprio, com o imposto por dentro:
    //  item 0: 1000 a 12% → (1000 − 120) ÷ 0,83 = 1060,24 × 17% = 180,24 − 120 = 60,24. Revenda no Simples: 1000 × 5% = 50.
    //  item 1: importado, 500 + 50 de IPI a 4% → (550 − 22) ÷ 0,83 = 636,14 × 17% = 108,14 − 22 = 86,14. Revenda, sem o IPI: 500 × 13% = 65.
    //  item 2: já veio com substituição → nada.
    //  item 3: fornecedor do Simples não destaca; vale a tabela, 12% → (100 − 12) ÷ 0,83 = 106,02 × 17% = 18,02 − 12 = 6,02. Revenda: 5.
    $svc = app(DifalDaCompra::class);
    $id = dcNota($this->biz, '41', DC_ITENS);
    $r = $svc->daNota($this->biz, $id);
    expect(array_column($r['itens'], 'uso'))->toBe([60.24, 86.14, 0, 6.02])->and(array_column($r['itens'], 'revenda'))->toBe([50, 65, 0, 5])
        ->and($r['uso'])->toBe(152.4)->and($r['revenda'])->toEqual(120)->and($r['itens'][2]['motivo'])->toContain('substituição')->and($r['uf_origem'])->toBe('PR');

    // Estado que cobra só a diferença de alíquota: 50 + 550 × 13% = 71,50 + 5.
    FuncoesDoFiscal::definir($this->biz, [], ['difal_compra_base' => 'unica']);
    expect($svc->daNota($this->biz, $id)['uso'])->toBe(126.5);

    // No regime normal, a revenda se acerta na venda.
    DB::table('nfe_business_configs')->where('business_id', $this->biz)->update(['regime' => 'lucro_presumido']);
    expect($svc->daNota($this->biz, $id)['revenda'])->toEqual(0);
});

it('UC-FDFE-24 · a conta nasce desligada, é só da própria empresa e diz o que falta', function () {
    $minha = dcNota($this->biz, '41', DC_ITENS);
    $this->actingAs($this->usuarioComPermissoes(['fiscal.access', 'fiscal.dfe.manage']))->withSession(['business.id' => $this->biz, 'user.business_id' => $this->biz]);
    $this->getJson("/fiscal/dfe/{$minha}/difal")->assertNotFound();
    FuncoesDoFiscal::definir($this->biz, ['difal_compra']);
    $contas = fn (): array => [DB::table('transactions')->where('business_id', $this->biz)->count(), DB::table('fin_titulos')->where('business_id', $this->biz)->count()];
    $antes = $contas();
    $this->getJson("/fiscal/dfe/{$minha}/difal")->assertOk()->assertJsonPath('uso', 152.4);
    expect($contas())->toBe($antes); // é estimativa: nenhuma conta a pagar nasce daqui
    $this->getJson('/fiscal/dfe/' . dcNota($this->outra, '41', DC_ITENS) . '/difal')->assertNotFound();
    $this->getJson('/fiscal/dfe/' . dcNota($this->biz, '42', DC_ITENS) . '/difal')->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'mesmo estado'));
    $this->getJson('/fiscal/dfe/' . dcNota($this->biz, '35', DC_ITENS) . '/difal')->assertStatus(422)->assertJsonPath('message', fn ($m) => str_contains($m, 'Quem informa é o contador'));

    $this->actingAs($this->usuarioComPermissoes(['fiscal.access']))->getJson("/fiscal/dfe/{$minha}/difal")->assertForbidden();
});
