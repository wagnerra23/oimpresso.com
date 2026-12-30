<?php

declare(strict_types=1);

namespace App\Services\Sells;

use App\BusinessLocation;
use App\Transaction;
use App\TypesOfService;
use App\User;
use App\Utils\TransactionUtil;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * O que a Lista do POS (`Sells/Pos/Index`) tem a mais que a lista de vendas: os filtros da tela antiga
 * (`sale_pos/index` + `sell_list_filters`), as colunas que só ela mostra e o rodapé com contagem por situação,
 * forma de pagamento e tipo de serviço. As linhas saem de `SellController@inertiaList` com `is_direct_sale=0`.
 *
 * O rodapé vale para o filtro inteiro; o da tela antiga somava só a página aberta. Com uma página, dão o mesmo número.
 *
 * Tier 0 (ADR 0093): a consulta que chega aqui já vem com `transactions.business_id`; o que é lido à parte repete a empresa.
 */
final class ListaDoPos
{
    /** Campo que a tela manda → coluna. Só entra o que a tela antiga filtrava, mais o tipo de serviço. */
    private const FILTROS = [
        'location_id' => 'transactions.location_id',
        'customer_id' => 'transactions.contact_id',
        'created_by' => 'transactions.created_by',
        'sales_cmsn_agnt' => 'transactions.commission_agent',
        'service_staffs' => 'transactions.res_waiter_id',
        'shipping_status' => 'transactions.shipping_status',
        'types_of_service_id' => 'transactions.types_of_service_id',
    ];

    /** Mesma permissão que na tela antiga limita a pessoa às vendas de uma situação de pagamento. */
    private const SO_A_SITUACAO = ['view_paid_sells_only' => 'paid', 'view_due_sells_only' => 'due', 'view_partial_sells_only' => 'partial'];

    public function __construct(private readonly TransactionUtil $util) {}

    /** @param Builder<Transaction> $q */
    public function filtrar(Builder $q, Request $request, User $pessoa, bool $admin): void
    {
        foreach (self::FILTROS as $campo => $coluna) {
            $valor = $request->input($campo);
            if (is_scalar($valor) && (string) $valor !== '') {
                $q->where($coluna, $valor);
            }
        }
        if ($request->boolean('only_subscriptions')) {
            $q->where(fn ($w) => $w->whereNotNull('transactions.recur_parent_id')->orWhere('transactions.is_recurring', 1));
        }

        if ($admin) {
            return;
        }
        $situacoes = array_values(array_filter(self::SO_A_SITUACAO, fn ($permissao) => $pessoa->can($permissao), ARRAY_FILTER_USE_KEY));
        $vencidas = $pessoa->can('view_overdue_sells_only');
        if ($situacoes === [] && ! $vencidas) {
            return;
        }
        $q->where(function ($w) use ($situacoes, $vencidas) {
            $w->whereIn('transactions.payment_status', $situacoes);
            if ($vencidas) {
                $w->orWhere(fn ($v) => $v->overDue());
            }
        });
    }

    /**
     * Contagens e a devolução a acertar do filtro inteiro. A bonificação fica fora, como na lista antiga e nos totais.
     *
     * @param  Builder<Transaction>  $q  a consulta já filtrada, antes de ordenar e paginar
     * @return array{por_situacao: list<array{chave: string, qtd: int}>, por_forma: list<array{chave: string, rotulo: string, qtd: int}>, por_servico: list<array{chave: string, rotulo: string, qtd: int}>, devolucao_a_acertar: float}
     */
    public function resumo(Builder $q, int $empresa): array
    {
        $base = (clone $q)->whereRaw(Transaction::sqlSemBonificacao('transactions.sub_type'));
        $contar = fn (string $sql, array $valores = []): Collection => (clone $base)->toBase()
            // Nome que não é coluna de nenhuma tabela: `transactions.chave` (a da nota) existe e o GROUP BY ficaria com ela.
            ->selectRaw("{$sql} as grupo_contado, COUNT(*) as qtd", $valores)->groupBy('grupo_contado')->orderByDesc('qtd')->get()
            ->filter(fn ($l) => $l->grupo_contado !== null && $l->grupo_contado !== '')->values();

        // Vencida pela mesma conta da linha (Transaction::getPaymentStatus): vence no fim do dia, e hoje ainda não é vencida.
        $vencida = "transactions.payment_status IN ('due','partial') AND transactions.pay_term_number > 0 AND transactions.pay_term_type IS NOT NULL"
            ." AND IF(transactions.pay_term_type = 'days', DATE_ADD(transactions.transaction_date, INTERVAL transactions.pay_term_number DAY),"
            .' DATE_ADD(transactions.transaction_date, INTERVAL transactions.pay_term_number MONTH)) < ?';
        $formas = $this->util->payment_types(null, true, $empresa);
        $servicos = TypesOfService::where('business_id', $empresa)->pluck('name', 'id');
        $metodos = 'SELECT %s FROM transaction_payments tp WHERE tp.transaction_id = transactions.id';

        return [
            'por_situacao' => $contar(
                "CASE WHEN {$vencida} THEN IF(transactions.payment_status = 'due', 'overdue', 'partial-overdue') ELSE transactions.payment_status END",
                [today()->format('Y-m-d H:i:s')]
            )->map(fn ($l) => ['chave' => (string) $l->grupo_contado, 'qtd' => (int) $l->qtd])->all(),
            'por_forma' => $contar('IF(('.sprintf($metodos, 'COUNT(DISTINCT tp.method)').") > 1, 'varias', (".sprintf($metodos, 'MIN(tp.method)').'))')
                ->map(fn ($l) => ['chave' => (string) $l->grupo_contado, 'rotulo' => $this->rotuloDaForma((string) $l->grupo_contado, $formas), 'qtd' => (int) $l->qtd])->all(),
            'por_servico' => $contar('transactions.types_of_service_id')
                ->map(fn ($l) => ['chave' => (string) $l->grupo_contado, 'rotulo' => (string) ($servicos[$l->grupo_contado] ?? ''), 'qtd' => (int) $l->qtd])
                ->filter(fn (array $l) => $l['rotulo'] !== '')->values()->all(),
            'devolucao_a_acertar' => round((float) (clone $base)->toBase()->selectRaw('COALESCE(SUM('.$this->sqlDevolucaoAAcertar().'), 0) as valor')->value('valor'), 4),
        ];
    }

    /**
     * As colunas que só a Lista do POS mostra, por venda da página.
     *
     * @param  list<int>  $ids
     * @return Collection<array-key, covariant array<string, mixed>>
     */
    public function detalhes(int $empresa, array $ids): Collection
    {
        if ($ids === []) {
            return collect();
        }
        $formas = $this->util->payment_types(null, true, $empresa);
        $metodos = DB::table('transaction_payments')->whereIn('transaction_id', $ids)->distinct()->get(['transaction_id', 'method'])->groupBy('transaction_id');

        return DB::table('transactions')
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'transactions.contact_id')->where('c.business_id', $empresa))
            ->leftJoin('types_of_services as tos', fn ($j) => $j->on('tos.id', '=', 'transactions.types_of_service_id')->where('tos.business_id', $empresa))
            ->leftJoin('res_tables as mesa', fn ($j) => $j->on('mesa.id', '=', 'transactions.res_table_id')->where('mesa.business_id', $empresa))
            ->leftJoin('users as garcom', 'garcom.id', '=', 'transactions.res_waiter_id')
            ->where('transactions.business_id', $empresa)->whereIn('transactions.id', $ids)
            ->select([
                'transactions.id', 'c.mobile as contato', 'tos.name as tipo_servico', 'transactions.service_custom_field_1 as campo_servico',
                'mesa.name as mesa', 'transactions.additional_notes as nota_venda', 'transactions.staff_note as nota_equipe', 'transactions.shipping_details as entrega',
                'transactions.document', 'transactions.woocommerce_order_id', 'transactions.is_recurring', 'transactions.recur_parent_id', 'transactions.is_export',
                DB::raw("TRIM(CONCAT(COALESCE(garcom.surname, ''), ' ', COALESCE(garcom.first_name, ''), ' ', COALESCE(garcom.last_name, ''))) as garcom"),
                DB::raw($this->sqlDevolucaoAAcertar().' as devolucao_a_acertar'),
            ])->get()->keyBy('id')
            ->map(function ($l) use ($metodos, $formas) {
                $usados = ($metodos[$l->id] ?? collect())->pluck('method')->filter()->values();

                return [
                    'contato' => $l->contato ?: null,
                    'forma' => $usados->isEmpty() ? null : $this->rotuloDaForma($usados->count() > 1 ? 'varias' : (string) $usados[0], $formas),
                    'devolucao_a_acertar' => $l->devolucao_a_acertar === null ? null : (float) $l->devolucao_a_acertar,
                    'tipo_servico' => $l->tipo_servico ?: null,
                    'campo_servico' => $l->campo_servico ?: null,
                    'mesa' => $l->mesa ?: null,
                    'garcom' => $l->garcom ?: null,
                    'nota_venda' => $l->nota_venda ?: null,
                    'nota_equipe' => $l->nota_equipe ?: null,
                    'entrega' => $l->entrega ?: null,
                    'documento' => $l->document ? asset('uploads/documents/'.rawurlencode((string) $l->document)) : null,
                    'marcas' => array_values(array_filter([
                        $l->woocommerce_order_id ? 'Loja virtual' : null,
                        $l->is_recurring ? 'Assinatura' : null,
                        $l->recur_parent_id ? 'Fatura de assinatura' : null,
                        $l->is_export ? 'Exportação' : null,
                    ])),
                ];
            });
    }

    /** As listas dos filtros e as colunas que a empresa usa. Cliente não vem aqui: a tela busca enquanto a pessoa digita. */
    public function paraATela(int $empresa): array
    {
        $comissao = ! empty(session('business.sales_cmsn_agnt')) && session('business.sales_cmsn_agnt') !== 'disable';
        $garcom = $this->util->isModuleEnabled('service_staff');
        $servico = $this->util->isModuleEnabled('types_of_service');
        $rotulos = json_decode((string) session('business.custom_labels'), true) ?: [];
        $lista = fn ($opcoes): array => collect($opcoes)->reject(fn ($nome, $id) => (string) $id === '')->map(fn ($nome) => trim(preg_replace('/\s+/', ' ', (string) $nome)))
            ->map(fn ($nome, $id) => ['id' => (string) $id, 'nome' => $nome])->values()->all();

        return [
            'filtros' => [
                'locais' => $lista(BusinessLocation::forDropdown($empresa, false)),
                'vendedores' => $lista(User::forDropdown($empresa, false)),
                'comissionados' => $comissao ? $lista(User::forDropdown($empresa, false, true)) : [],
                'garcons' => $garcom ? $lista($this->util->serviceStaffDropdown($empresa)) : [],
                'tipos_servico' => $servico ? $lista(TypesOfService::forDropdown($empresa)) : [],
                'envios' => $lista($this->util->shipping_statuses()),
            ],
            'colunas' => [
                'tipo_servico' => $servico,
                'mesa' => $this->util->isModuleEnabled('tables'),
                'garcom' => $garcom,
                'campo_servico' => $servico ? (string) (($rotulos['types_of_service']['custom_field_1'] ?? '') ?: __('lang_v1.service_custom_field_1')) : null,
            ],
            'remessa' => self::camposDaRemessa(),
            // O dia de hoje no fuso da empresa (middleware Timezone), não no do navegador.
            'hoje' => now()->format('Y-m-d'),
        ];
    }

    /** Os campos próprios da remessa que a empresa nomeou, e quais deles são obrigatórios. Usado aqui e em Remessas. */
    public static function camposDaRemessa(): array
    {
        $da_empresa = (json_decode((string) session('business.custom_labels'), true) ?: [])['shipping'] ?? [];
        $rotulos = [];
        $obrigatorios = [];
        for ($i = 1; $i <= 5; $i++) {
            if (! empty($da_empresa["custom_field_{$i}"])) {
                $rotulos["shipping_custom_field_{$i}"] = (string) $da_empresa["custom_field_{$i}"];
                if (! empty($da_empresa["is_custom_field_{$i}_required"])) {
                    $obrigatorios[] = "shipping_custom_field_{$i}";
                }
            }
        }

        return ['customLabels' => $rotulos, 'camposObrigatorios' => $obrigatorios];
    }

    /** Total devolvido menos o que já voltou ao cliente; null quando a venda não tem devolução. */
    private function sqlDevolucaoAAcertar(): string
    {
        return "(SELECT SUM(sr.final_total - (SELECT COALESCE(SUM(rp.amount), 0) FROM transaction_payments rp WHERE rp.transaction_id = sr.id))"
            ." FROM transactions sr WHERE sr.return_parent_id = transactions.id AND sr.business_id = transactions.business_id AND sr.type = 'sell_return')";
    }

    private function rotuloDaForma(string $forma, array $formas): string
    {
        return $forma === 'varias' ? 'Várias formas' : (string) ($formas[$forma] ?? $forma);
    }
}
