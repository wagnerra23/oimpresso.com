<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use App\Scopes\NotasDaLoja;
use App\Contracts\Financeiro\RecebidoAntesDaVenda;
use App\Events\TransactionPaymentAdded;
use App\Services\Sells\TurnoDoCaixa;
use App\Transaction;
use App\TransactionPayment;
use App\Utils\TransactionUtil;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\MudancaDaOs;
use Modules\ComunicacaoVisual\Entities\Os;
use Modules\ComunicacaoVisual\Entities\Recebimento;

/**
 * Sinal recebido e saldo a cobrar de cada OS (US-COMVIS-081), com a função "saldo_da_os" ligada.
 *
 *   total    = valor da OS + o que foi aceito ou combinado depois (serviço a mais, visita perdida pelo cliente, arte extra)
 *   recebido = Σ recebimentos não desfeitos, menos o que foi devolvido, mais o que foi pago direto nas vendas desta OS,
 *              menos o que foi estornado por elas
 *   saldo    = total − recebido; negativo é dinheiro do cliente a devolver
 *
 * OS cancelada: o total passa a ser o que se decidiu cobrar no cancelamento, mais a visita perdida e a arte extra já feitas.
 * O serviço a mais que não chegou a ser feito não se cobra.
 *
 * Aqui fica o que o cliente já pagou desta OS. Com a venda da OS pelo sistema ligada (OsViraVenda), o Financeiro mostra no mesmo
 * dia (UC-CVSDO-14), o recebido entra na venda como pagamento e só o saldo fica a receber; sem ela, nada vai para o Financeiro
 * na hora e quem lança é a pessoa, na venda feita à mão. A tela diz qual dos dois vale (`vira_venda`), para ninguém lançar duas vezes. Na entrega em partes, cada
 * venda usa do sinal o que cabe nela, e o resto fica para a próxima.
 * REGRA MESTRE de valor: contas em centavos inteiros, nenhum preço é recalculado. Tier 0 (ADR 0093): filtra o `$businessId`.
 */
final class SaldoDaOs
{
    public function __construct(private readonly TransactionUtil $transacoes) {}

    /** @return array{total: string, recebido: string, saldo: string, a_mais: string, devolver: string, estornado: string, cancelada: bool, faturada: bool, vira_venda: bool, sugerido: string, recebimentos: list<array{id: int, valor: string, forma: string, dia: string, na_venda: string|null}>, formas: array<string, string>} */
    public function daOs(int $businessId, int $osId): array
    {
        $os = $this->os($businessId, $osId);
        [$total, $aMais, $recebido] = $this->contas($businessId, $os);
        $formas = $this->formas($businessId);
        // Falta o sinal: sugere ele. Senão, o que falta de tudo.
        $sinal = app(LiberacaoDaOs::class)->daOs($businessId, $osId)['sinal'] ?? null;
        $doSinal = $os->status_etapa === 'arte' && $sinal !== null ? self::centavos($sinal['exigido']) - self::centavos($sinal['pago']) : 0;

        return ['total' => self::reais($total), 'recebido' => self::reais($recebido), 'saldo' => self::reais($total - $recebido), 'a_mais' => self::reais($aMais), 'devolver' => self::reais(max(0, $recebido - $total)), 'estornado' => self::reais(max(0, -$this->alemDaOs($businessId, $os))), 'cancelada' => $os->status_etapa === 'cancelada', 'faturada' => $os->transaction_id !== null,
            'vira_venda' => OsViraVenda::ligadoNaOs($businessId, $osId) || $this->noFinanceiroJa($businessId, $osId), 'sugerido' => self::reais(max(0, $doSinal > 0 ? min($doSinal, $total - $recebido) : $total - $recebido)),
            'recebimentos' => $this->vivos($businessId, $osId)->orderBy('recebido_em')->orderBy('id')->get()
                ->map(fn (Recebimento $r) => ['id' => (int) $r->id, 'valor' => (string) $r->valor, 'forma' => $formas[$r->forma] ?? $r->forma, 'dia' => $r->recebido_em->toDateString(), 'na_venda' => self::centavos($r->na_venda) > 0 ? (string) $r->na_venda : null])->all(),
            'formas' => $formas];
    }

    public function receber(int $businessId, int $osId, string|int|float $valor, string $forma, ?string $dia, ?int $userId, ?string $chave = null): Recebimento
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

        return DB::transaction(function () use ($businessId, $osId, $cent, $forma, $quando, $userId, $chave) {
            $os = $this->os($businessId, $osId, true);
            if (($ja = $this->jaRegistrado($businessId, $osId, $chave)) !== null) {
                return $ja;
            }
            if ($os->transaction_id !== null) {
                throw new \DomainException("A ".NumeroDaOs::com($os->numero)." já virou venda: receba o saldo por ela.");
            }
            [$total, , $recebido] = $this->contas($businessId, $os);
            if ($cent > $total - $recebido) {
                throw new \DomainException('Falta receber só R$ '.number_format(max(0, $total - $recebido) / 100, 2, ',', '.').' desta OS.');
            }

            $r = Recebimento::create(['business_id' => $businessId, 'os_id' => $osId, 'valor' => self::reais($cent), 'forma' => $forma, 'recebido_em' => $quando->toDateString(), 'user_id' => $userId, 'chave' => $chave]);
            $this->noFinanceiro($businessId, $os, $r, $userId);
            // Entregas que já viraram venda e seguem em aberto recebem primeiro.
            foreach (Transaction::query()->where('business_id', $businessId)->whereIn('id', $this->vendas($businessId, $os))->orderBy('id')->get() as $venda) {
                $this->lancarNaVenda($businessId, $osId, $venda, $userId);
            }

            app(LiberacaoDaOs::class)->acompanhar($businessId, $osId, $userId); // US-COMVIS-082: o sinal que faltava chegou

            return $r->refresh();
        });
    }

    /** O dinheiro voltou para o cliente: entra como recebimento negativo, até o que há para devolver. */
    public function devolver(int $businessId, int $osId, string|int|float $valor, string $forma, ?int $userId, ?string $chave = null): Recebimento
    {
        $cent = self::centavos($valor);
        if ($cent <= 0) {
            throw new \DomainException('Informe quanto foi devolvido.');
        }
        if (! isset($this->formas($businessId)[$forma])) {
            throw new \DomainException('Escolha como foi devolvido.');
        }

        return DB::transaction(function () use ($businessId, $osId, $cent, $forma, $userId, $chave) {
            $os = $this->os($businessId, $osId, true);
            if (($ja = $this->jaRegistrado($businessId, $osId, $chave)) !== null) {
                return $ja;
            }
            [$total, , $recebido] = $this->contas($businessId, $os);
            if ($cent > $recebido - $total) {
                throw new \DomainException($recebido > $total ? 'Há só R$ '.number_format(($recebido - $total) / 100, 2, ',', '.').' para devolver.' : 'Não há nada para devolver nesta OS.');
            }

            $r = Recebimento::create(['business_id' => $businessId, 'os_id' => $osId, 'valor' => self::reais(-$cent), 'forma' => $forma, 'recebido_em' => Carbon::today()->toDateString(), 'user_id' => $userId, 'chave' => $chave]);
            $this->noFinanceiro($businessId, $os, $r, $userId);

            return $r;
        });
    }

    /** O mesmo envio chegou de novo (a internet caiu e a pessoa repetiu): vale o que já entrou. Dois pagamentos iguais de verdade têm chaves diferentes. */
    private function jaRegistrado(int $businessId, int $osId, ?string $chave): ?Recebimento
    {
        return $chave === null ? null : Recebimento::query()->where('comvis_recebimentos.business_id', $businessId)->where('os_id', $osId)->where('chave', $chave)->first();
    }

    /** O registro foi engano: some da conta e fica no histórico da OS. O que já entrou numa venda se estorna por ela. */
    public function desfazer(int $businessId, int $id, ?int $userId = null): Recebimento
    {
        return DB::transaction(function () use ($businessId, $id, $userId) {
            $r = $this->vivos($businessId)->whereKey($id)->lockForUpdate()->first() ?? throw (new ModelNotFoundException)->setModel(Recebimento::class, [$id]);
            if (self::centavos($r->na_venda) > 0) {
                throw new \DomainException('Este valor já está no pagamento da venda: estorne por ela.');
            }
            // Tirar um recebimento que já foi devolvido deixaria devolução sem dinheiro que a cubra.
            if (self::centavos($r->valor) > 0 && self::centavos($this->vivos($businessId, $r->os_id)->selectRaw('SUM(valor - na_venda) as livre')->value('livre')) < self::centavos($r->valor)) {
                throw new \DomainException('Parte deste dinheiro já foi devolvida ou usada: desfaça a devolução antes.');
            }
            $r->forceFill(['desfeito_em' => now()])->save();
            MudancaDaOs::create(['business_id' => $businessId, 'os_id' => (int) $r->os_id, 'tipo' => 'recebimento_desfeito', 'responsavel' => 'grafica', 'valor_cobrar' => 0, 'user_id' => $userId,
                'motivo' => (self::centavos($r->valor) < 0 ? 'A devolução' : 'O recebimento').' de '.$r->recebido_em->format('d/m/Y').' foi registrado por engano', 'dados_json' => ['desfeito' => (string) $r->valor, 'forma' => $this->formas($businessId)[$r->forma] ?? $r->forma]]);
            $this->noFinanceiro($businessId, $this->os($businessId, (int) $r->os_id), $r, $userId);
            app(LiberacaoDaOs::class)->acompanhar($businessId, (int) $r->os_id, $userId);

            return $r;
        });
    }

    /** Nasceu uma venda da OS, inteira ou de uma entrega: o que já foi pago entra nela até o valor dela, e o que sobra espera a próxima. */
    public function lancarNaVenda(int $businessId, int $osId, Transaction $venda, ?int $userId): void
    {
        $linhas = $this->vivos($businessId, $osId)->orderBy('id')->lockForUpdate()->get();
        // Livre = recebido menos o que já entrou em venda e o que voltou para o cliente.
        $cabe = min(self::centavos((string) $venda->final_total) - $this->pagoNasVendas($businessId, [(int) $venda->id]), (int) $linhas->sum(fn (Recebimento $r) => self::centavos($r->valor) - self::centavos($r->na_venda)));
        $os = $this->os($businessId, $osId);
        foreach ($linhas as $r) {
            $usa = min($cabe, self::centavos($r->valor) - self::centavos($r->na_venda));
            if ($usa <= 0) {
                continue;
            }
            $cabe -= $usa;
            $dados = ['business_id' => $businessId, 'transaction_id' => $venda->id, 'amount' => $usa / 100, 'method' => $r->forma, 'is_return' => 0, 'paid_on' => $r->recebido_em->format('Y-m-d H:i:s'),
                'created_by' => $userId ?? (int) $venda->created_by, 'payment_for' => $venda->contact_id, 'note' => 'Recebido na OS',
                'payment_ref_no' => $this->transacoes->generateReferenceNumber('sell_payment', $this->transacoes->setAndGetReferenceCount('sell_payment', $businessId), $businessId)];
            $r->forceFill(['na_venda' => self::reais(self::centavos($r->na_venda) + $usa), 'transaction_id' => $venda->id])->save();
            $this->noFinanceiro($businessId, $os, $r, $dados['created_by'], true); // sai do sinal antes de entrar na venda
            $pagamento = TransactionPayment::create($dados);
            app(TurnoDoCaixa::class)->veioDoSinal($pagamento, "comvis_sinal:{$r->id}");
            event(new TransactionPaymentAdded($pagamento, $dados + ['transaction_type' => 'sell']));
        }
        $this->transacoes->updatePaymentStatus($venda->id, $venda->final_total);
    }

    /**
     * O que deste recebimento ainda não é pagamento de venda aparece no Financeiro no dia em que entrou (UC-CVSDO-14). Só quando a
     * venda da OS nasce sozinha e leva o dinheiro junto: na venda feita à mão a pessoa lança o pagamento por lá, e contaria duas vezes.
     */
    private function noFinanceiro(int $businessId, Os $os, Recebimento $r, ?int $userId, bool $virouPagamento = false): void
    {
        if (! OsViraVenda::ligadoNaOs($businessId, (int) $os->id) && ! $this->noFinanceiroJa($businessId, (int) $os->id)) {
            return;
        }
        $fora = $r->desfeito_em !== null ? 0 : self::centavos($r->valor) - self::centavos($r->na_venda);
        $contato = DB::table('comvis_orcamentos')->where('business_id', $businessId)->where('id', $os->orcamento_id)->value('contato_id');
        app(RecebidoAntesDaVenda::class)->acompanhar($businessId, 'comvis_sinal', (int) $r->id, $fora, (string) $r->forma, $r->recebido_em->toDateString(), $contato === null ? null : (int) $contato,
            (self::centavos($r->valor) < 0 ? 'Devolvido ao cliente na ' : 'Recebido na ').NumeroDaOs::com($os->numero), $userId, $virouPagamento);
    }

    /** A chave foi desligada depois: o que já está lá continua certo, a devolução inclusive. */
    private function noFinanceiroJa(int $businessId, int $osId): bool
    {
        $ids = Recebimento::query()->where('comvis_recebimentos.business_id', $businessId)->where('os_id', $osId)->pluck('id')->map(fn ($i) => (int) $i)->all();

        return $ids !== [] && app(RecebidoAntesDaVenda::class)->acompanha($businessId, 'comvis_sinal', $ids);
    }

    /**
     * OS já instalada ou entregue, sem venda, com saldo a cobrar. Só as dos últimos 60 dias: antes disso é cobrança.
     *
     * @return list<array{os_id: int, numero: string, saldo: string, entregue: bool, cliente: string|null, telefone: string|null}>
     */
    public function aCobrar(int $businessId): array
    {
        $desde = Carbon::today()->subDays(60);
        $instaladas = DB::table('cv_instalacoes as i')->where('i.business_id', $businessId)->whereNull('i.deleted_at')->where('i.status', 'concluida')->where('i.data_realizada', '>=', $desde)->where('i.ida', 'instalacao')
            ->whereNotExists(fn ($q) => $q->from('cv_instalacoes as x')->whereColumn('x.os_id', 'i.os_id')->where('x.business_id', $businessId)->where('x.ida', 'instalacao')->whereNull('x.deleted_at')->whereNotIn('x.status', ['concluida', 'cancelada']))->pluck('i.os_id');
        $saida = [];
        foreach (Os::query()->tap(fn ($q) => NotasDaLoja::limitar($q, 'comvis_os'))->where('comvis_os.business_id', $businessId)->where(fn ($q) => $q->whereIn('id', $instaladas)->orWhere(fn ($q) => $q->where('status_etapa', 'concluida')->where('data_conclusao', '>=', $desde->toDateString())))->whereNull('transaction_id')->where('status_etapa', '!=', 'cancelada')->orderBy('id')->limit(100)->get() as $os) {
            [$total, , $recebido] = $this->contas($businessId, $os);
            if ($total > $recebido) {
                $saida[] = ['os_id' => (int) $os->id, 'numero' => (string) $os->numero, 'saldo' => self::reais($total - $recebido), 'entregue' => $os->status_etapa === 'concluida'] + $this->cliente($businessId, $os);
            }
        }

        return $saida;
    }

    /**
     * OS cancelada com dinheiro do cliente a devolver, ou com valor combinado ainda sem receber.
     *
     * @return list<array{os_id: int, numero: string, devolver: bool, valor: string, cliente: string|null, telefone: string|null}>
     */
    public function canceladasAAcertar(int $businessId): array
    {
        $saida = [];
        $comDinheiro = $this->vivos($businessId)->select('os_id')->distinct()->pluck('os_id');
        foreach (Os::query()->tap(fn ($q) => NotasDaLoja::limitar($q, 'comvis_os'))->where('comvis_os.business_id', $businessId)->where('status_etapa', 'cancelada')->where(fn ($q) => $q->whereIn('id', $comDinheiro)
            ->orWhereIn('id', DB::table('comvis_os_mudancas')->where('business_id', $businessId)->where('tipo', 'os_cancelada')->where('valor_cobrar', '>', 0)->where('created_at', '>=', Carbon::today()->subDays(60))->select('os_id')))
            ->orderBy('id')->limit(100)->get() as $os) {
            [$total, , $recebido] = $this->contas($businessId, $os);
            if ($total !== $recebido) {
                $saida[] = ['os_id' => (int) $os->id, 'numero' => (string) $os->numero, 'devolver' => $recebido > $total, 'valor' => self::reais(abs($recebido - $total))] + $this->cliente($businessId, $os);
            }
        }

        return $saida;
    }

    /** @return array{cliente: string|null, telefone: string|null} */
    private function cliente(int $businessId, Os $os): array
    {
        $c = DB::table('comvis_orcamentos as q')->join('contacts as c', fn ($j) => $j->on('c.id', '=', 'q.contato_id')->on('c.business_id', '=', 'q.business_id'))->where('q.business_id', $businessId)->where('q.id', $os->orcamento_id)->first(['c.name', 'c.mobile']);

        return ['cliente' => $c?->name, 'telefone' => $c?->mobile];
    }

    /** @return array{0: int, 1: int, 2: int} total, o que entrou depois do orçamento e o recebido, em centavos */
    private function contas(int $businessId, Os $os): array
    {
        $cancelada = $os->status_etapa === 'cancelada';
        $soma = fn (array $tipos) => self::centavos(DB::table('comvis_os_mudancas')->where('business_id', $businessId)->where('os_id', $os->id)->whereIn('tipo', $tipos)->where('valor_cobrar', '>', 0)->sum('valor_cobrar'));
        $aMais = $soma($cancelada ? array_values(array_diff(OsViraVenda::COBRADOS_NA_VENDA, ['extra_no_local'])) : OsViraVenda::COBRADOS_NA_VENDA);

        return [($cancelada ? $soma(['os_cancelada']) : self::centavos((string) $os->valor_total)) + $aMais, $aMais,
            self::centavos($this->vivos($businessId, (int) $os->id)->sum('valor')) + $this->alemDaOs($businessId, $os)];
    }

    /** Centavos pagos nas vendas além do que saiu da OS; negativo é o que a venda estornou, e volta a faltar. */
    private function alemDaOs(int $businessId, Os $os): int
    {
        return $this->pagoNasVendas($businessId, $this->vendas($businessId, $os)) - self::centavos($this->vivos($businessId, (int) $os->id)->sum('na_venda'));
    }

    /** @return list<int> as vendas das entregas e a da OS */
    private function vendas(int $businessId, Os $os): array
    {
        return DB::table('comvis_faturas_parciais')->where('business_id', $businessId)->where('os_id', $os->id)->orderBy('id')->pluck('transaction_id')->push($os->transaction_id)->filter()->map(fn ($id) => (int) $id)->values()->all();
    }

    /** @param list<int> $vendas @return int centavos já pagos nelas */
    private function pagoNasVendas(int $businessId, array $vendas): int
    {
        return $vendas === [] ? 0 : self::centavos(DB::table('transaction_payments')->where('business_id', $businessId)->whereIn('transaction_id', $vendas)->selectRaw('SUM(IF(is_return = 1, -amount, amount)) as s')->value('s'));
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

    /**
     * As formas que o núcleo aceita nesta empresa, com o Pix na frente. As sete vagas livres do núcleo só entram quando a
     * empresa deu nome a elas; a primeira é o Pix, a mesma da venda rápida do app (RegistrarVendaRapida::FORMAS).
     *
     * @return array<string, string>
     */
    private function formas(int $businessId): array
    {
        $nomes = json_decode((string) DB::table('business')->where('id', $businessId)->value('custom_labels'), true)['payments'] ?? [];
        $formas = ['custom_pay_1' => 'Pix'] + array_map('strval', $this->transacoes->payment_types(null, false, $businessId));
        $formas['custom_pay_1'] = trim((string) ($nomes['custom_pay_1'] ?? '')) ?: 'Pix';

        return array_filter($formas, fn (string $chave) => ! str_starts_with($chave, 'custom_pay_') || $chave === 'custom_pay_1' || trim((string) ($nomes[$chave] ?? '')) !== '', ARRAY_FILTER_USE_KEY);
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
