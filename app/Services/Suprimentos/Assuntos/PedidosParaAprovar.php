<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use App\Services\Suprimentos\TrilhaDeCompras;
use Illuminate\Support\Facades\DB;
use Modules\Compras\Services\AlcadaDoPedido;

/**
 * Os pedidos que passaram do limite de quem fez (US-COM-032). A alçada segurava o pedido, mas não havia tela para decidir.
 * Aparece com a alçada de compras ligada; quem decide é conferido por `AlcadaDoPedido::decidir`.
 */
final class PedidosParaAprovar extends Assunto
{
    public function __construct(private readonly AlcadaDoPedido $alcada, private readonly TrilhaDeCompras $trilha) {}

    public function regra(): string
    {
        return 'alcada_por_centro';
    }

    public function ligado(int $empresa, array $ligadas): bool
    {
        return $this->alcada->config($empresa)['ativo'];
    }

    public function titulo(): string
    {
        return 'Pedidos para aprovar';
    }

    public function explica(): string
    {
        return 'Pedidos que passaram do limite de quem fez. Só o aprovado vira compra recebida.';
    }

    public function permissaoDeVer(): string
    {
        return 'purchase_order.view_all';
    }

    public function permissaoDeMudar(): string
    {
        return 'purchase_order.view_all';
    }

    public function colunas(): array
    {
        return ['numero' => ['Pedido', 'texto'], 'data' => ['Data', 'data'], 'fornecedor' => ['Fornecedor', 'texto'], 'quem' => ['Quem pediu', 'texto'], 'valor' => ['Valor', 'dinheiro'],
            'nivel' => ['Quem aprova', 'texto'], 'situacao' => ['Situação', 'selo']];
    }

    public function acoes(Contexto $c): array
    {
        return ['aprovar' => ['rotulo' => 'Aprovar', 'confirma' => 'O pedido fica liberado para virar compra recebida.'], 'recusar' => ['rotulo' => 'Recusar', 'campos' => ['motivo' => ['rotulo' => 'Motivo', 'tipo' => 'texto']]]];
    }

    public function linhas(Contexto $c): iterable
    {
        $pode = fn (string $nivel): bool => $this->alcada->podeDecidir($c->usuario, $nivel);
        $pode = ['gerente' => $pode('gerente'), 'diretoria' => $pode('diretoria')];

        return DB::table('compras_aprovacoes_pedido as a')->join('transactions as t', 't.id', '=', 'a.transaction_id')->leftJoin('contacts as f', 'f.id', '=', 't.contact_id')->leftJoin('users as u', 'u.id', '=', 'a.pedido_por')
            ->where('a.business_id', $c->empresa)->where('t.business_id', $c->empresa)->when($c->filiais !== null, fn ($q) => $q->whereIn('t.location_id', $c->filiais))
            ->orderByRaw("(a.status <> 'pendente'), a.id desc")->limit(1000)
            ->selectRaw("a.*, t.ref_no, t.transaction_date, COALESCE(NULLIF(f.supplier_business_name, ''), f.name) as fornecedor, ".Listas::pessoa().' as quem')->get()
            ->map(fn ($a) => ['id' => $a->transaction_id, 'numero' => $a->ref_no, 'data' => $a->transaction_date, 'fornecedor' => $a->fornecedor, 'quem' => $a->quem, 'valor' => (float) $a->valor,
                'nivel' => $a->nivel === 'gerente' ? 'Gerente' : 'Diretoria',
                'situacao' => ['pendente' => ['Espera aprovação', 'warning'], 'aprovado' => ['Aprovado', 'success'], 'recusado' => ['Recusado: '.$a->motivo, 'destructive']][$a->status] ?? [$a->status, 'neutral'],
                'acoes' => $a->status === 'pendente' && $pode[$a->nivel] ? ['aprovar', 'recusar'] : []]);
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        $filial = DB::table('transactions')->where('business_id', $c->empresa)->where('type', 'purchase_order')->where('id', (int) $id)->value('location_id');
        if ($filial === null || ! $c->podeFilial((int) $filial)) {
            $this->recusar('Este pedido não existe mais. Atualize a tela.');
        }
        $this->alcada->decidir($c->empresa, (int) $id, $c->usuario, $acao === 'aprovar', $d['motivo'] ?? null);
        $this->trilha->anotar($c->empresa, (int) $id, $acao === 'aprovar' ? 'aprovado' : 'recusado', ['motivo' => $d['motivo'] ?? null], (int) $c->usuario->id);

        return $acao === 'aprovar' ? 'Pedido aprovado.' : 'Pedido recusado.';
    }
}
