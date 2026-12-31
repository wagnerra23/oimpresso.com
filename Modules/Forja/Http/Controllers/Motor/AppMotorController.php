<?php

declare(strict_types=1);

namespace Modules\Forja\Http\Controllers\Motor;

use App\Tenancy\ContextoEmpresa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Acoes\ChaveDeEnvio;
use Modules\Forja\Services\Motor\Acoes\MensagemDoDono;
use Modules\Forja\Services\Motor\Acoes\OrcamentoPelaConversaAcao;
use Modules\Forja\Services\Motor\Celular\DonoDaEmpresa;
use Modules\Forja\Services\Motor\DecisaoDoDono;
use Modules\Forja\Services\Motor\EstadoDoCartao;
use Modules\Forja\Services\Motor\Memoria\MotivoDoNao;

/**
 * Os cartões do motor no app das lojas (Jana no app: conversa e topo do Início). Contrato:
 * GET  /api/app/motor/cartoes            → { cartoes, hoje, total, envio_ligado, hora_resumo, motivos_recusa }
 * POST /api/app/motor/{tarefa}/decidir   → { ok, status, mensagem, desfazer_ate }
 * GET  /api/app/motor/historico?dias=7|30 → { decisoes, dias }  (as já decididas, com o estado de cada uma)
 * POST /api/app/motor/{tarefa}/desfazer  → { ok, mensagem }       (na janela de desfazer, como na web)
 *
 * Mesmo caminho da tela do celular ({@see CelularController}): mesma lista (propostas do grupo
 * tratado, pela nota), mesmo cartão ({@see MotorController::cartao}) e a mesma `DecisaoDoDono`:
 * aprovar exige o hash do texto que o dono viu (editado ou não), recusar exige motivo, e o recibo
 * em `jana_acao_aprovacoes` leva `origem: celular`. O envio ao cliente segue só pelo `AcaoAoCliente`.
 *
 * Só o dono da empresa ({@see DonoDaEmpresa}, a mesma regra do link do celular): os outros recebem
 * 403 `sem_permissao`, e o app esconde o bloco. O orçamento pedido pela conversa fica fora: o "sim"
 * dele grava o orçamento, e isso segue só na tela do computador.
 *
 * Tier 0 (ADR 0093): a empresa vem do usuário do token, nunca do pedido. Toda consulta repete
 * `business_id` e roda com a empresa no contexto (ADR 0453). Tarefa de outra empresa → 404.
 */
class AppMotorController extends MotorController
{
    /** Cartões que o app recebe: os do topo da nota, como na tela do celular. */
    public const LIMITE = 30;

    /** Decisões no histórico do app (as mais recentes primeiro). */
    public const LIMITE_HISTORICO = 50;

    public function cartoes(Request $request): JsonResponse
    {
        $acesso = $this->acessoDoApp($request);
        if ($acesso === null) {
            return self::semPermissao();
        }
        $businessId = $acesso['business_id'];

        return app(ContextoEmpresa::class)->comEmpresa($businessId, function () use ($businessId): JsonResponse {
            $base = Tarefa::query()
                ->where('business_id', $businessId)
                ->where('status', Tarefa::PROPOSTA)
                ->where('grupo', Tarefa::GRUPO_TRATADO)
                ->where('acao_tipo', '!=', OrcamentoPelaConversaAcao::ACAO);
            $total = (clone $base)->count();
            $cartoes = (clone $base)
                ->orderByDesc('pontuacao')
                ->orderBy('id')
                ->limit(self::LIMITE)
                ->get()
                ->filter(static fn (Tarefa $t): bool => (int) $t->business_id === $businessId)
                ->map(fn (Tarefa $t): array => $this->cartao($t, $this->mensagemDoCartao($businessId, $t)))
                ->values();

            return response()->json([
                'cartoes'        => $cartoes,
                // "N coisas precisam de você hoje": as que o motor marcou para avisar agora ou no resumo.
                'hoje'           => $cartoes->filter(static fn (array $c): bool => in_array($c['aviso'], ['imediato', 'resumo'], true))->count(),
                'total'          => $total,
                'envio_ligado'   => app(ChaveDeEnvio::class)->ligado($businessId),
                // Hora do resumo da manhã (HH:MM, fuso da empresa): o app agenda a notificação local nela (ADR 0428).
                'hora_resumo'    => \Modules\Forja\Services\Motor\Celular\AvisoAoDonoNoCelular::horaDoResumo(
                    \Modules\Forja\Entities\Motor\Politica::query()->where('business_id', $businessId)->value('hora_resumo')
                ),
                'motivos_recusa' => array_map(fn (string $k, string $v) => ['chave' => $k, 'rotulo' => $v], array_keys(DecisaoDoDono::MOTIVOS), DecisaoDoDono::MOTIVOS),
            ], 200, ['Cache-Control' => 'no-store']);
        });
    }

    public function decidirNoApp(Request $request, int $tarefa, DecisaoDoDono $decisao): JsonResponse
    {
        $acesso = $this->acessoDoApp($request);
        if ($acesso === null) {
            return self::semPermissao();
        }
        $businessId = $acesso['business_id'];

        $v = Validator::make($request->all(), [
            'decisao'        => ['required', 'in:aprovar,parquear,recusar'],
            'motivo'         => ['nullable', 'string', 'max:500'],
            'motivo_tipo'    => ['nullable', 'string', 'in:'.implode(',', array_keys(DecisaoDoDono::MOTIVOS))],
            'preparado_hash' => ['nullable', 'string', 'size:64'],
            'mensagem'       => ['nullable', 'string', 'max:'.MensagemDoDono::LIMITE_CARACTERES],
            // Mandar depois (opções de postagem): ISO 8601 com fuso; até 7 dias.
            'enviar_em'      => ['nullable', 'date'],
        ]);
        if ($v->fails()) {
            return response()->json(['erro' => 'validacao', 'mensagem' => (string) $v->errors()->first(), 'campos' => $v->errors()->toArray()], 422);
        }
        $dados = $v->validated();

        $alvo = app(ContextoEmpresa::class)->comEmpresa($businessId, fn () => Tarefa::query()->where('business_id', $businessId)->whereKey($tarefa)->first());
        if ($alvo === null || (int) $alvo->business_id !== $businessId) {
            return response()->json(['erro' => 'nao_encontrado', 'mensagem' => 'Esta decisão não existe mais.'], 404);
        }
        if ((string) $alvo->acao_tipo === OrcamentoPelaConversaAcao::ACAO) {
            return response()->json(['erro' => 'decisao', 'mensagem' => 'Este orçamento se decide na tela do computador.'], 422);
        }

        try {
            $t = app(ContextoEmpresa::class)->comEmpresa($businessId, fn () => $decisao->decidir(
                $businessId,
                $tarefa,
                $dados['decisao'],
                $acesso['user_id'],
                $dados['motivo'] ?? null,
                $dados['preparado_hash'] ?? null,
                $dados['mensagem'] ?? null,
                $dados['motivo_tipo'] ?? null,
                DecisaoDoDono::ORIGEM_CELULAR,
                enviarEm: isset($dados['enviar_em']) ? \Illuminate\Support\Carbon::parse((string) $dados['enviar_em']) : null,
            ));
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            return response()->json(['erro' => 'nao_encontrado', 'mensagem' => 'Esta decisão não existe mais.'], 404);
        } catch (\InvalidArgumentException|\DomainException $e) {
            return response()->json(['erro' => 'decisao', 'mensagem' => $e->getMessage()], 422);
        }

        return response()->json([
            'ok'       => true,
            'status'   => $t->status,
            // Até quando o app mostra "Desfazer" na própria conversa (null = sem janela).
            'desfazer_ate' => $t->desfazer_ate?->isFuture() === true ? $t->desfazer_ate->toIso8601String() : null,
            'mensagem' => match ($dados['decisao']) {
                'aprovar'  => app(ContextoEmpresa::class)->comEmpresa($businessId, fn () => $this->textoDaAprovacao($businessId, $t)),
                'parquear' => 'Deixada para depois. Volta a aparecer daqui a uma semana se ainda fizer sentido.',
                default    => MotivoDoNao::textoDaRecusa($t),
            },
        ]);
    }

    /**
     * Histórico do dono: o que foi aprovado, parqueado ou recusado, com o estado de cada um (esperando o
     * cliente, resolvido, parado e por quê, dá para desfazer até…). É a lista "decididas" da tela do motor,
     * com o mesmo cartão, a mensagem que foi registrada e o mesmo `EstadoDoCartao`.
     */
    public function historico(Request $request): JsonResponse
    {
        $acesso = $this->acessoDoApp($request);
        if ($acesso === null) {
            return self::semPermissao();
        }
        $businessId = $acesso['business_id'];
        $dias = (int) $request->query('dias', 7) === 30 ? 30 : 7;

        return app(ContextoEmpresa::class)->comEmpresa($businessId, function () use ($businessId, $dias): JsonResponse {
            $tarefas = Tarefa::query()
                ->where('business_id', $businessId)
                ->where('grupo', Tarefa::GRUPO_TRATADO)
                ->whereIn('status', [Tarefa::APROVADA, Tarefa::PARQUEADA, Tarefa::RECUSADA])
                ->where('decidida_em', '>=', now()->subDays($dias))
                ->orderByDesc('decidida_em')
                ->orderByDesc('id')
                ->limit(self::LIMITE_HISTORICO)
                ->get();
            $estados = app(EstadoDoCartao::class)->estados($businessId, $tarefas);
            $decisoes = $tarefas
                ->map(fn (Tarefa $t) => $this->cartao($t, $this->mensagemRegistrada($t), $estados[(int) $t->id] ?? null))
                ->values();

            return response()->json(['decisoes' => $decisoes, 'dias' => $dias])->header('Cache-Control', 'no-store');
        });
    }

    /** Desfaz uma aprovação na janela de desfazer (antes de sair). Fora dela, 422 com a frase da regra. */
    public function desfazerNoApp(Request $request, int $tarefa, DecisaoDoDono $decisao): JsonResponse
    {
        $acesso = $this->acessoDoApp($request);
        if ($acesso === null) {
            return self::semPermissao();
        }
        $businessId = $acesso['business_id'];
        try {
            app(ContextoEmpresa::class)->comEmpresa($businessId, fn () => $decisao->desfazer($businessId, $tarefa, $acesso['user_id'], DecisaoDoDono::ORIGEM_CELULAR));
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            return response()->json(['erro' => 'nao_encontrado', 'mensagem' => 'Esta decisão não existe.'], 404);
        } catch (\InvalidArgumentException|\DomainException $e) {
            return response()->json(['erro' => 'decisao', 'mensagem' => $e->getMessage()], 422);
        }

        return response()->json(['ok' => true, 'mensagem' => self::textoDoDesfeito(null)]);
    }

    /** @return array{business_id: int, user_id: int}|null */
    private function acessoDoApp(Request $request): ?array
    {
        $user = $request->user();
        if ($user === null) {
            return null;
        }
        $businessId = (int) $user->business_id;
        $userId = (int) $user->id;

        return app(DonoDaEmpresa::class)->confere($businessId, $userId)
            ? ['business_id' => $businessId, 'user_id' => $userId]
            : null;
    }

    private static function semPermissao(): JsonResponse
    {
        return response()->json(['erro' => 'sem_permissao', 'mensagem' => 'Só o dono da empresa decide as tarefas da Jana.'], 403);
    }
}
