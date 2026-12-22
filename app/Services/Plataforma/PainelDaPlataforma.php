<?php

declare(strict_types=1);

namespace App\Services\Plataforma;

use App\Services\Espaco\EspacoDaEmpresa;
use App\Services\Support\SupportAccessService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O que a PLATAFORMA vê (PR U2 · ADR 0464/0469 · ADR 0474 D9): só agregado. Contagens de empresas,
 * de associados e de uso das clínicas, nunca nome de paciente nem dado clínico — as consultas abaixo
 * só fazem COUNT sobre colunas de id, data e situação. A lista de clientes mostra o NOME DA EMPRESA
 * (o cliente da plataforma) e números; nenhuma pessoa atendida aparece.
 *
 * Um teste lê este arquivo e falha se uma coluna de nome de pessoa, contato, evolução ou nota entrar.
 */
final class PainelDaPlataforma
{
    public function __construct(
        private readonly EspacoDaEmpresa $espacos,
        private readonly SupportAccessService $suporte,
    ) {}

    /** @return array<string, mixed> */
    public function resumo(?Carbon $hoje = null): array
    {
        $hoje ??= now();
        // SUPERADMIN: agregado da plataforma — só COUNT, de todas as empresas-cliente (ADR 0469). O tipo de
        // cada empresa sai do MESMO espaço que decide o menu e a aba Clientes, e a operadora fica fora
        // (como em Clientes): o Painel e a lista nunca discordam. Vale para TODO número daqui, inclusive
        // uso e semanas: cadastro feito na operadora não é uso de cliente.
        $operadora = $this->suporte->operatorBusinessId();
        $ids = DB::table('business')->where('id', '!=', $operadora)->pluck('id');
        $empresas = $ids->count();
        $associacoes = 0;
        $clinicas = 0;
        foreach ($ids as $id) {
            $tipo = $this->espacos->chave((int) $id);
            $associacoes += $tipo === 'associacao' ? 1 : 0;
            $clinicas += $tipo === 'clinica' ? 1 : 0;
        }

        $semanas = [];
        for ($i = 7; $i >= 0; $i--) {
            $ini = $hoje->copy()->startOfWeek()->subWeeks($i);
            $semanas[] = [
                'semana' => $ini->toDateString(),
                'empresas_novas' => (int) DB::table('business')->where('id', '!=', $operadora)->whereBetween('created_at', [$ini, $ini->copy()->endOfWeek()])->count(),
            ];
        }

        return [
            'empresas' => ['total' => $empresas, 'associacoes' => $associacoes, 'clinicas' => $clinicas,
                'outras' => max(0, $empresas - $associacoes - $clinicas)],
            'associados' => [
                'ativos' => Schema::hasTable('assoc_associadas') ? (int) DB::table('assoc_associadas')->where('business_id', '!=', $operadora)->where('situacao', 'ativa')->count() : 0,
            ],
            'clinicas' => [
                'atendimentos_30d' => Schema::hasTable('clinica_atendimentos')
                    ? (int) DB::table('clinica_atendimentos')->where('business_id', '!=', $operadora)->where('atendido_em', '>=', $hoje->copy()->subDays(30)->toDateString())->count() : 0,
                'consultas_30d' => Schema::hasTable('clinica_consultas')
                    ? (int) DB::table('clinica_consultas')->where('business_id', '!=', $operadora)->where('situacao', 'marcada')->where('inicio', '>=', $hoje->copy()->subDays(30))->count() : 0,
                'convites_aceitos' => Schema::hasTable('np_convites_profissional')
                    ? (int) DB::table('np_convites_profissional')->where('business_id', '!=', $operadora)->whereNotNull('usado_em')->count() : 0,
            ],
            'semanas' => $semanas,
        ];
    }

    /**
     * Clientes da plataforma: a empresa, o tipo (pelo mesmo espaço que decide o menu), quando nasceu e
     * QUANTAS pessoas ela cuida — o número, nunca quem. A empresa OPERADORA (a própria plataforma) não é
     * cliente e fica fora: o "Entrar com registro" de cada linha leva ao Suporte, que nunca entra nela
     * (ADR 0305) — link que daria 403 não aparece.
     *
     * @return array{clientes: list<array{id: int, nome: string, tipo: string, criada_em: string|null, pessoas: int|null}>, total: int, pagina: int, paginas: int}
     */
    public function clientes(string $busca = '', int $pagina = 1, int $porPagina = 25): array
    {
        $q = DB::table('business')->where('id', '!=', $this->suporte->operatorBusinessId())->when($busca !== '', fn ($w) => $w->where('name', 'like', '%'.str_replace(['%', '_'], ['\%', '\_'], $busca).'%'));
        $total = (int) (clone $q)->count();
        $paginas = max(1, (int) ceil($total / $porPagina));
        $pagina = min(max(1, $pagina), $paginas);
        $linhas = $q->orderByDesc('id')->forPage($pagina, $porPagina)->get(['id', 'name', 'created_at']);

        $ids = $linhas->pluck('id')->map(fn ($id) => (int) $id)->all();
        $associados = Schema::hasTable('assoc_associadas')
            ? DB::table('assoc_associadas')->whereIn('business_id', $ids)->where('situacao', 'ativa')->groupBy('business_id')
                ->select('business_id', DB::raw('COUNT(*) as n'))->pluck('n', 'business_id') : collect();
        $pacientes = DB::table('contacts')->whereIn('business_id', $ids)->whereIn('type', ['customer', 'both'])->where('is_default', 0)
            ->whereNull('deleted_at')->groupBy('business_id')->select('business_id', DB::raw('COUNT(*) as n'))->pluck('n', 'business_id');

        $clientes = $linhas->map(function ($b) use ($associados, $pacientes) {
            $tipo = $this->espacos->chave((int) $b->id) ?? 'empresa';

            return [
                'id' => (int) $b->id,
                'nome' => (string) $b->name,
                'tipo' => $tipo,
                'criada_em' => $b->created_at !== null ? substr((string) $b->created_at, 0, 10) : null,
                'pessoas' => match ($tipo) {
                    'associacao' => (int) ($associados[$b->id] ?? 0),
                    'clinica' => (int) ($pacientes[$b->id] ?? 0),
                    default => null,
                },
            ];
        })->values()->all();

        return ['clientes' => $clientes, 'total' => $total, 'pagina' => $pagina, 'paginas' => $paginas];
    }
}
