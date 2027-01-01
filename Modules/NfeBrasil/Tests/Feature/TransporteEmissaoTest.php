<?php

declare(strict_types=1);

// @covers-us US-FISCAL-029 — MDF-e e CT-e transmitidos (homologação), encerrados e cancelados; CT-e do frete.
// Contrato: resources/js/Pages/Fiscal/Transporte.casos.md — UC-FTX-20..28.

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\NfeBrasil\Models\NfeCte;
use Modules\NfeBrasil\Models\NfeCteRecebido;
use Modules\NfeBrasil\Models\NfeMdfe;
use Modules\NfeBrasil\Services\Transporte\CteDoFrete;
use Modules\NfeBrasil\Services\Transporte\CteEmissao;
use Modules\NfeBrasil\Services\Transporte\MdfeEmissao;
use Modules\NfeBrasil\Services\Transporte\TransporteRascunhoService;
use Modules\NfeBrasil\Tests\Support\SefazDoTransporte;
use Tests\Support\EstoqueFixture;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/** Tenant 98, 99 como vizinho. A SEFAZ é simulada; montagem, assinatura e XSD são os de verdade. */
beforeEach(function () {
    if (DB::getDriverName() !== 'mysql' || ! Schema::hasTable('nfe_cte_recebidos') || ! EstoqueFixture::schemaReady()) {
        $this->markTestSkipped('precisa do schema MySQL com as tabelas de transporte');
    }
    $this->biz = (int) $this->seededTenant()->id;
    $this->viz = (int) $this->seededSupportClientTenant()->id;
    $tubarao = (int) (DB::table('cities')->value('id') ?? DB::table('cities')->insertGetId(['nome' => 'Tubarao', 'uf' => 'SC', 'business_id' => $this->biz]));
    DB::table('cidades')->updateOrInsert(['id' => $tubarao], ['descricao' => 'Tubarão', 'uf' => 'SC', 'officeimpresso_codigo' => 4218707, 'business_id' => $this->biz, 'deleted_at' => null]);
    SefazDoTransporte::cidade($this->biz, 'Curitiba', 'PR', 4106902);
    SefazDoTransporte::cidade($this->biz, 'Londrina', 'PR', 4113700);
    DB::table('business')->where('id', $this->biz)->update(['cnpj' => '11222333000181', 'ie' => '251234560', 'razao_social' => 'TRANSPORTE TESTE LTDA', 'rua' => 'RUA A', 'numero' => '10',
        'bairro' => 'CENTRO', 'cep' => '88701000', 'cidade_id' => $tubarao, 'regime' => 1, 'ambiente' => 1]);
    DB::table('business_locations')->where('business_id', $this->biz)->update(['state' => 'SC']);
    $this->sefaz = new SefazDoTransporte();
});

afterEach(fn () => Carbon::setTestNow());

/** @param list<int> $notas @param array<string, mixed> $extra */
function txeMdfe(int $biz, array $notas, array $extra = []): NfeMdfe
{
    return (new TransporteRascunhoService())->criarMdfe($biz, $extra + ['uf_carregamento' => 'SC', 'municipio_carregamento' => 'Tubarao', 'ufs_percurso' => ['SC'], 'uf_descarregamento' => 'PR',
        'placa' => 'ABC1D23', 'tara_kg' => 3100, 'condutor_nome' => 'José & Filho', 'condutor_cpf' => '529.982.247-25', 'peso_bruto_kg' => 412.5, 'tipo_rodado' => '05', 'tipo_carroceria' => '02'], $notas); // pii-allowlist (documento fictício)
}

function txeContato(int $biz, string $uf, string $cidade, string $doc, string $ie): int
{
    DB::table('contacts')->updateOrInsert(['business_id' => $biz, 'tax_number' => $doc], ['type' => 'customer', 'name' => 'Parte ' . $uf, 'ie' => $ie, 'state' => $uf, 'city' => $cidade,
        'address_line_1' => 'RUA B', 'neighborhood' => 'CENTRO', 'zip_code' => '80010000', 'created_by' => EstoqueFixture::userId($biz), 'created_at' => now(), 'updated_at' => now()]);

    return (int) DB::table('contacts')->where('business_id', $biz)->where('tax_number', $doc)->value('id');
}

/** @param array<string, mixed> $extra */
function txeCte(int $biz, array $extra = []): NfeCte
{
    return (new TransporteRascunhoService())->criarCte($biz, $extra + ['tomador' => 'remetente', 'remetente_contact_id' => txeContato($biz, 'SC', 'Tubarão', '11222333000181', '251234560'),
        'destinatario_contact_id' => txeContato($biz, 'PR', 'Curitiba', '11444777000161', '9012345600'), 'cfop' => '6353', 'municipio_inicio' => 'Tubarão', 'municipio_fim' => 'Curitiba',
        'produto_predominante' => 'Material gráfico', 'valor_carga' => '5000.00', 'rntrc' => '12345678', 'peso_kg' => '100.5', 'valor_prestacao' => '1000.00', 'cst_icms' => '00', 'aliquota_icms' => '12.00',
        'chave_nfe_44' => null]);
}

function txeTag(string $xml, string $tag, int $i = 0): ?string
{
    $d = new DOMDocument();
    $d->loadXML($xml);

    return $d->getElementsByTagName($tag)->item($i)?->textContent;
}

it('UC-FTX-20 · o MDF-e sai das notas, confere no leiaute oficial e volta autorizado, só na homologação', function () {
    $a = SefazDoTransporte::nota($this->biz, 'Curitiba', 'PR', 4106902, '1000.10');
    $b = SefazDoTransporte::nota($this->biz, 'Curitiba', 'PR', 4106902, '200.20', '<entrega><cMun>4113700</cMun><xMun>LONDRINA</xMun><UF>PR</UF></entrega>');
    $doc = app(MdfeEmissao::class)->transmitir($this->biz, txeMdfe($this->biz, [$a->id, $b->id])->id);

    expect($doc->status)->toBe('autorizado')->and($doc->protocolo)->toBe('942260000000001')->and($doc->serie)->toBe('800')->and($doc->numero)->toBe(1)
        ->and($doc->ambiente)->toBe(2)->and($doc->valor_carga)->toEqual('1200.30')->and($doc->emitido_em)->not->toBeNull();
    // A empresa emite NF-e em produção, e mesmo assim o MDF-e foi para o teste.
    expect($this->sefaz->configs[0]['tpAmb'])->toBe(2)->and($this->sefaz->enviados[0][0])->toContain('homologacao');
    $xml = $this->sefaz->xml();
    expect(txeTag($xml, 'tpEmit'))->toBe('2')->and(txeTag($xml, 'vCarga'))->toBe('1200.30')->and(txeTag($xml, 'qCarga'))->toBe('412.5000')->and(txeTag($xml, 'qNFe'))->toBe('2')
        ->and(txeTag($xml, 'cMunCarrega'))->toBe('4218707')->and(txeTag($xml, 'cMunDescarga'))->toBe('4106902')->and(txeTag($xml, 'cMunDescarga', 1))->toBe('4113700')
        ->and(txeTag($xml, 'CPF'))->toBe('52998224725')->and(txeTag($xml, 'chNFe'))->toBe($a->chave_44)->and($xml)->not->toContain('<infPercurso>')->not->toContain('<prodPred>');
    $guardado = Storage::disk('nfe_fiscal')->get($doc->xml_path);
    expect($guardado)->toContain('<mdfeProc')->toContain($doc->chave_44)->toContain('942260000000001');

    $outro = app(MdfeEmissao::class)->transmitir($this->biz, txeMdfe($this->biz, [SefazDoTransporte::nota($this->biz, 'Curitiba', 'PR', 4106902, '10.00')->id])->id);
    expect($outro->numero)->toBe(2);
});

it('UC-FTX-21 · sem resposta da SEFAZ, a próxima tentativa pergunta antes e não manda duas vezes', function () {
    $doc = txeMdfe($this->biz, [SefazDoTransporte::nota($this->biz, 'Curitiba', 'PR', 4106902, '10.00')->id]);
    $svc = app(MdfeEmissao::class);
    $this->sefaz->respostas = [new RuntimeException('timeout')];
    expect(fn () => $svc->transmitir($this->biz, $doc->id))->toThrow(RuntimeException::class, 'não respondeu');
    $doc->refresh();
    expect($doc->status)->toBe('rascunho')->and($doc->chave_44)->toHaveLength(44);

    // A SEFAZ tinha recebido: a consulta autoriza, sem segundo envio.
    preg_match('#<DigestValue>([^<]+)#', Storage::disk('nfe_fiscal')->get($doc->xml_path), $d);
    $this->sefaz->respostas = [SefazDoTransporte::protocolo('MDFe', $doc->chave_44, '100', 'Autorizado', $d[1])];
    expect($svc->transmitir($this->biz, $doc->id)->status)->toBe('autorizado')->and($this->sefaz->enviados)->toHaveCount(2)
        ->and($this->sefaz->enviados[1][1])->toContain('consSitMDFe');

    // A SEFAZ não tinha recebido: vai o mesmo XML, com a mesma chave.
    $outro = txeMdfe($this->biz, [SefazDoTransporte::nota($this->biz, 'Curitiba', 'PR', 4106902, '10.00')->id]);
    $this->sefaz->respostas = [new RuntimeException('timeout'), SefazDoTransporte::semProtocolo('MDFe', '217', 'MDF-e nao consta'), 'ok'];
    expect(fn () => $svc->transmitir($this->biz, $outro->id))->toThrow(RuntimeException::class);
    $chave = $outro->refresh()->chave_44;
    expect($svc->transmitir($this->biz, $outro->id)->chave_44)->toBe($chave)->and($outro->refresh()->status)->toBe('autorizado');
});

it('UC-FTX-22 · recusado pela SEFAZ guarda o motivo e sai de novo com o mesmo número', function () {
    $doc = txeMdfe($this->biz, [SefazDoTransporte::nota($this->biz, 'Curitiba', 'PR', 4106902, '10.00')->id]);
    $this->sefaz->respostas = [SefazDoTransporte::protocolo('MDFe', str_repeat('1', 44), '611', 'Existe MDF-e nao encerrado para esta placa')];
    $r = app(MdfeEmissao::class)->transmitir($this->biz, $doc->id);
    expect($r->status)->toBe('rejeitado')->and($r->cstat)->toBe('611')->and($r->motivo)->toContain('nao encerrado')->and($r->chave_44)->toBeNull();

    $r = app(MdfeEmissao::class)->transmitir($this->biz, $doc->id);
    expect($r->status)->toBe('autorizado')->and($r->numero)->toBe(1);
    expect(fn () => app(MdfeEmissao::class)->transmitir($this->biz, $doc->id))->toThrow(RuntimeException::class, 'não pode ser transmitido');
});

it('UC-FTX-23 · nada é enviado quando falta dado, o destino é de outro estado ou o documento é de outra empresa', function () {
    $svc = app(MdfeEmissao::class);
    $pr = SefazDoTransporte::nota($this->biz, 'Curitiba', 'PR', 4106902, '10.00');
    $sp = SefazDoTransporte::nota($this->biz, 'Santos', 'SP', 3548500, '10.00');
    $semCpf = txeMdfe($this->biz, [$pr->id], ['condutor_cpf' => null]);
    expect(fn () => $svc->transmitir($this->biz, $semCpf->id))->toThrow(RuntimeException::class, 'CPF do condutor');
    $semCpf->delete();
    $misto = txeMdfe($this->biz, [$pr->id, $sp->id]);
    expect(fn () => $svc->transmitir($this->biz, $misto->id))->toThrow(RuntimeException::class, 'por estado de destino')
        ->and(fn () => $svc->transmitir($this->viz, $misto->id))->toThrow(RuntimeException::class, 'não encontrado nesta empresa');
    $misto->delete();
    $cidade = txeMdfe($this->biz, [$pr->id], ['municipio_carregamento' => 'Cidade Que Nao Existe']);
    expect(fn () => $svc->transmitir($this->biz, $cidade->id))->toThrow(RuntimeException::class, 'tabela do IBGE')->and($this->sefaz->enviados)->toBe([]);
});

it('UC-FTX-24 · encerrar, trocar o condutor e cancelar no prazo de 24 horas', function () {
    $svc = app(MdfeEmissao::class);
    $novo = fn () => $svc->transmitir($this->biz, txeMdfe($this->biz, [SefazDoTransporte::nota($this->biz, 'Curitiba', 'PR', 4106902, '10.00')->id])->id);
    $doc = $novo();
    $svc->incluirCondutor($this->biz, $doc->id, 'Maria', '529.982.247-25', 1); // pii-allowlist (documento fictício)
    expect($this->sefaz->xml())->toContain('<tpEvento>110114</tpEvento>')->toContain('<xNome>Maria</xNome><CPF>52998224725</CPF>');
    expect($svc->incluirCondutor($this->biz, $doc->id, 'João', '52998224725', 1)->sequencia)->toBe(2);

    // A SEFAZ recusa: fica registrado e o documento continua como estava.
    $this->sefaz->respostas = [SefazDoTransporte::evento('MDFe', $doc->chave_44, '609', 'MDF-e ja encerrado')];
    expect(fn () => $svc->encerrar($this->biz, $doc->id))->toThrow(RuntimeException::class, 'ja encerrado')->and($doc->refresh()->status)->toBe('autorizado');
    $svc->encerrar($this->biz, $doc->id);
    expect($doc->refresh()->status)->toBe('encerrado')->and($doc->encerrado_em)->not->toBeNull()
        ->and($this->sefaz->xml())->toContain('<cUF>41</cUF><cMun>4106902</cMun>');
    expect(DB::table('nfe_transporte_eventos')->where('documento_id', $doc->id)->where('documento', 'mdfe')->pluck('aceito')->map(fn ($a) => (bool) $a)->all())->toBe([true, true, false, true]);

    $outro = $novo();
    expect(fn () => $svc->cancelar($this->biz, $outro->id, 'curto'))->toThrow(RuntimeException::class, '15 letras');
    expect($svc->cancelar($this->biz, $outro->id, 'Carga cancelada pelo cliente')->status)->toBe('cancelado')->and($this->sefaz->xml())->toContain('<nProt>942260000000001</nProt>');

    $velho = $novo();
    Carbon::setTestNow(now()->addHours(25));
    expect(fn () => $svc->cancelar($this->biz, $velho->id, 'Carga cancelada pelo cliente'))->toThrow(RuntimeException::class, '24 horas');
});

it('UC-FTX-25 · o CT-e do Simples sai sem destaque, confere no leiaute oficial e cancela em até 168 horas', function () {
    $doc = app(CteEmissao::class)->transmitir($this->biz, txeCte($this->biz, ['cst_icms' => null, 'aliquota_icms' => null, 'chave_nfe_44' => SefazDoTransporte::nota($this->biz, 'Curitiba', 'PR', 4106902, '10.00')->chave_44])->id);
    expect($doc->status)->toBe('autorizado')->and($doc->serie)->toBe('800')->and($doc->ambiente)->toBe(2)->and($doc->valor_icms)->toEqual('0.00');
    $xml = $this->sefaz->xml();
    expect(txeTag($xml, 'indSN'))->toBe('1')->and(txeTag($xml, 'vTPrest'))->toBe('1000.00')->and(txeTag($xml, 'toma'))->toBe('0')->and(txeTag($xml, 'indIEToma'))->toBe('1')
        ->and(txeTag($xml, 'cMunFim'))->toBe('4106902')->and(txeTag($xml, 'RNTRC'))->toBe('12345678')->and($xml)->toContain('SEM VALOR FISCAL')->not->toContain('<IBSCBS>')->toContain('<infNFe>');
    expect(Storage::disk('nfe_fiscal')->get($doc->xml_path))->toContain('<cteProc');
    expect(app(CteEmissao::class)->pdf($this->biz, $doc->id))->toStartWith('%PDF');

    expect(app(CteEmissao::class)->cancelar($this->biz, $doc->id, 'Transporte cancelado pelo cliente')->status)->toBe('cancelado');
    $evento = (string) DB::table('nfe_transporte_eventos')->where('documento', 'cte')->where('documento_id', $doc->id)->value('xml_path');
    expect(Storage::disk('nfe_fiscal')->get($evento))->toContain('<procEventoCTe')->toContain('942260000000002');
    $velho = app(CteEmissao::class)->transmitir($this->biz, txeCte($this->biz)->id);
    Carbon::setTestNow(now()->addHours(169));
    expect(fn () => app(CteEmissao::class)->cancelar($this->biz, $velho->id, 'Transporte cancelado pelo cliente'))->toThrow(RuntimeException::class, '168 horas');
});

it('UC-FTX-26 · no regime normal o frete leva o ICMS por dentro e o IBS e a CBS do ano, conferidos à mão', function () {
    DB::table('business')->where('id', $this->biz)->update(['regime' => 3]);
    // Abril de 2027: ICMS 1000 × 12% = 120. Base 880. IBS 0,05% + 0,05% = 0,44 + 0,44. CBS 10,4% = 91,52. Total 1092,40.
    Carbon::setTestNow('2027-04-05 10:00:00');
    $doc = app(CteEmissao::class)->transmitir($this->biz, txeCte($this->biz)->id);
    $xml = $this->sefaz->xml();
    expect($doc->status)->toBe('autorizado')->and($doc->valor_icms)->toEqual('120.00')->and(txeTag($xml, 'vICMS'))->toBe('120.00')->and(txeTag($xml, 'vBC'))->toBe('1000.00')
        ->and(txeTag($xml, 'vBC', 1))->toBe('880.00')->and(txeTag($xml, 'vIBSUF'))->toBe('0.44')->and(txeTag($xml, 'vIBSMun'))->toBe('0.44')->and(txeTag($xml, 'vIBS'))->toBe('0.88')
        ->and(txeTag($xml, 'vCBS'))->toBe('91.52')->and(txeTag($xml, 'vTotDFe'))->toBe('1092.40')->and(txeTag($xml, 'vRec'))->toBe('1000.00');

    // Dezembro de 2026: IBS 0,1% e CBS 0,9% sobre 880, e o total repete o frete.
    Carbon::setTestNow('2026-12-28 10:00:00');
    app(CteEmissao::class)->transmitir($this->biz, txeCte($this->biz)->id);
    $xml = $this->sefaz->xml();
    expect(txeTag($xml, 'vIBSUF'))->toBe('0.88')->and(txeTag($xml, 'vCBS'))->toBe('7.92')->and(txeTag($xml, 'vTotDFe'))->toBe('1000.00');

    // Transporte que começa no Paraná: o ICMS é de lá. Isento sai sem valor.
    app(CteEmissao::class)->transmitir($this->biz, txeCte($this->biz, ['remetente_contact_id' => txeContato($this->biz, 'PR', 'Londrina', '11444777000161', '9012345600'), 'municipio_inicio' => 'Londrina', 'cfop' => '5353'])->id);
    expect(txeTag($this->sefaz->xml(), 'vICMSOutraUF'))->toBe('120.00');
    app(CteEmissao::class)->transmitir($this->biz, txeCte($this->biz, ['cst_icms' => '40', 'aliquota_icms' => null])->id);
    expect($this->sefaz->xml())->toContain('<ICMS45><CST>40</CST></ICMS45>');
});

it('UC-FTX-27 · o CT-e recusa antes de enviar o que a SEFAZ recusaria, e diz o que corrigir', function () {
    $svc = app(CteEmissao::class);
    $casos = [[['rntrc' => null], 'RNTRC'], [['valor_prestacao' => null], 'valor do frete'], [['cfop' => '5353'], 'entre estados com 6'], [['tomador' => 'recebedor'], 'quem é o recebedor']];
    foreach ($casos as [$extra, $motivo]) {
        $doc = txeCte($this->biz, $extra);
        expect(fn () => $svc->transmitir($this->biz, $doc->id))->toThrow(RuntimeException::class, $motivo);
    }
    // Sem o bairro o frete também não sai: o sistema não preenche endereço (UC-FNFE-154).
    $semBairro = txeCte($this->biz);
    DB::table('contacts')->where('business_id', $this->biz)->where('name', 'like', 'Parte %')->update(['neighborhood' => null]);
    expect(fn () => $svc->transmitir($this->biz, $semBairro->id))->toThrow(RuntimeException::class, 'falta o bairro no cadastro');
    DB::table('contacts')->where('business_id', $this->biz)->where('name', 'like', 'Parte %')->update(['neighborhood' => 'CENTRO']);
    DB::table('business')->where('id', $this->biz)->update(['regime' => 3]);
    $semCst = txeCte($this->biz, ['cst_icms' => null]);
    expect(fn () => $svc->transmitir($this->biz, $semCst->id))->toThrow(RuntimeException::class, 'situação do ICMS');
    $difal = txeCte($this->biz, ['tomador' => 'destinatario', 'destinatario_contact_id' => txeContato($this->biz, 'PR', 'Curitiba', '52998224725', '')]);
    expect(fn () => $svc->transmitir($this->biz, $difal->id))->toThrow(RuntimeException::class, 'estado de destino')->and($this->sefaz->enviados)->toBe([]);
});

it('UC-FTX-33 · acima do sublimite o frete sai com o ICMS que a pessoa escolheu, e sem escolha não sai', function () {
    DB::table('business')->where('id', $this->biz)->update(['regime' => 2]);
    $svc = app(CteEmissao::class);
    $sem = txeCte($this->biz, ['cst_icms' => null]);
    expect(fn () => $svc->transmitir($this->biz, $sem->id))->toThrow(RuntimeException::class, 'situação do ICMS')->and($this->sefaz->enviados)->toBe([]);
    // 1.000,00 × 12% = 120,00; o IBS e a CBS por fora são do regime normal.
    $doc = $svc->transmitir($this->biz, txeCte($this->biz)->id);
    $xml = $this->sefaz->xml();
    expect($doc->status)->toBe('autorizado')->and($xml)->toContain('<CRT>2</CRT>')->and(txeTag($xml, 'vICMS'))->toBe('120.00')->and($xml)->not->toContain('<ICMSSN>');
});

it('UC-FTX-28 · o CT-e do frete contratado chega da SEFAZ uma vez só, com o valor, as notas e quem paga', function () {
    DB::table('business')->where('id', $this->biz)->update(['regime' => 3]);
    app(CteEmissao::class)->transmitir($this->biz, txeCte($this->biz)->id);
    $xml = $this->sefaz->xml();
    preg_match('/Id="CTe(\d{44})"/', $xml, $m);
    $semNos = str_replace([$m[1], '<toma>0</toma>'], [str_repeat('7', 44), '<toma>3</toma>'], $xml);
    $evento = '<procEventoCTe xmlns="http://www.portalfiscal.inf.br/cte" versao="4.00"><eventoCTe versao="4.00"><infEvento><chCTe>' . $m[1] . '</chCTe><dhEvento>2026-12-24T10:00:00-03:00</dhEvento><tpEvento>110111</tpEvento></infEvento></eventoCTe></procEventoCTe>';
    $zip = fn (int $n, string $x) => "<docZip NSU=\"{$n}\" schema=\"procCTe_v4.00.xsd\">" . base64_encode((string) gzencode($x)) . '</docZip>';
    $lote = fn (int $ult, int $max, string $docs) => "<retDistDFeInt xmlns=\"http://www.portalfiscal.inf.br/cte\"><cStat>138</cStat><xMotivo>ok</xMotivo><ultNSU>{$ult}</ultNSU><maxNSU>{$max}</maxNSU><loteDistDFeInt>{$docs}</loteDistDFeInt></retDistDFeInt>";
    $this->sefaz->respostas = [$lote(2, 4, $zip(1, $xml) . $zip(2, $semNos)), $lote(4, 4, $zip(3, $xml) . $zip(4, $evento))];

    expect(app(CteDoFrete::class)->buscar($this->biz))->toBe(['novos' => 2, 'espera' => false]);
    $f = NfeCteRecebido::query()->where('business_id', $this->biz)->where('chave_44', $m[1])->firstOrFail();
    expect($f->valor_prestacao)->toEqual('1000.00')->and($f->valor_icms)->toEqual('120.00')->and($f->pago_por_nos)->toBeTrue()->and($f->percurso)->toBe('TUBARAO/SC → CURITIBA/PR')
        ->and($f->cancelado_em)->not->toBeNull()->and(Storage::disk('nfe_fiscal')->exists($f->xml_path))->toBeTrue();
    expect(NfeCteRecebido::query()->where('business_id', $this->biz)->where('chave_44', str_repeat('7', 44))->value('pago_por_nos'))->toBeFalse()
        ->and(DB::table('nfe_cte_recebidos')->where('business_id', $this->viz)->exists())->toBeFalse()->and((int) DB::table('nfe_cte_nsu_state')->where('business_id', $this->biz)->value('last_nsu'))->toBe(4);

    // Chegou ao fim: a SEFAZ pede uma hora, e nem pergunta de novo.
    $n = count($this->sefaz->enviados);
    expect(app(CteDoFrete::class)->buscar($this->biz))->toBe(['novos' => 0, 'espera' => true])->and($this->sefaz->enviados)->toHaveCount($n);
    Carbon::setTestNow(now()->addHours(2));
    $this->sefaz->respostas = ['<retDistDFeInt xmlns="http://www.portalfiscal.inf.br/cte"><cStat>656</cStat><xMotivo>Consumo indevido</xMotivo><ultNSU>0</ultNSU></retDistDFeInt>'];
    expect(fn () => app(CteDoFrete::class)->buscar($this->biz))->toThrow(RuntimeException::class, 'Consumo indevido')
        ->and((int) DB::table('nfe_cte_nsu_state')->where('business_id', $this->biz)->value('last_nsu'))->toBe(4);
});
