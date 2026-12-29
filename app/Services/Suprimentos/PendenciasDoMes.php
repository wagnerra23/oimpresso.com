<?php

declare(strict_types=1);

namespace App\Services\Suprimentos;

use App\Services\Suprimentos\Assuntos\EstoqueNaContabilidade;
use Illuminate\Support\Facades\DB;

/**
 * O que ainda está em aberto num mês do estoque, para a pessoa ver antes de fechar (US-ESTOQUE-080). Só lê. Depois de fechado,
 * o documento que ficou para trás só entra com data nova.
 */
final class PendenciasDoMes
{
    public function __construct(private readonly RegrasDeSuprimentos $regras, private readonly FechamentoMensal $fechamento, private readonly EstoqueNaContabilidade $contabilidade) {}

    /**
     * @param  list<string>  $meses  AAAA-MM
     * @return array<string, list<string>> mês => frases, vazio = nada pendente
     */
    public function dos(int $empresa, array $meses, bool $verCusto): array
    {
        if ($meses === []) {
            return [];
        }
        $contado = $this->contado($empresa, max($meses));
        $saldos = DB::table('estoque_saldo_contabil')->where('business_id', $empresa)->whereIn('mes', $meses)->get()->keyBy('mes');
        $compara = $this->regras->ligada($empresa, 'estoque_na_contabilidade');
        $saida = [];
        foreach ($meses as $mes) {
            $frases = [];
            foreach ($contado[$mes] ?? [] as $o => $n) {
                $frases[] = $n.' '.($n === 1 ? self::NOMES[$o][0] : self::NOMES[$o][1]);
            }
            $antes = array_sum(array_map('array_sum', array_filter($contado, fn ($m) => (string) $m < $mes, ARRAY_FILTER_USE_KEY)));
            if ($antes > 0) {
                $frases[] = "{$antes} ".($antes === 1 ? 'pendência' : 'pendências').' de meses anteriores ainda abertos, que fecham junto';
            }
            $saldo = $saldos->get($mes);
            if ($compara && $saldo === null) {
                $frases[] = 'O saldo do contador não foi informado';
            } elseif ($compara && $saldo->explicacao === null) {
                $dif = $this->contabilidade->diferenca($empresa, $mes, (float) $saldo->valor);
                if (abs($dif) >= 0.01) {
                    $frases[] = 'O estoque não bate com o contador e falta explicar'.($verCusto ? ': diferença de R$ '.number_format($dif, 2, ',', '.') : '');
                }
            }
            $saida[$mes] = $frases;
        }

        return $saida;
    }

    /** @var array<string, array{0: string, 1: string}> */
    private const NOMES = [
        'compra' => ['compra ainda não recebida', 'compras ainda não recebidas'],
        'venda' => ['venda em rascunho', 'vendas em rascunho'],
        'transferencia' => ['transferência sem terminar', 'transferências sem terminar'],
        'ordem' => ['ordem de fabricação sem terminar', 'ordens de fabricação sem terminar'],
        'contagem' => ['contagem de estoque sem terminar', 'contagens de estoque sem terminar'],
    ];

    /** Do primeiro dia aberto até o fim do último mês pedido. @return array<string, array<string, int>> mês => [o quê => quantos] */
    private function contado(int $empresa, string $ultimo): array
    {
        $vigente = $this->fechamento->vigente($empresa);
        $depoisDe = $vigente === null ? null : \Carbon\Carbon::createFromFormat('!Ymd', (string) $vigente)?->addDay()->toDateString();
        $limite = \Carbon\Carbon::parse($ultimo.'-01')->addMonth()->toDateString();
        $documentos = DB::table('transactions')->where('business_id', $empresa)->where('transaction_date', '<', $limite)
            ->when($depoisDe !== null, fn ($q) => $q->where('transaction_date', '>=', $depoisDe))
            ->where(fn ($q) => $q
                ->where(fn ($w) => $w->where('type', 'purchase')->whereIn('status', ['draft', 'pending', 'ordered']))
                ->orWhere(fn ($w) => $w->where('type', 'sell_transfer')->whereIn('status', ['draft', 'pending', 'in_transit']))
                ->orWhere(fn ($w) => $w->where('type', 'production_purchase')->whereIn('status', ['draft', 'pending']))
                // Orçamento e proposta não são pendência do estoque: podem nunca virar venda.
                ->orWhere(fn ($w) => $w->where('type', 'sell')->where('status', 'draft')->where('is_quotation', 0)->where(fn ($s) => $s->whereNull('sub_status')->orWhere('sub_status', ''))))
            ->selectRaw("DATE_FORMAT(transaction_date, '%Y-%m') as mes, CASE type WHEN 'purchase' THEN 'compra' WHEN 'sell' THEN 'venda' WHEN 'sell_transfer' THEN 'transferencia' ELSE 'ordem' END as o, COUNT(*) as n")
            ->groupBy('mes', 'o')->get();
        $contagens = DB::table('estoque_contagens')->where('business_id', $empresa)->whereIn('status', ['aberta', 'fechada'])->whereRaw('COALESCE(aberta_em, created_at) < ?', [$limite])
            ->when($depoisDe !== null, fn ($q) => $q->whereRaw('COALESCE(aberta_em, created_at) >= ?', [$depoisDe]))
            ->selectRaw("DATE_FORMAT(COALESCE(aberta_em, created_at), '%Y-%m') as mes, 'contagem' as o, COUNT(*) as n")->groupBy('mes')->get();
        $saida = [];
        foreach ($documentos->concat($contagens) as $x) {
            $saida[(string) $x->mes][(string) $x->o] = (int) $x->n;
        }

        return $saida;
    }
}
