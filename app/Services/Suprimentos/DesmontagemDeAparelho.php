<?php

declare(strict_types=1);

namespace App\Services\Suprimentos;

use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Desmonta um aparelho da empresa para tirar peças (US-ESTOQUE-061, regra `desmontar_aparelho`). O pedido não mexe em
 * nada; a aprovação tira o aparelho e põe as peças, na mesma transação.
 *
 * VALOR: o que as peças valem mais o que foi jogado fora é sempre igual ao que o lote do aparelho custou, no centavo.
 * Quem pede diz o valor de cada peça; a que ficar sem valor divide o que sobrar, na proporção do custo do cadastro.
 *
 * Aparelho de cliente nunca é doador: só sai o que está no saldo da empresa, livre, e que não é o aparelho de uma OS aberta.
 * Tier 0 (ADR 0093): a empresa é explícita. Quem chama abre a transação e já conferiu a filial.
 */
final class DesmontagemDeAparelho
{
    public const REGRA = 'desmontar_aparelho';

    public function __construct(private readonly MovimentoInterno $movimento, private readonly MercadoriaPresa $presa, private readonly RegrasDeSuprimentos $regras) {}

    /** @param array{produto: int, local: int, numero: ?string, motivo: ?string, descarte: ?float, pecas: list<array{produto: int, quantidade: float, valor: ?float}>} $d */
    public function pedir(int $empresa, array $d, int $usuario): int
    {
        if ($d['pecas'] === []) {
            throw new DomainException('Diga ao menos uma peça que saiu do aparelho.');
        }
        $variacoes = array_values(array_unique([$d['produto'], ...array_column($d['pecas'], 'produto')]));
        if (DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $empresa)->where('p.enable_stock', 1)->whereIn('v.id', $variacoes)->count() !== count($variacoes)) {
            throw new DomainException('Um dos produtos não é desta empresa ou não controla estoque.');
        }
        if (in_array($d['produto'], array_column($d['pecas'], 'produto'), true)) {
            throw new DomainException('O aparelho não pode ser peça dele mesmo.');
        }
        $serie = $this->serie($empresa, $d['produto'], $d['numero']);
        $this->exigirNoEstoque($empresa, $d['local'], $d['produto']);

        $id = (int) DB::table('assistencia_desmontagens')->insertGetId(['business_id' => $empresa, 'variation_id' => $d['produto'], 'location_id' => $d['local'], 'serie_id' => $serie?->id, 'numero' => $d['numero'],
            'motivo' => $d['motivo'], 'status' => 'espera', 'descarte_dito' => $d['descarte'], 'created_by' => $usuario, 'created_at' => now(), 'updated_at' => now()]);
        DB::table('assistencia_desmontagem_itens')->insert(array_map(fn ($p) => ['business_id' => $empresa, 'desmontagem_id' => $id, 'variation_id' => $p['produto'], 'quantidade' => $p['quantidade'],
            'valor_dito' => $p['valor'], 'created_at' => now(), 'updated_at' => now()], $d['pecas']));

        return $id;
    }

    /** Tira o aparelho e põe as peças. @param bool $verCusto a mensagem pode dizer quanto o aparelho custou */
    public function aprovar(int $empresa, int $id, int $usuario, bool $verCusto): void
    {
        $x = $this->travar($empresa, $id, 'espera', 'Este pedido já foi decidido. Atualize a tela.');
        if ((int) $x->created_by === $usuario && $this->regras->valor($empresa, self::REGRA) !== 1) {
            throw new DomainException('Quem pediu não aprova a própria desmontagem.');
        }
        $serie = $this->serie($empresa, (int) $x->variation_id, $x->numero);
        $this->exigirNoEstoque($empresa, (int) $x->location_id, (int) $x->variation_id);
        $itens = DB::table('assistencia_desmontagem_itens as i')->join('variations as v', 'v.id', '=', 'i.variation_id')->where('i.business_id', $empresa)->where('i.desmontagem_id', $id)->orderBy('i.id')
            ->get(['i.id', 'i.variation_id', 'i.quantidade', 'i.valor_dito', 'v.default_purchase_price as cadastro']);

        $saida = $this->movimento->sair($empresa, (int) $x->location_id, [['variation_id' => (int) $x->variation_id, 'quantidade' => 1, 'lote_id' => $this->loteDaSerie($empresa, (int) $x->location_id, $serie)]],
            trim('Aparelho desmontado '.$x->numero), $usuario);
        $custo = $this->movimento->custoDaSaida($saida);
        $conta = self::dividir(self::centavos($custo), $itens->map(fn ($i) => $i->valor_dito === null ? null : self::centavos($i->valor_dito))->all(),
            $itens->map(fn ($i) => $i->quantidade * $i->cadastro)->all(), $x->descarte_dito === null ? null : self::centavos($x->descarte_dito), $verCusto);

        $entram = [];
        foreach ($itens as $n => $i) {
            array_push($entram, ...array_map(fn ($l) => ['variation_id' => (int) $i->variation_id] + $l, self::emLinhas($conta['valores'][$n], (float) $i->quantidade)));
            DB::table('assistencia_desmontagem_itens')->where('id', $i->id)->update(['valor' => $conta['valores'][$n] / 100, 'updated_at' => now()]);
        }
        $entrada = $this->movimento->entrar($empresa, (int) $x->location_id, $entram, trim('Peças de aparelho desmontado '.$x->numero), $usuario);
        if ($serie !== null) {
            DB::table('estoque_series')->where('business_id', $empresa)->where('id', $serie->id)->update(['desmontagem_id' => $id, 'updated_at' => now()]);
        }
        DB::table('assistencia_desmontagens')->where('id', $id)->update(['status' => 'feita', 'custo' => $custo, 'descarte' => $conta['descarte'] / 100, 'saida_id' => $saida->id, 'entrada_id' => $entrada->id,
            'decidida_por' => $usuario, 'decidida_em' => now(), 'updated_at' => now()]);
    }

    public function negar(int $empresa, int $id, string $motivo, int $usuario): void
    {
        $this->travar($empresa, $id, 'espera', 'Este pedido já foi decidido. Atualize a tela.');
        DB::table('assistencia_desmontagens')->where('id', $id)->update(['status' => 'recusada', 'resposta' => $motivo, 'decidida_por' => $usuario, 'decidida_em' => now(), 'updated_at' => now()]);
    }

    /** As peças saem e o aparelho volta ao lote dele, uma vez só. Recusa se uma peça já saiu do estoque. */
    public function desfazer(int $empresa, int $id, int $usuario): void
    {
        $x = $this->travar($empresa, $id, 'feita', 'Esta desmontagem já foi desfeita. Atualize a tela.');
        $this->movimento->desfazerEntrada($empresa, (int) $x->entrada_id);
        if (! $this->movimento->desfazerSaida($empresa, (int) $x->saida_id)) {
            throw new DomainException('A saída do estoque já tinha sido excluída. Confira o saldo.');
        }
        DB::table('estoque_series')->where('business_id', $empresa)->where('desmontagem_id', $id)->update(['desmontagem_id' => null, 'updated_at' => now()]);
        DB::table('assistencia_desmontagens')->where('id', $id)->update(['status' => 'desfeita', 'desfeita_por' => $usuario, 'desfeita_em' => now(), 'updated_at' => now()]);
    }

    /**
     * Divide o custo do aparelho, em centavos. Peças + jogado fora = custo, sempre.
     *
     * @param  list<int|null>  $ditos  o valor de cada peça; nulo = divide o que sobrar
     * @param  list<float>  $pesos  para dividir o que sobrar; todos zero = partes iguais
     * @param  int|null  $descarte  o valor do que foi jogado fora; nulo = o que não couber nas peças
     * @return array{valores: list<int>, descarte: int}
     */
    public static function dividir(int $custo, array $ditos, array $pesos, ?int $descarte, bool $verCusto = true): array
    {
        $br = fn (int $c): string => 'R$ '.number_format($c / 100, 2, ',', '.');
        $soma = (int) array_sum(array_map(fn ($v) => (int) $v, $ditos)) + (int) $descarte;
        if ($soma > $custo) {
            throw new DomainException($verCusto ? "As peças e o que foi jogado fora somam {$br($soma)}, e o aparelho custou {$br($custo)}. Diminua algum valor."
                : 'As peças e o que foi jogado fora somam mais do que o aparelho custou. Diminua algum valor.');
        }
        $resta = $custo - $soma;
        $vazios = array_keys(array_filter($ditos, fn ($v) => $v === null));
        if ($vazios === []) {
            if ($descarte !== null && $resta > 0) {
                throw new DomainException($verCusto ? "Faltam {$br($resta)} para fechar o que o aparelho custou. Aumente uma peça ou o que foi jogado fora."
                    : 'A soma é menor do que o aparelho custou. Aumente uma peça ou o que foi jogado fora.');
            }

            return ['valores' => array_map(fn ($v) => (int) $v, $ditos), 'descarte' => $descarte ?? $resta];
        }
        $total = array_sum(array_map(fn ($n) => max(0.0, $pesos[$n]), $vazios));
        $valores = array_map(fn ($v) => (int) $v, $ditos);
        $sobra = $resta;
        foreach ($vazios as $n) {
            $valores[$n] = (int) floor($total > 0 ? $resta * max(0.0, $pesos[$n]) / $total : $resta / count($vazios));
            $sobra -= $valores[$n];
        }
        // Os centavos que não dividem vão um para cada peça, na ordem.
        for ($k = 0; $sobra > 0; $k++, $sobra--) {
            $valores[$vazios[$k % count($vazios)]]++;
        }

        return ['valores' => $valores, 'descarte' => (int) $descarte];
    }

    /**
     * O valor da peça por unidade, com as 4 casas do lote. Não dividindo certo (R$ 40,00 em 3), uma parte das unidades leva
     * 0,0001 a mais: a soma do lote é o valor, sem sobrar nem faltar.
     *
     * @return list<array{quantidade: float, custo: float}>
     */
    public static function emLinhas(int $centavos, float $quantidade): array
    {
        $inteira = (int) round($quantidade);
        if (abs($quantidade - $inteira) > 0.00005) {
            $custo = round($centavos / 100 / $quantidade, 4);
            if (self::centavos(round($custo * $quantidade, 4)) !== $centavos) {
                throw new DomainException('Esse valor não divide certo nessa quantidade quebrada. Use quantidade inteira ou outro valor.');
            }

            return [['quantidade' => $quantidade, 'custo' => $custo]];
        }
        $milesimos = $centavos * 100; // em 0,0001
        $cada = intdiv($milesimos, $inteira);
        $aMais = $milesimos % $inteira;
        $linhas = [['quantidade' => (float) ($inteira - $aMais), 'custo' => $cada / 10000]];
        if ($aMais > 0) {
            $linhas[] = ['quantidade' => (float) $aMais, 'custo' => ($cada + 1) / 10000];
        }

        return $linhas;
    }

    private static function centavos(float|string $valor): int
    {
        return (int) round((float) $valor * 100);
    }

    private function travar(int $empresa, int $id, string $status, string $mensagem): \stdClass
    {
        $x = DB::table('assistencia_desmontagens')->where('business_id', $empresa)->where('id', $id)->lockForUpdate()->first();

        return $x !== null && $x->status === $status ? $x : throw new DomainException($mensagem);
    }

    private function exigirNoEstoque(int $empresa, int $local, int $produto): void
    {
        if ($this->presa->livre($empresa, $local, $produto) + 0.00005 < 1) {
            throw new DomainException('Este aparelho não está livre no estoque desta filial. Só se desmonta aparelho da empresa.');
        }
    }

    /** O aparelho pelo número, travado. Produto que tem número registrado em estoque pede o número. */
    private function serie(int $empresa, int $produto, ?string $numero): ?\stdClass
    {
        if ($numero !== null) {
            $os = DB::table('repair_job_sheets as j')->leftJoin('repair_statuses as s', 's.id', '=', 'j.status_id')->where('j.business_id', $empresa)->where('j.serial_no', $numero)
                ->where(fn ($q) => $q->whereNull('s.id')->orWhere('s.is_completed_status', 0))->value('j.job_sheet_no');
            if ($os !== null) {
                throw new DomainException("O número {$numero} é do aparelho de um cliente, na OS {$os}. Aparelho de cliente não se desmonta.");
            }
        }
        if (! $this->regras->ligada($empresa, 'numero_de_serie')) {
            return null;
        }
        $daEmpresa = fn () => DB::table('estoque_series')->where('business_id', $empresa)->where('variation_id', $produto);
        if ($numero === null) {
            if ($daEmpresa()->whereNull('sell_line_id')->whereNull('job_sheet_id')->whereNull('desmontagem_id')->exists()) {
                throw new DomainException('Este aparelho tem número de série. Diga qual vai ser desmontado.');
            }

            return null;
        }
        $serie = $daEmpresa()->where('numero', $numero)->lockForUpdate()->first();
        if ($serie === null && $daEmpresa()->exists()) {
            throw new DomainException("O número {$numero} não está em Números de série deste aparelho.");
        }
        if ($serie !== null && ($serie->sell_line_id !== null || $serie->job_sheet_id !== null || $serie->desmontagem_id !== null)) {
            throw new DomainException("O aparelho {$numero} já foi vendido, está em uma OS ou já foi desmontado.");
        }

        return $serie;
    }

    /** O lote da compra do aparelho, se ainda tem saldo nesta filial; senão, o da vez. */
    private function loteDaSerie(int $empresa, int $local, ?\stdClass $serie): ?int
    {
        if ($serie === null || $serie->purchase_line_id === null) {
            return null;
        }
        $lote = DB::table('purchase_lines as l')->join('transactions as t', 't.id', '=', 'l.transaction_id')->where('t.business_id', $empresa)->where('t.location_id', $local)->where('t.status', 'received')
            ->where('l.id', $serie->purchase_line_id)->whereRaw('l.quantity - l.quantity_sold - l.quantity_adjusted - l.quantity_returned - l.mfg_quantity_used >= 1')->value('l.id');

        return $lote === null ? null : (int) $lote;
    }
}
