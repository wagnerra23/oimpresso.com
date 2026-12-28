<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services;

use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Models\ContaBancaria;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Models\TituloBaixa;

/**
 * Renegociar: trocar parcelas em aberto de uma cliente por parcelas novas, com entrada, juros ou desconto (chave
 * `crediario`). Usa o desenho do AgrupamentoDeTitulos: cada parcela antiga é quitada sem dinheiro e a composição guarda
 * quanto veio de onde; desfazer é o mesmo `AgrupamentoDeTitulos::desfazer`, recusado se algo novo já foi recebido.
 *
 * ⚠️ TIER 0 — VALOR, em centavos inteiros:
 *   soma das parcelas novas = saldo antigo + acréscimo − desconto − entrada
 *
 *  - o desconto quita a parcela antiga como desconto concedido (vai para a DRE); o resto, como compensação;
 *  - a entrada é um lançamento próprio, já recebido, com a baixa na conta e na forma escolhidas;
 *  - a última parcela fecha o centavo.
 */
final class RenegociacaoDeTitulos
{
    public const MAX_PARCELAS = 48;

    public function __construct(
        private readonly LancamentoDeTitulo $lancamento,
        private readonly TituloAutoService $titulos,
        private readonly AgrupamentoDeTitulos $agrupamentos,
        private readonly ReemissaoBoletoDoTitulo $boletos,
    ) {}

    public static function disponivel(): bool
    {
        return AgrupamentoDeTitulos::disponivel() && Schema::hasTable('fin_titulo_renegociacoes');
    }

    /**
     * @param  list<int>  $ids  parcelas em aberto da cliente
     * @param  array{acrescimo: int, desconto: int, entrada: int, parcelas: int, primeiro: string, conta_bancaria_id: int|null, meio: string}  $termos  valores em centavos
     * @return array{agrupamento_id: int, numero: string, total: int, novas: list<int>}
     *
     * @throws DomainException com o motivo da recusa
     */
    public function renegociar(int $businessId, array $ids, int $userId, array $termos): array
    {
        if (! self::disponivel()) {
            throw new DomainException('A renegociação ainda não foi instalada (migração do Financeiro).');
        }
        $ids = array_values(array_unique(array_map('intval', $ids)));

        $trava = app(\App\Services\Sells\PagamentoDaVendaPeloFinanceiro::class);
        $origens = $trava->origensDosTitulos($businessId, $ids);

        return DB::transaction(function () use ($trava, $origens, $businessId, $ids, $userId, $termos): array {
            array_map(fn (int $conta) => $trava->travarConta($businessId, $conta), $origens); // espera o cartão do link, como no agrupamento
            $velhas = Titulo::where('business_id', $businessId)->whereIn('id', $ids)->orderBy('vencimento')->orderBy('id')->lockForUpdate()->get();
            $this->conferir($velhas, $ids);
            $cent = fn (mixed $v): int => (int) round(((float) $v) * 100);
            $reais = fn (int $c): string => sprintf('%d.%02d', intdiv($c, 100), $c % 100);
            $rs = fn (int $c): string => 'R$ '.number_format($c / 100, 2, ',', '.');

            $saldo = $velhas->sum(fn (Titulo $t) => $cent($t->valor_aberto));
            ['acrescimo' => $acrescimo, 'desconto' => $desconto, 'entrada' => $entrada, 'parcelas' => $n, 'primeiro' => $primeiro] = $termos;
            if (min($acrescimo, $desconto, $entrada) < 0 || $desconto >= $saldo) {
                throw new DomainException('O desconto precisa ser menor que o saldo, e nenhum valor pode ser negativo.');
            }
            $aParcelar = $saldo + $acrescimo - $desconto - $entrada;
            if ($n < 1 || $n > self::MAX_PARCELAS || $aParcelar < $n) {
                throw new DomainException('Com esses valores não sobra o que parcelar: saldo '.$rs($saldo).', entrada '.$rs($entrada).'.');
            }
            $hoje = Carbon::now(config('app.timezone'))->toDateString();
            if ($primeiro < $hoje) {
                throw new DomainException('O primeiro vencimento precisa ser de hoje em diante.');
            }

            $cliente = (int) $velhas->first()->cliente_id;
            $numero = $this->agrupamentos->proximoNumero($businessId);
            $grupo = (int) DB::table('fin_titulo_agrupamentos')->insertGetId([
                'business_id' => $businessId, 'numero' => $numero, 'cliente_id' => $cliente, 'saldo' => $reais($aParcelar + $entrada),
                'titulo_id' => null, 'criado_por' => $userId, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('fin_titulo_renegociacoes')->insert([
                'business_id' => $businessId, 'agrupamento_id' => $grupo, 'saldo_antigo' => $reais($saldo), 'acrescimo' => $reais($acrescimo),
                'desconto' => $reais($desconto), 'entrada' => $reais($entrada), 'parcelas' => $n, 'created_at' => now(), 'updated_at' => now(),
            ]);

            $descontoAUsar = $desconto;
            foreach ($velhas as $t) {
                $aberto = $cent($t->valor_aberto);
                $doDesconto = min($aberto, $descontoAUsar);
                $descontoAUsar -= $doDesconto;
                $this->quitar($t, $grupo, $numero, $userId, $hoje, 'receber', TituloBaixa::MEIO_COMPENSACAO, $reais($aberto - $doDesconto));
                $this->quitar($t, $grupo, $numero, $userId, $hoje, 'desconto', TituloBaixa::MEIO_DESCONTO, $reais($doDesconto));
                $this->titulos->recalcularTitulo($t);
                $this->boletos->marcarSePreciso($t);
            }

            $origem = $velhas->map(fn (Titulo $t) => $t->numero)->implode(', ');
            $modelo = $velhas->first();
            $nova = fn (string $chave, int $centavos, string $vence, array $extra) => $this->lancamento->criar($extra + [
                'business_id' => $businessId, 'tipo' => 'receber', 'cliente_id' => $cliente, 'cliente_descricao' => $modelo->cliente_descricao,
                'valor_total' => $reais($centavos), 'vencimento' => $vence, 'forma_pagamento' => 'outro',
                'plano_conta_id' => $modelo->plano_conta_id, 'categoria_id' => $modelo->categoria_id,
                'origem' => 'manual', 'origem_chave' => AgrupamentoDeTitulos::PREFIXO_CHAVE.$grupo.':'.$chave,
                'observacoes' => "Acordo {$numero}: troca de {$origem}", 'created_by' => $userId, 'updated_by' => $userId,
            ]);
            if ($entrada > 0) {
                $this->receberEntrada($businessId, $nova('e', $entrada, $hoje, ['metadata' => ['descricao' => "Acordo {$numero}: entrada", 'agrupamento_id' => $grupo]]), $termos, $reais($entrada), $userId, $hoje);
            }
            $base = intdiv($aParcelar, $n);
            $novas = [];
            for ($i = 1; $i <= $n; $i++) {
                $novas[] = (int) $nova("p{$i}", $i === $n ? $aParcelar - $base * ($n - 1) : $base, Carbon::parse($primeiro)->addMonthsNoOverflow($i - 1)->toDateString(), [
                    'parcela_numero' => $i, 'parcela_total' => $n,
                    'metadata' => ['descricao' => "Acordo {$numero}: parcela {$i} de {$n}", 'agrupamento_id' => $grupo],
                ])->id;
            }
            DB::table('fin_titulo_agrupamentos')->where('business_id', $businessId)->where('id', $grupo)->update(['titulo_id' => $novas[0]]);

            return ['agrupamento_id' => $grupo, 'numero' => $numero, 'total' => $aParcelar, 'novas' => $novas];
        });
    }

    /**
     * Parcelas do acordo para o carnê e a promissória. null = não é um acordo vivo desta empresa.
     *
     * @return array{numero: string, cliente_id: int, emissao: string, parcelas: list<array{numero: int, de: int, centavos: int, vencimento: string, situacao: string}>}|null
     */
    public function paraImprimir(int $businessId, int $agrupamentoId): ?array
    {
        $g = self::disponivel() ? DB::table('fin_titulo_agrupamentos as g')->join('fin_titulo_renegociacoes as r', 'r.agrupamento_id', '=', 'g.id')
            ->where('g.business_id', $businessId)->where('r.business_id', $businessId)->where('g.id', $agrupamentoId)->whereNull('g.desfeito_em')
            ->first(['g.numero', 'g.cliente_id', 'g.created_at', 'r.parcelas']) : null;
        if ($g === null) {
            return null;
        }
        $parcelas = Titulo::where('business_id', $businessId)->where('origem_chave', 'like', AgrupamentoDeTitulos::PREFIXO_CHAVE.$agrupamentoId.':p%')
            ->orderBy('parcela_numero')->get();

        return [
            'numero' => (string) $g->numero, 'cliente_id' => (int) $g->cliente_id, 'emissao' => substr((string) $g->created_at, 0, 10),
            'parcelas' => $parcelas->map(fn (Titulo $t) => [
                'numero' => (int) $t->parcela_numero, 'de' => (int) $g->parcelas, 'centavos' => (int) round((float) $t->valor_total * 100),
                'vencimento' => $t->vencimento->toDateString(),
                'situacao' => $t->status !== 'quitado' ? 'aberta' : (($this->agrupamentos->doTitulo($businessId, (int) $t->id)['papel'] ?? '') === 'origem' ? 'substituida' : 'paga'),
            ])->values()->all(),
        ];
    }

    /**
     * @param  \Illuminate\Support\Collection<int, Titulo>  $velhas
     * @param  list<int>  $ids
     */
    private function conferir(\Illuminate\Support\Collection $velhas, array $ids): void
    {
        if ($ids === [] || $velhas->count() !== count($ids)) {
            throw new DomainException('Há parcelas que não são desta empresa.');
        }
        if ($velhas->pluck('cliente_id')->unique()->count() !== 1 || $velhas->first()->cliente_id === null) {
            throw new DomainException('Só dá para renegociar parcelas da mesma cliente cadastrada.');
        }
        foreach ($velhas as $t) {
            if ($t->tipo !== 'receber' || in_array($t->status, ['cancelado', 'quitado'], true) || (float) $t->valor_aberto <= 0.005) {
                throw new DomainException("A parcela {$t->numero} não é uma conta a receber em aberto.");
            }
            // Mensalidade, devolução e afins são seguidas por quem as criou: a primeira parcela paga do acordo
            // marcaria a fatura inteira como recebida.
            if ($t->origem === 'recurring' || ($t->origem_chave !== null && ! str_starts_with((string) $t->origem_chave, AgrupamentoDeTitulos::PREFIXO_CHAVE))) {
                throw new DomainException("A parcela {$t->numero} veio de outro cadastro (mensalidade, por exemplo) e não entra na renegociação.");
            }
        }
    }

    private function quitar(Titulo $t, int $grupo, string $numero, int $userId, string $hoje, string $tipo, string $meio, string $valor): void
    {
        if ((float) $valor < 0.01) {
            return;
        }
        $baixa = TituloBaixa::create([
            'business_id' => $t->business_id, 'titulo_id' => $t->id, 'conta_bancaria_id' => null, 'valor_baixa' => $valor, 'data_baixa' => $hoje,
            'meio_pagamento' => $meio, 'idempotency_key' => "ag_{$grupo}_t{$t->id}".($tipo === 'desconto' ? '_d' : ''),
            'observacoes' => $tipo === 'desconto' ? "Desconto do acordo {$numero}" : "Trocada pelo acordo {$numero}", 'created_by' => $userId,
        ]);
        DB::table('fin_titulo_agrupamento_itens')->insert([
            'business_id' => $t->business_id, 'agrupamento_id' => $grupo, 'titulo_id' => $t->id, 'tipo' => $tipo, 'valor' => $valor,
            'baixa_id' => $baixa->id, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** @param array{conta_bancaria_id: int|null, meio: string} $termos */
    private function receberEntrada(int $businessId, Titulo $entrada, array $termos, string $valor, int $userId, string $hoje): void
    {
        $conta = $termos['conta_bancaria_id'] === null ? null : ContaBancaria::where('business_id', $businessId)->find($termos['conta_bancaria_id']);
        if ($conta === null) {
            throw new DomainException('Escolha a conta que recebeu a entrada.');
        }
        TituloBaixa::create([
            'business_id' => $businessId, 'titulo_id' => $entrada->id, 'conta_bancaria_id' => $conta->id, 'valor_baixa' => $valor, 'data_baixa' => $hoje,
            'meio_pagamento' => in_array($termos['meio'], Titulo::FORMAS_PAGAMENTO, true) ? $termos['meio'] : 'outro',
            'idempotency_key' => (string) \Illuminate\Support\Str::uuid(), 'observacoes' => 'Entrada do acordo', 'created_by' => $userId,
        ]);
        $this->titulos->recalcularTitulo($entrada);
    }
}
