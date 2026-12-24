<?php

declare(strict_types=1);

namespace Modules\Financeiro\Events;

use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Support\Facades\DB;

/**
 * O título passou a quitado, ou deixou de ser quitado sem ser cancelado (estorno da baixa).
 *
 * Porta pública do Financeiro para quem tem documento ligado ao título pela origem (US-RB-066:
 * a fatura recorrente quitada à mão, em dinheiro ou Pix direto, passa a paga). Sai de um único
 * ponto, o `updated` do model `Titulo`, então vale para todo caminho de baixa e estorno que salva
 * o model; quem grava `fin_titulos` por `DB::table()` não passa aqui.
 *
 * Só escalares (Tier 0: o business_id vem do título). Valor em centavos inteiros: o líquido das
 * baixas do título e dos que nasceram dele num pagamento em partes, estornos descontados, retenção incluída. Sai DENTRO da transação da
 * baixa: se ela for desfeita, o que os ouvintes gravaram na mesma conexão é desfeito junto.
 */
final class TituloQuitacaoMudou
{
    use Dispatchable;

    private ?int $centavos;

    private ?string $dataBaixa;

    /** @var list<int>|null */
    private ?array $titulos = null;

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

    /**
     * O mesmo aviso no título de origem, quando este nasceu de um pagamento em partes (`titulo_pai_id`): a origem e
     * a chave ficam só no primeiro. null = este não tem pai, ou o pai não tem origem_chave.
     */
    public function noTituloDeOrigem(): ?self
    {
        $id = $this->tituloId;
        for ($nivel = 0; $nivel < 12; $nivel++) {
            $pai = DB::table('fin_titulos as t')->join('fin_titulos as p', 'p.id', '=', 't.titulo_pai_id')
                ->where('t.business_id', $this->businessId)->where('p.business_id', $this->businessId)->where('t.id', $id)
                ->first(['p.id', 'p.origem', 'p.origem_id', 'p.origem_chave']);
            if ($pai === null) {
                return null;
            }
            $id = (int) $pai->id;
            if ($pai->origem_chave !== null) {
                return new self($this->businessId, $id, (string) $pai->origem,
                    $pai->origem_id !== null ? (int) $pai->origem_id : null, (string) $pai->origem_chave, $this->quitado);
            }
        }

        return null;
    }

    /** @return list<int> o título e os que nasceram dele em pagamentos em partes */
    private function titulos(): array
    {
        if ($this->titulos !== null) {
            return $this->titulos;
        }
        $ids = $fronteira = [$this->tituloId];
        for ($nivel = 0; $nivel < 12 && $fronteira !== []; $nivel++) {
            $filhos = DB::table('fin_titulos')->where('business_id', $this->businessId)
                ->whereIn('titulo_pai_id', $fronteira)->pluck('id')->map(fn ($v) => (int) $v)->all();
            $fronteira = array_values(array_diff($filhos, $ids));
            $ids = array_merge($ids, $fronteira);
        }

        return $this->titulos = $ids;
    }

    /** Líquido das baixas em centavos inteiros (estornos entram negativos). */
    public function baixadoCentavos(): int
    {
        return $this->centavos ??= (int) (string) (DB::table('fin_titulo_baixas')
            ->where('business_id', $this->businessId)->whereIn('titulo_id', $this->titulos())
            ->selectRaw('COALESCE(SUM(ROUND(valor_baixa * 100)), 0) AS c')->value('c') ?? '0');
    }

    /** Data (Y-m-d) da última baixa que não é estorno nem foi estornada; hoje quando não há. */
    public function data(): string
    {
        if ($this->dataBaixa !== null) {
            return $this->dataBaixa;
        }
        $estornadas = DB::table('fin_titulo_baixas')
            ->where('business_id', $this->businessId)->whereIn('titulo_id', $this->titulos())
            ->whereNotNull('estorno_de_id')->pluck('estorno_de_id')->all();
        $data = DB::table('fin_titulo_baixas')
            ->where('business_id', $this->businessId)->whereIn('titulo_id', $this->titulos())
            ->whereNull('estorno_de_id')->whereNotIn('id', $estornadas)
            ->max('data_baixa');

        return $this->dataBaixa = $data !== null ? substr((string) $data, 0, 10) : now()->toDateString();
    }
}
