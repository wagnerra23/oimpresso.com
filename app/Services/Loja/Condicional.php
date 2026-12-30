<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Domain\Devolucao\Exceptions\ConsignacaoRecusada;
use App\Domain\Devolucao\Models\ConsignacaoRemessa;
use App\Services\Acesso\ContasDaPessoa;
use App\Services\Sells\AlcadaDaVenda;
use App\User;
use App\Utils\TransactionUtil;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * O que a condicional (peças que o cliente leva para provar em casa) tem de diferente da consignação, atrás da chave
 * `condicional` (UC-VLOJ-100 a 115). Estoque, acerto e venda seguem no `ConsignacaoDaVenda`.
 *
 *  - Peça fora é crédito dado: o limite do cliente conta o que ele deve, o que já está com ele em condicional e o que
 *    vai levar; o bloqueio por atraso também vale, na saída e no acerto a prazo.
 *  - O preço sai com a promoção do dia e passa pela mesma alçada da venda no caixa: a condicional não é atalho para
 *    vender abaixo do que a vendedora pode.
 *
 * Só confere e lê: não grava nada. Tier 0: a empresa é sempre explícita.
 */
final class Condicional
{
    private const PRAZO_PADRAO = 3;

    public function __construct(
        private readonly RegrasDaLoja $regras,
        private readonly DividaDoCliente $divida,
        private readonly BloqueioPorAtraso $atraso,
        private readonly PromocaoNoCaixa $promocao,
        private readonly AlcadaDaVenda $alcada,
        private readonly TransactionUtil $util,
    ) {}

    public function ligada(int $businessId): bool
    {
        return $this->regras->ligada($businessId, 'condicional');
    }

    /** Dias sugeridos na tela: o número da chave, ou 3. */
    public function prazoPadrao(int $businessId): int
    {
        $valor = $this->regras->valor($businessId, 'condicional');

        return is_int($valor) && $valor > 0 ? min($valor, 90) : self::PRAZO_PADRAO;
    }

    /** O prazo combinado, conferido. */
    public function prazo(?string $devolverAte, string $documento = 'condicional'): Carbon
    {
        if ($devolverAte === null || $devolverAte === '') {
            throw new ConsignacaoRecusada($documento === 'reserva' ? 'Informe até quando a peça fica guardada.' : 'Informe até quando o cliente devolve as peças.');
        }
        try {
            $data = Carbon::createFromFormat('!Y-m-d', $devolverAte);
        } catch (\Throwable) {
            $data = null;
        }
        if (! $data instanceof Carbon || $data->lt(Carbon::today())) {
            throw new ConsignacaoRecusada("O prazo da {$documento} não pode ser antes de hoje.");
        }

        return $data;
    }

    /** Valor do que está hoje com o cliente em condicionais abertas. */
    public function comOCliente(int $businessId, int $contactId): float
    {
        return round((float) DB::table('consignacao_remessa_itens as i')
            ->join('consignacao_remessas as r', 'r.id', '=', 'i.remessa_id')
            ->where('r.business_id', $businessId)->where('i.business_id', $businessId)
            ->where('r.tipo', ConsignacaoRemessa::TIPO_CONDICIONAL)->where('r.contact_id', $contactId)
            ->where('r.estado', ConsignacaoRemessa::ESTADO_ABERTA)
            ->sum(DB::raw('(i.quantidade - i.quantidade_vendida - i.quantidade_devolvida) * i.preco_unitario')), 2);
    }

    /**
     * Preço de hoje de cada peça na loja: o do cadastro, ou o da promoção quando a loja ligou a promoção no caixa.
     *
     * @param  list<int>  $variacoes
     * @return array<int, float>
     */
    public function precos(int $businessId, int $locationId, array $variacoes, int $contactId = 0): array
    {
        $precos = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')
            ->where('p.business_id', $businessId)->whereIn('v.id', $variacoes)
            ->pluck('v.sell_price_inc_tax', 'v.id')->map(fn ($p) => round((float) $p, 2))->all();
        $promocoes = $this->promocao->naVenda($businessId, ['location_id' => $locationId, 'contact_id' => $contactId,
            'products' => array_map(fn (int $v) => ['variation_id' => $v], $variacoes)]);
        foreach ($promocoes as $variacao => $promocao) {
            $precos[$variacao] = round($promocao['preco'], 2);
        }

        return $precos;
    }

    /**
     * Recusa a saída pelo preço (alçada da vendedora), pelo limite de crédito ou por atraso. Na reserva a peça não sai da
     * loja: só o preço é conferido.
     *
     * @param  list<array{variation_id:int, quantidade:float, preco_unitario:float}>  $itens
     */
    public function conferirSaida(int $businessId, int $contactId, int $locationId, array $itens, bool $comCredito = true): void
    {
        $cheios = $this->precos($businessId, $locationId, array_column($itens, 'variation_id'), $contactId);
        $total = 0.0;
        $produtos = [];
        foreach ($itens as $i) {
            $cheio = max($cheios[$i['variation_id']] ?? 0.0, $i['preco_unitario']);
            $total += $i['quantidade'] * $i['preco_unitario'];
            $produtos[] = ['variation_id' => $i['variation_id'], 'quantity' => $i['quantidade'], 'unit_price' => $cheio,
                'unit_price_inc_tax' => $i['preco_unitario'], 'line_discount_type' => 'fixed',
                'line_discount_amount' => round($cheio - $i['preco_unitario'], 4)];
        }
        $total = round($total, 2);
        $usuario = auth()->user();
        $recusa = $usuario instanceof User ? $this->alcada->recusa($usuario, $businessId, ['products' => $produtos,
            'location_id' => $locationId, 'contact_id' => $contactId, 'final_total' => $total, 'origem_tela' => 'condicional']) : null;
        if ($recusa !== null) {
            throw new ConsignacaoRecusada($recusa);
        }
        if (! $comCredito) {
            return;
        }
        $this->conferirCredito($businessId, $contactId, $total, $this->comOCliente($businessId, $contactId), 'Condicional recusada');
    }

    /** No acerto a prazo: o que fica a receber agora, mais o que continua com o cliente. */
    public function conferirAcerto(int $businessId, int $contactId, float $aReceber, float $acertado): void
    {
        $this->conferirCredito($businessId, $contactId, $aReceber, $this->comOCliente($businessId, $contactId) - $acertado, 'Venda a prazo recusada');
    }

    private function conferirCredito(int $businessId, int $contactId, float $valor, float $fora, string $recusada): void
    {
        if ($valor <= 0) {
            return;
        }
        $fora = max(0.0, round($fora, 2));
        $limite = $this->util->isCustomerCreditLimitExeeded(['status' => 'final', 'contact_id' => $contactId, 'final_total' => $valor + $fora], null, false);
        if ($limite !== false) {
            throw new ConsignacaoRecusada("{$recusada}: passa do limite de crédito do cliente. Limite ".self::brl((float) $limite)
                .(ContasDaPessoa::limitada($businessId) ? '' : ', já deve '.self::brl($this->divida->total($businessId, $contactId))).', está com '.self::brl($fora).' em condicional e agora seriam mais '.self::brl($valor).'.');
        }
        $atraso = $this->atraso->recusa($businessId, ['status' => 'final', 'contact_id' => $contactId, 'final_total' => $valor], false, $recusada);
        if ($atraso !== null) {
            throw new ConsignacaoRecusada($atraso);
        }
    }

    /** A vendedora informada é gente da empresa? */
    public function conferirVendedora(int $businessId, ?int $vendedoraId): ?int
    {
        if ($vendedoraId === null || $vendedoraId === 0) {
            return null;
        }
        if (! array_key_exists($vendedoraId, $this->vendedoras($businessId))) {
            throw new ConsignacaoRecusada('Vendedora não encontrada.');
        }

        return $vendedoraId;
    }

    /** @return array<int, string> os mesmos nomes do campo de comissionado da venda */
    public function vendedoras(int $businessId): array
    {
        $soComissionados = DB::table('business')->where('id', $businessId)->value('sales_cmsn_agnt') === 'cmsn_agnt';
        $nomes = $soComissionados ? User::saleCommissionAgentsDropdown($businessId, false) : User::forDropdown($businessId, false);

        return collect($nomes)->map(fn ($n) => trim((string) preg_replace('/\s+/', ' ', (string) $n)))->filter()->all();
    }

    /**
     * Texto pronto para a pessoa copiar ou abrir no WhatsApp. Nada é enviado pelo sistema.
     *
     * @param  list<array{produto:string, em_poder:float}>  $itens
     */
    public function lembrete(string $cliente, string $loja, string $numero, ?string $devolverAte, array $itens): string
    {
        $prazo = $devolverAte === null ? null : Carbon::parse($devolverAte);
        $quando = match (true) {
            $prazo === null => '',
            $prazo->lt(Carbon::today()) => ' O prazo para devolver era '.$prazo->format('d/m/Y').'.',
            $prazo->isToday() => ' O prazo para devolver é hoje.',
            default => ' O prazo para devolver é '.$prazo->format('d/m/Y').'.',
        };
        $pecas = array_map(
            fn (array $i) => '- '.rtrim(rtrim(number_format($i['em_poder'], 4, ',', ''), '0'), ',').' x '.$i['produto'],
            array_values(array_filter($itens, fn (array $i) => $i['em_poder'] > 0)),
        );
        $nome = explode(' ', trim($cliente))[0];

        return "Oi, {$nome}! Aqui é da {$loja}. Passando para lembrar das peças que você levou para provar ({$numero}):\n"
            .implode("\n", $pecas)."\n".trim($quando.' O que você quiser ficar, é só avisar que a gente acerta.');
    }

    private static function brl(float $v): string
    {
        return 'R$ '.number_format($v, 2, ',', '.');
    }
}
