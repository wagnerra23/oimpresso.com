<?php

declare(strict_types=1);

namespace Modules\Fiscal\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Fiscal\Services\Sped\EfdIcmsIpiLeiaute;
use Modules\Fiscal\Services\Sped\InventarioDoAno;
use Modules\Fiscal\Services\Sped\NotaNoSped;
use Modules\Fiscal\Services\Sped\SaldosDoBlocoK;
use Modules\NfeBrasil\Models\NfeContador;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NfeBrasil\Support\ArquivoFiscal;
use RuntimeException;

/**
 * EFD-ICMS/IPI lida das notas autorizadas: cada valor sai do XML, nunca de uma conta nova. O gerador antigo põe um item
 * só por nota e refaz o imposto pela regra de hoje; este é o que substitui, com a função `sped_das_notas` da empresa.
 *
 * Do Guia Prático: nota própria leva C100 e C190, sem C170 e sem 0200 (C100, exceção 2); a NFC-e vai sem participante,
 * ST, IPI, PIS e COFINS (exceção 9); a cancelada vai só com a identificação (exceção 1); a nota do fornecedor leva C170,
 * 0190 e 0200. A entrada só conta quando virou compra recebida. Homologação fica fora.
 *
 * O que é do contador não é inventado: sai pela regra comum e aparece em `pendencias()`.
 */
class SpedDasNotasService extends SpedIcmsIpiGeneratorService
{
    /** CFOP da venda do fornecedor => o da compra, na revenda e na indústria. O resto troca só o primeiro dígito. */
    private const CFOP_DA_COMPRA = ['revenda' => ['1' => '102', '4' => '403'], 'industria' => ['1' => '101', '4' => '401']];

    /** CST do fornecedor que dá crédito a quem é do regime normal. */
    private const CST_COM_CREDITO = ['00', '20', '90'];

    /** @var list<string> */
    protected array $pendencias = [];

    private bool $credita = false;

    protected string $uf = '';

    /** @var array{sped_atividade:string,sped_cod_receita:string,sped_saldo_credor:float} */
    protected array $ajustes = ['sped_atividade' => 'revenda', 'sped_cod_receita' => '', 'sped_saldo_credor' => 0.0];

    /** @return array{sped_atividade:string,sped_cod_receita:string,sped_saldo_credor:float} */
    protected static function ajustesDoSped(int $businessId): array
    {
        $a = FuncoesDoFiscal::ajustes($businessId);

        return ['sped_atividade' => (string) $a['sped_atividade'], 'sped_cod_receita' => (string) $a['sped_cod_receita'], 'sped_saldo_credor' => (float) $a['sped_saldo_credor']];
    }

    /** O que o contador precisa decidir ou completar antes de entregar. Vale depois de `gerar()`. @return list<string> */
    public function pendencias(): array
    {
        return array_values(array_unique($this->pendencias));
    }

    protected function gerarInterno(int $businessId, int $ano, int $mes): string
    {
        $this->validar($businessId, $ano, $mes);
        $this->pendencias = [];
        $this->ajustes = self::ajustesDoSped($businessId);
        $this->credita = ! in_array((string) DB::table('nfe_business_configs')->where('business_id', $businessId)->value('regime'), ['simples', 'mei', ''], true);
        $business = $this->carregarBusiness($businessId) ?? throw new RuntimeException("Business {$businessId} não encontrado.");
        $ini = CarbonImmutable::create($ano, $mes, 1)->startOfMonth();
        $fim = $ini->endOfMonth();

        $proprias = $this->notasProprias($businessId, $ini, $fim);
        $recebidas = $this->notasRecebidas($businessId, $ini, $fim);
        $fretes = Schema::hasTable('nfe_cte_recebidos') ? DB::table('nfe_cte_recebidos')->where('business_id', $businessId)->where('pago_por_nos', true)
            ->whereNull('cancelado_em')->whereBetween('emitido_em', [$ini, $fim])->count() : 0;
        if ($fretes > 0) {
            $this->pendencias[] = "Frete: {$fretes} CT-e pago" . ($fretes === 1 ? '' : 's') . ' pela empresa no mês não ' . ($fretes === 1 ? 'está' : 'estão') . ' no arquivo (registro D100). O contador lança e decide o crédito.';
        }
        $primeira = collect($proprias)->pluck('nota')->filter()->first();
        $business->cod_mun = $this->municipio($business, $primeira);
        $this->uf = (string) $business->state;
        // O inventário de 31/12 vai na EFD de fevereiro.
        $diaDoInventario = $ini->month === 2 ? $ini->subYear()->endOfYear() : null;
        $inventario = $diaDoInventario === null ? ['itens' => [], 'avisos' => []] : app(InventarioDoAno::class)->em($businessId, $diaDoInventario);
        array_push($this->pendencias, ...$inventario['avisos']);

        $saldos = $this->saldosDoMes($businessId, $ini);

        $this->contadores = [];
        $apuracao = [];
        $corpo = $this->blocoC($proprias, $recebidas, $apuracao);
        $linhas = $this->bloco0($business, $ini, $fim, $proprias, $recebidas, $inventario['itens'], $saldos);
        array_push($linhas, $this->linha('B001', ['1']), $this->linha('B990', ['2']), ...$corpo);
        array_push($linhas, $this->linha('D001', ['1']), $this->linha('D990', ['2']), ...$this->blocoE($ini, $fim, $apuracao));
        array_push($linhas, $this->linha('G001', ['1']), $this->linha('G990', ['2']), ...$this->blocoH($diaDoInventario, $inventario['itens']));
        array_push($linhas, ...$this->blocoK($ini, $fim, $saldos));
        array_push($linhas, $this->linha('1001', ['0']), $this->linha('1010', array_fill(0, 13, 'N')), $this->linha('1990', ['3']));

        return implode('', $this->comBloco9($linhas));
    }

    /** @return list<array{emissao:NfeEmissao,nota:?NotaNoSped}> */
    protected function notasProprias(int $businessId, CarbonImmutable $ini, CarbonImmutable $fim): array
    {
        $saida = [];
        foreach (NfeEmissao::where('business_id', $businessId)->whereIn('status', ['autorizada', 'cancelada'])->whereIn('modelo', ['55', '65'])
            ->whereBetween('emitido_em', [$ini, $fim])->orderBy('modelo')->orderBy('serie')->orderBy('numero')->get() as $e) {
            $xml = ArquivoFiscal::ler((string) $e->xml_path);
            if ($xml !== null && preg_match('#<tpAmb>2</tpAmb>#', $xml) === 1) {
                continue; // nota de teste
            }
            $nota = $e->status === 'cancelada' ? null : NotaNoSped::ler($xml);
            if ($nota === null && $e->status !== 'cancelada') {
                throw new RuntimeException("A nota {$e->numero}, série {$e->serie}, não tem o XML autorizado guardado. Sem ele o SPED sairia com valor errado: baixe o XML na SEFAZ e guarde na nota.");
            }
            $saida[] = ['emissao' => $e, 'nota' => $nota];
        }

        return $saida;
    }

    /** Notas de fornecedor que viraram compra recebida no mês. @return list<array{nota:NotaNoSped,data:string,produtos:Collection<int,object>}> */
    private function notasRecebidas(int $businessId, CarbonImmutable $ini, CarbonImmutable $fim): array
    {
        $saida = [];
        $linhas = DB::table('nfe_dfe_recebidos as d')->join('transactions as t', fn ($j) => $j->on('t.id', '=', 'd.transaction_id')->on('t.business_id', '=', 'd.business_id'))
            ->where('d.business_id', $businessId)->where('t.type', 'purchase')->where('t.status', 'received')->whereBetween('t.transaction_date', [$ini, $fim])
            ->orderBy('t.transaction_date')->orderBy('d.id')->get(['d.id', 'd.chave_44', 'd.xml_path', 'd.nome_emitente', 'd.transaction_id', 't.transaction_date']);
        foreach ($linhas as $l) {
            $disco = Storage::disk(config('nfebrasil.dfes_recebidos_disk', ArquivoFiscal::DISCO));
            $nota = NotaNoSped::ler($l->xml_path && $disco->exists($l->xml_path) ? (string) $disco->get($l->xml_path) : ArquivoFiscal::ler((string) $l->xml_path), true);
            if ($nota === null) {
                $this->pendencias[] = "Compra de {$l->nome_emitente}: a nota ainda não tem o XML completo e ficou fora do arquivo.";
                continue;
            }
            $produtos = DB::table('nfe_dfe_itens as i')->leftJoin('variations as v', 'v.id', '=', 'i.variation_id')
                ->leftJoin('products as p', fn ($j) => $j->on('p.id', '=', 'v.product_id')->where('p.business_id', '=', $businessId))
                ->where('i.business_id', $businessId)->where('i.dfe_recebido_id', $l->id)
                ->leftJoin('units as u', 'u.id', '=', 'p.unit_id')->orderBy('i.id')->get([DB::raw("COALESCE(NULLIF(v.sub_sku, ''), p.sku) as sku"), 'p.name', 'p.ncm', 'u.short_name as unidade', 'i.variation_id']);
            $entrou = DB::table('purchase_lines')->where('transaction_id', $l->transaction_id)->groupBy('variation_id')->selectRaw('variation_id, SUM(quantity) as qtd')->pluck('qtd', 'variation_id');
            // Produto repetido na nota: o que entrou é a soma, e não dá para dizer quanto é de cada linha.
            $vezes = $produtos->countBy('variation_id');
            $produtos->each(fn (object $p) => $p->entrou = ($vezes[$p->variation_id] ?? 0) === 1 ? (float) ($entrou[$p->variation_id] ?? 0) : 0.0);
            $saida[] = ['nota' => $nota, 'data' => substr((string) $l->transaction_date, 0, 10), 'produtos' => $produtos];
        }
        $semNota = DB::table('transactions as t')->where('t.business_id', $businessId)->where('t.type', 'purchase')->where('t.status', 'received')->whereBetween('t.transaction_date', [$ini, $fim])
            ->whereNotExists(fn ($q) => $q->from('nfe_dfe_recebidos as d')->whereColumn('d.transaction_id', 't.id')->whereColumn('d.business_id', 't.business_id'))->count();
        if ($semNota > 0) {
            $this->pendencias[] = "{$semNota} " . ($semNota === 1 ? 'compra do mês não tem' : 'compras do mês não têm') . ' nota de fornecedor ligada e ficaram fora do arquivo.';
        }

        return $saida;
    }

    /**
     * @param list<array{emissao:NfeEmissao,nota:?NotaNoSped}> $proprias
     * @param list<array{nota:NotaNoSped,data:string,produtos:Collection<int,object>}> $recebidas
     * @param list<array{codigo:string,nome:string,ncm:string,unidade:string,quantidade:float,centavos:int}> $inventario
     * @param array<string,mixed>|null $saldos do Bloco K; nulo com a função desligada
     * @return list<string>
     */
    private function bloco0(object $business, CarbonImmutable $ini, CarbonImmutable $fim, array $proprias, array $recebidas, array $inventario, ?array $saldos = null): array
    {
        $linhas = [$this->registro0000($business, $ini, $fim), $this->registro0001(0), $this->registro0005($business), $this->contabilista((int) $business->id)];
        $participantes = $unidades = $itens = $conversoes = [];
        foreach ($proprias as ['nota' => $n]) {
            if ($n !== null && $n->modelo === '55' && $n->participante['cod'] !== 'P-') {
                $participantes[$n->participante['cod']] ??= $n->participante;
            }
        }
        foreach ($recebidas as ['nota' => $n, 'produtos' => $produtos]) {
            $participantes[$n->participante['cod']] ??= $n->participante;
            foreach ($n->itens as $i => $item) {
                $meu = $produtos[$i] ?? null;
                $codigo = $this->codigoDoItem($n, $item, $meu);
                $minha = mb_strtoupper(substr((string) ($meu->unidade ?? ''), 0, 6)) ?: $item['unidade'];
                $unidades[$item['unidade']] = $unidades[$minha] = true;
                $itens[$codigo] ??= [($meu->name ?? '') ?: $item['descricao'], $minha, ($meu->ncm ?? '') ?: $item['ncm']];
                if ($minha !== $item['unidade']) {
                    // Quantas da minha unidade vieram em cada uma do fornecedor: o que entrou no estoque sobre o que está na nota.
                    $fator = $item['quantidade'] > 0 ? round((float) ($meu->entrou ?? 0) / $item['quantidade'], 6) : 0.0;
                    if ($fator <= 0) {
                        $fator = 1.0;
                        $this->pendencias[] = "\"{$itens[$codigo][0]}\": confira quantas {$minha} vêm em cada {$item['unidade']} do fornecedor.";
                    }
                    $conversoes[$codigo][$item['unidade']] ??= $fator;
                }
            }
        }
        foreach ([...$inventario, ...($saldos['itens'] ?? [])] as $i) {
            $itens[$i['codigo']] ??= [$i['nome'], $i['unidade'], $i['ncm']];
            $unidades[$i['unidade']] = true;
        }
        $participantes += $saldos['participantes'] ?? [];
        foreach ($participantes as $p) {
            $linhas[] = $this->linha('0150', [$p['cod'], self::texto($p['nome'], 100), '01058', $p['cnpj'], $p['cpf'], $p['ie'], $p['cod_mun'], $p['suframa'],
                self::texto($p['end'], 60), self::texto($p['num'], 10), self::texto($p['compl'], 60), self::texto($p['bairro'], 60)]);
        }
        foreach (array_keys($unidades) as $u) {
            $linhas[] = $this->registro0190((string) $u, 'UNIDADE ' . $u);
        }
        $tipo = $this->ajustes['sped_atividade'] === 'industria' ? '01' : '00'; // matéria-prima ou mercadoria para revenda
        foreach ($itens as $cod => [$descricao, $unidade, $ncm]) {
            $linhas[] = $this->linha('0200', [(string) $cod, self::texto($descricao, 100), '', '', $unidade, $saldos['tipos'][$cod] ?? $tipo, preg_replace('/\D/', '', (string) $ncm), '', substr((string) $ncm, 0, 2), '', '', '']);
            foreach ($conversoes[$cod] ?? [] as $de => $fator) {
                $linhas[] = $this->linha('0220', [(string) $de, number_format($fator, 6, ',', ''), '']);
            }
        }
        $linhas[] = $this->registro0990(count($linhas) + 1);

        return $linhas;
    }

    /**
     * @param list<array{emissao:NfeEmissao,nota:?NotaNoSped}> $proprias
     * @param list<array{nota:NotaNoSped,data:string,produtos:Collection<int,object>}> $recebidas
     * @param array<string,mixed> $apuracao preenchida com o que o Bloco E precisa
     * @return list<string>
     */
    private function blocoC(array $proprias, array $recebidas, array &$apuracao): array
    {
        $apuracao = ['debitos' => 0, 'creditos' => 0, 'st' => [], 'difal' => [], 'ipi' => []];
        $linhas = [$this->registroC001($proprias === [] && $recebidas === [] ? 1 : 0)];
        foreach ($proprias as ['emissao' => $e, 'nota' => $n]) {
            if ($n === null) {
                $linhas[] = $this->linha('C100', ['1', '0', '', (string) $e->modelo, '02', (string) $e->serie, (string) $e->numero, (string) $e->chave_44, ...array_fill(0, 20, '')]);
                continue;
            }
            $linhas[] = $this->c100($n, $n->entrada ? '0' : '1', '0', $n->data, $n->total['vBC'], $n->total['vICMS']);
            $t = $n->total;
            if ($n->entrada && $t['vICMSUFDest'] + $t['vFCPUFDest'] + $t['vST'] + $t['vFCPST'] > 0) {
                $this->pendencias[] = "Devolução {$n->numero}: tem ST ou DIFAL a recuperar. O contador lança o crédito.";
            } elseif ($t['vICMSUFDest'] + $t['vFCPUFDest'] + $t['vICMSUFRemet'] > 0) {
                $linhas[] = $this->linha('C101', [self::reais($t['vFCPUFDest']), self::reais($t['vICMSUFDest']), self::reais($t['vICMSUFRemet'])]);
                $d = &$apuracao['difal'][$n->ufDestino];
                $d = ['icms' => ($d['icms'] ?? 0) + $t['vICMSUFDest'], 'fcp' => ($d['fcp'] ?? 0) + $t['vFCPUFDest']];
                unset($d);
            }
            if ($t['vST'] + $t['vFCPST'] > 0 && ! $n->entrada) {
                $apuracao['st'][$n->ufDestino] = ($apuracao['st'][$n->ufDestino] ?? 0) + $t['vST'] + $t['vFCPST'];
            }
            array_push($linhas, ...$this->c190($n->itens));
            $apuracao[$n->entrada ? 'creditos' : 'debitos'] += array_sum(array_column($n->itens, 'icms'));
            foreach ($n->itens as $i) {
                $this->somaIpi($apuracao['ipi'], $i);
            }
        }
        foreach ($recebidas as ['nota' => $n, 'data' => $data, 'produtos' => $produtos]) {
            $itens = array_map(fn (array $i): array => $this->itemDaCompra($i, $n), $n->itens);
            $linhas[] = $this->c100($n, '0', '1', $data, array_sum(array_column($itens, 'bc')), array_sum(array_column($itens, 'icms')));
            foreach ($itens as $k => $i) {
                $linhas[] = $this->c170($k + 1, $this->codigoDoItem($n, $n->itens[$k], $produtos[$k] ?? null), $i);
            }
            array_push($linhas, ...$this->c190($itens));
            $apuracao['creditos'] += array_sum(array_column($itens, 'icms'));
        }
        $linhas[] = $this->registroC990(count($linhas) + 1);

        return $linhas;
    }

    /** `$contribuicoes`: na EFD-Contribuições a NFC-e leva o PIS e a Cofins, que a do ICMS manda deixar em branco. */
    protected function c100(NotaNoSped $n, string $operacao, string $emitente, string $entradaSaida, int $bc, int $icms, bool $contribuicoes = false): string
    {
        $t = $n->total;
        $nfce = $n->modelo === '65';
        $opcional = fn (int $v): string => $nfce ? '' : self::reais($v);
        $dia = fn (string $d): string => CarbonImmutable::parse($d)->format('dmY');

        return $this->linha('C100', [
            $operacao, $emitente, $nfce ? '' : $n->participante['cod'], $n->modelo, '00', $n->serie, $n->numero, $n->chave, $dia($n->data), $dia($entradaSaida),
            self::reais($t['vNF']), $n->aPrazo ? '1' : '0', self::reais($t['vDesc']), '0,00', self::reais($t['vProd']), $n->frete, self::reais($t['vFrete']), self::reais($t['vSeg']),
            self::reais($t['vOutro']), self::reais($bc), self::reais($icms), $opcional($t['vBCST']), $opcional($t['vST']), $opcional($t['vIPI']),
            $contribuicoes ? self::reais($t['vPIS']) : $opcional($t['vPIS']), $contribuicoes ? self::reais($t['vCOFINS']) : $opcional($t['vCOFINS']),
            $opcional(0), $opcional(0),
        ]);
    }

    /** O item da nota do fornecedor do ponto de vista de quem compra: CFOP de entrada, CST e crédito. @param array<string,mixed> $i @return array<string,mixed> */
    private function itemDaCompra(array $i, NotaNoSped $n): array
    {
        $cfop = $i['cfop'];
        $daVenda = preg_match('/^[56](1\d\d|40[1-5])$/', $cfop) === 1;
        $novo = $daVenda ? self::CFOP_DA_COMPRA[$this->ajustes['sped_atividade']][$cfop[1]] : substr($cfop, 1);
        $i['cfop'] = ($cfop[0] === '6' ? '2' : ($cfop[0] === '7' ? '3' : '1')) . $novo;
        $cst = $i['simples'] ? null : substr($i['cst'], -2);
        $comSt = $cfop[1] === '4' || ($i['simples'] ? in_array($i['cst'], ['201', '202', '203', '500'], true) : in_array($cst, ['10', '30', '60', '70'], true));
        $temCredito = $this->credita && in_array($cst, self::CST_COM_CREDITO, true) && ! $comSt && $i['icms'] > 0;
        if ($i['simples'] && $this->credita && in_array($i['cst'], ['101', '201'], true)) {
            $this->pendencias[] = "Nota {$n->numero} de {$n->participante['nome']}: o fornecedor é do Simples e destaca crédito. O contador diz como lançar.";
        }
        if (! $daVenda) {
            $this->pendencias[] = "Nota {$n->numero} de {$n->participante['nome']}: confira o CFOP de entrada {$i['cfop']} (o fornecedor usou {$cfop}).";
        }
        // Do lado de quem compra: tributada com crédito, ST já cobrada ou, sem crédito, outras.
        $i['cst'] = $i['orig'] . ($temCredito ? $cst : ($comSt ? '60' : '90'));
        // Sem crédito, a base e o imposto não vão; o que veio na nota já está no custo, e o valor da operação segue inteiro.
        return $temCredito ? $i : ['bc' => 0, 'icms' => 0, 'aliq' => 0.0, 'reducao' => 0, 'bc_st' => 0, 'st' => 0, 'aliq_st' => 0.0] + $i;
    }

    /** @param array<string,mixed> $i @param list<string>|null $final os campos depois do IPI */
    protected function c170(int $numero, string $codigo, array $i, ?array $final = null): string
    {
        return $this->linha('C170', [
            (string) $numero, $codigo, '', number_format($i['quantidade'], 5, ',', ''), $i['unidade'], self::reais($i['valor']), self::reais($i['desconto']), '0', $i['cst'], $i['cfop'], '',
            self::reais($i['bc']), self::pct($i['aliq']), self::reais($i['icms']), self::reais($i['bc_st']), self::pct($i['aliq_st']), self::reais($i['st']), '0', '', '',
            '0,00', '0,00', '0,00', ...($final ?? array_fill(0, 14, '')),
        ]);
    }

    /** Uma linha por CST, CFOP e alíquota da nota (chave do C190). @param list<array<string,mixed>> $itens @return list<string> */
    private function c190(array $itens): array
    {
        $soma = [];
        foreach ($itens as $i) {
            $k = $i['cst'] . '|' . $i['cfop'] . '|' . self::pct($i['aliq']);
            foreach (['operacao', 'bc', 'icms', 'bc_st', 'st', 'reducao', 'ipi'] as $c) {
                $soma[$k][$c] = ($soma[$k][$c] ?? 0) + $i[$c];
            }
        }
        ksort($soma);

        return array_map(function (string $k, array $s): string {
            [$cst, $cfop, $aliq] = explode('|', $k);

            return $this->linha('C190', [$cst, $cfop, $aliq, self::reais($s['operacao']), self::reais($s['bc']), self::reais($s['icms']), self::reais($s['bc_st']), self::reais($s['st']), self::reais($s['reducao']), self::reais($s['ipi']), '']);
        }, array_map('strval', array_keys($soma)), $soma);
    }

    /** @param array<string,array{valor:int,bc:int,ipi:int}> $soma @param array<string,mixed> $i */
    private function somaIpi(array &$soma, array $i): void
    {
        if ($i['cst_ipi'] === '') {
            return;
        }
        $k = $i['cfop'] . '|' . $i['cst_ipi'];
        $s = $soma[$k] ?? ['valor' => 0, 'bc' => 0, 'ipi' => 0];
        $soma[$k] = ['valor' => $s['valor'] + (int) $i['operacao'], 'bc' => $s['bc'] + (int) $i['bc_ipi'], 'ipi' => $s['ipi'] + (int) $i['ipi']];
    }

    /** @param array<string,mixed> $a @return list<string> */
    private function blocoE(CarbonImmutable $ini, CarbonImmutable $fim, array $a): array
    {
        $anterior = (int) round($this->ajustes['sped_saldo_credor'] * 100);
        $saldo = $a['debitos'] - $a['creditos'] - $anterior;
        $recolher = max(0, $saldo);
        $z = '0,00';
        $linhas = [$this->registroE001(0), $this->registroE100($ini, $fim), $this->linha('E110', [
            self::reais($a['debitos']), $z, $z, $z, self::reais($a['creditos']), $z, $z, $z, self::reais($anterior), self::reais($recolher), $z, self::reais($recolher), self::reais(max(0, -$saldo)), $z,
        ])];
        if ($recolher > 0) {
            $linhas[] = $this->obrigacao('E116', $recolher, $ini);
        }
        ksort($a['st']);
        foreach ($a['st'] as $uf => $valor) {
            $linhas[] = $this->linha('E200', [(string) $uf, $ini->format('dmY'), $fim->format('dmY')]);
            $linhas[] = $this->linha('E210', ['1', $z, $z, $z, $z, $z, self::reais($valor), $z, $z, self::reais($valor), $z, self::reais($valor), $z, $z]);
            $linhas[] = $this->obrigacao('E250', $valor, $ini, $uf === $this->uf ? '002' : '999');
            $this->pendencias[] = "ICMS ST de {$uf}: confira a inscrição de substituto, o código de receita e o vencimento da guia.";
        }
        ksort($a['difal']);
        foreach ($a['difal'] as $uf => $d) {
            $linhas[] = $this->linha('E300', [(string) $uf, $ini->format('dmY'), $fim->format('dmY')]);
            $linhas[] = $this->linha('E310', ['1', $z, self::reais($d['icms']), $z, $z, $z, self::reais($d['icms']), $z, self::reais($d['icms']), $z, $z,
                $z, self::reais($d['fcp']), $z, $z, $z, self::reais($d['fcp']), $z, self::reais($d['fcp']), $z, $z]);
            foreach (['000' => $d['icms'], '006' => $d['fcp']] as $codigo => $valor) {
                if ($valor > 0) {
                    $linhas[] = $this->obrigacao('E316', $valor, $ini, str_pad((string) $codigo, 3, '0', STR_PAD_LEFT));
                }
            }
            $this->pendencias[] = "DIFAL de {$uf}: confira o código de receita e a data em que a guia foi paga.";
        }
        if ($a['ipi'] !== []) {
            $linhas[] = $this->linha('E500', ['0', $ini->format('dmY'), $fim->format('dmY')]);
            ksort($a['ipi']);
            foreach ($a['ipi'] as $k => $s) {
                $linhas[] = $this->linha('E510', [...explode('|', $k), self::reais($s['valor']), self::reais($s['bc']), self::reais($s['ipi'])]);
            }
            $debito = array_sum(array_map(fn (string $k, array $s): int => $k[0] >= '5' ? $s['ipi'] : 0, array_keys($a['ipi']), $a['ipi']));
            $credito = array_sum(array_column($a['ipi'], 'ipi')) - $debito;
            $linhas[] = $this->linha('E520', [$z, self::reais($debito), self::reais($credito), $z, $z, self::reais(max(0, $credito - $debito)), self::reais(max(0, $debito - $credito))]);
            $this->pendencias[] = 'IPI: confira o saldo credor do mês anterior e o crédito das compras.';
        }
        $linhas[] = $this->registroE990(count($linhas) + 1);

        return $linhas;
    }

    /** O inventário. Sem saldo em 31/12, o H005 vai zerado; fora de fevereiro, o bloco vai vazio. @param list<array{codigo:string,nome:string,ncm:string,unidade:string,quantidade:float,centavos:int}> $itens @return list<string> */
    private function blocoH(?CarbonImmutable $dia, array $itens): array
    {
        if ($dia === null) {
            return [$this->registroH001(1), $this->registroH990(2)];
        }
        $linhas = [$this->registroH001(0), $this->linha('H005', [$dia->format('dmY'), self::reais(array_sum(array_column($itens, 'centavos'))), '01'])];
        foreach ($itens as $i) {
            $linhas[] = $this->linha('H010', [$i['codigo'], $i['unidade'], number_format($i['quantidade'], 3, ',', ''), number_format($i['centavos'] / 100 / $i['quantidade'], 6, ',', ''),
                self::reais($i['centavos']), '0', '', '', '', self::reais($i['centavos'])]);
        }
        $linhas[] = $this->registroH990(count($linhas) + 1);
        $this->pendencias[] = 'Inventário: o contador confirma o critério do custo, a conta contábil e se há mercadoria em poder de terceiros.';

        return $linhas;
    }

    /** Os saldos do mês, se a empresa ligou a função. O Simples é dispensado do Bloco K (Guia Prático, abertura do bloco). @return array<string,mixed>|null */
    private function saldosDoMes(int $businessId, CarbonImmutable $ini): ?array
    {
        if (! FuncoesDoFiscal::ligada($businessId, 'sped_saldos')) {
            return null;
        }
        if (in_array((string) DB::table('nfe_business_configs')->where('business_id', $businessId)->value('regime'), ['simples', 'mei'], true)) {
            $this->pendencias[] = 'Bloco K: empresa do Simples é dispensada, e o arquivo foi sem os saldos.';

            return null;
        }
        $saldos = app(SaldosDoBlocoK::class)->doMes($businessId, $ini, $this->ajustes['sped_atividade'] === 'industria');
        array_push($this->pendencias, ...$saldos['avisos']);
        $this->pendencias[] = 'Bloco K: vão só os saldos. O contador confirma se a empresa é obrigada, se tem de informar também a produção e o tipo de cada item.';

        return $saldos;
    }

    /** K200 e K280, com o leiaute restrito aos saldos (K010 = 2, de 2023 em diante). Sem função ou sem nada a dizer, o bloco vai vazio. @param array<string,mixed>|null $saldos @return list<string> */
    private function blocoK(CarbonImmutable $ini, CarbonImmutable $fim, ?array $saldos): array
    {
        if ($saldos === null || ($saldos['saldos'] === [] && $saldos['correcoes'] === [])) {
            return [$this->linha('K001', ['1']), $this->linha('K990', ['2'])];
        }
        $linhas = [$this->linha('K001', ['0'])];
        if ($ini->year >= 2023) {
            $linhas[] = $this->linha('K010', ['2']);
        }
        $linhas[] = $this->linha('K100', [$ini->format('dmY'), $fim->format('dmY')]);
        $qtd = fn (float $v): string => number_format($v, 3, ',', '');
        foreach ($saldos['saldos'] as $s) {
            $linhas[] = $this->linha('K200', [$fim->format('dmY'), $s['codigo'], $qtd($s['quantidade']), $s['de_quem'], $s['com']]);
        }
        foreach ($saldos['correcoes'] as $c) {
            $linhas[] = $this->linha('K280', [CarbonImmutable::parse($c['dia'])->format('dmY'), $c['codigo'], $c['a_mais'] > 0 ? $qtd($c['a_mais']) : '', $c['a_menos'] > 0 ? $qtd($c['a_menos']) : '', $c['de_quem'], $c['com']]);
        }
        $linhas[] = $this->linha('K990', [(string) (count($linhas) + 1)]);

        return $linhas;
    }

    /** E116, E250 e E316: o que há a recolher, vencendo no dia 20 do mês seguinte, com o código de receita do contador. */
    private function obrigacao(string $registro, int $valor, CarbonImmutable $ini, string $tipo = '000'): string
    {
        $codigo = trim($this->ajustes['sped_cod_receita']);
        if ($codigo === '') {
            $this->pendencias[] = 'Falta o código de receita da guia do ICMS: peça ao contador e informe na Configuração do Fiscal.';
        }

        return $this->linha($registro, [$tipo, self::reais($valor), $ini->addMonth()->setDay(20)->format('dmY'), $codigo, '', '', '', '', $ini->format('mY')]);
    }

    /** @param array<string,mixed> $item */
    private function codigoDoItem(NotaNoSped $n, array $item, ?object $meu): string
    {
        if (! empty($meu->sku)) {
            return substr((string) $meu->sku, 0, 60);
        }
        $this->pendencias[] = "Nota {$n->numero} de {$n->participante['nome']}: \"{$item['descricao']}\" não está ligado a um produto seu, e foi com o código do fornecedor.";

        return substr($n->participante['cnpj'] . '-' . $item['codigo'], 0, 60);
    }

    /** Código IBGE do município: o do cadastro, senão o da própria nota. Sem ele o arquivo não sai: o PVA recusa. */
    protected function municipio(object $business, ?NotaNoSped $nota): string
    {
        $codigo = (string) DB::table('cidades')->where('id', $business->cidade_id ?? 0)->value('officeimpresso_codigo');
        $codigo = preg_match('/^\d{7}$/', $codigo) === 1 ? $codigo : ($nota->codMunEmitente ?? '');

        return preg_match('/^\d{7}$/', $codigo) === 1 ? $codigo : throw new RuntimeException('Falta a cidade da empresa no cadastro. Preencha em Fiscal, Configuração.');
    }

    protected function registro0000(object $business, CarbonImmutable $ini, CarbonImmutable $fim): string
    {
        return $this->linha('0000', [
            EfdIcmsIpiLeiaute::codVer($ini->year), '0', $ini->format('dmY'), $fim->format('dmY'), self::texto((string) ($business->razao_social ?: $business->name), 100),
            preg_replace('/\D/', '', (string) $business->tax_number), '', $this->uf, (string) $business->inscricao_estadual, $this->codigoIbgeMunicipio($business), '', '',
            'A', $this->ajustes['sped_atividade'] === 'industria' ? '0' : '1',
        ]);
    }

    protected function registro0005(object $business): string
    {
        $fone = substr((string) preg_replace('/\D/', '', (string) ($business->telefone ?: $business->mobile)), 0, 11);

        return $this->linha('0005', [self::texto((string) $business->name, 60), $business->zip_code, self::texto((string) ($business->rua ?: $business->landmark), 60),
            self::texto((string) $business->numero, 10), '', self::texto((string) $business->bairro, 60), $fone, '', (string) $business->email]);
    }

    /** 0100: o contador do cadastro do Fiscal. O registro é obrigatório, e o que falta vai para as pendências. */
    protected function contabilista(int $businessId): string
    {
        $c = NfeContador::where('business_id', $businessId)->first();
        if ($c === null || trim((string) $c->crc) === '') {
            $this->pendencias[] = 'Falta o contador da empresa, com o CRC e o CPF: o arquivo exige os dados dele.';
        } else {
            $this->pendencias[] = 'Confira o CPF e o endereço do contador no programa da Receita: o cadastro daqui não guarda os dois.';
        }

        return $this->linha('0100', [self::texto((string) ($c->nome ?? ''), 100), '', self::texto((string) ($c->crc ?? ''), 15), '', '', '', '', '', '', '', '', (string) ($c->email ?? ''), '']);
    }

    protected function codigoIbgeMunicipio(object $business): string
    {
        return (string) $business->cod_mun;
    }

    protected static function reais(int $centavos): string
    {
        return number_format($centavos / 100, 2, ',', '');
    }

    protected static function pct(float $v): string
    {
        return number_format($v, 2, ',', '');
    }

    /** O separador do arquivo é a barra: ela e a quebra de linha não podem ir no texto. */
    protected static function texto(string $v, int $max): string
    {
        return mb_substr(trim((string) preg_replace('/[|\r\n]+/', ' ', $v)), 0, $max);
    }
}
