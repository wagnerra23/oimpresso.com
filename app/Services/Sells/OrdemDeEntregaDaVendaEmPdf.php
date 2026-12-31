<?php

declare(strict_types=1);

namespace App\Services\Sells;

use App\Transaction;
use Barryvdh\DomPDF\Facade\Pdf;
use Barryvdh\DomPDF\PDF as Documento;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;

/**
 * Ordem de entrega da venda em PDF (US-SELL-081 · UC-V462): as peças com medida, o que entrou no caixa e as
 * parcelas que faltam, no mesmo papel, com o lugar da assinatura de quem recebe.
 *
 * Só lê o que está GRAVADO: itens e totais são os do orçamento em PDF, o recebido é o mesmo da gaveta da
 * venda e as parcelas são o plano da venda. Não mostra custo, perda, preço por m² nem a nota interna.
 *
 * Nasce desligada: só a empresa com a função `ordem_de_entrega` tem o papel. Tier 0 (ADR 0093): a venda chega
 * filtrada pela empresa, e toda consulta daqui leva `business_id`.
 */
final class OrdemDeEntregaDaVendaEmPdf
{
    public const VIEW = 'sells.ordem-de-entrega-pdf';

    public const FUNCAO = 'ordem_de_entrega';

    public function __construct(
        private readonly FormaDePagamento $formas,
        private readonly PagamentoDaVendaPeloFinanceiro $financeiro,
    ) {}

    public static function ligada(int $businessId): bool
    {
        return class_exists(RecursosDaGrafica::class) && Schema::hasTable('comvis_recursos')
            && app(RecursosDaGrafica::class)->ligado($businessId, self::FUNCAO);
    }

    /** Endereço do papel, ou null quando a empresa não usa ou a venda não está fechada. */
    public static function endereco(int $businessId, int $vendaId, string $status): ?string
    {
        return $status === 'final' && self::ligada($businessId) ? route('sells.ordem-de-entrega-pdf', ['id' => $vendaId], false) : null;
    }

    /** @return array<string, mixed> */
    public function montar(Transaction $venda): array
    {
        $biz = (int) $venda->business_id;
        $dados = OrcamentoDaVendaEmPdf::montar($venda);
        $recebido = $this->recebido($biz, (int) $venda->id);
        $falta = $this->financeiro->divida($biz, (int) $venda->id, $venda->getRawOriginal('final_total')) / 100;

        return $dados + [
            'loja' => EmpresaNoPapel::de($biz, $venda->location_id ? (int) $venda->location_id : null),
            'telefone' => trim((string) DB::table('contacts')->where('business_id', $biz)->where('id', $venda->contact_id)->value('mobile')),
            'entrega' => trim((string) $venda->getRawOriginal('shipping_address')),
            'vendedor' => (string) (\App\User::where('business_id', $biz)->find((int) $venda->getRawOriginal('created_by'))?->nome_exibicao ?? ''),
            'recebido' => $recebido,
            'parcelas' => $this->parcelas($venda, $dados['total'], $falta),
            'falta' => $falta,
        ];
    }

    public function pdf(Transaction $venda): Documento
    {
        return Pdf::loadView(self::VIEW, $this->montar($venda))->setPaper('a4', 'portrait');
    }

    public static function nomeDoArquivo(string $numero): string
    {
        return 'ordem-de-entrega-'.preg_replace('/[^A-Za-z0-9_-]/', '-', $numero).'.pdf';
    }

    /**
     * O que entrou, na ordem em que entrou: pagamentos da venda (troco com sinal de menos) e baixas do Financeiro.
     *
     * @return list<array{data: string, forma: string, valor: float}>
     */
    private function recebido(int $biz, int $vendaId): array
    {
        $nomes = $this->formas->nomesDaEmpresa($biz);
        $linhas = DB::table('transaction_payments')->where('business_id', $biz)->where('transaction_id', $vendaId)
            ->orderBy('paid_on')->orderBy('id')->get(['paid_on', 'method', 'transaction_no', 'amount', 'is_return'])
            ->map(fn ($p): array => [
                'dia' => substr((string) $p->paid_on, 0, 10),
                'forma' => FormaDePagamento::forma((string) $p->method, (string) $p->transaction_no, $nomes) ?? (string) $p->method,
                'valor' => round((float) $p->amount, 2) * ((int) $p->is_return === 1 ? -1 : 1),
            ])->filter(fn (array $p): bool => $p['valor'] !== 0.0)->values()->all();
        foreach ($this->financeiro->recebimentosForaDaVenda($biz, [$vendaId])[$vendaId] ?? [] as $r) {
            $linhas[] = ['dia' => $r['data'], 'forma' => FormaDePagamento::nomeDoMeio($r['meio']), 'valor' => round((float) $r['valor'], 2)];
        }
        usort($linhas, fn (array $a, array $b): int => $a['dia'] <=> $b['dia']);

        return array_map(fn (array $l): array => ['data' => self::dia($l['dia']), 'forma' => $l['forma'], 'valor' => $l['valor']], $linhas);
    }

    /**
     * O plano gravado na venda. Se o total mudou depois, ele deixou de valer (UC-V436); sem plano, a falta sai
     * numa linha só, no vencimento do prazo da venda.
     *
     * @return list<array{numero: string, vencimento: string, forma: string, valor: float}>
     */
    private function parcelas(Transaction $venda, float $total, float $falta): array
    {
        if ($falta <= 0) {
            return [];
        }
        $plano = Schema::hasTable(PlanoDeParcelasDaVenda::TABELA)
            ? DB::table(PlanoDeParcelasDaVenda::TABELA)->where('business_id', (int) $venda->business_id)->where('transaction_id', $venda->id)
                ->where('total_da_venda', number_format($total, 2, '.', ''))->orderBy('numero')->get()
            : collect();
        if ($plano->isNotEmpty()) {
            return $plano->map(fn ($p): array => [
                'numero' => $p->numero.'/'.$plano->count(), 'vencimento' => self::dia((string) $p->vencimento),
                'forma' => FormaDePagamento::nomeDoMeio((string) $p->forma_pagamento), 'valor' => (float) $p->valor,
            ])->values()->all();
        }
        $prazo = (int) $venda->getRawOriginal('pay_term_number');
        $dia = Carbon::parse($venda->getRawOriginal('transaction_date'));
        $vence = $prazo <= 0 ? null : ($venda->getRawOriginal('pay_term_type') === 'months' ? $dia->copy()->addMonthsNoOverflow($prazo) : $dia->copy()->addDays($prazo));

        return [['numero' => '1/1', 'vencimento' => $vence?->format('d/m/Y') ?? 'na entrega', 'forma' => '', 'valor' => $falta]];
    }

    private static function dia(string $data): string
    {
        return $data === '' ? '' : Carbon::parse($data)->format('d/m/Y');
    }
}
