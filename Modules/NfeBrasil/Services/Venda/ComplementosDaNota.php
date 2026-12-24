<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Venda;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;

/**
 * O que a empresa pode acrescentar à nota da venda, cada parte com a sua chave (FuncoesDoFiscal). Sem
 * chave ligada devolve os dados iguais, e o XML não muda. Nenhuma parte altera valor ou imposto da nota.
 */
final class ComplementosDaNota
{
    /**
     * @param array<string,mixed> $dados o que vai para NfeService::emitir
     * @return array<string,mixed>
     */
    public static function aplicar(array $dados, object $venda, bool $separada = false): array
    {
        $biz = (int) $venda->business_id;
        $ligadas = FuncoesDoFiscal::ligadas($biz);
        if ($ligadas === []) {
            return $dados;
        }
        $ajustes = FuncoesDoFiscal::ajustes($biz);
        $nfe = (string) ($dados['modelo'] ?? '55') === '55';

        if ($nfe && in_array('parcelas', $ligadas, true)) {
            $dados['cobranca'] = self::cobranca($venda, (array) $dados['pag'], $separada);
        }
        if ($nfe && in_array('pedido', $ligadas, true)
            && ($pedido = trim((string) ($venda->{$ajustes['pedido_campo']} ?? ''))) !== '') {
            foreach ($dados['dets'] as &$det) {
                $det['xped'] = mb_substr($pedido, 0, 15); // xPed: até 15 caracteres
            }
            unset($det);
        }
        if ($nfe && in_array('autorizados', $ligadas, true)) {
            $dados['autorizados'] = $ajustes['autorizados'];
        }
        if (in_array('tributos', $ligadas, true) && (! $nfe || (string) ($dados['dest']['ind_ie_dest'] ?? '') === '9')) {
            $dados = self::tributos($dados, (float) $ajustes['tributos_pct']);
        }
        $obs = trim((string) preg_replace('/\s+/u', ' ', html_entity_decode(strip_tags((string) ($venda->additional_notes ?? '')))));
        if ($obs !== '' && in_array('observacao', $ligadas, true)) {
            $dados['inf_cpl'] = mb_substr(trim(($dados['inf_cpl'] ?? '') . ' ' . $obs), 0, 5000);
        }

        return $dados;
    }

    /**
     * Fatura e parcelas do que ficou a prazo. O total é o mesmo que a nota mostra como "a prazo"; os
     * vencimentos vêm das parcelas da venda no Financeiro e, sem elas, do prazo da venda.
     *
     * @param list<array<string,mixed>> $pag
     * @return array{numero:string,total:float,parcelas:list<array{numero:string,vencimento:string,valor:float}>}|null
     */
    public static function cobranca(object $venda, array $pag, bool $separada = false): ?array
    {
        $prazo = (int) round(100 * array_sum(array_column(array_filter($pag, fn ($p) => ($p['indpag'] ?? 0) === 1), 'vpag')));
        if ($prazo <= 0) {
            return null;
        }
        $hoje = now()->toDateString();
        $partes = DB::table('fin_titulos')->where('business_id', (int) $venda->business_id)->where('tipo', 'receber')
            ->where('origem', 'venda')->where('origem_id', (int) $venda->id)->whereIn('status', ['aberto', 'parcial'])
            ->whereNull('deleted_at')->orderBy('vencimento')->orderBy('id')->get(['vencimento', 'valor_aberto'])
            ->map(fn ($t) => ['v' => max($hoje, (string) $t->vencimento), 'c' => (int) round((float) $t->valor_aberto * 100)])
            ->filter(fn ($t) => $t['c'] > 0)->values()->all();

        // As parcelas só valem se fecham com o a prazo da nota. Venda separada leva a parte de cada uma.
        $soma = array_sum(array_column($partes, 'c'));
        if ($separada && $soma > $prazo) {
            foreach ($partes as &$p) {
                $p['c'] = intdiv($p['c'] * $prazo, $soma);
            }
            unset($p);
            $partes[count($partes) - 1]['c'] += $prazo - array_sum(array_column($partes, 'c'));
        } elseif ($soma !== $prazo) {
            $partes = [['v' => max($hoje, self::vencimento($venda)), 'c' => $prazo]];
        }
        $numero = mb_substr((string) ($venda->invoice_no ?: $venda->id), 0, 60);

        return ['numero' => $numero, 'total' => $prazo / 100, 'parcelas' => array_map(fn ($p, $i) => [
            'numero' => sprintf('%03d', $i + 1), 'vencimento' => $p['v'], 'valor' => $p['c'] / 100,
        ], $partes, array_keys($partes))];
    }

    private static function vencimento(object $venda): string
    {
        if (! empty($venda->due_date)) {
            return Carbon::parse($venda->due_date)->toDateString();
        }
        $data = Carbon::parse($venda->transaction_date ?? now());
        $n = (int) ($venda->pay_term_number ?? 0);

        return (($venda->pay_term_type ?? '') === 'months' ? $data->addMonthsNoOverflow($n) : $data->addDays($n))->toDateString();
    }

    /**
     * Valor aproximado dos tributos (Lei 12.741/2012, Decreto 8.264/2014): o percentual que o contador
     * informou ou, no regime normal, a soma do imposto calculado na própria nota.
     *
     * @param array<string,mixed> $dados
     * @return array<string,mixed>
     */
    private static function tributos(array $dados, float $pct): array
    {
        $total = 0.0;
        $base = 0.0;
        foreach ($dados['dets'] as &$det) {
            $valor = (float) $det['vprod'] - (float) ($det['vdesc'] ?? 0);
            $v = $pct > 0 ? round($valor * $pct / 100, 2) : round(
                (float) ($det['icms']['vicms'] ?? 0) + (float) ($det['icms']['st']['vicmsst'] ?? 0) + (float) ($det['ipi']['vipi'] ?? 0)
                + (float) ($det['pis']['vpis'] ?? 0) + (float) ($det['cofins']['vcofins'] ?? 0)
                + (float) ($det['ibscbs']['valor_ibs'] ?? 0) + (float) ($det['ibscbs']['valor_cbs'] ?? 0),
                2,
            );
            $det['vtottrib'] = $v;
            $total += $v;
            $base += $valor;
        }
        unset($det);
        if ($total <= 0 || $base <= 0) {
            foreach ($dados['dets'] as &$det) {
                unset($det['vtottrib']);
            }
            unset($det);

            return $dados;
        }
        $n = fn (float $v) => number_format($v, 2, ',', '.');
        $dados['inf_cpl'] = trim(($dados['inf_cpl'] ?? '') . ' Valor aproximado dos tributos: R$ ' . $n($total)
            . ' (' . $n($total / $base * 100) . '%), Lei 12.741/2012.');

        return $dados;
    }
}
