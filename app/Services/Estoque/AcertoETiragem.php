<?php

declare(strict_types=1);

namespace App\Services\Estoque;

use App\Contracts\Fabricacao\OrdemDeFabricacao;
use App\Services\Suprimentos\Painel\Listas;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use App\Transaction;
use DomainException;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * A perda do acerto (malas) separada da perda da tiragem na ordem de fabricação (US-ESTOQUE-041, regra `acerto_e_tiragem`).
 *
 *   previsto = base + acerto + tiragem      (2.500 + 200 + 3% de 2.500 = 2.775)
 *   usado    = base + acerto real + tiragem real
 *
 * A base é o que a ordem pedia do insumo antes das perdas. O consumo da ordem é a soma: por isso o custo, a reserva e a baixa
 * são os de sempre, sem segundo caminho. Enquanto ninguém aponta o usado, a ordem consome o previsto.
 *
 * `acertar`, `trocou` e `dividiu` acompanham o que outras telas mudam na ordem e valem mesmo com a regra desligada, para o
 * registro que já existe não mentir. Tier 0 (ADR 0093): empresa explícita.
 */
final class AcertoETiragem
{
    public const REGRA = 'acerto_e_tiragem';

    private const FOLGA = 0.001;

    /** O formulário da ordem refaz o consumo com duas casas. */
    private const FOLGA_DA_TELA = 0.02;

    private const PARTILHA = ['pecas', 'base', 'acerto', 'tiragem', 'acerto_real', 'tiragem_real'];

    public function __construct(private readonly RegrasDeSuprimentos $regras) {}

    public function ligada(int $empresa): bool
    {
        return $this->regras->ligada($empresa, self::REGRA);
    }

    public function prever(int $empresa, int $ordemId, int $variacao, float $acerto, float $pct, int $quem): void
    {
        $ordem = $this->rascunho($empresa, $ordemId);
        if ($this->planos($empresa, $ordemId)->contains('variation_id', $variacao)) {
            throw new DomainException('Esta ordem já tem a perda prevista para este material. Use Mudar.');
        }
        $base = $this->consumo($empresa, $ordemId, $variacao);
        if ($base <= 0) {
            throw new DomainException('Esta ordem não usa esse material.');
        }
        $acerto = $this->inteiro($variacao, $acerto);
        $tiragem = $this->inteiro($variacao, $base * $pct / 100);
        if ($acerto + $tiragem <= 0) {
            throw new DomainException('Informe a perda do acerto ou a da tiragem.');
        }
        DB::table('mfg_acertos')->insert(['business_id' => $empresa, 'transaction_id' => $ordemId, 'variation_id' => $variacao, 'pecas' => $this->pecas($ordem), 'base' => $base,
            'acerto' => $acerto, 'tiragem_pct' => $pct, 'tiragem' => $tiragem, 'created_by' => $quem, 'created_at' => now(), 'updated_at' => now()]);
        $this->usar($empresa, $ordem, $variacao, $base + $acerto + $tiragem);
    }

    /** Muda a previsão. Com o usado já apontado, o consumo da ordem segue o apontado. */
    public function mudar(int $empresa, int $planoId, float $acerto, float $pct): void
    {
        [$p, $ordem] = $this->abrir($empresa, $planoId);
        $acerto = $this->inteiro((int) $p->variation_id, $acerto);
        $tiragem = $this->inteiro((int) $p->variation_id, $p->base * $pct / 100);
        DB::table('mfg_acertos')->where('id', $p->id)->update(['acerto' => $acerto, 'tiragem_pct' => $pct, 'tiragem' => $tiragem, 'updated_at' => now()]);
        if ($p->acerto_real === null) {
            $this->usar($empresa, $ordem, (int) $p->variation_id, $p->base + $acerto + $tiragem);
        }
    }

    /** O que se perdeu de verdade em cada uma. Apontar de novo corrige, não soma. */
    public function apontar(int $empresa, int $planoId, float $acerto, float $tiragem, int $quem): void
    {
        [$p, $ordem] = $this->abrir($empresa, $planoId);
        DB::table('mfg_acertos')->where('id', $p->id)->update(['acerto_real' => $acerto, 'tiragem_real' => $tiragem, 'apontado_em' => now(), 'apontado_por' => $quem, 'updated_at' => now()]);
        $this->usar($empresa, $ordem, (int) $p->variation_id, $p->base + $acerto + $tiragem);
    }

    /** Sem perda prevista nem apontada: a ordem volta a consumir só a base. */
    public function tirar(int $empresa, int $planoId): void
    {
        [$p, $ordem] = $this->abrir($empresa, $planoId);
        DB::table('mfg_acertos')->where('id', $p->id)->delete();
        $this->usar($empresa, $ordem, (int) $p->variation_id, (float) $p->base);
    }

    /**
     * A ordem foi editada em outra tela. Mudou a quantidade e o consumo só acompanhou na proporção: a base e a tiragem
     * acompanham, o acerto não (a máquina acerta uma vez só). Se a pessoa digitou outro consumo, ou a ordem já foi
     * finalizada, vale o que está nela, e a base é o que sobra depois das perdas.
     */
    public function acertar(int $empresa, int $ordemId): void
    {
        $planos = $this->planos($empresa, $ordemId);
        if ($planos->isEmpty()) {
            return;
        }
        $ordem = Transaction::where('business_id', $empresa)->where('type', 'production_purchase')->findOrFail($ordemId);
        $pecas = $this->pecas($ordem);
        foreach ($planos as $p) {
            $variacao = (int) $p->variation_id;
            $usa = $this->consumo($empresa, $ordemId, $variacao);
            if ($usa <= 0) {
                DB::table('mfg_acertos')->where('id', $p->id)->delete();

                continue;
            }
            $antes = $this->total($p);
            $vezes = $p->pecas > 0 ? $pecas / $p->pecas : 1.0;
            $mudouPecas = abs($pecas - $p->pecas) > self::FOLGA;
            if (! $mudouPecas && abs($usa - $antes) <= self::FOLGA) {
                continue;
            }
            $naProporcao = $mudouPecas && abs($usa - $antes * $vezes) <= self::FOLGA_DA_TELA;
            if ($naProporcao && (int) $ordem->getAttribute('mfg_is_final') !== 1 && $this->ligada($empresa)) {
                $base = round($p->base * $vezes, 4);
                $novo = ['base' => $base, 'tiragem' => $this->inteiro($variacao, $base * $p->tiragem_pct / 100)];
                $this->usar($empresa, $ordem, $variacao, $this->total((object) ($novo + (array) $p)));
            } elseif ($p->acerto_real !== null) {
                $novo = ['base' => round($usa - $p->acerto_real - $p->tiragem_real, 4)];
            } else {
                $base = round(($usa - $p->acerto) / (1 + $p->tiragem_pct / 100), 4);
                $novo = ['base' => $base, 'tiragem' => round($usa - $p->acerto - $base, 4)];
            }
            if ($novo['base'] <= 0) {
                throw new DomainException($this->nome($empresa, $variacao).': a quantidade da ordem não cobre a perda de acerto e de tiragem já registrada. Mude a perda antes.');
            }
            DB::table('mfg_acertos')->where('id', $p->id)->update($novo + ['pecas' => $pecas, 'updated_at' => now()]);
        }
    }

    /** O insumo da ordem foi trocado por outro: a perda prevista e a apontada vão junto. */
    public function trocou(int $empresa, int $ordemId, int $de, int $para): void
    {
        $planos = $this->planos($empresa, $ordemId)->keyBy('variation_id');
        if ($de === $para || (! $planos->has($de) && ! $planos->has($para))) {
            return;
        }
        // Com o mesmo papel em duas linhas não há como dizer de qual delas foi a perda.
        if ($planos->has($para) || $this->consumo($empresa, $ordemId, $de) > 0) {
            throw new DomainException('Esta ordem tem perda de acerto e de tiragem registrada para este material. Troque o material inteiro, por um que ela ainda não use, ou tire a perda antes.');
        }
        DB::table('mfg_acertos')->where('id', $planos[$de]->id)->update(['variation_id' => $para, 'updated_at' => now()]);
        $this->acertar($empresa, $ordemId);
    }

    /** Uma parte da ordem virou outra ordem: as perdas se repartem na mesma proporção, e a soma das duas é a de antes. */
    public function dividiu(int $empresa, int $ordemId, int $parteId, float $r): void
    {
        foreach ($this->planos($empresa, $ordemId) as $p) {
            $parte = [];
            $resta = [];
            foreach (self::PARTILHA as $campo) {
                $parte[$campo] = $p->{$campo} === null ? null : round($p->{$campo} * $r, 4);
                $resta[$campo] = $p->{$campo} === null ? null : round($p->{$campo} - $parte[$campo], 4);
            }
            DB::table('mfg_acertos')->insert($parte + ['transaction_id' => $parteId, 'updated_at' => now()] + array_diff_key((array) $p, ['id' => 0]));
            DB::table('mfg_acertos')->where('id', $p->id)->update($resta + ['updated_at' => now()]);
        }
    }

    public function tem(int $empresa, int $ordemId, int $variacao): bool
    {
        return DB::table('mfg_acertos')->where('business_id', $empresa)->where('transaction_id', $ordemId)->where('variation_id', $variacao)->exists();
    }

    /** O que a ordem consome por este registro: o apontado, ou o previsto enquanto ninguém apontou. */
    private function total(\stdClass $p): float
    {
        return round($p->base + ($p->acerto_real ?? $p->acerto) + ($p->tiragem_real ?? $p->tiragem), 4);
    }

    /** @return Collection<int, \stdClass> */
    private function planos(int $empresa, int $ordemId): Collection
    {
        // Quase toda ordem não tem registro: travar uma busca vazia seguraria a de quem está criando o seu.
        $ids = DB::table('mfg_acertos')->where('business_id', $empresa)->where('transaction_id', $ordemId)->pluck('id');

        return $ids->isEmpty() ? new Collection() : DB::table('mfg_acertos')->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
    }

    /** @return array{0: \stdClass, 1: Transaction} */
    private function abrir(int $empresa, int $planoId): array
    {
        // A ordem é travada antes do registro, como em todo caminho que mexe nela.
        $ordemId = DB::table('mfg_acertos')->where('business_id', $empresa)->where('id', $planoId)->value('transaction_id') ?? throw new DomainException('Este registro não existe mais. Atualize a tela.');
        $ordem = $this->rascunho($empresa, (int) $ordemId);
        $p = DB::table('mfg_acertos')->where('business_id', $empresa)->where('id', $planoId)->lockForUpdate()->first() ?? throw new DomainException('Este registro não existe mais. Atualize a tela.');

        return [$p, $ordem];
    }

    private function rascunho(int $empresa, int $ordemId): Transaction
    {
        $ordem = Transaction::where('business_id', $empresa)->where('type', 'production_purchase')->where('id', $ordemId)->lockForUpdate()->first();
        if ($ordem === null || (int) $ordem->getAttribute('mfg_is_final') === 1) {
            throw new DomainException('Só dá para mexer na perda enquanto a ordem está em rascunho.');
        }

        return $ordem;
    }

    private function usar(int $empresa, Transaction $ordem, int $variacao, float $quantidade): void
    {
        app(OrdemDeFabricacao::class)->usar($empresa, $ordem, $variacao, round($quantidade, 4));
    }

    private function consumo(int $empresa, int $ordemId, int $variacao): float
    {
        return round((float) DB::table('transaction_sell_lines as l')->join('transactions as c', 'c.id', '=', 'l.transaction_id')->where('c.business_id', $empresa)->where('c.type', 'production_sell')
            ->where('c.mfg_parent_production_purchase_id', $ordemId)->where('l.variation_id', $variacao)->sum('l.quantity'), 4);
    }

    /** Peças da ordem, boas e perdidas, na unidade do estoque: as perdidas são digitadas na unidade da ordem. */
    private function pecas(Transaction $ordem): float
    {
        $linha = DB::table('purchase_lines as l')->leftJoin('units as u', 'u.id', '=', 'l.sub_unit_id')->where('l.transaction_id', $ordem->id)->first(['l.quantity', 'u.base_unit_multiplier']);

        return round((float) $linha?->quantity + (float) $ordem->getAttribute('mfg_wasted_units') * ((float) $linha?->base_unit_multiplier ?: 1.0), 4);
    }

    /** Material contado inteiro (folha) não se perde pela metade: arredonda para cima. */
    private function inteiro(int $variacao, float $quantidade): float
    {
        $quebra = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->leftJoin('units as u', 'u.id', '=', 'p.unit_id')->where('v.id', $variacao)->value('u.allow_decimal');

        return (int) $quebra === 1 ? round($quantidade, 4) : ceil(round($quantidade, 4));
    }

    private function nome(int $empresa, int $variacao): string
    {
        return Listas::nomes($empresa, [$variacao])[$variacao] ?? 'Material';
    }
}
