<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Operacoes;

use App\Domain\Produto\CodigoDeBarras;
use App\Support\BR\EnderecoDoContato;
use DOMDocument;
use DOMElement;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Models\NfeBusinessConfig;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Models\NfeOperacaoFiscal;
use Modules\NfeBrasil\Services\DevolucaoService;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NfeBrasil\Services\MotorTributarioService;
use Modules\NfeBrasil\Services\NfeService;
use Modules\NfeBrasil\Services\Tributacao\GtinCest;
use Modules\NfeBrasil\Services\Tributacao\IbsCbsDoItem;
use Modules\NfeBrasil\Support\ArquivoFiscal;
use RuntimeException;

/**
 * NF-e de operação que não é venda (CatalogoDeOperacoes): remessa, retorno, consignação, entrega futura,
 * transferência, complemento e estorno. Só a nota: não mexe em estoque nem no Financeiro, e quem chama
 * vê isso escrito na tela. Função desligada por empresa (FuncoesDoFiscal `operacoes`).
 *
 * Pedido: operacao, contact_id ou local_destino (transferência), origem_id (nota já emitida), itens
 * [{product_id|n_item, quantidade, valor, extra}], extra (os `campos` da operação), fabricado, observacao e `pedido`, o número único da tela que impede a nota repetida.
 */
final class NotaDeOperacao
{
    public function __construct(
        private readonly NfeService $nfe,
        private readonly DevolucaoService $devolucao,
        private readonly MotorTributarioService $motor,
    ) {}

    /** @param array<string,mixed> $pedido */
    public function emitir(int $businessId, array $pedido): NfeEmissao
    {
        $token = (string) ($pedido['pedido'] ?? '');
        if ($token === '') {
            throw new RuntimeException('Pedido sem identificação. Abra a tela de novo.');
        }
        $trava = Cache::lock("nfebrasil:operacao:{$businessId}:{$token}", NfeService::TRAVA_EMISSAO_SEGUNDOS);
        if (! $trava->get()) {
            throw new RuntimeException('Esta nota já está sendo emitida. Aguarde o resultado.');
        }
        try {
            return NfeEmissao::where('business_id', $businessId)->where('metadata->operacao->pedido', $token)
                ->whereNotIn('status', ['rejeitada'])->orderByDesc('id')->first()
                ?? $this->nfe->emitir($businessId, $this->dados($businessId, $pedido));
        } finally {
            $trava->release();
        }
    }

    /** O XML que sairia, sem reservar número, assinar nem enviar. @param array<string,mixed> $pedido */
    public function previa(int $businessId, array $pedido): string
    {
        return $this->nfe->previaXml($businessId, $this->dados($businessId, $pedido));
    }

    /** Itens da nota de origem para a tela escolher. @return list<array{n_item:int,nome:string,quantidade:float,valor:float,icms:float}> */
    public function itensDaNota(int $businessId, int $id): array
    {
        try {
            $itens = $this->origem($businessId, $id)['itens'];
        } catch (RuntimeException) {
            return []; // sem o XML guardado a nota não serve de origem
        }

        return array_map(fn (int $n, array $i) => ['n_item' => $n, 'nome' => $i['xprod'], 'quantidade' => $i['quantidade'], 'valor' => $i['valor_unitario'], 'icms' => $i['picms']],
            array_keys($itens), $itens);
    }

    /**
     * @param array<string,mixed> $pedido
     * @return array<string,mixed> o que vai para NfeService::emitir
     */
    public function dados(int $businessId, array $pedido): array
    {
        if (! FuncoesDoFiscal::ligada($businessId, 'operacoes')) {
            throw new RuntimeException('Notas de remessa e outras operações estão desligadas nesta empresa.');
        }
        $chave = (string) ($pedido['operacao'] ?? '');
        $op = CatalogoDeOperacoes::de($chave);
        $origem = $op['origem'] ? $this->origem($businessId, (int) ($pedido['origem_id'] ?? 0)) : null;
        $business = DB::table('business')->where('id', $businessId)->first() ?? throw new RuntimeException('Empresa não encontrada.');
        $local = $origem !== null ? $origem['nota']->getAttribute('location_id') : ($pedido['location_id'] ?? null);
        $emitente = $this->nfe->resolverEmitente($business, $local === null ? null : (int) $local, '55');

        $dados = $chave === 'estorno'
            ? $this->estorno($businessId, $origem)
            : $this->montar($businessId, $op, $chave, $pedido, $origem, $emitente, $business);

        $obs = trim((string) ($pedido['observacao'] ?? ''));
        $texto = $origem === null ? '' : " Ref. NF-e {$origem['nota']->numero}, chave {$origem['nota']->chave_44}.";

        return array_filter([
            'emit'        => $emitente['emit'] ?: null,
            'serie'       => $emitente['serie'],
            'location_id' => $emitente['location_id'],
        ], fn ($v) => $v !== null) + $dados + [
            'modelo'   => '55',
            'nat_op'   => $op['nat'],
            'fin_nfe'  => $op['fin'],
            'tp_nf'    => $op['entrada'] ? 0 : 1,
            'ref_nfe'  => $origem === null ? null : (string) $origem['nota']->chave_44,
            'inf_cpl'  => trim($op['nome'] . '.' . $texto . ($obs !== '' ? " {$obs}" : '')),
            'metadata' => ['operacao' => array_filter([
                'chave' => $chave, 'pedido' => (string) ($pedido['pedido'] ?? ''), 'origem_id' => $origem === null ? null : (int) $origem['nota']->id,
                'itens' => $origem === null ? null : array_column($this->pedidos($pedido), 'quantidade', 'n_item'),
            ], fn ($v) => $v !== null)],
        ];
    }

    /**
     * @param array<string,mixed> $op
     * @param array<string,mixed> $pedido
     * @param array{nota:NfeEmissao,dom:DOMDocument,itens:array<int,array<string,mixed>>}|null $origem
     * @param array<string,mixed> $emitente
     * @return array<string,mixed>
     */
    private function montar(int $businessId, array $op, string $chave, array $pedido, ?array $origem, array $emitente, object $business): array
    {
        $dest = $origem !== null
            ? $this->destDaOrigem($origem['dom'])
            : ($op['exterior'] ? $this->exterior($businessId, (int) ($pedido['contact_id'] ?? 0), $this->extra($op['campos'], $pedido)) : ($op['filial'] ? $this->filial($business, (int) ($pedido['local_destino'] ?? 0), $emitente) : $this->contato($businessId, (int) ($pedido['contact_id'] ?? 0), $emitente['uf'])));
        $extra = $this->extra($op['campos'], $pedido);
        $fabricado = $op['fabrica'] && ! empty($pedido['fabricado']);
        $mesmaUf = $dest['uf'] === $emitente['uf'];
        $linhas = $origem === null ? $this->linhasDosProdutos($businessId, $this->pedidos($pedido)) : $this->linhasDaOrigem($businessId, $origem, $this->pedidos($pedido), $chave);

        if ($chave === 'complemento_icms') {
            return ['dest' => $dest] + $this->complementoDeIcms($linhas);
        }

        $config = NfeBusinessConfig::where('business_id', $businessId)->first();
        $normal = $emitente['crt'] !== null ? $emitente['crt'] === 3 : in_array($config?->regime, ['lucro_presumido', 'lucro_real'], true);
        // R-NFE-049: acima do sublimite (CRT 2) o ICMS vai com CST; o PIS e a COFINS seguem os do Simples.
        $crtDaNota = $this->nfe->crtDaNota($business, $emitente['emit']);
        $usaCst = $normal || $crtDaNota === 2;
        $cfop = $op['cfop'] === null ? null : CatalogoDeOperacoes::cfop($op['cfop'], $op['entrada'], $mesmaUf, $fabricado);
        // As contas da importação e da Zona Franca são da lei, não da natureza cadastrada.
        $natureza = $cfop === null || in_array($chave, ['importacao', 'zona_franca'], true) ? null : NfeOperacaoFiscal::where('business_id', $businessId)->where('ativa', true)->whereNotNull('config_tela')
            ->whereIn('cfop', $op['campos'] !== [] ? [$cfop] : [$cfop, '5' . substr($cfop, 1), '1' . substr($cfop, 1)])->orderBy('id')->first();

        $total = round(array_sum(array_map(fn ($l) => round($l['quantidade'] * $l['valor_unitario'], 2), $linhas)), 2);
        $itens = $this->nfe->montarItensNfe(
            linhas: $linhas, valorNota: $total, frete: 0.0,
            ncmDefault: (string) ($config?->tributacao_default['ncm_default'] ?? $business->ncm_padrao ?? ''),
            motor: $this->motor, businessId: $businessId, ufOrigem: $emitente['uf'], ufDestino: $op['exterior'] ? $emitente['uf'] : $dest['uf'],
            crtEmitente: $emitente['crt'], operacaoId: $natureza?->id, crtDaNota: $crtDaNota,
        );
        if ($cfop !== null) {
            $itens['dets'] = NfeService::comCfop($itens['dets'], $cfop);
        } else { // complemento de preço: o CFOP de cada item é o da nota original
            foreach ($itens['dets'] as $i => &$det) {
                $det['cfop'] = $linhas[$i]['cfop'];
            }
            unset($det);
        }
        if ($natureza === null) {
            $itens = $op['imposto'] ? $itens : self::semImposto($itens, $usaCst, (string) $op['cst'], $op['csosn'], $op['pc'] ?? ($normal ? '08' : '49'));
            $itens = $op['ibs'] ? $itens : self::semIbsCbs($itens, $op['classe']);
        }
        if ($chave === 'importacao') {
            $itens = OperacaoEspecial::importacao($itens, $this->pedidos($pedido), $extra, $usaCst, $fabricado);
        } elseif ($chave === 'zona_franca') {
            $dest['isuf'] = (string) preg_replace('/\D/', '', OperacaoEspecial::obrigatorio($extra, 'suframa', 'a inscrição do cliente na SUFRAMA'));
            if (! in_array(strlen($dest['isuf']), [8, 9], true)) {
                throw new RuntimeException('A inscrição na SUFRAMA tem 8 ou 9 números.');
            }
            $itens = OperacaoEspecial::zonaFranca($itens, (string) $emitente['uf'], (string) $dest['uf'], $normal);
        }

        return [
            'dest'        => $dest,
            'exporta'     => $chave === 'exportacao' ? ['uf' => OperacaoEspecial::uf($extra['embarque_uf'] ?? '', 'do embarque'),
                'local' => mb_substr(OperacaoEspecial::obrigatorio($extra, 'embarque_local', 'o local do embarque'), 0, 60)] : null,
            'dets'        => $itens['dets'],
            'total'       => $itens['total'],
            'valor_total' => $itens['total']['v_nf'],
            'pag'         => $op['cobra']
                ? [['indpag' => 1, 'tpag' => '99', 'xpag' => 'A prazo', 'vpag' => $itens['total']['v_nf']]]
                : [['tpag' => '90', 'vpag' => 0]],
        ] + ($chave === 'produtor_rural' ? self::notaDoProdutor($extra, $dest) : []);
    }

    /**
     * @param array{dets:list<array<string,mixed>>,total:array<string,float>} $itens
     * @return array{dets:list<array<string,mixed>>,total:array<string,float>}
     */
    private static function semImposto(array $itens, bool $usaCst, string $cst, string $csosn, string $pc): array
    {
        foreach ($itens['dets'] as &$det) {
            $det = [
                'icms'   => ['cst_csosn' => $usaCst ? $cst : $csosn, 'orig' => $det['icms']['orig'] ?? 0, 'vbc' => 0.0, 'picms' => 0.0, 'vicms' => 0.0, 'pred_bc' => 0.0, 'st' => null],
                'pis'    => ['cst' => $pc, 'vbc' => 0.0, 'ppis' => 0.0, 'vpis' => 0.0],
                'cofins' => ['cst' => $pc, 'vbc' => 0.0, 'pcofins' => 0.0, 'vcofins' => 0.0],
                'ipi'    => null, 'difal' => null, 'cbenef' => null,
            ] + $det;
        }
        unset($det);
        $t = $itens['total'];
        $soma = $t['v_prod'];
        $itens['total'] = array_merge(array_fill_keys(array_keys($t), 0.0), ['v_prod' => $soma, 'v_nf' => $soma, 'v_ibs' => $t['v_ibs'], 'v_cbs' => $t['v_cbs']]);

        return $itens;
    }

    /**
     * CST 410 (imunidade e não incidência): vai só o código, sem base nem valor.
     *
     * @param array{dets:list<array<string,mixed>>,total:array<string,float>} $itens
     * @return array{dets:list<array<string,mixed>>,total:array<string,float>}
     */
    private static function semIbsCbs(array $itens, string $classe): array
    {
        $partes = IbsCbsDoItem::campos('410', 0.0, ['uf' => 0.0, 'mun' => 0.0, 'cbs' => 0.0])['ibs_cbs'];
        foreach ($itens['dets'] as &$det) {
            $det['ibscbs'] = ['cst' => '410', 'cst_cbs' => '410', 'c_class_trib' => $classe, 'vbc' => 0.0, 'aliquota_ibs' => 0.0, 'aliquota_cbs' => 0.0,
                'valor_ibs' => 0.0, 'valor_cbs' => 0.0, 'partes' => $partes];
        }
        unset($det);
        $itens['total'] = array_merge($itens['total'], ['v_ibs' => 0.0, 'v_cbs' => 0.0]);

        return $itens;
    }

    /**
     * Complemento de ICMS (finNFe 2): produto e total zerados, só a base e o imposto que faltaram.
     *
     * @param list<array<string,mixed>> $linhas
     * @return array<string,mixed>
     */
    private function complementoDeIcms(array $linhas): array
    {
        $dets = [];
        $tot = ['v_prod' => 0.0, 'v_nf' => 0.0, 'v_bc_icms' => 0.0, 'v_icms' => 0.0];
        foreach ($linhas as $l) {
            if ((float) $l['picms'] <= 0 || (float) $l['valor_unitario'] <= 0) {
                throw new RuntimeException('Informe a base que faltou de um item que destaca ICMS.');
            }
            $base = round((float) $l['valor_unitario'], 2);
            $icms = round($base * (float) $l['picms'] / 100, 2);
            $dets[] = ['cprod' => $l['cprod'], 'xprod' => mb_substr('COMPLEMENTO DE ICMS ' . $l['xprod'], 0, 120), 'ncm' => $l['ncm'], 'cfop' => $l['cfop'], 'ucm' => $l['unidade'],
                'qcom' => 0.0, 'vuncom' => 0.0, 'vprod' => 0.0, 'utrib' => $l['unidade'], 'qtrib' => 0.0, 'vuntrib' => 0.0, 'ind_tot' => 1,
                'icms' => ['cst_csosn' => '00', 'orig' => $l['origem'], 'vbc' => $base, 'picms' => (float) $l['picms'], 'vicms' => $icms],
                'pis' => ['cst' => '08'], 'cofins' => ['cst' => '08'], 'ibscbs' => []];
            $tot['v_bc_icms'] += $base;
            $tot['v_icms'] += $icms;
        }

        return ['dets' => $dets, 'total' => $tot, 'valor_total' => 0.0, 'pag' => [['tpag' => '90', 'vpag' => 0]]];
    }

    /**
     * Estorno: a nota inteira de volta, com os mesmos valores e impostos e o CFOP inverso, em finalidade de
     * ajuste. Só depois do prazo de cancelar, e uma vez por nota.
     *
     * @param array{nota:NfeEmissao,dom:DOMDocument,itens:array<int,array<string,mixed>>} $origem
     * @return array<string,mixed>
     */
    private function estorno(int $businessId, array $origem): array
    {
        if ($origem['nota']->isCancelavel()) {
            throw new RuntimeException('Esta nota ainda está no prazo de cancelar. Cancele em vez de estornar.');
        }
        $d = $this->devolucao->dadosDaDevolucao($businessId, (int) $origem['nota']->id, array_map(fn ($i) => (float) $i['quantidade'], $origem['itens']));
        $cfops = array_values(array_map(fn ($i) => CatalogoDeOperacoes::cfopInverso($i['cfop']), $origem['itens']));
        foreach ($d['dets'] as $i => &$det) {
            unset($det['dfe_referenciado']);
            $det['cfop'] = $cfops[$i];
        }
        unset($det, $d['fin_nfe'], $d['nat_op'], $d['metadata'], $d['inf_cpl'], $d['ref_nfe']);

        return $d;
    }

    /** @return array{nota:NfeEmissao,dom:DOMDocument,itens:array<int,array<string,mixed>>} */
    private function origem(int $businessId, int $id): array
    {
        $nota = NfeEmissao::where('business_id', $businessId)->where('id', $id)->first() ?? throw new RuntimeException('Escolha a nota de origem.');
        $xml = $nota->status === 'autorizada' && (string) $nota->modelo === '55' ? ArquivoFiscal::ler((string) $nota->xml_path) : null;
        $dom = new DOMDocument();
        if (! $xml || ! @$dom->loadXML($xml, LIBXML_NONET)) {
            throw new RuntimeException("A nota {$nota->numero} não serve de origem: precisa ser NF-e autorizada, com o XML guardado.");
        }
        $itens = [];
        foreach ($dom->getElementsByTagName('det') as $det) {
            $v = fn (string $tag): string => trim((string) $det->getElementsByTagName($tag)->item(0)?->textContent);
            $itens[(int) $det->getAttribute('nItem')] = ['cprod' => $v('cProd'), 'xprod' => $v('xProd'), 'ncm' => $v('NCM'), 'cfop' => $v('CFOP'), 'unidade' => $v('uCom'),
                'quantidade' => (float) $v('qCom'), 'valor_unitario' => (float) $v('vUnCom'), 'origem' => (int) $v('orig'), 'cest' => $v('CEST') ?: null,
                'picms' => (float) $v('pICMS')];
        }

        return ['nota' => $nota, 'dom' => $dom, 'itens' => $itens];
    }

    /**
     * Itens da nota de origem na quantidade pedida, sem passar do que ela ainda tem para a mesma operação.
     *
     * @param array{nota:NfeEmissao,dom:DOMDocument,itens:array<int,array<string,mixed>>} $origem
     * @param list<array{n_item:int,product_id:int,quantidade:float,valor:float}> $pedidos
     * @return list<array<string,mixed>>
     */
    private function linhasDaOrigem(int $businessId, array $origem, array $pedidos, string $chave): array
    {
        $complemento = str_starts_with($chave, 'complemento_');
        $usado = [];
        foreach (NfeEmissao::where('business_id', $businessId)->where('metadata->operacao->origem_id', (int) $origem['nota']->id)
            ->whereNotIn('status', ['rejeitada', 'denegada', 'cancelada', 'inutilizada', 'erro_envio'])->get() as $n) {
            if (! str_starts_with((string) ($n->metadata['operacao']['chave'] ?? ''), 'complemento_')) {
                foreach ((array) ($n->metadata['operacao']['itens'] ?? []) as $i => $q) {
                    $usado[(int) $i] = ($usado[(int) $i] ?? 0) + (float) $q;
                }
            }
        }
        $linhas = [];
        foreach ($pedidos as $p) {
            $item = $origem['itens'][$p['n_item']] ?? throw new RuntimeException("A nota de origem não tem o item {$p['n_item']}.");
            if (! $complemento && $p['quantidade'] > round($item['quantidade'] - ($usado[$p['n_item']] ?? 0), 4)) {
                throw new RuntimeException("Item {$p['n_item']}: a quantidade passa do que resta na nota {$origem['nota']->numero}.");
            }
            // No complemento a linha é a diferença: quantidade 1 e o valor informado.
            $linhas[] = ['sell_line_id' => null, 'product_id' => null, 'gtin' => null,
                'quantidade' => $complemento ? 1.0 : $p['quantidade'],
                'valor_unitario' => $complemento ? $p['valor'] : $item['valor_unitario'],
                'xprod' => $chave === 'complemento_preco' ? mb_substr('COMPLEMENTO DE PRECO ' . $item['xprod'], 0, 120) : $item['xprod']] + $item;
        }

        return $linhas;
    }

    /**
     * @param list<array{n_item:int,product_id:int,quantidade:float,valor:float}> $pedidos
     * @return list<array<string,mixed>>
     */
    private function linhasDosProdutos(int $businessId, array $pedidos): array
    {
        // O EAN mora na variação: o simples e o kit têm uma só. Aqui se escolhe o produto, então o variável segue sem o EAN de um tamanho.
        $produtos = DB::table('products as p')->leftJoin('units as u', 'u.id', '=', 'p.unit_id')->where('p.business_id', $businessId) // Tier 0
            ->leftJoin('variations as v', fn ($j) => $j->on('v.product_id', '=', 'p.id')->where('p.type', '!=', 'variable')->whereNull('v.deleted_at'))
            ->whereIn('p.id', array_column($pedidos, 'product_id'))->get(['p.id', 'p.name', 'p.sku', 'p.ncm', 'p.cest', 'p.origem_mercadoria', 'v.ean', 'u.short_name'])->keyBy('id');

        return array_map(function (array $p) use ($produtos): array {
            $x = $produtos[$p['product_id']] ?? throw new RuntimeException('Produto não encontrado nesta empresa.');

            return ['sell_line_id' => null, 'product_id' => (int) $x->id, 'cprod' => (string) ($x->sku ?: $x->id), 'xprod' => (string) $x->name, 'ncm' => (string) ($x->ncm ?? ''),
                'origem' => (int) ($x->origem_mercadoria ?? 0), 'unidade' => (string) ($x->short_name ?: 'UN'), 'quantidade' => $p['quantidade'], 'valor_unitario' => $p['valor'],
                'cest' => GtinCest::cest($x->cest ?? null), 'gtin' => CodigoDeBarras::daVariacao($x->ean, $x->sku)];
        }, $pedidos);
    }

    /**
     * @param array<string,mixed> $pedido
     * @return list<array{n_item:int,product_id:int,quantidade:float,valor:float}>
     */
    private function pedidos(array $pedido): array
    {
        $itens = [];
        foreach ((array) ($pedido['itens'] ?? []) as $i) {
            $q = round((float) ($i['quantidade'] ?? 0), 4);
            $v = round((float) ($i['valor'] ?? 0), 10);
            if ($q > 0 || $v > 0) {
                $itens[] = ['n_item' => (int) ($i['n_item'] ?? 0), 'product_id' => (int) ($i['product_id'] ?? 0), 'quantidade' => $q, 'valor' => $v, 'extra' => (array) ($i['extra'] ?? [])];
            }
        }
        if ($itens === [] && ($pedido['operacao'] ?? '') !== 'estorno') {
            throw new RuntimeException('Informe ao menos um item.');
        }

        return $itens;
    }

    /** Só os campos que a operação pede. @param array<string,string> $campos @param array<string,mixed> $pedido @return array<string,string> */
    private function extra(array $campos, array $pedido): array
    {
        return array_map(fn ($v): string => trim((string) $v), array_intersect_key(array_filter((array) ($pedido['extra'] ?? []), 'is_scalar'), $campos));
    }

    /**
     * Cliente ou fornecedor de outro país: sem CNPJ, com o documento de lá se houver, e o endereço no exterior.
     *
     * @param array<string,string> $extra
     * @return array<string,mixed>
     */
    private function exterior(int $businessId, int $id, array $extra): array
    {
        $c = DB::table('contacts')->where('business_id', $businessId)->where('id', $id)->whereNull('deleted_at')->first() ?? throw new RuntimeException('Escolha quem está no exterior.');
        $pais = ltrim((string) preg_replace('/\D/', '', $extra['pais_codigo'] ?? ''), '0');
        if (strlen($pais) < 2 || strlen($pais) > 4 || $pais === '1058') {
            throw new RuntimeException('Informe o código do país no Banco Central. O do Brasil não serve.');
        }

        return ['id_estrangeiro' => mb_substr((string) preg_replace('/[^0-9A-Za-z]/', '', (string) ($c->tax_number ?? '')), 0, 20), 'nome' => mb_substr((string) (($c->supplier_business_name ?? '') ?: $c->name), 0, 60),
            'ind_ie_dest' => '9', 'logradouro' => mb_substr(EnderecoDoContato::rua($c) ?: throw new RuntimeException('Falta a rua no cadastro de quem está no exterior. Preencha e emita de novo.'), 0, 60), 'numero' => mb_substr(EnderecoDoContato::numero($c) ?: 'SN', 0, 60),
            'bairro' => mb_substr(OperacaoEspecial::obrigatorio($extra, 'cidade', 'a cidade no exterior'), 0, 60), 'municipio' => 'EXTERIOR', 'cod_municipio' => '9999999', 'uf' => 'EX',
            'pais' => ['codigo' => $pais, 'nome' => mb_strtoupper(mb_substr(OperacaoEspecial::obrigatorio($extra, 'pais_nome', 'o país'), 0, 60))]];
    }

    /** A nota que o produtor emitiu: pela chave, se eletrônica, ou pelos dados do talão. @param array<string,string> $e @param array<string,mixed> $dest @return array<string,mixed> */
    private static function notaDoProdutor(array $e, array $dest): array
    {
        $chave = (string) preg_replace('/\D/', '', $e['produtor_chave'] ?? '');
        if ($chave !== '') {
            return strlen($chave) === 44 ? ['ref_nfe' => $chave] : throw new RuntimeException('A chave da nota do produtor tem 44 números.');
        }
        $numero = (int) ($e['produtor_numero'] ?? 0);
        if ($numero <= 0) {
            return [];
        }
        if (preg_match('#^(0[1-9]|1[0-2])/20(\d{2})$#', $e['produtor_mes'] ?? '', $m) !== 1) {
            throw new RuntimeException('Informe o mês e o ano da nota do produtor (mm/aaaa).');
        }

        return ['ref_nfp' => ['uf' => $dest['uf'], 'aamm' => $m[2] . $m[1], 'cnpj' => $dest['cnpj'] ?? null, 'cpf' => $dest['cpf'] ?? null, 'ie' => $dest['ie'] ?? 'ISENTO', 'serie' => (int) ($e['produtor_serie'] ?? 0), 'numero' => $numero]];
    }

    /** @return array<string,mixed> */
    private function contato(int $businessId, int $id, string $uf): array
    {
        $c = DB::table('contacts')->where('business_id', $businessId)->where('id', $id)->whereNull('deleted_at')->first() ?? throw new RuntimeException('Escolha para quem vai a nota.');

        return $this->nfe->destinatarioDoContato($c, $uf) ?? throw new RuntimeException("{$c->name} está sem CPF ou CNPJ. Complete o cadastro.");
    }

    /**
     * Outra filial da mesma empresa, com CNPJ próprio.
     *
     * @param array<string,mixed> $emitente
     * @return array<string,mixed>
     */
    private function filial(object $business, int $local, array $emitente): array
    {
        $e = $local > 0 ? $this->nfe->resolverEmitente($business, $local, '55')['emit'] : [];
        if ($e === [] || $e['cnpj'] === ($emitente['emit']['cnpj'] ?? preg_replace('/\D/', '', (string) $business->cnpj))) {
            throw new RuntimeException('Escolha uma loja com CNPJ próprio, cadastrada para emitir nota.');
        }

        return ['cnpj' => $e['cnpj'], 'nome' => mb_substr($e['razao_social'], 0, 60), 'ind_ie_dest' => '1', 'ie' => preg_replace('/\D/', '', $e['ie']), 'logradouro' => $e['logradouro'],
            'numero' => $e['numero_end'], 'bairro' => $e['bairro'], 'municipio' => $e['municipio'], 'cod_municipio' => $e['cod_municipio'], 'uf' => $e['uf'], 'cep' => $e['cep']];
    }

    /** @return array<string,mixed> */
    private function destDaOrigem(DOMDocument $dom): array
    {
        $d = $dom->getElementsByTagName('dest')->item(0);
        $v = fn (string $tag): ?string => $d instanceof DOMElement ? (trim((string) $d->getElementsByTagName($tag)->item(0)?->textContent) ?: null) : null;

        return array_filter(['cnpj' => $v('CNPJ'), 'cpf' => $v('CPF'), 'nome' => $v('xNome'), 'ind_ie_dest' => $v('indIEDest'), 'ie' => $v('IE'), 'logradouro' => $v('xLgr'),
            'numero' => $v('nro'), 'bairro' => $v('xBairro'), 'municipio' => $v('xMun'), 'cod_municipio' => $v('cMun'), 'uf' => $v('UF'), 'cep' => $v('CEP'), 'email' => $v('email')],
            fn ($x) => $x !== null);
    }
}
