<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Http\Controllers;

use App\Scopes\NotasDaLoja;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\ComunicacaoVisual\Services\AgendaInstalacao;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;
use Modules\ComunicacaoVisual\Services\RoteiroDaVisita;

/**
 * AgendaController — TELA da agenda de instalação (US-COMVIS-007 · UC-FLX-21).
 *
 *   GET /comunicacao-visual/agenda?semana=AAAA-MM-DD → ComunicacaoVisual/Agenda (semana × equipe)
 *
 * A tela só LÊ por aqui. Agendar continua no POST da API (InstalacaoController@agendar), que é quem
 * recusa sem janela — a tela mostra a recusa, não a reimplementa.
 *
 * Props:
 *   - semana        segunda-feira da semana exibida (AAAA-MM-DD) · eager, é parâmetro de UI
 *   - equipe        users da empresa (user_type=user) · eager: lista curta, o formulário precisa dela
 *                   no 1º paint, e deferida a grade nasceria sem linhas
 *   - os            OS da empresa ainda abertas (sem concluída/cancelada), pelo prazo prometido
 *                   (o que vence antes em cima, UC-CVPRZ-05) · eager pelo mesmo motivo
 *   - instalacoes   AgendaInstalacao::listar da semana · Inertia::defer (é a query da janela)
 *   - visitas       visitas técnicas da semana, que também ocupam a pessoa (UC-CVAG-09) · Inertia::defer
 *   - podeAgendar   comvis.os.update_status (ou superadmin) — o POST confere de novo
 *
 * Tier 0 (ADR 0093): business_id vem da sessão; toda query filtra explícito.
 */
class AgendaController extends Controller
{
    public function __construct(private readonly AgendaInstalacao $agenda) {}

    public function index(Request $request, RecursosDaGrafica $recursos): Response
    {
        $user = auth()->user();
        $superadmin = $user !== null && $user->can('superadmin');
        if (! $superadmin && ! ($user?->can('comvis.os.view') || $user?->can('comvis.os.update_status'))) {
            abort(403, 'Sem permissão na agenda de instalação (comvis.os.view ou comvis.os.update_status).');
        }

        $businessId = (int) (session('user.business_id') ?? session('business.id'));
        $semana = self::segundaDaSemana($request->query('semana'));
        $fimSemana = $semana->copy()->addDays(7);

        $equipe = DB::table('users')
            ->where('business_id', $businessId)
            ->where('user_type', 'user')
            ->whereNull('deleted_at')
            ->orderBy('first_name')->orderBy('last_name')
            ->get(['id', 'first_name', 'last_name'])
            ->map(fn ($u) => ['id' => (int) $u->id, 'nome' => trim($u->first_name.' '.$u->last_name)])
            ->values();

        $os = DB::table('comvis_os as o')->tap(fn ($q) => NotasDaLoja::limitar($q, 'comvis_os', 'o'))
            ->leftJoin('comvis_orcamentos as q', fn ($j) => $j->on('q.id', '=', 'o.orcamento_id')->on('q.business_id', '=', 'o.business_id'))
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'q.contato_id')->on('c.business_id', '=', 'q.business_id'))
            ->where('o.business_id', $businessId)
            ->whereNull('o.deleted_at')
            ->whereNotIn('o.status_etapa', ['concluida', 'cancelada'])
            // UC-CVPRZ-05: a OS com o prazo prometido mais perto vem primeiro; sem prazo no fim.
            ->orderByRaw('o.data_prazo IS NULL')->orderBy('o.data_prazo')
            ->orderByDesc('o.id')
            ->limit(200)
            ->get(['o.id', 'o.numero', 'o.status_etapa', 'o.data_prazo', 'c.name as cliente'])
            ->map(fn ($o) => [
                'id' => (int) $o->id, 'numero' => $o->numero, 'etapa' => $o->status_etapa, 'cliente' => $o->cliente,
                'prazo' => $o->data_prazo ? Carbon::parse($o->data_prazo)->toDateString() : null,
            ])
            ->values();

        // UC-CVOSF-05: a ficha da OS manda para cá com `?os={id}` e o formulário já abre com ela escolhida.
        // Só vale OS aberta desta empresa (a da lista acima); outra qualquer é ignorada.
        $osPedida = (int) $request->query('os', 0);
        $osInicial = $os->contains(fn ($o) => $o['id'] === $osPedida) ? (string) $osPedida : '';

        return Inertia::render('ComunicacaoVisual/Agenda', [
            'bizName' => session('business.name', 'oimpresso'),
            'semana' => $semana->toDateString(),
            'equipe' => $equipe,
            'os' => $os,
            'osInicial' => $osInicial,
            'instalacoes' => Inertia::defer(fn () => $this->agenda->listar($businessId, $semana, $fimSemana)),
            'visitas' => Inertia::defer(fn () => $recursos->ligado($businessId, 'visitas') || $recursos->ligado($businessId, 'manutencao') ? self::visitas($businessId, $semana, $fimSemana) : []),
            'podeAgendar' => $superadmin || (bool) $user?->can('comvis.os.update_status'),
            'comExigencias' => $recursos->ligado($businessId, 'equipe_de_rua') || $recursos->ligado($businessId, 'treinamentos'), // US-COMVIS-064
        ]);
    }

    /** @return list<array{id: int, inicio: string, fim: string, pessoa: int, cliente: string|null, manutencao: bool}> */
    private static function visitas(int $businessId, Carbon $de, Carbon $ate): array
    {
        return DB::table('comvis_visitas as v')->tap(fn ($q) => NotasDaLoja::limitarOrcamentos($q, 'v.orcamento_id', $businessId))->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'v.contato_id')->on('c.business_id', '=', 'v.business_id'))->where('v.business_id', $businessId)->whereIn('v.status', ['agendada', 'feita'])
            ->where('v.inicio', '<', $ate)->where('v.fim', '>', $de)->orderBy('v.inicio')->get(['v.id', 'v.inicio', 'v.fim', 'v.tecnico_id', 'v.tipo', 'c.name as cliente'])
            ->map(fn ($v) => ['id' => (int) $v->id, 'inicio' => Carbon::parse($v->inicio)->toIso8601String(), 'fim' => Carbon::parse($v->fim)->toIso8601String(), 'pessoa' => (int) $v->tecnico_id, 'cliente' => $v->cliente, 'manutencao' => $v->tipo === RoteiroDaVisita::MANUTENCAO])->values()->all();
    }

    /** Segunda-feira da semana da data pedida; data inválida ou ausente cai na semana de hoje. */
    private static function segundaDaSemana(mixed $semana): Carbon
    {
        try {
            $base = is_string($semana) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $semana) ? Carbon::parse($semana) : Carbon::now();
        } catch (\Throwable) {
            $base = Carbon::now();
        }

        return $base->startOfWeek(Carbon::MONDAY)->startOfDay();
    }
}
