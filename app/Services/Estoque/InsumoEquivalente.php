<?php

declare(strict_types=1);

namespace App\Services\Estoque;

use App\Contracts\Fabricacao\OrdemDeFabricacao;
use App\Services\Suprimentos\MercadoriaPresa;
use App\Services\Suprimentos\Painel\Listas;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use App\Transaction;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Falta insumo reservado para a ordem: mostra os equivalentes com saldo livre e, se a pessoa escolher, troca (US-ESTOQUE-042,
 * regra `insumo_equivalente`, sobre `reservar_insumo_da_ordem`). O sistema nunca troca sozinho, e guarda quem aceitou.
 *
 * O par é o de `produtos_similares`, o mesmo do balcão de peças: vale nos dois sentidos e só ele (A com B e B com C não fazem A
 * com C). A troca muda o consumo da ordem; a reserva do antigo se solta e a do novo entra no fim da fila dele.
 * Tier 0 (ADR 0093): empresa explícita.
 */
final class InsumoEquivalente
{
    public const REGRA = 'insumo_equivalente';

    private const FOLGA = 0.00005;

    public function __construct(private readonly RegrasDeSuprimentos $regras, private readonly ReservaDoInsumoDaOrdem $reserva, private readonly MercadoriaPresa $presa, private readonly AcertoETiragem $acerto) {}

    public function ligada(int $empresa): bool
    {
        return $this->regras->ligada($empresa, self::REGRA) && $this->reserva->ligada($empresa);
    }

    public function ligar(int $empresa, int $um, int $outro, int $quem): void
    {
        if ($um === $outro) {
            throw new DomainException('Escolha dois produtos diferentes.');
        }
        $produtos = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $empresa)->where('p.enable_stock', 1)->whereNull('v.deleted_at')->whereIn('v.id', [$um, $outro])->pluck('p.unit_id', 'v.id');
        if ($produtos->count() !== 2) {
            throw new DomainException('Os dois produtos precisam ser desta empresa e controlar estoque.');
        }
        if ($produtos->unique()->count() !== 1) {
            throw new DomainException('Os dois produtos precisam ter a mesma unidade no cadastro.');
        }
        $novo = DB::table('produtos_similares')->insertOrIgnore(['business_id' => $empresa, 'variation_a' => min($um, $outro), 'variation_b' => max($um, $outro), 'created_by' => $quem, 'created_at' => now(), 'updated_at' => now()]);
        if ($novo === 0) {
            throw new DomainException('Estes dois produtos já estão ligados.');
        }
    }

    /**
     * Para cada falta de cada ordem em rascunho, os equivalentes com saldo livre na filial, o de maior saldo primeiro.
     *
     * @param  list<int>|null  $filiais
     * @return list<array{ordem: int, ref: string, location_id: int, de: int, precisa: float, falta: float, para: int, livre: float}>
     */
    public function opcoes(int $empresa, ?array $filiais = null, ?int $ordemId = null): array
    {
        if (! $this->ligada($empresa)) {
            return [];
        }
        $faltas = array_values(array_filter($this->reserva->situacao($empresa, $filiais, $ordemId), fn ($x) => $x['falta'] > 0));
        $pares = $this->pares($empresa, array_values(array_unique(array_column($faltas, 'variation_id'))));
        $livres = [];
        foreach (array_unique(array_column($faltas, 'location_id')) as $local) {
            $candidatos = array_merge([], ...array_map(fn ($x) => $x['location_id'] === $local ? ($pares[$x['variation_id']] ?? []) : [], $faltas));
            $livres[$local] = $this->livres($empresa, $local, array_values(array_unique($candidatos)));
        }
        $saida = [];
        foreach ($faltas as $x) {
            foreach ($pares[$x['variation_id']] ?? [] as $para) {
                $livre = $livres[$x['location_id']][$para] ?? 0.0;
                if ($livre > self::FOLGA) {
                    $saida[] = ['ordem' => $x['ordem'], 'ref' => $x['ref'], 'location_id' => $x['location_id'], 'de' => $x['variation_id'], 'precisa' => $x['precisa'], 'falta' => $x['falta'], 'para' => $para, 'livre' => $livre];
                }
            }
        }
        usort($saida, fn ($a, $b) => [$b['ordem'], $a['de'], $b['livre'], $a['para']] <=> [$a['ordem'], $b['de'], $a['livre'], $b['para']]);

        return $saida;
    }

    /**
     * A pessoa escolheu: a ordem passa a usar o equivalente.
     *
     * @param  bool  $inteira  troca todo o insumo da ordem; falso troca só o que falta
     * @param  float|null  $quantidade  quanto do outro, quando não é a mesma quantidade (formato que rende diferente)
     */
    public function trocar(int $empresa, int $ordemId, int $de, int $para, bool $inteira, ?float $quantidade, string $aceite, int $quem): string
    {
        if (! $this->ligada($empresa)) {
            throw new DomainException('Esta empresa não usa a troca por equivalente.');
        }
        $ordem = $this->rascunho($empresa, $ordemId);
        if (! in_array($para, $this->pares($empresa, [$de])[$de] ?? [], true)) {
            throw new DomainException('Estes dois produtos não estão cadastrados como equivalentes.');
        }
        $livre = $this->livres($empresa, (int) $ordem->location_id, [$para], true)[$para] ?? 0.0;
        $situacao = collect($this->reserva->situacao($empresa, null, $ordemId))->firstWhere('variation_id', $de);
        if ($situacao === null || $situacao['falta'] <= 0) {
            throw new DomainException('Não falta mais esse material para esta ordem. Atualize a tela.');
        }
        if (! $inteira && $this->acerto->tem($empresa, $ordemId, $de)) {
            throw new DomainException('Esta ordem tem perda de acerto e de tiragem registrada para esse material: troque a ordem inteira.');
        }
        $sai = $inteira ? $situacao['precisa'] : $situacao['falta'];
        $entra = $quantidade ?? $sai;
        $nome = Listas::nomes($empresa, [$para])[$para] ?? 'Produto';
        if ($entra > $livre + self::FOLGA) {
            throw new DomainException('Só há '.Listas::br($livre)." livre de {$nome}, e a troca pede ".Listas::br($entra).'.');
        }
        app(OrdemDeFabricacao::class)->trocar($empresa, $ordem, $de, $para, $sai, $entra);
        DB::table('mfg_trocas_insumo')->insert(['business_id' => $empresa, 'transaction_id' => $ordemId, 'de_variation_id' => $de, 'para_variation_id' => $para, 'quantidade_de' => $sai, 'quantidade_para' => $entra,
            'inteira' => $inteira, 'aceite' => $aceite, 'created_by' => $quem, 'created_at' => now(), 'updated_at' => now()]);

        return "A ordem {$ordem->ref_no} passa a usar ".Listas::br($entra)." de {$nome}.";
    }

    /** Volta ao insumo de antes, uma vez só, enquanto a ordem está em rascunho. */
    public function desfazer(int $empresa, int $trocaId, int $quem): string
    {
        $t = DB::table('mfg_trocas_insumo')->where('business_id', $empresa)->where('id', $trocaId)->first() ?? throw new DomainException('Este registro não existe mais. Atualize a tela.');
        $ordem = $this->rascunho($empresa, (int) $t->transaction_id);
        // Depois de travar a ordem: quem chegou junto já pode ter desfeito.
        if (DB::table('mfg_trocas_insumo')->where('id', $trocaId)->whereNull('desfeita_em')->update(['desfeita_em' => now(), 'desfeita_por' => $quem, 'updated_at' => now()]) !== 1) {
            throw new DomainException('Esta troca já foi desfeita.');
        }
        $usa = round((float) collect($this->reserva->situacao($empresa, null, (int) $ordem->id))->where('variation_id', (int) $t->para_variation_id)->sum('precisa'), 4);
        if ($usa + self::FOLGA < ($t->inteira ? self::FOLGA * 2 : (float) $t->quantidade_para)) {
            throw new DomainException('A ordem mudou depois da troca. Troque o insumo pela própria ordem.');
        }
        // Troca inteira volta inteira, mesmo que a quantidade tenha mudado no meio (o apontado do acerto, por exemplo).
        $sai = $t->inteira ? $usa : (float) $t->quantidade_para;
        app(OrdemDeFabricacao::class)->trocar($empresa, $ordem, (int) $t->para_variation_id, (int) $t->de_variation_id, $sai, round($sai * $t->quantidade_de / $t->quantidade_para, 4));

        return 'Troca desfeita: a ordem voltou ao material de antes.';
    }

    /** O que dizer a quem acabou de salvar a ordem; vazio sem falta, sem equivalente com saldo ou sem a regra. */
    public function aviso(int $empresa, int $ordemId): string
    {
        $opcoes = array_slice($this->opcoes($empresa, null, $ordemId), 0, 3);
        if ($opcoes === []) {
            return '';
        }
        $nomes = Listas::nomes($empresa, array_column($opcoes, 'para'));

        return ' Há equivalente com saldo: '.implode(', ', array_map(fn ($x) => ($nomes[$x['para']] ?? '').' ('.Listas::br($x['livre']).' livre)', $opcoes)).'. Para usar, abra Trocar por equivalente.';
    }

    /**
     * Livre de verdade: o saldo menos o reservado e menos o que não pode sair.
     *
     * @param  list<int>  $variacoes
     * @return array<int, float>
     */
    private function livres(int $empresa, int $local, array $variacoes, bool $travar = false): array
    {
        if ($variacoes === []) {
            return [];
        }
        $livres = $this->reserva->livre($empresa, $local, $variacoes, $travar);
        foreach ($this->presa->presos($empresa, $local, $variacoes) as $v => $preso) {
            $livres[$v] = max(0.0, round($livres[$v] - $preso, 4));
        }

        return $livres;
    }

    /**
     * Os equivalentes de cada variação, só produto ativo desta empresa que controla estoque.
     *
     * @param  list<int>  $variacoes
     * @return array<int, list<int>>
     */
    private function pares(int $empresa, array $variacoes): array
    {
        if ($variacoes === []) {
            return [];
        }
        $pares = DB::table('produtos_similares')->where('business_id', $empresa)->where(fn ($q) => $q->whereIn('variation_a', $variacoes)->orWhereIn('variation_b', $variacoes))->orderBy('id')->get(['variation_a', 'variation_b']);
        $servem = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $empresa)->where('p.is_inactive', 0)->where('p.enable_stock', 1)->whereNull('v.deleted_at')
            ->whereIn('v.id', $pares->pluck('variation_a')->merge($pares->pluck('variation_b'))->unique())->pluck('p.unit_id', 'v.id')->all();
        $saida = [];
        foreach ($pares as $par) {
            [$a, $b] = [(int) $par->variation_a, (int) $par->variation_b];
            // O cadastro também é do balcão de peças: par de unidades diferentes não troca folha por folha.
            if (array_key_exists($a, $servem) && array_key_exists($b, $servem) && $servem[$a] === $servem[$b]) {
                in_array($a, $variacoes, true) && $saida[$a][] = $b;
                in_array($b, $variacoes, true) && $saida[$b][] = $a;
            }
        }

        return $saida;
    }

    private function rascunho(int $empresa, int $ordemId): Transaction
    {
        $ordem = Transaction::where('business_id', $empresa)->where('type', 'production_purchase')->where('id', $ordemId)->lockForUpdate()->first();
        if ($ordem === null || (int) $ordem->getAttribute('mfg_is_final') === 1) {
            throw new DomainException('Só dá para trocar o material enquanto a ordem está em rascunho.');
        }

        return $ordem;
    }
}
