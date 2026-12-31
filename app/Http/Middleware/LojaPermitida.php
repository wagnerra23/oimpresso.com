<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Scopes\NotasDaLoja;
use App\Services\Acesso\LojasPermitidas;
use App\Services\Acesso\RegrasDaEmpresa;
use App\User;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/**
 * Com a regra `conferir_loja`, quem é de uma loja não abre nem grava venda, compra, despesa, ajuste,
 * transferência, devolução ou pagamento de outra, também pelo endereço direto. As listas já filtram
 * por loja sem a regra; o que ela fecha é o registro aberto ou enviado pelo número.
 */
final class LojaPermitida
{
    /** Telas de lançamento => o número no endereço é de `transactions` ou de `transaction_payments`. */
    private const TELAS = [
        \App\Http\Controllers\SellController::class => 'transactions', \App\Http\Controllers\SellPosController::class => 'transactions',
        \App\Http\Controllers\SellReturnController::class => 'transactions', \App\Http\Controllers\PurchaseController::class => 'transactions',
        \App\Http\Controllers\PurchaseReturnController::class => 'transactions', \App\Http\Controllers\ExpenseController::class => 'transactions',
        \App\Http\Controllers\StockAdjustmentController::class => 'transactions', \App\Http\Controllers\StockTransferController::class => 'transactions',
        \App\Http\Controllers\TransactionPaymentController::class => 'transaction_payments',
        \App\Http\Controllers\PurchaseOrderController::class => 'transactions', \App\Http\Controllers\SalesOrderController::class => 'transactions',
    ];

    /**
     * Outras telas que abrem ou gravam um lançamento pelo número: endereço => de que tabela é o número e, quando ele vem no
     * corpo, o campo. O teste `UC-SEGU-34` confere que todo endereço de venda, compra e ordem com número está coberto.
     */
    private const ENDERECOS = [
        '#^(api/)?sells/\{(id|sale)\}#' => ['transactions'], '#^vendas/\{venda\}/#' => ['transactions'], '#^producao/vendas/\{id\}#' => ['transactions'],
        '#^compras/\{id\}/#' => ['transactions'], '#^purchase-(return/edit|order|requisition)/\{(?!location)#' => ['transactions'],
        '#^get-purchase-requisition-lines/\{#' => ['transactions'], '#^nfe-brasil/(api/)?transactions/\{tx\}#' => ['transactions'],
        '#^nfe-brasil/emissoes/\{id\}#' => ['nfe_emissoes'], '#^fiscal/acoes/venda-devolucao/\{#' => ['transactions'],
        '#^fiscal/(acoes/)?nfe/\{#' => ['nfe_emissoes'], '#^fiscal/rascunhos/\{id\}#' => ['nfe_rascunhos'],
        '#^fiscal/acoes/operacoes#' => ['nfe_emissoes', 'origem_id'], '#^fiscal/acoes/dfe/lote$#' => ['nfe_dfe_recebidos', 'ids'],
        '#^(fiscal/(acoes/)?dfe|nfe-brasil/manifestacao)/\{#' => ['nfe_dfe_recebidos'],
        '#^nfse/emitir$#' => ['transactions', 'transaction_id'], '#^nfse/transactions/\{tx\}#' => ['transactions'], '#^nfse/\{nfse\}#' => ['nfse_emissoes'],
        '#^producao/ordens/\{id\}#' => ['pcp_ordens'], '#^producao/lotes/\{id\}#' => ['purchase_lines'], '#^compras/propostas-preco/\{id\}#' => ['compras_propostas_preco'],
        '#^(financeiro/caixa|cash-register(/close-register)?)/\{#' => ['cash_registers'],
        '#^cash-register/close-register$#' => ['cash_registers', 'cash_register_id'],
        '#^compras/cotacoes/\{cotacao\}#' => ['compras_cotacoes'], '#^nfe-brasil/manifestacao/bulk/#' => ['nfe_dfe_recebidos', 'ids'],
        '#^(producao/os|comunicacao-visual/ordens)/\{id\}#' => ['comvis_os'], '#^comunicacao-visual/api/(os|ia/arte)/\{os\}#' => ['comvis_os'],
        '#^comunicacao-visual/(api/)?orcamentos/\{id\}#' => ['comvis_orcamentos'], '#^comunicacao-visual/(api/(ia/)?)?(instalacoes|instalacao)/\{id\}#' => ['cv_instalacoes'],
        '#^comunicacao-visual/api/entregas/\{id\}#' => ['comvis_entregas'], '#^comunicacao-visual/api/laudos/\{id\}#' => ['comvis_laudos'],
        '#^comunicacao-visual/api/extras/\{id\}#' => ['comvis_extras'], '#^comunicacao-visual/api/pendencias/\{id\}#' => ['comvis_os_pendencias'],
        '#^comunicacao-visual/api/pecas-do-cliente/\{id\}#' => ['comvis_pecas_do_cliente'], '#^comunicacao-visual/api/pecas/\{id\}#' => ['comvis_os_itens'],
        '#^comunicacao-visual/api/terceiros/\{id\}#' => ['comvis_terceiros'], '#^comunicacao-visual/api/recebimentos/\{id\}#' => ['comvis_recebimentos'],
        '#^comunicacao-visual/api/ocorrencias/\{id\}#' => ['comvis_ocorrencias'], '#^comunicacao-visual/api/apontamentos/\{apontamento\}#' => ['comvis_apontamentos'],
        '#^comunicacao-visual/api/terceirizados/servicos/\{id\}#' => ['cv_instalacoes'], '#^comunicacao-visual/api/veiculos/\{id\}#' => ['comvis_pecas_do_cliente'],
        '#^comunicacao-visual/api/chamados/\{id\}#' => ['comvis_chamados'], '#^comunicacao-visual/api/(campanha-lojas|ia/conferir-loja)/\{id\}#' => ['comvis_campanha_lojas'],
        '#^comunicacao-visual/api/pontos/\{id\}#' => ['comvis_pontos'], '#^comunicacao-visual/(api/)?visitas/\{id\}#' => ['comvis_visitas'], '#^comunicacao-visual/api/fotos/\{id\}#' => ['comvis_fotos'],
        '#^producao/romaneios/\{id\}#' => ['pcp_romaneios'], '#^(producao/apontamento/\{inicio\}|api/app/producao/apontamentos/\{id\})#' => ['pcp_apontamentos'], '#^producao/etapas/\{id\}#' => ['pcp_programacoes'],
        '#^manufacturing/production/\{#' => ['transactions'], '#^crm/order-request/\{#' => ['transactions'],
        '#^repair/(repair|edit-repair|print-label|print-repair)/\{#' => ['transactions'], '#^repair/update-repair-status$#' => ['transactions', 'repair_id'],
        '#^(api/)?repair/job-sheets?(-update)?/(add-parts/|print/|print-label/|save-parts/)?\{#' => ['repair_job_sheets'],
        '#^repair/producao-oficina/\{#' => ['repair_job_sheets'], '#^modules/(kitchen/mark-as-cooked|orders/mark-as-served)/\{#' => ['transactions'],
        '#^(oficina-auto/(ordens-servico|service-orders)/\{order\}|api/app/os/\{id\})#' => ['oficina_os_fichas'],
        '#^account/link-account(/\{|$)#' => ['transaction_payments', 'transaction_payment_id'],
        '#^(stock-adjustments/remove-expired-stock|reports/stock-expiry-edit-modal)/\{#' => ['purchase_lines'],
        '#^modules/orders/mark-line-order-as-served/\{#' => ['transaction_sell_lines'], '#^nfe-brasil/emissoes/lote/#' => ['nfe_emissoes', 'ids'],
        '#^notification/(get-template/\{|send$)#' => ['transactions', 'transaction_id'],
    ];

    /** Fechamento fiscal é da empresa toda: pela metade sairia errado, então não abre para quem é de uma loja. */
    private const DA_EMPRESA_INTEIRA = '#^fiscal/(sped|das|contabilidade)(/|$)#';

    /** Nomes no endereço que são o número do lançamento; variação, contato e loja não entram. */
    private const NUMERO = ['id', 'transaction_id', 'vendaId', 'sell', 'po', 'expense', 'purchase', 'purchase_order', 'purchase_order_id', 'sales_order', 'purchase_return',
        'sell_return', 'stock_adjustment', 'stock_transfer', 'payment', 'payment_id', 'sale', 'venda', 'tx', 'sellReturn', 'nota', 'production', 'repair', 'job_sheet',
        'purchase_requisition', 'purchase_requisition_id', 'purchase_line_id', 'order', 'nfse', 'emissao', 'recebido', 'os', 'cotacao', 'turno', 'cash_register', 'apontamento', 'inicio'];

    /** Linha de venda ou compra: não guarda a empresa, quem confere a empresa é o lançamento dela. */
    private const LINHAS = ['purchase_lines', 'transaction_sell_lines'];

    /** Ordem de serviço: a loja está no registro dela, e não num lançamento. Tabela => coluna que guarda o número da ordem. */
    private const ORDENS = ['repair_job_sheets' => 'id', 'oficina_os_fichas' => 'service_order_id'];

    /** Registro com loja própria, além da do lançamento dele, quando há um: basta a pessoa ser de uma das duas. */
    private const LOJA_PROPRIA = ['comvis_os' => 'producao_location_id', 'nfe_emissoes' => 'location_id', 'nfe_rascunhos' => 'location_id', 'compras_cotacoes' => 'location_id',
        'cash_registers' => 'location_id'];

    /** Parte de uma ordem da gráfica: não guarda loja, segue a da ordem. O orçamento segue a da ordem que nasceu dele. */
    private const PARTE_DA_OS = ['cv_instalacoes', 'comvis_entregas', 'comvis_laudos', 'comvis_extras', 'comvis_os_pendencias', 'comvis_pecas_do_cliente', 'comvis_os_itens',
        'comvis_terceiros', 'comvis_recebimentos', 'comvis_ocorrencias', 'comvis_apontamentos', 'comvis_orcamentos', 'comvis_chamados', 'comvis_campanha_lojas', 'comvis_pontos'];

    /** Parte da ordem da linha de produção, que pode ser da gráfica ou da fábrica: `os_tipo` diz qual => a tabela. */
    private const PARTE_DA_PRODUCAO = ['pcp_romaneios', 'pcp_apontamentos', 'pcp_programacoes'];

    private const ORDEM_DO_TIPO = ['comvis_os' => 'comvis_os', 'pcp_ordem' => 'pcp_ordens'];

    /** Ordem, orçamento, instalação ou etapa que vem fora do endereço, na gráfica e na produção => a tabela. */
    private const NO_CORPO_DA_GRAFICA = ['os_id' => 'comvis_os', 'os_ids' => 'comvis_os', 'os.*.os_id' => 'comvis_os', 'orcamento_id' => 'comvis_orcamentos', 'instalacao_id' => 'cv_instalacoes',
        'orcamento_item_id' => 'comvis_orcamento_itens', 'ponto_id' => 'comvis_pontos', 'refaz_id' => 'comvis_terceiros', 'programacao_id' => 'pcp_programacoes', 'os.*.programacao_id' => 'pcp_programacoes'];

    /** Só nestes o pedido diz de que tipo é a ordem. Nos outros, a ordem é a da gráfica, diga o pedido o que disser. */
    private const COM_TIPO_DE_ORDEM = '#^producao/(apontamento/qr|quadro/mover)$#';

    /** De quem é a foto, no pedido ou na própria foto => a tabela. Local, campanha e terceirizado são da empresa toda. */
    private const DONO_DA_FOTO = ['visita' => 'comvis_visitas', 'ocorrencia' => 'comvis_ocorrencias', 'peca' => 'comvis_pecas_do_cliente', 'ponto' => 'comvis_pontos', 'loja' => 'comvis_campanha_lojas',
        'chamado' => 'comvis_chamados', 'documento' => 'comvis_os_pendencias'];

    /** Avisos em que o número não é de lançamento: reserva de mesa e extrato do contato. */
    private const AVISO_DE_OUTRA_COISA = ['new_booking', 'send_ledger'];

    /** Lançamento que vem no corpo do pedido, e não no endereço. */
    private const NO_CORPO = ['transaction_id', 'purchase_id', 'sell_id'];

    private const CAMPOS = ['location_id', 'transfer_location_id', 'select_location_id'];

    public function __construct(private readonly RegrasDaEmpresa $regras) {}

    /** `$tabela` vem da rota, na API; nas telas, do controlador. `$corpo` é um campo a mais com o número do lançamento. */
    public function handle(Request $request, Closure $next, ?string $tabela = null, string $corpo = ''): Response
    {
        $u = $request->user();
        if ($tabela === null) {
            [$tabela, $corpo] = $this->doEndereco($request);
        }
        if (! $u instanceof User || $this->regras->vale('conferir_loja', (int) $u->business_id) === false || ($lojas = LojasPermitidas::daPessoa($u, (int) $u->business_id)) === null) {
            return $next($request);
        }
        if ($request->isMethodSafe()) {
            $request->attributes->set(NotasDaLoja::PEDIDO, $lojas);
        }
        $daEmpresa = preg_match(self::DA_EMPRESA_INTEIRA, (string) $request->route()?->uri()) === 1;
        if (! $daEmpresa && $this->corpoDaGrafica($request, $lojas, (int) $u->business_id) && ($tabela === null || $this->pode($request, $lojas, $tabela, (int) $u->business_id, $corpo))) {
            return $next($request);
        }

        $aviso = $daEmpresa ? 'Esta tela soma a empresa inteira, e o seu acesso é só a uma parte.' : 'Este lançamento é de uma loja que você não acessa.';

        return $request->expectsJson() || $request->ajax() && ! $request->header('X-Inertia')
            ? response()->json(['success' => false, 'msg' => $aviso, 'message' => $aviso], 403) : abort(403, $aviso);
    }

    /** @return array{0: string|null, 1: string} */
    private function doEndereco(Request $request): array
    {
        // Só no endereço dos avisos: nos outros o campo não quer dizer nada, e o número continua sendo conferido.
        if (str_starts_with((string) $request->route()?->uri(), 'notification/')
            && in_array($request->route('template_for') ?? $request->input('template_for'), self::AVISO_DE_OUTRA_COISA, true)) {
            return [null, ''];
        }
        foreach (self::ENDERECOS as $padrao => $de) {
            if (preg_match($padrao, (string) $request->route()?->uri()) === 1) {
                return [$de[0], $de[1] ?? ''];
            }
        }

        return [self::TELAS[ltrim((string) $request->route()?->getControllerClass(), '\\')] ?? null, ''];
    }

    /**
     * Ordem, orçamento e instalação enviados fora do endereço, em qualquer endereço da gráfica e da produção, também nos que não têm número.
     *
     * @param  array<int, int>  $lojas
     */
    private function corpoDaGrafica(Request $request, array $lojas, int $businessId): bool
    {
        $onde = (string) $request->route()?->uri();
        if (preg_match('#^(comunicacao-visual|(api/app/)?producao)/#', $onde) !== 1) {
            return true;
        }
        // Tipo que não se reconhece confere nas duas: o banco compara sem ligar para maiúscula nem acento.
        $ordens = preg_match(self::COM_TIPO_DE_ORDEM, $onde) === 1 ? (array) (self::ORDEM_DO_TIPO[$request->input('os_tipo')] ?? array_values(self::ORDEM_DO_TIPO)) : ['comvis_os'];
        $dono = is_string($request->input('dono')) ? (self::DONO_DA_FOTO[$request->input('dono')] ?? null) : null;
        if ($dono !== null && ! $this->alcanca($request->input('dono_id'), $dono, $lojas, $businessId)) {
            return false;
        }
        foreach (self::NO_CORPO_DA_GRAFICA as $campo => $tabela) {
            foreach ($tabela === 'comvis_os' ? $ordens : [$tabela] as $de) {
                if (! $this->alcanca($request->input($campo), $de, $lojas, $businessId)) {
                    return false;
                }
            }
        }

        return true;
    }

    /** @param  array<int, int>  $lojas */
    private function pode(Request $request, array $lojas, string $tabela, int $businessId, string $corpo): bool
    {
        if (! $request->isMethod('GET')) {
            foreach (self::NO_CORPO as $campo) {
                if (! $this->alcanca($request->input($campo), 'transactions', $lojas, $businessId)) {
                    return false;
                }
            }
            foreach (self::CAMPOS as $campo) {
                $loja = $request->input($campo);
                if (is_numeric($loja) && ! in_array((int) $loja, $lojas, true) && ! $this->destinoDeTransferencia($request, $campo)) {
                    return false;
                }
            }
        }
        if ($corpo !== '' && ! $this->alcanca($request->input($corpo), $tabela, $lojas, $businessId)) {
            return false;
        }
        $noEndereco = array_intersect_key($request->route()?->parameters() ?? [], array_flip(self::NUMERO));
        // `payments/{payment}` com GET mostra os pagamentos da venda: ali o número é o da venda.
        $daVenda = $tabela === 'transaction_payments' && (array_key_exists('transaction_id', $noEndereco) || $request->route()?->getActionMethod() === 'show');

        return $this->alcanca(reset($noEndereco), $daVenda ? 'transactions' : $tabela, $lojas, $businessId);
    }

    /**
     * Todos os lançamentos do valor ("7", ou "7,8" na API) são de loja da pessoa?
     *
     * @param  array<int, int>  $lojas
     */
    private function alcanca(mixed $valor, string $tabela, array $lojas, int $businessId): bool
    {
        $valor = $valor instanceof \Illuminate\Database\Eloquent\Model ? $valor->getKey() : $valor; // a rota já trocou o número pelo registro
        $lista = is_array($valor) ? array_filter($valor, is_scalar(...)) : (is_scalar($valor) ? explode(',', (string) $valor) : []);
        foreach ($lista as $id) {
            // "7abc" também vale 7 para o banco, então a conta é a mesma dele.
            if ((int) $id > 0 && ! $this->umAlcanca((int) $id, $tabela, $lojas, $businessId)) {
                return false;
            }
        }

        return true;
    }

    /** @param  array<int, int>  $lojas */
    private function umAlcanca(int $id, string $tabela, array $lojas, int $businessId): bool
    {
        if (in_array($tabela, self::PARTE_DA_OS, true)) {
            $os = $tabela === 'comvis_orcamentos' ? DB::table('comvis_os')->where('business_id', $businessId)->where('orcamento_id', $id)->pluck('id')
                : DB::table($tabela)->where('business_id', $businessId)->where('id', $id)->pluck('os_id')->filter();

            return $os->every(fn ($n) => $this->umAlcanca((int) $n, 'comvis_os', $lojas, $businessId));
        }
        if (in_array($tabela, self::PARTE_DA_PRODUCAO, true)) {
            $de = DB::table($tabela)->where('business_id', $businessId)->where('id', $id)->first(['os_tipo', 'os_id']);
            $ordem = self::ORDEM_DO_TIPO[(string) $de?->os_tipo] ?? null;

            return $ordem === null || (int) $de->os_id === 0 || $this->umAlcanca((int) $de->os_id, $ordem, $lojas, $businessId);
        }
        if ($tabela === 'comvis_fotos') {
            $f = DB::table($tabela)->where('business_id', $businessId)->where('id', $id)->first(['dono', 'dono_id']);
            $dono = self::DONO_DA_FOTO[(string) $f?->dono] ?? null;

            return $dono === null || $this->umAlcanca((int) $f->dono_id, $dono, $lojas, $businessId);
        }
        if (in_array($tabela, ['comvis_visitas', 'comvis_orcamento_itens'], true)) { // a visita segue o orçamento que nasceu dela; o item, o orçamento dele
            $orcamento = (int) DB::table($tabela)->where('business_id', $businessId)->where('id', $id)->value('orcamento_id');

            return $orcamento === 0 || $this->umAlcanca($orcamento, 'comvis_orcamentos', $lojas, $businessId);
        }
        if (isset(self::ORDENS[$tabela])) {
            $loja = DB::table($tabela)->where('business_id', $businessId)->where(self::ORDENS[$tabela], $id)->value('location_id');

            return $loja === null || in_array((int) $loja, $lojas, true);
        }
        if (isset(self::LOJA_PROPRIA[$tabela])) {
            $r = DB::table($tabela)->where('business_id', $businessId)->where('id', $id)->first();
            $loja = $r?->{self::LOJA_PROPRIA[$tabela]};
            if (($r->transaction_id ?? null) === null || $loja !== null && in_array((int) $loja, $lojas, true)) {
                return $loja === null || in_array((int) $loja, $lojas, true);
            }
        }
        $transacao = $tabela === 'transactions' ? $id : (int) DB::table($tabela)
            ->when(! in_array($tabela, self::LINHAS, true), fn ($q) => $q->where('business_id', $businessId))->where('id', $id)->value('transaction_id');
        $t = DB::table('transactions')->where('business_id', $businessId)->where('id', $transacao)->first(['id', 'location_id', 'type', 'transfer_parent_id']);
        if ($t === null || $t->location_id === null) {
            return true; // não existe ou não é de loja: quem decide é a própria tela
        }
        // Transferência tem dois lados: quem é de qualquer um deles vê.
        $outro = in_array($t->type, ['sell_transfer', 'purchase_transfer'], true) ? DB::table('transactions')->where('business_id', $businessId)
            ->where(fn ($q) => $q->where('transfer_parent_id', $t->id)->orWhere('id', (int) $t->transfer_parent_id))->value('location_id') : null;

        return in_array((int) $t->location_id, $lojas, true) || ($outro !== null && in_array((int) $outro, $lojas, true));
    }

    /** Mandar mercadoria para outra loja é o normal da transferência: só a origem precisa ser a da pessoa. */
    private function destinoDeTransferencia(Request $request, string $campo): bool
    {
        return $campo === 'transfer_location_id' && is_numeric($request->input('location_id'));
    }
}
