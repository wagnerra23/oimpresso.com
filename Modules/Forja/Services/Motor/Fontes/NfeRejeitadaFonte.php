<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Fontes;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Candidata;
use Modules\Forja\Services\Motor\ContextoDoCiclo;

/**
 * Fiscal · corrigir nota rejeitada e ainda não corrigida (últimas 72 h).
 *
 * Fontes (as mesmas que o `NfeStatusTool` da Jana lê pelo `BriefDiarioService::nfeStatus`):
 *  - `nfe_emissoes` (NF-e 55 / NFC-e 65): status `rejeitada` ou `erro_envio` — nota que não saiu.
 *    Uma emissão por venda (unique business_id + transaction_id): corrigir é a mesma linha virar
 *    `autorizada`, ou outra emissão autorizada da mesma venda (substituída).
 *  - `nfse_emissoes` (NFS-e): as duas migrations divergem — `rejected` (NfeBrasil, nacional) ou
 *    `erro` (NFSe, municipal); o valor fica em `value_servico` ou `valor_servicos`.
 * Chave `nfe:<id>` para NF-e/NFC-e e `nfse:<id>` para NFS-e (tabelas distintas, ids colidem).
 *
 * "Últimas 72 h" conta do início do dia do ciclo menos 3 dias, pela última atualização da
 * emissão (a rejeição grava ali) — determinístico para o mesmo dia.
 * Risco fiscal e prazo curto sempre. R$ em jogo = valor da nota.
 * Rendeu (janela 3 dias) = a nota foi autorizada ou substituída por uma autorizada.
 */
final class NfeRejeitadaFonte implements FonteDeTarefas
{
    public const ACAO = 'corrigir_nfe_rejeitada';

    private const NFE_REJEITADA = ['rejeitada', 'erro_envio'];

    private const NFSE_REJEITADA = ['rejected', 'erro'];

    private const NFSE_AUTORIZADA = ['authorized', 'emitida'];

    public function objetivo(): string
    {
        return 'fiscal';
    }

    public function acaoTipo(): string
    {
        return self::ACAO;
    }

    public function janelaDias(): int
    {
        return (int) config('projectmgmt.motor.janela_corrigir_nfe_rejeitada', 3);
    }

    public function candidatas(ContextoDoCiclo $ctx): array
    {
        $desde = $ctx->hoje->startOfDay()->subDays(3);
        $notas = array_merge($this->nfe($ctx->businessId, $desde), $this->nfse($ctx->businessId, $desde));
        $ctx->registrarSinal('fiscal', 'notas_rejeitadas_72h', 'empresa', (float) count($notas), ['valor' => round(array_sum(array_column($notas, 'valor')), 2)]);

        $saida = [];
        foreach ($notas as $n) {
            $horas = (int) floor(max(0, $ctx->hoje->endOfDay()->getTimestamp() - CarbonImmutable::parse($n['quando'])->getTimestamp()) / 3600);
            $codigo = $n['cstat'] !== null ? ' (cStat '.$n['cstat'].')' : '';
            $saida[] = new Candidata(
                objetivo: 'fiscal',
                acaoTipo: self::ACAO,
                acaoChave: self::ACAO.':'.$n['tipo'],
                chave: $n['chave'],
                titulo: sprintf('Corrigir %s nº %s rejeitada: R$ %s%s', $n['rotulo'], $n['numero'], number_format($n['valor'], 2, ',', '.'), $codigo),
                rsEmJogo: $n['valor'],
                // Nota parada há mais de um dia pesa mais: 2,0 até 24 h, 2,5 depois.
                urgencia: $horas > 24 ? 2.5 : 2.0,
                minutosDono: (int) $ctx->cfg('minutos_corrigir_nfe_rejeitada', 10),
                risco: (float) $ctx->cfg('risco_corrigir_nfe_rejeitada', 0.05),
                prazoCurto: true,
                riscoFiscal: true,
                explicacao: [
                    'tabela'         => $n['tabela'],
                    'emissao_id'     => $n['id'],
                    'tipo'           => $n['tipo'],
                    'numero'         => $n['numero'],
                    'status'         => $n['status'],
                    'cstat'          => $n['cstat'],
                    'motivo'         => $n['motivo'],
                    'valor'          => $n['valor'],
                    'transaction_id' => $n['transaction_id'],
                    'rejeitada_em'   => $n['quando'],
                ],
            );
        }

        return $saida;
    }

    public function medir(int $businessId, Tarefa $tarefa, CarbonImmutable $hoje): ?array
    {
        $s = $this->situacao(
            $businessId,
            (string) ($tarefa->explicacao['tabela'] ?? ''),
            (int) ($tarefa->explicacao['emissao_id'] ?? 0),
            isset($tarefa->explicacao['transaction_id']) ? (int) $tarefa->explicacao['transaction_id'] : 0,
        );
        if ($s === null) {
            return null;
        }

        return [
            'sucesso'       => $s['corrigida'],
            'rs_recuperado' => $s['corrigida'] ? round((float) $tarefa->rs_em_jogo, 2) : 0.0,
            'dados'         => ['status_hoje' => $s['status'], 'substituida_por' => $s['substituida_por']],
        ];
    }

    /**
     * A nota como está agora: o status da emissão e, se ela não foi autorizada, outra emissão
     * autorizada da mesma venda (substituída). Usada pelo `medir` e pela ação do cartão (aviso ao
     * contador), que não prepara nada para nota já corrigida. Null = sem como saber (tabela ausente,
     * emissão de outra empresa ou apagada de vez e sem substituta).
     *
     * @return array{status: ?string, substituida_por: ?int, corrigida: bool}|null
     */
    public function situacao(int $businessId, string $tabela, int $id, int $venda = 0): ?array
    {
        if ($businessId <= 0 || $id <= 0 || ! in_array($tabela, ['nfe_emissoes', 'nfse_emissoes'], true) || ! Schema::hasTable($tabela)) {
            return null;
        }
        $autorizadas = $tabela === 'nfe_emissoes' ? ['autorizada'] : self::NFSE_AUTORIZADA;

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito (CLI, sem sessão)
        $atual = DB::table($tabela)->where('business_id', $businessId)->where('id', $id)->first(['status']);
        $autorizada = $atual !== null && in_array($atual->status, $autorizadas, true);
        $substituta = null;
        if (! $autorizada && $venda > 0 && Schema::hasColumn($tabela, 'transaction_id')) {
            $substituta = DB::table($tabela)
                ->where('business_id', $businessId)
                ->where('transaction_id', $venda)
                ->where('id', '!=', $id)
                ->whereIn('status', $autorizadas)
                ->orderBy('id')
                ->value('id');
        }
        if ($atual === null && $substituta === null) {
            return null;
        }

        return [
            'status'          => $atual !== null ? (string) $atual->status : null,
            'substituida_por' => $substituta !== null ? (int) $substituta : null,
            'corrigida'       => $autorizada || $substituta !== null,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function nfe(int $businessId, CarbonImmutable $desde): array
    {
        if ($businessId <= 0 || ! Schema::hasTable('nfe_emissoes')) {
            return [];
        }
        $colData = Schema::hasColumn('nfe_emissoes', 'updated_at') ? 'updated_at' : 'created_at';
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $q = DB::table('nfe_emissoes')
            ->where('business_id', $businessId)
            ->whereIn('status', self::NFE_REJEITADA)
            ->where($colData, '>=', $desde->toDateTimeString());
        if (Schema::hasColumn('nfe_emissoes', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }
        if (Schema::hasColumn('nfe_emissoes', 'metadata')) {
            $q->whereNull('metadata->teste'); // nota do roteiro de teste não vira chamado
        }
        $linhas = $q->orderBy('id')->get(['id', 'transaction_id', 'modelo', 'serie', 'numero', 'status', 'cstat', 'motivo', 'valor_total', $colData.' as quando']);

        $saida = [];
        foreach ($linhas as $l) {
            $modelo = (string) $l->modelo;
            $saida[] = [
                'tabela' => 'nfe_emissoes', 'id' => (int) $l->id, 'chave' => 'nfe:'.(int) $l->id,
                'tipo' => $modelo === '65' ? 'nfce' : 'nfe', 'rotulo' => $modelo === '65' ? 'NFC-e' : 'NF-e',
                'numero' => $l->serie !== null ? $l->serie.'-'.$l->numero : (string) $l->numero,
                'status' => (string) $l->status, 'cstat' => $l->cstat !== null ? (string) $l->cstat : null,
                'motivo' => $l->motivo !== null ? mb_substr((string) $l->motivo, 0, 255) : null,
                'valor' => round((float) $l->valor_total, 2),
                'transaction_id' => $l->transaction_id !== null ? (int) $l->transaction_id : null,
                'quando' => (string) $l->quando,
            ];
        }

        return $saida;
    }

    /** @return list<array<string, mixed>> */
    private function nfse(int $businessId, CarbonImmutable $desde): array
    {
        if ($businessId <= 0 || ! Schema::hasTable('nfse_emissoes')) {
            return [];
        }
        $colValor = $this->primeira(['value_servico', 'valor_servicos']);
        $colMotivo = $this->primeira(['error_msg', 'erro_mensagem']);
        $colNumero = $this->primeira(['numero_rps', 'rps_numero', 'numero']);
        $temVenda = Schema::hasColumn('nfse_emissoes', 'transaction_id');
        $colData = Schema::hasColumn('nfse_emissoes', 'updated_at') ? 'updated_at' : 'created_at';

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $q = DB::table('nfse_emissoes')
            ->where('business_id', $businessId)
            ->whereIn('status', self::NFSE_REJEITADA)
            ->where($colData, '>=', $desde->toDateTimeString());
        if (Schema::hasColumn('nfse_emissoes', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }
        $colunas = ['id', 'status', $colData.' as quando'];
        foreach ([$colValor => 'valor', $colMotivo => 'motivo', $colNumero => 'numero'] as $col => $alias) {
            if ($col !== '') {
                $colunas[] = $col.' as '.$alias;
            }
        }
        if ($temVenda) {
            $colunas[] = 'transaction_id';
        }
        $linhas = $q->orderBy('id')->get($colunas);

        $saida = [];
        foreach ($linhas as $l) {
            $saida[] = [
                'tabela' => 'nfse_emissoes', 'id' => (int) $l->id, 'chave' => 'nfse:'.(int) $l->id,
                'tipo' => 'nfse', 'rotulo' => 'NFS-e',
                'numero' => isset($l->numero) ? (string) $l->numero : 'RPS '.(int) $l->id,
                'status' => (string) $l->status, 'cstat' => null,
                'motivo' => isset($l->motivo) ? mb_substr((string) $l->motivo, 0, 255) : null,
                'valor' => round((float) ($l->valor ?? 0), 2),
                'transaction_id' => $temVenda && $l->transaction_id !== null ? (int) $l->transaction_id : null,
                'quando' => (string) $l->quando,
            ];
        }

        return $saida;
    }

    /** Primeira coluna existente em `nfse_emissoes` ('' se nenhuma). */
    private function primeira(array $colunas): string
    {
        foreach ($colunas as $c) {
            if (Schema::hasColumn('nfse_emissoes', $c)) {
                return $c;
            }
        }

        return '';
    }
}
