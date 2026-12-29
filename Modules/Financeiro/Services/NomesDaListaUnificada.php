<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use App\Business;
use App\Contact;
use App\Transaction;
use App\TransactionPayment;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Models\TituloBaixa;

/**
 * Como a Visão unificada chama as coisas (US-FIN-102): a venda pelo número que a pessoa conhece, e não pelo número
 * interno; a forma de pagamento com o nome que a empresa deu; e o período por extenso. Só leitura, só apresentação.
 */
final class NomesDaListaUnificada
{
    private const TIPOS = ['V' => ['sell', 'invoice_no', 'Venda'], 'PC' => ['purchase', 'ref_no', 'Compra'], 'E' => ['expense', 'ref_no', 'Despesa']];

    /**
     * `#V-5` é o id da venda. Troca só a marca que aponta para a origem do próprio título e que existe na empresa:
     * marca digitada pela pessoa ou vinda da migração fica como está.
     *
     * @param  Collection<int, Titulo>  $titulos
     * @return array<int, array<string, string>> título => [marca => nome]
     */
    public function dosTitulos(int $businessId, Collection $titulos): array
    {
        $marcas = [];
        foreach ($titulos as $t) {
            $texto = $t->getAttribute('cliente_descricao').' '.($t->metadata['descricao'] ?? '');
            if ($t->origem_id !== null && preg_match('/#(V|PC|E)-'.(int) $t->origem_id.'(?!\d)/', $texto, $m)) {
                $marcas[(int) $t->id] = [$m[0], $m[1], (int) $t->origem_id];
            }
        }
        $origens = $marcas === [] ? collect() : Transaction::where('business_id', $businessId)
            ->whereIn('id', array_unique(array_column($marcas, 2)))->get(['id', 'type', 'invoice_no', 'ref_no'])->keyBy('id');

        $nomes = [];
        foreach ($marcas as $titulo => [$marca, $sigla, $origem]) {
            [$tipo, $coluna, $rotulo] = self::TIPOS[$sigla];
            $numero = trim((string) $origens->get($origem)?->getAttribute($coluna));
            if ($numero !== '' && $origens->get($origem)->getAttribute('type') === $tipo) {
                $nomes[$titulo] = [$marca => "{$rotulo} {$numero}"];
            }
        }

        return $nomes;
    }

    /**
     * Título que outro módulo mandou (mensalidade, consulta, honorário) guarda em `cliente_descricao` a descrição inteira.
     * Devolve o nome do cadastro, para a coluna Contraparte não repetir a descrição. O texto gravado não muda.
     *
     * @param  Collection<int, Titulo>  $titulos
     * @return array<int, string> título => nome
     */
    public function pessoas(int $businessId, Collection $titulos): array
    {
        $de = $titulos->filter(fn (Titulo $t) => $t->getAttribute('cliente_id') !== null && ! empty($t->metadata['origem_tipo']) && empty($t->metadata['descricao']))
            ->mapWithKeys(fn (Titulo $t) => [(int) $t->id => (int) $t->getAttribute('cliente_id')])->all();
        if ($de === []) {
            return [];
        }
        $contatos = Contact::withTrashed()->where('business_id', $businessId)->whereIn('id', array_unique($de))->get(['id', 'name', 'supplier_business_name'])->keyBy('id');

        return array_filter(array_map(fn (int $id): string => trim((string) $contatos->get($id)?->getAttribute('name')) ?: trim((string) $contatos->get($id)?->getAttribute('supplier_business_name')), $de));
    }

    /**
     * A forma que a empresa criou ("Pix da loja", "Vale-refeição") chega ao Financeiro como "pix", "boleto" ou "outro"
     * (`MeioDaFormaDePagamento`). Devolve o nome que ela deu.
     *
     * @param  Collection<int, Titulo>  $titulos  com `baixas` carregadas, a mais nova primeiro
     * @return array<int, string>
     */
    public function formasDaEmpresa(int $businessId, Collection $titulos): array
    {
        $pagamentos = [];
        foreach ($titulos as $t) {
            $ultima = $t->baixas->first();
            if ($ultima instanceof TituloBaixa && in_array($ultima->meio_pagamento, ['outro', 'pix', 'boleto'], true) && $ultima->transaction_payment_id !== null) {
                $pagamentos[(int) $t->id] = (int) $ultima->transaction_payment_id;
            }
        }
        if ($pagamentos === []) {
            return [];
        }
        $nomes = json_decode((string) Business::whereKey($businessId)->value('custom_labels'), true)['payments'] ?? [];
        $metodos = TransactionPayment::where('business_id', $businessId)->whereIn('id', $pagamentos)->pluck('method', 'id');

        return array_filter(array_map(fn (int $id) => trim((string) ($nomes[$metodos[$id] ?? ''] ?? '')), $pagamentos));
    }

    /** Um mês inteiro sai pelo nome; o resto, pelas datas; "Tudo" não finge que é janeiro de 2000. */
    public function periodo(Carbon $de, Carbon $ate): string
    {
        return match (true) {
            $de->year <= 2000 && $ate->year >= 2099 => 'Todo o período',
            $de->isSameDay($ate) => $de->format('d/m/Y'),
            $de->day === 1 && $ate->isSameDay($de->copy()->endOfMonth()) => ucfirst($de->copy()->locale('pt_BR')->isoFormat('MMMM YYYY')),
            default => $de->format('d/m/Y').' a '.$ate->format('d/m/Y'),
        };
    }
}
