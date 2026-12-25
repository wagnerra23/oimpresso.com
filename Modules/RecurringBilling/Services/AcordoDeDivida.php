<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Services;

use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\RecurringBilling\Models\Acordo;
use Modules\RecurringBilling\Models\Invoice;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Models\SubscriptionEvent;
use Modules\RecurringBilling\Support\CicloDaAssinatura;

/**
 * US-RB-072 — acordo: as faturas vencidas de um cliente viram parcelas novas. As originais são canceladas pelo mesmo
 * caminho da tela (banco e conta a receber), e o acordo guarda quais eram.
 *
 * Parcela vencida além do prazo quebra o acordo: o que falta volta a ser uma dívida só, com a data da mais antiga,
 * para a régua, a lista de atrasados e o bloqueio enxergarem de novo.
 */
final class AcordoDeDivida
{
    public function __construct(
        private readonly FuncoesDaMensalidade $funcoes,
        private readonly FaturaEmAberto $faturas,
        private readonly AssinaturaCobrancaService $cobrancas,
    ) {}

    /**
     * @param  list<int>  $faturaIds
     * @return array{contato: int, divida: int, encargos: int, desconto: int, total: int, parcelas: list<array{vencimento: string, centavos: int}>, faturas: list<array{id: int, numero: string, vencimento: string, centavos: int, encargos: int}>}
     */
    public function simular(int $businessId, array $faturaIds, int $parcelas, string $primeira, float $desconto = 0.0): array
    {
        if (! $this->funcoes->ligada($businessId, 'acordo')) {
            throw new DomainException('Função desligada nesta empresa: acordo de faturas vencidas.');
        }
        if ($parcelas < 1 || $parcelas > 36 || $desconto < 0 || $desconto > 100) {
            throw new DomainException('O acordo vai de 1 a 36 parcelas, com desconto de 0 a 100%.');
        }
        if (Carbon::parse($primeira)->lt(Carbon::today())) {
            throw new DomainException('A primeira parcela não pode ser no passado.');
        }
        $faturas = Invoice::query()->where('business_id', $businessId)->whereIn('id', $faturaIds)->foraDeAcordo()->emAtraso()->orderBy('vencimento')->orderBy('id')->get();
        if ($faturas->isEmpty() || $faturas->count() !== count(array_unique($faturaIds))) {
            throw new DomainException('Escolha só faturas vencidas em aberto desta empresa, que não estejam em outro acordo.');
        }
        if ($faturas->pluck('contact_id')->unique()->count() > 1) {
            throw new DomainException('O acordo é de um cliente só.');
        }
        if ($faturas->contains(fn (Invoice $f) => $f->subscription_id === null)) {
            throw new DomainException('Fatura sem contrato não entra em acordo.');
        }
        $linhas = $faturas->map(fn (Invoice $f) => ['id' => (int) $f->id, 'numero' => (string) $f->numero_documento, 'vencimento' => $f->vencimento->toDateString(),
            'centavos' => FaturaEmAberto::devido($f), 'encargos' => $this->faturas->encargos($businessId, $f)['total']])->values()->all();
        $divida = array_sum(array_column($linhas, 'centavos'));
        $encargos = array_sum(array_column($linhas, 'encargos'));
        $abate = (int) round(($divida + $encargos) * $desconto / 100);
        $total = $divida + $encargos - $abate;
        if ($total < $parcelas) {
            throw new DomainException('O valor não dá para dividir em tantas parcelas.');
        }
        // O centavo que não divide vai na primeira.
        $base = intdiv($total, $parcelas);
        $datas = [];
        for ($i = 0; $i < $parcelas; $i++) {
            $datas[] = ['vencimento' => CicloDaAssinatura::avancar(Carbon::parse($primeira), $i, Carbon::parse($primeira)->day)->toDateString(),
                'centavos' => $base + ($i === 0 ? $total - $base * $parcelas : 0)];
        }

        return ['contato' => (int) $faturas->first()->contact_id, 'divida' => $divida, 'encargos' => $encargos, 'desconto' => $abate, 'total' => $total,
            'parcelas' => $datas, 'faturas' => $linhas];
    }

    /**
     * @param  list<int>  $faturaIds
     * @return array{acordo: Acordo, nao_canceladas: list<string>}
     */
    public function fechar(int $businessId, array $faturaIds, int $parcelas, string $primeira, float $desconto = 0.0, ?int $usuario = null): array
    {
        if ($desconto > $this->funcoes->parametro($businessId, 'desconto_sem_aprovacao') && $this->funcoes->ligada($businessId, 'segunda_aprovacao')) {
            throw new DomainException('Desconto acima do limite: peça para quem aprova fechar o acordo.');
        }
        $s = $this->simular($businessId, $faturaIds, $parcelas, $primeira, $desconto);

        $acordo = DB::transaction(function () use ($businessId, $s, $usuario): Acordo {
            // Trava as faturas: dois cliques não fecham dois acordos da mesma dívida.
            $vivas = Invoice::query()->where('business_id', $businessId)->whereIn('id', array_column($s['faturas'], 'id'))->lockForUpdate()->get();
            if ($vivas->contains(fn (Invoice $f) => ! in_array($f->status, ['open', 'overdue'], true) || isset($f->metadata['no_acordo']))) {
                throw new DomainException('Uma das faturas já foi paga, cancelada ou está em outro acordo.');
            }
            $acordo = Acordo::create(['business_id' => $businessId, 'contact_id' => $s['contato'], 'faturas_originais' => array_column($s['faturas'], 'id'),
                'divida_centavos' => $s['divida'], 'encargos_centavos' => $s['encargos'], 'total_centavos' => $s['total'], 'parcelas' => count($s['parcelas']),
                'status' => 'ativo', 'created_by' => $usuario]);
            $sub = Subscription::query()->where('business_id', $businessId)->findOrFail($vivas->first()->subscription_id);
            foreach ($s['parcelas'] as $i => $p) {
                $this->faturas->avulsa($businessId, $sub, sprintf('AC-%d-%d', $acordo->id, $i + 1), $p['centavos'], $p['vencimento'], 'acordo',
                    sprintf('Acordo %d, parcela %d de %d', $acordo->id, $i + 1, count($s['parcelas'])), ['acordo_id' => $acordo->id, 'parcela' => $i + 1]);
            }
            $vivas->each(fn (Invoice $f) => $f->update(['metadata' => ['no_acordo' => $acordo->id] + (array) $f->metadata]));
            SubscriptionEvent::create(['business_id' => $businessId, 'subscription_id' => $sub->id, 'kind' => SubscriptionEvent::KIND_CHARGE,
                'by_actor' => $usuario === null ? 'sistema' : (string) (DB::table('users')->where('id', $usuario)->value('first_name') ?? 'sistema'),
                'body' => sprintf('Acordo %d: %d faturas vencidas viraram %d parcelas, total de %s.', $acordo->id, count($s['faturas']), count($s['parcelas']),
                    ContratoDaMensalidade::reais($s['total'])), 'occurred_at' => now()]);

            return $acordo;
        });

        // Fora da transação: cada cancelamento pode falar com o banco. O que o banco recusar volta para a tela avisar.
        $recusadas = [];
        foreach ($s['faturas'] as $f) {
            if (! ($this->cobrancas->cancelInvoice($businessId, $f['id'], 'ACERTOS')['ok'] ?? false)) {
                $recusadas[] = $f['numero'];
            }
        }

        return ['acordo' => $acordo, 'nao_canceladas' => $recusadas];
    }

    /** @return array{cumpridos: int, quebrados: int} */
    public function acompanhar(int $businessId, ?Carbon $hoje = null): array
    {
        $r = ['cumpridos' => 0, 'quebrados' => 0];
        $this->cancelarAsQueFicaram($businessId);
        $limite = ($hoje ?? Carbon::today())->copy()->subDays((int) $this->funcoes->parametro($businessId, 'dias_para_quebrar_acordo'))->toDateString();
        foreach (Acordo::query()->where('business_id', $businessId)->where('status', 'ativo')->orderBy('id')->get() as $a) {
            $parcelas = Invoice::query()->where('business_id', $businessId)->where('metadata->tipo', 'acordo')->where('metadata->acordo_id', $a->id)->orderBy('vencimento')->get();
            $abertas = $parcelas->whereIn('status', ['open', 'overdue']);
            if ($abertas->isEmpty()) {
                $cumprido = $parcelas->isNotEmpty() && $parcelas->every(fn (Invoice $f) => $f->status === 'paid');
                $a->update(['status' => $cumprido ? 'cumprido' : 'cancelado']);
                $r['cumpridos'] += $cumprido ? 1 : 0;
            } elseif ($abertas->contains(fn (Invoice $f) => $f->vencimento->toDateString() < $limite)) {
                $this->quebrar($businessId, $a, $abertas);
                $r['quebrados']++;
            }
        }

        return $r;
    }

    /** O banco recusou na hora do acordo: a fatura antiga segue viva junto das parcelas. Tenta de novo todo dia até cancelar. */
    private function cancelarAsQueFicaram(int $businessId): void
    {
        $vivas = Invoice::query()->where('business_id', $businessId)->whereNotNull('metadata->no_acordo')->whereIn('status', ['open', 'overdue'])
            ->whereIn('metadata->no_acordo', Acordo::query()->where('business_id', $businessId)->where('status', '!=', 'cancelado')->select('id'))->orderBy('id')->get();
        foreach ($vivas as $f) {
            try {
                $this->cobrancas->cancelInvoice($businessId, (int) $f->id, 'ACERTOS');
            } catch (\Throwable $e) {
                Log::warning('rb.acordo: a fatura antiga segue no banco', ['business_id' => $businessId, 'fatura_id' => $f->id, 'erro' => $e->getMessage()]);
            }
        }
    }

    private function quebrar(int $businessId, Acordo $a, \Illuminate\Support\Collection $abertas): void
    {
        DB::transaction(function () use ($businessId, $a, $abertas): void {
            $sub = Subscription::query()->where('business_id', $businessId)->findOrFail($abertas->first()->subscription_id);
            $saldo = (int) $abertas->sum(fn (Invoice $f) => FaturaEmAberto::devido($f));
            // A dívida volta com a data da fatura mais antiga que entrou no acordo.
            $antiga = Invoice::query()->where('business_id', $businessId)->whereIn('id', $a->faturas_originais)->min('vencimento');
            $a->update(['status' => 'quebrado', 'quebrado_em' => now()]);
            $this->faturas->avulsa($businessId, $sub, "AC-{$a->id}-SALDO", $saldo, Carbon::parse($antiga ?? $abertas->first()->vencimento)->toDateString(), 'acordo',
                "Saldo do acordo {$a->id}, quebrado", ['acordo_quebrado_id' => $a->id]);
            SubscriptionEvent::create(['business_id' => $businessId, 'subscription_id' => $sub->id, 'kind' => SubscriptionEvent::KIND_CHARGE, 'by_actor' => 'sistema',
                'body' => sprintf('Acordo %d quebrado: o saldo de %s voltou para a cobrança.', $a->id, ContratoDaMensalidade::reais($saldo)), 'occurred_at' => now()]);
        });
        foreach ($abertas as $f) {
            $this->cobrancas->cancelInvoice($businessId, (int) $f->id, 'ACERTOS');
        }
    }
}
