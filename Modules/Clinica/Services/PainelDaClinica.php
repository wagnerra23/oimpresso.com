<?php

declare(strict_types=1);

namespace Modules\Clinica\Services;

use App\Services\Acesso\ContasDaPessoa;
use App\Services\Funcoes\FuncoesDaEmpresa;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Clinica\Entities\Consulta;

/**
 * Números da clínica: ocupação, faltas, pacientes ativos e abandono, por unidade. Só contagem e
 * agenda: nenhum texto de prontuário passa por aqui, então o gestor vê sem abrir ficha.
 */
final class PainelDaClinica
{
    public function __construct(private readonly FuncoesDaEmpresa $funcoes, private readonly HorariosDaClinica $horarios) {}

    /** @return array{atendidas: int, faltas: int, taxa_falta: ?float, ocupacao: ?float, ativos: int, novos: int, abandono: int, canceladas: int} */
    public function resumo(int $businessId, Carbon $de, Carbon $ate, ?int $unidadeId = null): array
    {
        $base = fn () => DB::table('clinica_consultas')->where('business_id', $businessId)->when($unidadeId !== null, fn ($q) => $q->where('unidade_id', $unidadeId));
        $periodo = [$de->copy()->startOfDay(), $ate->copy()->endOfDay()];
        $por = $base()->whereBetween('inicio', $periodo)->groupBy('situacao')->pluck(DB::raw('COUNT(*)'), 'situacao');
        $atendidas = (int) ($por[Consulta::ATENDIDA] ?? 0);
        $faltas = (int) ($por[Consulta::FALTOU] ?? 0);
        $disponiveis = array_sum($this->horarios->minutosDisponiveis($businessId, $de, $ate, $unidadeId));
        // Só conta na ocupação quem tem horário cadastrado; senão a conta passaria de 100%.
        $comHorario = DB::table('clinica_horarios')->where('business_id', $businessId)->distinct()->pluck('user_id');
        $usados = (int) $base()->whereBetween('inicio', $periodo)->whereIn('situacao', [Consulta::MARCADA, Consulta::ATENDIDA, Consulta::FALTOU])
            ->whereIn('profissional_user_id', $comHorario)->sum('duracao_min');
        $novos = DB::query()->fromSub($base()->where('situacao', Consulta::ATENDIDA)->groupBy('contact_id')->havingRaw('MIN(inicio) between ? and ?', $periodo)->select('contact_id'), 'n')->count();

        return [
            'atendidas' => $atendidas, 'faltas' => $faltas, 'canceladas' => (int) ($por[Consulta::CANCELADA] ?? 0),
            'taxa_falta' => $atendidas + $faltas > 0 ? round($faltas * 100 / ($atendidas + $faltas), 1) : null,
            'ocupacao' => $disponiveis > 0 ? round($usados * 100 / $disponiveis, 1) : null,
            'ativos' => (int) $base()->where('situacao', Consulta::ATENDIDA)->whereBetween('inicio', [$ate->copy()->subDays(60)->startOfDay(), $periodo[1]])->distinct()->count('contact_id'),
            'novos' => $novos,
            'abandono' => $this->sumidos($businessId, $ate, $unidadeId)->count(),
        ];
    }

    /** @return list<array{id: int, nome: string} & array<string, mixed>> os números de cada unidade, lado a lado */
    public function porUnidade(int $businessId, Carbon $de, Carbon $ate): array
    {
        return DB::table('clinica_unidades')->where('business_id', $businessId)->orderBy('nome')->get(['id', 'nome'])
            ->map(fn ($u) => ['id' => (int) $u->id, 'nome' => (string) $u->nome] + $this->resumo($businessId, $de, $ate, (int) $u->id))->values()->all();
    }

    /**
     * Quem vinha e parou: 2 atendimentos ou mais, nenhum nos últimos N dias e nada marcado.
     *
     * @return \Illuminate\Support\Collection<int, \stdClass> contact_id, nome, mobile, ultima e vezes
     */
    public function sumidos(int $businessId, ?Carbon $hoje = null, ?int $unidadeId = null): \Illuminate\Support\Collection
    {
        $hoje = ($hoje ?? now())->copy();
        $dias = (int) $this->funcoes->ajuste($businessId, 'clinica', 'sumidos', 'dias');

        return DB::table('clinica_consultas as c')->join('contacts as p', 'p.id', '=', 'c.contact_id')->where('c.business_id', $businessId)->where('c.situacao', Consulta::ATENDIDA)
            ->when($unidadeId !== null, fn ($q) => $q->where('c.unidade_id', $unidadeId))->whereNull('p.deleted_at')
            ->whereNotExists(fn ($q) => $q->selectRaw('1')->from('clinica_consultas as f')->whereColumn('f.contact_id', 'c.contact_id')->whereColumn('f.business_id', 'c.business_id')
                ->where('f.situacao', Consulta::MARCADA)->where('f.inicio', '>=', $hoje->copy()->startOfDay()))
            ->groupBy('c.contact_id', 'p.name', 'p.mobile')->havingRaw('COUNT(*) >= 2 AND MAX(c.inicio) < ?', [$hoje->copy()->subDays($dias)->startOfDay()])
            ->orderByRaw('MAX(c.inicio) DESC')->get(['c.contact_id', 'p.name as nome', 'p.mobile', DB::raw('MAX(c.inicio) as ultima'), DB::raw('COUNT(*) as vezes')]);
    }

    /** Mensagem para a clínica enviar. Só para quem aceitou receber; nada de saúde no texto. */
    public function mensagemParaSumido(string $nome, string $clinica): string
    {
        return 'Olá, '.Str::before($nome, ' ')."! Aqui é da {$clinica}. Faz um tempo que você não vem. Quer que a gente veja um horário para você? Se preferir não receber mensagens, é só avisar.";
    }

    /** Faltas nos últimos 90 dias e valor em aberto, para a recepção ver na agenda. @param list<int> $contactIds @return array<int, array{faltas: int, deve: float}> */
    public function alertas(int $businessId, array $contactIds): array
    {
        if ($contactIds === []) {
            return [];
        }
        $out = [];
        if ($this->funcoes->ligada($businessId, 'clinica', 'faltas')) {
            $limite = (int) $this->funcoes->ajuste($businessId, 'clinica', 'faltas', 'alerta');
            DB::table('clinica_consultas')->where('business_id', $businessId)->whereIn('contact_id', $contactIds)->where('situacao', Consulta::FALTOU)
                ->where(fn ($q) => $q->whereNull('falta_avisada')->orWhere('falta_avisada', false))->where('inicio', '>=', now()->subDays(90))
                ->groupBy('contact_id')->pluck(DB::raw('COUNT(*)'), 'contact_id')
                ->each(function ($n, $id) use (&$out, $limite) {
                    if ((int) $n >= $limite) {
                        $out[(int) $id] = ['faltas' => (int) $n, 'deve' => 0.0];
                    }
                });
        }
        if ($this->funcoes->ligada($businessId, 'clinica', 'financeiro')) {
            ContasDaPessoa::limitar(DB::table('fin_titulos')->where('business_id', $businessId)->where('tipo', 'receber')->whereIn('cliente_id', $contactIds)->whereNull('deleted_at')
                ->whereIn('status', ['aberto', 'parcial'])->whereDate('vencimento', '<', now()->toDateString())->where('origem_chave', 'like', DesfechoDaConsulta::ORIGEM.':%'), $businessId)
                ->groupBy('cliente_id')->pluck(DB::raw('SUM(valor_aberto)'), 'cliente_id')
                ->each(function ($v, $id) use (&$out) {
                    $out[(int) $id] = ['faltas' => $out[(int) $id]['faltas'] ?? 0, 'deve' => round((float) $v, 2)];
                });
        }

        return $out;
    }
}
