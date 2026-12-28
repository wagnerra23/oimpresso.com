<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\MovimentoInterno;
use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use App\Services\Suprimentos\PlanoDeEstoque;
use Illuminate\Support\Facades\DB;

/** Antes de comprar, usar o que sobra na outra filial. */
final class EntreFiliais extends Assunto
{
    public function __construct(private readonly PlanoDeEstoque $plano, private readonly MovimentoInterno $movimento) {}

    public function regra(): string
    {
        return 'reposicao_entre_filiais';
    }

    public function titulo(): string
    {
        return 'Entre filiais';
    }

    public function explica(): string
    {
        return 'O que falta numa filial e sobra em outra: transfira antes de comprar. A que cede fica com o mínimo dela e 30 dias de venda.';
    }

    public function permissaoDeMudar(): string
    {
        return 'purchase.create';
    }

    public function colunas(): array
    {
        return ['produto' => ['Produto', 'texto'], 'de' => ['Sobra em', 'texto'], 'para' => ['Falta em', 'texto'], 'falta' => ['Falta', 'qtd'], 'quantidade' => ['Transferir', 'qtd']];
    }

    public function acoes(Contexto $c): array
    {
        return ['transferir' => ['rotulo' => 'Transferir', 'confirma' => 'Cria uma transferência pendente. O saldo só muda quando ela for concluída.', 'campos' => ['quantidade' => ['rotulo' => 'Quantidade', 'tipo' => 'numero', 'minimo' => 0.0001]]]];
    }

    public function linhas(Contexto $c): iterable
    {
        $s = $this->plano->entreFiliais($c->empresa)->filter(fn ($x) => $c->podeFilial($x->de) || $c->podeFilial($x->para));
        $nomes = Listas::nomes($c->empresa, $s->pluck('variation_id')->all());
        $locais = DB::table('business_locations')->where('business_id', $c->empresa)->pluck('name', 'id');

        return $s->map(fn ($x) => ['id' => "{$x->de}-{$x->para}-{$x->variation_id}", 'produto' => $nomes[$x->variation_id] ?? '', 'de' => $locais[$x->de] ?? '', 'para' => $locais[$x->para] ?? '', 'falta' => $x->falta, 'quantidade' => $x->quantidade,
            'acoes' => $c->podeFilial($x->de) ? ['transferir'] : [], 'valores' => ['transferir' => ['quantidade' => $x->quantidade]]])->values();
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        [$de, $para, $variacao] = array_pad(array_map('intval', explode('-', $id)), 3, 0);
        if (! $c->podeFilial($de) || DB::table('business_locations')->where('business_id', $c->empresa)->whereIn('id', [$de, $para])->count() !== 2) {
            $this->recusar('Só quem cuida da filial que cede transfere.');
        }
        $sugestao = $this->plano->entreFiliais($c->empresa)->first(fn ($x) => $x->de === $de && $x->para === $para && $x->variation_id === $variacao);
        if ($sugestao === null || $d['quantidade'] > $sugestao->quantidade) {
            $this->recusar('A sobra mudou. Atualize a tela.');
        }
        $t = $this->movimento->transferir($c->empresa, $de, $para, [['variation_id' => $variacao, 'quantidade' => $d['quantidade']]], 'Reposição entre filiais', (int) $c->usuario->id);

        return "Transferência {$t->ref_no} criada, pendente.";
    }
}
