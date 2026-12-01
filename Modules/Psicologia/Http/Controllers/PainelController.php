<?php

namespace Modules\Psicologia\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\Psicologia\Entities\Autorizacao;
use Modules\Psicologia\Entities\Psicologo;
use Modules\Psicologia\Entities\Registro;
use Modules\Psicologia\Services\PacientesDoPsicologo;
use Modules\Psicologia\Services\PsicologiaAcesso;
use Modules\Psicologia\Services\RegistroDeAcesso;

/**
 * Painel do psicólogo (US-PSI-001 · PT-01): o perfil CRP e os pacientes dele — os planos do
 * LinhaCuidado em que está na equipe como psicólogo e os pacientes cujos registros outro autor
 * liberou para ele. Quem abre o módulo sem perfil CRP vê só o formulário do perfil.
 */
class PainelController extends Controller
{
    public function __construct(
        private readonly PsicologiaAcesso $acesso,
        private readonly PacientesDoPsicologo $pacientes,
    ) {}

    public function index(Request $request): Response
    {
        $psi = $this->acesso->psicologo($request->user());

        return Inertia::render('Psicologia/Index', [
            'perfil' => $psi === null ? null : ['crp' => $psi->crp, 'uf' => $psi->uf, 'nome' => $psi->nome()],
            'casos' => $psi === null ? [] : $this->casos($request, $psi),
        ]);
    }

    public function perfil(Request $request): RedirectResponse
    {
        $dados = $request->validate([
            'crp' => ['required', 'string', 'regex:/^\d{2}\/\d{3,6}$/'],
            'uf' => ['required', 'string', 'size:2', 'alpha'],
        ], [
            'crp.regex' => 'Use o formato da carteira do CRP: região/número, ex.: 12/34567.',
        ]);
        $biz = (int) $request->session()->get('user.business_id');
        $uid = (int) $request->user()->getAuthIdentifier();

        Psicologo::query()->updateOrCreate(
            ['business_id' => $biz, 'user_id' => $uid],
            ['crp' => $dados['crp'], 'uf' => strtoupper($dados['uf']), 'ativo' => true]
        );
        app(RegistroDeAcesso::class)->registrar($biz, $request->user(), 'perfil_salvo');

        return back()->with('success', 'Perfil CRP salvo.');
    }

    /** @return list<array<string, mixed>> */
    private function casos(Request $request, Psicologo $psi): array
    {
        $daEquipe = $this->acesso->planosDaEquipe($request->user())->latest('id')->limit(200)->get();
        $pacientesLiberados = Autorizacao::query()->vigentes()->where('psicologo_id', $psi->id)->pluck('paciente_id')->unique()->all();
        $liberados = $pacientesLiberados === [] ? collect() : Plano::query()->whereIn('paciente_id', $pacientesLiberados)
            ->whereNotIn('id', $daEquipe->pluck('id'))->latest('id')->get()->unique('paciente_id');
        $planos = $daEquipe->concat($liberados);
        $nomes = $this->pacientes->nomes($planos->pluck('paciente_id')->map(static fn ($v) => (int) $v)->all());
        // Só datas e contagem dos registros que ele mesmo pode ler — nada de conteúdo na lista.
        $ultimos = Registro::query()->where('autor_id', $psi->id)->whereIn('paciente_id', $planos->pluck('paciente_id'))
            ->selectRaw('paciente_id, max(atendido_em) as ultimo, count(*) as total')->groupBy('paciente_id')->toBase()->get()->keyBy('paciente_id');

        return $planos->map(fn (Plano $p) => [
            'plano_id' => (int) $p->id,
            'paciente' => $nomes[$p->paciente_id] ?? 'Paciente #'.$p->paciente_id,
            'titulo' => $p->titulo,
            'situacao' => $p->situacao,
            'vinculo' => $daEquipe->contains('id', $p->id) ? 'equipe' : 'autorizado',
            'meus_registros' => (int) ($ultimos[$p->paciente_id]->total ?? 0),
            'ultimo_atendimento' => isset($ultimos[$p->paciente_id]) ? substr((string) $ultimos[$p->paciente_id]->ultimo, 0, 10) : null,
        ])->values()->all();
    }
}