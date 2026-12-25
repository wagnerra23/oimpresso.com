<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Business;
use App\Contact;
use App\Services\Sells\PlanoDeParcelasDaVenda;
use App\Transaction;
use App\Utils\TransactionUtil;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O que o carnê e a promissória imprimem (chave `crediario`). Só lê, e só valores gravados.
 *
 * As parcelas da venda vêm do plano (`sell_parcelas`); a situação de cada uma vem do título dela, para o
 * carnê reimpresso não cobrar de novo o que já foi pago ou renegociado. Se o total da venda mudou depois do
 * plano, o plano não vale mais: devolve nulo em vez de imprimir valor errado.
 */
final class CarneImpresso
{
    public function __construct(
        private readonly AcrescimoPorAtraso $acrescimo,
        private readonly AutorizadosDaCliente $autorizados,
        private readonly TransactionUtil $util,
    ) {}

    /** @return array<string, mixed>|null */
    public function daVenda(Transaction $venda): ?array
    {
        $empresa = (int) $venda->business_id;
        $plano = PlanoDeParcelasDaVenda::daVenda($empresa, (int) $venda->id);
        if ($plano === [] || $plano[0]['total'] !== PlanoDeParcelasDaVenda::centavos($venda->final_total)) {
            return null;
        }
        $situacoes = $this->situacoes($empresa, (int) $venda->id);
        $n = count($plano);
        $quem = $this->autorizados->quemRetirou($empresa, (int) $venda->id);

        return $this->montar($empresa, (int) $venda->contact_id, 'Venda '.$venda->invoice_no, substr((string) $venda->transaction_date, 0, 10),
            array_map(fn (array $p) => [
                'numero' => $p['numero'], 'de' => $n, 'centavos' => $p['centavos'], 'vencimento' => $p['vencimento'],
                'situacao' => $situacoes[$p['numero']]['situacao'] ?? 'aberta',
                // Paga em parte (UC-VLOJ-242): o papel cobra só o que falta.
                'falta' => min($p['centavos'], $situacoes[$p['numero']]['falta'] ?? $p['centavos']),
            ], $plano), $quem === null ? null : Crediario::rotulo($quem), (int) $venda->location_id);
    }

    /**
     * @param  list<array{numero: int, de: int, centavos: int, vencimento: string, situacao: string, falta?: int}>  $parcelas
     * @return array<string, mixed>
     */
    public function montar(int $businessId, int $contactId, string $referencia, string $emissao, array $parcelas, ?string $retirou = null, ?int $lojaId = null): array
    {
        $empresa = Business::query()->findOrFail($businessId);
        $cliente = Contact::query()->where('business_id', $businessId)->findOrFail($contactId);
        $loja = DB::table('business_locations')->where('business_id', $businessId)
            ->when($lojaId, fn ($q) => $q->where('id', $lojaId))->whereNull('deleted_at')->orderBy('id')->first(['name', 'city', 'mobile']);
        $total = array_sum(array_column($parcelas, 'centavos'));

        return [
            'empresa' => (string) $empresa->name,
            'empresa_doc' => (string) ($empresa->tax_number_1 ?? ''),
            'loja' => (string) ($loja->name ?? ''),
            'cidade' => (string) ($loja->city ?? ''),
            'telefone' => (string) ($loja->mobile ?? ''),
            'cliente' => (string) ($cliente->name ?: $cliente->supplier_business_name),
            'cliente_doc' => (string) ($cliente->tax_number ?? ''),
            'cliente_endereco' => implode(', ', array_filter([(string) $cliente->getAttribute('address_line_1'), (string) $cliente->city, (string) $cliente->state])),
            'referencia' => $referencia,
            'emissao' => $emissao,
            'parcelas' => $parcelas,
            'total' => $total,
            'total_extenso' => $this->extenso($total),
            'encargos' => $this->acrescimo->frase($businessId),
            'retirou' => $retirou,
        ];
    }

    /**
     * Situação de cada parcela da venda pelo título dela: aberta, paga ou substituida (renegociada), e quanto falta em
     * centavos. A parte recebida que o Financeiro separou só conta se o recebimento dela foi desfeito.
     *
     * @return array<int, array{situacao: string, falta: int}>
     */
    private function situacoes(int $businessId, int $transactionId): array
    {
        if (! Schema::hasTable('fin_titulos')) {
            return [];
        }
        $saida = [];
        $titulos = DB::table('fin_titulos')->where('business_id', $businessId)->where('origem', 'venda')->where('origem_id', $transactionId)
            ->where('tipo', 'receber')->whereNull('deleted_at')->get(['id', 'parcela_numero', 'status', 'valor_aberto']);
        foreach ($titulos as $t) {
            $reaberto = (float) DB::table('fin_titulos')->where('business_id', $businessId)->where('titulo_pai_id', $t->id)->where('origem', 'manual')
                ->where('tipo', 'receber')->whereNull('deleted_at')->whereIn('status', ['aberto', 'parcial'])->sum('valor_aberto');
            $fechado = in_array($t->status, ['quitado', 'cancelado'], true);
            $falta = PlanoDeParcelasDaVenda::centavos(($fechado ? 0.0 : (float) $t->valor_aberto) + $reaberto);
            if (! $fechado || $falta > 0) {
                $saida[(int) ($t->parcela_numero ?? 1)] = ['situacao' => 'aberta', 'falta' => $falta];

                continue;
            }
            // Cancelada com o plano valendo = o pagamento feito na venda já cobriu a parcela.
            $emDinheiro = $t->status === 'cancelado' || (float) DB::table('fin_titulo_baixas')->where('business_id', $businessId)
                ->where('titulo_id', $t->id)->where('meio_pagamento', '!=', 'compensacao')->sum('valor_baixa') > 0.005;
            $saida[(int) ($t->parcela_numero ?? 1)] = ['situacao' => $emDinheiro ? 'paga' : 'substituida', 'falta' => 0];
        }

        return $saida;
    }

    /** 15050 → "cento e cinquenta reais e cinquenta centavos". Vazio sem a extensão intl. */
    private function extenso(int $centavos): string
    {
        [$reais, $resto] = [intdiv($centavos, 100), $centavos % 100];
        $porExtenso = fn (int $n) => (string) $this->util->numToWord($n, 'pt_BR');
        if ($porExtenso(1) === '') {
            return '';
        }
        $partes = array_filter([
            $reais > 0 ? $porExtenso($reais).($reais === 1 ? ' real' : ($reais % 1000000 === 0 ? ' de reais' : ' reais')) : null,
            $resto > 0 ? $porExtenso($resto).($resto === 1 ? ' centavo' : ' centavos') : null,
        ]);

        return implode(' e ', $partes);
    }
}
