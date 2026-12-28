<?php

declare(strict_types=1);

namespace Modules\Fiscal\Services\Sped;

use App\Services\Loja\ConsignadoDoFornecedor;
use App\Support\BR\Cnpj;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Fiscal\Models\SpedEntregue;
use Modules\NfeBrasil\Support\CnpjDoEmitente;

/**
 * Bloco K restrito aos saldos (K010 = 2): o K200 do último dia do mês e o K280 dos meses já entregues.
 *
 * Do Guia Prático 3.1.8: o K200 leva o que é da empresa e está com ela (0), o que é dela e está com outro (1) e o que é
 * de outro e está com ela (2); saldo zero não precisa ir. O K280 corrige um K200 já entregue, entre dois inventários, com
 * a quantidade a mais OU a menos. "Já entregue" é o que está no arquivo que a pessoa guardou, nunca o que o sistema acha
 * que mandou. Só lê, e sempre da empresa pedida (ADR 0093).
 *
 * @phpstan-type Saldo array{codigo:string,nome:string,ncm:string,unidade:string,quantidade:float,de_quem:string,com:string}
 */
class SaldosDoBlocoK
{
    /** Tipo do item do cadastro => TIPO_ITEM do 0200. Os três últimos não entram no Bloco K. */
    private const TIPOS = ['materia_prima' => '01', 'uso_consumo' => '07', 'patrimonio' => '08', 'servico' => '09'];

    private const NO_BLOCO_K = ['00', '01', '02', '03', '04', '05', '06', '10'];

    public function __construct(private readonly InventarioDoAno $inventario) {}

    /** O Simples é dispensado do Bloco K (Guia Prático, abertura do bloco): o arquivo vai sem os saldos. */
    public static function dispensada(int $businessId): bool
    {
        return in_array((string) DB::table('nfe_business_configs')->where('business_id', $businessId)->value('regime'), ['simples', 'mei'], true);
    }

    /**
     * @return array{saldos:list<Saldo>,correcoes:list<array{dia:string,codigo:string,a_mais:float,a_menos:float,de_quem:string,com:string}>,itens:list<Saldo>,tipos:array<string,string>,participantes:array<string,array<string,string>>,avisos:list<string>}
     */
    public function doMes(int $businessId, CarbonImmutable $ini, bool $industria): array
    {
        $hoje = $this->em($businessId, $ini->endOfMonth(), $industria);
        $avisos = $hoje['avisos'];
        $itens = array_column($hoje['saldos'], null, 'codigo');
        $participantes = array_intersect_key($hoje['participantes'], array_flip(array_column($hoje['saldos'], 'com'))); // o 0150 só leva quem aparece
        $correcoes = [];
        foreach ($this->entregues($businessId, $ini, $avisos) as $dia => $declarado) {
            $fim = CarbonImmutable::createFromFormat('Y-m-d', $dia)->endOfDay();
            $agora = $this->em($businessId, $fim, $industria);
            foreach (array_diff($agora['avisos'], $avisos) as $a) {
                $avisos[] = "Mês já entregue, {$fim->format('m/Y')}. {$a}";
            }
            $cadastro = $agora['cadastro'];
            $conhecidos = array_filter($declarado, fn (float $q, string $k): bool => isset($cadastro[explode('|', $k)[0]]), ARRAY_FILTER_USE_BOTH);
            if ($declarado !== [] && $conhecidos === []) {
                $avisos[] = "Bloco K: o arquivo guardado de {$fim->format('m/Y')} usa outros códigos de produto, e por isso não foi comparado.";
                continue;
            }
            if (count($conhecidos) < count($declarado)) {
                $avisos[] = 'Bloco K: ' . (count($declarado) - count($conhecidos)) . " saldo(s) do arquivo de {$fim->format('m/Y')} são de produto que não existe mais no cadastro e ficaram sem correção.";
            }
            $novos = [];
            foreach ($agora['saldos'] as $s) {
                $novos[self::chave($s)] = $s['quantidade'];
            }
            $chaves = array_map('strval', array_keys($conhecidos + $novos));
            sort($chaves);
            // Uma dúvida em qualquer parte do item para o item inteiro: corrigir só uma parte mudaria o total entregue.
            $duvida = array_map(fn (bool $sim): string => 'voltou de terceiro depois desse dia, e o sistema não guarda a data de cada volta', $agora['semData']);
            foreach ($chaves as $k) {
                [$codigo, , $com] = explode('|', $k);
                if (str_starts_with($com, '?')) {
                    $duvida[$codigo] = 'o arquivo entregue não traz o CPF ou CNPJ de quem está com ele';
                } elseif ($com !== '' && ! isset($agora['participantes'][$com])) {
                    $duvida[$codigo] = 'é com um participante que não está mais no cadastro';
                }
            }
            foreach ($chaves as $k) {
                $diferenca = round(($novos[$k] ?? 0.0) - ($conhecidos[$k] ?? 0.0), 3);
                if ($diferenca === 0.0) {
                    continue;
                }
                [$codigo, $deQuem, $com] = explode('|', $k);
                if (isset($duvida[$codigo])) {
                    $avisos[] = "Bloco K: {$codigo} em {$fim->format('d/m/Y')} está diferente do arquivo entregue e ficou sem correção automática: {$duvida[$codigo]}. O contador confere e corrige à mão.";
                    continue;
                }
                $correcoes[] = ['dia' => $dia, 'codigo' => $codigo, 'a_mais' => max(0.0, $diferenca), 'a_menos' => max(0.0, -$diferenca), 'de_quem' => $deQuem, 'com' => $com];
                $itens[$codigo] ??= $cadastro[$codigo];
                if ($com !== '') {
                    $participantes[$com] = $agora['participantes'][$com];
                }
            }
        }
        if ($correcoes !== []) {
            $avisos[] = 'Bloco K: há ' . count($correcoes) . ' correção(ões) de saldo de mês já entregue. O contador confere o motivo antes de enviar.';
        }

        return ['saldos' => $hoje['saldos'], 'correcoes' => $correcoes, 'itens' => array_values($itens), 'tipos' => $hoje['tipos'], 'participantes' => $participantes, 'avisos' => array_values(array_unique($avisos))];
    }

    /** @param array<string,mixed> $s */
    public static function chave(array $s): string
    {
        return "{$s['codigo']}|{$s['de_quem']}|{$s['com']}";
    }

    /**
     * Os saldos no fim do dia. `participantes` traz todos os que têm mercadoria envolvida, também os já acertados.
     * `semData` são os códigos com volta de terceiro depois do dia: não dá para saber quanto já tinha voltado.
     *
     * @return array{saldos:list<Saldo>,cadastro:array<string,Saldo>,tipos:array<string,string>,participantes:array<string,array<string,string>>,semData:array<string,true>,avisos:list<string>}
     */
    public function em(int $businessId, CarbonImmutable $dia, bool $industria): array
    {
        $avisos = $participantes = $voltouDepois = $semData = [];
        $fora = $this->filiaisDeOutroCnpj($businessId, $avisos);
        $movimentos = $this->comOutros($businessId, $dia->endOfDay(), $fora, $participantes, $voltouDepois, $avisos);
        $produzidos = $this->produzidos($businessId);
        $cadastro = $tipos = $saldos = $dono = [];
        foreach ($this->inventario->saldos($businessId, $dia, $fora) as $l) {
            $tipo = self::TIPOS[$l->tipo_item ?? ''] ?? (isset($produzidos[$l->id]) ? '04' : ($industria && $l->tipo_item !== 'produto' ? '01' : '00'));
            $codigo = str_replace('|', ' ', $l->codigo);
            $tipos[$codigo] ??= $tipo;
            if (isset($dono[$codigo]) && $dono[$codigo] !== $l->id) {
                $avisos[] = "Bloco K: mais de um produto usa o código {$codigo}, e os saldos foram somados. Dê um código para cada um.";
            }
            $dono[$codigo] ??= $l->id;
            if (! in_array($tipo, self::NO_BLOCO_K, true)) {
                continue;
            }
            $base = ['codigo' => $codigo, 'nome' => $l->nome, 'ncm' => (string) $l->ncm, 'unidade' => $l->unidade, 'quantidade' => 0.0, 'de_quem' => '0', 'com' => ''];
            $cadastro[$codigo] ??= $base;
            if (isset($voltouDepois[(int) $l->id])) {
                $semData[$codigo] = true;
            }
            $m = $movimentos[$l->id] ?? ['nosso' => 0.0, 'outros' => []];
            $nosso = round($l->quantidade + $m['nosso'], 3);
            if ($nosso < 0) {
                $avisos[] = "Bloco K: \"{$l->nome}\" estava com saldo negativo em {$dia->format('d/m/Y')} e ficou fora. Acerte o estoque.";
            }
            $partes = [['0', '', max(0.0, $nosso)]];
            foreach ($m['outros'] as $k => $q) {
                [$deQuem, $com] = explode('|', $k);
                $partes[] = [$deQuem, $com, round($q, 3)];
            }
            foreach ($partes as [$deQuem, $com, $quantidade]) {
                if ($quantidade <= 0) {
                    continue; // saldo zero não precisa ser informado
                }
                /** @var Saldo $s */
                $s = ['de_quem' => $deQuem, 'com' => $com, 'quantidade' => $quantidade] + $base;
                $k = self::chave($s);
                $s['quantidade'] = round($quantidade + ($saldos[$k]['quantidade'] ?? 0.0), 3);
                $saldos[$k] = $s;
            }
        }
        ksort($saldos, SORT_STRING);

        return ['saldos' => array_values($saldos), 'cadastro' => $cadastro, 'tipos' => $tipos, 'participantes' => $participantes, 'semData' => $semData, 'avisos' => $avisos];
    }

    /**
     * O que muda no saldo da casa e o que está com outros (ou é de outros), por variação.
     *
     * @param list<int> $fora
     * @param array<string,array<string,string>> $participantes
     * @param array<int,true> $voltouDepois
     * @param list<string> $avisos
     * @return array<int,array{nosso:float,outros:array<string,float>}>
     */
    private function comOutros(int $biz, CarbonImmutable $fim, array $fora, array &$participantes, array &$voltouDepois, array &$avisos): array
    {
        $m = [];
        /** @var list<string> $semDocumento */
        $semDocumento = [];
        $anota = function (int $variacao, float $nosso, string $deQuem, int $contato, float $outros) use (&$m, &$participantes, &$semDocumento, $biz): void {
            $m[$variacao] ??= ['nosso' => 0.0, 'outros' => []];
            $m[$variacao]['nosso'] += $nosso;
            $com = $this->participante($biz, $contato, $participantes, $semDocumento);
            if ($com === null) {
                $m[$variacao]['nosso'] += $outros; // sem documento não dá para dizer com quem está: fica no saldo da casa

                return;
            }
            $k = "{$deQuem}|{$com}";
            $m[$variacao]['outros'][$k] = ($m[$variacao]['outros'][$k] ?? 0.0) + $outros;
        };
        $semFiliais = fn ($q, string $coluna) => $q->when($fora !== [], fn ($q) => $q->whereNotIn($coluna, $fora));

        // Nosso, com cliente ou fornecedor: segue no saldo. A volta não guarda a data; vale a da última alteração.
        if (Schema::hasTable('estoque_com_terceiros')) {
            foreach ($semFiliais(DB::table('estoque_com_terceiros')->where('business_id', $biz)->whereDate('saiu_em', '<=', $fim), 'location_id')->get() as $x) {
                $q = (float) $x->quantidade - ($x->updated_at <= $fim->toDateTimeString() ? (float) $x->voltou : 0.0);
                if ($q > 0) {
                    $anota((int) $x->variation_id, -$q, '1', (int) $x->contact_id, $q);
                }
                if ((float) $x->voltou > 0 && $x->updated_at > $fim->toDateTimeString()) {
                    $voltouDepois[(int) $x->variation_id] = true;
                    $avisos[] = 'Bloco K: material que voltou de terceiro depois de ' . $fim->format('d/m/Y') . ' foi contado como fora naquele dia. Confira as datas da volta.';
                }
            }
        }

        // Consignação e condicional: a remessa já baixou o saldo. O que foi acertado depois do dia voltou ao saldo ou virou
        // venda, mas naquele dia ainda estava com a pessoa. A reserva é peça separada na loja: continua com a casa.
        if (Schema::hasTable('consignacao_remessa_itens')) {
            $acertos = Schema::hasColumn('devolucao_ocorrencia_itens', 'consignacao_item_id') ? DB::table('devolucao_ocorrencia_itens as i')->join('devolucao_ocorrencias as o', 'o.id', '=', 'i.ocorrencia_id')
                ->where('o.business_id', $biz)->whereNotNull('i.consignacao_item_id')->whereNull('o.cancelada_em')->where('o.efetivada_em', '>', $fim)
                ->groupBy('i.consignacao_item_id')->selectRaw('i.consignacao_item_id as item, SUM(i.quantidade_vendida + i.quantidade) as qtd')->pluck('qtd', 'item') : collect();
            $itens = $semFiliais(DB::table('consignacao_remessa_itens as i')->join('consignacao_remessas as r', 'r.id', '=', 'i.remessa_id')->join('products as p', 'p.id', '=', 'i.product_id')
                ->where('r.business_id', $biz)->where('p.enable_stock', 1)->where('p.type', '!=', 'combo')->whereDate('r.saida_em', '<=', $fim)
                ->where(fn ($q) => $q->whereNull('r.cancelada_em')->orWhere('r.cancelada_em', '>', $fim)), 'r.location_id')
                ->get(['i.*', 'r.contact_id', 'r.tipo', 'r.cancelada_em', 'p.enable_stock']);
            foreach ($itens as $i) {
                $depois = $i->cancelada_em !== null ? (float) $i->quantidade : (float) ($acertos[$i->id] ?? 0);
                $fica = $i->cancelada_em !== null ? 0.0 : (float) $i->quantidade - (float) $i->quantidade_vendida - (float) $i->quantidade_devolvida;
                if ($i->tipo === 'reserva') {
                    $m[(int) $i->variation_id] ??= ['nosso' => 0.0, 'outros' => []];
                    $m[(int) $i->variation_id]['nosso'] += $fica;
                } elseif ($depois + $fica > 0) {
                    $anota((int) $i->variation_id, -$depois, '1', (int) $i->contact_id, $depois + $fica);
                }
            }
        }

        // Consignado pelo fornecedor: está no saldo, mas é dele até vender.
        $consignado = $semFiliais(DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.business_id', $biz)->where('t.type', 'purchase')
            ->where('t.sub_type', ConsignadoDoFornecedor::ENTRADA)->where('t.status', 'received')->where('t.transaction_date', '<=', $fim), 't.location_id')
            ->get(['l.id', 'l.variation_id', 'l.quantity', 'l.quantity_returned', 't.contact_id', 't.id as compra']);
        foreach ($consignado as $l) {
            $saiu = DB::table('transaction_sell_lines_purchase_lines as x')->leftJoin('transaction_sell_lines as s', 's.id', '=', 'x.sell_line_id')->leftJoin('stock_adjustment_lines as a', 'a.id', '=', 'x.stock_adjustment_line_id')
                ->join('transactions as t', fn ($j) => $j->on('t.id', '=', DB::raw('COALESCE(s.transaction_id, a.transaction_id)')))->where('t.business_id', $biz)
                ->where('x.purchase_line_id', $l->id)->where('t.transaction_date', '<=', $fim)->sum(DB::raw('x.quantity - x.qty_returned'));
            $voltou = DB::table('transactions')->where('business_id', $biz)->where('type', 'purchase_return')->where('return_parent_id', $l->compra)->where('transaction_date', '<=', $fim)->exists() ? (float) $l->quantity_returned : 0.0;
            $q = round((float) $l->quantity - (float) $saiu - $voltou, 4);
            if ($q > 0) {
                $anota((int) $l->variation_id, -$q, '2', (int) $l->contact_id, $q);
            }
        }

        if (Schema::hasTable('loja_faccao_ordens') && ($n = DB::table('loja_faccao_ordens')->where('business_id', $biz)->where('situacao', 'na_faccao')->where('enviada_em', '<=', $fim)->count()) > 0) {
            $avisos[] = "Bloco K: {$n} ordem(ns) de facção em aberto. O tecido que está na facção já saiu do saldo daqui: o contador inclui como estoque da empresa com terceiros.";
        }
        foreach ($semDocumento as $aviso) {
            $avisos[] = (string) $aviso;
        }

        return $m;
    }

    /** @param array<string,array<string,string>> $participantes @param list<string> $avisos @return ?string o código no 0150 */
    private function participante(int $biz, int $contato, array &$participantes, array &$avisos): ?string
    {
        $c = DB::table('contacts')->where('business_id', $biz)->where('id', $contato)->first();
        $doc = $c === null ? '' : Cnpj::documentoFiscal((string) (($c->tax_number ?? '') ?: ($c->cpf_cnpj ?? '')));
        $nome = $c === null ? 'contato excluído' : (string) (($c->supplier_business_name ?? '') ?: $c->name);
        if (! in_array(strlen($doc), [11, 14], true)) {
            $avisos[] = "Bloco K: \"{$nome}\" tem mercadoria envolvida e está sem CPF ou CNPJ. Ela foi contada como estoque da casa; complete o cadastro.";

            return null;
        }
        $municipio = (string) preg_replace('/\D/', '', (string) ($c->city_code ?? ''));
        if (strlen($municipio) !== 7) {
            $avisos[] = "Bloco K: falta a cidade de \"{$nome}\" no cadastro, e o programa da Receita vai pedir.";
        }
        $participantes["P-{$doc}"] ??= ['cod' => "P-{$doc}", 'nome' => $nome, 'cnpj' => strlen($doc) === 14 ? $doc : '', 'cpf' => strlen($doc) === 11 ? $doc : '',
            'ie' => (string) preg_replace('/\D/', '', (string) (($c->inscricao_estadual ?? '') ?: ($c->ie ?? ''))), 'cod_mun' => strlen($municipio) === 7 ? $municipio : '', 'suframa' => '',
            'end' => (string) ($c->address_line_1 ?? ''), 'num' => (string) ($c->numero ?? ''), 'compl' => (string) ($c->address_line_2 ?? ''), 'bairro' => (string) ($c->neighborhood ?? '')];

        return "P-{$doc}";
    }

    /** O arquivo é de um CNPJ. A filial com CNPJ próprio entrega o dela. @param list<string> $avisos @return list<int> */
    private function filiaisDeOutroCnpj(int $biz, array &$avisos): array
    {
        $so = fn (?string $v): string => Cnpj::documentoFiscal((string) $v);
        $meu = $so(CnpjDoEmitente::obrigatorio($biz));
        $outras = DB::table('business_locations')->where('business_id', $biz)->get(['id', 'name', 'cnpj'])->filter(fn (object $l): bool => strlen($so($l->cnpj)) === 14 && $so($l->cnpj) !== $meu);
        if ($outras->isNotEmpty()) {
            $avisos[] = 'Bloco K: fora deste arquivo o estoque de ' . $outras->pluck('name')->implode(', ') . ', que tem CNPJ próprio e entrega o arquivo dela.';
        }

        return array_map('intval', $outras->pluck('id')->values()->all());
    }

    /** Variações com ficha técnica: o que a empresa fabrica é produto acabado, ainda que também compre pronto. @return array<int,int> */
    private function produzidos(int $biz): array
    {
        return ! Schema::hasTable('mfg_recipes') ? [] : DB::table('mfg_recipes as r')->join('products as p', 'p.id', '=', 'r.product_id')->where('p.business_id', $biz)->pluck('r.id', 'r.variation_id')->all();
    }

    /**
     * O que foi declarado em cada mês do mesmo ano, antes deste: o K200 do arquivo guardado mais as correções dos seguintes.
     * O inventário é o de 31/12, então a correção não passa do ano. O mês com um arquivo faltando depois dele fica de fora: a
     * correção pode já ter ido no que falta, e sairia de novo.
     *
     * @param list<string> $avisos
     * @return array<string,array<string,float>> dia => chave => quantidade
     */
    private function entregues(int $biz, CarbonImmutable $ini, array &$avisos): array
    {
        $guardados = SpedEntregue::where('business_id', $biz)->where('competencia', '>=', $ini->startOfYear()->toDateString())->where('competencia', '<', $ini->toDateString())->orderBy('competencia')->get();
        $tenho = [];
        foreach ($guardados as $g) {
            $tenho[$g->competencia->month] = true;
        }
        $faltam = $parados = [];
        for ($mes = 1; $mes < $ini->month; $mes++) {
            if (! array_key_exists($mes, $tenho)) {
                $faltam[$mes] = sprintf('%02d/%d', $mes, $ini->year);
            }
        }
        if ($faltam !== []) {
            $avisos[] = 'Bloco K: falta guardar o arquivo entregue de ' . implode(', ', $faltam) . '. Sem ele o sistema não sabe se há correção a fazer.';
        }
        $ultimoQueFalta = $faltam === [] ? 0 : max(array_keys($faltam));
        $dias = [];
        foreach ($guardados as $g) {
            if ($g->saldos === null) {
                $avisos[] = "Bloco K: o arquivo entregue de {$g->competencia->format('m/Y')} não tinha saldos. Corrigir esse mês é por arquivo retificador, com o contador.";
                continue;
            }
            if ($g->competencia->month < $ultimoQueFalta) {
                $parados[$g->competencia->month] = $g->competencia->format('m/Y');
                continue;
            }
            $dias[$g->competencia->endOfMonth()->toDateString()] = $g->saldos;
        }
        if ($parados !== []) {
            $primeiro = min(array_keys($parados));
            $depois = array_filter($faltam, fn (int $mes): bool => $mes > $primeiro, ARRAY_FILTER_USE_KEY);
            $avisos[] = 'Bloco K: ' . implode(', ', $parados) . ' ficou sem correção neste arquivo. Guarde antes o entregue de ' . implode(', ', $depois) . ': a correção pode já ter ido nele.';
        }
        foreach ($guardados as $g) {
            foreach ($g->correcoes ?? [] as $c) {
                if (isset($dias[$c['dia']])) {
                    $dias[$c['dia']][$c['chave']] = round(($dias[$c['dia']][$c['chave']] ?? 0.0) + $c['diferenca'], 3);
                }
            }
        }

        return $dias;
    }
}
