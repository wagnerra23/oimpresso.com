<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Acoes;

use App\Services\FeatureFlagService;
use App\Services\Jana\CompraNovaDaJana;
use App\Utils\Util;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Compras\Services\RequisicaoEstoqueMinimoService;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Fontes\EstoqueMinimoFonte;
use Modules\Forja\Services\Motor\Recados\DestinatariosDaEmpresa;
use Modules\Forja\Services\Motor\Recados\RecadoAoFornecedorDoRascunho;

/**
 * Entrega · `repor_estoque`: RASCUNHO de compra com os itens listados na tarefa.
 *
 * Registro interno, nunca enviado a fornecedor: grava uma requisição de compra do núcleo
 * (`transactions.type = purchase_requisition`, status `ordered`, sem fornecedor) por local, que o
 * comprador confere e transforma em pedido na tela de Compras. Não cria pedido e não mexe em
 * estoque. Por isso roda após a aprovação mesmo com `envio_cliente` desligado — e continua
 * idempotente: a marca da tarefa nas observações impede um segundo rascunho.
 *
 * Reaproveita a regra do Compras (`RequisicaoEstoqueMinimoService`): quantidade = teto(mínimo +
 * prometido − saldo sem o bloqueado − a caminho), preço sugerido = o da última compra, variação já numa requisição aberta fica de fora.
 * O saldo é relido agora: item que já voltou ao mínimo sai do rascunho.
 *
 * Onda B parte 3: depois do rascunho, o pedido de cotação a cada fornecedor (o da última compra do
 * item) vira um CARTÃO de mensagem para o dono aprovar ({@see RecadoAoFornecedorDoRascunho}). Daqui
 * nada vai ao fornecedor: só nasce o cartão, que passa pelo dono como qualquer mensagem.
 *
 * Etapa 5 da tela única da Jana (o pedido de compra): com a chave da empresa `janaSimPedidoCompra`
 * ligada (GrowthBook por `business_id`, DESLIGADA por padrão) e o sim do dono NAQUELE cartão, a
 * requisição dá lugar a um RASCUNHO de pedido por fornecedor (o da última compra do item), aberto na
 * tela de Compras ({@see CompraNovaDaJana::guardarDoMotor}). Só produto e quantidade: nenhum preço nem
 * total sai da Jana (o custo e o total são os da tela) e nada é gravado em `transactions`,
 * `purchase_lines` ou estoque; o pedido só existe no Salvar de sempre. O "faz e me avisa" segue na
 * requisição. Chave desligada = comportamento de antes, intacto.
 */
final class RascunhoDeCompraAcao implements AcaoExecutavel
{
    public const ACAO = 'repor_estoque';

    public const CANAL = 'interno';

    public const CHAVE = 'janaSimPedidoCompra';

    /** A chave da empresa. Sem resposta do GrowthBook = desligada. */
    public static function ligadaNaEmpresa(int $businessId): bool
    {
        if ($businessId <= 0) {
            return false;
        }
        try {
            return app(FeatureFlagService::class)->isOn(self::CHAVE, ['business_id' => $businessId]);
        } catch (\Throwable) {
            return false;
        }
    }

    public function acaoTipo(): string
    {
        return self::ACAO;
    }

    public function chegaAoCliente(): bool
    {
        return false;
    }

    public static function marca(int $tarefaId): string
    {
        return 'Rascunho do motor de decisão (tarefa #'.$tarefaId.'): conferir antes de virar pedido.';
    }

    public function preparar(int $businessId, Tarefa $t): array
    {
        $agora = Carbon::now()->toIso8601String();
        $itens = $this->itensAbaixo($businessId, (array) (((array) $t->explicacao)['itens'] ?? []));
        if ($itens === []) {
            return ['acao' => self::ACAO, 'status' => 'dispensada', 'motivo' => 'Nenhum item da lista segue abaixo do mínimo (ou já está numa requisição aberta).', 'canal' => self::CANAL, 'destinatario' => null, 'mensagem' => null, 'campos' => ['itens' => []], 'hash' => null, 'preparado_em' => $agora];
        }

        $linhas = array_map(fn (array $i): string => sprintf('- %s: %s un. (saldo %s%s, mínimo %s)', $i['produto'], $i['quantidade'], self::num($i['saldo']), self::detalhe($i), self::num($i['minimo'])), $itens);
        $mensagem = (self::ligadaNaEmpresa($businessId)
            ? 'Rascunho de pedido de compra por fornecedor (o da última compra), sem preço: você confere e salva na tela de Compras:'
            : 'Rascunho de requisição de compra, sem fornecedor, para o comprador conferir:')."\n".implode("\n", $linhas);

        return [
            'acao'         => self::ACAO,
            'status'       => 'pronto',
            'motivo'       => null,
            'canal'        => self::CANAL,
            'destinatario' => null,
            'mensagem'     => $mensagem,
            'campos'       => ['itens' => $itens],
            'hash'         => hash('sha256', self::ACAO.'|'.json_encode($itens)),
            'preparado_em' => $agora,
        ];
    }

    public function executar(int $businessId, Tarefa $t, array $preparado): array
    {
        if (($preparado['status'] ?? null) !== 'pronto') {
            return ['status' => 'dispensada', 'motivo' => (string) ($preparado['motivo'] ?? 'nada a repor')];
        }
        if (($preparado['sim_do_dono'] ?? false) === true && self::ligadaNaEmpresa($businessId)) {
            return $this->pedidosPorFornecedor($businessId, $t, $preparado);
        }
        if (! Schema::hasTable('transactions') || ! Schema::hasTable('purchase_lines')) {
            return ['status' => 'sem_canal', 'motivo' => 'Módulo de compras sem as tabelas de requisição nesta instalação.'];
        }

        $marca = self::marca((int) $t->id);
        $ja = DB::table('transactions')
            ->where('business_id', $businessId)
            ->where('type', 'purchase_requisition')
            ->where('additional_notes', $marca)
            ->pluck('id')->map(fn ($id) => (int) $id)->all();
        if ($ja !== []) {
            return ['status' => 'rascunho_criado', 'motivo' => 'já existia', 'requisicoes' => $ja, 'recados' => $this->recados($businessId, $t, $preparado)];
        }

        $agora = Carbon::now();
        $criadoPor = (int) ($t->decidida_por ?? 0);
        $ids = DB::transaction(function () use ($businessId, $t, $preparado, $marca, $agora, $criadoPor): array {
            $ids = [];
            $porLocal = [];
            foreach ((array) $preparado['campos']['itens'] as $i) {
                $porLocal[(int) $i['location_id']][] = $i;
            }
            ksort($porLocal);
            foreach ($porLocal as $localId => $itens) {
                $cab = [
                    'business_id' => $businessId, 'location_id' => $localId, 'contact_id' => null,
                    'type' => 'purchase_requisition', 'status' => 'ordered',
                    'ref_no' => $this->referencia($businessId, (int) $t->id, $localId),
                    'transaction_date' => $agora, 'additional_notes' => $marca,
                    'created_by' => $criadoPor, 'created_at' => $agora, 'updated_at' => $agora,
                ];
                if (Schema::hasColumn('transactions', 'essentials_duration')) {
                    $cab['essentials_duration'] = 0;
                }
                $reqId = (int) DB::table('transactions')->insertGetId($cab);
                DB::table('purchase_lines')->insert(array_map(fn (array $i): array => [
                    'transaction_id' => $reqId, 'product_id' => (int) $i['product_id'], 'variation_id' => (int) $i['variation_id'],
                    'quantity' => $i['quantidade'], 'purchase_price' => $i['preco'], 'purchase_price_inc_tax' => $i['preco_com_imposto'],
                    'item_tax' => $i['imposto'], 'tax_id' => $i['tax_id'], 'created_at' => $agora, 'updated_at' => $agora,
                ], $itens));
                $ids[] = $reqId;
            }

            return $ids;
        });

        return ['status' => 'rascunho_criado', 'motivo' => null, 'requisicoes' => $ids, 'recados' => $this->recados($businessId, $t, $preparado)];
    }

    /**
     * Etapa 5: um rascunho de pedido por fornecedor (o da última compra do item; sem compra anterior, a pessoa
     * escolhe na tela), da pessoa que disse sim. Só produto e quantidade. Idempotente pela marca da tarefa; item que
     * já está num rascunho aberto do motor fica de fora.
     *
     * @param  array<string, mixed>  $preparado
     * @return array<string, mixed>
     */
    private function pedidosPorFornecedor(int $businessId, Tarefa $t, array $preparado): array
    {
        if (! Schema::hasTable('jana_rascunhos')) {
            return ['status' => 'sem_canal', 'motivo' => 'Sem a tabela de rascunhos da Jana nesta instalação.'];
        }
        $compra = app(CompraNovaDaJana::class);
        $marca = self::marca((int) $t->id);
        $ids = $compra->doMotor($businessId, $marca);
        if ($ids === []) {
            $dono = (int) ($t->decidida_por ?? 0);
            $emAberto = $compra->produtosEmRascunhoDoMotor($businessId);
            $porFornecedor = [];
            foreach ((array) $preparado['campos']['itens'] as $i) {
                if ($dono > 0 && ! in_array((int) $i['product_id'], $emAberto, true)) {
                    $f = app(DestinatariosDaEmpresa::class)->ultimoFornecedor($businessId, (int) $i['variation_id']) ?? 0;
                    $porFornecedor[$f][] = ['product_id' => (int) $i['product_id'], 'quantidade' => (float) $i['quantidade']];
                }
            }
            if ($porFornecedor === []) {
                return ['status' => 'dispensada', 'motivo' => 'Os itens já estão num rascunho de pedido aberto (ou falta quem disse sim).'];
            }
            ksort($porFornecedor);
            foreach ($porFornecedor as $f => $itens) {
                $ids[] = $compra->guardarDoMotor($businessId, $dono, (int) $t->id, $f > 0 ? (int) $f : null, $itens, $marca);
            }
        }

        return ['status' => 'rascunho_criado', 'motivo' => 'Rascunho de pedido por fornecedor aberto na tela de Compras: confira e salve.', 'pedidos' => $ids, 'recados' => $this->recados($businessId, $t, $preparado)];
    }

    /**
     * Cartões de cotação aos fornecedores dos itens (só cartão: o dono aprova antes de sair).
     *
     * @param  array<string, mixed>  $preparado
     * @return list<int>
     */
    private function recados(int $businessId, Tarefa $t, array $preparado): array
    {
        return app(RecadoAoFornecedorDoRascunho::class)->propor($businessId, $t, array_values((array) ($preparado['campos']['itens'] ?? [])));
    }

    /**
     * @param  list<array<string, mixed>>  $listados  itens da tarefa
     * @return list<array<string, mixed>>
     */
    private function itensAbaixo(int $businessId, array $listados): array
    {
        if ($businessId <= 0 || $listados === [] || ! Schema::hasTable('variation_location_details') || ! Schema::hasTable('products')) {
            return [];
        }
        $vldIds = array_values(array_filter(array_map(fn ($i) => (int) ($i['vld_id'] ?? 0), $listados)));
        $atuais = DB::table('variation_location_details as vld')
            ->join('products as p', 'p.id', '=', 'vld.product_id')
            ->where('p.business_id', $businessId)
            ->whereIn('vld.id', $vldIds)
            ->whereNotIn('vld.location_id', \Modules\Forja\Services\Motor\Fontes\EstoqueMinimoFonte::foraDaVenda($businessId))
            ->get(['vld.id', 'vld.variation_id', 'vld.product_id', 'vld.location_id', 'vld.qty_available', 'p.alert_quantity'])
            ->keyBy('id');

        $abertas = [];
        if (Schema::hasTable('purchase_lines') && Schema::hasTable('transactions')) {
            $abertas = DB::table('purchase_lines as pl')
                ->join('transactions as t', 't.id', '=', 'pl.transaction_id')
                ->where('t.business_id', $businessId)
                ->where('t.type', 'purchase_requisition')
                ->whereIn('t.status', ['ordered', 'partial'])
                ->get(['t.location_id', 'pl.variation_id'])
                ->mapWithKeys(fn ($r) => [$r->location_id.':'.$r->variation_id => true])
                ->all();
        }

        $compras = class_exists(RequisicaoEstoqueMinimoService::class) ? app(RequisicaoEstoqueMinimoService::class) : null;
        $bloqueadas = EstoqueMinimoFonte::bloqueadas($businessId);
        ['chega' => $chega, 'prometido' => $prometido] = EstoqueMinimoFonte::compromissos($businessId);
        $saida = [];
        foreach ($listados as $i) {
            $a = $atuais->get((int) ($i['vld_id'] ?? 0));
            if ($a === null || isset($abertas[$a->location_id.':'.$a->variation_id])) {
                continue;
            }
            // US-AP-019: o item que entrou pelo que os clientes pediram e não havia tem este mínimo, não o do cadastro.
            $minimo = max((float) $a->alert_quantity, (float) ($i['perdida'] ?? 0));
            $bloqueado = $bloqueadas[$a->variation_id][$a->location_id] ?? 0.0;
            $reservado = $prometido[$a->variation_id][$a->location_id] ?? 0.0;
            $caminho = $chega[$a->variation_id][$a->location_id] ?? 0.0;
            $util = (float) $a->qty_available - $bloqueado - $reservado + $caminho;
            $qtd = $compras !== null
                ? RequisicaoEstoqueMinimoService::quantidadeSugerida($minimo, $util)
                : (int) max(0, ceil(round($minimo - $util, 4)));
            if ($qtd <= 0) {
                continue;
            }
            $ultima = $compras !== null && Schema::hasTable('purchase_lines') ? $compras->ultimaCompra($businessId, (int) $a->variation_id) : null;
            $saida[] = [
                'vld_id'            => (int) $a->id,
                'variation_id'      => (int) $a->variation_id,
                'product_id'        => (int) $a->product_id,
                'location_id'       => (int) $a->location_id,
                'produto'           => (string) ($i['produto'] ?? 'Produto #'.$a->product_id),
                'saldo'             => round((float) $a->qty_available, 4),
                'minimo'            => round($minimo, 4),
                'quantidade'        => $qtd,
                'preco'             => (float) ($ultima->purchase_price ?? 0),
                'preco_com_imposto' => (float) ($ultima->purchase_price_inc_tax ?? 0),
                'imposto'           => (float) ($ultima->item_tax ?? 0),
                'tax_id'            => $ultima->tax_id ?? null,
            ] + array_filter(['bloqueado' => $bloqueado, 'prometido' => $reservado, 'a_caminho' => $caminho], fn (float $x): bool => $x > 0);
        }

        return $saida;
    }

    /** O que mexe na conta além do saldo e do mínimo, só o que houver. @param array<string, mixed> $i */
    private static function detalhe(array $i): string
    {
        $texto = '';
        foreach (['bloqueado' => 'bloqueado', 'prometido' => 'prometido', 'a_caminho' => 'a caminho'] as $campo => $nome) {
            $texto .= isset($i[$campo]) ? ", {$nome} ".self::num($i[$campo]) : '';
        }

        return $texto;
    }

    private function referencia(int $businessId, int $tarefaId, int $localId): string
    {
        if (Schema::hasTable('reference_counts') && class_exists(Util::class)) {
            try {
                $util = app(Util::class);

                return (string) $util->generateReferenceNumber('purchase_requisition', $util->setAndGetReferenceCount('purchase_requisition', $businessId), $businessId);
            } catch (\Throwable) {
                // segue com a referência do motor
            }
        }

        return 'MOTOR-'.$tarefaId.'-'.$localId;
    }

    private static function num(float $v): string
    {
        return rtrim(rtrim(number_format($v, 4, ',', '.'), '0'), ',');
    }
}
