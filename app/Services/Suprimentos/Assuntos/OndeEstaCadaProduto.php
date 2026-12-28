<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Assuntos;

use App\Services\Suprimentos\EnderecosDoEstoque;
use App\Services\Suprimentos\Painel\Assunto;
use App\Services\Suprimentos\Painel\Contexto;
use App\Services\Suprimentos\Painel\Listas;
use Illuminate\Support\Facades\DB;

/** O que chegou e ainda não foi guardado (com a sugestão de lugar) e o saldo de cada endereço, para mover. */
final class OndeEstaCadaProduto extends Assunto
{
    public function __construct(private readonly EnderecosDoEstoque $enderecos) {}

    public function regra(): string
    {
        return EnderecosDoEstoque::REGRA;
    }

    public function titulo(): string
    {
        return 'Guardar e mover';
    }

    public function explica(): string
    {
        return 'O que chegou e ainda não tem lugar, com a sugestão de onde guardar, e o saldo de cada endereço.';
    }

    public function colunas(): array
    {
        return ['produto' => ['Produto', 'texto'], 'codigo' => ['Código', 'texto'], 'filial' => ['Filial', 'texto'], 'endereco' => ['Endereço', 'texto'], 'quantidade' => ['Quantidade', 'qtd'], 'situacao' => ['Situação', 'selo']];
    }

    public function acoes(Contexto $c): array
    {
        $campos = ['endereco' => ['rotulo' => 'Endereço', 'tipo' => 'escolha', 'opcoes' => Enderecos::opcoes($c)], 'quantidade' => ['rotulo' => 'Quantidade', 'tipo' => 'numero', 'minimo' => 0.0001]];

        return ['guardar' => ['rotulo' => 'Guardar', 'campos' => $campos], 'mover' => ['rotulo' => 'Mover', 'campos' => $campos]];
    }

    public function linhas(Contexto $c): iterable
    {
        $soltos = $this->enderecos->soltos($c->empresa, $c->filiais);
        $nomes = Listas::comProduto(DB::query()->fromSub(DB::table('variations')->select('id as vid'), 'x'), $c->empresa, 'x.vid')->whereIn('v.id', $soltos->pluck('variation_id')->all())
            ->selectRaw('v.id, v.sub_sku, '.Listas::produto().' as produto')->get()->keyBy('id');
        $filiais = DB::table('business_locations')->where('business_id', $c->empresa)->pluck('name', 'id');
        $sem = $soltos->map(function ($s) use ($c, $nomes, $filiais) {
            $lugar = $this->enderecos->sugerir($c->empresa, (int) $s->location_id, (int) $s->variation_id);

            return ['id' => "s-{$s->location_id}-{$s->variation_id}", 'produto' => $nomes[$s->variation_id]->produto ?? '', 'codigo' => $nomes[$s->variation_id]->sub_sku ?? '', 'filial' => $filiais[$s->location_id] ?? '',
                'endereco' => $lugar === null ? 'nenhum com espaço' : "sugestão: {$lugar->codigo}", 'quantidade' => (float) $s->solto, 'situacao' => ['Sem lugar', 'warning'], 'acoes' => ['guardar'],
                'valores' => ['guardar' => ['endereco' => $lugar === null ? null : (string) $lugar->id, 'quantidade' => $lugar?->cabe === null ? (float) $s->solto : min((float) $s->solto, (float) $lugar->cabe)]]];
        });
        $guardados = Listas::comProduto(DB::table('estoque_por_endereco as q'), $c->empresa, 'q.variation_id')->join('estoque_enderecos as e', 'e.id', '=', 'q.endereco_id')->join('business_locations as f', 'f.id', '=', 'e.location_id')
            ->where('q.business_id', $c->empresa)->where('q.quantidade', '>', 0)->when($c->filiais !== null, fn ($q) => $q->whereIn('e.location_id', $c->filiais))->orderBy('e.codigo')
            ->selectRaw('q.id, q.quantidade, e.codigo as endereco, e.situacao, f.name as filial, v.sub_sku, '.Listas::produto().' as produto')->get()
            ->map(fn ($q) => ['id' => "g-{$q->id}", 'produto' => $q->produto, 'codigo' => $q->sub_sku, 'filial' => $q->filial, 'endereco' => $q->endereco, 'quantidade' => (float) $q->quantidade,
                'situacao' => [EnderecosDoEstoque::SITUACOES[$q->situacao], ['disponivel' => 'success', 'bloqueado' => 'destructive', 'inspecao' => 'warning'][$q->situacao]], 'acoes' => ['mover'], 'valores' => ['mover' => ['quantidade' => (float) $q->quantidade]]]);

        return $sem->concat($guardados);
    }

    public function agir(Contexto $c, string $id, string $acao, array $d): string
    {
        $destino = $this->registro('estoque_enderecos', $c, (string) $d['endereco']);
        if ($acao === 'mover') {
            $de = $this->registro('estoque_por_endereco', $c, substr($id, 2));
            $origem = $this->registro('estoque_enderecos', $c, (string) $de->endereco_id);
            if ((int) $origem->location_id !== (int) $destino->location_id) {
                $this->recusar('Para mudar de filial, use uma transferência.');
            }
            if ((int) $origem->id === (int) $destino->id) {
                $this->recusar('Escolha outro endereço.');
            }
            $this->enderecos->por($c->empresa, (int) $origem->id, (int) $de->variation_id, -$d['quantidade'], (int) $c->usuario->id);
            $variacao = (int) $de->variation_id;
        } else {
            [, $filial, $variacao] = array_pad(array_map('intval', explode('-', $id)), 3, 0);
            $solto = $this->enderecos->soltos($c->empresa, [$filial])->firstWhere('variation_id', $variacao);
            if (! $c->podeFilial($filial) || (int) $destino->location_id !== $filial) {
                $this->recusar('Escolha um endereço da mesma filial.');
            }
            if ($solto === null || (float) $solto->solto + 0.00005 < $d['quantidade']) {
                $this->recusar('Só falta guardar '.Listas::br($solto->solto ?? 0).'.');
            }
        }
        $this->enderecos->por($c->empresa, (int) $destino->id, $variacao, $d['quantidade'], (int) $c->usuario->id);

        return $acao === 'mover' ? "Movido para {$destino->codigo}." : "Guardado em {$destino->codigo}.";
    }
}
