<?php

namespace Modules\DiagnosticoFibro\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\DiagnosticoFibro\Entities\Avaliacao;
use Modules\DiagnosticoFibro\Entities\Encerramento;
use Modules\DiagnosticoFibro\Services\DfibAssinatura;
use Modules\DiagnosticoFibro\Services\DfibConfirmacao;
use Modules\DiagnosticoFibro\Services\DfibModos;

/**
 * Confirmação item a item e registro (ADR 0458 D2/D8 · US-DFIB-010/013). Fica atrás do
 * DfibLiberado (modo desligado = 404) e do DfibMedico (só médico com CRM ativo, US-DFIB-005). A tela é a `DiagnosticoFibro/Confirmacao`; os controles de
 * confirmação moram no componente regulado (`Resources/js/Regulado/ConfirmacaoItens.tsx`).
 */
class ConfirmacaoController extends Controller
{
    public function __construct(private readonly DfibConfirmacao $confirmacao) {}

    /**
     * Entrada das respostas do paciente. O Fisio só registra as respostas e não calcula (US-DFIB-014);
     * levar as respostas de lá para cá é passo à parte, ainda sem US.
     */
    public function store(Request $request): RedirectResponse
    {
        $biz = $this->biz($request);
        $contato = $request->input('contact_id');
        abort_if($contato !== null && ! DB::table('contacts')->where('business_id', $biz)->where('id', $contato)->exists(), 404);
        $itens = [];
        for ($n = 1; $n <= DfibConfirmacao::ITENS; $n++) {
            $v = $request->input("itens.{$n}");
            $max = ($n >= 20 && $n <= 22) ? 3 : 1;
            $i = $v === null ? null : filter_var($v, FILTER_VALIDATE_INT);
            if ($i === false || ($i !== null && ($i < 0 || $i > $max))) {
                throw ValidationException::withMessages(["itens.{$n}" => "Resposta do item {$n} fora da faixa 0 a {$max}."]);
            }
            $itens[$n] = $i;
        }
        $avaliacao = Avaliacao::create(['business_id' => $biz, 'contact_id' => $contato, 'itens_paciente' => $itens, 'user_id' => $request->user()?->id]);

        return redirect()->route('dfib.confirmacao', $avaliacao->id);
    }

    public function show(Request $request, int $avaliacao, DfibModos $modos): Response
    {
        $a = $this->avaliacao($request, $avaliacao);
        $modo = $modos->modoEfetivo($this->biz($request));
        $conta = $request->session()->get('dfib_conta');

        return Inertia::render('DiagnosticoFibro/Confirmacao', [
            'avaliacao' => ['id' => $a->id, 'criada_em' => $a->created_at?->toIso8601String()],
            'itens_paciente' => $a->itens_paciente,
            'faixa' => $modo === DfibModos::PESQUISA ? config('diagnosticofibro.faixa_pesquisa') : null,
            'frase_apoio' => config('diagnosticofibro.frase_apoio'),
            'versao' => DfibConfirmacao::VERSAO_NUCLEO,
            'diferenciais' => collect(config('diagnosticofibro.diferenciais'))->map(fn ($r, $k) => ['chave' => $k, 'rotulo' => $r])->values(),
            'conta' => is_array($conta) && ($conta['avaliacao_id'] ?? null) === $a->id ? $conta['saida'] : null,
            'registro' => $a->registro?->only(['decisao', 'motivo', 'diferenciais', 'itens', 'saida_nucleo', 'versao_nucleo', 'modo', 'created_at']),
            'encerramento' => $a->encerramento?->only(['motivo', 'created_at']),
            // US-DFIB-012: payload do médico (rota atrás do DfibMedico); o paciente não tem rota no módulo.
            'assinatura' => $a->assinatura?->only(['medico_nome', 'crm_numero', 'crm_uf', 'prontuario_entregue', 'prontuario_motivo', 'created_at']),
        ]);
    }

    /** O médico confirmou todos os itens: o núcleo calcula. Nada é gravado aqui. */
    public function conferir(Request $request, int $avaliacao): RedirectResponse
    {
        $a = $this->avaliacao($request, $avaliacao);
        $itens = (array) $request->input('itens', []);
        $saida = $this->confirmacao->conferir($itens)->paraArray();
        // A conta inteira (US-DFIB-009) mostra cada valor com a origem: a entrada que o núcleo recebeu.
        $saida['entrada'] = array_map('intval', $this->confirmacao->confirmados($itens));

        return back()->with('dfib_conta', ['avaliacao_id' => $a->id, 'saida' => $saida]);
    }

    /** Conclusão do médico: recalcula no servidor e grava o registro (só inclusão). */
    public function registrar(Request $request, int $avaliacao, DfibModos $modos): RedirectResponse
    {
        $a = $this->avaliacao($request, $avaliacao);
        if ($a->encerramento()->where('business_id', $a->business_id)->exists()) {
            throw ValidationException::withMessages(['registro' => 'Esta avaliação foi encerrada sem usar o cálculo; abra uma nova.']);
        }
        $this->confirmacao->registrar($a, $request->only(['itens', 'diferenciais', 'outros', 'decisao', 'motivo']), (int) $request->user()?->id, $modos->modoEfetivo($this->biz($request)));

        return redirect()->route('dfib.confirmacao', $a->id);
    }

    /**
     * Assinatura do médico (US-DFIB-012 · ADR 0458 D2): só depois dela o resultado vai ao
     * prontuário; ao paciente, nunca. Não se desfaz.
     */
    public function assinar(Request $request, int $avaliacao, DfibAssinatura $assinatura): RedirectResponse
    {
        $a = $this->avaliacao($request, $avaliacao);
        $user = $request->user();
        $nome = $user instanceof \App\User ? $user->nome_exibicao : '';
        $assinatura->assinar($a, (int) $user?->id, $nome, $request->boolean('confirmo'));

        return redirect()->route('dfib.confirmacao', $a->id);
    }

    /** Direito de não usar (D12 · US-DFIB-005): encerra sem cálculo, registra e não bloqueia o atendimento. */
    public function encerrar(Request $request, int $avaliacao): RedirectResponse
    {
        $a = $this->avaliacao($request, $avaliacao);
        if ($a->registro()->where('business_id', $a->business_id)->exists() || $a->encerramento()->where('business_id', $a->business_id)->exists()) {
            throw ValidationException::withMessages(['encerramento' => 'Esta avaliação já foi concluída ou encerrada.']);
        }
        $motivo = trim((string) $request->input('motivo', ''));
        Encerramento::withoutGlobalScopes()->create([ // SUPERADMIN: business_id vem da avaliação já escopada.
            'business_id' => $a->business_id, 'avaliacao_id' => $a->id, 'user_id' => (int) $request->user()?->id,
            'motivo' => $motivo === '' ? null : mb_substr($motivo, 0, 2000),
        ]);

        return redirect()->route('dfib.confirmacao', $a->id);
    }

    /** Tecnovigilância (D8): só superadmin, sem dado do paciente. */
    public function discordancias(Request $request): JsonResponse
    {
        abort_unless((bool) $request->user()?->can('superadmin'), 403);

        return response()->json(['por_versao' => $this->confirmacao->discordanciasPorVersao()]);
    }

    private function biz(Request $request): int
    {
        return (int) $request->session()->get('user.business_id');
    }

    private function avaliacao(Request $request, int $id): Avaliacao
    {
        return Avaliacao::query()->where('business_id', $this->biz($request))->findOrFail($id);
    }
}
