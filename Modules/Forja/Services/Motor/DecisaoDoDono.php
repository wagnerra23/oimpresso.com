<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Acoes\AcaoAPessoa;
use Modules\Forja\Services\Motor\Acoes\AprovarPagamentoAcao;
use Modules\Forja\Services\Motor\Acoes\ChaveDeEnvio;
use Modules\Forja\Services\Motor\Acoes\ExecutorDeAcoes;
use Modules\Forja\Services\Motor\Acoes\MensagemAPessoaAcao;
use Modules\Forja\Services\Motor\Acoes\MensagemDoDono;
use Modules\Forja\Services\Motor\Acoes\OrcamentoPelaConversaAcao;
use Modules\Forja\Services\Motor\Acoes\RascunhoDoGerente;
use Modules\Forja\Services\Motor\Memoria\MotivoDoNao;
use Modules\Forja\Services\Motor\Escrita\JeitoDoDono;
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
 * Desfazer (onda B): aprovar uma mensagem que sai para alguém (ao cliente, ou o recado a fornecedor, funcionário ou parceiro) abre uma janela de
 * `desfazer_minutos` (padrão 5) antes de qualquer execução (`desfazer_ate` na tarefa). Dentro dela
 * o dono desfaz: o cartão volta a ser proposta, o recibo fica `desfeita` e a volta é anotada em
 * `explicacao.desfeitas` (histórico). Aprovação em lote leva um `lote_id` e pode ser desfeita
 * inteira. Ação interna (rascunho de compra, revisões) não sai da empresa: não tem janela. Fora da
 * janela, ou já executada, desfazer é recusado. Depois da janela quem roda é o ExecutorDeAcoes, na
 * rodada de sempre (`forja:motor-executar`).
 *
 * Onda C: cada mensagem aprovada pelo dono ensina o jeito de escrever dele ({@see JeitoDoDono::registrar}):
 * o par rascunho e texto aprovado (quando ele editou) e quanto ele mudou. Só depois do hash conferido.
 *
 * A tela do celular (motor fase 4) decide pelo mesmo caminho e passa `origem: celular`, que vai no
 * recibo (`contexto.origem`) e na recusa (`explicacao.recusa.origem`). Sem origem = tela do computador.
 * O código curto do cartão respondido no WhatsApp do dono também passa por aqui, com `origem: whatsapp`
 * e o mesmo hash do texto visto (cobrança e pagamento nunca chegam por esse caminho).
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
    // Onda C (motivo do não): cada um muda o que o motor propõe depois (Memoria\MotivoDoNao).
    public const MOTIVO_JA_PAGOU = 'ja_pagou';
    public const MOTIVO_CEDO_DEMAIS = 'cedo_demais';
    public const MOTIVO_NAO_COBRAR = 'nao_cobrar';

    /**
     * Motivos rápidos da recusa, na ordem da tela (chips de um toque). "Cliente bom pagador" e
     * "Não é a hora" saíram da tela na onda C, mas continuam aceitos (celular antigo, recusas guardadas).
     */
    public const MOTIVOS = [
        self::MOTIVO_JA_PAGOU     => 'Cliente já pagou',
        self::MOTIVO_JA_FALEI     => 'Já falei com ele',
        self::MOTIVO_VALOR_ERRADO => 'Valor errado',
        self::MOTIVO_CEDO_DEMAIS  => 'Cedo demais',
        self::MOTIVO_NAO_COBRAR   => 'Não cobrar este cliente',
        self::MOTIVO_OUTRO        => 'Outro motivo',
        self::MOTIVO_BOM_PAGADOR  => 'Cliente bom pagador',
        self::MOTIVO_NAO_E_HORA   => 'Não é a hora',
    ];

    /** Os que aparecem como chip na recusa (os outros só são aceitos). */
    public const MOTIVOS_DA_TELA = [
        self::MOTIVO_JA_PAGOU, self::MOTIVO_JA_FALEI, self::MOTIVO_VALOR_ERRADO,
        self::MOTIVO_CEDO_DEMAIS, self::MOTIVO_NAO_COBRAR, self::MOTIVO_OUTRO,
    ];

    /** Quem aprovou, no recibo (`contexto.aprovador`): o dono, ou a pessoa da área (ADR 0506). */
    public const APROVADOR_DONO = 'dono';

    public const APROVADOR_RESPONSAVEL = 'responsavel';

    public const MENSAGEM_MUDOU = 'A mensagem mudou desde que você viu. Confira de novo.';

    public const LIMITE_LOTE = 50;

    /** De onde veio a decisão, quando não foi a tela do computador: vai no recibo (`contexto.origem`). */
    public const ORIGEM_CELULAR = 'celular';

    /** O dono respondeu, do celular dele, o código curto do cartão no WhatsApp (Celular\CodigoDoCartao). */
    public const ORIGEM_WHATSAPP = 'whatsapp';

    public const ORIGENS = [self::ORIGEM_CELULAR, self::ORIGEM_WHATSAPP];

    /** Teto da janela de desfazer, em minutos (a configuração não passa disso). */
    public const DESFAZER_MAXIMO = 60;

    /**
     * "Mandar depois" (pedido [W] 2026-12-15, opções de postagem no app): o dono aprova agora e marca a
     * hora de sair, até este número de dias. A hora vira o fim da janela de desfazer (`desfazer_ate`):
     * o executor já não roda nada na janela, e o dono pode desfazer até lá. O canal e as travas são os
     * de sempre (ADR 0497): horário comercial, chaves de envio, 1 mensagem por cliente na janela.
     */
    public const ENVIAR_DEPOIS_MAXIMO_DIAS = 7;

    /** Status do recibo de uma aprovação desfeita (o executor só aceita aprovada/executada). */
    public const RECIBO_DESFEITO = 'desfeita';

    public function __construct(
        private readonly ExecutorDeAcoes $executor,
        private readonly ChaveDeEnvio $chave,
    ) {}

    /**
     * @param  string|null  $preparadoHash  hash da mensagem que o cartão mostrou (ações ao cliente)
     * @param  string|null  $mensagem  o texto editado pelo dono (null = o texto do sistema)
     * @param  string|null  $motivoTipo  motivo rápido da recusa (null = texto livre, como "outro")
     * @param  string|null  $origem  de onde veio a decisão (null = tela do computador; `celular` = tela do celular)
     * @param  string|null  $loteId  aprovação em lote (o `aprovarLote` passa; desfazer o lote volta todos)
     * @param  string|null  $aprovador  `responsavel` quando quem decide é a pessoa que o dono escolheu para a
     *                                  área (ADR 0506): vai no recibo e não ensina o jeito do dono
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
        ?string $loteId = null,
        ?Carbon $enviarEm = null,
        ?string $aprovador = null,
    ): Tarefa {
        $aprovador = $aprovador === self::APROVADOR_RESPONSAVEL ? self::APROVADOR_RESPONSAVEL : self::APROVADOR_DONO;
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

        if ($enviarEm !== null) {
            // A coluna guarda "Y-m-d H:i:s" sem fuso, e o Eloquent a lê no fuso padrão do PHP: converte
            // para ele antes, senão "09:00-03:00" seria gravado como 09:00 de outro fuso.
            $enviarEm = $enviarEm->copy()->setTimezone(date_default_timezone_get());
            if ($decisao !== self::APROVAR) {
                throw new \InvalidArgumentException('Só uma aprovação pode ser marcada para depois.');
            }
            if (! $enviarEm->isFuture()) {
                throw new \InvalidArgumentException('A hora de mandar precisa ser depois de agora.');
            }
            if ($enviarEm->greaterThan(Carbon::now()->addDays(self::ENVIAR_DEPOIS_MAXIMO_DIAS))) {
                throw new \InvalidArgumentException('Marque para no máximo '.self::ENVIAR_DEPOIS_MAXIMO_DIAS.' dias.');
            }
        }

        return DB::transaction(function () use ($businessId, $tarefaId, $decisao, $userId, $motivo, $preparadoHash, $mensagem, $motivoTipo, $origem, $loteId, $enviarEm, $aprovador): Tarefa {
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

            // Antes do recibo: "mandar depois" só vale para mensagem que sai, e com a janela instalada.
            if ($enviarEm !== null && (! self::janelaInstalada() || ! $this->temJanela($tarefa))) {
                throw new \DomainException('Esta decisão não manda mensagem: não dá para marcar hora.');
            }

            if ($decisao === self::APROVAR && Schema::hasTable('jana_acao_aprovacoes')) {
                $aprovado = $this->oQueFoiVisto($businessId, $tarefa, $preparadoHash, $mensagem, $userId, $aprovador === self::APROVADOR_DONO);
                $contexto = ['tarefa_id' => $tarefa->id, 'chave' => $tarefa->chave, 'rs_em_jogo' => $tarefa->rs_em_jogo, 'aprovador' => $aprovador.':'.$userId];
                $previa = $tarefa->titulo;
                if ($aprovado !== null) {
                    $previa = $aprovado['previa'];
                    $contexto += $aprovado['contexto'];
                }
                if ($origem !== null) {
                    $contexto['origem'] = $origem;
                }
                if ($enviarEm !== null) {
                    $contexto['enviar_em'] = $enviarEm->toIso8601String();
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

            if ($decisao === self::APROVAR && self::janelaInstalada()) {
                $minutos = $this->temJanela($tarefa) ? self::minutosParaDesfazer() : 0;
                $dados['desfazer_ate'] = $minutos > 0 ? $agora->copy()->addMinutes($minutos) : null;
                if ($enviarEm !== null && ($dados['desfazer_ate'] === null || $enviarEm->greaterThan($dados['desfazer_ate']))) {
                    $dados['desfazer_ate'] = $enviarEm->copy();
                }
                $dados['lote_id'] = $minutos > 0 ? $loteId : null;
            }

            $tarefa->update($dados);

            return $tarefa->refresh();
        });
    }

    public const PAGAMENTO_SO_UM_POR_VEZ = 'Aprovar pagamento é um cartão por vez: abra o cartão e dê o sim nele.';

    /**
     * Aprova várias de uma vez (ADR 0497 item 3: lote mostrado inteiro). Cada item é conferido
     * sozinho, exatamente como a aprovação de um cartão: um que falha não derruba os outros.
     *
     * @param  list<array{tarefa: int, preparado_hash?: ?string, mensagem?: ?string}>  $itens
     * @param  string|null  $origem  como em `decidir` (null = tela do computador)
     * @return array{aprovadas: list<int>, falhas: list<array{tarefa: int, erro: string}>, lote: string}
     */
    public function aprovarLote(int $businessId, array $itens, int $userId, ?string $origem = null): array
    {
        if (count($itens) > self::LIMITE_LOTE) {
            throw new \InvalidArgumentException('Aprove no máximo '.self::LIMITE_LOTE.' de uma vez.');
        }
        $lote = (string) Str::uuid();
        $saida = ['aprovadas' => [], 'falhas' => [], 'lote' => $lote];
        $vistos = [];
        foreach ($itens as $item) {
            $id = (int) $item['tarefa'];
            if ($id <= 0 || isset($vistos[$id])) {
                continue;
            }
            $vistos[$id] = true;
            // Aprovar pagamento é um cartão por vez: o sim é dado vendo aquele título, nunca no lote.
            $acao = Tarefa::query()->where('business_id', $businessId)->whereKey($id)->value('acao_tipo');
            if ($acao === AprovarPagamentoAcao::ACAO) {
                $saida['falhas'][] = ['tarefa' => $id, 'erro' => self::PAGAMENTO_SO_UM_POR_VEZ];

                continue;
            }
            try {
                $this->decidir($businessId, $id, self::APROVAR, $userId, null, $item['preparado_hash'] ?? null, $item['mensagem'] ?? null, null, $origem, $lote);
                $saida['aprovadas'][] = $id;
            } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
                $saida['falhas'][] = ['tarefa' => $id, 'erro' => 'Tarefa não encontrada.'];
            } catch (\InvalidArgumentException|\DomainException $e) {
                $saida['falhas'][] = ['tarefa' => $id, 'erro' => $e->getMessage()];
            }
        }

        return $saida;
    }

    /** Minutos da janela de desfazer (0 = sem janela; nunca passa de DESFAZER_MAXIMO). */
    public static function minutosParaDesfazer(): int
    {
        return min(self::DESFAZER_MAXIMO, max(0, (int) config('projectmgmt.motor.desfazer_minutos', 5)));
    }

    /** A coluna da janela já existe (a migração da onda B rodou). Sem ela, aprovar segue como antes. */
    public static function janelaInstalada(): bool
    {
        return Schema::hasColumn('forja_motor_tarefas', 'desfazer_ate');
    }

    /**
     * Desfaz uma aprovação do dono ainda dentro da janela: o cartão volta a ser proposta.
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException tarefa de outra empresa
     * @throws \DomainException fora da janela, já executada ou sem janela
     */
    public function desfazer(int $businessId, int $tarefaId, int $userId, ?string $origem = null): Tarefa
    {
        $this->conferirQuem($businessId, $userId, $origem);

        return DB::transaction(function () use ($businessId, $tarefaId, $userId, $origem): Tarefa {
            /** @var Tarefa $tarefa */
            $tarefa = Tarefa::query()
                ->where('business_id', $businessId)
                ->whereKey($tarefaId)
                ->lockForUpdate()
                ->firstOrFail();
            $this->voltar($businessId, $tarefa, $userId, $origem, Carbon::now());

            return $tarefa->refresh();
        });
    }

    /**
     * "Você deixou para depois" (UC-JUNICA-43): o dono traz de volta, agora, um cartão que ele parqueou.
     * Só cartão `parqueada` da própria empresa; ele volta a ser proposta, para decidir de novo do jeito de
     * sempre (nada é aprovado nem enviado aqui). A volta fica anotada em `explicacao.trazidas`.
     *
     * @throws \DomainException cartão que não está parqueado
     */
    public function trazerDeVolta(int $businessId, int $tarefaId, int $userId, ?string $origem = null): Tarefa
    {
        $this->conferirQuem($businessId, $userId, $origem);

        return DB::transaction(function () use ($businessId, $tarefaId, $userId, $origem): Tarefa {
            /** @var Tarefa $tarefa */
            $tarefa = Tarefa::query()
                ->where('business_id', $businessId)
                ->whereKey($tarefaId)
                ->lockForUpdate()
                ->firstOrFail();
            if ($tarefa->status !== Tarefa::PARQUEADA) {
                throw new \DomainException('Este cartão não está guardado para depois.');
            }
            $explicacao = (array) $tarefa->explicacao;
            $trazidas = (array) ($explicacao['trazidas'] ?? []);
            $volta = ['em' => Carbon::now()->toIso8601String(), 'por' => $userId, 'parqueada_por' => $tarefa->decidida_por, 'parqueada_em' => $tarefa->decidida_em?->toIso8601String()];
            if ($origem !== null) {
                $volta['origem'] = $origem;
            }
            $trazidas[] = $volta;
            $explicacao['trazidas'] = $trazidas;
            $tarefa->update([
                'status'       => Tarefa::PROPOSTA,
                'decidida_em'  => null,
                'decidida_por' => null,
                'motivo'       => null,
                'explicacao'   => $explicacao,
            ]);
            Log::info('forja.motor.parqueada.trazida', ['business_id' => $businessId, 'tarefa_id' => $tarefa->id, 'user_id' => $userId]);

            return $tarefa->refresh();
        });
    }

    /**
     * Desfaz uma aprovação em lote inteira: todos os cartões do lote que ainda estão na janela
     * voltam a ser proposta. Se algum já saiu da janela, nada é desfeito (o lote volta junto ou não volta).
     *
     * @return list<int> ids das tarefas que voltaram
     *
     * @throws \DomainException lote não encontrado, fora da janela ou já executado
     */
    public function desfazerLote(int $businessId, string $loteId, int $userId, ?string $origem = null): array
    {
        $this->conferirQuem($businessId, $userId, $origem);
        if (! Str::isUuid($loteId)) {
            throw new \InvalidArgumentException('Lote inválido.');
        }

        return DB::transaction(function () use ($businessId, $loteId, $userId, $origem): array {
            $tarefas = Tarefa::query()
                ->where('business_id', $businessId)
                ->where('lote_id', $loteId)
                ->orderBy('id')
                ->lockForUpdate()
                ->get();
            if ($tarefas->isEmpty()) {
                throw new \DomainException('Não achei esse lote para desfazer.');
            }
            $agora = Carbon::now();
            foreach ($tarefas as $t) {
                $this->conferirJanela($t, $agora);
            }
            $ids = [];
            foreach ($tarefas as $t) {
                $this->voltar($businessId, $t, $userId, $origem, $agora);
                $ids[] = (int) $t->id;
            }

            return $ids;
        });
    }

    /**
     * Aprovação de mensagem que sai para alguém (cliente, ou fornecedor, funcionário e parceiro do
     * recado da onda B) espera a janela de desfazer. Ação interna não espera.
     */
    private function temJanela(Tarefa $tarefa): bool
    {
        $acao = $this->executor->acao((string) $tarefa->acao_tipo);

        return $acao !== null && ($acao->chegaAoCliente() || $acao instanceof AcaoAPessoa);
    }

    private function conferirQuem(int $businessId, int $userId, ?string $origem): void
    {
        if ($businessId <= 0 || $userId <= 0) {
            throw new \InvalidArgumentException('Empresa e usuário são obrigatórios.');
        }
        if ($origem !== null && ! in_array($origem, self::ORIGENS, true)) {
            throw new \InvalidArgumentException('Origem da decisão inválida.');
        }
    }

    /** @throws \DomainException */
    private function conferirJanela(Tarefa $tarefa, Carbon $agora): void
    {
        if ($tarefa->status !== Tarefa::APROVADA) {
            throw new \DomainException('Só dá para desfazer uma aprovação.');
        }
        if ($tarefa->executada_em !== null) {
            throw new \DomainException('Esta ação já foi feita: não dá mais para desfazer.');
        }
        if ($tarefa->desfazer_ate === null) {
            throw new \DomainException('Esta aprovação não tem tempo para desfazer.');
        }
        if (! $tarefa->desfazer_ate->greaterThan($agora)) {
            throw new \DomainException('O tempo para desfazer acabou. A ação segue na próxima rodada.');
        }
    }

    /** Volta o cartão a proposta, marca o recibo como desfeito e anota no histórico. */
    private function voltar(int $businessId, Tarefa $tarefa, int $userId, ?string $origem, Carbon $agora): void
    {
        $this->conferirJanela($tarefa, $agora);
        $reciboId = $tarefa->aprovacao_id !== null ? (int) $tarefa->aprovacao_id : null;
        if ($reciboId !== null && Schema::hasTable('jana_acao_aprovacoes')) {
            AcaoAprovacao::query()
                ->where('business_id', $businessId)
                ->whereKey($reciboId)
                ->where('status', 'aprovada')
                ->update(['status' => self::RECIBO_DESFEITO]);
        }
        $explicacao = (array) $tarefa->explicacao;
        $desfeitas = (array) ($explicacao['desfeitas'] ?? []);
        $volta = ['em' => $agora->toIso8601String(), 'por' => $userId, 'recibo_id' => $reciboId, 'aprovada_por' => $tarefa->decidida_por, 'lote_id' => $tarefa->lote_id];
        if ($origem !== null) {
            $volta['origem'] = $origem;
        }
        $desfeitas[] = $volta;
        $explicacao['desfeitas'] = $desfeitas;
        $tarefa->update([
            'status'       => Tarefa::PROPOSTA,
            'decidida_em'  => null,
            'decidida_por' => null,
            'aprovacao_id' => null,
            'motivo'       => null,
            'desfazer_ate' => null,
            'lote_id'      => null,
            'explicacao'   => $explicacao,
        ]);
        Log::info('forja.motor.aprovacao.desfeita', ['business_id' => $businessId, 'tarefa_id' => $tarefa->id, 'recibo_id' => $reciboId, 'user_id' => $userId, 'lote_id' => $volta['lote_id']]);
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
    public function marcarTitulosParaConferencia(int $businessId, Tarefa $tarefa, int $userId, ?string $nota, string $motivo = self::MOTIVO_VALOR_ERRADO): array
    {
        $motivo = in_array($motivo, [self::MOTIVO_VALOR_ERRADO, self::MOTIVO_JA_PAGOU], true) ? $motivo : self::MOTIVO_VALOR_ERRADO;
        $ids = array_map('intval', array_keys((array) (((array) $tarefa->explicacao)['titulos'] ?? [])));
        $linhas = [];
        foreach ($ids as $id) {
            if ($id > 0) {
                $linhas[] = ['business_id' => $businessId, 'titulo_id' => $id, 'motivo' => $motivo, 'nota' => $nota, 'pedido_por' => $userId];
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
    private function oQueFoiVisto(int $businessId, Tarefa $tarefa, ?string $preparadoHash, ?string $mensagem, int $userId = 0, bool $aprende = true): ?array
    {
        $acao = $this->executor->acao((string) $tarefa->acao_tipo);
        if ($acao instanceof RascunhoDoGerente || $acao instanceof AprovarPagamentoAcao || $acao instanceof OrcamentoPelaConversaAcao) {
            return $this->rascunhoVisto($businessId, $tarefa, $acao, $preparadoHash);
        }
        if (! ExecutorDeAcoes::mandaMensagem($acao)) {
            return null;
        }
        $base = $acao->preparar($businessId, $tarefa);
        if (($base['status'] ?? null) === MensagemAPessoaAcao::ESCOLHER) {
            // Recado com mais de uma pessoa possível: aprovar só depois de escolher para quem vai.
            throw new \DomainException(MensagemAPessoaAcao::MOTIVO_ESCOLHER);
        }
        if ($acao instanceof AcaoAPessoa) {
            $tipo = (string) ($base['destinatario']['tipo'] ?? '');
            $estadoEnvio = $this->chave->estadoParaPessoa($businessId, $tipo);
            $envio = $estadoEnvio['ligado'] ? 'ligado para '.$tipo : 'desligado: '.$estadoEnvio['motivo'];
        } else {
            $estadoEnvio = $this->chave->estado($businessId);
            $envio = ! $estadoEnvio['ligado']
                ? 'desligado: '.$estadoEnvio['motivo']
                : ($this->chave->acaoNaListaDaEmpresa((string) $tarefa->acao_tipo, $businessId) ? 'ligado (ADR 0497 aceita)' : 'ação fora da lista de envio');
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
        if ($aprende) {
            $this->aprenderComAAprovacao($businessId, $tarefa, $base, $editada, $userId);
        }

        $contexto = [
            'preparado_hash' => (string) $final['hash'],
            'canal'          => $final['canal'] ?? null,
            'cliente_id'     => $final['destinatario']['cliente_id'] ?? null,
            'envio'          => $envio,
        ];
        if ($acao instanceof AcaoAPessoa) {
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
     * Onda D: o rascunho interno (proposta de preço, lista de ligação) que o cartão mostrou vai no
     * recibo, com o hash. Nada sai da empresa, então o texto não se edita; se o cartão mandou o hash
     * e o rascunho de agora é outro (os números mudaram), o dono confere de novo. O cartão de aprovar
     * pagamento usa o mesmo caminho: o recibo guarda o hash do título que o dono viu.
     *
     * @return array{previa: string, contexto: array<string, mixed>}
     *
     * @throws \DomainException rascunho diferente do que o dono viu
     */
    private function rascunhoVisto(int $businessId, Tarefa $tarefa, RascunhoDoGerente|AprovarPagamentoAcao|OrcamentoPelaConversaAcao $acao, ?string $preparadoHash): array
    {
        if ($acao instanceof OrcamentoPelaConversaAcao && ($preparadoHash === null || $preparadoHash === '')) {
            // Orçamento pela conversa: o sim vale só para o valor que o dono viu no cartão (sem lote às cegas).
            throw new \DomainException(OrcamentoPelaConversaAcao::SEM_SIM_NO_CARTAO);
        }
        $base = $acao->preparar($businessId, $tarefa);
        $envio = match (true) {
            $acao instanceof AprovarPagamentoAcao      => 'aprovação no Financeiro: nada é pago',
            $acao instanceof OrcamentoPelaConversaAcao => 'orçamento em rascunho na Comunicação Visual: nada sai da empresa',
            default                                    => 'rascunho interno: nada sai da empresa',
        };
        if (($base['status'] ?? null) !== 'pronto') {
            return ['previa' => $tarefa->titulo, 'contexto' => ['preparado_status' => (string) ($base['status'] ?? 'dispensada'), 'preparado_motivo' => $base['motivo'] ?? null, 'envio' => $envio]];
        }
        if ($preparadoHash !== null && $preparadoHash !== '' && ! hash_equals((string) $base['hash'], $preparadoHash)) {
            throw new \DomainException(self::MENSAGEM_MUDOU);
        }

        return ['previa' => (string) $base['mensagem'], 'contexto' => ['preparado_hash' => (string) $base['hash'], 'canal' => RascunhoDoGerente::CANAL, 'envio' => $envio]];
    }

    /**
     * Onda C (US-FORJA-016): o gerente aprende o jeito de escrever do dono com o que ele aprovou (o par
     * rascunho e texto aprovado, quando editou) e mede quanto ele edita. Aprender nunca derruba a
     * aprovação: se falhar, fica no log.
     *
     * @param  array<string, mixed>  $base
     */
    private function aprenderComAAprovacao(int $businessId, Tarefa $tarefa, array $base, ?string $editada, int $userId): void
    {
        try {
            app(JeitoDoDono::class)->registrar($businessId, $tarefa, $base, $editada, $userId);
        } catch (\Throwable $e) {
            Log::warning('[forja-motor] jeito do dono não aprendeu com a aprovação', ['business_id' => $businessId, 'tarefa_id' => $tarefa->id, 'erro' => $e->getMessage()]);
        }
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

        // O efeito de cada motivo (conferência, "já falei", "não cobrar", cedo demais, palpite) fica no recibo.
        $recusa += app(MotivoDoNao::class)->aplicar($businessId, $tarefa, $userId, $tipo, $nota, $agora);

        $explicacao = (array) $tarefa->explicacao;
        $explicacao['recusa'] = $recusa;

        return [
            'explicacao' => $explicacao,
            'motivo'     => $tipo === self::MOTIVO_OUTRO ? $nota : self::MOTIVOS[$tipo].($nota !== null ? ': '.$nota : ''),
        ];
    }
}
