<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\Http\Middleware\ConfereLeitura;
use App\Transaction;
use App\User;
use Illuminate\Support\Facades\DB;

/** Só lê: quem, nesta empresa, mudaria com cada conferência ligada. */
final class QuemMudaria
{
    private const LEITURAS = [
        'home' => 'totais da tela inicial', 'itens' => 'relatório de itens', 'lucro' => 'lucro', 'contas' => 'contas bancárias',
        'despesas' => 'despesas', 'caixa' => 'caixas', 'estoque' => 'relatório de estoque', 'produtos' => 'produtos pela API',
        'contatos' => 'clientes e fornecedores pela API', 'leads' => 'leads pela API',
        'rascunhos' => 'lista de rascunhos', 'orcamentos' => 'lista de orçamentos', 'vendas' => 'impressão e link da venda', 'devido' => 'compras, pagamentos e saldo na ficha do contato',
    ];

    public function __construct(private readonly ProtecaoDeConta $protecao) {}

    /** Quem vê os números da empresa nas telas: o painel, o resultado ou todas as vendas. */
    public const NUMEROS_DA_EMPRESA = ['dashboard.data', 'profit_loss_report.view', 'sell.view'];

    /** Quem abre o fechamento fiscal, que não se divide por loja. */
    private const FECHAMENTO_FISCAL = ['fiscal.sped.export', 'fiscal.access', 'nfebrasil.emit.manage', 'fiscal.nfe.acoes'];

    /** @return array{conferir_leituras: array<int, array{pessoa: string, muda: string}>, conferir_loja: array<int, array{pessoa: string, muda: string}>, conferir_jana: array<int, array{pessoa: string, muda: string}>, relatorios_so_as_proprias: array<int, array{pessoa: string, muda: string}>, conferir_funcao_de_terceiros: array<int, array{pessoa: string, muda: string}>} */
    public function daEmpresa(int $businessId): array
    {
        $saida = ['conferir_leituras' => [], 'conferir_loja' => [], 'conferir_jana' => [], 'relatorios_so_as_proprias' => [], 'conferir_funcao_de_terceiros' => []];
        $pessoas = User::query()->where('business_id', $businessId)->where('user_type', 'user')->where('status', 'active')
            ->where('allow_login', 1)->with(['roles.permissions', 'permissions'])->orderBy('first_name')->get();
        $falamComJana = \Illuminate\Support\Facades\Schema::hasTable('jana_conversas')
            ? DB::table('jana_conversas')->where('business_id', $businessId)->where('updated_at', '>=', now()->subDays(30))->distinct()->pluck('user_id')->flip() : collect();
        foreach ($pessoas as $u) {
            if ($this->protecao->administra($u, $businessId)) {
                continue;
            }
            $nome = trim($u->first_name.' '.$u->last_name) ?: (string) $u->username;
            $perde = array_values(array_intersect_key(self::LEITURAS, array_filter(ConfereLeitura::LEITURAS, fn (array $p) => ! $u->canAny($p))));
            if ($perde !== []) {
                $saida['conferir_leituras'][] = ['pessoa' => $nome, 'muda' => 'deixa de ler '.implode(', ', $perde)];
            }
            $lojas = LojasPermitidas::daPessoa($u, $businessId);
            if ($lojas !== null) {
                $fora = DB::table('transactions')->where('business_id', $businessId)->where('created_by', $u->id)->whereNotIn('location_id', $lojas)
                    ->where('created_at', '>=', now()->subDays(30))->count();
                if ($u->canAny(self::FECHAMENTO_FISCAL)) {
                    $saida['conferir_loja'][] = ['pessoa' => $nome, 'muda' => 'deixa de abrir o SPED, o DAS e o pacote do contador, que são da empresa inteira'];
                }
                if ($fora > 0) {
                    $saida['conferir_loja'][] = ['pessoa' => $nome, 'muda' => 'fez '.($fora === 1 ? '1 lançamento' : "{$fora} lançamentos").' em outra loja nos últimos 30 dias'];
                }
            }
            if ($falamComJana->has($u->id) && ! $u->canAny(self::NUMEROS_DA_EMPRESA)) {
                $saida['conferir_jana'][] = ['pessoa' => $nome, 'muda' => 'deixa de receber da Jana faturamento, recebimentos e metas'];
            }
            if (Transaction::soVeAsPropriasVendas($u) && $u->canAny(['purchase_n_sell_report.view', 'sales_representative.view'])) {
                $saida['relatorios_so_as_proprias'][] = ['pessoa' => $nome, 'muda' => 'deixa de ver nos relatórios as vendas dos colegas'];
            }
            if ($u->canAny(['user.create', 'user.update', 'roles.create', 'roles.update'])) {
                $saida['conferir_funcao_de_terceiros'][] = ['pessoa' => $nome, 'muda' => 'só dá a outra pessoa o que também pode'];
            }
        }

        return $saida;
    }
}
