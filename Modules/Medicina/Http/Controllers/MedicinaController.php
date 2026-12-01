<?php

namespace Modules\Medicina\Http\Controllers;

use App\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\LinhaCuidadoAcesso;
use Modules\Medicina\Entities\Medico;
use Modules\Medicina\Entities\Registro;
use Modules\Medicina\Services\MedicinaAcesso;
use Modules\Medicina\Services\PacienteDoPlano;

/**
 * Entrada do Medicina (US-MED-001/005 · ADR 0461): os pacientes da linha de cuidado no alcance
 * do usuário, com o último registro médico, e — para a gestão — os médicos com CRM.
 *
 * O alcance dos planos é o do LinhaCuidado (carteira × equipe), pela porta que ele oferece
 * ({@see LinhaCuidadoAcesso::restringir()}). Quem não lê prontuário vê a lista sem datas.
 */
class MedicinaController extends Controller
{
    public function __construct(
        private readonly MedicinaAcesso $acesso,
        private readonly LinhaCuidadoAcesso $linha,
        private readonly PacienteDoPlano $pacientes,
    ) {}

    public function index(Request $request): Response
    {
        $user = $request->user();
        $biz = (int) $request->session()->get('user.business_id');
        $eu = $this->acesso->medicoAtivo($user);
        $gere = $this->acesso->podeGerir($user);
        $q = trim((string) $request->query('q', ''));

        return Inertia::render('Medicina/Index', [
            'filtros' => ['q' => $q],
            'eu' => $eu !== null ? $this->medicoParaTela($eu) : null,
            'pode_ler' => $this->acesso->podeLer($user),
            'pode_gerir' => $gere,
            'especialidades' => config('medicina.especialidades'),
            'planos' => Inertia::defer(fn () => $this->listar($request, $q)),
            'medicos' => $gere ? Medico::query()->with('usuario:id,first_name,last_name')->where('business_id', $biz)
                ->orderByDesc('ativo')->orderBy('id')->get()->map(fn (Medico $m) => $this->medicoParaTela($m))->values()->all() : [],
            'usuarios' => $gere ? $this->usuariosDaEmpresa($biz) : [],
        ]);
    }

    /** @return array<string, mixed> */
    private function medicoParaTela(Medico $m): array
    {
        return [
            'id' => $m->id,
            'user_id' => $m->user_id,
            'nome' => $m->nome(),
            'crm' => $m->crm(),
            'especialidade' => Medico::rotuloEspecialidade($m->especialidade),
            'rqe' => $m->rqe,
            'ativo' => $m->ativo,
        ];
    }

    /** @return list<array<string, mixed>> */
    private function listar(Request $request, string $q): array
    {
        $user = $request->user();
        $biz = (int) $request->session()->get('user.business_id');
        $planos = $this->linha->restringir(Plano::query()->where('business_id', $biz), $user)
            ->whereIn('situacao', Plano::ABERTAS)->latest('id')->limit(200)->get();
        $ids = $planos->pluck('id')->map(static fn ($v) => (int) $v)->all();
        $nomes = $this->pacientes->nomes($planos->pluck('paciente_id')->map(static fn ($v) => (int) $v)->all());

        // Data do último registro: só para quem lê o prontuário; nota de psiquiatria só conta para médico.
        $ultimos = [];
        if ($ids !== [] && $this->acesso->podeLer($user)) {
            $consulta = Registro::query()->where('business_id', $biz)->whereIn('plano_id', $ids);
            if (! $this->acesso->podeLerPsiquiatria($user)) {
                $consulta->semPsiquiatria();
            }
            $ultimos = $consulta->groupBy('plano_id')->selectRaw('plano_id, MAX(created_at) as ultimo')
                ->pluck('ultimo', 'plano_id')->all();
        }
        $souMedico = $this->acesso->medicoAtivo($user) !== null;

        return $planos->map(function (Plano $p) use ($nomes, $ultimos, $user, $souMedico) {
            $ultimo = $ultimos[$p->id] ?? null;

            return [
                'id' => $p->id,
                'paciente' => $nomes[$p->paciente_id] ?? 'Paciente #'.$p->paciente_id,
                'titulo' => $p->titulo,
                'situacao' => $p->situacao,
                'medico_da_equipe' => $souMedico && $this->linha->membroDoUsuario($p, $user)?->papel === 'medico',
                'ultimo_registro' => $ultimo !== null ? substr((string) $ultimo, 0, 10) : null,
            ];
        })
            ->filter(fn ($l) => $q === '' || Str::contains(Str::lower($l['paciente'].' '.$l['titulo']), Str::lower($q)))
            ->values()->all();
    }

    /** @return list<array{id: int, nome: string}> */
    private function usuariosDaEmpresa(int $biz): array
    {
        return User::query()->where('business_id', $biz)->where('user_type', 'user')->where('status', 'active')
            ->orderBy('first_name')->get(['id', 'first_name', 'last_name'])
            ->map(fn (User $u) => ['id' => (int) $u->id, 'nome' => trim($u->first_name.' '.$u->last_name)])
            ->values()->all();
    }
}
