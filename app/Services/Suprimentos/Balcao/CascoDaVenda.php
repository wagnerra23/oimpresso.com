<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Balcao;

use App\Events\TransactionPaymentAdded;
use App\Services\Loja\LojaException;
use App\Services\Sells\TurnoDoCaixa;
use App\Services\Suprimentos\Painel\Listas;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use App\Transaction;
use App\TransactionPayment;
use App\Utils\TransactionUtil;
use DomainException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Casco cobrado do cliente até ele trazer a peça velha (US-AP-018, regra `casco_na_venda`).
 *
 * O casco NÃO é venda: a loja recebe e fica devendo. Por isso não entra no total da venda, na nota, na comissão nem no
 * faturamento. Entra como pagamento avulso (`transaction_payments` sem venda, `transaction_no` = CSC-<id>, o mesmo desenho
 * do vale-presente) e no turno de quem recebeu, marcado como dinheiro que não é receita.
 *
 * O valor sai do cadastro (`cascos_das_pecas`), nunca da tela. Cada devolução trava a linha do casco: duas telas não
 * devolvem duas vezes. Cobrado = devolvido + o que ainda está com a loja, no centavo: a última devolução leva o resto.
 *
 * DECISÃO DO CONTADOR, em aberto: o que fazer com o casco que o cliente não veio buscar. Aqui ele só fica à vista.
 */
final class CascoDaVenda
{
    public const REGRA = 'casco_na_venda';

    /** Marca do pagamento do casco, no `transaction_no`. */
    public const MARCA = 'CSC-';

    /** Dias para trazer a peça velha, quando a empresa liga a regra sem dizer. Zero = sem prazo. */
    public const PRAZO = 30;

    public function __construct(private readonly RegrasDeSuprimentos $regras, private readonly TransactionUtil $util, private readonly TurnoDoCaixa $turno) {}

    public function ligada(int $empresa): bool
    {
        return $this->regras->ligada($empresa, self::REGRA);
    }

    /** @param list<int> $pecas @return array<int, float> peça => casco por unidade, só as que têm */
    public function valores(int $empresa, array $pecas): array
    {
        return DB::table('cascos_das_pecas')->where('business_id', $empresa)->whereIn('variation_id', $pecas)->where('valor', '>', 0)
            ->pluck('valor', 'variation_id')->map(fn ($v) => round((float) $v, 2))->all();
    }

    /** @return array<string, string> formas oferecidas para o casco entrar e sair, sem a vaga 3 sem nome (UC-S19) */
    public function formas(int $empresa): array
    {
        return app(\App\Services\Sells\FormaDePagamento::class)->semVagaTresSemNome($this->aceitas($empresa), $empresa);
    }

    /** @return array<string, string> inclui a vaga 3 sem nome: a venda feita sem internet ou numa página aberta antes ainda chega com ela */
    private function aceitas(int $empresa): array
    {
        return array_diff_key(array_filter($this->util->payment_types(null, false, $empresa)), ['advance' => true]);
    }

    /**
     * Cobra o casco das peças da venda. Dentro da transação da venda: se não conferir, a venda inteira volta.
     *
     * @param  mixed  $pedido  {metodo, total, trouxe: {peça: quantas velhas o cliente já entregou}}
     */
    public function gravarDaVenda(Transaction $venda, mixed $pedido, int $quem): void
    {
        $empresa = (int) $venda->business_id;
        // Orçamento e rascunho não cobram; caixa que não manda o campo (outro canal) segue como antes.
        if (! is_array($pedido) || ! $this->ligada($empresa) || (string) $venda->getAttribute('status') !== 'final') {
            return;
        }
        $vendidas = DB::table('transaction_sell_lines')->where('transaction_id', $venda->id)->whereNull('parent_sell_line_id')
            ->groupBy('variation_id')->selectRaw('variation_id, SUM(quantity) as q')->pluck('q', 'variation_id');
        $valores = $this->valores($empresa, $vendidas->keys()->map(fn ($v) => (int) $v)->all());
        $trouxe = is_array($pedido['trouxe'] ?? null) ? $pedido['trouxe'] : [];
        $cobrar = [];
        foreach ($valores as $peca => $unitario) {
            $velhas = is_numeric($trouxe[$peca] ?? null) ? round((float) $trouxe[$peca], 4) : 0.0;
            $qtd = round((float) $vendidas[$peca] - max(0.0, $velhas), 4);
            if ($qtd > 0) {
                $cobrar[$peca] = ['quantidade' => $qtd, 'unitario' => $unitario, 'total' => round($qtd * $unitario, 2)];
            }
        }
        $total = round(array_sum(array_column($cobrar, 'total')), 2);
        $naTela = is_numeric($pedido['total'] ?? null) ? round((float) $pedido['total'], 2) : 0.0;
        if ((int) round($total * 100) !== (int) round($naTela * 100)) {
            throw new LojaException('O casco desta venda é '.$this->reais($total).', e a tela mostrou '.$this->reais($naTela).'. Confira e grave de novo.');
        }
        if ($cobrar === []) {
            return;
        }
        $metodo = is_string($pedido['metodo'] ?? null) ? $pedido['metodo'] : '';
        if (! array_key_exists($metodo, $this->aceitas($empresa))) {
            throw new LojaException('Diga como o cliente pagou o casco.');
        }
        $prazo = $this->regras->valor($empresa, self::REGRA);
        $dias = is_int($prazo) ? $prazo : self::PRAZO;
        foreach ($cobrar as $peca => $c) {
            $id = (int) DB::table('cascos_cobrados')->insertGetId([
                'business_id' => $empresa, 'location_id' => (int) $venda->location_id, 'transaction_id' => (int) $venda->id, 'venda' => (string) $venda->invoice_no, 'contact_id' => $venda->contact_id,
                'variation_id' => $peca, 'quantidade' => $c['quantidade'], 'valor_unitario' => $c['unitario'], 'valor_total' => $c['total'], 'metodo' => $metodo,
                'devolver_ate' => $dias > 0 ? now()->addDays($dias)->toDateString() : null, 'created_by' => $quem, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $pagamento = $this->dinheiro($empresa, $id, $c['total'], $metodo, $quem, true, "Casco da venda {$venda->invoice_no}");
            $this->movimento($empresa, $id, 'cobrado', $c['quantidade'], $c['total'], null, (int) $pagamento->id, $quem);
        }
    }

    /** O que ainda falta o cliente trazer. */
    public static function falta(object $casco): float
    {
        return round((float) $casco->quantidade - (float) $casco->quantidade_devolvida - (float) $casco->quantidade_recusada, 4);
    }

    /** O cliente trouxe a peça velha: devolve o dinheiro. Quem chama abre a transação. @return float quanto devolver */
    public function devolver(int $empresa, int $id, float $quantidade, string $metodo, int $quem): float
    {
        $casco = $this->travar($empresa, $id);
        $this->conferir($casco, $quantidade);
        if ($casco->devolver_ate !== null && $casco->devolver_ate < now()->toDateString()) {
            throw new DomainException('O prazo para trazer a peça velha terminou em '.date('d/m/Y', (int) strtotime((string) $casco->devolver_ate)).'. O casco não é devolvido.');
        }
        if (! array_key_exists($metodo, $this->aceitas($empresa))) {
            throw new DomainException('Diga como o dinheiro foi devolvido.');
        }

        return $this->pagarDeVolta($casco, $quantidade, $metodo, 'devolvido', 'Devolução do casco', $quem);
    }

    /** Casco quebrado ou de outra peça: fica registrado e não devolve dinheiro. Quem chama abre a transação. */
    public function recusar(int $empresa, int $id, float $quantidade, string $motivo, int $quem): void
    {
        $casco = $this->travar($empresa, $id);
        $this->conferir($casco, $quantidade);
        DB::table('cascos_cobrados')->where('id', $casco->id)->update(['quantidade_recusada' => round((float) $casco->quantidade_recusada + $quantidade, 4), 'updated_at' => now()]);
        $this->movimento($empresa, (int) $casco->id, 'recusado', $quantidade, 0.0, $motivo, null, $quem);
    }

    /**
     * A venda foi cancelada, excluída ou voltou a orçamento: o casco que ainda não tinha sido resolvido é devolvido na forma
     * em que entrou, mesmo fora do prazo. Chamar de novo não devolve de novo.
     */
    public function vendaDesfeita(Transaction $venda): void
    {
        if (! Schema::hasTable('cascos_cobrados')) {
            return;
        }
        $empresa = (int) $venda->business_id;
        $ids = DB::table('cascos_cobrados')->where('business_id', $empresa)->where('transaction_id', $venda->id)->orderBy('id')->pluck('id');
        if ($ids->isEmpty()) {
            return;
        }
        DB::transaction(function () use ($ids, $empresa): void {
            foreach ($ids as $id) {
                $casco = $this->travar($empresa, (int) $id);
                $falta = self::falta($casco);
                if ($falta > 0) {
                    $this->pagarDeVolta($casco, $falta, (string) $casco->metodo, 'desfeito', "Casco da venda {$casco->venda} desfeita", (int) (auth()->id() ?? $casco->created_by));
                }
            }
        });
    }

    private function travar(int $empresa, int $id): \stdClass
    {
        return DB::table('cascos_cobrados')->where('business_id', $empresa)->where('id', $id)->lockForUpdate()->first() ?? throw new DomainException('Este casco não existe mais. Atualize a tela.');
    }

    private function conferir(object $casco, float $quantidade): void
    {
        $falta = self::falta($casco);
        if ($falta <= 0) {
            throw new DomainException('Este casco já foi resolvido.');
        }
        if ($quantidade <= 0 || $quantidade > $falta + 0.00005) {
            throw new DomainException('Só falta resolver '.Listas::br($falta).' deste casco.');
        }
    }

    private function pagarDeVolta(object $casco, float $quantidade, string $metodo, string $tipo, string $nota, int $quem): float
    {
        $empresa = (int) $casco->business_id;
        $devolvida = round((float) $casco->quantidade_devolvida + $quantidade, 4);
        // A última devolução leva o que resta: a soma das partes é o que foi cobrado, sem centavo perdido.
        $valor = $devolvida >= (float) $casco->quantidade - 0.00005
            ? round((float) $casco->valor_total - (float) $casco->valor_devolvido, 2)
            : min(round($quantidade * (float) $casco->valor_unitario, 2), round((float) $casco->valor_total - (float) $casco->valor_devolvido, 2));
        DB::table('cascos_cobrados')->where('id', $casco->id)->update(['quantidade_devolvida' => $devolvida, 'valor_devolvido' => round((float) $casco->valor_devolvido + $valor, 2), 'updated_at' => now()]);
        $pagamento = $valor > 0 ? $this->dinheiro($empresa, (int) $casco->id, $valor, $metodo, $quem, false, $nota) : null;
        $this->movimento($empresa, (int) $casco->id, $tipo, $quantidade, -1 * $valor, null, $pagamento === null ? null : (int) $pagamento->id, $quem);

        return $valor;
    }

    /** Dinheiro que entrou ou saiu sem venda, e a gaveta de quem recebeu ou devolveu. */
    private function dinheiro(int $empresa, int $casco, float $valor, string $metodo, int $quem, bool $entra, string $nota): TransactionPayment
    {
        $ref = $this->util->setAndGetReferenceCount('sell_payment', $empresa);
        $pagamento = TransactionPayment::create([
            'business_id' => $empresa, 'amount' => $valor, 'method' => $metodo, 'payment_type' => $entra ? 'credit' : 'debit', 'is_return' => $entra ? 0 : 1,
            'transaction_no' => self::MARCA.$casco, 'paid_on' => now()->format('Y-m-d H:i:s'), 'created_by' => $quem, 'note' => $nota,
            'payment_ref_no' => $this->util->generateReferenceNumber('sell_payment', $ref, $empresa),
        ]);
        event(new TransactionPaymentAdded($pagamento, ['transaction_type' => 'sell', 'amount' => $valor, 'method' => $metodo, 'account_id' => null]));
        $linha = $this->turno->semVenda($empresa, $quem, $metodo, $valor, $entra, true);
        if ($linha !== null) {
            DB::table('transaction_payments')->where('id', $pagamento->id)->update(['turno_linha_id' => $linha]);
        }

        return $pagamento;
    }

    private function movimento(int $empresa, int $casco, string $tipo, float $quantidade, float $valor, ?string $motivo, ?int $pagamento, int $quem): void
    {
        DB::table('casco_movimentos')->insert(['business_id' => $empresa, 'casco_id' => $casco, 'tipo' => $tipo, 'quantidade' => $quantidade, 'valor' => $valor, 'motivo' => $motivo,
            'transaction_payment_id' => $pagamento, 'created_by' => $quem, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function reais(float $v): string
    {
        return 'R$ '.number_format($v, 2, ',', '.');
    }
}
