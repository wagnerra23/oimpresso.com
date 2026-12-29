<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\MercadoriaPresa;
use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use Illuminate\Support\Facades\DB;

/** O que é nosso e está fora: conserto, demonstração, beneficiamento, consignado. Segue no saldo e no valor; não é vendido. */
final class ComTerceiros extends Assunto
{
    public function __construct(private readonly MercadoriaPresa $presa, private readonly RegrasDeSuprimentos $regras) {}

    public function regra(): string
    {
        return MercadoriaPresa::FORA;
    }

    public function titulo(): string
    {
        return 'Nosso, com terceiros';
    }

    public function explica(): string
    {
        return 'Mercadoria nossa que está com cliente ou fornecedor. Continua no nosso estoque e no nosso valor, mas ninguém vende enquanto não voltar.';
    }

    public function botao(): string
    {
        return 'Mandamos material';
    }

    public function campos(Contexto $c): array
    {
        return ['com' => ['rotulo' => 'Com quem está', 'tipo' => 'escolha', 'opcoes' => DB::table('contacts')->where('business_id', $c->empresa)->where('contact_status', 'active')->whereNull('deleted_at')
            ->whereIn('type', ['customer', 'supplier', 'both'])->orderBy('name')->limit(3000)->selectRaw("id, COALESCE(NULLIF(supplier_business_name, ''), name) as nome")->pluck('nome', 'id')->all()],
            'produto' => ['rotulo' => 'Produto', 'tipo' => 'produto'], 'local' => ['rotulo' => 'Saiu da filial', 'tipo' => 'local'], 'quantidade' => ['rotulo' => 'Quantidade', 'tipo' => 'numero', 'minimo' => 0.0001],
            'motivo' => ['rotulo' => 'Para quê', 'tipo' => 'texto', 'livre' => true], 'saiu' => ['rotulo' => 'Saiu em', 'tipo' => 'data', 'inicial' => now()->toDateString()], 'volta_ate' => ['rotulo' => 'Volta até', 'tipo' => 'data', 'livre' => true]];
    }

    public function colunas(): array
    {
        return ['com' => ['Com quem', 'texto'], 'produto' => ['Produto', 'texto'], 'filial' => ['Filial', 'texto'], 'motivo' => ['Para quê', 'texto'], 'saiu' => ['Saiu', 'data'], 'quantidade' => ['Mandado', 'qtd'],
            'voltou' => ['Voltou', 'qtd'], 'resta' => ['Está fora', 'qtd'], 'situacao' => ['Situação', 'selo']];
    }

    public function acoes(Contexto $c): array
    {
        return ['voltou' => ['rotulo' => 'Voltou', 'campos' => ['quantidade' => ['rotulo' => 'Quantidade', 'tipo' => 'numero', 'minimo' => 0.0001]], 'confirma' => 'O que se perdeu lá sai do estoque por um ajuste, depois de marcar que voltou.']];
    }

    public function linhas(Contexto $c): iterable
    {
        $material = Listas::comProduto(DB::table('estoque_com_terceiros as x'), $c->empresa, 'x.variation_id')->join('contacts as k', 'k.id', '=', 'x.contact_id')->join('business_locations as f', 'f.id', '=', 'x.location_id')
            ->where('x.business_id', $c->empresa)->when($c->filiais !== null, fn ($q) => $q->whereIn('x.location_id', $c->filiais))->orderByRaw('(x.quantidade - x.voltou <= 0), x.volta_ate is null, x.volta_ate, x.id desc')->limit(2000)
            ->selectRaw("x.*, f.name as filial, COALESCE(NULLIF(k.supplier_business_name, ''), k.name) as com, ".Listas::produto().' as produto')->get()->map(function ($x) {
                $resta = round($x->quantidade - $x->voltou, 4);

                return ['id' => $x->id, 'com' => $x->com, 'produto' => $x->produto, 'filial' => $x->filial, 'motivo' => (string) $x->motivo, 'saiu' => $x->saiu_em, 'quantidade' => (float) $x->quantidade, 'voltou' => round($x->voltou - $x->aplicada - $x->perdida, 4), 'resta' => $resta,
                    'situacao' => $resta <= 0 ? ['Voltou', 'neutral'] : ($x->volta_ate !== null && $x->volta_ate < now()->toDateString() ? ['Volta atrasada', 'destructive'] : ['Fora', 'warning']),
                    'acoes' => $resta > 0 ? ['voltou'] : [], 'valores' => ['voltou' => ['quantidade' => $resta]]];
            });

        return [...$this->pecasDeOrdem($c), ...$material->all()];
    }

    /**
     * A peça em fabricação que está no terceiro (US-ESTOQUE-032). Só mostra: a volta se registra em Fabricação › Feito fora.
     * Não entra em `MercadoriaPresa`, porque a peça ainda não está no saldo.
     *
     * @return list<array<string, mixed>>
     */
    private function pecasDeOrdem(Contexto $c): array
    {
        if (! $this->regras->ligada($c->empresa, 'fabricacao_em_terceiro') || ! $this->regras->ligada($c->empresa, FabricacaoEmTerceiro::PERDA) || ! $c->usuario->can('manufacturing.access_production')) {
            return [];
        }

        return array_values(Listas::comProduto(DB::table('mfg_remessas as r')->join('transactions as t', 't.id', '=', 'r.transaction_id')->join('purchase_lines as l', 'l.transaction_id', '=', 't.id'), $c->empresa, 'l.variation_id')
            ->join('contacts as k', 'k.id', '=', 'r.contact_id')->join('business_locations as f', 'f.id', '=', 't.location_id')->where('r.business_id', $c->empresa)->when($c->filiais !== null, fn ($q) => $q->whereIn('t.location_id', $c->filiais))
            ->whereRaw('r.quantidade - r.voltou - r.perdida > 0')->orderByRaw('r.volta_ate is null, r.volta_ate, r.id desc')->limit(500)
            ->selectRaw("r.*, t.ref_no, f.name as filial, COALESCE(NULLIF(k.supplier_business_name, ''), k.name) as com, ".Listas::produto().' as produto')->get()->map(fn ($r) => ['id' => "ordem-{$r->id}", 'com' => $r->com, 'produto' => $r->produto, 'filial' => $r->filial,
                'motivo' => "{$r->servico}, ordem {$r->ref_no}", 'saiu' => $r->enviada_em, 'quantidade' => (float) $r->quantidade, 'voltou' => (float) $r->voltou, 'resta' => round($r->quantidade - $r->voltou - $r->perdida, 4),
                'situacao' => $r->volta_ate !== null && $r->volta_ate < now()->toDateString() ? ['Volta atrasada', 'destructive'] : ['Em fabricação', 'warning'], 'acoes' => []])->all());
    }

    public function gravar(Contexto $c, array $d): string
    {
        $livre = $this->presa->livre($c->empresa, (int) $d['local'], (int) $d['produto']);
        if ($d['quantidade'] > $livre + 0.00005) {
            $this->recusar('Nesta filial só há '.Listas::br(max(0, $livre)).' livre deste produto.');
        }
        DB::table('estoque_com_terceiros')->insert(['business_id' => $c->empresa, 'contact_id' => $d['com'], 'location_id' => $d['local'], 'variation_id' => $d['produto'], 'quantidade' => $d['quantidade'], 'motivo' => $d['motivo'],
            'saiu_em' => $d['saiu'], 'volta_ate' => $d['volta_ate'], 'created_by' => $c->usuario->id, 'created_at' => now(), 'updated_at' => now()]);

        return 'Saída registrada.';
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        $x = $this->registro('estoque_com_terceiros', $c, $id);
        $resta = round($x->quantidade - $x->voltou, 4);
        if (! $c->podeFilial((int) $x->location_id) || $d['quantidade'] > $resta) {
            $this->recusar('Só há '.Listas::br($resta).' deste material fora.');
        }
        DB::table('estoque_com_terceiros')->where('id', $x->id)->increment('voltou', $d['quantidade'], ['updated_at' => now()]);

        return 'Volta registrada.';
    }
}
