<?php

declare(strict_types=1);

// @covers-us US-FISCAL-016 — EFD-Contribuições do Lucro Presumido, lida das notas autorizadas.

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Fiscal\Services\SpedContribuicoesService;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/** REGRA MESTRE DE VALOR: a conta à mão está ao lado de cada número. Empresas fictícias 98 e 99; nada é transmitido. */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: notas e NFS-e vêm do schema real.');
    }
    Storage::fake('local');
    Storage::fake('nfe_fiscal');
    $this->withoutMiddleware(\Illuminate\Routing\Middleware\ThrottleRequests::class);
    $this->biz = (int) $this->seededTenant()->id;
    $this->outra = (int) $this->seededSupportClientTenant()->id;
    $this->travelTo('2026-12-10 10:00:00');
    DB::table('nfe_emissoes')->whereIn('business_id', [$this->biz, $this->outra])->delete();
    DB::table('nfse_emissoes')->whereIn('business_id', [$this->biz, $this->outra])->delete();
    DB::table('transactions')->where('business_id', $this->biz)->where('type', 'sell')->whereBetween('transaction_date', ['2026-11-01', '2026-11-30 23:59:59'])->delete();
    DB::table('business')->where('id', $this->biz)->update(['cnpj' => '11222333000181', 'ie' => '251040852', 'razao_social' => 'EMPRESA DE TESTE LTDA']); // pii-allowlist (documento fictício)
    DB::table('business_locations')->where('business_id', $this->biz)->update(['state' => 'SC']);
    DB::table('nfe_business_configs')->updateOrInsert(['business_id' => $this->biz], ['regime' => 'lucro_presumido', 'tributacao_default' => '{}', 'created_at' => now(), 'updated_at' => now()]);
    DB::table('nfse_provider_configs')->updateOrInsert(['business_id' => $this->biz], ['ambiente' => 'producao', 'municipio_codigo_ibge' => '4218707', 'created_at' => now(), 'updated_at' => now()]);
});

/** @param list<array{cfop:string,valor:float,icms:float,cst:string}> $itens base do PIS = valor menos o ICMS, como a emissão grava */
function sctNota(int $biz, int $n, array $itens, string $modelo = '55', string $tpNF = '1', string $status = 'autorizada'): void
{
    $m = fn (float $v): string => number_format($v, 2, '.', '');
    $det = '';
    $t = ['vProd' => 0.0, 'vICMS' => 0.0, 'vPIS' => 0.0, 'vCOFINS' => 0.0];
    foreach ($itens as $k => $i) {
        $bc = $i['valor'] - $i['icms'];
        $com = $i['cst'] === '01';
        [$pis, $cofins] = $com ? [round($bc * 0.0065, 2), round($bc * 0.03, 2)] : [0.0, 0.0];
        $grupo = fn (string $nome, string $aliq, float $v): string => $com
            ? "<{$nome}><{$nome}Aliq><CST>01</CST><vBC>{$m($bc)}</vBC><p{$nome}>{$aliq}</p{$nome}><v{$nome}>{$m($v)}</v{$nome}></{$nome}Aliq></{$nome}>" : "<{$nome}><{$nome}NT><CST>{$i['cst']}</CST></{$nome}NT></{$nome}>";
        $det .= '<det nItem="' . ($k + 1) . "\"><prod><cProd>P{$k}</cProd><xProd>Item {$k}</xProd><NCM>39206219</NCM><CFOP>{$i['cfop']}</CFOP><uCom>UN</uCom><qCom>1.0000</qCom><vProd>{$m($i['valor'])}</vProd></prod>"
            . "<imposto><ICMS><ICMS00><orig>0</orig><CST>00</CST><vBC>{$m($i['valor'])}</vBC><pICMS>17.00</pICMS><vICMS>{$m($i['icms'])}</vICMS></ICMS00></ICMS>{$grupo('PIS', '0.6500', $pis)}{$grupo('COFINS', '3.0000', $cofins)}</imposto></det>";
        $t = ['vProd' => $t['vProd'] + $i['valor'], 'vICMS' => $t['vICMS'] + $i['icms'], 'vPIS' => $t['vPIS'] + $pis, 'vCOFINS' => $t['vCOFINS'] + $cofins];
    }
    $chave = str_pad((string) $n, 44, '5', STR_PAD_LEFT);
    $dest = $modelo === '55' ? '<dest><CNPJ>99888777000199</CNPJ><xNome>CLIENTE DE TESTE</xNome><enderDest><cMun>4218707</cMun><UF>SC</UF></enderDest></dest>' : ''; // pii-allowlist (documento fictício)
    $total = "<vNF>{$m($t['vProd'])}</vNF>" . implode('', array_map(fn ($c, $v) => "<{$c}>{$m($v)}</{$c}>", array_keys($t), $t));
    Storage::disk('nfe_fiscal')->put("sct/{$biz}-{$n}.xml", "<nfeProc xmlns=\"http://www.portalfiscal.inf.br/nfe\"><NFe><infNFe Id=\"NFe{$chave}\"><ide><mod>{$modelo}</mod><serie>1</serie><nNF>{$n}</nNF><dhEmi>2026-11-15T10:00:00-03:00</dhEmi>"
        . "<tpNF>{$tpNF}</tpNF><tpAmb>1</tpAmb></ide><emit><CNPJ>11222333000181</CNPJ><enderEmit><cMun>4218707</cMun><UF>SC</UF></enderEmit></emit>{$dest}{$det}<total><ICMSTot>{$total}</ICMSTot></total></infNFe></NFe></nfeProc>"); // pii-allowlist (documento fictício)
    NfeEmissao::withoutGlobalScopes()->create(['business_id' => $biz, 'modelo' => $modelo, 'serie' => '1', 'numero' => $n, 'status' => $status, 'chave_44' => $chave, 'valor_total' => 1,
        'emitido_em' => '2026-11-15 10:00:00', 'xml_path' => "sct/{$biz}-{$n}.xml"]);
}

function sctServico(int $biz, int $n, float $valor, array $o = []): void
{
    DB::table('nfse_emissoes')->insert($o + ['business_id' => $biz, 'numero' => (string) $n, 'serie' => '1', 'rps_numero' => (string) $n, 'competencia' => '2026-11-20', 'tomador_cnpj' => '99888777000199', // pii-allowlist (documento fictício)
        'tomador_nome' => 'CLIENTE DE TESTE', 'tomador_municipio_ibge' => '4218707', 'lc116_codigo' => '24.01', 'descricao' => 'Placa', 'valor_servicos' => $valor, 'valor_base_calculo' => $valor, 'aliquota_iss' => 0.02,
        'municipio_codigo_ibge' => '4218707', 'valor_iss' => round($valor * 0.02, 2), 'status' => 'emitida', 'provider_codigo_verificacao' => "V{$n}", 'idempotency_key' => "sct-{$biz}-{$n}", 'created_at' => '2026-11-20 09:00:00', 'updated_at' => now()]);
}

it('UC-FSPED-26 · produto, balcão e serviço entram, e o PIS e a Cofins do mês batem com a conta à mão', function () {
    sctNota($this->biz, 1, [['cfop' => '5102', 'valor' => 1000, 'icms' => 170, 'cst' => '01'], ['cfop' => '5102', 'valor' => 200, 'icms' => 34, 'cst' => '06']]);
    sctNota($this->biz, 2, [['cfop' => '5102', 'valor' => 60, 'icms' => 10.20, 'cst' => '01'], ['cfop' => '5102', 'valor' => 40, 'icms' => 6.80, 'cst' => '01']], '65');
    sctNota($this->biz, 3, [['cfop' => '5102', 'valor' => 9999, 'icms' => 0, 'cst' => '01']], '55', '1', 'cancelada');
    sctNota($this->biz, 4, [['cfop' => '1202', 'valor' => 100, 'icms' => 17, 'cst' => '01']], '55', '0');
    sctServico($this->biz, 7, 500, ['valor_ret_pis' => 3.25, 'valor_ret_cofins' => 15]);
    sctServico($this->biz, 8, 7000, ['status' => 'cancelada']);
    sctNota($this->outra, 5, [['cfop' => '5102', 'valor' => 5000, 'icms' => 0, 'cst' => '01']]);
    sctServico($this->outra, 9, 5000);

    $s = app(SpedContribuicoesService::class);
    $txt = $s->gerar($this->biz, 2026, 11);

    // Base do mês: 1.000 - 170, mais 100 - 17 do balcão, mais 500 do serviço = 1.413,00. PIS 0,65% = 9,18; Cofins 3% = 42,39.
    expect($txt)->toContain("|0110|2||1|9|\r\n")
        ->toContain("|M200|0,00|0,00|0,00|0,00|0,00|0,00|0,00|9,18|0,00|0,00|9,18|9,18|\r\n")
        ->toContain("|M205|12|810902|9,18|\r\n")
        ->toContain("|M210|51|1600,00|1413,00|0,00|0,00|1413,00|0,6500|||9,18|0,00|0,00|0,00|0,00|9,18|\r\n")
        ->toContain("|M605|12|217201|42,39|\r\n")
        ->toContain("|M610|51|1600,00|1413,00|0,00|0,00|1413,00|3,0000|||42,39|0,00|0,00|0,00|0,00|42,39|\r\n")
        // O produto com alíquota zero é receita sem contribuição.
        ->toContain("|M400|06|200,00|||\r\n")->toContain("|M800|06|200,00|||\r\n")
        // Nota de produto item a item; balcão numa linha só: 100,00 e base 83,00, PIS 0,32 + 0,22.
        ->toContain('|C170|1|P0||1,00000|UN|1000,00|0,00|0|000|5102||1000,00|17,00|170,00|')
        ->toContain("|01|830,00|0,6500|||5,40|01|830,00|3,0000|||24,90||\r\n")
        ->toContain("|C175|5102|100,00|0,00|01|83,00|0,6500|||0,54|01|83,00|3,0000|||2,49|||\r\n")
        ->toContain('|A100|1|0|P-99888777000199|00|1||7|V7|20112026|20112026|500,00|1|0,00|500,00|3,25|500,00|15,00|3,25|15,00|10,00|') // pii-allowlist (documento fictício)
        ->toContain("|A100|1|0||02|1||8||||||||||||||\r\n");
    expect($txt)->not->toContain('9999,00')->not->toContain('5000,00')->not->toContain('7000,00');
    expect($s->resumo())->toBe(['receita' => 180000, 'pis' => 918, 'cofins' => 4239]);
    expect(implode("\n", $s->pendencias()))->toContain('Devolução 4')->toContain('retiveram 18,25')->toContain('situação 06')->toContain('Falta o contador');

    // Todo registro tem o tamanho do leiaute, e os contadores fecham com o que foi escrito.
    $tamanhos = ['0000' => 14, '0100' => 14, '0110' => 5, '0140' => 9, '0150' => 13, '0190' => 3, '0200' => 12, 'A010' => 2, 'A100' => 21, 'A170' => 18, 'C010' => 3, 'C100' => 29, 'C170' => 37, 'C175' => 18,
        'M200' => 13, 'M205' => 4, 'M210' => 16, 'M400' => 5, 'M410' => 5, 'M600' => 13, 'M605' => 4, 'M610' => 16, 'M800' => 5, 'M810' => 5];
    $linhas = array_filter(explode("\r\n", $txt));
    $porRegistro = [];
    foreach ($linhas as $l) {
        $c = explode('|', trim($l, "\r\n"));
        $porRegistro[$c[1]] = ($porRegistro[$c[1]] ?? 0) + 1;
        if (isset($tamanhos[$c[1]])) {
            expect(count($c) - 2)->toBe($tamanhos[$c[1]], "registro {$c[1]}");
        }
    }
    foreach (array_diff_key($porRegistro, ['9900' => 1]) as $reg => $q) {
        expect($txt)->toContain("|9900|{$reg}|{$q}|\r\n");
    }
    foreach (['A', 'C', 'M', '0'] as $b) {
        $no = count(array_filter($linhas, fn (string $l): bool => $l[1] === $b));
        expect($txt)->toContain("|{$b}990|{$no}|\r\n");
    }
    expect($txt)->toContain('|9999|' . count($linhas) . "|\r\n");
});

it('UC-FSPED-27 · nasce desligado, é só do Lucro Presumido e diz o motivo quando não serve', function () {
    sctNota($this->biz, 1, [['cfop' => '5102', 'valor' => 1000, 'icms' => 170, 'cst' => '01']]);
    $this->actingAs($this->usuarioComPermissoes(['fiscal.access', 'fiscal.sped.export']))->withSession(['business.id' => $this->biz, 'user.business_id' => $this->biz]);
    $url = '/fiscal/sped/contribuicoes/2026/11';
    $this->get($url)->assertNotFound();

    FuncoesDoFiscal::definir($this->biz, ['sped_contribuicoes'], []);
    expect($this->get($url)->assertOk()->getContent())->toContain('|M205|12|810902|5,40|'); // 830,00 × 0,65% = 5,395
    $this->getJson("{$url}?resumo=1")->assertOk()->assertJson(['receita' => 1000, 'pis' => 5.4, 'cofins' => 24.9]);

    foreach (['lucro_real' => 'créditos das compras', 'simples' => 'não entregam'] as $regime => $motivo) {
        DB::table('nfe_business_configs')->where('business_id', $this->biz)->update(['regime' => $regime]);
        expect($this->getJson($url)->assertStatus(422)->json('message'))->toContain($motivo);
    }
    DB::table('nfe_business_configs')->where('business_id', $this->biz)->update(['regime' => 'lucro_presumido']);
    $this->travelTo('2027-04-10 10:00:00');
    expect($this->getJson('/fiscal/sped/contribuicoes/2027/3')->assertStatus(422)->json('message'))->toContain('a CBS ficou no lugar');

    // Quem não tem a permissão do SPED não baixa.
    $this->actingAs($this->usuarioComPermissoes(['fiscal.access']));
    $this->get($url)->assertForbidden();
});
