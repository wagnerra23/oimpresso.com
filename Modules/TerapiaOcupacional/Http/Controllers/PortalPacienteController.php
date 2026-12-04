<?php

namespace Modules\TerapiaOcupacional\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Fisio\Services\Whatsapp\EnvioWhatsappFisio;
use Modules\TerapiaOcupacional\Entities\PacingRegistro;
use Modules\TerapiaOcupacional\Entities\TermoEvento;
use Modules\TerapiaOcupacional\Services\Pacing\DiarioDePacing;
use Modules\TerapiaOcupacional\Services\Pacing\PainelDePacing;
use Modules\TerapiaOcupacional\Services\Portal\PortalDaTo;
use Modules\TerapiaOcupacional\Services\Telessaude\TermosDeTelessaude;

/**
 * Tela da TO no app do paciente (`/terapia-ocupacional/p/{token}` · US-TO-004/005): o termo de telessaúde
 * para aceitar ou revogar e o diário de pacing (energia, dor e blocos por período do dia). O diário só abre\n * com o termo aceito cobrindo a telessaúde assíncrona.
 *
 * Mesmos portões do portal do Fisio ({@see PortalDaTo}). Sem login, sem sessão de empresa: o business
 * vem do token. Antes do PIN, nada clínico aparece; a tela manda de volta ao portal.
 */
class PortalPacienteController extends Controller
{
    public function __construct(
        private readonly PortalDaTo $portal,
        private readonly TermosDeTelessaude $termos,
        private readonly DiarioDePacing $diario,
        private readonly PainelDePacing $painel,
    ) {}

    public function show(Request $request, string $token): Response
    {
        $a = $this->portal->abrir($request, $token);
        $base = ['token' => $token, 'portal' => '/paciente/'.rawurlencode($token)];
        if ($a['erro'] !== null || $a['plano'] === null || $a['paciente'] === null) {
            return Inertia::render('TerapiaOcupacional/Public/Diario', $base + ['erro' => $a['erro'] ?? 'indisponivel']);
        }
        $plano = $a['plano'];
        $hoje = $this->hoje((int) $plano->business_id);

        return Inertia::render('TerapiaOcupacional/Public/Diario', $base + [
            'erro' => null,
            'hoje' => $hoje->toDateString(),
            'termo' => $this->painel->termo($plano),
            'pacing' => $this->painel->painel($plano, 7, $hoje),
            'lancamentos' => $this->painel->lancamentosDoDia($plano, $hoje),
        ]);
    }

    public function termo(Request $request, string $token): JsonResponse
    {
        $a = $this->portal->abrir($request, $token);
        if ($a['erro'] !== null || $a['plano'] === null) {
            return response()->json(['erro' => $a['erro'] ?? 'indisponivel'], $a['erro'] === 'link_invalido' ? 404 : 403);
        }
        $dados = $request->validate([
            'acao' => ['required', Rule::in(['aceitar', 'revogar'])],
            'nome' => ['required', 'string', 'min:3', 'max:120'],
            'papel' => ['required', Rule::in(TermoEvento::PAPEIS)],
        ]);
        $termo = $this->termos->doPlano((int) $a['plano']->business_id, (int) $a['plano']->id);
        if ($termo === null) {
            return response()->json(['erro' => 'sem_termo'], 409);
        }
        $situacao = $termo->situacao();
        if (($dados['acao'] === 'aceitar' && $situacao === 'aceito') || ($dados['acao'] === 'revogar' && $situacao !== 'aceito')) {
            return response()->json(['erro' => 'situacao_invalida', 'situacao' => $situacao], 409);
        }
        $this->termos->registrarEvento($termo, $dados['acao'] === 'aceitar' ? 'aceite' : 'revogacao', $dados['nome'], $dados['papel'], $request);

        return response()->json(['ok' => true, 'situacao' => $dados['acao'] === 'aceitar' ? 'aceito' : 'revogado'], 201);
    }

    public function lancar(Request $request, string $token): JsonResponse
    {
        $a = $this->portal->abrir($request, $token);
        if ($a['erro'] !== null || $a['plano'] === null || $a['paciente'] === null) {
            return response()->json(['erro' => $a['erro'] ?? 'indisponivel'], $a['erro'] === 'link_invalido' ? 404 : 403);
        }
        // O diário é telemonitoramento assíncrono: exige o termo da TO aceito cobrindo essa modalidade (Res. COFFITO 619/2025, art. 1º, II).
        if ($this->termos->vigentePara((int) $a['plano']->business_id, (int) $a['plano']->id, 'tele_assincrona') === null) {
            return response()->json(['erro' => 'termo_pendente'], 403);
        }
        $hoje = $this->hoje((int) $a['plano']->business_id);
        $max = (int) config('terapiaocupacional.pacing.cota_maxima', 24);
        $dados = $request->validate([
            'dia' => ['required', 'date', 'after_or_equal:'.$hoje->copy()->subDay()->toDateString(), 'before_or_equal:'.$hoje->toDateString()],
            'periodo' => ['required', Rule::in(PacingRegistro::periodos())],
            'energia' => ['required', 'integer', 'between:0,10'],
            'dor' => ['required', 'integer', 'between:0,10'],
            'blocos' => ['required', 'integer', 'between:0,'.$max],
            'nota' => ['nullable', 'string', 'max:280'],
        ], [
            'dia.after_or_equal' => 'Dá para lançar o dia de hoje ou o de ontem.',
            'dia.before_or_equal' => 'Não dá para lançar um dia que ainda não chegou.',
        ]);
        $alerta = $this->diario->lancar($a['paciente'], (int) $a['plano']->id, Carbon::parse($dados['dia']), $dados['periodo'], [
            'energia' => (int) $dados['energia'], 'dor' => (int) $dados['dor'], 'blocos' => (int) $dados['blocos'], 'nota' => $dados['nota'] ?? null,
        ]);

        return response()->json(['ok' => true, 'alerta' => $alerta !== null], 201);
    }

    /** Dia civil da clínica (fuso do business), o mesmo do portal do Fisio. */
    private function hoje(int $businessId): Carbon
    {
        return Carbon::parse(app(EnvioWhatsappFisio::class)->hoje($businessId))->startOfDay();
    }
}