<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use Illuminate\Support\Facades\DB;

/** Material do cliente ou do fornecedor que está conosco. Não entra no nosso saldo nem no nosso valor de estoque. */
final class DeTerceiros extends Assunto
{
    public function regra(): string
    {
        return 'mercadoria_de_terceiros';
    }

    public function titulo(): string
    {
        return 'De terceiros';
    }

    public function explica(): string
    {
        return 'Material de cliente ou fornecedor que está conosco. Não soma no nosso estoque nem no nosso valor.';
    }

    public function botao(): string
    {
        return 'Recebemos material';
    }

    public function campos(Contexto $c): array
    {
        return ['dono' => ['rotulo' => 'De quem é', 'tipo' => 'escolha', 'opcoes' => DB::table('contacts')->where('business_id', $c->empresa)->where('contact_status', 'active')->whereNull('deleted_at')
            ->whereIn('type', ['customer', 'supplier', 'both'])->orderBy('name')->limit(3000)->selectRaw("id, COALESCE(NULLIF(supplier_business_name, ''), name) as nome")->pluck('nome', 'id')->all()],
            'descricao' => ['rotulo' => 'O que é', 'tipo' => 'texto'], 'local' => ['rotulo' => 'Filial', 'tipo' => 'local'], 'quantidade' => ['rotulo' => 'Quantidade', 'tipo' => 'numero', 'minimo' => 0.0001],
            'entrou' => ['rotulo' => 'Chegou em', 'tipo' => 'data', 'inicial' => now()->toDateString()], 'devolver_ate' => ['rotulo' => 'Devolver até', 'tipo' => 'data', 'livre' => true]];
    }

    public function colunas(): array
    {
        return ['dono' => ['De quem é', 'texto'], 'descricao' => ['Material', 'texto'], 'filial' => ['Filial', 'texto'], 'entrou' => ['Chegou', 'data'], 'quantidade' => ['Recebido', 'qtd'], 'usada' => ['Usado', 'qtd'],
            'devolvida' => ['Devolvido', 'qtd'], 'resta' => ['Está conosco', 'qtd'], 'situacao' => ['Situação', 'selo']];
    }

    public function acoes(Contexto $c): array
    {
        $q = ['quantidade' => ['rotulo' => 'Quantidade', 'tipo' => 'numero', 'minimo' => 0.0001]];

        return ['usar' => ['rotulo' => 'Usar', 'campos' => $q, 'confirma' => 'Quanto foi usado no serviço dele.'], 'devolver' => ['rotulo' => 'Devolver', 'campos' => $q]];
    }

    public function linhas(Contexto $c): iterable
    {
        return DB::table('estoque_de_terceiros as t')->join('contacts as k', 'k.id', '=', 't.contact_id')->join('business_locations as f', 'f.id', '=', 't.location_id')->where('t.business_id', $c->empresa)
            ->when($c->filiais !== null, fn ($q) => $q->whereIn('t.location_id', $c->filiais))->orderByRaw('(t.quantidade - t.usada - t.devolvida <= 0), t.devolver_ate is null, t.devolver_ate, t.id desc')->limit(2000)
            ->selectRaw("t.*, f.name as filial, COALESCE(NULLIF(k.supplier_business_name, ''), k.name) as dono")->get()->map(function ($t) {
                $resta = round($t->quantidade - $t->usada - $t->devolvida, 4);

                return ['id' => $t->id, 'dono' => $t->dono, 'descricao' => $t->descricao, 'filial' => $t->filial, 'entrou' => $t->entrou_em, 'quantidade' => (float) $t->quantidade, 'usada' => (float) $t->usada, 'devolvida' => (float) $t->devolvida, 'resta' => $resta,
                    'situacao' => $resta <= 0 ? ['Encerrado', 'neutral'] : ($t->devolver_ate !== null && $t->devolver_ate < now()->toDateString() ? ['Devolução atrasada', 'destructive'] : ['Conosco', 'success']),
                    'acoes' => $resta > 0 ? ['usar', 'devolver'] : [], 'valores' => ['devolver' => ['quantidade' => $resta]]];
            });
    }

    public function gravar(Contexto $c, array $d): string
    {
        DB::table('estoque_de_terceiros')->insert(['business_id' => $c->empresa, 'contact_id' => $d['dono'], 'descricao' => $d['descricao'], 'location_id' => $d['local'], 'quantidade' => $d['quantidade'], 'entrou_em' => $d['entrou'],
            'devolver_ate' => $d['devolver_ate'], 'created_by' => $c->usuario->id, 'created_at' => now(), 'updated_at' => now()]);

        return 'Material registrado.';
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        $t = $this->registro('estoque_de_terceiros', $c, $id);
        $resta = round($t->quantidade - $t->usada - $t->devolvida, 4);
        if (! $c->podeFilial((int) $t->location_id) || $d['quantidade'] > $resta) {
            $this->recusar('Só há '.Listas::br($resta).' deste material conosco.');
        }
        DB::table('estoque_de_terceiros')->where('id', $t->id)->increment($acao === 'usar' ? 'usada' : 'devolvida', $d['quantidade'], ['updated_at' => now()]);

        return $acao === 'usar' ? 'Uso registrado.' : 'Devolução registrada.';
    }
}
