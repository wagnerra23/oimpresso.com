<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use App\Services\Suprimentos\TrilhaDeCompras;
use Illuminate\Support\Facades\DB;

/** Requisição interna: um pede, outro aprova, e só então vira pedido (`ControleDoPedido` recusa a não aprovada). */
final class RequisicoesParaAprovar extends Assunto
{
    public function __construct(private readonly TrilhaDeCompras $trilha) {}

    public function regra(): string
    {
        return 'requisicao_com_aprovacao';
    }

    public function titulo(): string
    {
        return 'Requisições';
    }

    public function explica(): string
    {
        return 'O que a equipe pediu para comprar. Só a requisição aprovada vira pedido.';
    }

    public function permissaoDeVer(): string
    {
        return 'purchase_requisition.view_all';
    }

    public function permissaoDeMudar(): string
    {
        return 'purchase_order.create';
    }

    public function colunas(): array
    {
        return ['numero' => ['Requisição', 'texto'], 'pedida' => ['Pedida em', 'data'], 'quem' => ['Quem pediu', 'texto'], 'filial' => ['Filial', 'texto'],
            'itens' => ['O que pediu', 'texto'], 'situacao' => ['Situação', 'selo']];
    }

    public function acoes(Contexto $c): array
    {
        return ['aprovar' => ['rotulo' => 'Aprovar', 'confirma' => 'A requisição fica liberada para virar pedido.'],
            'recusar' => ['rotulo' => 'Recusar', 'campos' => ['motivo' => ['rotulo' => 'Motivo', 'tipo' => 'texto']]]];
    }

    public function linhas(Contexto $c): iterable
    {
        $itens = Listas::comProduto(DB::table('purchase_lines as l'), $c->empresa, 'l.variation_id')->join('transactions as r', 'r.id', '=', 'l.transaction_id')
            ->where('r.type', 'purchase_requisition')->where('r.business_id', $c->empresa)->groupBy('l.transaction_id')
            ->selectRaw('l.transaction_id, GROUP_CONCAT(CONCAT(TRIM(TRAILING "." FROM TRIM(TRAILING "0" FROM l.quantity)), " ", COALESCE(un.short_name, ""), " de ", '.Listas::produto().') SEPARATOR "; ") as itens');

        return DB::table('transactions as t')->leftJoin('compras_requisicao_aprovacoes as a', fn ($j) => $j->on('a.transaction_id', '=', 't.id')->on('a.business_id', '=', 't.business_id'))
            ->leftJoin('users as u', 'u.id', '=', 't.created_by')->join('business_locations as f', 'f.id', '=', 't.location_id')->leftJoinSub($itens, 'i', 'i.transaction_id', '=', 't.id')
            ->where('t.business_id', $c->empresa)->where('t.type', 'purchase_requisition')->where('t.status', '<>', 'completed')
            ->when($c->filiais !== null, fn ($q) => $q->whereIn('t.location_id', $c->filiais))->orderByDesc('t.id')->limit(1000)
            ->selectRaw('t.id, t.ref_no, t.transaction_date, t.created_by, f.name as filial, i.itens, a.status, a.motivo, '.Listas::pessoa().' as quem')->get()
            ->map(fn ($r) => ['id' => $r->id, 'numero' => $r->ref_no, 'pedida' => $r->transaction_date, 'quem' => $r->quem, 'filial' => $r->filial, 'itens' => $r->itens,
                'situacao' => match ($r->status) {
                    'aprovada' => ['Aprovada', 'success'], 'recusada' => ['Recusada: '.$r->motivo, 'destructive'], default => ['Espera aprovação', 'warning'],
                },
                // Quem pediu não aprova o próprio pedido.
                'acoes' => $r->status === null && (int) $r->created_by !== (int) $c->usuario->id ? ['aprovar', 'recusar'] : []]);
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        $r = DB::table('transactions')->where('business_id', $c->empresa)->where('type', 'purchase_requisition')->where('id', (int) $id)->lockForUpdate()->first(['id', 'ref_no', 'location_id', 'created_by']);
        if ($r === null || ! $c->podeFilial((int) $r->location_id)) {
            $this->recusar('Esta requisição não existe mais. Atualize a tela.');
        }
        if ((int) $r->created_by === (int) $c->usuario->id) {
            $this->recusar('Quem pediu não aprova a própria requisição.');
        }
        if (DB::table('compras_requisicao_aprovacoes')->where('business_id', $c->empresa)->where('transaction_id', $r->id)->exists()) {
            $this->recusar('Esta requisição já foi decidida.');
        }
        $status = $acao === 'aprovar' ? 'aprovada' : 'recusada';
        DB::table('compras_requisicao_aprovacoes')->insert(['business_id' => $c->empresa, 'transaction_id' => $r->id, 'status' => $status, 'motivo' => $d['motivo'] ?? null,
            'created_by' => $c->usuario->id, 'created_at' => now(), 'updated_at' => now()]);
        $this->trilha->anotar($c->empresa, (int) $r->id, $status, ['motivo' => $d['motivo'] ?? null], (int) $c->usuario->id);

        return "Requisição {$r->ref_no} {$status}.";
    }

    /** Das requisições dadas, as que ainda não podem virar pedido. @param list<int> $ids @return list<string> */
    public static function semAprovacao(int $empresa, array $ids): array
    {
        return DB::table('transactions as t')->where('t.business_id', $empresa)->where('t.type', 'purchase_requisition')->whereIn('t.id', $ids)
            ->whereNotExists(fn ($q) => $q->from('compras_requisicao_aprovacoes as a')->whereColumn('a.transaction_id', 't.id')->where('a.business_id', $empresa)->where('a.status', 'aprovada'))
            ->pluck('t.ref_no')->map(strval(...))->all();
    }
}
