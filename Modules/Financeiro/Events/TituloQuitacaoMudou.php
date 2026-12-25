<?php

declare(strict_types=1);

namespace Modules\Financeiro\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Models\TituloBaixa;
use Modules\Financeiro\Services\AgrupamentoDeTitulos;

/**
 * O título passou a quitado, ou deixou de ser quitado sem ser cancelado (estorno da baixa).
 *
 * Porta pública do Financeiro para quem tem documento ligado ao título pela origem (US-RB-066:
 * a fatura recorrente quitada à mão, em dinheiro ou Pix direto, passa a paga). Sai de um único
 * ponto, o `updated` do model `Titulo`, então vale para todo caminho de baixa e estorno que salva
 * o model; quem grava `fin_titulos` por `DB::table()` não passa aqui.
 *
 * Só escalares (Tier 0: o business_id vem do título). Valor em centavos inteiros: o líquido das
 * baixas do título, estornos descontados, retenção incluída. Sai DENTRO da transação da
 * baixa: se ela for desfeita, o que os ouvintes gravaram na mesma conexão é desfeito junto.
 */
final class TituloQuitacaoMudou
{
    use Dispatchable;

    private ?int $centavos;

    private ?string $dataBaixa;

    /**
     * O valor baixado e a data são lidos de `fin_titulo_baixas` só quando um ouvinte pede
     * (`baixadoCentavos()`/`data()`): quem não liga para a origem do título não paga a consulta.
     * Os dois últimos parâmetros existem para os testes de contrato informarem o valor.
     */
    public function __construct(
        public readonly int $businessId,
        public readonly int $tituloId,
        public readonly ?string $origem,
        public readonly ?int $origemId,
        public readonly ?string $origemChave,
        public readonly bool $quitado,
        ?int $baixadoCentavos = null,
        ?string $data = null,
    ) {
        $this->centavos = $baixadoCentavos;
        $this->dataBaixa = $data;
    }

    /** Líquido das baixas do título em centavos inteiros (estornos entram negativos). */
    public function baixadoCentavos(): int
    {
        return $this->centavos ??= (int) (string) (DB::table('fin_titulo_baixas')
            ->where('business_id', $this->businessId)->where('titulo_id', $this->tituloId)
            ->selectRaw('COALESCE(SUM(ROUND(valor_baixa * 100)), 0) AS c')->value('c') ?? '0');
    }

    /**
     * Quitado sem o dinheiro ter entrado: parcela agrupada em outra que o cliente ainda deve, ou perda
     * assumida. Quem emite nota ao receber não pode tratar isto como recebimento. Agrupamento em que o
     * crédito do cliente cobriu tudo não deixa nada a receber e não entra aqui.
     */
    public function semDinheiro(): bool
    {
        return $this->perdaCentavos() > 0 || AgrupamentoDeTitulos::deixouAReceber($this->businessId, $this->tituloId);
    }

    /** Quanto do título foi dado como perda, em centavos (perda estornada não conta). */
    public function perdaCentavos(): int
    {
        return (int) (string) (DB::table('fin_titulo_baixas')
            ->where('business_id', $this->businessId)->where('titulo_id', $this->tituloId)
            ->where('meio_pagamento', TituloBaixa::MEIO_PERDA)
            ->selectRaw('COALESCE(SUM(ROUND(valor_baixa * 100)), 0) AS c')->value('c') ?? '0');
    }

    /**
     * As parcelas que este agrupamento, agora recebido, juntou: cada uma como o próprio título diria.
     * Vazio quando o título não é a parcela nova de um agrupamento.
     *
     * @return list<self>
     */
    public function parcelasAgrupadas(): array
    {
        return array_map(fn (object $t) => new self(
            $this->businessId, (int) $t->id, (string) $t->origem,
            $t->origem_id !== null ? (int) $t->origem_id : null,
            $t->origem_chave !== null ? (string) $t->origem_chave : null,
            $this->quitado,
            data: $this->data(),
        ), AgrupamentoDeTitulos::parcelasDe($this->businessId, $this->origemChave));
    }

    /** Data (Y-m-d) da última baixa que não é estorno nem foi estornada; hoje quando não há. */
    public function data(): string
    {
        if ($this->dataBaixa !== null) {
            return $this->dataBaixa;
        }
        $estornadas = DB::table('fin_titulo_baixas')
            ->where('business_id', $this->businessId)->where('titulo_id', $this->tituloId)
            ->whereNotNull('estorno_de_id')->pluck('estorno_de_id')->all();
        $data = DB::table('fin_titulo_baixas')
            ->where('business_id', $this->businessId)->where('titulo_id', $this->tituloId)
            ->whereNull('estorno_de_id')->whereNotIn('id', $estornadas)
            ->max('data_baixa');

        return $this->dataBaixa = $data !== null ? substr((string) $data, 0, 10) : now()->toDateString();
    }
}
