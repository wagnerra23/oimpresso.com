<?php

declare(strict_types=1);

namespace Modules\Repair\Services;

use App\Scopes\ScopeByBusiness;
use App\Utils\Util;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Modules\Repair\Entities\JobSheet;
use RuntimeException;

/**
 * OS de GARANTIA aberta pela devolução de venda (Devolução V3.2, onda 4).
 *
 * Quando a venda devolvida nasceu de uma OS da oficina (`transactions.repair_job_sheet_id`), o item
 * "Refazer" não vai para a Produção: vira uma OS NOVA do Repair, ligada à OS original.
 *
 * O quê: uma `repair_job_sheets` da mesma empresa, local, cliente, tipo de serviço, marca, aparelho
 * e modelo da OS original (`garantia_de_id`), no status inicial da oficina, com o número gerado como
 * no cadastro de OS (`JobSheetController::store`). A OS leva a ocorrência
 * (`devolucao_ocorrencia_id`), o tipo (garantia ou cobrável) e o motivo da refação; os defeitos dizem
 * de onde ela veio e quais itens refazer.
 *
 * Estoque e financeiro: nada agora. As peças entram na OS pela oficina, como sempre; a venda da OS
 * (quando ela fica pronta) segue o caminho de sempre (`JobSheetObserver`).
 *
 * Idempotente: uma OS por ocorrência (`repair_js_biz_dev_ocorr_uq`). Tier 0 (ADR 0093): lê e grava
 * só no `$businessId` recebido, sem depender da sessão.
 */
final class OsDeGarantiaDaDevolucao
{
    public const TIPO_GARANTIA = 'garantia';

    public const TIPO_COBRAVEL = 'cobravel';

    public function __construct(private readonly Util $util)
    {
    }

    /** O Repair está instalado com as colunas da OS de garantia (migração da onda 4)? */
    public function disponivel(): bool
    {
        if (! Schema::hasTable('repair_job_sheets')) {
            return false;
        }
        foreach (['garantia_de_id', 'devolucao_ocorrencia_id', 'retrabalho_tipo', 'retrabalho_motivo'] as $coluna) {
            if (! Schema::hasColumn('repair_job_sheets', $coluna)) {
                return false;
            }
        }

        return true;
    }

    /** A OS de onde a venda saiu (mesma empresa), ou null se a venda não veio da oficina. */
    public function daVenda(int $businessId, int $transactionId): ?int
    {
        if (! Schema::hasColumn('transactions', 'repair_job_sheet_id')) {
            return null;
        }
        $osId = DB::table('transactions')
            ->where('business_id', $businessId)
            ->where('id', $transactionId)
            ->value('repair_job_sheet_id');
        if ($osId === null) {
            return null;
        }

        // A OS também tem de ser da empresa (Tier 0): um vínculo torto não abre garantia em OS alheia.
        $daEmpresa = DB::table('repair_job_sheets')
            ->where('business_id', $businessId)
            ->where('id', (int) $osId)
            ->exists();

        return $daEmpresa ? (int) $osId : null;
    }

    /**
     * Abre (ou devolve a já aberta) a OS de garantia da ocorrência.
     *
     * @param  array{ocorrencia_id:int, ocorrencia_numero:string, origem_id:int, tipo:string, motivo:?string, itens:list<array{product_id:int, variation_id:?int, quantidade:float, descricao:string}>, created_by:int}  $pedido
     */
    public function abrir(int $businessId, array $pedido): int
    {
        if (! $this->disponivel()) {
            throw new RuntimeException('A OS de garantia precisa da migração do Repair da onda 4: rode as migrações antes.');
        }
        if (! in_array($pedido['tipo'], [self::TIPO_GARANTIA, self::TIPO_COBRAVEL], true)) {
            throw new RuntimeException('Tipo da refação inválido: garantia ou cobrável.');
        }
        if ($pedido['itens'] === []) {
            throw new RuntimeException('Informe ao menos um item a refazer.');
        }
        foreach ($pedido['itens'] as $item) {
            if ((float) $item['quantidade'] <= 0) {
                throw new RuntimeException('A quantidade a refazer tem de ser maior que zero.');
            }
        }

        return DB::transaction(function () use ($businessId, $pedido) {
            // SUPERADMIN: chamado pela devolução (tela, job); a empresa vem do pedido, não da sessão.
            $existente = JobSheet::withoutGlobalScope(ScopeByBusiness::class)
                ->where('business_id', $businessId)
                ->where('devolucao_ocorrencia_id', $pedido['ocorrencia_id'])
                ->lockForUpdate()
                ->value('id');
            if ($existente !== null) {
                return (int) $existente;
            }

            // SUPERADMIN: mesma razão; a OS original tem de ser desta empresa (Tier 0).
            $origem = JobSheet::withoutGlobalScope(ScopeByBusiness::class)
                ->where('business_id', $businessId)
                ->find($pedido['origem_id']);
            if ($origem === null) {
                throw new RuntimeException("A OS de origem {$pedido['origem_id']} não é desta empresa: a OS de garantia não pode ser aberta.");
            }

            $statusId = $this->statusInicial($businessId);
            if ($statusId === null) {
                throw new RuntimeException('A oficina desta empresa não tem status de OS cadastrado: cadastre os status do reparo antes de abrir a OS de garantia.');
            }

            $autor = (int) $pedido['created_by'];

            // SUPERADMIN: mesma razão da leitura acima.
            $os = JobSheet::withoutGlobalScope(ScopeByBusiness::class)->create([
                'business_id' => $businessId,
                'location_id' => $origem->location_id,
                'contact_id' => $origem->contact_id,
                'job_sheet_no' => $this->proximoNumero($businessId),
                'service_type' => $origem->service_type,
                'pick_up_on_site_addr' => $origem->pick_up_on_site_addr,
                'brand_id' => $origem->brand_id,
                'device_id' => $origem->device_id,
                'device_model_id' => $origem->device_model_id,
                'serial_no' => (string) ($origem->serial_no ?? ''),
                'status_id' => $statusId,
                'defects' => $this->defeitos($pedido, (string) $origem->job_sheet_no),
                'created_by' => $autor > 0 ? $autor : (int) $origem->created_by,
                'garantia_de_id' => (int) $origem->id,
                'devolucao_ocorrencia_id' => $pedido['ocorrencia_id'],
                'retrabalho_tipo' => $pedido['tipo'],
                'retrabalho_motivo' => $pedido['motivo'],
            ]);

            return (int) $os->id;
        });
    }

    /**
     * Cancela a OS de garantia quando a devolução é cancelada. Só enquanto ninguém mexeu nela: ainda
     * no status inicial, fora do fluxo FSM, sem peças e sem venda ligada. Depois disso é recusado, e a
     * devolução não se cancela. OS já cancelada: nada a fazer.
     *
     * Como cancela: o status legado da oficina não tem "cancelado" fixo (cada empresa cadastra os
     * seus), então a OS vai para o status da empresa cujo nome tem "cancel" e que não conclui a OS
     * (concluir dispara a venda da OS no `JobSheetObserver`). Se a empresa não tem esse status, o
     * cancelamento é RECUSADO: nada é excluído, e a devolução só se cancela depois que a empresa cadastra
     * um status de cancelamento (decisão do Luiz, PR #12169, 2026-12-09).
     */
    public function cancelar(int $businessId, int $id): void
    {
        DB::transaction(function () use ($businessId, $id) {
            // SUPERADMIN: chamado pelo cancelamento da devolução; a empresa vem do pedido.
            $os = JobSheet::withoutGlobalScope(ScopeByBusiness::class)
                ->where('business_id', $businessId)
                ->lockForUpdate()
                ->find($id);
            if ($os === null) {
                throw new RuntimeException("OS de garantia {$id} não encontrada nesta empresa.");
            }
            $numero = (string) $os->job_sheet_no;
            if ($os->getAttribute('devolucao_ocorrencia_id') === null) {
                throw new RuntimeException("A OS {$numero} não foi aberta por uma devolução: cancele-a pela oficina.");
            }

            $cancelado = $this->statusCancelado($businessId);
            if ($cancelado !== null && (int) $os->status_id === $cancelado) {
                return;
            }
            if (($os->current_stage_id ?? null) !== null) {
                throw new RuntimeException("A OS {$numero} já entrou no fluxo da oficina: cancele ou conclua a OS na oficina antes de cancelar a devolução.");
            }
            if ((int) $os->status_id !== $this->statusInicial($businessId)) {
                $nome = DB::table('repair_statuses')->where('business_id', $businessId)->where('id', $os->status_id)->value('name');
                throw new RuntimeException("A OS {$numero} já saiu do status inicial (está em \"".($nome ?? '—')."\"): cancele ou conclua a OS na oficina antes de cancelar a devolução.");
            }
            if (! empty($os->parts)) {
                throw new RuntimeException("A OS {$numero} já tem peças lançadas: cancele ou conclua a OS na oficina antes de cancelar a devolução.");
            }
            $temVenda = DB::table('transactions')
                ->where('business_id', $businessId)
                ->where('repair_job_sheet_id', $os->id)
                ->exists();
            if ($temVenda) {
                throw new RuntimeException("A OS {$numero} já tem venda ligada: cancele a venda e a OS na oficina antes de cancelar a devolução.");
            }

            if ($cancelado === null) {
                // Decisão do Luiz (PR #12169): sem status de cancelamento, recusa; nunca exclui a OS.
                throw new RuntimeException("A OS {$numero} não pode ser cancelada: a assistência técnica desta empresa não tem um status de cancelamento. Cadastre um status \"Cancelado\" (que não conclua a OS) em Assistência técnica → Configurações e cancele a devolução de novo.");
            }

            $os->status_id = $cancelado;
            $os->save();
        });
    }

    /**
     * Situação da OS de garantia (para a gaveta da devolução). Null se não existe nesta empresa.
     *
     * @return array{id:int, numero:string, situacao:string, url:?string}|null
     */
    public function situacao(int $businessId, int $id): ?array
    {
        $os = DB::table('repair_job_sheets as js')
            ->leftJoin('repair_statuses as rs', fn ($j) => $j->on('rs.id', '=', 'js.status_id')->where('rs.business_id', $businessId))
            ->where('js.business_id', $businessId)
            ->where('js.id', $id)
            ->first(['js.id', 'js.job_sheet_no', 'rs.name']);
        if ($os === null) {
            return null;
        }

        return [
            'id' => (int) $os->id,
            'numero' => (string) $os->job_sheet_no,
            'situacao' => (string) ($os->name ?? '—'),
            'url' => Route::has('job-sheet.show') ? route('job-sheet.show', [(int) $os->id]) : null,
        ];
    }

    /**
     * Status inicial da OS na empresa: o "status padrão" das configurações do reparo
     * (`repair_settings.default_status`, o mesmo que o cadastro de OS pré-seleciona); sem ele, o
     * primeiro status aberto pela ordem da oficina. Nunca um status que conclui ou cancela a OS.
     */
    private function statusInicial(int $businessId): ?int
    {
        $abertos = fn () => DB::table('repair_statuses')
            ->where('business_id', $businessId)
            ->where(fn ($q) => $q->where('is_completed_status', 0)->orWhereNull('is_completed_status'));

        $config = DB::table('business')->where('id', $businessId)->value('repair_settings');
        $config = empty($config) ? [] : (json_decode((string) $config, true) ?: []);
        $padrao = (int) ($config['default_status'] ?? 0);
        if ($padrao > 0) {
            $id = $abertos()->where('id', $padrao)->value('id');
            if ($id !== null) {
                return (int) $id;
            }
        }

        $id = $abertos()
            ->whereRaw("LOWER(name) NOT LIKE '%cancel%'")
            ->orderByRaw('sort_order IS NULL')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->value('id');

        return $id === null ? null : (int) $id;
    }

    /** Status de cancelamento da empresa (nome com "cancel", que não conclui a OS), se houver. */
    private function statusCancelado(int $businessId): ?int
    {
        $id = DB::table('repair_statuses')
            ->where('business_id', $businessId)
            ->where(fn ($q) => $q->where('is_completed_status', 0)->orWhereNull('is_completed_status'))
            ->whereRaw("LOWER(name) LIKE '%cancel%'")
            ->orderByRaw('sort_order IS NULL')
            ->orderBy('sort_order')
            ->orderBy('id')
            ->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * Número da OS como no cadastro (`JobSheetController::store`): contador `job_sheet` da empresa e
     * prefixo das configurações do reparo (`job_sheet_prefix`), senão o da empresa.
     */
    private function proximoNumero(int $businessId): string
    {
        $contador = $this->util->setAndGetReferenceCount('job_sheet', $businessId);
        $config = DB::table('business')->where('id', $businessId)->value('repair_settings');
        $config = empty($config) ? [] : (json_decode((string) $config, true) ?: []);
        $prefixo = (string) ($config['job_sheet_prefix'] ?? '');

        // A empresa vai explícita: sem ela o prefixo sairia da sessão (Tier 0).
        return (string) $this->util->generateReferenceNumber('job_sheet', $contador, $businessId, $prefixo);
    }

    /** @param  array{ocorrencia_numero:string, tipo:string, motivo:?string, itens:list<array{quantidade:float, descricao:string}>}  $pedido */
    private function defeitos(array $pedido, string $numeroOriginal): string
    {
        $linhas = ["Retrabalho da devolução {$pedido['ocorrencia_numero']} (garantia da OS {$numeroOriginal})"];
        $linhas[] = 'Tipo: '.($pedido['tipo'] === self::TIPO_GARANTIA ? 'garantia (sem cobrança)' : 'cobrável');
        if (! empty($pedido['motivo'])) {
            $linhas[] = 'Motivo: '.$pedido['motivo'];
        }
        $linhas[] = 'Itens:';
        foreach ($pedido['itens'] as $item) {
            $linhas[] = '- '.$this->quantidade((float) $item['quantidade']).' x '.$item['descricao'];
        }

        return implode("\n", $linhas);
    }

    /** 2 → "2"; 1.5 → "1,5". */
    private function quantidade(float $quantidade): string
    {
        $texto = number_format($quantidade, 4, ',', '.');

        return rtrim(rtrim($texto, '0'), ',');
    }
}
