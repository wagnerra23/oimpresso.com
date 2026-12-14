<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\NucleoPaciente\Contracts\AlcanceDosPacientes;
use Modules\NucleoPaciente\Entities\Paciente;

/**
 * Lista "Pacientes" da SAÚDE (ADR 0466 item 5 · ADR 0485 D1): o cadastro único do NucleoPaciente,
 * com quem tem ficha em qualquer profissão. Cada linha abre o Dossiê (LinhaCuidado, ADR 0485 D2).
 *
 * Quem vê quem é a regra do Dossiê, entregue pelo contrato {@see AlcanceDosPacientes}: com a
 * carteira, todos os pacientes da empresa; sem ela, só os de planos em que a pessoa está na equipe.
 * Sem o contrato ligado ou fora do alcance, 404 (o mesmo para outra empresa, ADR 0093).
 */
class PacientesController extends Controller
{
    public const SITUACOES = ['ativos', 'bloqueados', 'todos'];

    public function index(Request $request): Response
    {
        $biz = (int) $request->session()->get('user.business_id');
        $alcance = $this->alcance();
        abort_if($alcance === null || $biz <= 0 || ! $alcance->liberado($request->user(), $biz), 404);

        $q = mb_substr(trim((string) $request->query('q', '')), 0, 80);
        $situacao = in_array($request->query('situacao'), self::SITUACOES, true) ? (string) $request->query('situacao') : 'ativos';

        return Inertia::render('NucleoPaciente/Pacientes/Index', [
            'filtros' => ['q' => $q, 'situacao' => $situacao],
            'paginator' => Inertia::defer(fn () => $this->listar($request, $alcance, $biz, $q, $situacao)),
        ]);
    }

    /** @return array<string, mixed> */
    private function listar(Request $request, AlcanceDosPacientes $alcance, int $biz, string $q, string $situacao): array
    {
        $query = Paciente::query()->where('np_pacientes.business_id', $biz)
            ->with('contact:id,name,mobile')
            ->when($situacao === 'ativos', static fn ($w) => $w->whereNull('blocked_at'))
            ->when($situacao === 'bloqueados', static fn ($w) => $w->whereNotNull('blocked_at'))
            ->when($q !== '', static fn ($w) => $w->whereHas('contact', static fn ($c) => $c
                ->where('name', 'like', '%'.addcslashes($q, '%_\\').'%')));

        $pagina = $alcance->restringir($query, $request->user())
            ->orderBy('id', 'desc')
            ->paginate(25)
            ->withQueryString();

        $pagina->through(fn (Paciente $p) => [
            'id' => (int) $p->id,
            'nome' => (string) ($p->contact->name ?? 'Paciente #'.$p->id),
            'celular' => $p->contact?->mobile,
            'situacao' => $p->estaBloqueado() ? 'bloqueado' : 'ativo',
            'desde' => $p->created_at?->toDateString(),
            'href' => $alcance->endereco((int) $p->id),
        ]);

        return $pagina->toArray();
    }

    private function alcance(): ?AlcanceDosPacientes
    {
        return app()->bound(AlcanceDosPacientes::class) ? app(AlcanceDosPacientes::class) : null;
    }
}
