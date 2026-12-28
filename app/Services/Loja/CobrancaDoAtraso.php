<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Contact;
use App\Services\Sells\PagamentoDaVendaPeloFinanceiro;
use App\Services\Sells\PlanoDeParcelasDaVenda;
use App\Transaction;
use App\TransactionPayment;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Multa e juros quando a dívida é recebida fora da tela do Financeiro: pela ficha da cliente, pela venda e pela API
 * (chave `juros_no_crediario`, UC-VLOJ-590 a 595).
 *
 * ⚠️ TIER 0 — VALOR. A conta é a do AcrescimoPorAtraso, a mesma do Financeiro, em centavos:
 *   - parcela a parcela, a que vence antes primeiro; em cada uma, multa e juros antes do principal;
 *   - o que não cobre a multa e os juros de uma parcela é recusado com a conta, nunca cortado;
 *   - no pagamento da venda, `amount` é só o principal (é ele que quita a venda); multa e juros vão em colunas próprias, e
 *     delas para as mesmas colunas da baixa do Financeiro. Entrou no caixa: a soma das três.
 */
final class CobrancaDoAtraso
{
    /** A mesma permissão da tela do Financeiro. */
    public const PERMISSAO_DISPENSAR = 'financeiro.juros.dispensar';

    public function __construct(private readonly AcrescimoPorAtraso $acrescimo, private readonly DividaDoCliente $divida) {}

    public function ligada(int $businessId): bool
    {
        return $this->acrescimo->taxas($businessId) !== null;
    }

    /** A pessoa pediu para dispensar a multa e os juros? Sem a permissão, 403. Com a chave desligada não há o que dispensar. */
    public static function dispensa(Request $request, int $businessId): bool
    {
        if (! $request->boolean('dispensar_acrescimo') || ! app(self::class)->ligada($businessId)) {
            return false;
        }
        abort_unless((bool) $request->user()?->can(self::PERMISSAO_DISPENSAR), 403, 'Seu usuário não pode dispensar multa e juros.');

        return true;
    }

    /**
     * Fila de quem recebe ou muda pagamento da mesma conta: a cliente (se há crédito ou multa em jogo), a conta e os títulos
     * dela, sempre nesta ordem. Chamar logo depois de abrir a transação e ANTES de qualquer leitura comum, inclusive a da
     * chave: é a primeira leitura que fixa a foto do banco, e quem lê antes da fila não vê o que o outro caixa gravou
     * (UC-VLOJ-623). Por isso `$travaCliente` vem pronto, lido antes da transação.
     */
    public static function entrarNaFila(Transaction $conta, bool $travaCliente): void
    {
        if ($travaCliente && ! empty($conta->contact_id)) {
            Contact::query()->whereKey($conta->contact_id)->lockForUpdate()->value('id');
        }
        app(PagamentoDaVendaPeloFinanceiro::class)->travar((int) $conta->business_id, (int) $conta->id);
    }

    /**
     * O que cada parcela em aberto da cliente deve em `$em`; só as da `$venda`, se informada. Sem ela, entram as dos acordos,
     * que não têm venda. Com a chave desligada, multa e juros são zero.
     *
     * @return list<array{venda: Transaction|null, acordo?: string, valor: int, vencimento: string, titulo: int|null, dias: int, multa: int, juros: int}> centavos
     */
    public function parcelas(int $businessId, int $contactId, string $em, ?int $venda = null): array
    {
        $taxas = $this->acrescimo->taxas($businessId);
        $saida = [];
        $todas = [...$this->divida->parcelas($businessId, $contactId), ...($venda === null ? $this->divida->acordos($businessId, $contactId) : [])];
        usort($todas, fn (array $a, array $b) => $a['vencimento'] <=> $b['vencimento']); // mantém a ordem das vendas no mesmo dia
        foreach ($todas as $p) {
            if ($venda !== null && (int) $p['venda']?->id !== $venda) {
                continue;
            }
            $d = ['dias' => 0, 'multa' => 0, 'juros' => 0];
            if ($taxas !== null) {
                $pagoAte = $p['titulo'] === null ? $this->pagoAteSemTitulo((int) $p['venda']?->id) : $p['pago_ate'];
                $d = AcrescimoPorAtraso::calcular($p['valor'], $p['vencimento'], $em, $taxas, $pagoAte);
            }
            $saida[] = ['venda' => $p['venda'], 'valor' => $p['valor'], 'vencimento' => $p['vencimento'], 'titulo' => $p['titulo']] + $d
                + (isset($p['acordo']) ? ['acordo' => $p['acordo']] : []);
        }

        return $saida;
    }

    /**
     * Reparte o recebido pelas parcelas, na ordem. O que passar de tudo volta em `sobra`.
     *
     * @template T of array{valor: int, multa: int, juros: int, dias: int, vencimento: string}
     *
     * @param  list<T>  $parcelas
     * @return array{partes: list<array{parcela: T, principal: int, multa: int, juros: int, dispensado: int}>, sobra: int}
     *
     * @throws LojaException o que resta não cobre a multa e os juros da parcela seguinte
     */
    public static function repartir(array $parcelas, int $recebido, bool $dispensar): array
    {
        $partes = [];
        $resto = $recebido;
        foreach ($parcelas as $p) {
            if ($resto <= 0) {
                break;
            }
            [$multa, $juros] = $dispensar ? [0, 0] : [$p['multa'], $p['juros']];
            if ($resto <= $multa + $juros) {
                $ate = $recebido - $resto;
                throw new LojaException('O valor não cobre a multa e os juros da parcela vencida em '.Carbon::parse($p['vencimento'])->format('d/m/Y').': '
                    .self::conta($p['valor'], $multa, $juros).'. Receba '.($ate > 0 ? self::rs($ate).' (até a parcela anterior) ou ' : '').'mais de '.self::rs($ate + $multa + $juros).'.');
            }
            $principal = min($resto - $multa - $juros, $p['valor']);
            $resto -= $principal + $multa + $juros;
            $partes[] = ['parcela' => $p, 'principal' => $principal, 'multa' => $multa, 'juros' => $juros,
                'dispensado' => $dispensar ? $p['multa'] + $p['juros'] : 0];
        }

        return ['partes' => $partes, 'sobra' => $resto];
    }

    /**
     * O pagamento de uma venda: quanto do recebido é principal, multa e juros. null = nada a cobrar nem a dispensar, e o
     * pagamento segue como sempre.
     *
     * @return array{amount: float, acrescimo_multa: float|null, acrescimo_juros: float|null, acrescimo_detalhe: string|null, note: string|null}|null
     *
     * @throws LojaException quando o valor não cabe no que é devido
     */
    public function doPagamento(Transaction $venda, float $recebido, string $em, bool $dispensar, ?string $nota): ?array
    {
        $biz = (int) $venda->business_id;
        if ($venda->getRawOriginal('type') !== 'sell' || $venda->getRawOriginal('sub_type') === 'bonificacao' || empty($venda->contact_id) || ! $this->ligada($biz)) {
            return null;
        }
        // Dois envios ao mesmo tempo já entraram em fila (`entrarNaFila`, no começo da transação de quem chama).
        $parcelas = $this->parcelas($biz, (int) $venda->contact_id, $em, (int) $venda->id);
        if (array_sum(array_column($parcelas, 'multa')) + array_sum(array_column($parcelas, 'juros')) === 0) {
            $semData = self::repartir($parcelas, (int) round($recebido * 100), true)['partes'];
            $daData = $this->pelaData($biz, (int) $venda->contact_id, $semData, $em, (int) $venda->id);

            return $daData === null ? null
                : ['amount' => $recebido, 'acrescimo_multa' => null, 'acrescimo_juros' => null, 'acrescimo_detalhe' => null, 'note' => self::juntarNota($nota, $daData)];
        }
        $r = self::repartir($parcelas, (int) round($recebido * 100), $dispensar);
        $nota = self::juntarNota($nota, $this->pelaData($biz, (int) $venda->contact_id, $r['partes'], $em, (int) $venda->id));
        if ($r['sobra'] > 0) {
            [$multa, $juros] = $dispensar ? [0, 0] : [array_sum(array_column($parcelas, 'multa')), array_sum(array_column($parcelas, 'juros'))];
            throw new LojaException('O valor passa do devido: '.self::conta((int) array_sum(array_column($parcelas, 'valor')), (int) $multa, (int) $juros).'.');
        }

        return self::campos($r['partes'], $em, $nota);
    }

    /**
     * Data de recebimento anterior a hoje deixa a multa e os juros menores do que são hoje: é dispensar em parte, e pede a
     * mesma permissão (UC-VLOJ-630). Devolve o que escrever na observação, ou nulo se a data não tira nada.
     *
     * @param  list<array{parcela: array<string, mixed>, principal: int, multa: int, juros: int, dispensado: int}>  $partes  de `repartir`, com a conta em `$em`
     *
     * @throws LojaException quem recebe não pode dispensar
     */
    public function pelaData(int $businessId, int $contactId, array $partes, string $em, ?int $venda = null): ?string
    {
        if ($em >= now()->toDateString() || ! $this->ligada($businessId)) {
            return null;
        }
        $chave = fn (array $p): string => $p['venda']?->id.'|'.$p['titulo'].'|'.$p['vencimento'];
        $hoje = [];
        foreach ($this->parcelas($businessId, $contactId, now()->toDateString(), $venda) as $p) {
            $hoje[$chave($p)] = $p['multa'] + $p['juros'];
        }
        $aMenos = 0;
        foreach ($partes as $parte) {
            $p = $parte['parcela'];
            $tira = max(0, ($hoje[$chave($p)] ?? 0) - $p['multa'] - $p['juros']);
            $aMenos += (int) round($tira * $parte['principal'] / max(1, $p['valor'])); // do que fica em aberto, cobra-se depois
        }

        return self::exigirPelaData($aMenos, $em);
    }

    /** A mesma regra para quem já fez a conta (Financeiro e app). @throws LojaException */
    public static function exigirPelaData(int $aMenos, string $em): ?string
    {
        if ($aMenos <= 0) {
            return null;
        }
        $dia = Carbon::parse($em)->format('d/m/Y');
        if (! auth()->user()?->can(self::PERMISSAO_DISPENSAR)) {
            throw new LojaException("Com a data de {$dia}, a multa e os juros ficam ".self::rs($aMenos).' menores do que hoje, e seu usuário não pode dispensar multa e juros. '
                .'Receba com a data de hoje ou peça a quem pode dispensar.');
        }

        return "recebido com data de {$dia}: ".self::rs($aMenos).' a menos de multa e juros';
    }

    public static function juntarNota(?string $nota, ?string $mais): ?string
    {
        $nota = trim((string) $nota);

        return $mais === null ? ($nota === '' ? null : $nota) : mb_substr($nota, 0, 120).($nota === '' ? '' : ' · ').$mais;
    }

    /**
     * Mudar um pagamento já gravado não é a porta de receber a parcela vencida (UC-VLOJ-628). Recusa quando:
     *  - o pagamento levou (ou dispensou) multa e juros e o valor ou o dia muda: a conta dele era outra;
     *  - o valor sobe e a venda deve multa e juros hoje.
     */
    public function recusaAoMudar(Transaction $venda, TransactionPayment $pagamento, float $valor, string $em): ?string
    {
        $antes = (int) round(((float) $pagamento->amount) * 100);
        $novo = (int) round($valor * 100);
        if ($pagamento->is_return || $venda->getRawOriginal('type') !== 'sell') {
            return null;
        }
        if (($novo !== $antes || $em !== substr((string) $pagamento->paid_on, 0, 10)) && ! empty($pagamento->getAttributes()['acrescimo_detalhe'])) {
            return 'Este pagamento levou multa e juros. Para mudar o valor ou a data, apague e receba de novo.';
        }

        return $novo > $antes ? $this->recusaDeReceberNaEdicao($venda) : null;
    }

    /**
     * Editar a venda também não: ela mostra o total da venda, sem multa e juros (UC-VLOJ-627). `$pagamentos` é a lista que a
     * tela mandou; o que já existia pode voltar igual, ou trocar de forma, desde que o recebido não suba.
     *
     * @param  array<array-key, mixed>  $pagamentos
     * @param  callable(mixed): float  $numero
     */
    public function recusaNaVenda(Transaction $venda, array $pagamentos, callable $numero): ?string
    {
        if ($venda->getRawOriginal('type') !== 'sell' || $venda->getRawOriginal('status') !== 'final' || ! $this->ligada((int) $venda->business_id)) {
            return null;
        }
        $gravados = TransactionPayment::query()->where('transaction_id', $venda->id)->where('is_return', 0)->get()->keyBy('id');
        $centavos = fn (mixed $v): int => (int) round($numero($v) * 100);
        $soma = 0;
        $vistos = [];
        foreach ($pagamentos as $p) {
            if (! is_array($p) || ! empty($p['is_return'])) {
                continue;
            }
            $soma += $centavos($p['amount'] ?? 0);
            $vistos[(int) ($p['payment_id'] ?? 0)] = $centavos($p['amount'] ?? 0);
        }
        foreach ($gravados as $id => $g) {
            if (! empty($g->getAttributes()['acrescimo_detalhe']) && ($vistos[(int) $id] ?? null) !== (int) round(((float) $g->amount) * 100)) {
                return 'Um dos pagamentos desta venda levou multa e juros. Para mudar, apague o pagamento e receba de novo.';
            }
        }
        $antes = (int) round($gravados->sum(fn (TransactionPayment $g) => (float) $g->amount) * 100);

        return $soma > $antes ? $this->recusaDeReceberNaEdicao($venda) : null;
    }

    /**
     * Como a venda estava antes da edição, para `conferirPrazo` (UC-VLOJ-781). null = nada a proteger: chave desligada, venda sem
     * multa e juros hoje, ou quem edita pode dispensar.
     *
     * @return array{devido: string, desde: string, vence: string, total: int}|null
     */
    public function antesDaEdicao(Transaction $venda): ?array
    {
        if ($venda->getRawOriginal('type') !== 'sell' || $venda->getRawOriginal('status') !== 'final' || $venda->getRawOriginal('sub_type') === 'bonificacao'
            || empty($venda->contact_id) || ! $this->ligada((int) $venda->business_id) || auth()->user()?->can(self::PERMISSAO_DISPENSAR)) {
            return null;
        }
        $com = array_values(array_filter($this->parcelas((int) $venda->business_id, (int) $venda->contact_id, now()->toDateString(), (int) $venda->id), fn (array $p) => $p['multa'] + $p['juros'] > 0));

        return $com === [] ? null : ['devido' => self::rs((int) array_sum(array_column($com, 'multa')) + (int) array_sum(array_column($com, 'juros'))),
            'desde' => $com[0]['vencimento'], 'vence' => $venda->getDueDateAttribute()->toDateString(), 'total' => (int) round(((float) $venda->final_total) * 100)];
    }

    /**
     * Depois de gravar a venda, dentro da mesma transação: rascunho, data nova, prazo maior ou carnê refeito não apagam a multa e
     * os juros que ela já devia. Antecipar o vencimento pode, e mudar o resto da venda também.
     *
     * @param  array{devido: string, desde: string, vence: string, total: int}|null  $antes
     * @param  array<array-key, mixed>  $input
     *
     * @throws LojaException
     */
    public function conferirPrazo(?array $antes, Transaction $venda, array $input): void
    {
        if ($antes === null) {
            return;
        }
        $total = (int) round(((float) $venda->final_total) * 100);
        $plano = PlanoDeParcelasDaVenda::daVenda((int) $venda->business_id, (int) $venda->id);
        $noCarne = $plano !== [] && $plano[0]['total'] === $antes['total'];
        $vence = $venda->getDueDateAttribute()->toDateString();
        $o_que = match (true) {
            $venda->status !== 'final' => 'Voltar esta venda a rascunho',
            $noCarne && (! empty($input['refazer_parcelas']) || (! empty($input['parcelas_plano']) && $total !== $antes['total'])) => 'Refazer as parcelas',
            // Também com carnê: a 1ª parcela segue a data da venda quando ela muda.
            $vence !== $antes['vence'] && $vence > $antes['desde'] => 'Mudar a data ou o prazo desta venda',
            default => null,
        };
        if ($o_que !== null) {
            throw new LojaException(self::textoDoPrazo($o_que, $antes['devido'], $antes['desde']));
        }
    }

    /** A mesma explicação na venda e no Financeiro. */
    public static function textoDoPrazo(string $oQue, string $devido, string $desde): string
    {
        return "{$oQue} apagaria a multa e os juros da parcela vencida em ".Carbon::parse($desde)->format('d/m/Y').", hoje {$devido}, e seu usuário não pode dispensar multa e juros. "
            .'Receba o que venceu antes, ou peça a quem pode dispensar.';
    }

    private function recusaDeReceberNaEdicao(Transaction $venda): ?string
    {
        if (empty($venda->contact_id) || $venda->getRawOriginal('sub_type') === 'bonificacao' || ! $this->ligada((int) $venda->business_id)) {
            return null;
        }
        $p = $this->parcelas((int) $venda->business_id, (int) $venda->contact_id, now()->toDateString(), (int) $venda->id);
        [$valor, $multa, $juros] = array_map(fn (string $k) => (int) array_sum(array_column($p, $k)), ['valor', 'multa', 'juros']);

        return $multa + $juros === 0 ? null : 'Esta venda tem parcela vencida e deve hoje '.self::conta($valor, $multa, $juros)
            .'. Receba em um pagamento novo, em Receber na venda ou na ficha do cliente: é lá que a multa e os juros entram.';
    }

    /**
     * As colunas do pagamento, somando as partes dele.
     *
     * @param  list<array{parcela: array<string, mixed>, principal: int, multa: int, juros: int, dispensado: int}>  $partes
     * @return array{amount: float, acrescimo_multa: float|null, acrescimo_juros: float|null, acrescimo_detalhe: string, note: string|null}|null
     */
    public static function campos(array $partes, string $em, ?string $nota): ?array
    {
        $soma = fn (string $k): int => (int) array_sum(array_column($partes, $k));
        $dispensado = $soma('dispensado');
        if ($soma('multa') + $soma('juros') + $dispensado === 0) {
            return null;
        }
        // Só a parcela que ficou com parte em aberto guarda a data: as quitadas não cobram mais nada.
        $emAberto = array_values(array_filter(array_map(fn (array $p) => $p['parcela']['titulo'] !== null && $p['principal'] < $p['parcela']['valor']
            && $p['multa'] + $p['juros'] + $p['dispensado'] > 0 ? (int) $p['parcela']['titulo'] : null, $partes)));
        $nota = trim((string) $nota);
        if ($dispensado > 0) {
            $nota = mb_substr($nota, 0, 130).($nota === '' ? '' : ' · ').'multa e juros dispensados: '.self::rs($dispensado);
        }

        return ['amount' => $soma('principal') / 100, 'acrescimo_multa' => $soma('multa') / 100, 'acrescimo_juros' => $soma('juros') / 100,
            'acrescimo_detalhe' => (string) json_encode(['em' => $em, 'dispensado' => $dispensado, 'titulos' => $emAberto]), 'note' => $nota === '' ? null : $nota];
    }

    /** Depois de gravar: a parcela paga em parte já pagou multa e juros até o dia; o pagamento guarda a data de antes. */
    public static function marcar(TransactionPayment $pagamento): void
    {
        $d = self::detalhe($pagamento);
        $antes = [];
        foreach ($d['titulos'] ?? [] as $id) {
            $t = DB::table('fin_titulos')->where('business_id', $pagamento->business_id)->where('id', $id)->lockForUpdate()->first(['metadata']);
            if ($t === null) {
                continue;
            }
            $meta = (array) json_decode((string) $t->metadata, true);
            $antes[$id] = $meta[AcrescimoPorAtraso::PAGO_ATE] ?? null;
            $meta[AcrescimoPorAtraso::PAGO_ATE] = $d['em'];
            DB::table('fin_titulos')->where('id', $id)->update(['metadata' => json_encode($meta)]);
        }
        if ($antes !== []) {
            DB::table('transaction_payments')->where('id', $pagamento->id)->update(['acrescimo_detalhe' => json_encode($d + ['antes' => $antes])]);
        }
    }

    /** Pagamento apagado: a parcela volta a dever desde a data de antes, se nada mais foi recebido depois. */
    public static function desmarcar(TransactionPayment $pagamento): void
    {
        $d = self::detalhe($pagamento);
        foreach ($d['antes'] ?? [] as $id => $antes) {
            $t = DB::table('fin_titulos')->where('business_id', $pagamento->business_id)->where('id', $id)->lockForUpdate()->first(['metadata']);
            $meta = (array) json_decode((string) ($t->metadata ?? ''), true);
            if ($t === null || ($meta[AcrescimoPorAtraso::PAGO_ATE] ?? null) !== ($d['em'] ?? '')) {
                continue;
            }
            unset($meta[AcrescimoPorAtraso::PAGO_ATE]);
            DB::table('fin_titulos')->where('id', $id)->update(['metadata' => json_encode($antes === null ? $meta : $meta + [AcrescimoPorAtraso::PAGO_ATE => $antes])]);
        }
    }

    /**
     * O que a tela mostra antes de receber.
     *
     * @param  list<array{valor: int, multa: int, juros: int, dias: int, vencimento: string}>  $parcelas
     * @return array{principal: float, multa: float, juros: float, total: float, parcelas: list<array{vencimento: string, principal: float, dias: int, multa: float, juros: float, total: float}>}
     */
    public static function resumo(array $parcelas): array
    {
        $soma = fn (string $k): int => (int) array_sum(array_column($parcelas, $k));

        return ['principal' => $soma('valor') / 100, 'multa' => $soma('multa') / 100, 'juros' => $soma('juros') / 100,
            'total' => ($soma('valor') + $soma('multa') + $soma('juros')) / 100,
            'parcelas' => array_map(fn (array $p) => ['vencimento' => $p['vencimento'], 'principal' => $p['valor'] / 100, 'dias' => $p['dias'],
                'multa' => $p['multa'] / 100, 'juros' => $p['juros'] / 100, 'total' => ($p['valor'] + $p['multa'] + $p['juros']) / 100], $parcelas)];
    }

    /** Principal e acréscimo por extenso, para a mensagem. */
    public static function conta(int $principal, int $multa, int $juros): string
    {
        return $multa + $juros === 0 ? self::rs($principal)
            : self::rs($principal).' + '.self::rs($multa).' de multa + '.self::rs($juros).' de juros = '.self::rs($principal + $multa + $juros);
    }

    private static function rs(int $centavos): string
    {
        return 'R$ '.number_format($centavos / 100, 2, ',', '.');
    }

    /** @return array{em?: string, dispensado?: int, titulos?: list<int>, antes?: array<int, string|null>} */
    private static function detalhe(TransactionPayment $pagamento): array
    {
        return (array) json_decode((string) ($pagamento->getAttributes()['acrescimo_detalhe'] ?? ''), true);
    }

    /** Venda sem título no Financeiro: o dia até quando pagou é o do último pagamento que levou (ou dispensou) acréscimo. */
    private function pagoAteSemTitulo(int $vendaId): ?string
    {
        $ultimo = DB::table('transaction_payments')->where('transaction_id', $vendaId)->whereNotNull('acrescimo_detalhe')->max('paid_on');

        return $ultimo === null ? null : substr((string) $ultimo, 0, 10);
    }
}
