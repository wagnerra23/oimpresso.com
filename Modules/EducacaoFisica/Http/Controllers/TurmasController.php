<?php

namespace Modules\EducacaoFisica\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;
use Modules\EducacaoFisica\Entities\Matricula;
use Modules\EducacaoFisica\Entities\Presenca;
use Modules\EducacaoFisica\Entities\Turma;
use Modules\EducacaoFisica\Services\EducacaoFisicaAcesso;
use Modules\EducacaoFisica\Services\Turmas;
use Modules\Fisio\Services\PortalTokenService;
use Modules\Fisio\Services\SessaoDoPortal;

/**
 * Turmas, vagas, lista de espera e check-in por QR Code (US-EF-005).
 *
 * O QR é uma URL assinada pela aula, gerada só dentro da janela (15 min antes até o fim) e que
 * vence no fim da aula. O paciente a abre pelo app do Fisio: o check-in confere o token do portal
 * e o PIN pelo serviço do dono (Fisio) e grava a presença só se ele está ativo na turma.
 */
class TurmasController extends Controller
{
    public function __construct(private readonly EducacaoFisicaAcesso $acesso, private readonly Turmas $turmas) {}

    public function criar(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'nome' => ['required', 'string', 'max:80'],
            'modalidade' => ['required', Rule::in(array_keys((array) config('educacaofisica.modalidades')))],
            'dia_semana' => ['required', 'integer', 'between:1,7'],
            'horario' => ['required', 'date_format:H:i'],
            'duracao_min' => ['required', 'integer', 'between:15,180'],
            'vagas' => ['required', 'integer', 'between:1,100'],
        ]);
        Turma::query()->create($dados + ['business_id' => (int) $request->session()->get('user.business_id'), 'criada_por' => (int) $request->user()->getAuthIdentifier()]);

        return back()->with('success', 'Turma criada.');
    }

    public function matricular(Request $request, int $id): RedirectResponse
    {
        $user = $request->user();
        $plano = $this->acesso->planoOuFalha($id, $user);
        abort_unless($this->acesso->podePrescrever($plano, $user), 403, 'Só profissional com conselho conferido na equipe matricula.');
        $turma = Turma::query()->where('business_id', $plano->business_id)->where('ativa', true)->findOrFail((int) $request->validate(['turma_id' => ['required', 'integer']])['turma_id']);
        $m = $this->turmas->matricular($turma, $plano);

        return back()->with('success', $m->situacao === Matricula::ATIVA ? 'Paciente matriculado na turma.' : 'Turma cheia: paciente na lista de espera.');
    }

    public function sair(Request $request, int $id, int $matricula): RedirectResponse
    {
        $user = $request->user();
        $plano = $this->acesso->planoOuFalha($id, $user);
        abort_unless($this->acesso->podePrescrever($plano, $user), 403);
        $m = Matricula::query()->where('business_id', $plano->business_id)->where('plano_id', $plano->id)->where('situacao', '!=', Matricula::SAIU)->findOrFail($matricula);
        $this->turmas->sair($m);

        return back()->with('success', 'Paciente saiu da turma; a vaga foi para o primeiro da espera, se houver.');
    }

    /** QR da aula de agora: só dentro da janela; vence no fim da aula. */
    public function qr(Request $request, int $turma): JsonResponse
    {
        $t = Turma::query()->where('business_id', (int) $request->session()->get('user.business_id'))->where('ativa', true)->findOrFail($turma);
        $janela = $t->janela(now()->startOfDay());
        if ($janela === null || now()->lt($janela[0]) || now()->gt($janela[1])) {
            return response()->json(['erro' => 'fora_da_janela'], 422);
        }
        $url = URL::temporarySignedRoute('educacaofisica.aulas.checkin', $janela[1], ['turma' => $t->id, 'aula' => now()->toDateString()]);

        return response()->json(['url' => $url, 'valido_ate' => $janela[1]->toIso8601String()]);
    }

    /** Check-in pelo app do paciente (rota pública assinada). */
    public function checkin(Request $request, int $turma, string $aula): JsonResponse
    {
        $linha = app(PortalTokenService::class)->resolver((string) $request->input('portal'));
        if ($linha === null || ! app(SessaoDoPortal::class)->pinAceito($request, $linha)) {
            return response()->json(['erro' => 'portal_invalido'], 403);
        }
        abort_unless($aula === now()->toDateString(), 422);
        $biz = (int) $linha->business_id;
        // SUPERADMIN: rota pública sem sessão; filtra pelo business que veio assinado no token do portal.
        $t = Turma::withoutGlobalScopes()->where('business_id', $biz)->where('ativa', true)->findOrFail($turma);
        // SUPERADMIN: idem.
        $m = Matricula::withoutGlobalScopes()->where('business_id', $biz)->where('turma_id', $t->id)
            ->where('paciente_id', (int) $linha->patient_id)->where('situacao', Matricula::ATIVA)->first();
        if ($m === null) {
            return response()->json(['erro' => 'nao_matriculado'], 404);
        }
        // SUPERADMIN: idem.
        $p = Presenca::withoutGlobalScopes()->firstOrCreate(['matricula_id' => $m->id, 'aula_em' => $aula], ['business_id' => $biz, 'turma_id' => $t->id, 'via' => 'qr']);

        return response()->json(['ok' => true, 'turma' => $t->nome], $p->wasRecentlyCreated ? 201 : 200);
    }
}
