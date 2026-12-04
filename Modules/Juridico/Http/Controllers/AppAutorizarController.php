<?php

declare(strict_types=1);

namespace Modules\Juridico\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Juridico\Entities\Autorizacao;
use Modules\Juridico\Services\Autorizacoes;
use Modules\Juridico\Services\Portal\AppDoAssociado;

/**
 * O associado autoriza e revoga o advogado no app do paciente (`/juridico/p/{token}` · US-JURIDICO-011), sem
 * intermediário. A regra é a mesma da equipe ({@see Autorizacoes}); a lista de advogados é o cadastro da associação
 * em ordem alfabética, todos com o mesmo peso, sem foto, nota ou contagem (Lei 8.906/94 art. 1º II, Provimento
 * 205/2021). A revogação vale na próxima requisição do advogado.
 *
 * Mesmos portões do app do paciente ({@see AppDoAssociado}). Sem login e sem sessão de empresa: o business vem do
 * token, e o associado só toca as próprias autorizações (de outro → 404).
 */
class AppAutorizarController extends Controller
{
    public const PAGINA = 'Juridico/AppAutorizar';

    public function __construct(
        private readonly AppDoAssociado $app,
        private readonly Autorizacoes $autorizacoes,
    ) {}

    public function show(Request $request, string $token): Response
    {
        $a = $this->app->abrir($request, $token);
        $base = ['token' => $token, 'portal' => '/paciente/'.rawurlencode($token), 'aviso' => (string) config('juridico.aviso_app')];
        if ($a['erro'] !== null || $a['paciente'] === null) {
            return Inertia::render(self::PAGINA, $base + ['erro' => $a['erro'] ?? 'indisponivel']);
        }
        $paciente = $a['paciente'];
        $podeEscolher = $a['plano'] !== null;
        $escopos = (array) config('juridico.escopos');

        return Inertia::render(self::PAGINA, $base + [
            'erro' => null,
            'finalidade' => (string) config('juridico.finalidade'),
            'escopos' => $this->opcoes('juridico.escopos'),
            'pode_escolher' => $podeEscolher,
            'advogados' => $podeEscolher ? $this->app->advogados((int) $paciente->business_id) : [],
            // Só as ativas: quem pode ver o caso agora. As revogadas seguem no registro (jr_autorizacoes e jr_acessos).
            'autorizacoes' => $this->app->autorizacoes($paciente)->filter(fn (Autorizacao $x) => $x->ativa())->map(fn (Autorizacao $x) => [
                'id' => (int) $x->id,
                'advogado_id' => (int) $x->advogado_id,
                'advogado' => $x->advogado->nome(),
                'oab' => $x->advogado->oab(),
                'escopo' => array_values(array_map(fn ($k) => (string) ($escopos[$k] ?? $k), (array) $x->escopo)),
                'concedida_em' => $x->concedida_em->toDateString(),
            ])->values()->all(),
        ]);
    }

    /** 201 autorizou · 422 validação (inclusive o mesmo advogado já autorizado) · 404 advogado fora da associação. */
    public function store(Request $request, string $token): JsonResponse
    {
        $a = $this->app->abrir($request, $token);
        if ($a['erro'] !== null || $a['paciente'] === null || $a['plano'] === null) {
            return $this->bloqueio($a['erro']);
        }
        $dados = $request->validate([
            'advogado_id' => ['required', 'integer'],
            'escopo' => ['required', 'array', 'min:1'],
            'escopo.*' => ['string', Rule::in(array_keys((array) config('juridico.escopos')))],
            // O associado não precisa classificar o caso: sem tipo, nasce `outro` e o advogado ajusta depois.
            'tipo' => ['nullable', Rule::in(array_keys((array) config('juridico.tipos_caso')))],
        ], [
            'escopo.required' => 'Marque pelo menos uma parte que o advogado pode ver.',
        ]);
        $plano = $a['plano'];
        $advogado = $this->app->advogadoOuFalha((int) $plano->business_id, (int) $dados['advogado_id']);
        $autorizacao = $this->autorizacoes->concederPeloAssociado($plano, $advogado, array_values($dados['escopo']), (string) ($dados['tipo'] ?? 'outro'));

        return response()->json(['ok' => true, 'id' => (int) $autorizacao->id], 201);
    }

    /** 200 revogou · 422 já revogada · 404 autorização de outro associado ou de outra empresa. */
    public function revogar(Request $request, string $token, int $id): JsonResponse
    {
        $a = $this->app->abrir($request, $token);
        if ($a['erro'] !== null || $a['paciente'] === null) {
            return $this->bloqueio($a['erro']);
        }
        $autorizacao = $this->app->autorizacaoOuFalha($a['paciente'], $id);
        $this->autorizacoes->revogarPeloAssociado($autorizacao);

        return response()->json(['ok' => true]);
    }

    private function bloqueio(?string $erro): JsonResponse
    {
        $erro ??= 'indisponivel';

        return response()->json(['erro' => $erro], $erro === 'link_invalido' ? 404 : 403);
    }

    /** @return list<array{valor: string, rotulo: string}> */
    private function opcoes(string $chave): array
    {
        return collect((array) config($chave))->map(fn ($r, $k) => ['valor' => (string) $k, 'rotulo' => (string) $r])->values()->all();
    }
}
