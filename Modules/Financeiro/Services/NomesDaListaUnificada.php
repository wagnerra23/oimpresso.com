<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use App\Business;
use App\Contact;
use App\Services\Acesso\ContasDaPessoa;
use App\Transaction;
use App\TransactionPayment;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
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
     * marca digitada pela pessoa ou vinda da migração fica como está. A parte que um recebimento separou e a parcela de
     * um agrupamento não têm origem própria: vale a da conta de onde vieram.
     *
     * @param  Collection<int, Titulo>  $titulos
     * @return array<int, array<string, string>> título => [marca => nome]
     */
    public function dosTitulos(int $businessId, Collection $titulos): array
    {
        $marcas = [];
        $texto = fn (Titulo $t): string => $t->getAttribute('cliente_descricao').' '.($t->metadata['descricao'] ?? '');
        $herdadas = $this->origensHerdadas($businessId, $titulos->filter(fn (Titulo $t) => $t->origem_id === null && preg_match('/#(V|PC|E)-\d/', $texto($t)) === 1)
            ->map(fn (Titulo $t): int => (int) $t->id)->all());
        foreach ($titulos as $t) {
            foreach ($t->origem_id !== null ? [(int) $t->origem_id] : ($herdadas[(int) $t->id] ?? []) as $origem) {
                if (preg_match('/#(V|PC|E)-'.$origem.'(?!\d)/', $texto($t), $m)) {
                    $marcas[(int) $t->id] = [$m[0], $m[1], $origem];
                    break;
                }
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
     * De que venda, compra ou despesa vieram os títulos sem origem própria, subindo pelo título de que se separaram e
     * pelas contas do agrupamento. Uma ou duas consultas por nível, e não por título. Conta que a pessoa não vê não dá
     * nome: a marca fica como está.
     *
     * @param  array<int, int>  $ids
     * @return array<int, list<int>> título => transações
     */
    private function origensHerdadas(int $businessId, array $ids): array
    {
        $donos = array_combine($ids, array_map(fn (int $id): array => [$id], $ids)); // título da vez => títulos da lista que dependem dele
        $origens = [];
        for ($nivel = 0; $nivel < 12 && $donos !== []; $nivel++) {
            $acima = [];
            $grupos = [];
            // SUPERADMIN: sem o escopo da sessão, com o business_id de quem chama; ContasDaPessoa corta as contas que a pessoa não vê
            foreach (ContasDaPessoa::limitar(Titulo::withoutGlobalScopes()->where('business_id', $businessId)->whereIn('id', array_keys($donos)), $businessId)->get(['id', 'origem_id', 'origem_chave', 'titulo_pai_id']) as $t) {
                $de = $donos[(int) $t->id];
                if ($t->origem_id !== null) {
                    foreach ($de as $id) {
                        $origens[$id][] = (int) $t->origem_id;
                    }
                } elseif ($t->getAttribute('titulo_pai_id') !== null) {
                    $acima[(int) $t->getAttribute('titulo_pai_id')] = array_merge($acima[(int) $t->getAttribute('titulo_pai_id')] ?? [], $de);
                } elseif (str_starts_with((string) $t->getAttribute('origem_chave'), AgrupamentoDeTitulos::PREFIXO_CHAVE)) {
                    $grupos[(int) substr((string) $t->getAttribute('origem_chave'), strlen(AgrupamentoDeTitulos::PREFIXO_CHAVE))] = $de;
                }
            }
            if ($grupos !== []) {
                foreach (DB::table('fin_titulo_agrupamento_itens')->where('business_id', $businessId)->whereIn('agrupamento_id', array_keys($grupos))->get(['agrupamento_id', 'titulo_id']) as $i) {
                    $acima[(int) $i->titulo_id] = array_merge($acima[(int) $i->titulo_id] ?? [], $grupos[(int) $i->agrupamento_id]);
                }
            }
            $donos = $acima;
        }

        return $origens;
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
