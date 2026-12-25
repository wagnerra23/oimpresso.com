<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Services;

use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Models\SubscriptionEvent;
use Modules\RecurringBilling\Support\CicloDaAssinatura;

/**
 * US-RB-072 — reajuste pelo índice de cada contrato (IPCA, IGP-M ou percentual combinado), com teto, prévia, segunda
 * aprovação e desfazer. O percentual único para uma lista de assinaturas é a rotina do Financeiro (US-FIN-100).
 *
 * Vale da próxima fatura: a que já saiu não muda. Índice negativo não baixa o valor, a não ser que a pessoa peça.
 * Contrato que não dá para reajustar aparece na prévia com o porquê, e fica de fora da gravação.
 */
final class ReajusteDosContratos
{
    private const INDICES = ['ipca' => 'IPCA', 'igpm' => 'IGP-M', 'fixo' => 'percentual combinado'];

    public function __construct(
        private readonly FuncoesDaMensalidade $funcoes,
        private readonly ContratoDaMensalidade $contratos,
        private readonly ValorDaFatura $valores,
        private readonly IndicesDeReajuste $indices,
    ) {}

    /**
     * @param  list<int>  $ids
     * @return list<array<string, mixed>> uma linha por contrato; `motivo` diz por que não reajusta
     */
    public function previa(int $businessId, array $ids, bool $baixar = false): array
    {
        $this->exigir($businessId);
        $ids = array_values(array_unique(array_map('intval', $ids)));
        $subs = Subscription::query()->where('business_id', $businessId)->whereIn('id', $ids)->with('plan')->orderBy('id')->get();
        if ($ids === [] || $subs->count() !== count($ids)) {
            throw new DomainException('Escolha contratos desta empresa.');
        }

        return $subs->map(fn (Subscription $s) => self::naHora($s, $this->conta($s, $baixar)))->all();
    }

    /** O reajuste vale da próxima fatura: antes de ela chegar à data combinada, ainda não é a hora. */
    private static function naHora(Subscription $s, array $linha): array
    {
        $cedo = $s->reajuste_em !== null && $s->reajuste_em->gt(Carbon::today()) && ($s->next_due_date === null || $s->reajuste_em->gt($s->next_due_date));

        return $linha['motivo'] === null && $cedo ? ['motivo' => 'só a partir de '.$s->reajuste_em->format('d/m/Y')] + $linha : $linha;
    }

    /** A conta de um contrato, sem gravar. É a mesma da agenda, da mensagem ao cliente e da gravação. */
    public function conta(Subscription $s, bool $baixar = false): array
    {
        $antes = $this->contratos->mensalidade($s);
        $linha = ['id' => (int) $s->id, 'em' => $s->reajuste_em?->toDateString(), 'indice' => $s->reajuste_indice, 'percentual' => null, 'do_indice' => null, 'periodo' => null, 'antes' => $antes, 'depois' => $antes, 'motivo' => null];
        $parar = function (string $motivo) use (&$linha): array {
            return ['motivo' => $motivo] + $linha;
        };
        if ($s->reajuste_indice === null || $s->reajuste_indice === 'nenhum') {
            return $parar($s->reajuste_indice === null ? 'sem índice combinado' : 'combinado sem reajuste');
        }
        if ($s->reajuste_em === null) {
            return $parar('sem data de reajuste');
        }
        if (($ja = $this->reajustadoPorFora($s)) !== null) {
            return $parar("já reajustado em {$ja}: acerte a data do próximo");
        }
        if ($s->reajuste_indice === 'fixo') {
            if ($s->reajuste_percentual === null) {
                return $parar('falta o percentual combinado');
            }
            $pct = (float) $s->reajuste_percentual;
        } else {
            if (($i = $this->indices->maisRecente($s->reajuste_indice, $s->reajuste_em)) === null) {
                return $parar('falta o índice do mês');
            }
            $pct = (float) $i['percentual'];
            $linha['periodo'] = [$i['de'], $i['ate']];
        }
        $linha['do_indice'] = $pct;
        $linha['percentual'] = $s->reajuste_teto === null ? $pct : min($pct, (float) $s->reajuste_teto);
        if ($linha['percentual'] < 0 && ! $baixar) {
            return $parar('índice negativo: o valor fica como está');
        }
        if ($linha['percentual'] == 0.0) {
            return $parar('índice zerado');
        }
        $fator = 1 + $linha['percentual'] / 100;
        if ($this->valores->porLicenca($s) !== null) {
            if ($s->preco_por_licenca_centavos === null) {
                return $parar('o preço vem da faixa do plano');
            }
            $linha['por_licenca'] = (int) round((int) $s->preco_por_licenca_centavos * $fator);
            $linha['depois'] = $linha['por_licenca'] * (int) $s->licencas_contratadas;

            return $linha;
        }
        if ($s->plan_id !== null && ! $this->funcoes->cobraPeloContrato($s)) {
            return $parar('a fatura sai pelo preço do plano');
        }
        $linha['depois'] = (int) round($antes * $fator);

        return $linha;
    }

    /**
     * Grava o que a prévia mostrou. A soma que a pessoa viu vem junto: se algo mudou entre olhar e confirmar, para.
     *
     * @param  list<int>  $ids
     * @return array{lote: string, contratos: int, espera: bool}
     */
    public function aplicar(int $businessId, array $ids, int $somaVista, bool $baixar = false, ?int $usuario = null): array
    {
        return DB::transaction(function () use ($businessId, $ids, $somaVista, $baixar, $usuario): array {
            Subscription::query()->where('business_id', $businessId)->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->pluck('id');
            $linhas = array_values(array_filter($this->previa($businessId, $ids, $baixar), fn ($l) => $l['motivo'] === null));
            if ($linhas === []) {
                throw new DomainException('Nenhum dos contratos escolhidos pode ser reajustado.');
            }
            if (array_sum(array_column($linhas, 'depois')) !== $somaVista) {
                throw new DomainException('Os valores mudaram depois da prévia. Confira de novo antes de confirmar.');
            }
            $jaEspera = DB::table('rb_reajustes')->where('business_id', $businessId)->where('situacao', 'aguarda')->whereIn('subscription_id', array_column($linhas, 'id'))->exists();
            if ($jaEspera) {
                throw new DomainException('Um destes contratos já tem reajuste esperando aprovação.');
            }
            $espera = $this->funcoes->ligada($businessId, 'segunda_aprovacao');
            $lote = (string) Str::uuid();
            foreach ($linhas as $l) {
                DB::table('rb_reajustes')->insert(['business_id' => $businessId, 'lote' => $lote, 'subscription_id' => $l['id'], 'indice' => $l['indice'], 'percentual' => $l['percentual'],
                    'periodo' => $l['periodo'] === null ? null : implode(' a ', $l['periodo']), 'antes_centavos' => $l['antes'], 'depois_centavos' => $l['depois'],
                    'por_licenca_centavos' => $l['por_licenca'] ?? null, 'data_anterior' => $l['em'], 'situacao' => 'aguarda', 'created_by' => $usuario, 'created_at' => now(), 'updated_at' => now()]);
            }
            if (! $espera) {
                $this->gravar($businessId, $lote, $usuario);
            }

            return ['lote' => $lote, 'contratos' => count($linhas), 'espera' => $espera];
        });
    }

    /** Segunda aprovação: quem pediu não aprova. */
    public function aprovar(int $businessId, string $lote, int $usuario): int
    {
        return DB::transaction(function () use ($businessId, $lote, $usuario): int {
            if ($this->doLote($businessId, $lote, 'aguarda')->contains(fn ($r) => (int) $r->created_by === $usuario)) {
                throw new DomainException('Quem pediu o reajuste não aprova: outra pessoa precisa aprovar.');
            }

            return $this->gravar($businessId, $lote, $usuario);
        });
    }

    public function recusar(int $businessId, string $lote, int $usuario): int
    {
        $this->doLote($businessId, $lote, 'aguarda');

        return DB::table('rb_reajustes')->where('business_id', $businessId)->where('lote', $lote)->where('situacao', 'aguarda')
            ->update(['situacao' => 'recusado', 'aprovado_por' => $usuario, 'updated_at' => now()]);
    }

    /**
     * Desfaz enquanto a próxima fatura não saiu. Contrato que já faturou pelo valor novo, ou que mudou de valor depois,
     * fica como está e é contado à parte.
     *
     * @return array{desfeitos: int, ficaram: int}
     */
    public function desfazer(int $businessId, string $lote, ?int $usuario = null): array
    {
        $this->exigir($businessId);

        return DB::transaction(function () use ($businessId, $lote, $usuario): array {
            $r = ['desfeitos' => 0, 'ficaram' => 0];
            foreach ($this->doLote($businessId, $lote, 'aplicado') as $l) {
                $s = $this->travar($businessId, (int) $l->subscription_id);
                $faturou = DB::table('rb_invoices')->where('business_id', $businessId)->where('subscription_id', $s->id)->where('id', '>', (int) $l->ultima_fatura)
                    ->where('status', '!=', 'canceled')->exists();
                if ($faturou || $this->contratos->mensalidade($s) !== (int) $l->depois_centavos) {
                    $r['ficaram']++;

                    continue;
                }
                $this->mudar($s, (int) $l->antes_centavos, $l->por_licenca_centavos === null ? null : intdiv((int) $l->antes_centavos, max(1, (int) $s->licencas_contratadas)), $l->data_anterior, $this->marcaQueFica($s));
                DB::table('rb_reajustes')->where('id', $l->id)->update(['situacao' => 'desfeito', 'updated_at' => now()]);
                $this->registrar($s, 'Reajuste desfeito: a mensalidade volta para '.ContratoDaMensalidade::reais((int) $l->antes_centavos).'.', $usuario);
                $r['desfeitos']++;
            }

            return $r;
        });
    }

    /** Os últimos lotes, com quem fez e quem aprovou. @return list<array<string, mixed>> */
    public function lotes(int $businessId): array
    {
        $linhas = DB::table('rb_reajustes as r')->leftJoin('users as u', 'u.id', '=', 'r.created_by')->leftJoin('users as a', 'a.id', '=', 'r.aprovado_por')->where('r.business_id', $businessId)
            ->orderByDesc('r.id')->limit(2000)->get(['r.lote', 'r.situacao', 'r.antes_centavos', 'r.depois_centavos', 'r.created_at', 'u.first_name as quem', 'a.first_name as aprovou', 'r.created_by']);

        return $linhas->groupBy('lote')->take(10)->map(fn (Collection $g, $lote) => ['lote' => (string) $lote, 'quando' => Carbon::parse($g->first()->created_at)->toDateString(), 'quem' => $g->first()->quem,
            'quem_id' => (int) $g->first()->created_by, 'aprovou' => $g->first()->aprovou, 'contratos' => $g->count(), 'antes' => (int) $g->sum('antes_centavos'), 'depois' => (int) $g->sum('depois_centavos'),
            'situacao' => $g->contains('situacao', 'aplicado') ? 'aplicado' : (string) $g->first()->situacao])->values()->all();
    }

    private function gravar(int $businessId, string $lote, ?int $usuario): int
    {
        $this->exigir($businessId);
        $n = 0;
        foreach ($this->doLote($businessId, $lote, 'aguarda') as $l) {
            $s = $this->travar($businessId, (int) $l->subscription_id);
            if ($this->contratos->mensalidade($s) !== (int) $l->antes_centavos || $s->reajuste_em?->toDateString() !== $l->data_anterior) {
                throw new DomainException('Um dos contratos mudou depois do pedido de reajuste. Recuse e faça a prévia de novo.');
            }
            $ultima = (int) DB::table('rb_invoices')->where('business_id', $businessId)->where('subscription_id', $s->id)->max('id');
            // Um reajuste por ano: data parada há dois anos não dá direito a dois reajustes no mesmo dia.
            $anos = 1;
            do {
                $proximo = CicloDaAssinatura::avancar($s->reajuste_em, 12 * $anos++, $s->reajuste_em->day);
            } while ($proximo->lte(Carbon::today()));
            $proximo = $proximo->toDateString();
            $this->mudar($s, (int) $l->depois_centavos, $l->por_licenca_centavos === null ? null : (int) $l->por_licenca_centavos, $proximo, now()->toDateString());
            DB::table('rb_reajustes')->where('id', $l->id)->update(['situacao' => 'aplicado', 'ultima_fatura' => $ultima, 'aprovado_por' => (int) $l->created_by === (int) $usuario ? null : $usuario, 'updated_at' => now()]);
            $this->registrar($s, sprintf('Reajuste de %s%% (%s%s): de %s para %s, da próxima fatura.', number_format((float) $l->percentual, 2, ',', '.'), self::INDICES[$l->indice] ?? $l->indice,
                $l->periodo === null ? '' : ', '.$l->periodo, ContratoDaMensalidade::reais((int) $l->antes_centavos), ContratoDaMensalidade::reais((int) $l->depois_centavos)), $usuario);
            $n++;
        }

        return $n;
    }

    /** Reajuste feito pela rotina do Financeiro perto desta data já é o do ano: não reajusta duas vezes. */
    private function reajustadoPorFora(Subscription $s): ?string
    {
        $em = ((array) $s->metadata)['reajustada_em'] ?? null;
        if ($em === null || Carbon::parse($em)->lt($s->reajuste_em->copy()->subMonthsNoOverflow(6))) {
            return null;
        }
        $daqui = DB::table('rb_reajustes')->where('business_id', $s->business_id)->where('subscription_id', $s->id)->where('situacao', 'aplicado')->whereDate('updated_at', $em)->exists();

        return $daqui ? null : Carbon::parse($em)->format('d/m/Y');
    }

    /** Desfazer não pode devolver ao preço do plano quem só cobra pelo contrato por causa da marca do reajuste. */
    private function marcaQueFica(Subscription $s): ?string
    {
        $semMarca = clone $s;
        $semMarca->setAttribute('metadata', array_diff_key((array) $s->metadata, ['reajustada_em' => 1]));

        return $this->funcoes->cobraPeloContrato($semMarca) ? null : (((array) $s->metadata)['reajustada_em'] ?? null);
    }

    private function mudar(Subscription $s, int $centavos, ?int $porLicenca, ?string $data, ?string $reajustadaEm = null): void
    {
        $meta = (array) $s->metadata;
        if ($porLicenca === null) {
            $meta['valor'] = number_format($centavos / 100, 2, '.', '');
        }
        // A mesma marca que a rotina do Financeiro grava.
        $meta['reajustada_em'] = $reajustadaEm;
        $s->update(['metadata' => array_filter($meta, fn ($v) => $v !== null), 'reajuste_em' => $data] + ($porLicenca === null ? [] : ['preco_por_licenca_centavos' => $porLicenca]));
    }

    private function doLote(int $businessId, string $lote, string $situacao): Collection
    {
        $l = DB::table('rb_reajustes')->where('business_id', $businessId)->where('lote', $lote)->where('situacao', $situacao)->orderBy('id')->lockForUpdate()->get();

        return $l->isEmpty() ? throw new DomainException('Reajuste não encontrado, ou já resolvido.') : $l;
    }

    private function travar(int $businessId, int $id): Subscription
    {
        return Subscription::query()->where('business_id', $businessId)->with('plan')->lockForUpdate()->find($id) ?? throw new DomainException('Contrato não encontrado.');
    }

    private function exigir(int $businessId): void
    {
        if (! $this->funcoes->ligada($businessId, 'reajuste')) {
            throw new DomainException('Função desligada nesta empresa: reajuste pelo índice.');
        }
    }

    private function registrar(Subscription $s, string $texto, ?int $usuario): void
    {
        SubscriptionEvent::create(['business_id' => $s->business_id, 'subscription_id' => $s->id, 'kind' => SubscriptionEvent::KIND_PLAN,
            'by_actor' => $usuario === null ? 'sistema' : (string) (DB::table('users')->where('id', $usuario)->value('first_name') ?? 'sistema'), 'body' => $texto, 'occurred_at' => now()]);
    }
}
