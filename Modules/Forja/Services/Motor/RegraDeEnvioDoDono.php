<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\RegraEnvio;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Acoes\ChaveDeEnvio;
use Modules\Forja\Services\Motor\Acoes\ExecutorDeAcoes;
use Modules\Jana\Entities\AcaoAprovacao;

/**
 * Regra de envio do dono (ADR 0498): o motor manda a mensagem sem perguntar a cada uma, só
 * dentro dos limites que o dono pôs. A regra vale como a aprovação dele.
 *
 * Para cada proposta da ação da regra, aprova sozinho só quando TODOS valem ao mesmo tempo:
 * - chave de emergência `projectmgmt.motor.envio_por_regra` ligada e regra `ativo`;
 * - chave de envio da empresa ligada (ChaveDeEnvio) e ação na lista `envio_cliente_acoes`;
 * - tarefa `proposta` do grupo `tratado` (o grupo de controle segue sem ação);
 * - horário comercial (seg a sex, 8h às 18h, de `envio_horario`);
 * - cliente sem "não cobrar" e sem "já falei com ele" nos últimos dias;
 * - mensagem pronta (cliente com celular e sem opt-out; títulos ainda em aberto);
 * - cada título com valor em aberto até `limite_valor`;
 * - cliente com pelo menos `min_titulos_pagos` títulos pagos (nunca menos de 3);
 * - cliente sem mensagem do motor nas últimas 48 h.
 * Faltou um = o cartão fica para o dono aprovar, como sempre.
 *
 * Aprovar = recibo em `jana_acao_aprovacoes` com `aprovador = regra:<id>` e o `preparado_hash`
 * do texto exato; o ExecutorDeAcoes manda depois, conferindo tudo de novo. Tudo logado por
 * empresa. `business_id` vem do chamador e entra em TODA consulta.
 */
class RegraDeEnvioDoDono
{
    public const MIN_TITULOS_PAGOS = 3;

    public const LIMITE_MAXIMO = 1_000_000.0;

    public function __construct(
        private readonly ExecutorDeAcoes $executor,
        private readonly ChaveDeEnvio $chave,
        private readonly RegrasDoDono $regras,
    ) {}

    public static function tabela(): bool
    {
        return Schema::hasTable('forja_motor_regras_envio');
    }

    public static function chaveDeEmergenciaLigada(): bool
    {
        return config('projectmgmt.motor.envio_por_regra', false) === true;
    }

    public static function minimoTitulosPagos(): int
    {
        return max(self::MIN_TITULOS_PAGOS, (int) config('projectmgmt.motor.regra_envio_min_titulos_pagos', self::MIN_TITULOS_PAGOS));
    }

    /**
     * Aprova pelas regras ativas da empresa o que cabe nos limites.
     *
     * @return array{aprovadas: list<int>, esperando: array<int, string>}
     */
    public function aplicar(int $businessId, ?CarbonImmutable $agora = null): array
    {
        $saida = ['aprovadas' => [], 'esperando' => []];
        if ($businessId <= 0 || ! self::tabela() || ! self::chaveDeEmergenciaLigada() || ! $this->chave->ligado($businessId)) {
            return $saida;
        }

        $regras = RegraEnvio::query()
            ->where('business_id', $businessId)
            ->where('ativo', true)
            ->whereIn('acao', ChaveDeEnvio::acoesDaLista())
            ->orderBy('id')
            ->get();

        foreach ($regras as $regra) {
            $tarefas = Tarefa::query()
                ->where('business_id', $businessId)
                ->where('acao_tipo', $regra->acao)
                ->where('status', Tarefa::PROPOSTA)
                ->where('grupo', Tarefa::GRUPO_TRATADO)
                ->orderByDesc('pontuacao')
                ->orderBy('id')
                ->limit(100)
                ->get();
            foreach ($tarefas as $t) {
                $av = $this->avaliar($businessId, $t, $regra, $agora);
                if (! $av['ok']) {
                    $saida['esperando'][(int) $t->id] = (string) $av['motivo'];

                    continue;
                }
                if ($this->aprovar($businessId, $t, $regra, $av['preparado'])) {
                    $saida['aprovadas'][] = (int) $t->id;
                }
            }
        }

        return $saida;
    }

    /**
     * Confere os limites da regra para uma proposta. Não grava nada.
     *
     * @return array{ok: bool, motivo: ?string, preparado: ?array<string, mixed>}
     */
    public function avaliar(int $businessId, Tarefa $t, RegraEnvio $regra, ?CarbonImmutable $agora = null): array
    {
        $nao = fn (string $motivo): array => ['ok' => false, 'motivo' => $motivo, 'preparado' => null];

        if ((int) $t->business_id !== $businessId || (int) $regra->business_id !== $businessId) {
            return $nao('Regra ou tarefa de outra empresa.');
        }
        if (! $regra->ativo || ! self::chaveDeEmergenciaLigada()) {
            return $nao('A regra de envio está desligada.');
        }
        if ($t->acao_tipo !== $regra->acao || ! $this->chave->acaoNaLista((string) $t->acao_tipo)) {
            return $nao('Esta ação não está na regra ou na lista de envio.');
        }
        if (! $this->chave->ligado($businessId)) {
            return $nao('O envio ao cliente está desligado na empresa.');
        }
        if ($t->status !== Tarefa::PROPOSTA || $t->grupo !== Tarefa::GRUPO_TRATADO) {
            return $nao('Só proposta do grupo tratado entra na regra.');
        }
        if (! ExecutorDeAcoes::horarioComercial($agora)) {
            return $nao('Fora do horário comercial.');
        }
        $clienteId = (int) (((array) $t->explicacao)['cliente_id'] ?? 0);
        if ($clienteId <= 0) {
            return $nao('Cliente sem cadastro.');
        }
        $hoje = ($agora ?? CarbonImmutable::now('America/Sao_Paulo'))->setTimezone('America/Sao_Paulo')->startOfDay();
        if ($this->regras->silenciado($businessId, (string) $t->acao_tipo, $clienteId, $hoje)) {
            return $nao('Cliente com regra "não cobrar" ou com "já falei com ele" recente.');
        }

        $acao = $this->executor->acao((string) $t->acao_tipo);
        if ($acao === null || ! $acao->chegaAoCliente()) {
            return $nao('Ação sem mensagem ao cliente.');
        }
        $preparado = $acao->preparar($businessId, $t);
        if (($preparado['status'] ?? null) !== 'pronto') {
            return $nao((string) ($preparado['motivo'] ?? 'A mensagem não ficou pronta.'));
        }
        $titulos = (array) ($preparado['campos']['titulos'] ?? []);
        if ($titulos === []) {
            return $nao('Mensagem sem título para conferir o valor.');
        }
        foreach ($titulos as $x) {
            if ((float) ($x['valor_aberto'] ?? 0) > (float) $regra->limite_valor) {
                return $nao(sprintf('Título acima do limite da regra (R$ %s).', number_format((float) $regra->limite_valor, 2, ',', '.')));
            }
        }
        $minimo = max(self::minimoTitulosPagos(), (int) $regra->min_titulos_pagos);
        if ($this->titulosPagos($businessId, $clienteId) < $minimo) {
            return $nao(sprintf('Cliente com menos de %d títulos pagos.', $minimo));
        }
        if ($this->executor->recebeuHaPouco($businessId, (int) $t->id, $clienteId)) {
            return $nao(sprintf('O cliente já recebeu mensagem do motor nas últimas %d h.', ExecutorDeAcoes::intervaloHoras()));
        }

        return ['ok' => true, 'motivo' => null, 'preparado' => $preparado];
    }

    /**
     * Cria ou troca a regra da empresa para uma ação. Desligar = `ativo` false (a regra fica
     * guardada, com os limites, para ligar de novo).
     *
     * @throws \InvalidArgumentException
     */
    public function salvar(int $businessId, string $acao, float $limiteValor, int $minTitulosPagos, bool $ativo, int $userId): RegraEnvio
    {
        if ($businessId <= 0 || $userId <= 0) {
            throw new \InvalidArgumentException('Empresa e usuário são obrigatórios.');
        }
        if (! self::tabela()) {
            throw new \DomainException('A regra de envio ainda não está disponível nesta instalação.');
        }
        if (! in_array($acao, ChaveDeEnvio::acoesDaLista(), true)) {
            throw new \InvalidArgumentException('Esta ação não pode mandar mensagem ao cliente.');
        }
        if ($limiteValor <= 0 || $limiteValor > self::LIMITE_MAXIMO) {
            throw new \InvalidArgumentException('Diga o valor máximo por título (maior que zero).');
        }
        if ($minTitulosPagos < self::minimoTitulosPagos()) {
            throw new \InvalidArgumentException(sprintf('O cliente precisa ter pelo menos %d títulos pagos.', self::minimoTitulosPagos()));
        }

        $regra = RegraEnvio::query()->updateOrCreate(
            ['business_id' => $businessId, 'acao' => $acao],
            ['limite_valor' => round($limiteValor, 2), 'min_titulos_pagos' => $minTitulosPagos, 'ativo' => $ativo, 'criado_por' => $userId],
        );
        Log::info('forja.motor.regra_envio.salva', ['business_id' => $businessId, 'regra_id' => $regra->id, 'acao' => $acao, 'ativo' => $ativo, 'limite_valor' => round($limiteValor, 2), 'min_titulos_pagos' => $minTitulosPagos, 'user_id' => $userId]);

        return $regra;
    }

    /** @return list<array{id: int, acao: string, limite_valor: float, min_titulos_pagos: int, ativo: bool, atualizada_em: ?string}> */
    public function lista(int $businessId): array
    {
        if ($businessId <= 0 || ! self::tabela()) {
            return [];
        }

        return RegraEnvio::query()
            ->where('business_id', $businessId)
            ->orderBy('acao')
            ->get()
            ->map(fn (RegraEnvio $r): array => [
                'id'                => (int) $r->id,
                'acao'              => (string) $r->acao,
                'limite_valor'      => (float) $r->limite_valor,
                'min_titulos_pagos' => (int) $r->min_titulos_pagos,
                'ativo'             => (bool) $r->ativo,
                'atualizada_em'     => $r->updated_at?->toIso8601String(),
            ])
            ->values()
            ->all();
    }

    /** @param  array<string, mixed>  $preparado */
    private function aprovar(int $businessId, Tarefa $t, RegraEnvio $regra, array $preparado): bool
    {
        if (! Schema::hasTable('jana_acao_aprovacoes')) {
            return false;
        }

        return DB::transaction(function () use ($businessId, $t, $regra, $preparado): bool {
            /** @var Tarefa|null $tarefa */
            $tarefa = Tarefa::query()
                ->where('business_id', $businessId)
                ->whereKey($t->id)
                ->where('status', Tarefa::PROPOSTA)
                ->lockForUpdate()
                ->first();
            if ($tarefa === null) {
                return false; // o dono decidiu antes
            }
            $agora = Carbon::now();
            $recibo = AcaoAprovacao::query()->create([
                'business_id' => $businessId,
                'user_id'     => (int) $regra->criado_por,
                'acao_key'    => 'forja_motor.'.$tarefa->acao_tipo,
                'status'      => 'aprovada',
                'previa'      => (string) $preparado['mensagem'],
                'contexto'    => [
                    'tarefa_id'      => $tarefa->id,
                    'chave'          => $tarefa->chave,
                    'rs_em_jogo'     => $tarefa->rs_em_jogo,
                    'preparado_hash' => (string) $preparado['hash'],
                    'canal'          => $preparado['canal'] ?? null,
                    'cliente_id'     => $preparado['destinatario']['cliente_id'] ?? null,
                    'aprovador'      => 'regra:'.$regra->id,
                    'regra'          => ['limite_valor' => (float) $regra->limite_valor, 'min_titulos_pagos' => (int) $regra->min_titulos_pagos, 'criada_por' => (int) $regra->criado_por],
                    'envio'          => 'ligado: regra de envio do dono (ADR 0498)',
                ],
                'aprovada_em' => $agora,
            ]);
            $explicacao = (array) $tarefa->explicacao;
            $explicacao['aprovada_por_regra'] = (int) $regra->id;
            $tarefa->update([
                'status'       => Tarefa::APROVADA,
                'decidida_em'  => $agora,
                'decidida_por' => (int) $regra->criado_por,
                'aprovacao_id' => $recibo->id,
                'explicacao'   => $explicacao,
            ]);
            Log::info('forja.motor.regra_envio.aprovou', ['business_id' => $businessId, 'tarefa_id' => $tarefa->id, 'regra_id' => $regra->id, 'recibo_id' => $recibo->id]);

            return true;
        });
    }

    /** Títulos a receber já pagos (quitados) do cliente, na própria empresa. */
    private function titulosPagos(int $businessId, int $clienteId): int
    {
        if (! Schema::hasTable('fin_titulos')) {
            return 0;
        }
        $q = DB::table('fin_titulos')
            ->where('business_id', $businessId)
            ->where('cliente_id', $clienteId)
            ->where('tipo', 'receber')
            ->where('status', 'quitado');
        if (Schema::hasColumn('fin_titulos', 'deleted_at')) {
            $q->whereNull('deleted_at');
        }

        return (int) $q->count();
    }
}
