<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Acoes;

use App\Tenancy\ContextoEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Tarefa;

/**
 * Executa a tarefa que o DONO aprovou (ADR 0496 item 4). O envio ao cliente segue a ADR 0497,
 * ainda PROPOSTA: implementado inteiro, mas DESLIGADO por duas chaves (ChaveDeEnvio).
 *
 * Só executa quando, ao mesmo tempo:
 * 1. a tarefa é da empresa pedida (outra empresa = não encontrada);
 * 2. grupo `tratado`, nunca `controle` (o controle mede o ganho real: não recebe a ação);
 * 3. status `aprovada` e recibo do dono em `jana_acao_aprovacoes` (mesma empresa, mesma ação,
 *    mesma tarefa) — o recibo que o DecisaoDoDono grava;
 * 4. ainda não executada (`executada_em` vazio): nunca roda duas vezes.
 *
 * Ação que chega ao cliente final pede ainda: as duas chaves ligadas; o texto exato aprovado pelo
 * dono (hash do `preparado` no recibo — ADR 0497 item 3: a aprovação vale só para o que foi
 * mostrado); horário comercial; e no máximo 1 mensagem do motor por cliente na janela
 * (`envio_intervalo_horas`, padrão 48 h, que já cobre "1 por dia"). Com uma chave desligada a
 * mensagem fica guardada em `preparado` com `execucao.status = preparada_sem_envio` e NADA sai.
 *
 * Ação interna (rascunho de compra) roda depois da aprovação mesmo com o envio desligado.
 * Ações só internas (revisar_*, renovar_certificado, corrigir_nfe_rejeitada, revisar_vendas_mes,
 * lembrar_titulo_grande, responder_cliente) não têm executor: a aprovação é o fim.
 */
final class ExecutorDeAcoes
{
    /** acao_tipo => classe. Fora daqui, nada se executa. */
    public const ACOES = [
        CobrarClienteAcao::ACAO    => CobrarClienteAcao::class,
        LembrarOrcamentoAcao::ACAO => LembrarOrcamentoAcao::class,
        ReativarClienteAcao::ACAO  => ReativarClienteAcao::class,
        AvisarAtrasoOsAcao::ACAO   => AvisarAtrasoOsAcao::class,
        RascunhoDeCompraAcao::ACAO => RascunhoDeCompraAcao::class,
    ];

    /** Fecham a tarefa sem mandar nada, mas também sem erro. */
    public const PREPARADA_SEM_ENVIO = 'preparada_sem_envio';

    public function __construct(private readonly ChaveDeEnvio $chave) {}

    /** @return list<string> */
    public static function tipos(): array
    {
        return array_keys(self::ACOES);
    }

    public function acao(string $acaoTipo): ?AcaoExecutavel
    {
        $classe = self::ACOES[$acaoTipo] ?? null;

        return $classe !== null ? app($classe) : null;
    }

    /**
     * @return array<string, mixed> o `execucao` gravado (ou o motivo de não ter rodado)
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException tarefa de outra empresa
     * @throws \DomainException controle, não aprovada ou sem recibo do dono
     */
    public function executar(int $businessId, Tarefa $t, int $userId): array
    {
        if ($businessId <= 0 || $userId <= 0) {
            throw new \InvalidArgumentException('Empresa e usuário são obrigatórios para executar.');
        }

        $acao = $this->acao((string) $t->acao_tipo);

        return DB::transaction(function () use ($businessId, $t, $userId, $acao): array {
            /** @var Tarefa $tarefa */
            $tarefa = Tarefa::query()
                ->where('business_id', $businessId)
                ->whereKey($t->getKey())
                ->lockForUpdate()
                ->firstOrFail();

            if ($tarefa->grupo === Tarefa::GRUPO_CONTROLE || $tarefa->status === Tarefa::CONTROLE) {
                throw new \DomainException('Tarefa do grupo de controle nunca é executada: ela mede o ganho real do motor.');
            }
            if ($tarefa->status !== Tarefa::APROVADA || $tarefa->grupo !== Tarefa::GRUPO_TRATADO) {
                throw new \DomainException('Só tarefa aprovada pelo dono é executada.');
            }
            $recibo = $this->recibo($businessId, $tarefa);
            if ($recibo === null) {
                throw new \DomainException('Sem recibo de aprovação do dono para esta tarefa: nada é executado.');
            }
            if ($tarefa->getAttribute('executada_em') !== null) {
                return ['status' => 'ja_executada'] + self::json($tarefa->getAttribute('execucao'));
            }
            if ($acao === null) {
                return ['status' => 'sem_executor', 'motivo' => 'Ação interna: a aprovação do dono é o fim.'];
            }

            $preparado = $acao->preparar($businessId, $tarefa);
            if (($preparado['status'] ?? null) !== 'pronto') {
                return $this->fechar($businessId, $tarefa, $preparado, ['status' => (string) ($preparado['status'] ?? 'dispensada'), 'motivo' => $preparado['motivo'] ?? null], $userId);
            }

            if ($acao->chegaAoCliente()) {
                $estado = $this->chave->estado($businessId);
                if (! $estado['ligado']) {
                    return $this->fechar($businessId, $tarefa, $preparado, ['status' => self::PREPARADA_SEM_ENVIO, 'motivo' => $estado['motivo']], $userId);
                }
                if (! hash_equals((string) ($recibo['contexto']['preparado_hash'] ?? ''), (string) $preparado['hash'])) {
                    return $this->fechar($businessId, $tarefa, $preparado, ['status' => 'preparada_aguarda_aprovacao', 'motivo' => 'O dono aprovou a tarefa, mas não este texto: a mensagem só sai depois que ele aprovar o texto exato (ADR 0497 item 3).'], $userId);
                }
                if (! self::horarioComercial()) {
                    // Não fecha: tenta de novo na próxima rodada dentro do horário.
                    $this->gravar($businessId, $tarefa, $preparado, ['status' => 'aguardando_horario', 'motivo' => 'Fora do horário comercial.'], null);

                    return ['status' => 'aguardando_horario', 'motivo' => 'Fora do horário comercial.'];
                }
                $clienteId = (int) ($preparado['destinatario']['cliente_id'] ?? 0);
                if ($this->recebeuHaPouco($businessId, (int) $tarefa->id, $clienteId)) {
                    return $this->fechar($businessId, $tarefa, $preparado, ['status' => 'bloqueada_limite', 'motivo' => sprintf('O cliente já recebeu mensagem do motor nas últimas %d h.', self::intervaloHoras())], $userId);
                }
            }

            $resultado = app(ContextoEmpresa::class)->comEmpresa($businessId, fn () => $acao->executar($businessId, $tarefa, $preparado));

            return $this->fechar($businessId, $tarefa, $preparado, $resultado, $userId);
        });
    }

    /** @return array{id: int, contexto: array<string, mixed>}|null */
    private function recibo(int $businessId, Tarefa $tarefa): ?array
    {
        $id = $tarefa->aprovacao_id;
        if ($id === null || ! Schema::hasTable('jana_acao_aprovacoes')) {
            return null;
        }
        $r = DB::table('jana_acao_aprovacoes')
            ->where('business_id', $businessId)
            ->where('id', (int) $id)
            ->where('acao_key', 'forja_motor.'.$tarefa->acao_tipo)
            ->whereIn('status', ['aprovada', 'executada'])
            ->first(['id', 'contexto']);
        if ($r === null) {
            return null;
        }
        $contexto = self::json($r->contexto);
        if ((int) ($contexto['tarefa_id'] ?? 0) !== (int) $tarefa->id) {
            return null; // recibo de outra tarefa
        }

        return ['id' => (int) $r->id, 'contexto' => $contexto];
    }

    /** Outra tarefa da mesma empresa já mandou mensagem a este cliente dentro da janela. */
    private function recebeuHaPouco(int $businessId, int $tarefaId, int $clienteId): bool
    {
        if ($clienteId <= 0) {
            return false;
        }
        $desde = Carbon::now()->subHours(self::intervaloHoras());
        $recentes = Tarefa::query()
            ->where('business_id', $businessId)
            ->where('id', '!=', $tarefaId)
            ->whereNotNull('executada_em')
            ->where('executada_em', '>=', $desde)
            ->get(['id', 'preparado', 'execucao']);

        foreach ($recentes as $r) {
            $exec = self::json($r->getAttribute('execucao'));
            $prep = self::json($r->getAttribute('preparado'));
            if (($exec['status'] ?? null) === 'enviada' && (int) ($prep['destinatario']['cliente_id'] ?? 0) === $clienteId) {
                return true;
            }
        }

        return false;
    }

    public static function intervaloHoras(): int
    {
        return max(24, (int) config('projectmgmt.motor.envio_intervalo_horas', 48));
    }

    /** Horário comercial em Brasília: dias e horas de `projectmgmt.motor.envio_horario`. */
    public static function horarioComercial(?CarbonImmutable $agora = null): bool
    {
        $agora ??= CarbonImmutable::now('America/Sao_Paulo');
        $agora = $agora->setTimezone('America/Sao_Paulo');
        $cfg = (array) config('projectmgmt.motor.envio_horario', []);
        $dias = (array) ($cfg['dias'] ?? [1, 2, 3, 4, 5]);
        $de = (string) ($cfg['de'] ?? '08:00');
        $ate = (string) ($cfg['ate'] ?? '18:00');
        $hora = $agora->format('H:i');

        return in_array((int) $agora->dayOfWeekIso, array_map('intval', $dias), true) && $hora >= $de && $hora < $ate;
    }

    /**
     * @param  array<string, mixed>  $preparado
     * @param  array<string, mixed>  $resultado
     * @return array<string, mixed>
     */
    private function fechar(int $businessId, Tarefa $tarefa, array $preparado, array $resultado, int $userId): array
    {
        return $this->gravar($businessId, $tarefa, $preparado, $resultado, $userId, true);
    }

    /**
     * Só escreve em `forja_motor_tarefas`, da própria empresa. Pelo query builder e em JSON, para
     * não depender dos casts do model.
     *
     * @param  array<string, mixed>  $preparado
     * @param  array<string, mixed>  $resultado
     * @return array<string, mixed>
     */
    private function gravar(int $businessId, Tarefa $tarefa, array $preparado, array $resultado, ?int $userId, bool $fecha = false): array
    {
        $agora = Carbon::now();
        $execucao = array_filter([
            'status'      => (string) ($resultado['status'] ?? 'nao_enviada'),
            'motivo'      => isset($resultado['motivo']) ? mb_substr((string) $resultado['motivo'], 0, 300) : null,
            'canal'       => $resultado['canal'] ?? ($preparado['canal'] ?? null),
            'requisicoes' => $resultado['requisicoes'] ?? null,
            'por'         => $userId,
            'em'          => $agora->toIso8601String(),
        ], fn ($v) => $v !== null);

        $dados = [
            'preparado'  => json_encode($preparado, JSON_UNESCAPED_UNICODE),
            'execucao'   => json_encode($execucao, JSON_UNESCAPED_UNICODE),
            'updated_at' => $agora,
        ];
        if ($fecha) {
            $dados['executada_em'] = $agora;
        }
        Tarefa::query()->where('business_id', $businessId)->whereKey($tarefa->getKey())->whereNull('executada_em')->update($dados);

        return $execucao;
    }

    /** @param  mixed  $v */
    public static function json($v): array
    {
        if (is_array($v)) {
            return $v;
        }
        if (is_string($v) && $v !== '') {
            $d = json_decode($v, true);

            return is_array($d) ? $d : [];
        }

        return [];
    }
}
