<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use Illuminate\Support\Facades\DB;

/** As ordens em rascunho que esperam inspeção. Reprovada trava a finalização (`LiberacaoDaOrdem`) até uma nova aprovar. */
final class InspecoesDaOrdem extends Assunto
{
    public function regra(): string
    {
        return 'inspecao_na_fabricacao';
    }

    public function titulo(): string
    {
        return 'Inspeções';
    }

    public function explica(): string
    {
        return 'Ordens que precisam de inspeção. A reprovada não finaliza até passar numa nova.';
    }

    public function permissaoDeVer(): string
    {
        return 'manufacturing.access_production';
    }

    public function permissaoDeMudar(): string
    {
        return 'manufacturing.access_production';
    }

    public function colunas(): array
    {
        return ['ordem' => ['Ordem', 'texto'], 'produto' => ['Produto', 'texto'], 'quantidade' => ['Quantidade', 'qtd'], 'quem' => ['Quem inspecionou', 'texto'], 'reprovou' => ['O que não passou', 'texto'], 'situacao' => ['Situação', 'selo']];
    }

    public function acoes(Contexto $c): array
    {
        return ['inspecionar' => ['rotulo' => 'Inspecionar', 'campos' => ['respostas' => ['rotulo' => 'Conferência', 'tipo' => 'itens', 'fixo' => true, 'campos' => ['pergunta' => ['rotulo' => 'Pergunta', 'tipo' => 'texto', 'fixo' => true], 'passou' => ['rotulo' => 'Passou', 'tipo' => 'sim']]],
            'observacao' => ['rotulo' => 'Observação', 'tipo' => 'texto', 'livre' => true]]]];
    }

    public function linhas(Contexto $c): iterable
    {
        $ultima = DB::table('mfg_inspecoes')->where('business_id', $c->empresa)->groupBy('transaction_id')->selectRaw('MAX(id) as id');

        return Listas::comProduto(DB::table('transactions as t')->join('purchase_lines as l', 'l.transaction_id', '=', 't.id'), $c->empresa, 'l.variation_id')->join('mfg_fichas_inspecao as f', fn ($j) => $j->on('f.variation_id', '=', 'l.variation_id')->on('f.business_id', '=', 't.business_id'))
            ->leftJoin('mfg_inspecoes as i', fn ($j) => $j->on('i.transaction_id', '=', 't.id')->whereIn('i.id', $ultima))->leftJoin('users as u', 'u.id', '=', 'i.created_by')->where('t.business_id', $c->empresa)->where('t.type', 'production_purchase')->where('t.status', 'pending')
            ->when($c->filiais !== null, fn ($q) => $q->whereIn('t.location_id', $c->filiais))->orderByRaw('i.aprovada IS NOT NULL, i.aprovada, t.id')->limit(1000)
            ->selectRaw('t.id, t.ref_no, l.quantity, f.perguntas, i.aprovada, i.respostas, '.Listas::pessoa().' as quem, '.Listas::produto().' as produto')->get()->map(function ($t) {
                $reprovou = array_column(array_filter((array) json_decode((string) $t->respostas, true), fn ($r) => ! $r['passou']), 'pergunta');

                return ['id' => $t->id, 'ordem' => $t->ref_no, 'produto' => $t->produto, 'quantidade' => (float) $t->quantity, 'quem' => $t->quem ?: 'ninguém ainda', 'reprovou' => $reprovou === [] ? 'nada' : implode('; ', $reprovou),
                    'situacao' => $t->aprovada === null ? ['Falta inspecionar', 'warning'] : ($t->aprovada ? ['Aprovada', 'success'] : ['Reprovada', 'destructive']), 'acoes' => ['inspecionar'],
                    'valores' => ['inspecionar' => ['respostas' => array_map(fn ($p) => ['pergunta' => $p, 'passou' => false], json_decode((string) $t->perguntas, true))]]];
            });
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        $o = DB::table('transactions as t')->join('purchase_lines as l', 'l.transaction_id', '=', 't.id')->join('mfg_fichas_inspecao as f', fn ($j) => $j->on('f.variation_id', '=', 'l.variation_id')->on('f.business_id', '=', 't.business_id'))
            ->where('t.business_id', $c->empresa)->where('t.type', 'production_purchase')->where('t.status', 'pending')->where('t.id', (int) $id)->lockForUpdate()->first(['t.id', 't.location_id', 'f.perguntas']);
        if ($o === null || ! $c->podeFilial((int) $o->location_id)) {
            $this->recusar('Esta ordem não espera mais inspeção.');
        }
        // A ficha manda: resposta que falta ou sobra não aprova ordem.
        if (array_column($d['respostas'], 'pergunta') !== json_decode((string) $o->perguntas, true)) {
            $this->recusar('A ficha mudou. Atualize a tela e responda de novo.');
        }
        $aprovada = ! in_array(false, array_column($d['respostas'], 'passou'), true);
        DB::table('mfg_inspecoes')->insert(['business_id' => $c->empresa, 'transaction_id' => $o->id, 'aprovada' => $aprovada, 'respostas' => json_encode($d['respostas'], JSON_UNESCAPED_UNICODE), 'observacao' => $d['observacao'], 'created_by' => $c->usuario->id, 'created_at' => now(), 'updated_at' => now()]);

        return $aprovada ? 'Aprovada. A ordem já pode ser finalizada.' : 'Reprovada. A ordem fica travada até passar numa nova inspeção.';
    }
}
