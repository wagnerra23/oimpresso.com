<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Domain\Devolucao\Models\DevolucaoOcorrencia;
use App\Domain\Devolucao\Services\AprovacaoDaDevolucao;
use App\Domain\Devolucao\Services\DescontoDaVendaNaDevolucao;
use App\Domain\Devolucao\Services\FinanceiroDaDevolucao;
use App\Domain\Devolucao\Services\InspecaoDaDevolucao;
use App\Domain\Devolucao\Services\OcorrenciaDevolucaoVenda;
use App\Domain\Devolucao\Services\PrazoDaTroca;
use App\Exceptions\SellReturnExceedsSold;
use App\Transaction;
use App\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Cupom de presente e troca de presente (casos P19 e P47, chave `cupom_de_presente`, UC-VLOJ-215 a 219).
 *
 * Quem ganhou a roupa traz o cupom sem preço. A loja acha a venda pelo código, escolhe a peça e dá o vale a ELA, e não a
 * quem comprou. Para não estragar o presente, o que sai daqui não diz quem comprou, quanto custou cada peça nem o total da
 * venda: só o valor do crédito, que ela vai receber.
 *
 * A devolução é a de sempre (ocorrência, estoque, prazo da troca, alçada e inspeção), pelo valor que foi pago. Só muda para
 * quem vai o saldo.
 *
 * Tier 0: a venda é sempre a da empresa, numa loja que a pessoa pode usar.
 */
final class TrocaDePresente
{
    /** O código de barras do cupom: P + o número interno da venda. O número da venda também serve, digitado. */
    private const PREFIXO = 'P';

    public function __construct(
        private readonly RegrasDaLoja $regras,
        private readonly OcorrenciaDevolucaoVenda $ocorrencias,
        private readonly FinanceiroDaDevolucao $financeiro,
        private readonly DescontoDaVendaNaDevolucao $desconto,
        private readonly PrazoDaTroca $prazo,
    ) {}

    public function ligada(int $businessId): bool
    {
        return $this->regras->ligada($businessId, 'cupom_de_presente');
    }

    public function enderecoDoCupom(int $businessId, int $vendaId, ?string $status = null): ?string
    {
        if (! $this->ligada($businessId)) {
            return null;
        }
        $status ??= (string) DB::table('transactions')->where('business_id', $businessId)->where('id', $vendaId)->value('status');

        return $status === 'final' ? "/vendas/{$vendaId}/cupom-de-presente" : null;
    }

    public static function codigo(int $vendaId): string
    {
        return self::PREFIXO.$vendaId;
    }

    /** Acha a venda pelo código do cupom ou pelo número dela. */
    public function achar(int $businessId, string $codigo, User $user): Transaction
    {
        $codigo = trim($codigo);
        $vendas = $this->vendas($businessId, $user);
        if (preg_match('/^'.self::PREFIXO.'(\d{1,10})$/i', $codigo, $m)) {
            $achada = (clone $vendas)->where('id', (int) $m[1])->first();
            if ($achada !== null) {
                return $achada;
            }
        }
        $achadas = $codigo === '' ? collect() : $vendas->where('invoice_no', $codigo)->limit(2)->get();
        if ($achadas->count() > 1) {
            throw new SellReturnExceedsSold('Há mais de uma venda com este número. Leia o código de barras do cupom.');
        }

        return $achadas->first() ?? throw new SellReturnExceedsSold('Nenhuma venda com este código. Confira o cupom de presente.');
    }

    /** A venda pelo id, no alcance da pessoa. 404 fora dele. */
    public function venda(int $businessId, int $vendaId, User $user): Transaction
    {
        return $this->vendas($businessId, $user)->where('id', $vendaId)->firstOrFail();
    }

    /**
     * As peças da venda, sem preço.
     *
     * @return list<array{linha: int, nome: string, tamanho: ?string, sku: string, quantidade: float, podem_voltar: float}>
     */
    public function pecas(int $businessId, Transaction $venda): array
    {
        $saldos = $this->ocorrencias->saldoPorLinha($businessId, (int) $venda->id);

        return DB::table('transaction_sell_lines as l')->join('products as p', 'p.id', '=', 'l.product_id')
            ->join('variations as v', 'v.id', '=', 'l.variation_id')
            ->where('l.transaction_id', $venda->id)->where('p.business_id', $businessId)->whereNull('l.parent_sell_line_id')
            ->where('l.children_type', '<>', 'combo')->orderBy('l.id')
            ->get(['l.id', 'l.quantity', 'p.name', 'p.type', 'v.name as tamanho', 'v.sub_sku'])
            ->map(fn (object $l) => ['linha' => (int) $l->id, 'nome' => (string) $l->name, 'tamanho' => $l->type === 'variable' ? (string) $l->tamanho : null,
                'sku' => (string) $l->sub_sku, 'quantidade' => (float) $l->quantity, 'podem_voltar' => $saldos[(int) $l->id]['saldo'] ?? 0.0])->values()->all();
    }

    /**
     * Quanto as peças escolhidas valem de crédito: o que foi pago por elas.
     *
     * @param  array<int, float>  $pecas  linha da venda => quantidade
     */
    public function credito(int $businessId, Transaction $venda, array $pecas): float
    {
        return PrecoPagoDaLinha::peloValorPago(fn () => round($this->ocorrencias->simular($businessId, (int) $venda->id, $this->itens($pecas), $this->opcoes($venda))['total'], 2));
    }

    /**
     * Recebe a peça e dá o vale a quem trouxe. Tudo ou nada.
     *
     * @param  array<int, float>  $pecas  linha da venda => quantidade
     */
    public function trocar(int $businessId, Transaction $venda, array $pecas, int $contatoId, int $userId): DevolucaoOcorrencia
    {
        $itens = $this->itens($pecas);
        $this->prazo->conferir($businessId, $venda, $itens);

        return PrecoPagoDaLinha::peloValorPago(fn () => DB::transaction(function () use ($businessId, $venda, $itens, $contatoId, $userId) {
            $opcoes = $this->opcoes($venda);
            $o = $this->ocorrencias->criarRascunho($businessId, (int) $venda->id, $itens, $opcoes
                + ['motivo_geral' => 'Troca de presente', 'canal' => DevolucaoOcorrencia::CANAL_TELA, 'created_by' => $userId]);
            $this->financeiro->guardarEscolha($businessId, $o, ['opcao' => DevolucaoOcorrencia::FIN_VALE, 'presente_contact_id' => $contatoId]);
            $this->desconto->conferir($venda, $o->refresh(), null, true, $opcoes);
            app(AprovacaoDaDevolucao::class)->conferir($businessId, $o->refresh());
            $o = $this->ocorrencias->confirmar($businessId, (int) $o->id);
            app(InspecaoDaDevolucao::class)->conferirCompleta($businessId, $o);

            return $this->ocorrencias->receber($businessId, (int) $o->id);
        }));
    }

    /** @return array{desconto_tipo: string, desconto_valor: float} o desconto geral da venda, para o crédito ser o que foi pago */
    private function opcoes(Transaction $venda): array
    {
        $pct = $this->desconto->percentual($venda);
        if ($pct === null) {
            throw new SellReturnExceedsSold('O desconto gravado nesta venda não dá para ler. Registre a troca pela tela de Devolução.');
        }

        return ['desconto_tipo' => 'percentage', 'desconto_valor' => $pct];
    }

    /**
     * @param  array<int, float>  $pecas
     * @return list<array{sell_line_id: int, quantidade: float, resolucao: string, motivo: string}>
     */
    private function itens(array $pecas): array
    {
        $itens = [];
        foreach ($pecas as $linha => $quantidade) {
            if ($quantidade > 0) {
                $itens[] = ['sell_line_id' => (int) $linha, 'quantidade' => $quantidade, 'resolucao' => 'devolver', 'motivo' => 'desistencia'];
            }
        }
        if ($itens === []) {
            throw new SellReturnExceedsSold('Escolha a peça que está voltando.');
        }

        return $itens;
    }

    /** @return Builder<Transaction> */
    private function vendas(int $businessId, User $user): Builder
    {
        $permitidas = $user->permitted_locations($businessId);

        return Transaction::query()->where('business_id', $businessId)->where('type', 'sell')->where('status', 'final')
            ->when($permitidas !== 'all', fn ($q) => $q->whereIn('location_id', (array) $permitidas));
    }
}
