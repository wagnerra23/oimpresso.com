<?php

namespace Modules\Juridico\Http\Controllers;

use App\Tenancy\ContextoEmpresa;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Juridico\Entities\Autorizacao;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\PedidoAviso;
use Modules\Juridico\Services\Autorizacoes;
use Modules\Juridico\Services\AvisosDePrazo;
use Modules\Juridico\Services\Portal\PortalDoAssociado;
use Modules\Juridico\Services\RegistroDeAcesso;

/**
 * "Meu advogado" no app do paciente (`/juridico/p/{token}` · US-JURIDICO-011 e US-JURIDICO-007).
 *
 * O próprio associado escolhe o advogado, marca o que ele pode ver e revoga — sem intermediário, com as mesmas
 * regras de {@see Autorizacoes}. A lista é a da associação, em ordem alfabética, só nome e OAB; a tela lembra que
 * ele pode levar o dossiê a quem quiser. Ele também pede (ou cancela) o aviso das datas pelo WhatsApp.
 *
 * Mesmos portões do app ({@see PortalDoAssociado}). Sem login, sem sessão de empresa: o business vem do token e as
 * gravações rodam com ele como empresa do contexto (ADR 0093). Antes do PIN nada aparece.
 */
class PortalAssociadoController extends Controller
{
    public function __construct(
        private readonly PortalDoAssociado $portal,
        private readonly Autorizacoes $autorizacoes,
        private readonly AvisosDePrazo $avisos,
        private readonly RegistroDeAcesso $registro,
    ) {}

    public function show(Request $request, string $token): Response
    {
        $a = $this->portal->abrir($request, $token);
        $base = ['token' => $token, 'portal' => '/fisio/p/'.rawurlencode($token)];
        if ($a['erro'] !== null || $a['plano'] === null) {
            return Inertia::render('Juridico/Public/MeuAdvogado', $base + ['erro' => $a['erro'] ?? 'indisponivel']);
        }
        $plano = $a['plano'];
        $biz = (int) $plano->business_id;
        // SUPERADMIN: app do paciente sem sessão — empresa e plano do token (ADR 0093).
        $autorizacoes = Autorizacao::withoutGlobalScopes()
            ->with(['advogado' => fn ($q) => $q->withoutGlobalScopes()->with('usuario'), 'caso' => fn ($q) => $q->withoutGlobalScopes()])
            ->where('business_id', $biz)->where('plano_id', (int) $plano->id)->orderByDesc('id')->get();

        return Inertia::render('Juridico/Public/MeuAdvogado', $base + [
            'erro' => null,
            'aviso' => (string) config('juridico.aviso_app'),
            'aviso_oab' => (string) config('juridico.aviso_oab'),
            'finalidade' => (string) config('juridico.finalidade'),
            'escopos' => $this->opcoes('juridico.escopos'),
            'tipos' => $this->opcoes('juridico.tipos_caso'),
            'advogados' => $this->portal->advogados($biz),
            'autorizacoes' => $autorizacoes->map(fn (Autorizacao $x) => [
                'id' => (int) $x->id,
                'advogado' => $x->advogado->nome(),
                'oab' => $x->advogado->oab(),
                'escopo' => (array) $x->escopo,
                'concedida_em' => $x->concedida_em->toDateString(),
                'revogada_em' => $x->revogada_em?->toDateString(),
                'pelo_associado' => $x->peloAssociado(),
                'aviso_pedido' => $x->ativa() && $x->caso !== null && $this->avisos->pedido($x->caso),
            ])->values()->all(),
        ]);
    }

    public function autorizar(Request $request, string $token): JsonResponse
    {
        $a = $this->portal->abrir($request, $token);
        if ($a['erro'] !== null || $a['plano'] === null) {
            return $this->negado($a['erro']);
        }
        $dados = $request->validate([
            'advogado_id' => ['required', 'integer'],
            'escopo' => ['required', 'array', 'min:1'],
            'escopo.*' => ['string', Rule::in(array_keys((array) config('juridico.escopos')))],
            'tipo' => ['required', Rule::in(array_keys((array) config('juridico.tipos_caso')))],
            'confirmo' => ['accepted'],
        ], [
            'escopo.required' => 'Marque ao menos uma parte que o advogado pode ver.',
            'confirmo.accepted' => 'Confirme que a escolha é sua.',
        ]);
        $plano = $a['plano'];
        app(ContextoEmpresa::class)->comEmpresa((int) $plano->business_id, function () use ($plano, $dados) {
            $advogado = $this->portal->advogadoOuFalha((int) $plano->business_id, (int) $dados['advogado_id']);
            $this->autorizacoes->concederPeloAssociado($plano, $advogado, array_values($dados['escopo']), $dados['tipo']);
        });

        return response()->json(['ok' => true], 201);
    }

    public function revogar(Request $request, string $token, int $id): JsonResponse
    {
        $a = $this->portal->abrir($request, $token);
        if ($a['erro'] !== null || $a['plano'] === null) {
            return $this->negado($a['erro']);
        }
        $dados = $request->validate(['motivo' => ['nullable', 'string', 'max:255']]);
        $plano = $a['plano'];
        app(ContextoEmpresa::class)->comEmpresa((int) $plano->business_id, function () use ($plano, $id, $dados) {
            $this->autorizacoes->revogarPeloAssociado($this->portal->autorizacaoOuFalha($plano, $id), $dados['motivo'] ?? null);
        });

        return response()->json(['ok' => true]);
    }

    /** Pede ou cancela o aviso das datas pelo WhatsApp para o caso desta autorização (US-JURIDICO-007). */
    public function aviso(Request $request, string $token, int $id): JsonResponse
    {
        $a = $this->portal->abrir($request, $token);
        if ($a['erro'] !== null || $a['plano'] === null) {
            return $this->negado($a['erro']);
        }
        $dados = $request->validate(['quero' => ['required', 'boolean']]);
        $plano = $a['plano'];
        $biz = (int) $plano->business_id;
        $autorizacao = $this->portal->autorizacaoOuFalha($plano, $id);
        // SUPERADMIN: idem — o caso da autorização, na empresa do token.
        $caso = Caso::withoutGlobalScopes()->where('business_id', $biz)->where('autorizacao_id', (int) $autorizacao->id)->first();
        if (! $autorizacao->ativa() || $caso === null) {
            return response()->json(['erro' => 'autorizacao_revogada'], 409);
        }
        app(ContextoEmpresa::class)->comEmpresa($biz, function () use ($caso, $biz, $dados) {
            // SUPERADMIN: idem.
            $ativo = PedidoAviso::withoutGlobalScopes()->ativos()->where('business_id', $biz)->where('caso_id', (int) $caso->id)->first();
            if ($dados['quero'] && $ativo === null) {
                PedidoAviso::query()->create(['business_id' => $biz, 'caso_id' => $caso->id, 'paciente_id' => $caso->paciente_id, 'pedido_em' => now()]);
                $this->registro->doCaso($caso, null, 'aviso_pedido', ['por' => 'associado']);
            } elseif (! $dados['quero'] && $ativo !== null) {
                $ativo->forceFill(['cancelado_em' => now()])->save();
                $this->registro->doCaso($caso, null, 'aviso_cancelado', ['por' => 'associado']);
            }
        });

        return response()->json(['ok' => true, 'aviso_pedido' => (bool) $dados['quero']]);
    }

    private function negado(?string $erro): JsonResponse
    {
        return response()->json(['erro' => $erro ?? 'indisponivel'], $erro === 'link_invalido' ? 404 : 403);
    }

    /** @return list<array{valor: string, rotulo: string}> */
    private function opcoes(string $chave): array
    {
        return collect((array) config($chave))->map(fn ($r, $k) => ['valor' => (string) $k, 'rotulo' => (string) $r])->values()->all();
    }
}
