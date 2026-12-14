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
 * Margem · revisar orçamento aberto com margem abaixo da mínima.
 *
 * Fonte: os orçamentos da Comunicação Visual (`comvis_orcamentos` + `comvis_orcamento_itens`),
 * com o custo CONGELADO no item quando o orçamento foi gravado (`custo_previsto` do material +
 * `custo_maquina_previsto`, US-COMVIS-019). É a mesma conta de `MargemDoOrcamento`:
 *   receita = subtotal − desconto (extras, instalação e entrega ficam fora — são repasse)
 *   custo   = Σ (custo_previsto + custo_maquina_previsto) dos itens
 *   margem  = (receita − custo) ÷ receita
 * Orçamento com item sem custo fica de fora: sem o custo a margem engana.
 *
 * Aberto = status `rascunho` ou `enviado`, emitido nos últimos `dias_revisar_margem_orcamento`
 * (padrão 60). Mínima = `margem_minima` (padrão 20%). R$ em jogo = quanto falta no preço para
 * chegar à mínima: custo ÷ (1 − mínima) − receita.
 *
 * Assunto `orcamento:<id>` — o mesmo de `lembrar_orcamento`, para a regra de conflito derrubar o
 * lembrete de um orçamento que precisa de preço novo antes.
 *
 * Rendeu = no fim da janela (14 dias) o orçamento foi repreçado para a mínima ou cancelado
 * (recusado, expirado ou apagado com soft delete). Aprovado abaixo da mínima = não rendeu.
 */
final class MargemOrcamentoFonte implements FonteDeTarefas
{
    public const ACAO = 'revisar_margem_orcamento';

    public function objetivo(): string
    {
        return 'margem';
    }

    public function acaoTipo(): string
    {
        return self::ACAO;
    }

    public function janelaDias(): int
    {
        return (int) config('projectmgmt.motor.janela_revisar_margem_orcamento', 14);
    }

    public function candidatas(ContextoDoCiclo $ctx): array
    {
        if (! $this->temTabelas()) {
            return [];
        }
        $minima = self::minima((float) $ctx->cfg('margem_minima', 0.20));
        $desde = $ctx->hoje->subDays((int) $ctx->cfg('dias_revisar_margem_orcamento', 60))->toDateString();

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito (CLI, sem sessão)
        $q = DB::table('comvis_orcamentos')
            ->where('business_id', $ctx->businessId)
            ->whereIn('status', ['rascunho', 'enviado'])
            ->whereDate('data_emissao', '>=', $desde);
        if (Schema::hasColumn('comvis_orcamentos', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }
        $orcamentos = $q->orderBy('id')->get(['id', 'numero', 'contato_id', 'status', 'subtotal', 'desconto']);
        if ($orcamentos->isEmpty()) {
            return [];
        }

        $custos = $this->custos($ctx->businessId, $orcamentos->pluck('id')->map(fn ($id) => (int) $id)->all());
        $nomes = $this->nomes($ctx->businessId, $orcamentos->pluck('contato_id')->filter()->unique()->values()->all());

        $saida = [];
        foreach ($orcamentos as $o) {
            $id = (int) $o->id;
            $conta = self::conta((float) $o->subtotal, (float) $o->desconto, $custos[$id] ?? null, $minima);
            if ($conta === null) {
                $ctx->anotar('orcamento_sem_custo');

                continue;
            }
            if ($conta['margem'] >= $minima) {
                continue;
            }
            $contatoId = $o->contato_id !== null ? (int) $o->contato_id : null;
            $cliente = $contatoId !== null && isset($nomes[$contatoId]) ? $nomes[$contatoId] : 'cliente avulso';
            $gap = $minima - $conta['margem'];

            $c = new Candidata(
                objetivo: 'margem',
                acaoTipo: self::ACAO,
                acaoChave: self::ACAO.':'.($conta['margem'] < 0 ? 'prejuizo' : 'abaixo'),
                chave: 'orcamento:'.$id,
                titulo: sprintf(
                    'Revisar margem do orçamento %s (%s): %s%% de margem, faltam R$ %s para %s%%',
                    (string) $o->numero,
                    $cliente,
                    number_format($conta['margem'] * 100, 1, ',', '.'),
                    number_format($conta['falta'], 2, ',', '.'),
                    number_format($minima * 100, 0, ',', '.'),
                ),
                rsEmJogo: $conta['falta'],
                // Quanto mais longe da mínima, mais urgente; enviado ao cliente pode ser aprovado a qualquer hora.
                urgencia: round(min(3.0, max(1.0, 1.0 + 5 * $gap + ($o->status === 'enviado' ? 0.3 : 0.0))), 2),
                minutosDono: (int) $ctx->cfg('minutos_revisar_margem_orcamento', 5),
                risco: (float) $ctx->cfg('risco_revisar_margem_orcamento', 0.15),
                explicacao: [
                    'orcamento_id' => $id,
                    'numero'       => (string) $o->numero,
                    'status'       => (string) $o->status,
                    'cliente'      => $cliente,
                    'cliente_id'   => $contatoId,
                    'receita'      => $conta['receita'],
                    'custo'        => $conta['custo'],
                    'margem'       => round($conta['margem'], 4),
                    'margem_minima' => $minima,
                    'preco_minimo' => $conta['preco_minimo'],
                    'falta'        => $conta['falta'],
                    'itens'        => $custos[$id]['itens'] ?? 0,
                    'regra'        => 'margem = (subtotal − desconto − Σ custo previsto) ÷ (subtotal − desconto); falta = custo ÷ (1 − mínima) − receita',
                ],
            );
            $c->assunto = 'orcamento:'.$id;
            $saida[] = $c;
        }

        return $saida;
    }

    public function medir(int $businessId, Tarefa $tarefa, CarbonImmutable $hoje): ?array
    {
        $id = (int) ($tarefa->explicacao['orcamento_id'] ?? 0);
        $minima = self::minima((float) ($tarefa->explicacao['margem_minima'] ?? config('projectmgmt.motor.margem_minima', 0.20)));
        $receitaAntes = (float) ($tarefa->explicacao['receita'] ?? 0);
        $falta = (float) ($tarefa->explicacao['falta'] ?? $tarefa->rs_em_jogo);

        $o = $this->situacao($businessId, $id, $minima);
        if ($o === null) {
            return null; // não está nesta empresa (ou foi apagado de vez): sem como medir
        }
        if ($o['cancelado']) {
            return [
                'sucesso'       => true,
                'rs_recuperado' => 0.0,
                'dados'         => ['desfecho' => 'cancelado', 'status' => $o['status']],
            ];
        }

        $conta = $o['conta'];
        if ($conta === null) {
            return null;
        }
        $repreco = $conta['margem'] >= $minima;

        return [
            'sucesso'       => $repreco,
            'rs_recuperado' => $repreco ? round(max(0.0, min($falta, $conta['receita'] - $receitaAntes)), 2) : 0.0,
            'dados'         => ['desfecho' => $repreco ? 'repreçado' : 'abaixo da mínima', 'status' => $o['status'], 'margem_hoje' => round($conta['margem'], 4), 'receita_hoje' => $conta['receita']],
        ];
    }

    /**
     * O orçamento como está agora, com a conta da margem: usada pelo `medir` e pela ação do cartão
     * (a proposta de preço novo, que não grava nada no orçamento). `cancelado` = recusado, expirado
     * ou apagado com soft delete; `conta` null = item sem custo ou receita zerada. Null = o orçamento
     * não está nesta empresa (ou foi apagado de vez).
     *
     * @return array{numero: string, status: string, cancelado: bool, aberto: bool, subtotal: float, desconto: float, conta: array{receita: float, custo: float, margem: float, preco_minimo: float, falta: float}|null}|null
     */
    public function situacao(int $businessId, int $orcamentoId, float $minima): ?array
    {
        if ($businessId <= 0 || $orcamentoId <= 0 || ! $this->temTabelas()) {
            return null;
        }
        $minima = self::minima($minima);

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $o = DB::table('comvis_orcamentos')->where('business_id', $businessId)->where('id', $orcamentoId)->first();
        if ($o === null) {
            return null;
        }
        $apagado = isset($o->deleted_at);
        $status = $apagado ? 'apagado' : (string) $o->status;

        return [
            'numero'    => (string) $o->numero,
            'status'    => $status,
            'cancelado' => $apagado || in_array($status, ['recusado', 'expirado'], true),
            'aberto'    => ! $apagado && in_array($status, ['rascunho', 'enviado'], true),
            'subtotal'  => round((float) $o->subtotal, 2),
            'desconto'  => round((float) $o->desconto, 2),
            'conta'     => self::conta((float) $o->subtotal, (float) $o->desconto, $this->custos($businessId, [$orcamentoId])[$orcamentoId] ?? null, $minima),
        ];
    }

    /**
     * Conta pura da margem. Null = sem como medir (item sem custo ou receita zerada).
     *
     * @param  array{custo: float, itens: int, sem_custo: int}|null  $custo
     * @return array{receita: float, custo: float, margem: float, preco_minimo: float, falta: float}|null
     */
    public static function conta(float $subtotal, float $desconto, ?array $custo, float $minima): ?array
    {
        if ($custo === null || $custo['itens'] === 0 || $custo['sem_custo'] > 0) {
            return null;
        }
        $receita = round($subtotal - $desconto, 2);
        if ($receita <= 0) {
            return null;
        }
        $margem = ($receita - $custo['custo']) / $receita;
        $precoMinimo = round($custo['custo'] / (1 - $minima), 2);

        return [
            'receita'      => $receita,
            'custo'        => round($custo['custo'], 2),
            'margem'       => $margem,
            'preco_minimo' => $precoMinimo,
            'falta'        => round(max(0.0, $precoMinimo - $receita), 2),
        ];
    }

    /** @return array<int, array{custo: float, itens: int, sem_custo: int}> */
    private function custos(int $businessId, array $orcamentoIds): array
    {
        if ($orcamentoIds === []) {
            return [];
        }
        $temMaquina = Schema::hasColumn('comvis_orcamento_itens', 'custo_maquina_previsto');
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $itens = DB::table('comvis_orcamento_itens')
            ->where('business_id', $businessId)
            ->whereIn('orcamento_id', $orcamentoIds)
            ->orderBy('id')
            ->get(array_merge(['orcamento_id', 'custo_previsto'], $temMaquina ? ['custo_maquina_previsto'] : []));

        $saida = [];
        foreach ($itens as $i) {
            $id = (int) $i->orcamento_id;
            $s = $saida[$id] ?? ['custo' => 0.0, 'itens' => 0, 'sem_custo' => 0];
            $s['itens']++;
            if ($i->custo_previsto === null) {
                $s['sem_custo']++;
            } else {
                $s['custo'] += (float) $i->custo_previsto + ($temMaquina ? (float) ($i->custo_maquina_previsto ?? 0) : 0.0);
            }
            $saida[$id] = $s;
        }

        return $saida;
    }

    /** @return array<int, string> */
    private function nomes(int $businessId, array $ids): array
    {
        if ($ids === [] || ! Schema::hasTable('contacts')) {
            return [];
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito

        return DB::table('contacts')->where('business_id', $businessId)->whereIn('id', $ids)->pluck('name', 'id')->map(fn ($n) => (string) $n)->all();
    }

    public static function minima(float $m): float
    {
        return min(0.95, max(0.0, $m));
    }

    private function temTabelas(): bool
    {
        return Schema::hasTable('comvis_orcamentos') && Schema::hasTable('comvis_orcamento_itens')
            && Schema::hasColumn('comvis_orcamento_itens', 'custo_previsto');
    }
}
