<?php

declare(strict_types=1);

namespace App\Contracts\Motor;

use Illuminate\Http\Request;

/**
 * Contrato do núcleo para a tela única da Jana mostrar o que é do dono: cartões para decidir,
 * tarefas, rotinas, regras, memória, envio e a agenda de hoje (RUNBOOK-tela-unica, etapas 2 e 4).
 *
 * É a montagem de /forja/motor sem as decisões que estão com outra pessoa: a Jana é a assistente
 * pessoal de quem a abre (ADR 0516). Só leitura: aprovar,
 * editar e recusar seguem nas rotas do motor, que conferem o texto exato que o dono viu.
 *
 * Tier 0 (ADR 0093): a empresa sai da sessão. Quem não é dono não recebe nada: chame
 * {@see disponivelPara} antes; {@see dados} recusa com 403 se alguém esquecer.
 *
 * Sem a Forja vale {@see Nulo\SemTelaDoDono}: ninguém é dono do motor.
 */
interface TelaDoDono
{
    /** O que a tela única usa. `conversa` do motor fica de fora: a conversa da tela é a da Jana. */
    public const PARTES = [
        'resumo', 'semana', 'relatorio', 'objetivos', 'propostas', 'decididas', 'motivosRecusa',
        'desfazer', 'valoresParaConfirmar', 'trabalhos', 'rotinas', 'emPausa', 'envioLigado', 'envio',
        'envioPessoas', 'regrasCliente', 'regrasEnvio', 'degraus', 'avisoCelular', 'emailEAgenda',
        'memoria', 'jeito', 'agenda', 'sugestoes', 'artefatos', 'responsaveis',
    ];

    public function disponivelPara(Request $request): bool;

    /** Quantas decisões esperam o dono, para o contador do menu. Quem não é dono recebe 0. */
    public function esperando(Request $request): int;

    /** @return array<string, mixed> */
    public function dados(Request $request): array;

    /**
     * Para quem o dono escolheu responder por uma área (ADR 0506): só os cartões das áreas dela.
     * O dono e quem não responde por nada recebem `null`.
     *
     * @return array<string, mixed>|null
     */
    public function doResponsavel(Request $request): ?array;

    /**
     * Só as tarefas da Jana, para a tela perguntar de tempos em tempos se alguma terminou sem
     * remontar o resto. Mesma recusa de {@see dados}.
     *
     * @return list<array<string, mixed>>
     */
    public function trabalhos(Request $request): array;
}
