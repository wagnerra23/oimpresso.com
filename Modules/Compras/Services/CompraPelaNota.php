<?php

declare(strict_types=1);

namespace Modules\Compras\Services;

use App\Services\Loja\GravarCompra;
use App\Services\Loja\NotaRepetida;
use App\Services\Loja\ParcelasDaCompra;
use App\Services\Loja\PecaNova;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use App\Transaction;
use App\Utils\ContactUtil;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\NfeBrasil\Models\NfeDfeItem;
use Modules\NfeBrasil\Models\NfeDfeRecebido;

/**
 * A nota conferida vira UMA compra, com estoque e conta a pagar (chave `entrada_xml`).
 *
 * ⚠️ VALOR E ESTOQUE:
 *  - em cada linha, as peças abertas somam a quantidade da nota (× peças por unidade, quando a nota conta caixas);
 *  - o custo da peça é (valor da linha + IPI e ST dela − o que a empresa recupera) ÷ as peças dela (ImpostoNoCusto);
 *  - total da compra = total da nota: linhas − desconto + frete + o que não está nas linhas (seguro, outras despesas e o
 *    imposto a recuperar). O que entra no custo sai de "outras", centavo por centavo;
 *  - uma vez só: a nota fica travada enquanto grava e guarda a compra que gerou. Excluir a compra solta a nota;
 *  - a mesma nota lançada antes pela foto ou à mão, sem a chave de 44 dígitos: pede confirmação (NotaRepetida).
 * O que casou fica lembrado para a próxima nota do mesmo fornecedor.
 */
final class CompraPelaNota
{
    public function __construct(
        private readonly EntradaXml $entrada,
        private readonly PecaNova $pecaNova,
        private readonly GravarCompra $compras,
        private readonly ParcelasDaCompra $parcelas,
        private readonly ContactUtil $contatos,
        private readonly NotaRepetida $repetida,
        private readonly RegrasDeSuprimentos $regras,
    ) {}

    /**
     * @param  array{location_id: int, chegou: bool, parcelas: bool, confirmar_repetida?: ?bool, linhas: list<array<string, mixed>>}  $pedido
     * @param  list<int>  $lojas  onde a peça nova passa a existir
     */
    public function gerar(int $businessId, int $userId, int $notaId, array $pedido, array $lojas): Transaction
    {
        return DB::transaction(function () use ($businessId, $userId, $notaId, $pedido, $lojas) {
            $nota = NfeDfeRecebido::query()->where('business_id', $businessId)->lockForUpdate()->findOrFail($notaId);
            $ja = DB::table('transactions')->where('business_id', $businessId)->where('type', 'purchase')
                ->where(fn ($q) => $q->where('id', (int) $nota->getAttribute('transaction_id'))->orWhere('chave_entrada', $nota->chave_44))->value('ref_no');
            if ($nota->getAttribute('transaction_id') !== null || $ja !== null) {
                $this->recusar("Esta nota já entrou na compra {$ja}. Não dá para lançar de novo.");
            }
            $conta = $this->entrada->conta($nota);
            if ($conta['erro'] !== null) {
                $this->recusar($conta['erro']);
            }
            $fornecedor = $this->entrada->fornecedor($businessId, (string) $nota->cnpj_emitente)['id'] ?? null;
            if ($fornecedor !== null) {
                $this->repetida->conferir($businessId, $fornecedor, EntradaXml::numero((string) $nota->chave_44), (bool) ($pedido['confirmar_repetida'] ?? false));
            }
            $itens = collect($this->entrada->itens($businessId, $nota))->keyBy('id');
            $linhas = collect($pedido['linhas'])->keyBy('item_id');
            if ($itens->isEmpty() || $itens->keys()->sort()->values()->all() !== $linhas->keys()->sort()->values()->all()) {
                $this->recusar('Confira todas as linhas da nota antes de gerar a compra.');
            }

            $pecas = [];
            foreach ($itens as $id => $item) {
                $pecas[$id] = $this->abrir($item, $linhas[$id]);
            }
            // Imposto de cada linha. Sem ele no XML do item (ou se não couber no total da nota), a conta é a dos produtos.
            $c = fn (float $v): int => (int) round($v * 100);
            $foraDoCusto = (int) $this->regras->valor($businessId, 'impostos_fora_do_custo');
            $doXml = $this->entrada->itensDoXml($nota);
            $impostos = count($doXml) === $itens->count() ? array_map(fn (array $i) => ImpostoNoCusto::doItem($i, $foraDoCusto), $doXml) : [];
            if ($c(array_sum(array_column($impostos, 'por_fora'))) > $c($conta['outras'])) {
                $impostos = [];
            }
            foreach ($itens->keys()->all() as $n => $id) {
                $i = $impostos[$n] ?? ['por_fora' => 0.0, 'recuperado' => 0.0, 'no_item' => 0.0];
                $pecas[$id]['imposto'] = $i['no_item'] / $pecas[$id]['total'];
                $pecas[$id]['custo'] = ((float) $itens[$id]->valor_total + $i['por_fora'] - $i['recuperado']) / $pecas[$id]['total'];
            }
            $noCusto = $c(array_sum(array_column($impostos, 'por_fora'))) - $c($recuperado = array_sum(array_column($impostos, 'recuperado')));
            $foraDasLinhas = ($c($conta['outras']) - $noCusto) / 100;
            $this->pecasDaEmpresa($businessId, $pecas);
            $novas = $this->criarNovas($businessId, $userId, $itens->all(), $linhas->all(), $pecas, $lojas);

            $daCompra = [];
            foreach ($itens as $id => $item) {
                foreach ($pecas[$id]['pecas'] as $k => $p) {
                    $pecas[$id]['pecas'][$k] = $p = ($novas[$id][$p['grade'] ?? ''] ?? []) + $p;
                    $daCompra[] = ['product_id' => $p['product_id'], 'variation_id' => $p['variation_id'], 'quantidade' => $p['quantidade'],
                        'custo' => round($pecas[$id]['custo'], 10), 'imposto' => round($pecas[$id]['imposto'], 10)];
                }
            }

            $compra = $this->compras->gravar($businessId, $userId, [
                'contact_id' => $fornecedor ?? $this->cadastrarFornecedor($businessId, $userId, $nota),
                'location_id' => $pedido['location_id'], 'status' => $pedido['chegou'] ? 'received' : 'pending',
                'total_before_tax' => ($c($conta['produtos']) + $noCusto) / 100, 'discount_amount' => $conta['desconto'], 'shipping_charges' => $conta['frete'],
                'additional_expense_key_1' => $foraDasLinhas > 0 ? ($recuperado > 0 ? 'Imposto a recuperar, seguro e outras da nota' : 'Seguro e outras da nota') : null, 'additional_expense_value_1' => $foraDasLinhas,
                'final_total' => round((float) $nota->valor_total, 2), 'chave_entrada' => $nota->chave_44, 'numero_nfe_entrada' => (int) EntradaXml::numero((string) $nota->chave_44),
            ], $daCompra);
            if ($pedido['parcelas'] && $conta['parcelas'] !== []) {
                $this->parcelas->naCriacao($compra, array_map(fn (array $d) => ['vencimento' => $d['vencimento'], 'valor' => number_format($d['valor'], 2, '.', ''), 'forma_pagamento' => 'boleto'], $conta['parcelas']));
            }

            $nota->setAttribute('transaction_id', $compra->id);
            $nota->save();
            $this->lembrar($businessId, $userId, $nota, $itens->all(), $pecas);

            return $compra;
        });
    }

    /**
     * As peças de uma linha, conferidas contra a quantidade da nota.
     *
     * @param  array<string, mixed>  $linha
     * @return array{total: float, custo: float, imposto: float, pecas: list<array<string, mixed>>}
     */
    private function abrir(NfeDfeItem $item, array $linha): array
    {
        $dm = fn (mixed $n): int => (int) round(((float) $n) * 10000);
        $nova = isset($linha['nova']);
        $pecas = [];
        foreach ($nova ? $linha['nova']['grade'] : ($linha['pecas'] ?? []) as $p) {
            if ($dm($p['quantidade']) > 0) {
                $pecas[] = $nova ? ['grade' => trim((string) $p['nome']), 'quantidade' => (float) $p['quantidade'], 'ean' => null]
                    : ['variation_id' => (int) $p['variation_id'], 'quantidade' => (float) $p['quantidade']];
            }
        }
        $daNota = $dm((float) $item->quantidade * (float) ($linha['por_unidade'] ?? 1));
        $abertas = array_sum(array_map(fn (array $p) => $dm($p['quantidade']), $pecas));
        if ($abertas !== $daNota || $daNota <= 0) {
            $n = fn (int $v): string => rtrim(rtrim(number_format($v / 10000, 4, ',', '.'), '0'), ',');
            $this->recusar("Linha \"{$item->descricao}\": a nota traz {$n($daNota)} e você distribuiu {$n($abertas)}. As duas contas têm de bater.");
        }
        // Uma peça só na linha: o código de barras da nota é o dela.
        if ($nova && count($pecas) === 1 && (float) ($linha['por_unidade'] ?? 1) === 1.0) {
            $pecas[0]['ean'] = $item->getAttribute('ean');
        }

        // Custo e imposto por peça vêm depois, da nota inteira.
        return ['total' => $daNota / 10000, 'custo' => 0.0, 'imposto' => 0.0, 'pecas' => $pecas];
    }

    /** @param  array<int, array{total: float, custo: float, imposto: float, pecas: list<array<string, mixed>>}>  $pecas  ganha o product_id de cada peça que já existe */
    private function pecasDaEmpresa(int $businessId, array &$pecas): void
    {
        $ids = array_values(array_unique(array_filter(array_merge(...array_map(fn ($l) => array_column($l['pecas'], 'variation_id'), array_values($pecas))))));
        $daEmpresa = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $businessId)->whereNull('v.deleted_at')
            ->whereNull('p.deleted_at')->whereIn('p.type', ['single', 'variable'])->whereIn('v.id', $ids)->pluck('v.product_id', 'v.id');
        if ($daEmpresa->count() !== count($ids)) {
            $this->recusar('Uma das peças escolhidas não existe mais no cadastro. Recarregue a tela e escolha de novo.');
        }
        foreach ($pecas as $id => $linha) {
            foreach ($linha['pecas'] as $k => $p) {
                if (isset($p['variation_id'])) {
                    $pecas[$id]['pecas'][$k]['product_id'] = (int) $daEmpresa[$p['variation_id']];
                }
            }
        }
    }

    /**
     * Linhas com o mesmo nome novo são a mesma peça (a nota que traz uma linha por tamanho).
     *
     * @param  array<int, NfeDfeItem>  $itens
     * @param  array<int, array<string, mixed>>  $linhas
     * @param  array<int, array{total: float, custo: float, imposto: float, pecas: list<array<string, mixed>>}>  $pecas
     * @param  list<int>  $lojas
     * @return array<int, array<string, array{product_id: int, variation_id: int}>> item => grade => peça criada
     */
    private function criarNovas(int $businessId, int $userId, array $itens, array $linhas, array $pecas, array $lojas): array
    {
        $grupos = [];
        foreach ($linhas as $id => $l) {
            if (isset($l['nova'])) {
                $grupos[mb_strtolower(trim((string) $l['nova']['nome']))][] = $id;
            }
        }
        $criadas = [];
        foreach ($grupos as $ids) {
            $primeira = $linhas[$ids[0]]['nova'];
            $grade = [];
            foreach ($ids as $id) {
                foreach ($pecas[$id]['pecas'] as $p) {
                    $grade[$p['grade']] = $grade[$p['grade']] ?? $p['ean'];
                }
            }
            if (count($grade) > 1 && isset($grade[''])) {
                $this->recusar("A peça \"{$primeira['nome']}\" aparece em mais de uma linha: diga o tamanho ou a cor em todas.");
            }
            $r = $this->pecaNova->criar($businessId, $userId, [
                'nome' => trim((string) $primeira['nome']), 'ncm' => $itens[$ids[0]]->ncm, 'category_id' => $primeira['category_id'] ?? null,
                'custo' => round($pecas[$ids[0]]['custo'], 4), 'preco' => (float) ($primeira['preco'] ?? 0), 'grade' => $grade,
            ], $lojas);
            foreach ($ids as $id) {
                foreach ($pecas[$id]['pecas'] as $p) {
                    $criadas[$id][$p['grade']] = ['product_id' => $r['product_id'], 'variation_id' => $r['variacoes'][$p['grade']]];
                }
            }
        }

        return $criadas;
    }

    private function cadastrarFornecedor(int $businessId, int $userId, NfeDfeRecebido $nota): int
    {
        if (! auth()->user()->can('supplier.create')) {
            $this->recusar("O fornecedor {$nota->nome_emitente} não está no cadastro, e seu usuário não cadastra fornecedor. Peça a quem pode.");
        }

        return (int) $this->contatos->createNewContact([
            'business_id' => $businessId, 'type' => 'supplier', 'name' => (string) $nota->nome_emitente, 'supplier_business_name' => (string) $nota->nome_emitente,
            'tax_number' => (string) $nota->cnpj_emitente, 'cpf_cnpj' => (string) $nota->cnpj_emitente, 'mobile' => '', 'created_by' => $userId,
        ])['data']->id;
    }

    /**
     * Código que sempre foi para a mesma peça e tamanho: lembra os dois. Código da peça inteira, aberto em tamanhos: lembra
     * só a peça. Código usado em peças diferentes na mesma nota: não lembra nada.
     *
     * @param  array<int, NfeDfeItem>  $itens
     * @param  array<int, array{total: float, custo: float, imposto: float, pecas: list<array<string, mixed>>}>  $pecas
     */
    private function lembrar(int $businessId, int $userId, NfeDfeRecebido $nota, array $itens, array $pecas): void
    {
        $porCodigo = [];
        $fator = [];
        foreach ($itens as $id => $i) {
            if ((string) $i->getAttribute('codigo_fornecedor') !== '') {
                // Quantas peças vêm em cada unidade da nota: é o que a compra preenchida pela nota usa (US-COM-003).
                $fator[(string) $i->getAttribute('codigo_fornecedor')] = round($pecas[$id]['total'] / max((float) $i->quantidade, 0.0001), 6);
                $porCodigo[(string) $i->getAttribute('codigo_fornecedor')] = array_merge($porCodigo[(string) $i->getAttribute('codigo_fornecedor')] ?? [], $pecas[$id]['pecas']);
            }
        }
        foreach ($porCodigo as $codigo => $lista) {
            if (count(array_unique(array_column($lista, 'product_id'))) === 1) {
                DB::table('compras_produto_fornecedor')->updateOrInsert(
                    ['business_id' => $businessId, 'cnpj_fornecedor' => (string) $nota->cnpj_emitente, 'codigo_fornecedor' => (string) $codigo],
                    ['variation_id' => $lista[0]['variation_id'], 'fator' => $fator[(string) $codigo], 'abre_grade' => count(array_unique(array_column($lista, 'variation_id'))) > 1, 'created_by' => $userId, 'created_at' => now(), 'updated_at' => now()],
                );
            }
        }
    }

    private function recusar(string $motivo): never
    {
        throw ValidationException::withMessages(['geral' => $motivo]);
    }
}
