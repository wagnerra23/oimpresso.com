<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Degrau;
use Modules\Forja\Entities\Motor\DegrauMudanca;
use Modules\Forja\Entities\Motor\Politica;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Acoes\ChaveDeEnvio;
use Modules\Forja\Services\Motor\Acoes\ExecutorDeAcoes;
use Modules\Jana\Entities\AcaoAprovacao;

/**
 * O motor aprova sozinho o que o dono deixou em "Faz e me avisa" (degrau de confiança, onda B),
 * só dentro das travas. Vale como a aprovação dele. Nasceu como a regra de envio da fase 4
 * (ADR 0498), que só existia para cobrança; agora lê os degraus de qualquer tipo de tarefa
 * (`forja_motor_degraus`, {@see DegrausDeConfianca}). A regra antiga (`forja_motor_regras_envio`)
 * foi migrada para os degraus e fica só como histórico.
 *
 * Para cada proposta de um tipo em "faz e me avisa", aprova sozinho só quando TODOS valem:
 * - chave de emergência `projectmgmt.motor.envio_por_regra` ligada e degrau `avisa`;
 * - tarefa `proposta` do grupo `tratado` (o grupo de controle segue sem ação);
 * - o dono que pôs o degrau é conhecido (`mudado_por`): o recibo leva o nome dele.
 * Ação que manda mensagem ao cliente pede ainda (ADR 0497 + 0498):
 * - chave de envio da empresa ligada (ChaveDeEnvio) e ação na lista `envio_cliente_acoes`;
 * - horário comercial (seg a sex, 8h às 18h, de `envio_horario`);
 * - cliente sem "não cobrar" e sem "já falei com ele" nos últimos dias;
 * - mensagem pronta (cliente com celular e sem opt-out; títulos ainda em aberto);
 * - cada título com valor em aberto até `limite_valor`;
 * - cliente com pelo menos `min_titulos_pagos` títulos pagos (nunca menos de 3);
 * - cliente sem mensagem do motor nas últimas 48 h.
 * Ação interna (rascunho de compra) só precisa das três primeiras. Faltou um = o cartão fica para o
 * dono aprovar, como sempre.
 *
 * Aprovar = recibo em `jana_acao_aprovacoes` com `aprovador = degrau:<id>` (e o `preparado_hash`
 * do texto exato, quando há mensagem); o ExecutorDeAcoes roda depois, conferindo tudo de novo,
 * inclusive se o degrau continua em "faz e me avisa". Tudo logado por empresa. `business_id` vem
 * do chamador e entra em TODA consulta.
 */
class RegraDeEnvioDoDono
{
    public const MIN_TITULOS_PAGOS = 3;

    public const LIMITE_MAXIMO = 1_000_000.0;

    public function __construct(
        private readonly ExecutorDeAcoes $executor,
        private readonly ChaveDeEnvio $chave,
        private readonly RegrasDoDono $regras,
        private readonly DegrausDeConfianca $degraus,
    ) {}

    public static function tabela(): bool
    {
        return DegrausDeConfianca::tabela();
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
     * Aprova pelos degraus "faz e me avisa" da empresa o que cabe nas travas.
     *
     * @return array{aprovadas: list<int>, esperando: array<int, string>}
     */
    public function aplicar(int $businessId, ?CarbonImmutable $agora = null): array
    {
        $saida = ['aprovadas' => [], 'esperando' => []];
        if ($businessId <= 0 || ! self::tabela() || ! self::chaveDeEmergenciaLigada() || Politica::emPausa($businessId)) {
            return $saida;
        }

        foreach ($this->degraus->emFazEMeAvisa($businessId) as $degrau) {
            $acao = $this->executor->acao((string) $degrau->acao);
            if ($acao === null) {
                continue;
            }
            if ($acao->chegaAoCliente() && (! $this->chave->ligado($businessId) || ! $this->chave->acaoNaLista((string) $degrau->acao))) {
                continue; // ADR 0497: "faz e me avisa" nunca fura a chave de envio da empresa
            }
            $tarefas = Tarefa::query()
                ->where('business_id', $businessId)
                ->where('acao_tipo', $degrau->acao)
                ->where('status', Tarefa::PROPOSTA)
                ->where('grupo', Tarefa::GRUPO_TRATADO)
                ->orderByDesc('pontuacao')
                ->orderBy('id')
                ->limit(100)
                ->get();
            foreach ($tarefas as $t) {
                $av = $this->avaliar($businessId, $t, $degrau, $agora);
                if (! $av['ok']) {
                    $saida['esperando'][(int) $t->id] = (string) $av['motivo'];

                    continue;
                }
                if ($this->aprovar($businessId, $t, $degrau, $av['preparado'])) {
                    $saida['aprovadas'][] = (int) $t->id;
                }
            }
        }

        return $saida;
    }

    /**
     * Confere as travas do degrau para uma proposta. Não grava nada. `preparado` vem só em ação
     * que manda mensagem (o texto exato que o recibo prende).
     *
     * @return array{ok: bool, motivo: ?string, preparado: ?array<string, mixed>}
     */
    public function avaliar(int $businessId, Tarefa $t, Degrau $degrau, ?CarbonImmutable $agora = null): array
    {
        $nao = fn (string $motivo): array => ['ok' => false, 'motivo' => $motivo, 'preparado' => null];

        if ((int) $t->business_id !== $businessId || (int) $degrau->business_id !== $businessId) {
            return $nao('Degrau ou tarefa de outra empresa.');
        }
        if ($degrau->degrau !== Degrau::AVISA || ! self::chaveDeEmergenciaLigada()) {
            return $nao('Este tipo não está em "Faz e me avisa".');
        }
        if ($t->acao_tipo !== $degrau->acao) {
            return $nao('A tarefa é de outro tipo.');
        }
        if ((int) ($degrau->mudado_por ?? 0) <= 0) {
            return $nao('Sem o dono que pôs o degrau: o cartão espera você.');
        }
        if ($t->status !== Tarefa::PROPOSTA || $t->grupo !== Tarefa::GRUPO_TRATADO) {
            return $nao('Só proposta do grupo tratado entra no "faz e me avisa".');
        }
        $acao = $this->executor->acao((string) $t->acao_tipo);
        if ($acao === null) {
            return $nao('O motor não faz este tipo sozinho.');
        }
        if (! $acao->chegaAoCliente()) {
            return ['ok' => true, 'motivo' => null, 'preparado' => null];
        }
        if (! $this->chave->acaoNaLista((string) $t->acao_tipo)) {
            return $nao('Esta ação não está na lista de envio.');
        }
        if (! $this->chave->ligado($businessId)) {
            return $nao('O envio ao cliente está desligado na empresa.');
        }
        if ($degrau->limite_valor === null || $degrau->min_titulos_pagos === null) {
            return $nao('Faltam os limites de "Mandar sem me perguntar".');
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

        $preparado = $acao->preparar($businessId, $t);
        if (($preparado['status'] ?? null) !== 'pronto') {
            return $nao((string) ($preparado['motivo'] ?? 'A mensagem não ficou pronta.'));
        }
        $titulos = (array) ($preparado['campos']['titulos'] ?? []);
        if ($titulos === []) {
            return $nao('Mensagem sem título para conferir o valor.');
        }
        foreach ($titulos as $x) {
            if ((float) ($x['valor_aberto'] ?? 0) > (float) $degrau->limite_valor) {
                return $nao(sprintf('Título acima do limite da regra (R$ %s).', number_format((float) $degrau->limite_valor, 2, ',', '.')));
            }
        }
        $minimo = max(self::minimoTitulosPagos(), (int) $degrau->min_titulos_pagos);
        if ($this->titulosPagos($businessId, $clienteId) < $minimo) {
            return $nao(sprintf('Cliente com menos de %d títulos pagos.', $minimo));
        }
        if ($this->executor->recebeuHaPouco($businessId, (int) $t->id, $clienteId)) {
            return $nao(sprintf('O cliente já recebeu mensagem do motor nas últimas %d h.', ExecutorDeAcoes::intervaloHoras()));
        }

        return ['ok' => true, 'motivo' => null, 'preparado' => $preparado];
    }

    /**
     * "Mandar sem me perguntar" da tela (ADR 0498), agora em cima do degrau do tipo: ligar põe o
     * tipo em "faz e me avisa" com os limites; desligar volta para "eu aprovo cada um" (ou deixa
     * "aprovo em lote", se era esse) e guarda os limites para ligar de novo.
     *
     * @throws \InvalidArgumentException
     */
    public function salvar(int $businessId, string $acao, float $limiteValor, int $minTitulosPagos, bool $ativo, int $userId): Degrau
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

        $atual = $this->degraus->degrau($businessId, $acao);
        $degrau = $ativo ? Degrau::AVISA : ($atual === Degrau::AVISA ? Degrau::CADA_UM : $atual);
        $linha = $this->degraus->mudar($businessId, $acao, $degrau, $userId, DegrauMudanca::TELA, $limiteValor, $minTitulosPagos);
        Log::info('forja.motor.regra_envio.salva', ['business_id' => $businessId, 'degrau_id' => $linha->id, 'acao' => $acao, 'ativo' => $ativo, 'limite_valor' => round($limiteValor, 2), 'min_titulos_pagos' => $minTitulosPagos, 'user_id' => $userId]);

        return $linha;
    }

    /**
     * A regra de envio para a tela (formato da fase 4): os tipos da lista de envio com limites.
     *
     * @return list<array{id: int, acao: string, limite_valor: float, min_titulos_pagos: int, ativo: bool, atualizada_em: ?string}>
     */
    public function lista(int $businessId): array
    {
        if ($businessId <= 0 || ! self::tabela()) {
            return [];
        }

        return Degrau::query()
            ->where('business_id', $businessId)
            ->whereIn('acao', ChaveDeEnvio::acoesDaLista())
            ->whereNotNull('limite_valor')
            ->orderBy('acao')
            ->get()
            ->map(fn (Degrau $d): array => [
                'id'                => (int) $d->id,
                'acao'              => (string) $d->acao,
                'limite_valor'      => (float) $d->limite_valor,
                'min_titulos_pagos' => (int) $d->min_titulos_pagos,
                'ativo'             => $d->degrau === Degrau::AVISA,
                'atualizada_em'     => $d->updated_at?->toIso8601String(),
            ])
            ->values()
            ->all();
    }

    /** @param  array<string, mixed>|null  $preparado  null = ação interna, sem mensagem */
    private function aprovar(int $businessId, Tarefa $t, Degrau $degrau, ?array $preparado): bool
    {
        if (! Schema::hasTable('jana_acao_aprovacoes')) {
            return false;
        }

        return DB::transaction(function () use ($businessId, $t, $degrau, $preparado): bool {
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
            $dono = (int) $degrau->mudado_por;
            $contexto = [
                'tarefa_id'  => $tarefa->id,
                'chave'      => $tarefa->chave,
                'rs_em_jogo' => $tarefa->rs_em_jogo,
                'aprovador'  => 'degrau:'.$degrau->id,
                'degrau'     => ['degrau' => Degrau::AVISA, 'limite_valor' => $degrau->limite_valor, 'min_titulos_pagos' => $degrau->min_titulos_pagos, 'posto_por' => $dono],
                'envio'      => $preparado !== null ? 'ligado: "faz e me avisa" do dono (ADR 0497 + 0498)' : 'interna: "faz e me avisa" do dono',
            ];
            if ($preparado !== null) {
                $contexto += [
                    'preparado_hash' => (string) $preparado['hash'],
                    'canal'          => $preparado['canal'] ?? null,
                    'cliente_id'     => $preparado['destinatario']['cliente_id'] ?? null,
                ];
            }
            $recibo = AcaoAprovacao::query()->create([
                'business_id' => $businessId,
                'user_id'     => $dono,
                'acao_key'    => 'forja_motor.'.$tarefa->acao_tipo,
                'status'      => 'aprovada',
                'previa'      => $preparado !== null ? (string) $preparado['mensagem'] : (string) $tarefa->titulo,
                'contexto'    => $contexto,
                'aprovada_em' => $agora,
            ]);
            $explicacao = (array) $tarefa->explicacao;
            $explicacao['aprovada_por_degrau'] = (int) $degrau->id;
            $tarefa->update([
                'status'       => Tarefa::APROVADA,
                'decidida_em'  => $agora,
                'decidida_por' => $dono,
                'aprovacao_id' => $recibo->id,
                'explicacao'   => $explicacao,
            ]);
            Log::info('forja.motor.degrau.aprovou', ['business_id' => $businessId, 'tarefa_id' => $tarefa->id, 'degrau_id' => $degrau->id, 'recibo_id' => $recibo->id]);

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
