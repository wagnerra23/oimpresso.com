<?php

namespace Modules\Auditoria\Services;

use App\Observers\ActivityCauserKindObserver;
use App\PurchaseLine;
use App\Services\Acesso\ContasDaPessoa;
use App\Services\Estoque\CustoSoParaQuemVe;
use App\Transaction;
use App\TransactionPayment;
use App\User;
use App\Util\OtelHelper;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Spatie\Activitylog\Models\Activity;

/**
 * AuditEntryService — listagem/filtragem thin de activity_log.
 *
 * Extrai lógica de listing/filter do AuditoriaController pra reuso e teste
 * isolado. Pareado com Modules/Governance/AuditDrillDownService (Wave H).
 *
 * Tier 0 IRREVOGÁVEL: TODA query scoped por business_id ([ADR 0093]).
 * Whitelist de filtros restrita a colunas INDEXADAS (subject_type/event/causer_kind)
 * — SPEC §Riscos: properties é TEXT, JSON_EXTRACT só em diff individual.
 *
 * NÃO toca RevertService (compliance crítica — whitelist UNREVERTIBLE).
 *
 * Refs: ADR 0127 + ADR 0093 + SPEC US-AUDIT-007/009/010
 */
class AuditEntryService
{
    private const TITULO = 'Modules\\Financeiro\\Models\\Titulo';

    /**
     * Filtros aceitos (subset whitelist — colunas indexadas).
     */
    private const ALLOWED_FILTERS = ['causer_kind', 'subject_type', 'subject_id', 'event', 'causer_id', 'period_start', 'period_end'];

    /**
     * Lista paginada multi-tenant scoped.
     *
     * @param  int  $businessId  Tier 0 obrigatório
     * @param  array<string,mixed>  $filters  subset de ALLOWED_FILTERS
     * @param  int|null  $perPage  default config('auditoria.page_size', 50)
     */
    public function list(int $businessId, array $filters = [], ?int $perPage = null): LengthAwarePaginator
    {
        // D9.a OTel: span de listing (hot-path AuditoriaController paginação).
        // Zero-cost quando otel.enabled=false. Attributes apenas counts e flags (sem PII).
        return OtelHelper::spanBiz('auditoria.entry.list', function () use ($businessId, $filters, $perPage) {
            $query = $this->filtrada($businessId, $filters);

            $pagina = $query
                ->orderByDesc('id')
                ->paginate($perPage ?? (int) config('auditoria.page_size', 50));

            $this->anexarRotuloDoAutor($businessId, $pagina);
            $this->semPrecoDeCompra($businessId, $pagina->items());

            return $pagina;
        }, [
            'module'        => 'Auditoria',
            'filters_count' => count(array_intersect_key($filters, array_flip(self::ALLOWED_FILTERS))),
        ]);
    }

    /**
     * Linhas da trilha para planilha, da mais nova para a mais antiga, com o mesmo filtro da tela.
     *
     * @param  array<string,mixed>  $filters
     * @return iterable<int, array<int, string>>
     */
    public function linhas(int $businessId, array $filters, int $limite): iterable
    {
        foreach ($this->filtrada($businessId, $filters)->lazyByIdDesc(500, 'id')->take($limite)->chunk(500) as $bloco) {
            $pagina = new \Illuminate\Pagination\LengthAwarePaginator($bloco->values()->all(), $limite, 500);
            $this->anexarRotuloDoAutor($businessId, $pagina);
            foreach ($pagina->items() as $a) {
                yield [(string) $a->created_at, (string) $a->getAttribute('causer_label'), (string) $a->event, (string) $a->description,
                    class_basename((string) $a->subject_type), (string) $a->subject_id];
            }
        }
    }

    /** Quem aparece na trilha da empresa, para o filtro "Por". @return array<int, array{id: int, nome: string}> */
    public function autores(int $businessId): array
    {
        return User::withTrashed()->where('business_id', $businessId)->where('user_type', 'user')->orderBy('first_name')
            ->get(['id', 'first_name', 'last_name', 'username'])
            ->map(fn (User $u) => ['id' => (int) $u->id, 'nome' => trim($u->first_name.' '.$u->last_name) ?: (string) $u->username])->all();
    }

    /**
     * @param  array<string,mixed>  $filters
     * @return Builder<Activity>
     */
    private function filtrada(int $businessId, array $filters): Builder
    {
        $query = $this->baseQuery($businessId);
        foreach (self::ALLOWED_FILTERS as $key) {
            $valor = $filters[$key] ?? null;
            if (! is_scalar($valor) || trim((string) $valor) === '') {
                continue;
            }
            match ($key) {
                // A tela diz "IA"; o banco grava `agent`.
                'causer_kind' => $query->where('causer_kind', $valor === 'ia' ? 'agent' : $valor),
                'causer_id' => $query->where('causer_type', User::class)->where('causer_id', (int) $valor),
                'subject_id' => $query->where('subject_id', (int) $valor),
                'period_start' => $this->dia($valor) && $query->where('created_at', '>=', $this->dia($valor).' 00:00:00'),
                'period_end' => $this->dia($valor) && $query->where('created_at', '<=', $this->dia($valor).' 23:59:59'),
                // "Transaction" acha App\Transaction; o nome completo segue pela coluna indexada.
                'subject_type' => str_contains((string) $valor, '\\')
                    ? $query->where('subject_type', $valor)
                    : $query->where('subject_type', 'like', '%\\\\'.addcslashes((string) $valor, '%_\\')),
                default => $query->where($key, $valor),
            };
        }

        return $query;
    }

    /**
     * O antes e o depois de um produto ou de uma compra trazem o preço de compra: em branco para quem não o vê (regra
     * `custo_so_para_quem_ve`, UC-EST-94). Só na resposta; a trilha gravada não muda.
     *
     * @param  array<int, Activity>  $linhas
     */
    private function semPrecoDeCompra(int $businessId, array $linhas): void
    {
        $regra = app(CustoSoParaQuemVe::class);
        if ($linhas === [] || $regra->ve($businessId)) {
            return;
        }
        $total = $regra->veTotal($businessId) ? [] : $this->valoresDeCompra($businessId, $linhas);
        foreach ($linhas as $a) {
            $a->setAttribute('properties', collect((array) CustoSoParaQuemVe::tirar($a->properties, [...CustoSoParaQuemVe::CAMPOS, ...($a->subject_type === PurchaseLine::class ? ['item_tax'] : []), ...($total[(int) $a->id] ?? [])])));
        }
    }

    /**
     * O total da compra aparece no documento, no pagamento dele e na conta a pagar.
     *
     * @param  array<int, Activity>  $linhas
     * @return array<int, list<string>> id da linha => campos que dizem o total
     */
    private function valoresDeCompra(int $businessId, array $linhas): array
    {
        $ids = fn (string $tipo) => collect($linhas)->where('subject_type', $tipo)->pluck('subject_id')->all();
        // Documento apagado não diz mais o tipo, e conta de outra loja não é da pessoa (US-FIN-102): na dúvida, o total não vai.
        $livres = [
            Transaction::class => Transaction::where('business_id', $businessId)->whereIn('id', $ids(Transaction::class))->whereNotIn('type', CustoSoParaQuemVe::DOCUMENTOS)->pluck('id'),
            TransactionPayment::class => DB::table('transaction_payments as p')->leftJoin('transactions as t', 't.id', '=', 'p.transaction_id')->where('p.business_id', $businessId)->whereIn('p.id', $ids(TransactionPayment::class))
                ->where(fn ($q) => $q->whereNull('t.type')->orWhereNotIn('t.type', CustoSoParaQuemVe::DOCUMENTOS))->pluck('p.id'),
            self::TITULO => $ids(self::TITULO) === [] ? collect() : ContasDaPessoa::limitar(DB::table('fin_titulos')->where('business_id', $businessId)->whereIn('id', $ids(self::TITULO))->where('tipo', 'receber'), $businessId)->pluck('id'),
        ];
        $campos = [Transaction::class => CustoSoParaQuemVe::TOTAIS, TransactionPayment::class => ['amount'], self::TITULO => ['valor_total', 'valor_aberto']];
        $saida = [];
        foreach ($linhas as $a) {
            if (isset($campos[$a->subject_type]) && ! $livres[$a->subject_type]->contains((int) $a->subject_id)) {
                $saida[(int) $a->id] = $campos[$a->subject_type];
            }
        }

        return $saida;
    }

    private function dia(mixed $valor): ?string
    {
        return preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $valor) === 1 ? (string) $valor : null;
    }

    /**
     * Carrega entry individual (raise 404 se não existir / cross-tenant).
     */
    public function find(int $businessId, int $activityId): Activity
    {
        return OtelHelper::spanBiz('auditoria.entry.find', function () use ($businessId, $activityId) {
            /** @var Activity $activity */
            $activity = $this->baseQuery($businessId)->where('id', $activityId)->firstOrFail();
            $activity->setAttribute('feito_por', ActivityCauserKindObserver::feitoPor($activity));
            $this->semPrecoDeCompra($businessId, [$activity]);

            return $activity;
        }, [
            'module'      => 'Auditoria',
            'activity_id' => $activityId,
        ]);
    }

    /**
     * Mesmo escopo de find(), para a carga deferida da tela de detalhe.
     *
     * Devolve null em vez de lançar: o 404 de um partial reload não é resposta Inertia, então a
     * prop nunca chegaria, o <Deferred> ficaria no esqueleto e o core abriria o diálogo de erro.
     * Com null a tela sai do esqueleto e mostra o estado de "não encontrada".
     */
    public function findOrNull(int $businessId, int $activityId): ?Activity
    {
        try {
            return $this->find($businessId, $activityId);
        } catch (ModelNotFoundException) {
            return null;
        }
    }

    /**
     * Subset de filtros aceitos (pra Controller passar pro Inertia preserve).
     *
     * @param  array<string,mixed>  $raw
     * @return array<string,mixed>
     */
    public function normalizeFilters(array $raw): array
    {
        return array_intersect_key($raw, array_flip(self::ALLOWED_FILTERS));
    }

    /**
     * Preenche `causer_label` (coluna "Por" da lista) em cada linha da página.
     *
     * Uma única consulta de nomes por página, só de usuários da empresa da trilha: quem é de
     * outra empresa aparece pelo id, sem o nome. Não usa o relacionamento `causer` porque ele
     * entraria inteiro no payload da tela, com e-mail e demais campos do usuário.
     */
    private function anexarRotuloDoAutor(int $businessId, LengthAwarePaginator $pagina): void
    {
        $ids = collect($pagina->items())
            ->filter(fn (Activity $a) => $a->causer_type === User::class && $a->causer_id)
            ->pluck('causer_id')
            ->unique()
            ->values();

        // withTrashed: quem saiu da empresa continua sendo o autor do que fez.
        $nomes = $ids->isEmpty()
            ? collect()
            : User::withTrashed()
                ->where('business_id', $businessId)
                ->whereIn('id', $ids)
                ->get(['id', 'first_name', 'last_name'])
                ->mapWithKeys(fn (User $u) => [$u->id => $u->nome_exibicao]);

        foreach ($pagina->items() as $activity) {
            $nome = $activity->causer_type === User::class ? $nomes->get($activity->causer_id) : null;
            $activity->setAttribute('causer_label', $this->rotuloDoAutor($activity, $nome));
        }
    }

    private function rotuloDoAutor(Activity $activity, ?string $nome): string
    {
        // Coluna própria do activity_log, fora do docblock do model do Spatie.
        $origem = $activity->getAttribute('causer_kind');

        if (! $activity->causer_id) {
            return match ($origem) {
                'agent' => 'IA',
                'api'   => 'API',
                default => 'Sistema',
            };
        }

        $autor = $nome ?: (($activity->causer_type === User::class ? 'Usuário' : class_basename((string) $activity->causer_type)).' #'.$activity->causer_id);

        // Suporte na conta do usuário: aparece quem fez, e na conta de quem.
        $porQuem = ActivityCauserKindObserver::feitoPor($activity);
        if ($porQuem !== null) {
            return "Suporte · {$porQuem}, na conta de {$autor}";
        }

        return $origem === 'agent' ? 'IA · '.$autor : $autor;
    }

    /**
     * Query base com Tier 0 enforcement.
     */
    private function baseQuery(int $businessId): Builder
    {
        return Activity::query()->where('activity_log.business_id', $businessId);
    }
}
