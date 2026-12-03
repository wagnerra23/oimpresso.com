<?php

declare(strict_types=1);

namespace Modules\Captacao\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Modules\Captacao\Contracts\TabelaDePrecosAprovada;
use Modules\Captacao\Entities\Projeto;
use Modules\Captacao\Services\CaptacaoAcesso;
use Modules\Captacao\Services\RubricaDeTecnologia;

/**
 * Modo "pago pelo edital" (E1-08 · ADR 0478). Projeto de outra empresa = 404; a prévia e o incluir
 * exigem `captacao.editar` (403). O corpo só escolhe o plano e a duração: qualquer `valor` enviado é ignorado.
 */
class RubricaTecnologiaController extends Controller
{
    public function __construct(private readonly RubricaDeTecnologia $rubrica, private readonly TabelaDePrecosAprovada $precos) {}

    /** Prévia do orçamento para a tela (mesma conta do incluir). */
    public function previa(Request $request, int $id): JsonResponse
    {
        $p = $this->projeto($request, $id);
        $u = $request->user();
        // UC-CAPTG-13: a prévia é do mesmo portão do incluir (outra empresa já deu 404 acima).
        abort_unless((bool) ($u?->can(CaptacaoAcesso::PERMISSAO_EDITAR) || $u?->can('superadmin')), 403);
        $d = $request->validate(['plano' => ['required', 'string', 'max:30'], 'meses' => ['required', 'integer']]);

        $atual = $this->rubrica->rubricaAtual($p);

        return response()->json([
            'planos' => $this->precos->planos(),
            // A rubrica que já está no plano de trabalho (a tela mostra e não oferece incluir de novo).
            'atual' => $atual === null ? null : ['descricao' => (string) $atual->descricao, 'valor' => round((float) $atual->valor_previsto, 2)],
            'orcamento' => $this->rubrica->orcar((int) $p->business_id, (string) $d['plano'], (int) $d['meses']),
        ]);
    }

    public function incluir(Request $request, int $id): RedirectResponse
    {
        $p = $this->projeto($request, $id);
        $u = $request->user();
        abort_unless((bool) ($u?->can(CaptacaoAcesso::PERMISSAO_EDITAR) || $u?->can('superadmin')), 403);
        $d = $request->validate(['plano' => ['required', 'string', 'max:30'], 'meses' => ['required', 'integer']]);
        $this->rubrica->incluir($p, (string) $d['plano'], (int) $d['meses'], $u);

        return back()->with('success', 'Rubrica de tecnologia incluída no plano de trabalho, com o valor da tabela aprovada.');
    }

    public function proposta(Request $request, int $id): Response
    {
        return $this->rubrica->proposta($this->projeto($request, $id));
    }

    private function projeto(Request $request, int $id): Projeto
    {
        /** @var Projeto $p */
        $p = Projeto::query()->where('business_id', (int) $request->session()->get('user.business_id'))->findOrFail($id);

        return $p;
    }
}
