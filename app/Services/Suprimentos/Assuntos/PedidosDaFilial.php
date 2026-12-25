<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\MovimentoInterno;
use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use Illuminate\Support\Facades\DB;

/** A filial pede mercadoria para outra; quem atende gera a transferência pendente, inteira ou em partes. */
final class PedidosDaFilial extends Assunto
{
    public function __construct(private readonly MovimentoInterno $movimento) {}

    public function regra(): string
    {
        return 'pedido_entre_filiais';
    }

    public function titulo(): string
    {
        return 'Pedidos das filiais';
    }

    public function explica(): string
    {
        return 'Uma filial pede mercadoria para outra. Quem atende gera a transferência com um toque.';
    }

    public function permissaoDeMudar(): string
    {
        return 'purchase.create';
    }

    public function botao(): string
    {
        return 'Pedir mercadoria';
    }

    public function campos(Contexto $c): array
    {
        return ['para' => ['rotulo' => 'Para qual filial', 'tipo' => 'local'], 'de' => ['rotulo' => 'Pedir para', 'tipo' => 'local', 'qualquer_filial' => true],
            'itens' => ['rotulo' => 'Produtos', 'tipo' => 'itens', 'campos' => ['produto' => ['rotulo' => 'Produto', 'tipo' => 'produto'], 'quantidade' => ['rotulo' => 'Quantidade', 'tipo' => 'numero', 'minimo' => 0.0001]]]];
    }

    public function colunas(): array
    {
        return ['quando' => ['Pedido em', 'data'], 'para' => ['Quem pediu', 'texto'], 'de' => ['Quem atende', 'texto'], 'produto' => ['Produto', 'texto'], 'quantidade' => ['Pedido', 'qtd'], 'atendida' => ['Atendido', 'qtd'],
            'saldo' => ['Saldo de quem atende', 'qtd'], 'situacao' => ['Situação', 'selo']];
    }

    public function acoes(Contexto $c): array
    {
        return ['atender' => ['rotulo' => 'Atender', 'confirma' => 'Cria uma transferência pendente. O saldo só muda quando ela for concluída.', 'campos' => ['quantidade' => ['rotulo' => 'Quantidade', 'tipo' => 'numero', 'minimo' => 0.0001]]],
            'recusar' => ['rotulo' => 'Recusar', 'campos' => ['motivo' => ['rotulo' => 'Motivo', 'tipo' => 'texto']]]];
    }

    public function linhas(Contexto $c): iterable
    {
        return Listas::comProduto(DB::table('estoque_pedidos_filial as x'), $c->empresa, 'x.variation_id')->join('business_locations as pa', 'pa.id', '=', 'x.para_local')->join('business_locations as de', 'de.id', '=', 'x.de_local')
            ->leftJoin('transactions as t', 't.id', '=', 'x.transfer_id')->where('x.business_id', $c->empresa)->whereNull('x.purchase_id')
            ->when($c->filiais !== null, fn ($q) => $q->where(fn ($w) => $w->whereIn('x.para_local', $c->filiais)->orWhereIn('x.de_local', $c->filiais)))->orderByRaw("(x.status <> 'aberto'), x.id desc")->limit(2000)
            ->selectRaw('x.*, pa.name as para, de.name as de, t.ref_no, '.Listas::produto().' as produto, (SELECT SUM(s.qty_available) FROM variation_location_details s WHERE s.location_id = x.de_local AND s.variation_id = x.variation_id) as saldo')->get()
            ->map(fn ($x) => ['id' => $x->id, 'quando' => $x->created_at, 'para' => $x->para, 'de' => $x->de, 'produto' => $x->produto, 'quantidade' => (float) $x->quantidade, 'atendida' => (float) $x->atendida, 'saldo' => (float) $x->saldo,
                'situacao' => match ($x->status) {
                    'atendido' => ["Atendido na {$x->ref_no}", 'success'], 'recusado' => ["Recusado: {$x->motivo}", 'destructive'], default => $x->atendida > 0 ? ['Falta parte', 'warning'] : ['Esperando', 'warning'],
                },
                // Só quem cuida da filial que vai mandar atende ou recusa.
                'acoes' => $x->status === 'aberto' && $c->podeFilial((int) $x->de_local) ? ['atender', 'recusar'] : [], 'valores' => ['atender' => ['quantidade' => max(0, min(round($x->quantidade - $x->atendida, 4), (float) $x->saldo))]]]);
    }

    public function gravar(Contexto $c, array $d): string
    {
        if ($d['para'] === $d['de']) {
            $this->recusar('Escolha outra filial para atender.');
        }
        DB::table('estoque_pedidos_filial')->insert(array_map(fn ($i) => ['business_id' => $c->empresa, 'para_local' => $d['para'], 'de_local' => $d['de'], 'variation_id' => $i['produto'], 'quantidade' => $i['quantidade'],
            'created_by' => $c->usuario->id, 'created_at' => now(), 'updated_at' => now()], $d['itens']));

        return 'Pedido enviado para a outra filial.';
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        $x = $this->registro('estoque_pedidos_filial', $c, $id);
        if ($x->status !== 'aberto' || ! $c->podeFilial((int) $x->de_local)) {
            $this->recusar('Este pedido já foi atendido ou é de outra filial.');
        }
        if ($acao === 'recusar') {
            DB::table('estoque_pedidos_filial')->where('id', $x->id)->update(['status' => 'recusado', 'motivo' => $d['motivo'], 'updated_at' => now()]);

            return 'Pedido recusado.';
        }
        $falta = round($x->quantidade - $x->atendida, 4);
        if ($d['quantidade'] > $falta) {
            $this->recusar('Faltam só '.Listas::br($falta).' deste pedido.');
        }
        $t = $this->movimento->transferir($c->empresa, (int) $x->de_local, (int) $x->para_local, [['variation_id' => (int) $x->variation_id, 'quantidade' => $d['quantidade']]], "Do pedido da filial {$x->id}", (int) $c->usuario->id);
        DB::table('estoque_pedidos_filial')->where('id', $x->id)->update(['atendida' => $x->atendida + $d['quantidade'], 'status' => $d['quantidade'] >= $falta ? 'atendido' : 'aberto', 'transfer_id' => $t->id, 'updated_at' => now()]);

        return "Transferência {$t->ref_no} criada, pendente.";
    }
}
