<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\Contact;
use App\Events\ExpenseCreatedOrModified;
use App\Events\PurchaseCreatedOrModified;
use App\Transaction;
use App\Utils\TransactionUtil;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

/**
 * Venda, pedido, compra e despesa apagados por engano (UC-SEGU-37). Ao apagar, guarda o que era; ao trazer de volta, cria um
 * lançamento novo que ainda não mexe em estoque, caixa nem nota: a venda vira rascunho e a compra, pendente. O recebimento
 * não volta sozinho, porque o caixa já foi acertado: a observação diz quanto era. Tier 0: a empresa é sempre explícita.
 */
final class LancamentosApagados
{
    /** tipo do lançamento => [chave na tela, rótulo, tabela dos itens] */
    public const TIPOS = [
        'sell' => ['venda', 'Venda', 'transaction_sell_lines'],
        'sales_order' => ['pedido', 'Pedido de venda', 'transaction_sell_lines'],
        'purchase' => ['compra', 'Compra', 'purchase_lines'],
        'expense' => ['despesa_lancada', 'Despesa', null],
    ];

    /** O que é daquele lançamento e não do que volta: fluxo, vínculo com outros, chave de acesso, pontos e datas de emissão. */
    private const NAO_VOLTA = ['id', 'process_id', 'current_stage_id', 'journal_entry_id', 'invoice_token', 'return_parent_id', 'transfer_parent_id', 'mfg_parent_production_purchase_id',
        'sales_order_ids', 'purchase_order_ids', 'purchase_requisition_ids', 'duplicated_from_id', 'import_batch', 'import_time', 'cancelled_at', 'invoiced_at', 'invoice_sent_at',
        'rp_redeemed', 'rp_redeemed_amount', 'rp_earned', 'woocommerce_order_id', 'numero_nfe', 'numero_nfce', 'chave',
        'sequencia_cce', 'repair_job_sheet_id', 'created_at', 'updated_at'];

    /** Senha do aparelho do cliente: nem se guarda. */
    private const SEGREDO = ['repair_security_pwd', 'repair_security_pattern'];

    /** O mesmo, nos itens. */
    private const ITEM_NAO_VOLTA = ['id', 'transaction_id', 'lot_no_line_id', 'so_line_id', 'so_quantity_invoiced', 'quantity_returned', 'woocommerce_line_items_id', 'parent_sell_line_id', 'legacy_codigo',
        'purchase_requisition_line_id', 'purchase_order_line_id', 'quantity_sold', 'quantity_adjusted', 'po_quantity_purchased', 'mfg_quantity_used', 'created_at', 'updated_at'];

    private const PAGAMENTO = ['amount', 'method', 'paid_on', 'is_return', 'payment_ref_no'];

    /** Chame antes de apagar, com os itens ainda no banco. Falhar aqui não impede a exclusão. */
    public static function guardar(Transaction $t): void
    {
        $tipo = (string) $t->getRawOriginal('type');
        if (! isset(self::TIPOS[$tipo]) || $t->getAttribute('import_batch') !== null) {
            return;
        }
        rescue(function () use ($t, $tipo): void {
            $itens = self::TIPOS[$tipo][2];
            $linhas = $itens === null ? collect() : DB::table($itens)->where('transaction_id', $t->id)->orderBy('id')->get();
            DB::table('acesso_apagados')->insert([
                'business_id' => $t->business_id, 'contact_id' => $t->contact_id, 'user_id' => auth()->id(), 'tipo' => $tipo, 'original_id' => $t->id,
                'numero' => filled($t->invoice_no) ? $t->invoice_no : $t->ref_no, 'total' => (float) $t->final_total, 'created_at' => now(),
                'dados' => json_encode([
                    'lancamento' => array_diff_key((array) DB::table('transactions')->where('id', $t->id)->first(), array_flip(self::SEGREDO)),
                    'itens' => $linhas,
                    'producao' => $itens === 'transaction_sell_lines' && Schema::hasTable('sell_line_producao')
                        ? DB::table('sell_line_producao')->where('business_id', $t->business_id)->whereIn('transaction_sell_line_id', $linhas->pluck('id'))->get() : [],
                    'parcelas' => Schema::hasTable('fin_titulos') ? DB::table('fin_titulos')->where('business_id', $t->business_id)->where('origem', ['sell' => 'venda', 'purchase' => 'compra', 'expense' => 'despesa'][$tipo] ?? '')->where('origem_id', $t->id)->whereNull('deleted_at')->count() : 0,
                    'pagamentos' => DB::table('transaction_payments')->where('transaction_id', $t->id)->orderBy('id')->get(self::PAGAMENTO),
                ], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            ]);
        });
    }

    /** @return array<int, array{tipo: string, rotulo: string, id: int, nome: string, quando: string, quem: string|null}> */
    public function daEmpresa(int $businessId): array
    {
        return DB::table('acesso_apagados as a')->leftJoin('users as u', 'u.id', '=', 'a.user_id')->where('a.business_id', $businessId)->whereNull('a.voltou_como')
            ->where('a.created_at', '>=', now()->subDays(Excluidos::DIAS))->orderByDesc('a.id')->limit(100)
            ->get(['a.id', 'a.tipo', 'a.numero', 'a.total', 'a.created_at', 'u.first_name', 'u.last_name'])
            ->map(fn ($a) => ['tipo' => self::TIPOS[$a->tipo][0], 'rotulo' => self::TIPOS[$a->tipo][1], 'id' => (int) $a->id,
                'nome' => trim($a->numero.' · '.number_format((float) $a->total, 2, ',', '.'), ' ·'), 'quando' => (string) $a->created_at, 'quem' => trim($a->first_name.' '.$a->last_name) ?: null])->all();
    }

    /** Mensagem quando não dá; null quando voltou. */
    public function trazerDeVolta(int $businessId, int $id, int $quem): ?string
    {
        try {
            return $this->trazer($businessId, $id, $quem);
        } catch (ValidationException $recusa) { // mês ou período fechado, compra acima do limite de quem pede
            return (string) collect($recusa->errors())->flatten()->first();
        }
    }

    private function trazer(int $businessId, int $id, int $quem): ?string
    {
        return DB::transaction(function () use ($businessId, $id, $quem): ?string {
            $a = DB::table('acesso_apagados')->where('business_id', $businessId)->where('id', $id)->lockForUpdate()->first();
            abort_if($a === null, 404);
            if ($a->voltou_como !== null) {
                return 'Este lançamento já voltou.';
            }
            /** @var array{lancamento: array<string, mixed>, itens: list<array<string, mixed>>, producao: list<array<string, mixed>>, pagamentos: list<array<string, mixed>>} $d */
            $d = json_decode((string) $a->dados, true, 512, JSON_THROW_ON_ERROR);
            if (($falta = $this->oQueFalta($businessId, $d)) !== null) {
                return $falta;
            }
            $novo = $this->lancamento($businessId, $a, $d, $quem);
            $this->itens($businessId, (string) $a->tipo, $novo, $d);
            DB::table('acesso_apagados')->where('id', $id)->update(['voltou_como' => $novo->id]);
            app(RegistroDeAcesso::class)->aconteceu($novo, 'recuperado', $businessId, ['numero' => (string) $a->numero, 'era' => (int) $a->original_id]);
            match ($a->tipo) {
                'purchase' => PurchaseCreatedOrModified::dispatch($novo),
                'expense' => event(new ExpenseCreatedOrModified($novo)),
                default => null,
            };

            return null;
        });
    }

    /** @param array<string, mixed> $d */
    private function oQueFalta(int $businessId, array $d): ?string
    {
        $t = $d['lancamento'];
        if (! DB::table('business_locations')->where('business_id', $businessId)->where('id', $t['location_id'])->exists()) {
            return 'A loja deste lançamento não existe mais.';
        }
        if ($t['contact_id'] !== null && Contact::where('business_id', $businessId)->find($t['contact_id']) === null) {
            return 'O cadastro da pessoa também foi excluído. Traga o cadastro de volta antes.';
        }
        $variacoes = array_unique(array_column($d['itens'], 'variation_id'));
        $vivas = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $businessId)->whereIn('v.id', $variacoes)->whereNull('v.deleted_at')->count();

        return $vivas < count($variacoes) ? 'Um produto deste lançamento não existe mais.' : null;
    }

    /** @param array<string, mixed> $d */
    private function lancamento(int $businessId, object $a, array $d, int $quem): Transaction
    {
        $dados = array_diff_key($d['lancamento'], array_flip(self::NAO_VOLTA));
        $venda = $a->tipo === 'sell';
        $dados = ['business_id' => $businessId, 'payment_status' => $venda ? null : 'due', 'created_by' => $quem, 'created_at' => now(), 'updated_at' => now()] + $dados;
        if ($venda) {
            $dados = ['status' => 'draft', 'sub_status' => null, 'invoice_no' => app(TransactionUtil::class)->getInvoiceNumber($businessId, 'draft', $dados['location_id'])] + $dados;
        } elseif ($a->tipo === 'purchase') {
            $dados = ['status' => 'pending'] + $dados;
        }
        $campo = $venda || $a->tipo === 'sales_order' ? 'staff_note' : 'additional_notes';
        $dados[$campo] = trim((string) ($dados[$campo] ?? '')."\n".$this->aviso($a, $d['pagamentos'], (int) ($d['parcelas'] ?? 0)));
        $dados = array_intersect_key($dados, array_flip(Schema::getColumnListing('transactions')));
        if (in_array($a->tipo, ['purchase', 'expense'], true)) {
            // Compra e despesa voltam devendo: gravadas como as telas gravam, o Financeiro faz a conta a pagar e o mês fechado recusa.
            $novo = (new Transaction)->setRawAttributes($dados);
            $novo->save();

            return $novo->refresh();
        }

        return Transaction::where('business_id', $businessId)->findOrFail(DB::table('transactions')->insertGetId($dados));
    }

    /** @param list<array<string, mixed>> $pagamentos */
    private function aviso(object $a, array $pagamentos, int $parcelas): string
    {
        $pago = array_sum(array_map(fn (array $p) => (float) $p['amount'] * ($p['is_return'] ? -1 : 1), $pagamentos));

        return 'Recuperado: era '.(filled($a->numero) ? $a->numero : $a->original_id).', apagado em '.date('d/m/Y H:i', (int) strtotime((string) $a->created_at)).'.'
            .(abs($pago) >= 0.005 ? ' Tinha pagamento de '.number_format($pago, 2, ',', '.').', que não voltou: lance de novo.' : '')
            .($parcelas > 1 ? " Estava em {$parcelas} parcelas, e voltou numa conta só." : '');
    }

    /** @param array<string, mixed> $d */
    private function itens(int $businessId, string $tipo, Transaction $novo, array $d): void
    {
        $tabela = self::TIPOS[$tipo][2];
        if ($tabela === null) {
            return;
        }
        $colunas = array_flip(Schema::getColumnListing($tabela));
        $de = [];
        // O item principal vem antes do que depende dele (adicional e item de kit), que aponta para o número novo.
        $ordem = collect($d['itens'])->sortBy(fn (array $l) => [(int) ! empty($l['parent_sell_line_id']), $l['id']]);
        foreach ($ordem as $l) {
            $linha = array_intersect_key(array_diff_key($l, array_flip(self::ITEM_NAO_VOLTA)), $colunas) + ['transaction_id' => $novo->id, 'created_at' => now(), 'updated_at' => now()];
            if (! empty($l['parent_sell_line_id'])) {
                $linha['parent_sell_line_id'] = $de[$l['parent_sell_line_id']] ?? null;
            }
            $de[$l['id']] = DB::table($tabela)->insertGetId($linha);
        }
        foreach ($d['producao'] as $p) {
            DB::table('sell_line_producao')->insert(['business_id' => $businessId, 'transaction_id' => $novo->id, 'transaction_sell_line_id' => $de[$p['transaction_sell_line_id']]]
                + array_diff_key($p, ['id' => 0]));
        }
    }
}
