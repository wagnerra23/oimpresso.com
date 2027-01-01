<?php

namespace Modules\Compras\Services;

use App\BusinessLocation;
use App\Contact;
use App\Services\Loja\ConsignadoDoFornecedor;
use App\Transaction;
use App\Util\OtelHelper;
use App\Utils\TransactionUtil;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

/**
 * ComprasService — wrapper canônico do módulo Compras.
 *
 * Wave 3 MVP — wrapper fino sobre `TransactionUtil` legacy + agregadores
 * KPI próprios. Refactor pra service nativo é roadmap (não bloqueia MVP).
 *
 * Tier 0 ADR 0093 — todo método recebe `$business_id` explícito. Caller é
 * responsável por passar o `session('user.business_id')` corretamente.
 *
 * @see memory/requisitos/Compras/SPEC.md US-COM-001 R-COM-003
 * @see app/Utils/TransactionUtil.php::getListPurchases
 */
class ComprasService
{
    public function __construct(protected TransactionUtil $transactionUtil) {}

    /**
     * Mapping coluna virtual frontend → coluna SQL real (segurança anti SQL injection).
     *
     * SOMENTE colunas dessa lista podem entrar em orderBy. Caller passa nome
     * de coluna virtual; service decide qual coluna SQL real usar.
     */
    private const SORT_MAP = [
        'transaction_date' => 'transactions.transaction_date',
        'ref_no' => 'transactions.ref_no',
        'contact_name' => 'contacts.supplier_business_name',
        'location_name' => 'BS.name',
        'status' => 'transactions.status',
        'payment_status' => 'transactions.payment_status',
        'final_total' => 'transactions.final_total',
    ];

    /**
     * Lista paginada de compras com filtros + sort dinâmico + joins canônicos.
     *
     * @param  array{q?:string, stage?:string, sort?:string, dir?:string}  $filters
     * @return \Illuminate\Database\Eloquent\Builder|\Illuminate\Database\Query\Builder
     */
    /**
     * Escopo por LOCALIZACAO permitida — CU-COM-05 `[must]` `[reg]` (SDD Compras §5.4.1).
     *
     * PARIDADE, nao politica nova: `PurchaseController` ja aplica o mesmo `whereIn` nos
     * DOIS caminhos do /purchases (linhas 85 e 251). A migracao Blade -> Inertia deixou
     * o escopo para tras, e o cockpit passou a mostrar compras de lojas as quais o
     * usuario nao tem acesso.
     *
     * NAO e vazamento cross-tenant — `business_id` segue escopado (UC-CMP-01 prova). E
     * perda de escopo INTRA-tenant, entre lojas do mesmo business.
     *
     * Idioma copiado de `GradesDoPainelService` (app/Services/Dashboard, linhas 419-422),
     * que e o precedente do projeto pra escopo de localizacao dentro de Service.
     *
     * Sem usuario autenticado (job, CLI, cron) o escopo NAO se aplica: quem chama fora de
     * request ja passa `$businessId` explicito e nao carrega permissao de usuario. Guardar
     * o null aqui evita quebrar esses callers — e nenhum deles serve payload pra tela.
     */
    private function aplicarEscopoLocalizacao($query, string $coluna = 'transactions.location_id')
    {
        $user = auth()->user();
        if (! $user) {
            return $query;
        }

        $permitidos = $user->permitted_locations();
        if ($permitidos !== 'all') {
            $query->whereIn($coluna, $permitidos);
        }

        return $query;
    }

    public function listarCompras(int $businessId, array $filters = [])
    {
        // Audit sênior 2026-05-25 Gap #11 — OTel span custom (D9.a +1).
        // spanBiz wrap captura latência + tenant_id automaticamente quando OTel
        // habilitado; zero-cost path quando desabilitado (OtelHelper::span line 64).
        return OtelHelper::spanBiz('compras.listarCompras', function () use ($businessId, $filters) {
            return $this->listarComprasInterno($businessId, $filters);
        }, [
            'module' => 'Compras',
            'q_len' => strlen((string) ($filters['q'] ?? '')),
            'stage' => (string) ($filters['stage'] ?? 'all'),
        ]);
    }

    /**
     * @internal Wrapped pelo span OTel em listarCompras.
     */
    private function listarComprasInterno(int $businessId, array $filters)
    {
        $query = $this->transactionUtil->getListPurchases($businessId);

        // CU-COM-05 — paridade com PurchaseController@index:85. Ver aplicarEscopoLocalizacao().
        $this->aplicarEscopoLocalizacao($query);

        // Coluna "Itens" do protótipo (`compras-page.jsx:501` — `<td className="num">{p.items}</td>`).
        // SUBSELECT, não join: a query do core já agrupa por `transactions.id` com SUM/COUNT
        // (TransactionUtil::getListPurchases), e um join a mais em `purchase_lines` multiplicaria
        // as linhas do agregado — o `amount_paid` sairia inflado. Isto é o pior tipo de defeito
        // possível aqui, porque VALOR é Tier 0 (proibicoes.md §"CÁLCULO DE VALOR ou ESTOQUE"):
        // sairia um número plausível e errado. O subselect correlacionado não toca o GROUP BY.
        //
        // NÃO entra no SORT_MAP de propósito: ordenar por ele exigiria repetir o subselect no
        // ORDER BY, e a coluna do protótipo não é ordenável (`compras-page.jsx` só põe `SortTh`
        // nas colunas de tabela).
        $query->addSelect(DB::raw(
            '(SELECT COUNT(*) FROM purchase_lines WHERE purchase_lines.transaction_id = transactions.id) as items_count'
        ));

        // Coluna "NF-e" do protótipo (`compras-page.jsx:508` — `{p.xmlChave ? "✓ XML" : "—"}`).
        //
        // A fonte é a chave fiscal de ENTRADA, NÃO `transactions.document`: `document` é anexo
        // genérico de arquivo (`PurchaseController` → `uploadFile($request, 'document', 'documents')`,
        // baixável e podendo ser imagem — `isFileImage()` no próprio core). Lê-lo como NF-e faz a
        // tela afirmar "✓ XML" para um JPEG e "—" para uma compra com nota de verdade.
        // `chave_entrada` guarda a chave de 44 dígitos — o mesmo dado que o protótipo chama de
        // `xmlChave` — e é o nome que o XML recebe em disco (`xml_entrada/<cnpj>/<chave>.xml`).
        //
        // Coluna simples, não subselect: já é funcionalmente dependente do `transactions.id` do
        // GROUP BY, então não toca os agregados SUM/COUNT do core. O assert de `final_total` no
        // UC-CMP-10 é a sentinela que denuncia se isso deixar de ser verdade.
        $query->addSelect('transactions.chave_entrada');

        // Diz se a compra é de consignado, que não se edita (`comMotivoDoBloqueio`).
        $query->addSelect('transactions.sub_type');

        // Onda 5 (roteiro Devolução V3.2): quantas linhas ainda têm o que devolver ao fornecedor
        // (comprado − vendido − ajustado − já devolvido, a regra C1 do OcorrenciaDevolucaoCompra).
        // Zero esconde "Devolver ao fornecedor" no menu da linha. Subselect pelo mesmo motivo do
        // `items_count`: não toca o GROUP BY nem os agregados de valor da query do core.
        $query->addSelect(DB::raw(\App\Domain\Devolucao\Services\OcorrenciaDevolucaoCompra::sqlLinhasComSaldo((int) $businessId)));

        $this->aplicarFiltros($query, $businessId, $filters);

        $sortCol = $filters['sort'] ?? 'transaction_date';
        $sortDir = strtolower($filters['dir'] ?? 'desc') === 'asc' ? 'asc' : 'desc';
        $sqlCol = self::SORT_MAP[$sortCol] ?? 'transactions.transaction_date';

        return $query->orderBy($sqlCol, $sortDir);
    }

    /**
     * Põe em cada linha o `edicao_bloqueada`: por que esta compra não pode ser editada, ou nulo (UC-CMP-21).
     *
     * São os mesmos três bloqueios, na mesma ordem e pelas mesmas regras, de `PurchaseController@edit`
     * (consignado, prazo da empresa, devolução). Quem recusa continua sendo a rota; aqui a lista só avisa
     * antes do clique. Não consulta o banco: usa o que a lista já trouxe.
     *
     * @param  iterable<Transaction>  $compras  linhas de `listarCompras`
     */
    public function comMotivoDoBloqueio(iterable $compras, int $diasParaEditar): void
    {
        foreach ($compras as $compra) {
            $compra->setAttribute('edicao_bloqueada', match (true) {
                ($trava = ConsignadoDoFornecedor::trava($compra)) !== null => $trava,
                ! $this->transactionUtil->canBeEdited($compra, $diasParaEditar) => __('messages.transaction_edit_not_allowed', ['days' => $diasParaEditar]),
                (int) $compra->getAttribute('return_exists') > 0 => 'Não dá para editar: esta compra já tem devolução ao fornecedor.',
                default => null,
            });
        }
    }

    /**
     * Busca (`q`) e filtros (UC-CMP-18), num lugar só para a lista e o rodapé (UC-CMP-17). Cada um tinha
     * o seu filtro, e o do rodapé só procurava na referência: buscar pelo fornecedor listava as compras
     * dele com o total zerado.
     *
     * O contato entra por EXISTS, e não pelo join da lista: o rodapé não tem esse join, e um join a
     * mais multiplicaria as somas. A nota é achada como na devolução (ConsultaDevolucoesCompra e
     * NotaDoFornecedor): 44 dígitos são a chave, até 9 são o número da NF-e dentro dela.
     *
     * Todo filtro daqui olha só `transactions` (ou EXISTS). A filial escolhida soma-se ao escopo de
     * localização do usuário, não o substitui. Vencido é a regra de `/purchases` (`scopeOverDue`), e De e
     * Até valem cada um sozinho.
     *
     * @param  \Illuminate\Database\Eloquent\Builder<Transaction>  $query
     * @param  array{q?:string, stage?:string, location_id?:int|null, supplier_id?:int|null, payment_status?:string, start_date?:string, end_date?:string}  $filters
     */
    private function aplicarFiltros($query, int $businessId, array $filters): void
    {
        $q = trim((string) ($filters['q'] ?? ''));
        if ($q !== '') {
            // Só número (com espaço, ponto, barra ou traço) é nota; "Fornecedor 3" não procura a NF-e 3.
            $digitos = preg_match('/^[\d\s.\/-]+$/', $q) === 1 ? (string) preg_replace('/\D/', '', $q) : '';
            $query->where(function ($w) use ($q, $digitos, $businessId): void {
                $w->where('transactions.ref_no', 'like', "%{$q}%")
                    ->orWhereExists(fn ($c) => $c->select(DB::raw(1))->from('contacts as cq')
                        ->whereColumn('cq.id', 'transactions.contact_id')
                        ->where('cq.business_id', $businessId)
                        ->where(fn ($n) => $n->where('cq.name', 'like', "%{$q}%")
                            ->orWhere('cq.supplier_business_name', 'like', "%{$q}%")));
                if (strlen($digitos) === 44) {
                    $w->orWhere('transactions.chave_entrada', $digitos);
                } elseif ($digitos !== '' && strlen($digitos) <= 9) {
                    $w->orWhereRaw('(CHAR_LENGTH(transactions.chave_entrada) = 44 AND SUBSTRING(transactions.chave_entrada, 26, 9) = ?)',
                        [str_pad($digitos, 9, '0', STR_PAD_LEFT)]);
                }
            });
        }

        if (! empty($filters['stage']) && $filters['stage'] !== 'all') {
            $query->where('transactions.status', $filters['stage']);
        }
        if (! empty($filters['location_id'])) {
            $query->where('transactions.location_id', (int) $filters['location_id']);
        }
        if (! empty($filters['supplier_id'])) {
            $query->where('transactions.contact_id', (int) $filters['supplier_id']);
        }
        $pagamento = (string) ($filters['payment_status'] ?? '');
        if ($pagamento === 'overdue') {
            $query->overDue();
        } elseif ($pagamento !== '') {
            $query->where('transactions.payment_status', $pagamento);
        }
        if (! empty($filters['start_date'])) {
            $query->whereDate('transactions.transaction_date', '>=', $filters['start_date']);
        }
        if (! empty($filters['end_date'])) {
            $query->whereDate('transactions.transaction_date', '<=', $filters['end_date']);
        }
    }

    /**
     * Filiais e fornecedores dos filtros da lista, as mesmas opções de `/purchases`: só os desta empresa,
     * e só as filiais que o usuário pode ver.
     *
     * @return array{filiais: list<array{id:int, label:string}>, fornecedores: list<array{id:int, label:string}>}
     */
    public function opcoesDosFiltros(int $businessId): array
    {
        $lista = fn ($opcoes): array => collect($opcoes)
            ->map(fn ($label, $id) => ['id' => (int) $id, 'label' => trim((string) $label)])
            ->sortBy('label', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();

        return [
            'filiais' => $lista(BusinessLocation::forDropdown($businessId)),
            'fornecedores' => $lista(Contact::suppliersDropdown($businessId, false)),
        ];
    }

    /**
     * Sumário agregado pra footer da tabela — total / pago / a pagar / reembolsado.
     *
     * Tier 0 ADR 0093 — business_id scope explícito.
     */
    public function calcularSummary(int $businessId, array $filters = []): array
    {
        // Tier 0 ADR 0093 — prefix `transactions.` em todas colunas pra evitar
        // "Column 'business_id' in where clause is ambiguous" no MySQL quando
        // leftJoin com `transaction_payments` (tabela que também tem `business_id`).
        $base = Transaction::where('transactions.business_id', $businessId)
            ->where('transactions.type', 'purchase');

        // CU-COM-05 tambem no SUMARIO: sem isto o rodape somaria compras de lojas que a
        // listagem (corretamente) esconde — numero plausivel e errado, que e o pior tipo
        // de defeito quando VALOR esta em jogo (proibicoes §"CALCULO DE VALOR ou ESTOQUE").
        $this->aplicarEscopoLocalizacao($base);

        // O rodapé soma as mesmas compras que a lista mostra (UC-CMP-17).
        $this->aplicarFiltros($base, $businessId, $filters);

        $total = (clone $base)->sum('transactions.final_total');

        $totalPago = (float) (clone $base)
            ->leftJoin('transaction_payments AS TP', 'transactions.id', '=', 'TP.transaction_id')
            ->where(function ($w) {
                $w->whereNull('TP.is_return')->orWhere('TP.is_return', 0);
            })
            ->sum('TP.amount');

        $totalReembolso = (float) (clone $base)
            ->leftJoin('transaction_payments AS TP', 'transactions.id', '=', 'TP.transaction_id')
            ->where('TP.is_return', 1)
            ->sum('TP.amount');

        // Compra paga na tela do Financeiro também é paga (UC-SH-21).
        $totalPago += app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)->recebidoSoNoFinanceiro($businessId, $base, true);
        $aPagar = max(0, ((float) $total) - $totalPago);

        return [
            'total' => (float) $total,
            'pago' => $totalPago,
            'a_pagar' => $aPagar,
            'reembolso' => $totalReembolso,
        ];
    }

    /**
     * 4 KPIs do cockpit Compras — agregados scopados por business.
     *
     * - aberto: compras com payment_status != 'paid'
     * - transito: compras com status in ('ordered','pending') — pedido pendente recebimento
     * - mes: soma final_total de compras transaction_date dentro do mês corrente
     * - fornec: contagem distinct contact_id usado em compras
     *
     * Tier 0 ADR 0093 — todos COUNT/SUM filtrados por business_id.
     */
    public function calcularKpis(int $businessId): array
    {
        // Audit sênior 2026-05-25 Gap #11 — OTel span KPIs (D9.a +1)
        return OtelHelper::spanBiz('compras.calcularKpis', function () use ($businessId): array {
            return $this->calcularKpisInterno($businessId);
        }, ['module' => 'Compras']);
    }

    /**
     * @internal Wrapped pelo span OTel em calcularKpis.
     */
    private function calcularKpisInterno(int $businessId): array
    {
        $base = Transaction::where('business_id', $businessId)
            ->where('type', 'purchase');

        // CU-COM-05 item 2: os KPIs contam só os locais que o usuário pode ver, como a
        // listagem e o sumário. Até 2026-11-06 agregavam o business inteiro.
        $this->aplicarEscopoLocalizacao($base);

        $aberto = (clone $base)
            ->whereIn('payment_status', ['due', 'partial'])
            ->count();

        $transito = (clone $base)
            ->whereIn('status', ['ordered', 'pending'])
            ->count();

        $inicioMes = Carbon::now()->startOfMonth();
        $fimMes = Carbon::now()->endOfMonth();
        $mes = (clone $base)
            ->whereBetween('transaction_date', [$inicioMes, $fimMes])
            ->sum('final_total');

        $fornec = (clone $base)
            ->whereNotNull('contact_id')
            ->distinct('contact_id')
            ->count('contact_id');

        return [
            'aberto' => (int) $aberto,
            'transito' => (int) $transito,
            'mes' => (float) $mes,
            'fornec' => (int) $fornec,
        ];
    }

    /**
     * Detalhe completo de UMA compra pra DrawerView 5 tabs (Resumo/Itens/Docs/Pagamentos/Histórico).
     *
     * Tier 0 ADR 0093 — `where('business_id', $businessId)` ANTES de find pra evitar leak.
     *
     * Retorna null se não achar (caller responde 404).
     */
    public function buscarDetalhe(int $id, int $businessId): ?array
    {
        // Audit sênior 2026-05-25 Gap #11 — OTel span detalhe (D9.a +1)
        return OtelHelper::spanBiz('compras.buscarDetalhe', function () use ($id, $businessId): ?array {
            return $this->buscarDetalheInterno($id, $businessId);
        }, [
            'module' => 'Compras',
            'compra_id' => $id,
        ]);
    }

    /**
     * Variações compradas (sem repetir), para achar as OS que usam o material.
     *
     * @return list<int>
     */
    public function materiaisDaCompra(int $id, int $businessId): array
    {
        return DB::table('purchase_lines as pl')
            ->join('transactions as t', 't.id', '=', 'pl.transaction_id')
            ->where('t.business_id', $businessId)->where('t.id', $id)
            ->distinct()->pluck('pl.variation_id')->map(static fn ($v): int => (int) $v)->values()->all();
    }

    /**
     * @internal Wrapped pelo span OTel em buscarDetalhe.
     */
    private function buscarDetalheInterno(int $id, int $businessId): ?array
    {
        $compra = Transaction::where('business_id', $businessId)
            ->where('id', $id)
            ->whereIn('type', ['purchase', 'purchase_order', 'purchase_return'])
            // CU-COM-05: compra de local que o usuário não pode ver responde como inexistente (404).
            ->tap(fn ($q) => $this->aplicarEscopoLocalizacao($q))
            ->with([
                'contact',
                'location',
                'purchase_lines',
                'purchase_lines.product',
                'purchase_lines.product.unit',
                'purchase_lines.variations',
                'purchase_lines.variations.product_variation',
                'payment_lines',
            ])
            ->first();

        if (! $compra) {
            return null;
        }

        $lines = collect($compra->purchase_lines ?? [])->map(function ($line) {
            $variationName = null;
            if ($line->variations) {
                $sub = $line->variations->product_variation->name ?? null;
                $var = $line->variations->name ?? null;
                $variationName = trim(($sub ?? '').' '.($var ?? '')) ?: null;
            }

            return [
                'id' => $line->id,
                'product_name' => $line->product->name ?? '—',
                'product_sku' => $line->product->sku ?? null,
                'variation_name' => $variationName,
                'quantity' => (float) ($line->quantity ?? 0),
                'unit_name' => $line->product->unit->short_name ?? $line->product->unit->actual_name ?? null,
                'purchase_price' => (float) ($line->purchase_price ?? 0),
                'purchase_price_inc_tax' => (float) ($line->purchase_price_inc_tax ?? 0),
                'item_tax' => (float) ($line->item_tax ?? 0),
                'line_total' => (float) (($line->quantity ?? 0) * ($line->purchase_price_inc_tax ?? 0)),
                'lot_number' => $line->lot_number ?? null,
            ];
        })->all();

        $payments = collect($compra->payment_lines ?? [])->map(function ($p) {
            return [
                'id' => $p->id,
                'paid_on' => $this->iso($p->paid_on),
                'amount' => (float) ($p->amount ?? 0),
                'method' => $p->method ?? null,
                'card_transaction_number' => $p->card_transaction_number ?? null,
                'cheque_number' => $p->cheque_number ?? null,
                'bank_account_number' => $p->bank_account_number ?? null,
                'note' => $p->note ?? null,
                'is_return' => (bool) ($p->is_return ?? false),
            ];
        })->all();

        $timeline = Activity::forSubject($compra)
            ->with('causer')
            ->latest()
            ->limit(50)
            ->get()
            ->map(function ($a) {
                return [
                    'id' => $a->id,
                    'description' => $a->description,
                    'causer_name' => optional($a->causer)->first_name
                        ? trim(($a->causer->surname ?? '').' '.($a->causer->first_name ?? '').' '.($a->causer->last_name ?? ''))
                        : 'Sistema',
                    'created_at' => $a->created_at?->toIso8601String(),
                    'properties' => $a->properties?->toArray(),
                ];
            })
            ->all();

        $contact = $compra->contact;

        $pago = app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class)
            ->pagoNaTela((int) $compra->business_id, (int) $compra->id, (float) array_sum(array_column($payments, 'amount')), (float) $compra->final_total);

        return [
            'id' => $compra->id,
            'ref_no' => $compra->ref_no,
            'document' => $compra->document,
            // `getAttribute` e não `->chave_entrada`: a coluna existe no banco mas o model
            // `Transaction` não a declara (`$guarded = ['id']`, sem docblock), e o acesso dinâmico
            // vira `property.notFound` no PHPStan — hoje baseline apenas para PurchaseXmlController.
            'chave_entrada' => $compra->getAttribute('chave_entrada') ?: null,
            'transaction_date' => $this->iso($compra->transaction_date),
            'type' => $compra->type,
            'status' => $compra->status,
            'payment_status' => $compra->payment_status,
            'final_total' => (float) ($compra->final_total ?? 0),
            'total_before_tax' => (float) ($compra->total_before_tax ?? 0),
            'tax_amount' => (float) ($compra->tax_amount ?? 0),
            'discount_amount' => (float) ($compra->discount_amount ?? 0),
            'shipping_charges' => (float) ($compra->shipping_charges ?? 0),
            'pay_term_number' => $compra->pay_term_number,
            'pay_term_type' => $compra->pay_term_type,
            'additional_notes' => $compra->additional_notes,
            'contact' => $contact ? [
                'id' => $contact->id,
                'name' => $contact->name,
                'supplier_business_name' => $contact->supplier_business_name,
                'tax_number' => $contact->tax_number,
                'city' => $contact->city,
                'mobile' => $contact->mobile,
                'email' => $contact->email,
            ] : null,
            'location' => $compra->location ? [
                'id' => $compra->location->id,
                'name' => $compra->location->name,
            ] : null,
            'lines' => $lines,
            'payments' => $payments,
            'timeline' => $timeline,
            'amount_paid' => $pago,
            'amount_due' => max(0, (float) $compra->final_total - $pago),
        ];
    }

    /** `transaction_date` e `paid_on` chegam como texto do banco (o núcleo não faz cast): `optional()` devolvia nulo. */
    private function iso(mixed $data): ?string
    {
        return $data ? Carbon::parse($data)->toIso8601String() : null;
    }
}
