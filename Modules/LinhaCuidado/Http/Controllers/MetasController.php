<?php

namespace Modules\LinhaCuidado\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\Meta;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso;
use Modules\LinhaCuidado\Services\RegistroDeAcesso;

/**
 * Metas do plano (FHIR Goal · US-LC-004 · ADR 0461 D3). Toda meta tem um profissional da
 * equipe como responsável, prazo e situação. O profissional cria e atualiza as dele; o
 * coordenador e quem tem `linhacuidado.editar` cuidam de todas.
 */
class MetasController extends Controller
{
    public function __construct(
        private readonly LinhaCuidadoAcesso $acesso,
        private readonly RegistroDeAcesso $log,
    ) {}

    public function store(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        $plano = $this->acesso->planoOuFalha($id, $user);
        $dados = $request->validate([
            'descricao' => ['required', 'string', 'max:255'],
            'prazo' => ['required', 'date', 'after_or_equal:'.$plano->inicio->toDateString()],
            'responsavel_id' => ['required', 'integer'],
        ], [
            'prazo.after_or_equal' => 'O prazo não pode ser antes do início do plano.',
        ]);
        $responsavel = $this->responsavelOuErro($plano->id, (int) $dados['responsavel_id']);
        abort_unless($this->acesso->podeCriarMeta($plano, $user, $responsavel), 403);

        $meta = Meta::query()->create([
            'business_id' => $plano->business_id,
            'plano_id' => $plano->id,
            'responsavel_id' => $responsavel->id,
            'descricao' => $dados['descricao'],
            'prazo' => $dados['prazo'],
            'situacao' => 'proposta',
            'created_by' => (int) $user->getAuthIdentifier(),
        ]);
        $this->log->registrar($plano, $user, 'meta_criada', ['meta_id' => $meta->id]);

        return back()->with('success', 'Meta incluída no plano.');
    }

    public function update(Request $request, int $id, int $meta): RedirectResponse
    {
        $user = $request->user();
        $plano = $this->acesso->planoOuFalha($id, $user);
        // business_id explícito além do HasBusinessScope (Tier 0 · ADR 0093).
        $m = Meta::query()->where('business_id', $plano->business_id)->where('plano_id', $plano->id)->whereKey($meta)->firstOrFail();
        abort_unless($this->acesso->podeAlterarMeta($m, $plano, $user), 403);
        $gere = $this->acesso->podeGerirEquipe($plano, $user);

        $dados = $request->validate([
            'situacao' => ['required', Rule::in(array_keys(Meta::SITUACOES))],
            'prazo' => ['sometimes', 'required', 'date', 'after_or_equal:'.$plano->inicio->toDateString()],
            'descricao' => ['sometimes', 'required', 'string', 'max:255'],
            'responsavel_id' => ['sometimes', 'required', 'integer'],
        ]);
        if (! $gere) {
            // O responsável atualiza a situação e o prazo da meta dele; trocar dono é de quem gere a equipe.
            unset($dados['responsavel_id']);
        }
        if (isset($dados['responsavel_id'])) {
            $dados['responsavel_id'] = $this->responsavelOuErro($plano->id, (int) $dados['responsavel_id'])->id;
        }
        $m->fill($dados);
        $mudou = array_keys($m->getDirty());
        $m->save();
        if ($mudou !== []) {
            $this->log->registrar($plano, $user, 'meta_alterada', ['meta_id' => $m->id, 'campos' => $mudou]);
        }

        return back()->with('success', 'Meta salva.');
    }

    private function responsavelOuErro(int $planoId, int $membroId): Membro
    {
        $m = Membro::query()->ativos()->where('plano_id', $planoId)->where('tipo', 'profissional')->whereKey($membroId)->first();
        if ($m === null) {
            throw \Illuminate\Validation\ValidationException::withMessages(['responsavel_id' => 'O responsável precisa ser um profissional da equipe.']);
        }

        return $m;
    }
}
