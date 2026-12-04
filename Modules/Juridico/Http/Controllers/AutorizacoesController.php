<?php

namespace Modules\Juridico\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Juridico\Entities\Advogado;
use Modules\Juridico\Entities\Autorizacao;
use Modules\Juridico\Services\Autorizacoes;
use Modules\Juridico\Services\JuridicoAcesso;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\PacientesDaLinha;

/**
 * Registro da escolha do associado (US-JURIDICO-002 · PT-01). A equipe do plano registra o advogado que o
 * ASSOCIADO escolheu, o que ele libera e como manifestou; e revoga quando ele pedir. A lista de advogados é o
 * cadastro da associação em ordem alfabética, sem nota, destaque ou preço (TED OAB/SP 2025). O associado pode,
 * em vez disso, baixar o dossiê no Direitos e levar a quem quiser.
 */
class AutorizacoesController extends Controller
{
    public function __construct(
        private readonly JuridicoAcesso $acesso,
        private readonly Autorizacoes $autorizacoes,
        private readonly PacientesDaLinha $pacientes,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        // Tier 0 (ADR 0093): business_id explícito além do HasBusinessScope dos Models.
        $biz = (int) $request->session()->get('user.business_id');
        $planos = $this->acesso->planos($user)->where('business_id', $biz)->whereIn('situacao', Plano::ABERTAS)->orderByDesc('id')->get();
        $nomes = $this->pacientes->nomes($planos->pluck('paciente_id')->map('intval')->all());
        $autorizacoes = Autorizacao::query()->with('advogado.usuario')->where('business_id', $biz)->whereIn('plano_id', $planos->pluck('id'))
            ->orderByDesc('id')->get()->groupBy('plano_id');
        $advogados = Advogado::query()->ativos()->where('business_id', $biz)->with('usuario')->get()
            ->map(fn (Advogado $a) => ['id' => $a->id, 'nome' => $a->nome(), 'oab' => $a->oab()])
            ->sortBy('nome', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();

        return Inertia::render('Juridico/Autorizacoes', [
            'aviso' => (string) config('juridico.aviso_oab'),
            'finalidade' => (string) config('juridico.finalidade'),
            'escopos' => $this->opcoes('juridico.escopos'),
            // O meio `app` é do próprio associado (US-JURIDICO-011): a equipe não o registra por ele.
            'meios' => array_values(array_filter($this->opcoes('juridico.meios'), fn (array $o) => $o['valor'] !== Autorizacao::MEIO_APP)),
            'tipos' => $this->opcoes('juridico.tipos_caso'),
            'advogados' => $advogados,
            'planos' => $planos->map(fn (Plano $p) => [
                'plano_id' => $p->id,
                'associado' => $nomes[$p->paciente_id] ?? 'Associado #'.$p->paciente_id,
                'titulo' => $p->titulo,
                'autorizacoes' => ($autorizacoes->get($p->id) ?? collect())->map(fn (Autorizacao $a) => [
                    'id' => $a->id,
                    'advogado' => $a->advogado->nome(),
                    'oab' => $a->advogado->oab(),
                    'escopo' => (array) $a->escopo,
                    'concedida_em' => $a->concedida_em->toDateString(),
                    'revogada_em' => $a->revogada_em?->toDateString(),
                    'avisos_whatsapp' => (bool) $a->avisos_whatsapp,
                ])->values()->all(),
            ])->values()->all(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'plano_id' => ['required', 'integer'],
            'advogado_id' => ['required', 'integer'],
            'escopo' => ['required', 'array', 'min:1'],
            'escopo.*' => ['string', Rule::in(array_keys((array) config('juridico.escopos')))],
            'meio' => ['required', Rule::in(array_diff(array_keys((array) config('juridico.meios')), [Autorizacao::MEIO_APP]))],
            'tipo' => ['required', Rule::in(array_keys((array) config('juridico.tipos_caso')))],
            'confirmo' => ['accepted'],
        ], ['confirmo.accepted' => 'Confirme que a escolha e a autorização são do próprio associado.']);

        $plano = $this->acesso->planoOuFalha((int) $dados['plano_id'], $request->user());
        $advogado = Advogado::query()->ativos()->where('business_id', $plano->business_id)->findOrFail((int) $dados['advogado_id']);
        $this->autorizacoes->conceder($plano, $advogado, array_values($dados['escopo']), $dados['meio'], $dados['tipo'], $request->user());

        return back()->with('status', ['success' => true, 'msg' => 'Autorização registrada. O advogado escolhido já vê o caso.']);
    }

    public function revogar(Request $request, int $id): RedirectResponse
    {
        $dados = $request->validate(['motivo' => ['nullable', 'string', 'max:255']]);
        $autorizacao = Autorizacao::query()->where('business_id', (int) $request->session()->get('user.business_id'))->findOrFail($id);
        // O plano tem de estar no alcance de quem revoga (outra empresa ou fora da equipe → 404).
        $this->acesso->planoOuFalha($autorizacao->plano_id, $request->user());
        $this->autorizacoes->revogar($autorizacao, $request->user(), $dados['motivo'] ?? null);

        return back()->with('status', ['success' => true, 'msg' => 'Autorização revogada. O advogado não vê mais o caso.']);
    }

    /** O associado pediu (ou cancelou) o aviso de prazo pelo WhatsApp (US-JURIDICO-007). Mesma permissão de revogar. */
    public function avisos(Request $request, int $id): RedirectResponse
    {
        $dados = $request->validate(['avisos_whatsapp' => ['required', 'boolean']]);
        $autorizacao = Autorizacao::query()->where('business_id', (int) $request->session()->get('user.business_id'))->findOrFail($id);
        // O plano tem de estar no alcance de quem registra (outra empresa ou fora da equipe → 404).
        $this->acesso->planoOuFalha($autorizacao->plano_id, $request->user());
        $pediu = (bool) $dados['avisos_whatsapp'];
        $this->autorizacoes->pedidoDeAvisos($autorizacao, $pediu, $request->user());

        return back()->with('status', ['success' => true, 'msg' => $pediu
            ? 'Pedido registrado: o associado recebe aviso dos prazos que o advogado marcar.'
            : 'Pedido cancelado: o associado não recebe mais aviso de prazo.']);
    }

    /** @return list<array{valor: string, rotulo: string}> */
    private function opcoes(string $chave): array
    {
        return collect((array) config($chave))->map(fn ($r, $k) => ['valor' => (string) $k, 'rotulo' => (string) $r])->values()->all();
    }
}
