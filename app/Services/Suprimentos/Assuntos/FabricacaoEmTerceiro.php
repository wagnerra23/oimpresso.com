<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Contracts\Fabricacao\OrdemDeFabricacao;
use App\Contracts\Financeiro\ContaAReceberDaOrigem;
use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use App\Transaction;
use Illuminate\Support\Facades\DB;

/**
 * Parte da ordem feita fora: o que foi, o que voltou, o que se perdeu, e o serviço somado no custo da ordem.
 *
 * Com `perda_no_terceiro` (US-ESTOQUE-032), mostra as peças e o material que estão com cada terceiro, a peça perdida sai da
 * quantidade boa da ordem (o custo se divide pelas que voltaram) e pode ser cobrada uma vez, em Contas a receber.
 */
final class FabricacaoEmTerceiro extends Assunto
{
    public const PERDA = 'perda_no_terceiro';

    private const COBRANCA = 'mfg_remessa_perda';

    public function __construct(private readonly RegrasDeSuprimentos $regras, private readonly ContaAReceberDaOrigem $aReceber) {}

    public function regra(): string
    {
        return 'fabricacao_em_terceiro';
    }

    public function titulo(): string
    {
        return 'Feito fora';
    }

    public function explica(): string
    {
        return 'O que foi para o terceiro acabar, quando volta e quanto custa. A ordem só finaliza depois que tudo voltou.';
    }

    public function permissaoDeVer(): string
    {
        return 'manufacturing.access_production';
    }

    public function permissaoDeMudar(): string
    {
        return 'manufacturing.access_production';
    }

    public function botao(): string
    {
        return 'Mandar para fora';
    }

    public function campos(Contexto $c): array
    {
        return ['ordem' => ['rotulo' => 'Ordem em rascunho', 'tipo' => 'escolha', 'opcoes' => Listas::documentos($c, 'production_purchase', ['pending'])], 'terceiro' => ['rotulo' => 'Quem faz', 'tipo' => 'fornecedor'], 'servico' => ['rotulo' => 'Serviço', 'tipo' => 'texto', 'ajuda' => 'Ex.: laminação, costura, corte especial.'],
            'quantidade' => ['rotulo' => 'Quantidade', 'tipo' => 'numero', 'minimo' => 0.0001], 'valor' => ['rotulo' => 'Valor do serviço', 'tipo' => 'dinheiro', 'ajuda' => 'Entra no custo da ordem quando tudo voltar. A conta a pagar é lançada em Despesas.'], 'volta_ate' => ['rotulo' => 'Volta até', 'tipo' => 'data', 'livre' => true]];
    }

    public function colunas(): array
    {
        return ['ordem' => ['Ordem', 'texto'], 'terceiro' => ['Quem faz', 'texto'], 'servico' => ['Serviço', 'texto'], 'enviada' => ['Foi em', 'data'], 'volta_ate' => ['Volta até', 'data'], 'quantidade' => ['Foi', 'qtd'], 'voltou' => ['Voltou', 'qtd'], 'perdida' => ['Perdeu', 'qtd'],
            'valor' => ['Serviço', 'dinheiro'], 'situacao' => ['Situação', 'selo']];
    }

    public function colunasDaEmpresa(Contexto $c): array
    {
        return $this->colunas() + (! $this->comPerda($c) ? [] : ['fora' => ['Está fora', 'qtd'], 'material' => ['Material fora', 'custo'], 'cobranca' => ['Cobrança da perda', 'texto']]);
    }

    public function numeros(Contexto $c): array
    {
        if (! $this->comPerda($c)) {
            return [];
        }
        $fora = collect($this->linhas($c))->where('fora', '>', 0);

        return [...$fora->groupBy('terceiro')->sortByDesc(fn ($g) => $g->sum('fora'))->take(5)->map(fn ($g, $nome) => ['rotulo' => "Peças com {$nome}", 'valor' => round($g->sum('fora'), 4), 'tipo' => 'qtd'])->values()->all(),
            ['rotulo' => 'Material com terceiros', 'valor' => round($fora->sum('material'), 2), 'tipo' => 'custo']];
    }

    public function acoes(Contexto $c): array
    {
        $perda = ! $this->comPerda($c) ? [] : [
            'achou' => ['rotulo' => 'Peça apareceu', 'campos' => ['quantidade' => ['rotulo' => 'Quantas voltaram boas', 'tipo' => 'numero', 'minimo' => 0.0001]], 'confirma' => 'A quantidade volta para a ordem.'],
        ];
        // Conta a receber é do Financeiro: sem a permissão de lá, a ação não existe nem no endereço.
        $cobranca = ! $this->comPerda($c) || ! $this->podeCobrar($c) ? [] : [
            'cobrar' => ['rotulo' => 'Cobrar a perda', 'campos' => ['valor' => ['rotulo' => 'Valor a cobrar', 'tipo' => 'dinheiro', 'minimo' => 0.01, 'ajuda' => 'Vem com o material das peças perdidas. O custo da ordem não muda.'], 'vence' => ['rotulo' => 'Vence em', 'tipo' => 'data']]],
            'descobrar' => ['rotulo' => 'Cancelar a cobrança', 'confirma' => 'A conta a receber é cancelada.'],
        ];

        return ['voltou' => ['rotulo' => 'Voltou', 'campos' => ['quantidade' => ['rotulo' => 'Voltou boa', 'tipo' => 'numero'], 'perdida' => ['rotulo' => 'Voltou perdida', 'tipo' => 'numero']]]] + $perda + $cobranca;
    }

    public function linhas(Contexto $c): iterable
    {
        $comPerda = $this->comPerda($c);
        $remessas = DB::table('mfg_remessas as r')->join('transactions as t', 't.id', '=', 'r.transaction_id')->join('contacts as k', 'k.id', '=', 'r.contact_id')->where('r.business_id', $c->empresa)->when($c->filiais !== null, fn ($q) => $q->whereIn('t.location_id', $c->filiais))
            ->orderByRaw('(r.quantidade - r.voltou - r.perdida <= 0), r.volta_ate is null, r.volta_ate, r.id desc')->limit(1000)->selectRaw("r.*, t.ref_no, t.status as situacao_da_ordem, COALESCE(NULLIF(k.supplier_business_name, ''), k.name) as terceiro")->get();
        $porPeca = $comPerda ? $this->materialPorPeca($c->empresa, $remessas->pluck('transaction_id')->map(fn ($i) => (int) $i)->unique()->values()->all()) : [];

        $podeCobrar = $comPerda && $this->podeCobrar($c);

        $veCusto = app(\App\Services\Estoque\CustoSoParaQuemVe::class)->ve($c->empresa, $c->usuario);

        return $remessas->map(function ($r) use ($comPerda, $porPeca, $podeCobrar, $veCusto) {
                $fora = round($r->quantidade - $r->voltou - $r->perdida, 4);

                $linha = ['id' => $r->id, 'ordem' => $r->ref_no, 'terceiro' => $r->terceiro, 'servico' => $r->servico, 'enviada' => $r->enviada_em, 'volta_ate' => $r->volta_ate, 'quantidade' => (float) $r->quantidade, 'voltou' => (float) $r->voltou, 'perdida' => (float) $r->perdida, 'valor' => (float) $r->valor,
                    'situacao' => $fora <= 0 ? ['Voltou tudo', 'success'] : ($r->volta_ate !== null && $r->volta_ate < now()->toDateString() ? ['Atrasado', 'destructive'] : ['Está fora', 'warning']), 'acoes' => $fora > 0 ? ['voltou'] : [], 'valores' => ['voltou' => ['quantidade' => $fora]]];
                if (! $comPerda) {
                    return $linha;
                }
                $material = $porPeca[$r->transaction_id] ?? 0.0;
                $cobrada = $r->perda_cobrada_em !== null && $r->perda_descobrada_em === null;
                $linha['acoes'] = [...$linha['acoes'], ...($r->perdida_abatida > 0 && ! $cobrada && $r->situacao_da_ordem === 'pending' ? ['achou'] : []),
                    ...($podeCobrar && $fora <= 0 && $r->perdida > 0 && $r->perda_cobrada_em === null ? ['cobrar'] : []), ...($podeCobrar && $cobrada ? ['descobrar'] : [])];
                $linha['valores'] += ['achou' => ['quantidade' => (float) $r->perdida_abatida], 'cobrar' => ($veCusto ? ['valor' => round($r->perdida * $material, 2)] : []) + ['vence' => now()->addDays(30)->toDateString()]];

                return $linha + ['fora' => max(0.0, $fora), 'material' => round(max(0.0, $fora) * $material, 2),
                    'cobranca' => $r->perda_cobrada_em === null ? '' : ($cobrada ? 'Cobrado '.Listas::br($r->perda_cobrada, 2) : 'Cancelada')];
            });
    }

    public function gravar(Contexto $c, array $d): string
    {
        $ordem = $this->ordem($c, (int) $d['ordem']);
        $total = (float) DB::table('purchase_lines')->where('transaction_id', $ordem->id)->sum('quantity') + (float) $ordem->getAttribute('mfg_wasted_units');
        if ($this->comPerda($c)) {
            // A peça que se perdeu lá não vai de novo: das perdidas da ordem, só contam as que não vieram de remessa.
            $boas = (float) DB::table('purchase_lines')->where('transaction_id', $ordem->id)->sum('quantity');
            $perdidas = $this->pecas($c->empresa, [(int) $ordem->id])[$ordem->id] - $boas;
            $total = $boas + max(0.0, $perdidas - (float) DB::table('mfg_remessas')->where('business_id', $c->empresa)->where('transaction_id', $ordem->id)->sum('perdida_abatida'));
        }
        $fora = (float) DB::table('mfg_remessas')->where('business_id', $c->empresa)->where('transaction_id', $ordem->id)->sum(DB::raw('quantidade - voltou - perdida'));
        if ($fora + $d['quantidade'] > $total + 0.00005) {
            $this->recusar('Esta ordem é de '.Listas::br($total).($fora > 0 ? ' e já tem '.Listas::br($fora).' fora.' : '.'));
        }
        DB::table('mfg_remessas')->insert(['business_id' => $c->empresa, 'transaction_id' => $ordem->id, 'contact_id' => $d['terceiro'], 'servico' => $d['servico'], 'enviada_em' => now()->toDateString(), 'volta_ate' => $d['volta_ate'], 'quantidade' => $d['quantidade'], 'valor' => $d['valor'],
            'created_by' => $c->usuario->id, 'created_at' => now(), 'updated_at' => now()]);

        return 'Remessa registrada.';
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        $r = $this->registro('mfg_remessas', $c, $id);
        if ($acao !== 'voltou') {
            return $this->resolverPerda($c, $r, $acao, $d);
        }
        $fora = round($r->quantidade - $r->voltou - $r->perdida, 4);
        $soma = round($d['quantidade'] + $d['perdida'], 4);
        if ($soma <= 0 || $soma > $fora) {
            $this->recusar('Estão fora '.Listas::br($fora).'.');
        }
        $ordem = $this->ordem($c, (int) $r->transaction_id);
        $acabou = $soma >= $fora;
        DB::table('mfg_remessas')->where('id', $r->id)->update(['voltou' => $r->voltou + $d['quantidade'], 'perdida' => $r->perdida + $d['perdida'], 'no_custo' => $acabou && $r->valor > 0, 'updated_at' => now()]);
        if ($d['perdida'] > 0 && $this->comPerda($c)) {
            app(OrdemDeFabricacao::class)->perder($c->empresa, $ordem, (float) $d['perdida']);
            DB::table('mfg_remessas')->where('id', $r->id)->update(['perdida_abatida' => $r->perdida_abatida + $d['perdida']]);
        }
        if ($acabou && $r->valor > 0) {
            app(OrdemDeFabricacao::class)->somarNoCusto($c->empresa, $ordem, (float) $r->valor);
        }

        return $acabou ? 'Voltou tudo.'.($r->valor > 0 ? ' O serviço entrou no custo da ordem.' : '') : 'Volta registrada.';
    }

    /** @param array<string, mixed> $d */
    private function resolverPerda(Contexto $c, \stdClass $r, string $acao, array $d): string
    {
        $filial = DB::table('transactions')->where('business_id', $c->empresa)->where('id', $r->transaction_id)->first(['location_id', 'ref_no']);
        if (! $this->comPerda($c) || $filial === null || ! $c->podeFilial((int) $filial->location_id)) {
            $this->recusar('Este registro não existe mais. Atualize a tela.');
        }
        $cobrada = $r->perda_cobrada_em !== null && $r->perda_descobrada_em === null;
        if ($acao === 'achou') {
            if ($cobrada) {
                $this->recusar('A perda já foi cobrada. Cancele a cobrança antes.');
            }
            if ($d['quantidade'] > round((float) $r->perdida_abatida, 4)) {
                $this->recusar('Desta remessa se perderam '.Listas::br($r->perdida_abatida).'.');
            }
            app(OrdemDeFabricacao::class)->perder($c->empresa, $this->ordem($c, (int) $r->transaction_id), -(float) $d['quantidade']);
            DB::table('mfg_remessas')->where('id', $r->id)->update(['voltou' => $r->voltou + $d['quantidade'], 'perdida' => $r->perdida - $d['quantidade'], 'perdida_abatida' => $r->perdida_abatida - $d['quantidade'], 'updated_at' => now()]);

            return 'A peça voltou para a ordem.';
        }
        if ($acao === 'cobrar') {
            if ($r->perda_cobrada_em !== null) {
                $this->recusar($cobrada ? 'Esta perda já foi cobrada.' : 'A cobrança desta perda já foi cancelada. Se for cobrar de novo, lance em Contas a receber.');
            }
            if ($r->perdida <= 0 || round($r->quantidade - $r->voltou - $r->perdida, 4) > 0) {
                $this->recusar('Só dá para cobrar depois que tudo voltou e houve perda.');
            }
            $lancou = $this->aReceber->lancar($c->empresa, self::COBRANCA, (int) $r->id, (int) $r->contact_id, round($d['valor'], 2), $d['vence'], now()->format('Y-m'),
                'Perda de '.Listas::br($r->perdida)." peças da ordem {$filial->ref_no}, no serviço {$r->servico}", (int) $c->usuario->id);
            if (! $lancou) {
                $this->recusar('O Financeiro não está ligado, então não há onde lançar a cobrança.');
            }
            DB::table('mfg_remessas')->where('id', $r->id)->update(['perda_cobrada' => round($d['valor'], 2), 'perda_cobrada_em' => now(), 'updated_at' => now()]);

            return 'Cobrança lançada em Contas a receber.';
        }
        if (! $cobrada) {
            $this->recusar('Esta perda não tem cobrança em aberto.');
        }
        $recusa = $this->aReceber->cancelar($c->empresa, self::COBRANCA, (int) $r->id, 'Cobrança da perda cancelada na fabricação', (int) $c->usuario->id);
        if ($recusa !== null) {
            $this->recusar($recusa);
        }
        DB::table('mfg_remessas')->where('id', $r->id)->update(['perda_descobrada_em' => now(), 'updated_at' => now()]);

        return 'Cobrança cancelada.';
    }

    private function podeCobrar(Contexto $c): bool
    {
        return (bool) $c->usuario->can('financeiro.contas_receber.create');
    }

    private function comPerda(Contexto $c): bool
    {
        return $this->regras->ligada($c->empresa, self::PERDA);
    }

    /** Peças de cada ordem, boas e perdidas, na unidade do estoque. @param list<int> $ordens @return array<int, float> */
    private function pecas(int $empresa, array $ordens): array
    {
        return DB::table('transactions as t')->join('purchase_lines as l', 'l.transaction_id', '=', 't.id')->leftJoin('units as u', 'u.id', '=', 'l.sub_unit_id')->where('t.business_id', $empresa)->whereIn('t.id', $ordens)
            ->groupBy('t.id')->selectRaw('t.id, SUM(l.quantity) + MAX(COALESCE(t.mfg_wasted_units, 0) * COALESCE(u.base_unit_multiplier, 1)) as q')->pluck('q', 'id')->map(fn ($q) => (float) $q)->all();
    }

    /** Custo do material em cada peça da ordem: insumos ÷ peças, boas e perdidas. @param list<int> $ordens @return array<int, float> */
    private function materialPorPeca(int $empresa, array $ordens): array
    {
        $pecas = $this->pecas($empresa, $ordens);

        return DB::table('transactions as c')->join('transaction_sell_lines as l', 'l.transaction_id', '=', 'c.id')->where('c.business_id', $empresa)->where('c.type', 'production_sell')->whereIn('c.mfg_parent_production_purchase_id', $ordens)
            ->groupBy('c.mfg_parent_production_purchase_id')->selectRaw('c.mfg_parent_production_purchase_id as ordem, SUM(l.quantity * l.unit_price_inc_tax) as v')->pluck('v', 'ordem')
            ->map(fn ($v, $ordem) => ($pecas[$ordem] ?? 0) > 0 ? (float) $v / $pecas[$ordem] : 0.0)->all();
    }

    private function ordem(Contexto $c, int $id): Transaction
    {
        $o = Transaction::where('business_id', $c->empresa)->where('type', 'production_purchase')->where('status', 'pending')->lockForUpdate()->find($id);
        if ($o === null || ! $c->podeFilial((int) $o->location_id)) {
            $this->recusar('Escolha uma ordem em rascunho.');
        }

        return $o;
    }
}
