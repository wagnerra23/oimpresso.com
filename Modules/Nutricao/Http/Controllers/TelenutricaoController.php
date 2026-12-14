<?php

namespace Modules\Nutricao\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\Nutricao\Entities\PrescricaoSuplemento;
use Modules\Nutricao\Entities\TermoTelenutricao;
use Modules\Nutricao\Services\NutricaoAcesso;

/**
 * Termo de telenutrição e prescrição de suplementos (US-NUT-006). Mesmo alcance do prontuário;
 * registrar o aceite exige CRN (`podeEscrever`), prescrever usa `podePrescrever`. A assinatura
 * ICP-Brasil da prescrição é pela rota única `/assinaturas/nutricao-suplemento/{id}`.
 */
class TelenutricaoController extends Controller
{
    public function __construct(private readonly NutricaoAcesso $acesso) {}

    public function termo(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        $plano = $this->acesso->planoOuFalha($id, $user);
        abort_unless($this->acesso->podeEscrever($plano, $user), 403, 'Só nutricionista com CRN na equipe registra o termo.');
        $dados = $request->validate([
            'aceito_em' => ['required', 'date', 'before_or_equal:today'],
            'forma' => ['required', Rule::in(TermoTelenutricao::FORMAS)],
            'confirmo' => ['accepted'],
        ], ['confirmo.accepted' => 'Confirme que o paciente leu e aceitou este texto do termo.']);

        TermoTelenutricao::query()->create([
            'business_id' => $plano->business_id, 'plano_id' => $plano->id, 'paciente_id' => $plano->paciente_id,
            'versao' => (string) config('nutricao.termo_telenutricao.versao'), 'texto_hash' => TermoTelenutricao::hashAtual(),
            'aceito_em' => $dados['aceito_em'], 'forma' => $dados['forma'], 'autor_id' => (int) $user->getAuthIdentifier(),
        ]);

        return back()->with('success', 'Aceite do termo de telenutrição registrado.');
    }

    public function prescrever(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        $plano = $this->acesso->planoOuFalha($id, $user);
        abort_unless($this->acesso->podePrescrever($plano, $user), 403, 'Só nutricionista com CRN na equipe prescreve suplemento.');
        $dados = $request->validate([
            'prescrito_em' => ['required', 'date', 'before_or_equal:today'],
            'itens' => ['required', 'array', 'min:1', 'max:15'],
            'itens.*.suplemento' => ['required', 'string', 'max:120'],
            'itens.*.composicao' => ['required', 'string', 'max:200'],
            'itens.*.forma' => ['required', 'string', 'max:60'],
            'itens.*.dose' => ['required', 'string', 'max:60'],
            'itens.*.frequencia' => ['required', 'string', 'max:60'],
            'itens.*.duracao' => ['required', 'string', 'max:60'],
            'orientacao' => ['nullable', 'string', 'max:2000'],
        ]);
        $membro = $this->acesso->membro($plano, $user);

        PrescricaoSuplemento::query()->create([
            'business_id' => $plano->business_id, 'plano_id' => $plano->id, 'paciente_id' => $plano->paciente_id,
            'prescrito_em' => $dados['prescrito_em'], 'itens' => array_values($dados['itens']), 'orientacao' => $dados['orientacao'] ?? null,
            'autor_id' => (int) $user->getAuthIdentifier(), 'crn_registro' => (string) $membro?->registro, 'crn_uf' => strtoupper((string) $membro?->uf),
        ]);

        return back()->with('success', 'Prescrição gravada. Assine com ICP-Brasil antes de entregar.');
    }
}
