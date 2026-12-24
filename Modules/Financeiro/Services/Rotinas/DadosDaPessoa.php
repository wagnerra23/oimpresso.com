<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;

/** Tudo o que o Financeiro guarda de uma pessoa, para entregar quando ela pede (US-FIN-101). A planilha sai do botão da tela. */
final class DadosDaPessoa extends Consulta
{
    public function chave(): string
    {
        return 'dados_da_pessoa';
    }

    public function campos(int $biz): array
    {
        return [['nome' => 'pessoa', 'rotulo' => 'Pessoa', 'tipo' => 'escolha', 'obrigatorio' => true, 'opcoes' => $this->opcoesDeContatos($biz, ['customer', 'supplier', 'both'])]];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        $p = $this->contatoDaEmpresa($biz, $d['pessoa'] ?? 0);
        $titulos = DB::table('fin_titulos')->where('business_id', $biz)->where('cliente_id', $p->id)->orderBy('id')->get();
        $ids = $titulos->pluck('id');
        $linhas = $titulos->map(fn ($t) => ['Conta', self::dia($t->emissao), "{$t->numero}, {$t->tipo}, vence ".self::dia($t->vencimento).", {$t->status}", self::reais(self::centavos($t->valor_total))]);
        $junta = fn (string $tabela, string $coluna = 'titulo_id') => \Illuminate\Support\Facades\Schema::hasTable($tabela) ? DB::table($tabela)->where('business_id', $biz)->whereIn($coluna, $ids)->orderBy('id')->get() : collect();
        $linhas = $linhas
            ->concat($junta('fin_titulo_baixas')->map(fn ($b) => ['Pagamento', self::dia($b->data_baixa), (string) $b->meio_pagamento, self::reais(self::centavos($b->valor_baixa + $b->juros + $b->multa - $b->desconto))]))
            ->concat($junta('fin_titulo_lembretes')->map(fn ($l) => ['Lembrete', self::dia($l->created_at), "{$l->canal}, {$l->status}", '']))
            ->concat($junta('fin_titulo_comments')->map(fn ($c) => ['Anotação', self::dia($c->created_at), (string) $c->body, '']))
            ->concat($junta('fin_promessas')->map(fn ($x) => ['Promessa', self::dia($x->created_at), 'Para '.self::dia($x->para).": {$x->conversa}", self::reais(self::centavos($x->valor))]))
            ->concat($junta('fin_cheques')->map(fn ($x) => ['Cheque', self::dia($x->bom_para), "{$x->banco} {$x->numero}, {$x->situacao}", self::reais(self::centavos($x->valor))]))
            // SUPERADMIN: a empresa vem explícita; pelo model do dono, não pela tabela.
            ->concat(\Modules\PaymentGateway\Models\Cobranca::withoutGlobalScopes()->toBase()->where('business_id', $biz)->where('contact_id', $p->id)->orderBy('id')->get(['tipo', 'status', 'valor_centavos', 'created_at'])
                ->map(fn ($c) => ['Cobrança', self::dia($c->created_at), "{$c->tipo}, {$c->status}", self::reais((int) $c->valor_centavos)]));

        return $this->quadro(['O que é', 'Data', 'Detalhe', 'Valor'], $linhas->values()->all(), [['Pessoa', (string) ($p->name ?: $p->supplier_business_name)], ['Registros', (string) $linhas->count()]],
            ['Confirme que o pedido é da própria pessoa antes de entregar.']);
    }
}
