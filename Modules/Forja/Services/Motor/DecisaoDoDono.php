<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Acoes\ChaveDeEnvio;
use Modules\Forja\Services\Motor\Acoes\ExecutorDeAcoes;
use Modules\Forja\Services\Motor\Acoes\MensagemAPessoaAcao;
use Modules\Forja\Services\Motor\Acoes\MensagemDoDono;
use Modules\Jana\Entities\AcaoAprovacao;

/**
 * A decisão é do dono (ADR 0496 item 4): aprovar, parquear ou recusar com motivo.
 *
 * Aprovar grava um recibo no livro de aprovações da Jana (`jana_acao_aprovacoes`, só-inserção).
 * Em ação que manda mensagem ao cliente (ADR 0497, aceita), a aprovação vale só para o texto que
 * o dono viu: o cartão manda o `preparado_hash` do que mostrou; aqui o `preparado` é montado de
 * novo (com o texto editado pelo dono, se editou) e o hash tem de ser o mesmo, senão nada é
 * aprovado. O recibo guarda o hash e, se o dono editou, o texto aprovado (`mensagem_aprovada`).
 * Quem manda é o ExecutorDeAcoes, depois, com as travas de envio.
 *
 * Recusar pede um motivo rápido: cliente bom pagador, já falei com ele (silencia aquela ação
 * para o cliente por 14 dias), valor errado (os títulos vão para conferência), não é a hora ou
 * outro (texto livre). O motivo fica na tarefa (`motivo` e `explicacao.recusa`).
 *
 * Só tarefa `proposta` da própria empresa pode ser decidida.
 *
 * A tela do celular (motor fase 4) decide pelo mesmo caminho e passa `origem: celular`, que vai no
 * recibo (`contexto.origem`) e na recusa (`explicacao.recusa.origem`). Sem origem = tela do computador.
 */
final class DecisaoDoDono
{
    public const APROVAR = 'aprovar';
    public const PARQUEAR = 'parquear';
    public const RECUSAR = 'recusar';

    public const MOTIVO_BOM_PAGADOR = 'bom_pagador';
    public const MOTIVO_JA_FALEI = 'ja_falei';
    public const MOTIVO_VALOR_ERRADO = 'valor_errado';
    public const MOTIVO_NAO_E_HORA = 'nao_e_hora';
    public const MOTIVO_OUTRO = 'outro';

    /** Motivos rápidos da recusa, na ordem da tela. */
    public const MOTIVOS = [
        self::MOTIVO_BOM_PAGADOR  => 'Cliente bom pagador',
        self::MOTIVO_JA_FALEI     => 'Já falei com ele',
        self::MOTIVO_VALOR_ERRADO => 'Valor errado',
        self::MOTIVO_NAO_E_HORA   => 'Não é a hora',
        self::MOTIVO_OUTRO        => 'Outro',
    ];

    public const MENSAGEM_MUDOU = 'A mensagem mudou desde que você viu. Confira de novo.';

    public const LIMITE_LOTE = 50;

    /** De onde veio a decisão, quando não foi a tela do computador: vai no recibo (`contexto.origem`). */
    public const ORIGEM_CELULAR = 'celular';

    public const ORIGENS = [self::ORIGEM_CELULAR];

    public function __construct(
        private readonly ExecutorDeAcoes $executor,
        private readonly ChaveDeEnvio $chave,
    ) {}

    /**
     * @param  string|null  $preparadoHash  hash da mensagem que o cartão mostrou (ações ao cliente)
     * @param  string|null  $mensagem  o texto editado pelo dono (null = o texto do sistema)
     * @param  string|null  $motivoTipo  motivo rápido da recusa (null = texto livre, como "outro")
     * @param  string|null  $origem  de onde veio a decisão (null = tela do computador; `celular` = tela do celular)
     */
    public function decidir(
        int $businessId,
        int $tarefaId,
        string $decisao,
        int $userId,
        ?string $motivo = null,
        ?string $preparadoHash = null,
        ?string $mensagem = null,
        ?string $motivoTipo = null,
        ?string $origem = null,
    ): Tarefa {
        if ($businessId <= 0 || $userId <= 0) {
            throw new \InvalidArgumentException('Empresa e usuário são obrigatórios.');
        }
        if (! in_array($decisao, [self::APROVAR, self::PARQUEAR, self::RECUSAR], true)) {
            throw new \InvalidArgumentException('Decisão inválida.');
        }
        if ($origem !== null && ! in_array($origem, self::ORIGENS, true)) {
            throw new \InvalidArgumentException('Origem da decisão inválida.');
        }
        $motivo = $motivo !== null ? trim($motivo) : null;
        $motivoTipo = $motivoTipo !== null && $motivoTipo !== '' ? $motivoTipo : null;
        if ($decisao === self::RECUSAR) {
            if ($motivoTipo !== null && ! array_key_exists($motivoTipo, self::MOTIVOS)) {
                throw new \InvalidArgumentException('Motivo da recusa inválido.');
            }
            $livre = $motivoTipo === null || $motivoTipo === self::MOTIVO_OUTRO;
            if ($livre && ($motivo === null || mb_strlen($motivo) < 3)) {
                throw new \InvalidArgumentException('Recusar pede um motivo: é ele que ensina o motor.');
            }
        }

        return DB::transaction(function () use ($businessId, $tarefaId, $decisao, $userId, $motivo, $preparadoHash, $mensagem, $motivoTipo, $origem): Tarefa {
            /** @var Tarefa $tarefa */
            $tarefa = Tarefa::query()
                ->where('business_id', $businessId)
                ->whereKey($tarefaId)
                ->lockForUpdate()
                ->firstOrFail();

            if ($tarefa->status !== Tarefa::PROPOSTA) {
                throw new \DomainException('Esta tarefa já foi decidida ou expirou.');
            }

            $agora = Carbon::now();
            $dados = [
                'status'       => match ($decisao) {
                    self::APROVAR  => Tarefa::APROVADA,
                    self::PARQUEAR => Tarefa::PARQUEADA,
                    self::RECUSAR  => Tarefa::RECUSADA,
                },
                'decidida_em'  => $agora,
                'decidida_por' => $userId,
                'motivo'       => $motivo !== '' ? $motivo : null,
            ];

            if ($decisao === self::RECUSAR) {
                $dados = array_merge($dados, $this->recusa($businessId, $tarefa, $userId, $motivoTipo ?? self::MOTIVO_OUTRO, $motivo, $agora, $origem));
            }

            if ($decisao === self::APROVAR && Schema::hasTable('jana_acao_aprovacoes')) {
                $aprovado = $this->oQueFoiVisto($businessId, $tarefa, $preparadoHash, $mensagem);
                $contexto = ['tarefa_id' => $tarefa->id, 'chave' => $tarefa->chave, 'rs_em_jogo' => $tarefa->rs_em_jogo, 'aprovador' => 'dono:'.$userId];
                $previa = $tarefa->titulo;
                if ($aprovado !== null) {
                    $previa = $aprovado['previa'];
                    $contexto += $aprovado['contexto'];
                }
                if ($origem !== null) {
                    $contexto['origem'] = $origem;
                }
                $recibo = AcaoAprovacao::query()->create([
                    'business_id' => $businessId,
                    'user_id'     => $userId,
                    'acao_key'    => 'forja_motor.'.$tarefa->acao_tipo,
                    'status'      => 'aprovada',
                    'previa'      => $previa,
                    'contexto'    => $contexto,
                    'aprovada_em' => $agora,
                ]);
                $dados['aprovacao_id'] = $recibo->id;
            }

            $tarefa->update($dados);

            return $tarefa->refresh();
        });
    }

    /**
     * Aprova várias de uma vez (ADR 0497 item 3: lote mostrado inteiro). Cada item é conferido
     * sozinho, exatamente como a aprovação de um cartão: um que falha não derruba os outros.
     *
     * @param  list<array{tarefa: int, preparado_hash?: ?string, mensagem?: ?string}>  $itens
     * @param  string|null  $origem  como em `decidir` (null = tela do computador)
     * @return array{aprovadas: list<int>, falhas: list<array{tarefa: int, erro: string}>}
     */
    public function aprovarLote(int $businessId, array $itens, int $userId, ?string $origem = null): array
    {
        if (count($itens) > self::LIMITE_LOTE) {
            throw new \InvalidArgumentException('Aprove no máximo '.self::LIMITE_LOTE.' de uma vez.');
        }
        $saida = ['aprovadas' => [], 'falhas' => []];
        $vistos = [];
        foreach ($itens as $item) {
            $id = (int) $item['tarefa'];
            if ($id <= 0 || isset($vistos[$id])) {
                continue;
            }
            $vistos[$id] = true;
            try {
                $this->decidir($businessId, $id, self::APROVAR, $userId, null, $item['preparado_hash'] ?? null, $item['mensagem'] ?? null, null, $origem);
                $saida['aprovadas'][] = $id;
            } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
                $saida['falhas'][] = ['tarefa' => $id, 'erro' => 'Tarefa não encontrada.'];
            } catch (\InvalidArgumentException|\DomainException $e) {
                $saida['falhas'][] = ['tarefa' => $id, 'erro' => $e->getMessage()];
            }
        }

        return $saida;
    }

    /**
     * Quando "valor errado": os títulos da tarefa vão para conferência. Devolve as linhas prontas
     * para a tabela de conferências do motor (`business_id`, `titulo_id`, `motivo`, `nota`;
     * `conferido_por` fica vazio até alguém conferir). Por ora elas ficam gravadas na decisão
     * (`explicacao.recusa.conferencia`), e a ConferenciaDeCobrancas lê essas linhas: o título
     * aparece na tela de conferência e o motor não o cobra até alguém corrigir ou marcar como certo.
     *
     * @return list<array{business_id: int, titulo_id: int, motivo: string, nota: ?string, pedido_por: int}>
     */
    public function marcarTitulosParaConferencia(int $businessId, Tarefa $tarefa, int $userId, ?string $nota): array
    {
        $ids = array_map('intval', array_keys((array) (((array) $tarefa->explicacao)['titulos'] ?? [])));
        $linhas = [];
        foreach ($ids as $id) {
            if ($id > 0) {
                $linhas[] = ['business_id' => $businessId, 'titulo_id' => $id, 'motivo' => self::MOTIVO_VALOR_ERRADO, 'nota' => $nota, 'pedido_por' => $userId];
            }
        }

        return $linhas;
    }

    /**
     * Monta de novo o que o cartão mostrou e confere o hash. Só para ação que manda mensagem.
     *
     * @return array{previa: string, contexto: array<string, mixed>}|null null = ação sem mensagem
     *
     * @throws \InvalidArgumentException texto editado inválido
     * @throws \DomainException hash diferente do que o dono viu
     */
    private function oQueFoiVisto(int $businessId, Tarefa $tarefa, ?string $preparadoHash, ?string $mensagem): ?array
    {
        $acao = $this->executor->acao((string) $tarefa->acao_tipo);
        if (! ExecutorDeAcoes::mandaMensagem($acao)) {
            return null;
        }
        $base = $acao->preparar($businessId, $tarefa);
        if (($base['status'] ?? null) === MensagemAPessoaAcao::ESCOLHER) {
            // Recado com mais de uma pessoa possível: aprovar só depois de escolher para quem vai.
            throw new \DomainException(MensagemAPessoaAcao::MOTIVO_ESCOLHER);
        }
        if ($acao instanceof MensagemAPessoaAcao) {
            $tipo = (string) ($base['destinatario']['tipo'] ?? '');
            $estadoEnvio = $this->chave->estadoParaPessoa($businessId, $tipo);
            $envio = $estadoEnvio['ligado'] ? 'ligado para '.$tipo : 'desligado: '.$estadoEnvio['motivo'];
        } else {
            $estadoEnvio = $this->chave->estado($businessId);
            $envio = ! $estadoEnvio['ligado']
                ? 'desligado: '.$estadoEnvio['motivo']
                : ($this->chave->acaoNaLista((string) $tarefa->acao_tipo) ? 'ligado (ADR 0497 aceita)' : 'ação fora da lista de envio');
        }

        if (($base['status'] ?? null) !== 'pronto') {
            // Não há mensagem a mandar (título pago, cliente sem celular ou que não quer receber):
            // a aprovação registra a decisão e o executor fecha a tarefa sem enviar.
            return ['previa' => $tarefa->titulo, 'contexto' => ['preparado_status' => (string) ($base['status'] ?? 'dispensada'), 'preparado_motivo' => $base['motivo'] ?? null, 'envio' => $envio]];
        }

        $editada = null;
        if ($mensagem !== null && MensagemDoDono::normalizar($mensagem) !== MensagemDoDono::normalizar((string) $base['mensagem'])) {
            $erro = MensagemDoDono::conferir($base, $mensagem);
            if ($erro !== null) {
                throw new \InvalidArgumentException($erro);
            }
            $editada = MensagemDoDono::normalizar($mensagem);
        }
        $final = MensagemDoDono::aplicar($base, $editada);
        // O hash que a tela mostrou é o da mensagem montada pelo sistema; com o texto editado, a tela
        // pode mandar esse mesmo hash (o texto vai junto) ou o hash do texto final. Os dois prendem a
        // aprovação aos dados do banco: um título pago no caminho muda o hash do sistema e nada passa.
        $visto = $preparadoHash !== null && (
            hash_equals((string) $final['hash'], $preparadoHash)
            || ($editada !== null && hash_equals((string) $base['hash'], $preparadoHash))
        );
        if (! $visto) {
            throw new \DomainException(self::MENSAGEM_MUDOU);
        }

        $contexto = [
            'preparado_hash' => (string) $final['hash'],
            'canal'          => $final['canal'] ?? null,
            'cliente_id'     => $final['destinatario']['cliente_id'] ?? null,
            'envio'          => $envio,
        ];
        if ($acao instanceof MensagemAPessoaAcao) {
            // Para quem vai o recado (fornecedor, funcionário ou parceiro): tipo:id do cadastro.
            $contexto['destinatario'] = (string) ($final['destinatario']['tipo'] ?? '').':'.(int) ($final['destinatario']['pessoa_id'] ?? 0);
        }
        if ($editada !== null) {
            $contexto['mensagem_aprovada'] = $editada;
            $contexto['hash_sistema'] = (string) $base['hash'];
        }

        return ['previa' => (string) $final['mensagem'], 'contexto' => $contexto];
    }

    /**
     * Efeitos da recusa por motivo. Todo motivo fica guardado na tarefa.
     *
     * @return array<string, mixed> campos a mais para a tarefa
     */
    private function recusa(int $businessId, Tarefa $tarefa, int $userId, string $tipo, ?string $texto, Carbon $agora, ?string $origem = null): array
    {
        $nota = $texto !== null && $texto !== '' ? mb_substr($texto, 0, 500) : null;
        $recusa = ['tipo' => $tipo, 'rotulo' => self::MOTIVOS[$tipo], 'nota' => $nota, 'por' => $userId, 'em' => $agora->toIso8601String()];
        if ($origem !== null) {
            $recusa['origem'] = $origem;
        }

        if ($tipo === self::MOTIVO_JA_FALEI) {
            $dias = max(1, (int) config('projectmgmt.motor.silencio_ja_falei_dias', 14));
            $recusa['silencia_ate'] = $agora->copy()->addDays($dias)->toDateString();
        }
        if ($tipo === self::MOTIVO_VALOR_ERRADO) {
            $recusa['conferencia'] = $this->marcarTitulosParaConferencia($businessId, $tarefa, $userId, $nota);
        }

        $explicacao = (array) $tarefa->explicacao;
        $explicacao['recusa'] = $recusa;

        return [
            'explicacao' => $explicacao,
            'motivo'     => $tipo === self::MOTIVO_OUTRO ? $nota : self::MOTIVOS[$tipo].($nota !== null ? ': '.$nota : ''),
        ];
    }
}
