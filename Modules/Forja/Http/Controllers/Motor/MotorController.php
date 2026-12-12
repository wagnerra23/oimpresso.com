<?php

declare(strict_types=1);

namespace Modules\Forja\Http\Controllers\Motor;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Forja\Entities\Motor\Conversa;
use Modules\Forja\Entities\Motor\Resultado;
use Modules\Forja\Entities\Motor\Sinal;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\ConversaComDono;
use Modules\Forja\Services\Motor\ConversaLimiteExcedido;
use Modules\Forja\Services\Motor\DecisaoDoDono;
use Modules\Forja\Services\Motor\PainelDoDono;
use Modules\Forja\Services\Motor\RelatorioMensal;

/**
 * Tela do dono: as tarefas que o motor propôs hoje, com a conta de cada uma, e os
 * três botões (aprovar, parquear, recusar com motivo). ADR 0496.
 *
 * Tier 0 (ADR 0093): a empresa é SEMPRE `session('user.business_id')`, e toda
 * consulta repete o filtro `business_id` além do escopo global dos models.
 * Quem decide é o dono da empresa (papel `Admin#<empresa>`) ou o superadmin.
 * Casos do grupo de controle nunca aparecem aqui — é o que mantém a medição honesta.
 *
 * No topo, o resumo da manhã do dia (montado por regra às 06:00); abrir a tela pelo
 * dono marca o resumo como lido. As propostas vêm numa lista só, por nota, e a tela
 * filtra por objetivo com as contagens de `objetivos`.
 *
 * "Pergunte ao motor" (`conversar`): o dono pergunta em texto livre e o motor responde
 * por regra com os números da empresa, citando as fontes. A conversa nunca muda
 * configuração nem decide tarefa; a pergunta é dado, não instrução.
 */
class MotorController extends Controller
{
    public function index(Request $request): Response
    {
        $businessId = $this->empresaDoDono($request);

        $propostas = Tarefa::query()
            ->where('business_id', $businessId)
            ->where('status', Tarefa::PROPOSTA)
            ->where('grupo', Tarefa::GRUPO_TRATADO)
            ->orderByDesc('pontuacao')
            ->orderBy('id')
            ->limit(50)
            ->get()
            ->map(fn (Tarefa $t) => $this->cartao($t))
            ->values();

        $decididas = Tarefa::query()
            ->where('business_id', $businessId)
            ->where('grupo', Tarefa::GRUPO_TRATADO)
            ->whereIn('status', [Tarefa::APROVADA, Tarefa::PARQUEADA, Tarefa::RECUSADA])
            ->where('decidida_em', '>=', now()->subDays(7))
            ->orderByDesc('decidida_em')
            ->limit(20)
            ->get()
            ->map(fn (Tarefa $t) => $this->cartao($t))
            ->values();

        $ultimoSinal = Sinal::query()
            ->where('business_id', $businessId)
            ->where('tipo', 'inadimplencia_total')
            ->orderByDesc('ciclo_data')
            ->first();
        $faturamento = Sinal::query()
            ->where('business_id', $businessId)
            ->where('tipo', 'faturamento_30d')
            ->orderByDesc('ciclo_data')
            ->value('valor');

        $resultados = Resultado::query()->where('business_id', $businessId);
        $tratadoMedido = (clone $resultados)->where('grupo', Tarefa::GRUPO_TRATADO)->where('contou_para_peso', true);
        $controleMedido = (clone $resultados)->where('grupo', Tarefa::GRUPO_CONTROLE);

        $painel = app(PainelDoDono::class);
        $user = $request->user();
        $abertoPeloDono = $user !== null && method_exists($user, 'hasRole') && $user->hasRole('Admin#'.$businessId);

        return Inertia::render('Forja/Motor/Index', [
            'resumo'     => $painel->resumoDoDia($businessId, $abertoPeloDono),
            'objetivos'  => $painel->objetivos($businessId),
            'propostas'  => $propostas,
            'decididas'  => $decididas,
            'caixa'      => [
                'ciclo_data'    => $ultimoSinal?->ciclo_data?->toDateString(),
                'inadimplencia' => $ultimoSinal?->valor,
                'clientes'      => $ultimoSinal?->dados['clientes'] ?? null,
                'desvio'        => $ultimoSinal?->dados['desvio'] ?? null,
                'faturamento30' => $faturamento !== null ? (float) $faturamento : null,
            ],
            'aprendizado' => [
                'tratado'  => ['medidas' => (clone $tratadoMedido)->count(), 'sucessos' => (clone $tratadoMedido)->where('sucesso', true)->count(), 'recuperado' => round((float) (clone $tratadoMedido)->sum('rs_recuperado'), 2)],
                'controle' => ['medidas' => (clone $controleMedido)->count(), 'sucessos' => (clone $controleMedido)->where('sucesso', true)->count(), 'recuperado' => round((float) (clone $controleMedido)->sum('rs_recuperado'), 2)],
            ],
            'envioLigado' => false,
            'conversa'    => $this->conversaRecente($businessId),
            'relatorio'   => RelatorioMensal::paraTela(RelatorioMensal::ultimo($businessId)),
        ]);
    }

    /**
     * Pergunta do dono ao motor. Responde em JSON, por regra; nunca decide nem muda nada.
     * Até 500 caracteres; até 30 perguntas por hora por usuário.
     */
    public function conversar(Request $request, ConversaComDono $conversa): JsonResponse
    {
        $businessId = $this->empresaDoDono($request);
        $dados = $request->validate([
            'pergunta' => ['required', 'string', 'max:'.ConversaComDono::LIMITE_CARACTERES],
        ]);

        try {
            $troca = $conversa->conversar($businessId, (int) $request->user()->id, (string) $dados['pergunta']);
        } catch (ConversaLimiteExcedido $e) {
            return response()->json(['message' => $e->getMessage()], 429, ['Retry-After' => (string) max(1, $e->segundos)]);
        } catch (\InvalidArgumentException $e) {
            return response()->json(['message' => $e->getMessage(), 'errors' => ['pergunta' => [$e->getMessage()]]], 422);
        }

        return response()->json($troca);
    }

    /**
     * As últimas 10 trocas da conversa da empresa, da mais antiga para a mais nova.
     *
     * @return list<array<string, mixed>>
     */
    private function conversaRecente(int $businessId): array
    {
        return Conversa::query()
            ->where('business_id', $businessId)
            ->orderByDesc('id')
            ->limit(10)
            ->get()
            ->reverse()
            ->map(fn (Conversa $c) => [
                'id'           => $c->id,
                'pergunta'     => $c->pergunta,
                'resposta'     => $c->resposta,
                'fontes'       => $c->fontes ?? [],
                'redigido_por' => $c->redigido_por,
                'criada_em'    => $c->created_at?->toIso8601String(),
            ])
            ->values()
            ->all();
    }

    public function decidir(Request $request, int $tarefa, DecisaoDoDono $decisao): RedirectResponse
    {
        $businessId = $this->empresaDoDono($request);
        $dados = $request->validate([
            'decisao' => ['required', 'in:aprovar,parquear,recusar'],
            'motivo'  => ['nullable', 'string', 'max:500', 'required_if:decisao,recusar'],
        ]);

        try {
            $decisao->decidir($businessId, $tarefa, $dados['decisao'], (int) $request->user()->id, $dados['motivo'] ?? null);
        } catch (\InvalidArgumentException|\DomainException $e) {
            return back()->withErrors(['decisao' => $e->getMessage()]);
        }

        return back()->with('status', ['success' => 1, 'msg' => match ($dados['decisao']) {
            'aprovar'  => 'Aprovada. Nada foi enviado ao cliente: o envio segue desligado.',
            'parquear' => 'Parqueada. Volta a aparecer daqui a uma semana se ainda fizer sentido.',
            default    => 'Recusada. O motivo fica guardado para o motor aprender.',
        }]);
    }

    /** Empresa da sessão, e só para o dono dela (ou superadmin). */
    private function empresaDoDono(Request $request): int
    {
        $businessId = (int) $request->session()->get('user.business_id');
        $user = $request->user();
        abort_if($businessId <= 0 || $user === null, 403);

        $ehDono = (method_exists($user, 'hasRole') && $user->hasRole('Admin#'.$businessId)) || $user->can('superadmin');
        abort_unless($ehDono, 403, 'Só o dono da empresa decide as tarefas do motor.');

        return $businessId;
    }

    /** @return array<string, mixed> */
    private function cartao(Tarefa $t): array
    {
        $e = (array) $t->explicacao;

        return [
            'id'          => $t->id,
            'titulo'      => $t->titulo,
            'objetivo'    => $t->objetivo,
            'acao'        => $t->acao_tipo,
            'cliente'     => $e['cliente'] ?? null,
            'rs_em_jogo'  => $t->rs_em_jogo,
            'chance'      => $t->chance,
            'urgencia'    => $t->urgencia,
            'minutos'     => $t->minutos_dono,
            'pontuacao'   => $t->pontuacao,
            'aviso'       => $t->aviso,
            'status'      => $t->status,
            'motivo'      => $t->motivo,
            'ciclo_data'  => $t->ciclo_data?->toDateString(),
            'decidida_em' => $t->decidida_em?->toIso8601String(),
            'conta'       => $e['conta'] ?? null,
            'detalhe'     => [
                'quantidade'        => $e['quantidade'] ?? null,
                'maior_atraso_dias' => $e['maior_atraso_dias'] ?? null,
                'faixa'             => $e['faixa'] ?? null,
                'fonte_chance'      => $e['fonte_chance'] ?? null,
                'historico'         => $e['historico'] ?? null,
            ],
        ];
    }
}
