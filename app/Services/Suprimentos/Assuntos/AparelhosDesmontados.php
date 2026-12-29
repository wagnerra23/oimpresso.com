<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\DesmontagemDeAparelho;
use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use Illuminate\Support\Facades\DB;

/** O técnico diz que peças saíram do aparelho, outra pessoa aprova, e só então o estoque muda (US-ESTOQUE-061). */
final class AparelhosDesmontados extends Assunto
{
    private const REPETIDO = 5;

    public function __construct(private readonly DesmontagemDeAparelho $desmontagem, private readonly RegrasDeSuprimentos $regras) {}

    public function regra(): string
    {
        return DesmontagemDeAparelho::REGRA;
    }

    public function titulo(): string
    {
        return 'Aparelhos desmontados';
    }

    public function explica(): string
    {
        return 'Tire peças de um aparelho da empresa. Ele sai do estoque, as peças entram, e o valor dele fica dividido entre elas. Aparelho de cliente não entra aqui.';
    }

    public function permissaoDeVer(): string
    {
        return 'job_sheet.edit';
    }

    public function permissaoDeMudar(): string
    {
        return 'job_sheet.edit';
    }

    public function botao(): string
    {
        return 'Desmontar aparelho';
    }

    public function campos(Contexto $c): array
    {
        return ['produto' => ['rotulo' => 'Aparelho', 'tipo' => 'produto'], 'local' => ['rotulo' => 'Filial', 'tipo' => 'local'], 'numero' => ['rotulo' => 'Número de série do aparelho', 'tipo' => 'texto', 'livre' => true],
            'pecas' => ['rotulo' => 'Peças que saíram', 'tipo' => 'itens', 'campos' => ['produto' => ['rotulo' => 'Peça', 'tipo' => 'produto'], 'quantidade' => ['rotulo' => 'Quantidade', 'tipo' => 'numero', 'minimo' => 0.0001, 'inicial' => 1],
                'divide' => ['rotulo' => 'Dividir o que sobrar do custo', 'tipo' => 'sim'], 'valor' => ['rotulo' => 'Quanto vale (total)', 'tipo' => 'dinheiro', 'livre' => true]],
                'ajuda' => 'A soma não pode passar do que o aparelho custou. Marque "dividir" na peça que fica com o que sobrar.'],
            'fecha' => ['rotulo' => 'Informar o valor do que foi jogado fora', 'tipo' => 'sim'],
            'descarte' => ['rotulo' => 'Valor jogado fora', 'tipo' => 'dinheiro', 'livre' => true, 'ajuda' => 'Sem informar, o que não couber nas peças conta como jogado fora.'],
            'motivo' => ['rotulo' => 'Observação', 'tipo' => 'texto', 'livre' => true]];
    }

    public function colunas(): array
    {
        return ['quando' => ['Pedido em', 'data'], 'aparelho' => ['Aparelho', 'texto'], 'numero' => ['Número', 'texto'], 'pecas' => ['Peças', 'texto'], 'filial' => ['Filial', 'texto'], 'quem' => ['Quem pediu', 'texto'],
            'custou' => ['Aparelho custou', 'custo'], 'valor' => ['Foi para as peças', 'custo'], 'descarte' => ['Jogado fora', 'custo'], 'situacao' => ['Situação', 'selo']];
    }

    /** Aprovar é lançar no estoque, e desfazer é excluir: as mesmas permissões do ajuste. Sem elas a ação não existe na rota. */
    public function acoes(Contexto $c): array
    {
        return ($c->usuario->can('purchase.create') ? ['aprovar' => ['rotulo' => 'Aprovar', 'confirma' => 'O aparelho sai do estoque e as peças entram.'], 'recusar' => ['rotulo' => 'Recusar', 'campos' => ['motivo' => ['rotulo' => 'Motivo', 'tipo' => 'texto']]]] : [])
            + ($c->usuario->can('purchase.delete') ? ['desfazer' => ['rotulo' => 'Desfazer', 'confirma' => 'As peças saem e o aparelho volta ao estoque. Só dá se nenhuma peça saiu.']] : []);
    }

    public function linhas(Contexto $c): iterable
    {
        $pecas = Listas::comProduto(DB::table('assistencia_desmontagem_itens as i'), $c->empresa, 'i.variation_id')->where('i.business_id', $c->empresa)->groupBy('i.desmontagem_id')
            ->selectRaw('i.desmontagem_id, SUM(i.valor) as valor, GROUP_CONCAT(CONCAT(TRIM(TRAILING "." FROM TRIM(TRAILING "0" FROM i.quantidade)), " ", '.Listas::produto().') ORDER BY i.id SEPARATOR "; ") as pecas');
        $aprova = array_keys($this->acoes($c));

        return Listas::comProduto(DB::table('assistencia_desmontagens as x'), $c->empresa, 'x.variation_id')->join('business_locations as f', 'f.id', '=', 'x.location_id')->leftJoin('users as u', 'u.id', '=', 'x.created_by')->leftJoinSub($pecas, 'i', 'i.desmontagem_id', '=', 'x.id')
            ->where('x.business_id', $c->empresa)->when($c->filiais !== null, fn ($q) => $q->whereIn('x.location_id', $c->filiais))->orderByRaw("(x.status <> 'espera')")->orderByDesc('x.id')->limit(1000)
            ->selectRaw('x.*, f.name as filial, i.pecas, i.valor, '.Listas::pessoa().' as quem, '.Listas::produto().' as aparelho')->get()
            ->map(fn ($x) => ['id' => $x->id, 'quando' => $x->created_at, 'aparelho' => $x->aparelho, 'numero' => (string) $x->numero, 'pecas' => $x->pecas, 'filial' => $x->filial, 'quem' => $x->quem,
                'custou' => $x->custo === null ? null : (float) $x->custo, 'valor' => $x->valor === null ? null : (float) $x->valor, 'descarte' => $x->descarte === null ? null : (float) $x->descarte,
                'situacao' => match ($x->status) {
                    'feita' => ['Desmontado', 'success'], 'recusada' => ['Recusado: '.$x->resposta, 'destructive'], 'desfeita' => ['Desfeito', 'neutral'], default => ['Espera aprovação', 'warning'],
                },
                'acoes' => array_values(array_intersect($aprova, match ($x->status) {
                    'espera' => (int) $x->created_by !== (int) $c->usuario->id || $this->podeAprovarOProprio($c) ? ['aprovar', 'recusar'] : ['recusar'], 'feita' => ['desfazer'], default => [],
                }))]);
    }

    public function gravar(Contexto $c, array $d): string
    {
        // Pedido igual, da mesma pessoa, em segundos: é o clique repetido.
        if (DB::table('assistencia_desmontagens')->where('business_id', $c->empresa)->where('created_by', $c->usuario->id)->where('variation_id', $d['produto'])->where('location_id', $d['local'])
            ->where('numero', $d['numero'])->where('created_at', '>=', now()->subSeconds(self::REPETIDO))->exists()) {
            $this->recusar('Este aparelho acabou de ser lançado. Confira na lista antes de lançar outro igual.');
        }
        $id = $this->desmontagem->pedir($c->empresa, ['produto' => $d['produto'], 'local' => $d['local'], 'numero' => $d['numero'], 'motivo' => $d['motivo'], 'descarte' => $d['fecha'] ? (float) $d['descarte'] : null,
            'pecas' => array_map(fn ($p) => ['produto' => $p['produto'], 'quantidade' => $p['quantidade'], 'valor' => $p['divide'] ? null : (float) $p['valor']], $d['pecas'])], (int) $c->usuario->id);
        if (! $this->podeAprovarOProprio($c) || ! $c->usuario->can('purchase.create')) {
            return 'Pedido registrado. O estoque só muda depois que outra pessoa aprovar.';
        }
        $this->desmontagem->aprovar($c->empresa, $id, (int) $c->usuario->id, (bool) $c->usuario->can('view_purchase_price'));

        return 'Aparelho desmontado. As peças estão no estoque.';
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        $x = $this->registro('assistencia_desmontagens', $c, $id);
        $c->podeFilial((int) $x->location_id) || $this->recusar('Este aparelho é de outra filial.');
        $quem = (int) $c->usuario->id;
        if ($acao === 'aprovar') {
            $this->desmontagem->aprovar($c->empresa, (int) $x->id, $quem, (bool) $c->usuario->can('view_purchase_price'));

            return 'Aparelho desmontado. As peças estão no estoque.';
        }
        if ($acao === 'recusar') {
            $this->desmontagem->negar($c->empresa, (int) $x->id, $d['motivo'], $quem);

            return 'Pedido recusado. Nada mudou no estoque.';
        }
        $this->desmontagem->desfazer($c->empresa, (int) $x->id, $quem);

        return 'Desfeito. O aparelho voltou ao estoque e as peças saíram.';
    }

    private function podeAprovarOProprio(Contexto $c): bool
    {
        return $this->regras->valor($c->empresa, DesmontagemDeAparelho::REGRA) === 1;
    }
}
