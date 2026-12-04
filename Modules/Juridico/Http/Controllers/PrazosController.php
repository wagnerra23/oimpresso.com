<?php

namespace Modules\Juridico\Http\Controllers;

use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Modules\Juridico\Entities\Prazo;
use Modules\Juridico\Services\AvisoDePrazo;
use Modules\Juridico\Services\CalculadoraDePrazo;
use Modules\Juridico\Services\JuridicoAcesso;
use Modules\Juridico\Services\RegistroDeAcesso;

/**
 * Prazos do caso (US-JURIDICO-005). O vencimento é calculado no servidor pela contagem do tipo (processual em
 * dias úteis, administrativo em dias corridos); o advogado confere feriado local e suspensões. Marcado para avisar
 * o associado, o prazo passa pela porta {@see AvisoDePrazo} (US-JURIDICO-007).
 */
class PrazosController extends Controller
{
    public function __construct(
        private readonly JuridicoAcesso $acesso,
        private readonly CalculadoraDePrazo $calculadora,
        private readonly RegistroDeAcesso $registro,
        private readonly AvisoDePrazo $avisos,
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
            'avisar_associado' => ['sometimes', 'boolean'],
            'o_que_levar' => ['nullable', 'string', 'max:160'],
        ]);
        $avisar = (bool) ($dados['avisar_associado'] ?? false);
        $levar = $avisar && isset($dados['o_que_levar']) && trim((string) $dados['o_que_levar']) !== '' ? trim((string) $dados['o_que_levar']) : null;
        $contagem = (string) config("juridico.tipos_prazo.{$dados['tipo']}.contagem");
        $vence = $this->calculadora->vencimento(CarbonImmutable::parse($dados['inicio']), (int) $dados['dias'], $contagem);

        $prazo = Prazo::query()->create([
            'business_id' => $caso->business_id,
            'caso_id' => $caso->id,
            'tipo' => $dados['tipo'],
            'descricao' => trim($dados['descricao']),
            'inicio' => $dados['inicio'],
            'dias' => (int) $dados['dias'],
            'contagem' => $contagem,
            'vence_em' => $vence->toDateString(),
            'avisar_associado' => $avisar,
            'o_que_levar' => $levar,
            'created_by' => (int) $user->getAuthIdentifier(),
        ]);
        $this->registro->doCaso($caso, $user, 'prazo_criado', ['prazo_id' => $prazo->id, 'avisar_associado' => $avisar]);
        // US-JURIDICO-007: o 1º aviso sai ao registrar; a porta decide (pedido do associado, chave, contrato).
        $aviso = $avisar ? $this->avisos->avisar($prazo, 'registro') : ['enviado' => false, 'motivo' => null];

        $msg = 'Prazo criado: vence em '.$vence->format('d/m/Y').'. Confira feriado local e suspensões.';
        if ($avisar) {
            $msg .= $aviso['enviado'] ? ' O associado foi avisado pelo WhatsApp.' : ' O associado não foi avisado agora (sem o pedido dele ou aviso desligado).';
        }

        return back()->with('status', ['success' => true, 'msg' => $msg]);
    }

    public function cumprir(Request $request, int $id, int $prazo): RedirectResponse
    {
        $user = $request->user();
        $caso = $this->acesso->casoDeTrabalhoOuFalha($id, $user);
        $p = Prazo::query()->where('business_id', $caso->business_id)->where('caso_id', $caso->id)->findOrFail($prazo);
        if ($p->cumprido_em === null) {
            $p->forceFill(['cumprido_em' => now(), 'cumprido_por' => (int) $user->getAuthIdentifier()])->save();
            $this->registro->doCaso($caso, $user, 'prazo_cumprido', ['prazo_id' => $p->id]);
        }

        return back()->with('status', ['success' => true, 'msg' => 'Prazo marcado como cumprido.']);
    }
}
