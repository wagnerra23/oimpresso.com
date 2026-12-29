<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\PrazoDoCliente;
use Illuminate\Support\Facades\DB;

/** Quantos dias de validade cada cliente exige, no geral ou por produto. A venda dele só usa lote dentro desse prazo. */
final class PrazoDosClientes extends Assunto
{
    public function regra(): string
    {
        return PrazoDoCliente::REGRA;
    }

    public function titulo(): string
    {
        return 'Validade por cliente';
    }

    public function explica(): string
    {
        return 'Quantos dias de validade o cliente exige. A venda dele usa só lote dentro do prazo; se não bastar, avisa quanto falta. O lote que vence antes fica para os outros clientes.';
    }

    public function permissaoDeVer(): string
    {
        return 'sell.create';
    }

    /** É uma condição do cliente: muda quem pode mudar o cadastro dele. */
    public function permissaoDeMudar(): string
    {
        return 'customer.update';
    }

    public function botao(): string
    {
        return 'Novo prazo';
    }

    public function campos(Contexto $c): array
    {
        return ['cliente' => ['rotulo' => 'Cliente', 'tipo' => 'cliente'], 'dias' => $this->dias(),
            'produto' => ['rotulo' => 'Produto', 'tipo' => 'produto', 'livre' => true, 'ajuda' => 'Vazio vale para todos. Com produto, vale só para ele, no lugar do geral.']];
    }

    private function dias(): array
    {
        return ['rotulo' => 'Dias de validade', 'tipo' => 'numero', 'minimo' => 0, 'ajuda' => 'O lote precisa vencer daqui a esses dias ou mais.'];
    }

    public function colunas(): array
    {
        return ['cliente' => ['Cliente', 'texto'], 'produto' => ['Produto', 'texto'], 'dias' => ['Mínimo em dias', 'qtd'], 'desde' => ['Aceita lote que vence a partir de', 'data']];
    }

    public function acoes(Contexto $c): array
    {
        return ['mudar' => ['rotulo' => 'Mudar', 'campos' => ['dias' => $this->dias()]], 'tirar' => ['rotulo' => 'Tirar', 'confirma' => 'A venda deste cliente volta a usar qualquer lote que não venceu.']];
    }

    public function linhas(Contexto $c): iterable
    {
        return DB::table(PrazoDoCliente::TABELA.' as x')->join('contacts as k', 'k.id', '=', 'x.contact_id')->leftJoin('products as p', 'p.id', '=', 'x.product_id')
            ->where('x.business_id', $c->empresa)->where('k.business_id', $c->empresa)->orderBy('k.name')->orderByRaw('x.product_id IS NOT NULL')->orderBy('p.name')->limit(3000)
            ->get(['x.id', 'x.dias', 'k.name as cliente', 'p.name as produto'])
            ->map(fn ($x) => ['id' => $x->id, 'cliente' => $x->cliente, 'produto' => $x->produto ?? 'Todos', 'dias' => (int) $x->dias, 'desde' => now()->addDays((int) $x->dias)->toDateString(),
                'acoes' => ['mudar', 'tirar'], 'valores' => ['mudar' => ['dias' => (int) $x->dias]]]);
    }

    public function gravar(Contexto $c, array $d): string
    {
        $chave = ['business_id' => $c->empresa, 'contact_id' => $d['cliente'],
            'product_id' => $d['produto'] === null ? null : (int) DB::table('variations')->where('id', $d['produto'])->value('product_id')];
        if (DB::table(PrazoDoCliente::TABELA)->where($chave)->exists()) {
            $this->recusar('Este cliente já tem prazo '.($d['produto'] === null ? 'geral' : 'para este produto').'. Use Mudar.');
        }
        DB::table(PrazoDoCliente::TABELA)->insert($chave + ['dias' => $this->inteiro($d['dias']), 'created_by' => $c->usuario->id, 'created_at' => now(), 'updated_at' => now()]);

        return 'Prazo gravado.';
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        $x = $this->registro(PrazoDoCliente::TABELA, $c, $id);
        if ($acao === 'tirar') {
            DB::table(PrazoDoCliente::TABELA)->where('id', $x->id)->delete();

            return 'Prazo tirado.';
        }
        DB::table(PrazoDoCliente::TABELA)->where('id', $x->id)->update(['dias' => $this->inteiro($d['dias']), 'updated_at' => now()]);

        return 'Prazo mudado.';
    }

    private function inteiro(float $dias): int
    {
        if ($dias > 3650 || abs($dias - round($dias)) > 0.00001) {
            $this->recusar('Use dias inteiros, até 3650.');
        }

        return (int) round($dias);
    }
}
