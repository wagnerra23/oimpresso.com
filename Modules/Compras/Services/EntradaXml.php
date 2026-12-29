<?php

declare(strict_types=1);

namespace Modules\Compras\Services;

use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Models\NfeDfeItem;
use Modules\NfeBrasil\Models\NfeDfeRecebido;
use Modules\NfeBrasil\Services\Entrada\LeitorNfeEntrada;
use Modules\NfeBrasil\Support\ArquivoFiscal;

/**
 * Entrada pelo XML da nota (chave `entrada_xml`): as notas do fornecedor que esperam virar compra e a conferência, linha
 * por linha. Só lê; quem grava é CompraPelaNota. O XML é lido e guardado pelo NfeBrasil (ImportarXmlEntradaService).
 *
 * Cada linha chega com a peça sugerida, e o motivo aparece na tela:
 *  - `lembrada`: o mesmo código deste fornecedor já foi casado antes (`compras_produto_fornecedor`);
 *  - `ean`: o código de barras da nota é o de uma peça da loja;
 *  - `nome`: a descrição da nota é o nome de uma peça.
 * Tier 0: nota, peça, fornecedor e memória só da empresa.
 */
final class EntradaXml
{
    public const REGRA = 'entrada_xml';

    /** @return list<array<string, mixed>> as que esperam primeiro; depois as últimas que já viraram compra */
    public function notas(int $businessId): array
    {
        $base = fn () => NfeDfeRecebido::query()->leftJoin('transactions as t', fn ($j) => $j->on('t.id', '=', 'nfe_dfe_recebidos.transaction_id')->where('t.business_id', $businessId))
            ->where('nfe_dfe_recebidos.business_id', $businessId)->orderByDesc('nfe_dfe_recebidos.data_emissao')->orderByDesc('nfe_dfe_recebidos.id')
            ->select('nfe_dfe_recebidos.id', 'nfe_dfe_recebidos.chave_44', 'nfe_dfe_recebidos.nome_emitente', 'nfe_dfe_recebidos.valor_total', 'nfe_dfe_recebidos.data_emissao', 'nfe_dfe_recebidos.origem', 'nfe_dfe_recebidos.transaction_id', 't.ref_no')->toBase();

        return $base()->whereNull('nfe_dfe_recebidos.transaction_id')->limit(100)->get()->concat($base()->whereNotNull('nfe_dfe_recebidos.transaction_id')->limit(20)->get())
            ->map(fn (object $n) => [
                'id' => (int) $n->id, 'fornecedor' => (string) $n->nome_emitente, 'numero' => self::numero((string) $n->chave_44),
                'emissao' => substr((string) $n->data_emissao, 0, 10), 'origem' => (string) $n->origem, 'valor' => round((float) $n->valor_total, 2),
                'compra' => $n->transaction_id === null ? null : ['id' => (int) $n->transaction_id, 'ref' => (string) $n->ref_no],
            ])->all();
    }

    /** @return array<string, mixed> */
    public function conferir(int $businessId, NfeDfeRecebido $nota): array
    {
        $fornecedor = $this->fornecedor($businessId, (string) $nota->cnpj_emitente);
        $itens = $this->itens($businessId, $nota);
        $sugestoes = $this->sugestoes($businessId, (string) $nota->cnpj_emitente, $itens);
        $conta = $this->conta($nota);

        return [
            'id' => (int) $nota->id, 'numero' => self::numero((string) $nota->chave_44), 'emissao' => $nota->data_emissao->format('Y-m-d'), 'valor' => round((float) $nota->valor_total, 2),
            'fornecedor' => ['nome' => (string) $nota->nome_emitente, 'cnpj' => (string) $nota->cnpj_emitente, 'cadastrado' => $fornecedor],
            'conta' => $conta,
            'linhas' => array_map(fn (NfeDfeItem $i) => [
                'item_id' => (int) $i->id, 'codigo' => (string) $i->getAttribute('codigo_fornecedor'), 'ean' => $i->getAttribute('ean'), 'descricao' => (string) $i->descricao, 'ncm' => (string) $i->ncm,
                'unidade' => (string) $i->getAttribute('unidade'), 'quantidade' => (float) $i->quantidade, 'valor' => round((float) $i->valor_total, 2), 'sugestao' => $sugestoes[(int) $i->id] ?? null,
            ], $itens),
        ];
    }

    /** Os itens como estão no XML, na ordem de {@see itens}. @return list<array<string, mixed>> */
    public function itensDoXml(NfeDfeRecebido $nota): array
    {
        $xml = ArquivoFiscal::ler($nota->xml_path);

        return $xml === null ? [] : LeitorNfeEntrada::ler($xml)['itens'];
    }

    /** @return list<NfeDfeItem> */
    public function itens(int $businessId, NfeDfeRecebido $nota): array
    {
        return NfeDfeItem::query()->where('business_id', $businessId)->where('dfe_recebido_id', $nota->id)->orderBy('id')->get()->all();
    }

    /** @return array{id: int, nome: string}|null */
    public function fornecedor(int $businessId, string $cnpj): ?array
    {
        $so = fn (string $coluna) => "REPLACE(REPLACE(REPLACE(REPLACE({$coluna}, '.', ''), '/', ''), '-', ''), ' ', '') = ?";
        $c = ! in_array(strlen($cnpj), [11, 14], true) ? null : DB::table('contacts')->where('business_id', $businessId)->whereNull('deleted_at')->whereIn('type', ['supplier', 'both'])
            ->where(fn ($q) => $q->whereRaw($so('tax_number'), [$cnpj])->orWhereRaw($so('cpf_cnpj'), [$cnpj]))->orderBy('id')->first(['id', 'name', 'supplier_business_name']);

        return $c === null ? null : ['id' => (int) $c->id, 'nome' => (string) ($c->supplier_business_name ?: $c->name)];
    }

    /**
     * Como o total da nota se divide na compra, em reais: produtos − desconto + frete + outras (IPI, ST, seguro e
     * outras despesas). `erro` quando as partes não dão o total: aí a nota não vira compra.
     *
     * @return array{produtos: float, desconto: float, frete: float, outras: float, parcelas: list<array{vencimento: string, valor: float}>, erro: string|null}
     */
    public function conta(NfeDfeRecebido $nota): array
    {
        $xml = ArquivoFiscal::ler($nota->xml_path);
        $vazia = ['produtos' => 0.0, 'desconto' => 0.0, 'frete' => 0.0, 'outras' => 0.0, 'parcelas' => []];
        if ($nota->canceladaPeloFornecedor()) {
            return $vazia + ['erro' => NfeDfeRecebido::AVISO_CANCELADA];
        }
        if ($xml === null) {
            return $vazia + ['erro' => 'O arquivo desta nota não foi encontrado. Envie o XML de novo ou lance a compra à mão.'];
        }
        try {
            $lida = LeitorNfeEntrada::ler($xml);
        } catch (\InvalidArgumentException $e) {
            return $vazia + ['erro' => $e->getMessage()];
        }
        $c = fn (float $v): int => (int) round($v * 100);
        $t = array_map($c, $lida['totais']);
        $produtos = array_sum(array_map(fn (array $i) => $c((float) $i['valor_total']), $lida['itens']));
        $outras = $t['vST'] + $t['vFCPST'] + $t['vSeg'] + $t['vOutro'] + $t['vII'] + $t['vIPI'] + $t['vIPIDevol'];
        $total = $c((float) $nota->valor_total);
        $desconto = $t['vDesc'];
        // O ICMS desonerado só abate o total quando o fornecedor marcou assim: vale a conta que fecha.
        if ($produtos - $desconto + $t['vFrete'] + $outras !== $total) {
            $desconto += $t['vICMSDeson'];
        }
        $fecha = $produtos - $desconto + $t['vFrete'] + $outras === $total;
        $parcelas = array_values(array_filter($lida['duplicatas'], fn (array $d) => $d['vencimento'] !== '' && $d['valor'] > 0));

        return [
            'produtos' => $produtos / 100, 'desconto' => $desconto / 100, 'frete' => $t['vFrete'] / 100, 'outras' => $outras / 100,
            'parcelas' => $c(array_sum(array_column($parcelas, 'valor'))) === $total ? $parcelas : [],
            'erro' => $fecha ? null : 'As partes desta nota não somam o total dela. Confira com o fornecedor ou lance a compra à mão.',
        ];
    }

    /**
     * @param  list<NfeDfeItem>  $itens
     * @return array<int, array{motivo: string, product_id: int, produto: string, variation_id: int|null, grade: string}>
     */
    private function sugestoes(int $businessId, string $cnpj, array $itens): array
    {
        $pecas = fn () => DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $businessId)
            ->whereNull('v.deleted_at')->whereNull('p.deleted_at')->where('p.is_inactive', 0)->whereIn('p.type', ['single', 'variable'])
            ->select('v.id as variation_id', 'v.name as grade', 'v.sub_sku', 'v.ean', 'p.id as product_id', 'p.name as produto', 'p.sku', 'p.type')->orderBy('v.id');
        $codigos = array_values(array_unique(array_filter(array_map(fn ($i) => (string) $i->getAttribute('codigo_fornecedor'), $itens))));
        $eans = array_values(array_unique(array_filter(array_map(fn ($i) => (string) $i->getAttribute('ean'), $itens))));
        $nomes = array_values(array_unique(array_map(fn ($i) => (string) $i->descricao, $itens)));

        $lembradas = $pecas()->join('compras_produto_fornecedor as m', 'm.variation_id', '=', 'v.id')->where('m.business_id', $businessId)
            ->where('m.cnpj_fornecedor', $cnpj)->whereIn('m.codigo_fornecedor', $codigos)->addSelect('m.codigo_fornecedor', 'm.abre_grade')->get()->keyBy('codigo_fornecedor');
        $porEan = $pecas()->where(fn ($q) => $q->whereIn('v.ean', $eans)->orWhereIn('v.sub_sku', $eans)->orWhereIn('p.sku', $eans))->get();
        $porNome = $pecas()->whereIn('p.name', $nomes)->get()->groupBy(fn ($v) => mb_strtolower((string) $v->produto));

        $saida = [];
        foreach ($itens as $i) {
            $motivo = 'lembrada';
            $v = $lembradas->get((string) $i->getAttribute('codigo_fornecedor'));
            $abre = (bool) ($v->abre_grade ?? false);
            if ($v === null && $i->getAttribute('ean') !== null) {
                $motivo = 'ean';
                $ean = (string) $i->getAttribute('ean');
                $v = $porEan->firstWhere('ean', $ean) ?? $porEan->firstWhere('sub_sku', $ean) ?? $porEan->firstWhere('sku', $ean);
                // Código da peça inteira, e não de um tamanho: falta dizer os tamanhos.
                $abre = $v !== null && $v->type === 'variable' && ! in_array($ean, [(string) $v->ean, (string) $v->sub_sku], true);
            }
            if ($v === null) {
                $motivo = 'nome';
                $v = $porNome->get(mb_strtolower((string) $i->descricao))?->first();
                $abre = $v !== null && $v->type === 'variable';
            }
            if ($v !== null) {
                $saida[(int) $i->id] = ['motivo' => $motivo, 'product_id' => (int) $v->product_id, 'produto' => (string) $v->produto,
                    'variation_id' => $abre ? null : (int) $v->variation_id, 'grade' => $abre || $v->grade === 'DUMMY' ? '' : (string) $v->grade];
            }
        }

        return $saida;
    }

    /** O número da NF-e está dentro da chave (posições 26 a 34). */
    public static function numero(string $chave): string
    {
        return ltrim(substr($chave, 25, 9), '0') ?: '0';
    }
}
