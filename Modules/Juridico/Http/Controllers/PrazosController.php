<?php

namespace Modules\Juridico\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\Juridico\Entities\Prazo;
use Modules\Juridico\Services\CalculadoraDePrazo;
use Modules\Juridico\Services\JuridicoAcesso;
use Modules\Juridico\Services\RegistroDeAcesso;

/**
 * Prazos do caso (US-JURIDICO-005). O vencimento é calculado no servidor pela contagem do tipo (processual em
 * dias úteis, administrativo em dias corridos); o advogado confere feriado local e suspensões. No caso da associação,
 * o prazo marcado como perícia, recurso ou audiência vira aviso ao associado que pediu (US-JURIDICO-007).
 */
class PrazosController extends Controller
{
    public function __construct(
        private readonly JuridicoAcesso $acesso,
        private readonly CalculadoraDePrazo $calculadora,
        private readonly RegistroDeAcesso $registro,
        private readonly \Modules\Juridico\Services\Escritorio\PrazosDoEscritorio $prazos,
        private readonly \Modules\Juridico\Services\Escritorio\EquipeDoEscritorio $equipe,
    ) {}

    public function store(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        $caso = $this->acesso->casoDeTrabalhoOuFalha($id, $user);
        $dados = $request->validate([
            'tipo' => ['required', Rule::in(array_keys((array) config('juridico.tipos_prazo')))],
            'descricao' => ['required', 'string', 'max:160'],
            'inicio' => ['required', 'date_format:Y-m-d'],
            'dias' => ['required', 'integer', 'min:1', 'max:3650'],
            // US-JURIDICO-007: perícia, recurso ou audiência viram aviso ao associado que pediu (só caso da associação).
            'aviso_associado' => ['nullable', Rule::in(array_keys((array) config('juridico.avisos_associado')))],
            'levar' => ['nullable', 'string', 'max:160'],
        ]);
        $aviso = $caso->origem === \Modules\Juridico\Entities\Caso::ORIGEM_ASSOCIACAO ? ($dados['aviso_associado'] ?? null) : null;
        $levar = $aviso !== null ? trim((string) ($dados['levar'] ?? '')) : '';
        $contagem = (string) config("juridico.tipos_prazo.{$dados['tipo']}.contagem");
        $vence = $this->calculadora->vencimento(CarbonImmutable::parse($dados['inicio']), (int) $dados['dias'], $contagem, $this->prazos->feriados((int) $caso->business_id, $this->prazos->tribunalDo($caso)));

        $prazo = Prazo::query()->create([
            'business_id' => $caso->business_id,
            'caso_id' => $caso->id,
            'tipo' => $dados['tipo'],
            'descricao' => trim($dados['descricao']),
            'inicio' => $dados['inicio'],
            'dias' => (int) $dados['dias'],
            'contagem' => $contagem,
            'vence_em' => $vence->toDateString(),
            'aviso_associado' => $aviso,
            'levar' => $levar !== '' ? $levar : null,
            'created_by' => (int) $user->getAuthIdentifier(),
        ]);
        if ($caso->origem === \Modules\Juridico\Entities\Caso::ORIGEM_ESCRITORIO) {
            $prazo->forceFill(['responsavel_id' => $this->equipe->hoje((int) $caso->business_id, $this->equipe->responsavel($caso), null, (int) $caso->contact_id)])->save();
        }
        $this->registro->doCaso($caso, $user, 'prazo_criado', ['prazo_id' => $prazo->id] + ($aviso !== null ? ['aviso_associado' => $aviso] : []));

        return back()->with('status', ['success' => true, 'msg' => 'Prazo criado: vence em '.$vence->format('d/m/Y').'. Confira feriado local e suspensões.']);
    }

    public function cumprir(Request $request, int $id, int $prazo): RedirectResponse
    {
        $user = $request->user();
        $caso = $this->acesso->casoDeTrabalhoOuFalha($id, $user);
        $p = Prazo::query()->where('business_id', $caso->business_id)->where('caso_id', $caso->id)->findOrFail($prazo);
        $request->validate(['protocolo' => ['nullable', 'string', 'max:80'], 'arquivo' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png']], ['arquivo.*' => 'O comprovante é PDF, JPG ou PNG de até 10 MB.']);
        \App\Support\Telas\TelaDeGestao::tentar(fn () => $this->prazos->cumprir($caso, $p, $user, $request->string('protocolo')->trim()->toString() ?: null, $request->file('arquivo')), 'prazo');

        return back()->with('status', ['success' => true, 'msg' => 'Prazo marcado como cumprido.']);
    }

    /** Prazo lançado errado: sai da lista e dos avisos, com o motivo guardado. */
    public function cancelar(Request $request, int $id, int $prazo): RedirectResponse
    {
        $caso = $this->acesso->casoDeTrabalhoOuFalha($id, $request->user());
        $p = Prazo::query()->where('business_id', $caso->business_id)->where('caso_id', $caso->id)->findOrFail($prazo);
        \App\Support\Telas\TelaDeGestao::tentar(fn () => $this->prazos->cancelar($caso, $p, $request->user(), (string) $request->string('motivo')), 'motivo');

        return back()->with('status', ['success' => true, 'msg' => 'Prazo cancelado. O motivo ficou registrado.']);
    }
}
