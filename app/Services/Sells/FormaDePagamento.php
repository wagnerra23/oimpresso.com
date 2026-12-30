<?php

declare(strict_types=1);

namespace App\Services\Sells;

use Illuminate\Support\Facades\DB;

/**
 * O nome da forma de pagamento da venda, para a pessoa ler: na lista, na gaveta, na página, no papel e no PDF. Vale para
 * o pagamento gravado na venda e para a baixa feita no Financeiro. Só lê.
 */
final class FormaDePagamento
{
    /** Rótulo de cada meio de pagamento da baixa do Financeiro (`fin_titulo_baixas.meio_pagamento`). */
    private const MEIOS_DO_FINANCEIRO = [
        'dinheiro' => 'Dinheiro', 'pix' => 'PIX', 'boleto' => 'Boleto', 'cartao_credito' => 'Cartão de crédito',
        'cartao_debito' => 'Cartão de débito', 'transferencia' => 'Transferência', 'cheque' => 'Cheque', 'vale' => 'Vale',
        'retencao' => 'Imposto retido', 'desconto' => 'Desconto',
    ];

    /** Quitam a conta, mas não são forma de pagar: ficam na lista de recebimentos e fora da "forma". */
    private const NAO_SAO_FORMA = ['retencao', 'desconto'];

    /**
     * As formas em que a venda foi paga, sem repetir e na ordem: primeiro as da própria venda, depois as recebidas pelo
     * Financeiro. Troco, desconto e imposto retido não são forma de pagar. Nulo = ninguém pagou ainda.
     *
     * @param  iterable<\App\TransactionPayment>  $pagamentos
     * @param  list<array{id: int, data: string, meio: string, valor: float}>  $recebimentos
     * @param  array<string, string>  $nomes  de `nomesDaEmpresa()`
     */
    public function formas(iterable $pagamentos, array $recebimentos, array $nomes = []): ?string
    {
        $formas = [];
        foreach ($pagamentos as $p) {
            if (! $p->is_return) {
                $formas[] = self::forma((string) $p->method, (string) $p->transaction_no, $nomes);
            }
        }
        foreach ($recebimentos as $r) {
            $formas[] = self::formaDoFinanceiro($r['meio']);
        }

        return implode(' + ', array_unique(array_filter($formas))) ?: null;
    }

    /** O nome da forma de pagamento gravada na venda; vazio = venda sem pagamento. */
    public static function forma(string $metodo, string $referencia = '', array $nomes = []): ?string
    {
        return trim($nomes[$metodo] ?? '') ?: match ($metodo) {
            'cash' => 'Dinheiro',
            'card' => 'Cartão',
            'bank_transfer' => 'Transferência',
            'cheque' => 'Cheque',
            'other' => 'Outro',
            'custom_pay_1' => 'PIX',
            'custom_pay_2' => 'Boleto',
            'custom_pay_3' => 'Crediário',
            // O mesmo rótulo da tela Caixa; o vale-presente grava como adiantamento, com a referência dele.
            'advance' => str_starts_with($referencia, \App\Services\Loja\ValePresente::USO) ? 'Vale-presente' : 'Adiantamento',
            '' => null,
            default => str_starts_with($metodo, 'custom_pay_') ? 'Outra forma' : ucfirst($metodo),
        };
    }

    /**
     * As formas que a tela da venda oferece: a vaga livre 1 ou 2 que a empresa não nomeou é "PIX" ou "Boleto", como a lista
     * mostra depois, e não "Pagamento personalizado 1". O código gravado é o mesmo.
     *
     * Se a empresa já tem um PIX ou um boleto em outra vaga, a livre não muda, para não haver dois com o mesmo nome.
     *
     * @param  array<string, string>  $tipos  de `Util::payment_types()`
     * @param  list<string|null>  $emUso  as formas que esta venda já tem gravadas
     * @return array<string, string>
     */
    public function nomesParaEscolher(array $tipos, int $businessId, array $emUso = []): array
    {
        $tipos = $this->semVagaTresSemNome($tipos, $businessId, $emUso);
        $daEmpresa = $this->nomesDaEmpresa($businessId);
        foreach (['custom_pay_1' => 'PIX', 'custom_pay_2' => 'Boleto'] as $vaga => $nome) {
            if (isset($tipos[$vaga]) && trim($daEmpresa[$vaga] ?? '') === '' && preg_grep('/\b'.$nome.'\b/iu', $daEmpresa) === []) {
                $tipos[$vaga] = $nome;
            }
        }

        return $tipos;
    }

    /**
     * Tira a vaga 3 que a empresa não nomeou: ela grava a venda como paga, e a lista a chama de "Crediário", que é a prazo.
     * Fica quando a empresa deu nome a ela ou quando a venda já a usa: sem a opção, a tela antiga trocaria a forma ao salvar.
     *
     * @param  array<string, string>  $tipos  de `Util::payment_types()`
     * @param  list<string|null>  $emUso  as formas que esta venda já tem gravadas
     * @return array<string, string>
     */
    public function semVagaTresSemNome(array $tipos, int $businessId, array $emUso = []): array
    {
        if (! in_array('custom_pay_3', $emUso, true) && trim($this->nomesDaEmpresa($businessId)['custom_pay_3'] ?? '') === '') {
            unset($tipos['custom_pay_3']);
        }

        return $tipos;
    }

    /** Nulo quando o meio não é forma de pagar (desconto, imposto retido). */
    public static function formaDoFinanceiro(string $meio): ?string
    {
        return in_array($meio, self::NAO_SAO_FORMA, true) ? null : self::nomeDoMeio($meio);
    }

    public static function nomeDoMeio(string $meio): string
    {
        return self::MEIOS_DO_FINANCEIRO[$meio] ?? 'Outra forma';
    }

    /**
     * As vagas livres de forma de pagamento com o nome que a empresa deu (ex.: custom_pay_2 = Vale).
     *
     * @return array<string, string>
     */
    public function nomesDaEmpresa(int $businessId): array
    {
        $nomes = json_decode((string) DB::table('business')->where('id', $businessId)->value('custom_labels'), true)['payments'] ?? [];

        return is_array($nomes) ? array_map('strval', array_filter($nomes, 'is_scalar')) : [];
    }
}
