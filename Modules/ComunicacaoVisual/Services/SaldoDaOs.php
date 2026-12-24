<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use App\Transaction;
use App\Utils\TransactionUtil;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\Os;
use Modules\ComunicacaoVisual\Entities\Recebimento;

/**
 * Sinal recebido e saldo a cobrar de cada OS (US-COMVIS-081), com a função "saldo_da_os" ligada.
 *
 *   total    = valor da OS + o que foi aceito ou combinado depois (serviço a mais, visita perdida pelo cliente, arte extra)
 *   recebido = Σ recebimentos não desfeitos
 *   saldo    = total − recebido
 *   cancelada: o total é o valor a cobrar do cancelamento; saldo negativo é o que se devolve ao cliente
 *
 * Aqui fica só o que o cliente já pagou desta OS; o dinheiro entra no caixa como hoje. Se a OS virar venda pelo sistema
 * (OsViraVenda), cada recebimento entra nela como pagamento e só o saldo fica a receber no Financeiro.
 * REGRA MESTRE de valor: contas em centavos inteiros, nenhum preço é recalculado. Tier 0 (ADR 0093): filtra o `$businessId`.
 */
final class SaldoDaOs
{
    public function __construct(private readonly TransactionUtil $transacoes) {}

    /** @return array{total: string, recebido: string, saldo: string, a_mais: string, faturada: bool, cancelada: bool, recebimentos: list<array{id: int, valor: string, forma: string, dia: string, na_venda: bool}>, formas: array<string, string>} */
    public function daOs(int $businessId, int $osId): array
    {
        $os = $this->os($businessId, $osId);
        [$total, $aMais, $recebido] = $this->contas($businessId, $os);
        $formas = $this->formas($businessId);

        return ['total' => self::reais($total), 'recebido' => self::reais($recebido), 'saldo' => self::reais($total - $recebido), 'a_mais' => self::reais($aMais), 'faturada' => $os->transaction_id !== null, 'cancelada' => $os->status_etapa === 'cancelada',
            'recebimentos' => $this->vivos($businessId, $osId)->orderBy('recebido_em')->orderBy('id')->get()
                ->map(fn (Recebimento $r) => ['id' => (int) $r->id, 'valor' => (string) $r->valor, 'forma' => $formas[$r->forma] ?? $r->forma, 'dia' => $r->recebido_em->toDateString(), 'na_venda' => $r->transaction_id !== null])->all(),
            'formas' => $formas];
    }

    public function receber(int $businessId, int $osId, string|int|float $valor, string $forma, ?string $dia, ?int $userId): Recebimento
    {
        $cent = self::centavos($valor);
        if ($cent <= 0) {
            throw new \DomainException('Informe quanto o cliente pagou.');
        }
        if (! isset($this->formas($businessId)[$forma])) {
            throw new \DomainException('Escolha a forma de pagamento.');
        }
        $quando = $dia === null ? Carbon::today() : Carbon::parse($dia);
        if ($quando->gt(Carbon::today())) {
            throw new \DomainException('O dia do pagamento não pode ser no futuro.');
        }

        return DB::transaction(function () use ($businessId, $osId, $cent, $forma, $quando, $userId) {
            $os = $this->os($businessId, $osId, true);
            if ($os->transaction_id !== null) {
                throw new \DomainException("A OS {$os->numero} já virou venda: receba o saldo por ela.");
            }
            [$total, , $recebido] = $this->contas($businessId, $os);
            if ($cent > $total - $recebido) {
                throw new \DomainException('Falta receber só R$ '.number_format(max(0, $total - $recebido) / 100, 2, ',', '.').' desta OS.');
            }

            $r = Recebimento::create(['business_id' => $businessId, 'os_id' => $osId, 'valor' => self::reais($cent), 'forma' => $forma, 'recebido_em' => $quando->toDateString(), 'user_id' => $userId]);
            app(LiberacaoDaOs::class)->acompanhar($businessId, $osId, $userId); // US-COMVIS-082: o sinal que faltava chegou

            return $r;
        });
    }

    /** O registro foi engano. O que já entrou numa venda se estorna por ela. */
    public function desfazer(int $businessId, int $id): Recebimento
    {
        return DB::transaction(function () use ($businessId, $id) {
            $r = $this->vivos($businessId)->whereKey($id)->lockForUpdate()->first() ?? throw (new ModelNotFoundException)->setModel(Recebimento::class, [$id]);
            if ($r->transaction_id !== null) {
                throw new \DomainException('Este valor já está no pagamento da venda: estorne por ela.');
            }
            $r->forceFill(['desfeito_em' => now()])->save();
            app(LiberacaoDaOs::class)->acompanhar($businessId, (int) $r->os_id, auth()->id());

            return $r;
        });
    }

    /** A venda da OS nasceu: o que já foi pago entra nela, um pagamento por recebimento, enquanto couber. */
    public function lancarNaVenda(int $businessId, int $osId, Transaction $venda, ?int $userId): void
    {
        $falta = self::centavos((string) $venda->final_total);
        $entram = [];
        foreach ($this->vivos($businessId, $osId)->whereNull('transaction_id')->orderBy('id')->lockForUpdate()->get() as $r) {
            // Recebeu mais do que a venda cobra (OS cancelada): entra até o valor dela, e a diferença fica a devolver na ficha.
            $usa = min($falta, self::centavos((string) $r->valor));
            if ($usa > 0) {
                $falta -= $usa;
                $entram[] = [$r, $usa];
            }
        }
        if ($entram === []) {
            return;
        }
        $this->transacoes->createOrUpdatePaymentLines($venda, array_map(fn (array $e) => ['method' => $e[0]->forma, 'amount' => $e[1] / 100, 'paid_on' => $e[0]->recebido_em->format('Y-m-d H:i:s'), 'note' => 'Sinal ou parcela recebida antes da venda'], $entram), $businessId, $userId, false);
        $this->transacoes->updatePaymentStatus($venda->id, $venda->final_total);
        Recebimento::query()->where('comvis_recebimentos.business_id', $businessId)->whereIn('id', array_map(fn (array $e) => $e[0]->id, $entram))->update(['transaction_id' => $venda->id]);
    }

    /**
     * OS já instalada ou concluída, sem venda, com saldo a cobrar. Só as dos últimos 60 dias: antes disso é cobrança.
     *
     * @return list<array{os_id: int, numero: string, saldo: string, cliente: string|null, telefone: string|null}>
     */
    public function aCobrar(int $businessId): array
    {
        $desde = Carbon::today()->subDays(60);
        $instaladas = DB::table('cv_instalacoes as i')->where('i.business_id', $businessId)->whereNull('i.deleted_at')->where('i.status', 'concluida')->where('i.data_realizada', '>=', $desde)->where('i.ida', 'instalacao')
            ->whereNotExists(fn ($q) => $q->from('cv_instalacoes as x')->whereColumn('x.os_id', 'i.os_id')->where('x.business_id', $businessId)->where('x.ida', 'instalacao')->whereNull('x.deleted_at')->whereNotIn('x.status', ['concluida', 'cancelada']))->pluck('i.os_id');
        $saida = [];
        foreach (Os::query()->where('comvis_os.business_id', $businessId)->whereIn('id', $instaladas)->whereNull('transaction_id')->where('status_etapa', '!=', 'cancelada')->orderBy('id')->limit(100)->get() as $os) {
            [$total, , $recebido] = $this->contas($businessId, $os);
            if ($total > $recebido) {
                $c = DB::table('comvis_orcamentos as q')->join('contacts as c', fn ($j) => $j->on('c.id', '=', 'q.contato_id')->on('c.business_id', '=', 'q.business_id'))->where('q.business_id', $businessId)->where('q.id', $os->orcamento_id)->first(['c.name', 'c.mobile']);
                $saida[] = ['os_id' => (int) $os->id, 'numero' => (string) $os->numero, 'saldo' => self::reais($total - $recebido), 'cliente' => $c?->name, 'telefone' => $c?->mobile];
            }
        }

        return $saida;
    }

    /** @return array{0: int, 1: int, 2: int} total, o que entrou depois do orçamento e o recebido, em centavos */
    private function contas(int $businessId, Os $os): array
    {
        $recebido = self::centavos($this->vivos($businessId, (int) $os->id)->sum('valor'));
        if ($os->status_etapa === 'cancelada') { // só o que se combinou cobrar pelo que já estava feito (US-COMVIS-026)
            return [self::centavos(DB::table('comvis_os_mudancas')->where('business_id', $businessId)->where('os_id', $os->id)->where('tipo', 'os_cancelada')->sum('valor_cobrar')), 0, $recebido];
        }
        $aMais = self::centavos(DB::table('comvis_os_mudancas')->where('business_id', $businessId)->where('os_id', $os->id)->whereIn('tipo', OsViraVenda::COBRADOS_NA_VENDA)->where('valor_cobrar', '>', 0)->sum('valor_cobrar'));

        return [self::centavos((string) $os->valor_total) + $aMais, $aMais, $recebido];
    }

    /** @return \Illuminate\Database\Eloquent\Builder<Recebimento> */
    private function vivos(int $businessId, ?int $osId = null): \Illuminate\Database\Eloquent\Builder
    {
        return Recebimento::query()->where('comvis_recebimentos.business_id', $businessId)->whereNull('desfeito_em')->when($osId !== null, fn ($q) => $q->where('os_id', $osId));
    }

    private function os(int $businessId, int $osId, bool $travar = false): Os
    {
        $q = Os::query()->where('comvis_os.business_id', $businessId)->whereKey($osId);

        return ($travar ? $q->lockForUpdate() : $q)->first() ?? throw (new ModelNotFoundException)->setModel(Os::class, [$osId]);
    }

    /** @return array<string, string> as formas que o núcleo aceita nesta empresa */
    private function formas(int $businessId): array
    {
        return array_map('strval', $this->transacoes->payment_types(null, false, $businessId));
    }

    private static function centavos(string|int|float|null $v): int
    {
        return (int) round((float) $v * 100);
    }

    private static function reais(int $c): string
    {
        return sprintf('%s%d.%02d', $c < 0 ? '-' : '', intdiv(abs($c), 100), abs($c) % 100);
    }
}
