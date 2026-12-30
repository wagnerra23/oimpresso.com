<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Contact;
use App\Domain\Devolucao\Services\PrazoDaTroca;
use App\Services\Acesso\ContasDaPessoa;
use App\Utils\TransactionUtil;
use Illuminate\Support\Carbon;

/**
 * Venda a prazo para quem está atrasada (chave `bloqueio_por_atraso`, UC-VLOJ-07..09).
 *
 * O valor da chave é a tolerância em dias: com 10, a parcela vencida há 11 dias barra. Desligada, nada muda.
 * À vista passa sempre. O administrador da empresa libera (mesma alçada da troca fora do prazo). O cliente
 * padrão do balcão é de todos: atraso nele não é de ninguém, então não barra.
 *
 * Só recusa: não grava nada.
 */
final class BloqueioPorAtraso
{
    public function __construct(
        private readonly RegrasDaLoja $regras,
        private readonly DividaDoCliente $divida,
        private readonly TransactionUtil $util,
    ) {}

    /**
     * Mensagem de recusa, ou null se pode vender.
     *
     * @param  array<string, mixed>  $input  o pedido da tela
     * @param  string  $recusada  o que foi recusado (a condicional usa a mesma regra com o nome dela)
     */
    public function recusa(int $businessId, array $input, bool $formatado = true, string $recusada = 'Venda a prazo recusada'): ?string
    {
        $tolerancia = (int) $this->regras->valor($businessId, 'bloqueio_por_atraso');
        if ($tolerancia < 1
            || ($input['status'] ?? null) !== 'final'
            || ($input['type'] ?? null) === 'sales_order'
            || ($input['sub_type'] ?? null) === 'bonificacao'
            || $this->util->ficaAReceber($input, $formatado) <= 0) {
            return null;
        }
        $cliente = Contact::query()->where('business_id', $businessId)->find((int) ($input['contact_id'] ?? 0));
        if ($cliente === null || (int) $cliente->is_default === 1 || PrazoDaTroca::podeForaDoPrazo($businessId)) {
            return null;
        }

        $hoje = Carbon::today();
        $vencido = $this->divida->vencido($businessId, (int) $cliente->id, $hoje->copy()->subDays($tolerancia)->toDateString());
        if ($vencido === null) {
            return null;
        }
        $dias = (int) Carbon::parse($vencido['desde'])->diffInDays($hoje);

        // A regra olha a dívida inteira; o valor só aparece para quem vê todas as contas.
        $quanto = ContasDaPessoa::limitada($businessId) ? 'conta vencida, a' : 'R$ '.number_format($vencido['valor'] / 100, 2, ',', '.').' vencido, a parcela';

        return $recusada.": este cliente tem {$quanto} mais antiga há {$dias} dias. A loja aceita até {$tolerancia} ".($tolerancia === 1 ? 'dia' : 'dias')
            .' de atraso. Receba o que está vencido, venda à vista ou peça a liberação ao administrador da empresa.';
    }
}
