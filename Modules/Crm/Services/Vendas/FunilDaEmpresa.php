<?php

declare(strict_types=1);

namespace Modules\Crm\Services\Vendas;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\Crm\Entities\Deal;

/**
 * Funis e etapas da empresa (US-CRM-101). Com `funis_proprios` desligada, vale um funil só, com as seis
 * etapas de `Deal::STAGES`. Ganho e Perdido existem em todo funil e não mudam: é por eles que a venda fecha.
 */
final class FunilDaEmpresa
{
    public const CAMPOS = ['contact_id' => 'cliente', 'valor_estimado' => 'valor', 'data_fechamento_prevista' => 'previsão de fechamento', 'qualificacao' => 'perguntas do ramo', 'pessoa_decide' => 'quem decide'];

    public const USOS = ['venda' => 'Venda nova', 'migracao' => 'Migração', 'cliente' => 'Quem já é cliente'];

    private const ROTULOS = ['lead' => 'Lead', 'qualificacao' => 'Qualificado', 'proposta' => 'Proposta', 'negociacao' => 'Negociação', 'ganho' => 'Ganho', 'perdido' => 'Perdido'];

    public function __construct(private readonly RecursosDeVendas $recursos) {}

    /** @return list<array{id: int|null, nome: string, uso: string, etapas: list<array<string, mixed>>}> */
    public function funis(int $businessId): array
    {
        $linhas = $this->recursos->ligado($businessId, 'funis_proprios')
            ? DB::table('crm_funis')->where('business_id', $businessId)->where('ativo', true)->orderBy('ordem')->orderBy('id')->get() : collect();
        $proprios = $linhas->map(fn ($f) => ['id' => (int) $f->id, 'nome' => (string) $f->nome, 'uso' => (string) $f->uso,
            'etapas' => $this->completar((array) json_decode((string) $f->etapas, true))])->all();

        return [['id' => null, 'nome' => 'Vendas', 'uso' => 'venda', 'etapas' => $this->padrao()], ...$proprios];
    }

    /** @return list<array<string, mixed>> */
    public function etapas(int $businessId, ?int $funilId): array
    {
        if ($funilId !== null) {
            foreach ($this->funis($businessId) as $f) {
                if ($f['id'] === $funilId) {
                    return $f['etapas'];
                }
            }
        }

        return $this->padrao();
    }

    /** @return array<string, mixed>|null */
    public function etapa(int $businessId, ?int $funilId, string $id): ?array
    {
        return collect($this->etapas($businessId, $funilId))->firstWhere('id', $id);
    }

    /**
     * @param  list<array<string, mixed>>  $etapas  só as abertas; Ganho e Perdido entram sozinhas
     */
    public function salvar(int $businessId, ?int $id, string $nome, string $uso, array $etapas): int
    {
        $nome = mb_substr(trim($nome), 0, 80);
        if ($nome === '' || ! isset(self::USOS[$uso])) {
            throw new \DomainException('Dê um nome ao funil e diga para que ele serve.');
        }
        $limpas = [];
        foreach ($etapas as $e) {
            $rotulo = mb_substr(trim((string) ($e['rotulo'] ?? '')), 0, 40);
            if ($rotulo === '') {
                throw new \DomainException('Toda etapa precisa de nome.');
            }
            $chave = Str::slug((string) (($e['id'] ?? '') ?: $rotulo), '_');
            if (in_array($chave, ['ganho', 'perdido'], true) || isset($limpas[$chave])) {
                throw new \DomainException("A etapa “{$rotulo}” está repetida ou usa um nome reservado.");
            }
            $chance = (float) ($e['chance'] ?? 0);
            if ($chance < 0 || $chance > 100) {
                throw new \DomainException('A chance de fechar vai de 0 a 100.');
            }
            $limpas[$chave] = ['id' => mb_substr($chave, 0, 40), 'rotulo' => $rotulo, 'chance' => round($chance, 2), 'prazo_dias' => max(0, min(365, (int) ($e['prazo_dias'] ?? 0))),
                'obrigatorios' => array_values(array_intersect((array) ($e['obrigatorios'] ?? []), array_keys(self::CAMPOS)))];
        }
        if ($limpas === []) {
            throw new \DomainException('O funil precisa de ao menos uma etapa.');
        }

        return DB::transaction(function () use ($businessId, $id, $nome, $uso, $limpas) {
            if ($id === null) {
                return (int) DB::table('crm_funis')->insertGetId(['business_id' => $businessId, 'nome' => $nome, 'uso' => $uso, 'etapas' => json_encode(array_values($limpas), JSON_UNESCAPED_UNICODE),
                    'ordem' => DB::table('crm_funis')->where('business_id', $businessId)->count() + 1, 'created_at' => now(), 'updated_at' => now()]);
            }
            abort_unless(DB::table('crm_funis')->where('business_id', $businessId)->where('id', $id)->lockForUpdate()->exists(), 404);
            $orfa = DB::table('crm_deals')->where('business_id', $businessId)->where('funil_id', $id)->whereNull('deleted_at')
                ->whereNotIn('stage', [...array_keys($limpas), 'ganho', 'perdido'])->value('stage');
            if ($orfa !== null) {
                throw new \DomainException('Há negócios numa etapa que você tirou. Mova-os antes.');
            }
            DB::table('crm_funis')->where('business_id', $businessId)->where('id', $id)
                ->update(['nome' => $nome, 'uso' => $uso, 'etapas' => json_encode(array_values($limpas), JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);

            return $id;
        });
    }

    /** Funil com negócio aberto não some da tela. */
    public function encerrar(int $businessId, int $id): void
    {
        $abertos = DB::table('crm_deals')->where('business_id', $businessId)->where('funil_id', $id)->whereNull('deleted_at')->whereNotIn('stage', ['ganho', 'perdido'])->count();
        if ($abertos > 0) {
            throw new \DomainException("Este funil tem {$abertos} negócio(s) em aberto.");
        }
        abort_unless(DB::table('crm_funis')->where('business_id', $businessId)->where('id', $id)->update(['ativo' => false, 'updated_at' => now()]) > 0, 404);
    }

    /**
     * Soma por etapa e previsão até a data, com a chance que a empresa definiu.
     *
     * @return array{por_etapa: array<string, array{count: int, valor_total: float, valor_ponderado: float}>, previsao_mes: float}
     */
    public function resumo(int $businessId, ?int $funilId, Carbon $ate, ?array $donos): array
    {
        $etapas = $this->etapas($businessId, $funilId);
        $linhas = $this->negocios($businessId, $funilId, $donos)->groupBy('stage')
            ->selectRaw('stage, COUNT(*) as quantos, COALESCE(SUM(valor_estimado), 0) as total, COALESCE(SUM(CASE WHEN data_fechamento_prevista <= ? THEN valor_estimado ELSE 0 END), 0) as no_prazo', [$ate->toDateString()])
            ->get()->keyBy('stage');
        $saida = [];
        $previsao = 0.0;
        $soma = ['count' => 0, 'valor_total' => 0.0, 'valor_ponderado' => 0.0];
        foreach ($etapas as $e) {
            $l = $linhas->get($e['id']);
            $r = ['count' => (int) ($l->quantos ?? 0), 'valor_total' => round((float) ($l->total ?? 0), 2), 'valor_ponderado' => round((float) ($l->total ?? 0) * $e['probabilidade'], 2)];
            $saida[$e['id']] = $r;
            foreach ($soma as $k => $v) {
                $soma[$k] = round($v + $r[$k], 2);
            }
            if (! $e['terminal']) {
                $previsao += (float) ($l->no_prazo ?? 0) * $e['probabilidade'];
            }
        }
        $saida['totais'] = ['count' => (int) $soma['count'], 'valor_total' => $soma['valor_total'], 'valor_ponderado' => $soma['valor_ponderado']];

        return ['por_etapa' => $saida, 'previsao_mes' => round($previsao, 2)];
    }

    /** @param list<int>|null $donos nulo = todos */
    public function negocios(int $businessId, ?int $funilId, ?array $donos): Builder
    {
        return DB::table('crm_deals')->where('crm_deals.business_id', $businessId)->whereNull('crm_deals.deleted_at')
            ->when($funilId === null, fn ($q) => $q->whereNull('crm_deals.funil_id'), fn ($q) => $q->where('crm_deals.funil_id', $funilId))
            ->when($donos !== null, fn ($q) => $q->whereIn('crm_deals.owner_user_id', $donos ?: [0]));
    }

    /** A busca do funil, por título ou cliente: a mesma no quadro e na planilha. `c` é a junção com contacts. */
    public function buscar(Builder $q, string $termo, string $negocio): Builder
    {
        $como = '%'.$termo.'%';

        return $q->where(fn ($w) => $w->where("{$negocio}.titulo", 'like', $como)
            ->orWhere('c.name', 'like', $como)
            ->orWhere('c.supplier_business_name', 'like', $como));
    }

    /** @return list<array<string, mixed>> */
    private function padrao(): array
    {
        return array_map(fn (string $s) => ['id' => $s, 'rotulo' => self::ROTULOS[$s], 'probabilidade' => Deal::PROBABILIDADES_DEFAULT[$s],
            'terminal' => in_array($s, ['ganho', 'perdido'], true), 'prazo_dias' => ['lead' => 2, 'qualificacao' => 7, 'proposta' => 7, 'negociacao' => 10][$s] ?? 0, 'obrigatorios' => []], Deal::STAGES);
    }

    /** @return list<array<string, mixed>> */
    private function completar(array $etapas): array
    {
        $abertas = array_map(fn ($e) => ['id' => (string) $e['id'], 'rotulo' => (string) $e['rotulo'], 'probabilidade' => round(((float) $e['chance']) / 100, 4), 'terminal' => false,
            'prazo_dias' => (int) ($e['prazo_dias'] ?? 0), 'obrigatorios' => (array) ($e['obrigatorios'] ?? [])], array_values($etapas));

        return [...$abertas, ...array_slice($this->padrao(), -2)];
    }
}
