<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Contact;
use App\Services\Sells\PlanoDeParcelasDaVenda;
use App\Services\Sells\PlanoDeParcelasInvalido;
use App\Transaction;

/**
 * Venda de balcão em parcelas (chave `crediario`): a tela Sells/Create manda `parcelas_plano[]`, o mesmo
 * formato da Venda V3, e quem confere valor e vencimento e abre um título por parcela é o
 * `PlanoDeParcelasDaVenda`. Aqui ficam só as regras do crediário: cliente com cadastro, vencimentos em ordem
 * e quem retirou. Desligada, o pedido é ignorado e a venda grava como sempre.
 */
final class Crediario
{
    public const REGRA = 'crediario';

    public function __construct(
        private readonly RegrasDaLoja $regras,
        private readonly PlanoDeParcelasDaVenda $plano,
        private readonly AutorizadosDaCliente $autorizados,
    ) {}

    /** Dentro da transação do store: recusa derruba a venda inteira. */
    public function gravarDaVenda(Transaction $venda, mixed $parcelas, mixed $autorizadoId): void
    {
        if (! $this->regras->ligada((int) $venda->business_id, self::REGRA) || $venda->type !== 'sell') {
            return;
        }
        $this->autorizados->registrarRetirada($venda, $autorizadoId);
        if (! is_array($parcelas) || $parcelas === []) {
            return;
        }
        $cliente = Contact::query()->where('business_id', $venda->business_id)->find($venda->contact_id);
        if ($cliente === null || (int) $cliente->is_default === 1) {
            throw new PlanoDeParcelasInvalido('Para vender em parcelas, escolha a cliente no cadastro.');
        }
        $anterior = substr((string) $venda->transaction_date, 0, 10);
        foreach (array_values($parcelas) as $i => $p) {
            $vencimento = is_array($p) ? (string) ($p['vencimento'] ?? '') : '';
            // Formato e valor são do PlanoDeParcelasDaVenda; aqui só a ordem.
            if ($i === 0 ? $vencimento < $anterior : $vencimento <= $anterior) {
                throw new PlanoDeParcelasInvalido('Parcela '.($i + 1).': o vencimento precisa ser depois '.($i === 0 ? 'da venda.' : 'da parcela anterior.'));
            }
            $anterior = $vencimento;
        }
        $this->plano->gravar($venda, $parcelas);
    }

    /** Prop `crediario` da tela da venda. Nula com a chave desligada: a tela não muda. */
    public function props(int $businessId): ?array
    {
        return $this->regras->ligada($businessId, self::REGRA) ? ['maxParcelas' => PlanoDeParcelasDaVenda::MAX_PARCELAS] : null;
    }

    /**
     * Endereços de impressão da venda, só com a chave ligada e plano gravado; e quem retirou.
     *
     * @return array{carne: string|null, promissoria: string|null, retirado_por: string|null}|null
     */
    public function daVenda(int $businessId, int $transactionId): ?array
    {
        if (! $this->regras->ligada($businessId, self::REGRA)) {
            return null;
        }
        $temPlano = PlanoDeParcelasDaVenda::daVenda($businessId, $transactionId) !== [];
        $quem = $this->autorizados->quemRetirou($businessId, $transactionId);

        return $temPlano || $quem !== null ? [
            'carne' => $temPlano ? "/sells/{$transactionId}/carne" : null,
            'promissoria' => $temPlano ? "/sells/{$transactionId}/promissoria" : null,
            'retirado_por' => $quem === null ? null : self::rotulo($quem),
        ] : null;
    }

    /** @param array{nome: string, parentesco: string|null, doc_final: string|null} $quem */
    public static function rotulo(array $quem): string
    {
        return $quem['nome'].($quem['parentesco'] ? " ({$quem['parentesco']})" : '').($quem['doc_final'] ? ", documento final {$quem['doc_final']}" : '');
    }
}
