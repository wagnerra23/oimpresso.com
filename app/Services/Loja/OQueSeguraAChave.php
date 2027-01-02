<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Domain\Devolucao\Models\ConsignacaoRemessa;
use App\Domain\Devolucao\Services\ConsignacaoDaVenda;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O que está em aberto em cada função da loja (UC-VLOJ-545 e 546). Desligada, a tela da função some: quem tem peça
 * separada, contagem no meio ou sinal guardado ficaria sem onde terminar. Por isso `RegrasDaLoja::definir` recusa desligar.
 *
 * O vale-presente é só aviso: o vale continua valendo no papel, e a dona pode parar de vender e de aceitar.
 */
final class OQueSeguraAChave
{
    /** chave => [tabela, uma, várias] */
    private const REGISTRO = [
        'receber_conferindo' => ['transferencia_faltas', 'falta de transferência sem decisão', 'faltas de transferência sem decisão'],
        'peca_de_outra_loja' => ['loja_separacoes', 'peça para separar ou entregar', 'peças para separar ou entregar'],
        'pedido_do_site_na_loja' => ['loja_separacoes', 'pedido do site para separar ou entregar', 'pedidos do site para separar ou entregar'],
        'condicional' => ['consignacao_remessas', 'condicional com a cliente', 'condicionais com clientes'],
        'consignacao_com_revendedora' => ['consignacao_remessas', 'consignação com a revendedora', 'consignações com revendedoras'],
        'contagem_de_estoque' => ['estoque_contagens', 'contagem aberta ou esperando aprovação', 'contagens abertas ou esperando aprovação'],
        'reserva_com_sinal' => ['loja_pedidos', 'reserva ou pedido em aberto', 'reservas ou pedidos em aberto'],
        'pedido_online' => ['loja_pedidos', 'reserva ou pedido em aberto', 'reservas ou pedidos em aberto'],
        'consignado_do_fornecedor' => ['loja_consignado_acertos', 'consignado do fornecedor sem acerto final', 'consignados do fornecedor sem acerto final'],
        'autoatendimento' => ['loja_auto_pedidos', 'pedido do autoatendimento esperando pagamento', 'pedidos do autoatendimento esperando pagamento'],
        'franquia' => ['loja_franquia_pedidos', 'pedido de franqueado em aberto', 'pedidos de franqueado em aberto'],
        'frente_de_caixa' => ['loja_vendas_suspensas', 'venda suspensa na frente de caixa', 'vendas suspensas na frente de caixa'],
        'faccao' => ['loja_faccao_ordens', 'ordem na facção', 'ordens na facção'],
        'devolucao_pelo_correio' => ['loja_devolucoes_correio', 'devolução pelo correio em aberto', 'devoluções pelo correio em aberto'],
    ];

    public function __construct(private readonly ConsignadoDoFornecedor $consignado) {}

    /**
     * A frase da recusa, ou nulo quando nada segura.
     *
     * @param  array<string, mixed>  $ligadas  as regras gravadas da empresa
     */
    public function recusa(int $businessId, string $regra, array $ligadas): ?string
    {
        $n = $this->quantas($businessId, $regra, $ligadas);
        if ($n === 0) {
            return null;
        }

        return 'Não dá para desligar: '.($n === 1 ? 'há 1 '.self::REGISTRO[$regra][1] : "há {$n} ".self::REGISTRO[$regra][2]).'. Termine ou cancele antes.';
    }

    /** O que a pessoa precisa saber, sem impedir. */
    public function aviso(int $businessId, string $regra): ?string
    {
        if ($regra !== 'vale_presente' || ! Schema::hasTable('vales_presente')) {
            return null;
        }
        $v = DB::table('vales_presente')->where('business_id', $businessId)->whereNull('cancelado_em')->where('saldo', '>', 0)
            ->where(fn ($q) => $q->whereNull('validade')->orWhere('validade', '>=', now()->toDateString()))->selectRaw('COUNT(*) as n, COALESCE(SUM(saldo), 0) as total')->first();
        $n = (int) ($v->n ?? 0);

        return $n === 0 ? null : 'Há '.($n === 1 ? '1 vale' : "{$n} vales").' com saldo, R$ '.number_format((float) $v->total, 2, ',', '.').' ao todo. Desligada, a loja para de aceitar.';
    }

    /** @param  array<string, mixed>  $ligadas */
    private function quantas(int $businessId, string $regra, array $ligadas): int
    {
        if (! isset(self::REGISTRO[$regra]) || ! Schema::hasTable(self::REGISTRO[$regra][0])) {
            return 0;
        }
        $onde = fn (): Builder => DB::table(self::REGISTRO[$regra][0])->where('business_id', $businessId);

        return match ($regra) {
            'receber_conferindo' => $onde()->whereNull('decisao')->count(),
            'peca_de_outra_loja' => $onde()->where('origem', '<>', 'site')->whereIn('situacao', ['separar', 'pronta'])->count(),
            'pedido_do_site_na_loja' => $onde()->where('origem', 'site')->whereIn('situacao', ['separar', 'pronta'])->count(),
            'condicional' => $onde()->where('tipo', ConsignacaoRemessa::TIPO_CONDICIONAL)->where('estado', ConsignacaoRemessa::ESTADO_ABERTA)->count(),
            // Ligada também no servidor, a tela continua aberta depois de desligar aqui.
            'consignacao_com_revendedora' => ConsignacaoDaVenda::ligadaNoServidor($businessId) ? 0
                : $onde()->where('tipo', ConsignacaoRemessa::TIPO_CONSIGNACAO)->where('estado', ConsignacaoRemessa::ESTADO_ABERTA)->count(),
            'contagem_de_estoque' => $onde()->whereIn('status', ['aberta', 'fechada'])->count(),
            // A tela é uma só para as duas chaves: enquanto a outra estiver ligada, ninguém fica sem onde terminar.
            'reserva_com_sinal' => empty($ligadas['pedido_online']) ? $this->pedidosAbertos($onde()) : 0,
            'pedido_online' => empty($ligadas['reserva_com_sinal']) ? $this->pedidosAbertos($onde()) : 0,
            'autoatendimento' => $onde()->where('situacao', 'aguardando')->count(),
            'frente_de_caixa' => $onde()->whereNull('retomada_em')->count(),
            'franquia' => $onde()->whereIn('situacao', ['enviado', 'aprovado', 'separado'])->count(),
            'faccao' => $onde()->where('situacao', 'na_faccao')->count(),
            'consignado_do_fornecedor' => $this->consignado->abertos($businessId),
            default => $onde()->where( // devolucao_pelo_correio
                fn ($q) => $q->whereIn('situacao', ['autorizada', 'postada'])->orWhere('reembolso_pendente', 1))->count(),
        };
    }

    private function pedidosAbertos(Builder $pedidos): int
    {
        return $pedidos->whereIn('etapa', ['reservado', 'separado', 'saiu'])->where('origem', '<>', PedidosDaLoja::DO_TERMINAL)->count();
    }
}
