<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services;

use App\Domain\Fsm\Models\SaleStageHistory;
use App\Domain\Fsm\Support\FsmAuthorizationFlag;
use App\Scopes\ScopeByBusiness;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Modules\OficinaAuto\Entities\ServiceOrder;
use Modules\OficinaAuto\Entities\ServiceOrderItem;
use Modules\OficinaAuto\Http\Controllers\ServiceOrderController;
use RuntimeException;

/**
 * OS de GARANTIA da oficina aberta pela devolução de venda (Devolução V3.2, onda 4, 2026-12-09).
 *
 * Quando a venda devolvida veio de uma OS da oficina (`service_orders.transaction_id` = a venda),
 * os itens "refazer" não vão para a Produção (`Modules\Producao\Services\OsDeRetrabalho`): viram
 * uma OS NOVA da oficina, ligada à original (`garantia_de_id`), marcada garantia ou cobrável e com
 * o motivo da refação.
 *
 * O quê: a OS nova tem a mesma empresa, veículo, cliente e tipo da original e nasce como qualquer OS
 * da oficina (ServiceOrderController::store / AcoesOsDoApp::criar): `status = aberta` e etapa
 * INICIAL do processo do tipo (`recepcao` no `oficina_mecanica_os`, `aberta` no legado
 * `cacamba_manutencao`), pelo ServiceOrderPipelineStarter. Os itens a refazer entram como itens da
 * OS, com valor ZERO: a refação não decide preço (ver `abrir`).
 *
 * Estoque e venda: nada agora. É a conclusão da OS (ConcluirOsOficina → ServiceOrderObserver) que
 * baixa as peças e gera a venda derivada, como em toda OS da oficina.
 *
 * Idempotente: uma OS por ocorrência da devolução (`uq_so_business_devolucao_ocorrencia`).
 * Cancelar só enquanto a OS está na etapa inicial; depois disso é recusado.
 *
 * Tier 0 (ADR 0093): lê e grava só no `$businessId` recebido, sem depender da sessão.
 *
 * @see app/Domain/Devolucao/Services/RefacaoDaDevolucao.php
 * @see Modules/Producao/Services/OsDeRetrabalho.php (mesmo papel, na Produção)
 */
final class OsDeGarantiaDaDevolucao
{
    public const RETRABALHO_GARANTIA = 'garantia';
    public const RETRABALHO_COBRAVEL = 'cobravel';

    /** Colunas da migração 2026_12_09_120000 (onda 4). */
    private const COLUNAS = ['garantia_de_id', 'devolucao_ocorrencia_id', 'retrabalho_tipo', 'retrabalho_motivo'];

    /** Chaves das ações de cancelar dos processos da oficina (OficinaAutoFsmSeeder). */
    private const ACOES_CANCELAR = ['cancelar_os', 'cancelar'];

    /** Chaves das etapas de cancelado dos processos da oficina (OficinaAutoFsmSeeder). */
    private const ETAPAS_CANCELADO = ['cancelado', 'cancelada'];

    public function __construct(
        private readonly ServiceOrderPipelineStarter $starter,
        private readonly ServiceOrderItemService $itens,
    ) {}

    /** A oficina está instalada com as colunas da OS de garantia da devolução? */
    public function disponivel(): bool
    {
        if (! Schema::hasTable('service_orders')) {
            return false;
        }
        foreach (self::COLUNAS as $coluna) {
            if (! Schema::hasColumn('service_orders', $coluna)) {
                return false;
            }
        }

        return true;
    }

    /** A OS da oficina que gerou esta venda (mesma empresa), ou null se a venda não veio da oficina. */
    public function daVenda(int $businessId, int $transactionId): ?int
    {
        if ($businessId <= 0 || $transactionId <= 0 || ! Schema::hasTable('service_orders')) {
            return null;
        }

        // SUPERADMIN: chamado pela devolução (tela, job); a empresa vem do pedido, não da sessão.
        // Só o escopo da sessão sai: o de excluídas (SoftDeletes) continua valendo.
        $id = ServiceOrder::withoutGlobalScope('business_id')
            ->where('business_id', $businessId)
            ->where('transaction_id', $transactionId)
            ->orderBy('id')
            ->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * Abre (ou devolve a já aberta) a OS de garantia da oficina de uma ocorrência da devolução.
     *
     * Itens: um item da OS por item a refazer, com `valor_unitario = 0`. Produto com estoque entra
     * como peça (baixa na conclusão da OS, como toda peça); sem estoque, como mão de obra. A
     * variação não tem lugar no item da OS e fica só na observação do item.
     *
     * @param  array{ocorrencia_id:int, ocorrencia_numero:string, origem_id:int, tipo:string, motivo:?string, itens:list<array{product_id:int, variation_id:?int, quantidade:float, descricao:string}>, created_by:int}  $pedido
     */
    public function abrir(int $businessId, array $pedido): int
    {
        if (! in_array($pedido['tipo'] ?? null, [self::RETRABALHO_GARANTIA, self::RETRABALHO_COBRAVEL], true)) {
            throw new RuntimeException('Tipo da refação inválido: garantia ou cobrável.');
        }
        $ocorrenciaId = (int) ($pedido['ocorrencia_id'] ?? 0);
        $numero = (string) ($pedido['ocorrencia_numero'] ?? $ocorrenciaId);
        $origemId = (int) ($pedido['origem_id'] ?? 0);
        if ($businessId <= 0 || $ocorrenciaId <= 0 || $origemId <= 0) {
            throw new RuntimeException('Pedido da OS de garantia incompleto: empresa, ocorrência e OS de origem são obrigatórias.');
        }
        $itens = $pedido['itens'] ?? [];
        if ($itens === []) {
            throw new RuntimeException("A ocorrência {$numero} não tem itens a refazer na oficina.");
        }
        foreach ($itens as $item) {
            if ((float) $item['quantidade'] <= 0) {
                throw new RuntimeException('A quantidade a refazer tem de ser maior que zero.');
            }
        }
        if (! $this->disponivel()) {
            throw new RuntimeException('A OS de garantia da oficina precisa da migração da onda 4 (service_orders.garantia_de_id): rode as migrações da Oficina.');
        }

        return DB::transaction(function () use ($businessId, $pedido, $ocorrenciaId, $numero, $origemId, $itens) {
            // SUPERADMIN: chamado pela devolução (tela, job); a empresa vem do pedido, não da sessão.
            // withTrashed: o índice único conta a OS excluída, então ela também responde aqui.
            $existente = ServiceOrder::withoutGlobalScope('business_id')->withTrashed()
                ->where('business_id', $businessId)
                ->where('devolucao_ocorrencia_id', $ocorrenciaId)
                ->lockForUpdate()
                ->first();
            if ($existente !== null) {
                if ($existente->trashed()) {
                    throw new RuntimeException("A OS de garantia da ocorrência {$numero} ({$this->numero((int) $existente->id)}) foi excluída: restaure-a na Oficina.");
                }

                return (int) $existente->id;
            }

            // SUPERADMIN: mesma razão. A origem TEM de ser desta empresa (Tier 0, ADR 0093).
            $origem = ServiceOrder::withoutGlobalScope('business_id')
                ->where('business_id', $businessId)
                ->lockForUpdate()
                ->find($origemId);
            if ($origem === null) {
                throw new RuntimeException("A OS de origem {$origemId} não foi encontrada nesta empresa: a garantia não pode ser aberta.");
            }

            $produtos = $this->produtosDaEmpresa($businessId, $itens);
            $autor = (int) ($pedido['created_by'] ?? 0);
            $tipo = (string) $pedido['tipo'];
            $motivo = $this->texto($pedido['motivo'] ?? null, 255);
            $origemNumero = $this->numero((int) $origem->id);
            $rotuloTipo = $tipo === self::RETRABALHO_GARANTIA ? 'garantia' : 'cobrável';

            $notas = "Retrabalho da devolução {$numero} (garantia da OS {$origemNumero}) · {$rotuloTipo}";
            if ($motivo !== null) {
                $notas .= " · {$motivo}";
            }

            // SUPERADMIN: business_id explícito, já validado contra a OS de origem.
            $os = ServiceOrder::withoutGlobalScope('business_id')->create([
                'business_id' => $businessId,
                'vehicle_id' => (int) $origem->vehicle_id,
                'contact_id' => $origem->contact_id,
                'order_type' => $origem->order_type ?? 'mecanica',
                'status' => 'aberta',
                'entered_at' => now(),
                'notes' => $notas,
                'garantia_de_id' => (int) $origem->id,
                'devolucao_ocorrencia_id' => $ocorrenciaId,
                'retrabalho_tipo' => $tipo,
                'retrabalho_motivo' => $motivo,
            ]);

            foreach ($itens as $item) {
                $productId = (int) $item['product_id'];
                $observacao = "Devolução {$numero} · {$rotuloTipo}";
                if (! empty($item['variation_id'])) {
                    $observacao .= ' · variação ' . (int) $item['variation_id'];
                }
                $this->itens->addItem($businessId, (int) $os->id, [
                    'tipo' => $produtos[$productId] ? ServiceOrderItem::TIPO_PECA : ServiceOrderItem::TIPO_MAO_OBRA,
                    'descricao' => $this->texto($item['descricao'] ?? null, 255) ?? "Produto {$productId}",
                    'quantidade' => round((float) $item['quantidade'], 3),
                    'valor_unitario' => 0,
                    'valor_total' => 0,
                    'product_id' => $productId,
                    'notes' => $observacao,
                ]);
            }

            // Como a web e o app: a OS vira o documento vivo do veículo no quadro, se ele estiver livre.
            DB::table('vehicles')
                ->where('business_id', $businessId)
                ->where('id', (int) $origem->vehicle_id)
                ->whereNull('current_rental_id')
                ->update(['current_rental_id' => $os->id, 'updated_at' => now()]);

            // Como a web e o app: a OS nasce na etapa inicial do processo do tipo. Falha aqui não
            // desfaz a OS (fica fora do quadro com status aberta, e a web tem o botão manual).
            try {
                $this->starter->start($os, null, $autor > 0 ? $autor : null);
            } catch (\Throwable $e) {
                Log::warning('OsDeGarantiaDaDevolucao@abrir: início do pipeline falhou', [
                    'business_id' => $businessId,
                    'service_order_id' => $os->id,
                    'devolucao_ocorrencia_id' => $ocorrenciaId,
                    'error' => $e->getMessage(),
                ]);
            }

            return (int) $os->id;
        });
    }

    /**
     * Cancela a OS de garantia quando a devolução é cancelada. Só enquanto ela está na etapa
     * inicial com status aberta (nada foi feito); depois disso é recusado, e a devolução não se
     * cancela. OS já cancelada: nada a fazer. Nunca exclui.
     *
     * A mudança de etapa é do sistema (como o ServiceOrderPipelineStarter), não do usuário: quem
     * autorizou foi o cancelamento da devolução, então não passa pelo papel de gerente da ação
     * `cancelar_os`. Vai para a mesma etapa que a ação levaria e fica no histórico da OS.
     */
    public function cancelar(int $businessId, int $id): void
    {
        DB::transaction(function () use ($businessId, $id) {
            // SUPERADMIN: chamado pelo cancelamento da devolução; a empresa vem do pedido.
            $os = ServiceOrder::withoutGlobalScope('business_id')
                ->where('business_id', $businessId)
                ->whereNotNull('devolucao_ocorrencia_id')
                ->lockForUpdate()
                ->find($id);
            if ($os === null) {
                throw new RuntimeException('OS de garantia da devolução não encontrada nesta empresa.');
            }

            $etapa = $this->etapa($businessId, $os);
            if ($os->status === 'cancelada' || ($etapa !== null && in_array($etapa->key, self::ETAPAS_CANCELADO, true))) {
                return;
            }

            $inicial = $os->status === 'aberta'
                && $os->transaction_id === null
                && ($etapa === null ? $os->current_stage_id === null : (bool) $etapa->is_initial);
            if (! $inicial) {
                $situacao = $etapa->name ?? (ServiceOrderController::statuses()[$os->status] ?? (string) $os->status);
                throw new RuntimeException("A OS {$this->numero((int) $os->id)} já começou: está em \"{$situacao}\". Cancele ou conclua a OS na Oficina antes de cancelar a devolução.");
            }

            [$acaoId, $destinoId] = $etapa === null ? [null, null] : $this->destinoCancelar($businessId, $etapa);

            $de = $os->current_stage_id;
            if ($destinoId !== null) {
                FsmAuthorizationFlag::mark($os::class, $os->getKey());
                $os->current_stage_id = $destinoId;
            }
            $os->status = 'cancelada';
            $os->save();

            if ($destinoId !== null) {
                // Histórico append-only (ADR 0143), como o ServiceOrderPipelineStarter.
                SaleStageHistory::withoutGlobalScope(ScopeByBusiness::class)->create([
                    'business_id' => $businessId,
                    'transaction_id' => $os->id, // subject_id polimórfico — id da OS
                    'action_id' => $acaoId,
                    'from_stage_id' => $de,
                    'to_stage_id' => $destinoId,
                    'user_id' => auth()->id(),
                    'payload_snapshot' => [
                        'ator' => 'devolucao_cancelada',
                        'subject_type' => ServiceOrder::class,
                        'service_order_id' => $os->id,
                        'devolucao_ocorrencia_id' => $os->devolucao_ocorrencia_id,
                    ],
                    'executed_at' => now(),
                ]);
            }

            // O veículo deixa de apontar para a OS cancelada (só se ainda aponta para ela).
            DB::table('vehicles')
                ->where('business_id', $businessId)
                ->where('id', (int) $os->vehicle_id)
                ->where('current_rental_id', $os->id)
                ->update(['current_rental_id' => null, 'updated_at' => now()]);
        });
    }

    /**
     * Situação da OS para a gaveta da devolução: número como a oficina mostra (OS-00042), etapa do
     * quadro (ou o status, se a OS está fora do quadro) e o link para abrir a OS.
     *
     * @return array{id:int, numero:string, situacao:string, url:?string}|null
     */
    public function situacao(int $businessId, int $id): ?array
    {
        if (! Schema::hasTable('service_orders')) {
            return null;
        }

        // SUPERADMIN: chamado pela gaveta da devolução; a empresa vem do pedido.
        $os = ServiceOrder::withoutGlobalScope('business_id')->where('business_id', $businessId)->find($id);
        if ($os === null) {
            return null;
        }
        $etapa = $this->etapa($businessId, $os);
        $situacao = $etapa->name ?? (ServiceOrderController::statuses()[$os->status] ?? (string) $os->status);

        return [
            'id' => (int) $os->id,
            'numero' => $this->numero((int) $os->id),
            'situacao' => (string) $situacao,
            'url' => Route::has('oficinaauto.orders.show') ? route('oficinaauto.orders.show', ['order' => $os->id], false) : null,
        ];
    }

    /** Número da OS como a oficina mostra (ServiceOrderController::show, impressão, WhatsApp). */
    private function numero(int $id): string
    {
        return 'OS-' . str_pad((string) $id, 5, '0', STR_PAD_LEFT);
    }

    /**
     * Etapa atual da OS (id, key, name, is_initial, process_id), só se o processo é desta
     * empresa (Tier 0).
     */
    private function etapa(int $businessId, ServiceOrder $os): ?\stdClass
    {
        if ($os->current_stage_id === null) {
            return null;
        }

        return DB::table('sale_process_stages as s')
            ->join('sale_processes as p', fn ($j) => $j->on('p.id', '=', 's.process_id')->where('p.business_id', $businessId))
            ->where('s.id', (int) $os->current_stage_id)
            ->first(['s.id', 's.key', 's.name', 's.is_initial', 's.process_id']);
    }

    /**
     * Para onde a OS vai ao cancelar: o destino da ação de cancelar da etapa atual; sem ela, a
     * etapa de cancelado do mesmo processo.
     *
     * @return array{0:?int, 1:?int} [action_id, stage_id destino]
     */
    private function destinoCancelar(int $businessId, \stdClass $etapa): array
    {
        $acao = DB::table('sale_stage_actions')
            ->where('stage_id', (int) $etapa->id)
            ->whereIn('key', self::ACOES_CANCELAR)
            ->whereNotNull('target_stage_id')
            ->first(['id', 'target_stage_id']);
        if ($acao !== null) {
            return [(int) $acao->id, (int) $acao->target_stage_id];
        }

        $destino = DB::table('sale_process_stages as s')
            ->join('sale_processes as p', fn ($j) => $j->on('p.id', '=', 's.process_id')->where('p.business_id', $businessId))
            ->where('s.process_id', (int) $etapa->process_id)
            ->whereIn('s.key', self::ETAPAS_CANCELADO)
            ->value('s.id');

        return [null, $destino === null ? null : (int) $destino];
    }

    /**
     * Produtos dos itens, todos desta empresa (Tier 0): product_id → controla estoque?
     *
     * @param  list<array{product_id:int}>  $itens
     * @return array<int, bool>
     */
    private function produtosDaEmpresa(int $businessId, array $itens): array
    {
        $ids = array_values(array_unique(array_map(fn ($i) => (int) $i['product_id'], $itens)));
        $produtos = DB::table('products')
            ->where('business_id', $businessId)
            ->whereIn('id', $ids)
            ->pluck('enable_stock', 'id')
            ->map(fn ($v) => (int) $v === 1)
            ->all();
        foreach ($ids as $id) {
            if (! array_key_exists($id, $produtos)) {
                throw new RuntimeException("O produto {$id} da refação não é desta empresa.");
            }
        }

        return $produtos;
    }

    private function texto(?string $valor, int $max): ?string
    {
        $valor = trim((string) $valor);

        return $valor === '' ? null : mb_substr($valor, 0, $max);
    }
}
