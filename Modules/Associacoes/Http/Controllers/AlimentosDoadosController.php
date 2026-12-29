<?php

declare(strict_types=1);

namespace Modules\Associacoes\Http\Controllers;

use App\Support\Telas\TelaDeGestao as T;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Inertia\Response;
use Modules\Associacoes\Services\AlimentosDoados;

/**
 * Alimentos doados e cestas (US-ASSOC-061), em Gestão › Alimentos. Três permissões, conferidas em toda rota:
 * receber alimento, atender famílias e autorizar a segunda cesta. Quem só recebe alimento não vê família nenhuma.
 */
final class AlimentosDoadosController extends GestaoAssociativaController
{
    private const TELA = self::U.'/alimentos';

    public function alimentos(Request $r, AlimentosDoados $s): Response
    {
        $estoque = $this->pessoa($r)->can(AlimentosDoados::PERMISSAO);
        $atende = $this->pessoa($r)->can(AlimentosDoados::PERMISSAO_FAMILIAS);
        $this->exigir($r, $estoque ? AlimentosDoados::PERMISSAO : AlimentosDoados::PERMISSAO_FAMILIAS);
        $biz = $this->empresa($r);
        $dias = (int) $this->ajuste($r, 'alimentos', 'dias_aviso');
        $lista = $s->alimentos($biz, $dias);
        $soma = fn (string $c) => (float) array_sum(array_column($lista, $c));

        $t = $this->tela($r, 'Alimentos', $this->abas($r), self::TELA, 'O que vence antes sai antes. Vencido não entra em cesta.')->numeros([
            ['rotulo' => 'Bons para entregar', 'valor' => $soma('bom'), 'formato' => 'numero'],
            ['rotulo' => "Vencem em até {$dias} dias", 'valor' => $soma('vence_logo'), 'formato' => 'numero', 'tom' => $soma('vence_logo') > 0 ? 'warning' : 'neutral'],
            ['rotulo' => 'Vencidos para tirar', 'valor' => $soma('vencido'), 'formato' => 'numero', 'tom' => $soma('vencido') > 0 ? 'danger' : 'neutral'],
        ]);
        if ($atende) {
            $this->blocosDasFamilias($t, $r, $biz, $lista);
        }
        if ($estoque) {
            $this->blocosDoEstoque($t, $r, $s, $biz, $lista, $dias);
        }

        return $t->resposta();
    }

    public function cadastrar(Request $r, AlimentosDoados $s): RedirectResponse
    {
        $this->exigir($r, AlimentosDoados::PERMISSAO);

        return $this->fazer(fn () => $this->com('Alimento na lista.', fn () => $s->cadastrar($this->empresa($r), $this->autor($r), $this->escrito($r, 'nome'))));
    }

    public function receber(Request $r, AlimentosDoados $s): RedirectResponse
    {
        $this->exigir($r, AlimentosDoados::PERMISSAO);
        $d = $r->validate(['alimento_id' => ['required', 'integer'], 'quantidade' => ['required', 'integer', 'min:1', 'max:1000000'], 'validade' => ['nullable', 'date_format:Y-m-d'], 'doador' => ['nullable', 'string', 'max:160'], 'contact_id' => ['nullable', 'integer']]);

        return $this->fazer(fn () => $this->com('Doação recebida.', fn () => $s->receber($this->empresa($r), $this->autor($r), (int) $d['alimento_id'], (int) $d['quantidade'], $d['validade'] ?? null, (string) ($d['doador'] ?? ''), $this->numero($d['contact_id'] ?? null))), true);
    }

    public function entrada(Request $r, AlimentosDoados $s, int $id, string $acao): RedirectResponse
    {
        $this->exigir($r, AlimentosDoados::PERMISSAO);
        $biz = $this->empresa($r);
        $this->pertence('assoc_alimento_entradas', $biz, $id);
        $d = $r->validate(['quantidade' => ['nullable', 'integer', 'min:1'], 'ano' => [$acao === 'prestacao' ? 'required' : 'nullable', 'integer', 'min:2000', 'max:2100']]);

        return $this->fazer(fn () => match ($acao) {
            'retirar' => $this->com('Saiu do estoque.', fn () => $s->retirar($biz, $this->autor($r), $id, $this->escrito($r, 'motivo'), $this->numero($d['quantidade'] ?? null))),
            'cancelar' => $this->com('Doação cancelada.', fn () => $s->cancelarEntrada($biz, $this->autor($r), $id)),
            default => $this->pronto($r, 'Prestação de contas ao doador', $s->prestacao($biz, $id, (int) $d['ano'])),
        }, $acao === 'retirar');
    }

    public function cesta(Request $r, AlimentosDoados $s): RedirectResponse
    {
        $this->exigir($r, AlimentosDoados::PERMISSAO_FAMILIAS);

        return $this->fazer(fn () => $this->com('Cesta criada. Agora ponha os alimentos.', fn () => $s->criarCesta($this->empresa($r), $this->autor($r), $this->escrito($r, 'nome'))), true);
    }

    public function item(Request $r, AlimentosDoados $s, int $id): RedirectResponse
    {
        $this->exigir($r, AlimentosDoados::PERMISSAO_FAMILIAS);
        $this->pertence('assoc_cestas', $this->empresa($r), $id);
        $d = $r->validate(['alimento_id' => ['required', 'integer'], 'quantidade' => ['required', 'integer', 'min:0', 'max:1000']]);

        return $this->fazer(fn () => $this->com('Cesta atualizada.', fn () => $s->porItem($this->empresa($r), $id, (int) $d['alimento_id'], (int) $d['quantidade'])));
    }

    public function familia(Request $r, AlimentosDoados $s): RedirectResponse
    {
        $this->exigir($r, AlimentosDoados::PERMISSAO_FAMILIAS);
        $d = $r->validate(['pessoas' => ['nullable', 'integer', 'min:1', 'max:50']]);

        return $this->fazer(fn () => $this->com('Família cadastrada.', fn () => $s->cadastrarFamilia($this->empresa($r), $this->autor($r), $this->escrito($r, 'nome'), $this->escrito($r, 'telefone'), $this->numero($d['pessoas'] ?? null))));
    }

    public function daFamilia(Request $r, AlimentosDoados $s, int $id, string $acao): RedirectResponse
    {
        $this->exigir($r, AlimentosDoados::PERMISSAO_FAMILIAS);
        $biz = $this->empresa($r);
        $this->pertence('assoc_familias', $biz, $id);
        if ($acao === 'encerrar') {
            return $this->fazer(fn () => $this->com('Família fora da lista. O histórico continua.', fn () => $s->encerrarFamilia($biz, $id)));
        }
        $d = $r->validate(['cesta_id' => ['required', 'integer']]);

        return $this->fazer(fn () => 'Cesta entregue. Entrega nº '.$s->entregar($biz, $this->autor($r), $id, (int) $d['cesta_id'], $this->pessoa($r)->can(AlimentosDoados::PERMISSAO_AUTORIZAR), $this->escrito($r, 'motivo'), $this->escrito($r, 'quem_recebeu')).'.', true);
    }

    public function entrega(Request $r, AlimentosDoados $s, int $id, string $acao): RedirectResponse
    {
        $this->exigir($r, AlimentosDoados::PERMISSAO_FAMILIAS);
        $biz = $this->empresa($r);
        $this->pertence('assoc_cesta_entregas', $biz, $id);

        return $this->fazer(fn () => $acao === 'confirmar'
            ? $this->com('Recebimento confirmado.', fn () => $s->confirmar($biz, $id, $this->escrito($r, 'quem_recebeu')))
            : $this->com('Entrega cancelada. Os alimentos voltaram.', fn () => $s->cancelarEntrega($biz, $this->autor($r), $id)));
    }

    // ------------------------------------------------------------------

    /** @param  list<array<string, mixed>>  $lista */
    private function blocosDoEstoque(T $t, Request $r, AlimentosDoados $s, int $biz, array $lista, int $dias): void
    {
        $hoje = today()->toDateString();
        $logo = today()->addDays($dias)->toDateString();
        $doador = array_merge($this->edita($r) ? [T::campo('contact_id', 'Doador já cadastrado', 'busca', false, ['busca' => self::U.'/contatos.json'])] : [], [T::campo('doador', $this->edita($r) ? 'Ou o nome de quem doou' : 'Quem doou')]);
        $receber = $lista === [] ? null : T::fazer('receber', 'Receber doação', self::TELA.'/entradas', array_merge([$this->escolheAlimento($lista), T::campo('quantidade', 'Quantos', 'inteiro', true), T::campo('validade', 'Validade', 'data', false, ['ajuda' => 'Em branco só se a embalagem não tem data.'])], $doador));

        $t->tabela('lotes', 'Doações recebidas', ['alimento' => 'Alimento', 'doador' => 'Doador', 'recebida_em' => ['Chegou', 'data'], 'validade' => ['Validade', 'data'], 'chegaram' => ['Chegaram', 'numero'], 'saldo' => ['Restam', 'numero'], 'situacao' => ['Situação', 'selo']],
            $s->lotes($biz)->map(function ($e) use ($hoje, $logo) {
                $tem = (float) $e->saldo > 0.00005;

                return ['id' => $e->id, 'alimento' => $e->alimento, 'doador' => $e->doador, 'recebida_em' => $e->recebida_em, 'validade' => $e->validade, 'chegaram' => (float) $e->quantidade, 'saldo' => (float) $e->saldo,
                    'situacao' => ! $tem ? T::selo('Acabou') : ($e->validade !== null && $e->validade < $hoje ? T::selo('Vencido', 'danger') : ($e->validade !== null && $e->validade <= $logo ? T::selo('Vence logo', 'warning') : T::selo('Bom', 'success'))),
                    '_acoes' => array_merge(['prestacao'], $tem ? ['retirar'] : [], abs((float) $e->saldo - (float) $e->quantidade) < 0.00005 ? ['cancelar'] : [])];
            })->all(), 'Nenhuma doação de alimento.', ['novo' => $receber, 'acoes' => [
                T::fazer('prestacao', 'Prestar contas', self::TELA.'/entradas/{id}/prestacao', [T::campo('ano', 'Ano', 'inteiro', true, ['padrao' => (int) now()->year])]),
                T::fazer('retirar', 'Tirar do estoque', self::TELA.'/entradas/{id}/retirar', [T::campo('motivo', 'Por quê', 'opcao', true, ['padrao' => 'vencido'] + T::opcoes(AlimentosDoados::PERDAS)), T::campo('quantidade', 'Quantos', 'inteiro', false, ['ajuda' => 'Em branco tira tudo o que resta.'])]),
                T::fazer('cancelar', 'Cancelar', self::TELA.'/entradas/{id}/cancelar', [], ['perigo' => true, 'confirmar' => 'Use só se foi digitada errada. A doação sai do estoque.']),
            ]]);
        $t->tabela('alimentos', 'Alimentos', ['nome' => 'Alimento', 'recebido' => ['Chegaram', 'numero'], 'entregue' => ['Entregues', 'numero'], 'perdido' => ['Perdidos', 'numero'], 'estoque' => ['Em estoque', 'numero']],
            $lista, 'Nenhum alimento na lista.', ['novo' => T::fazer('alimento', 'Novo alimento', self::TELA, [T::campo('nome', 'Nome', 'texto', true, ['ajuda' => 'Com o tamanho. Exemplo: Arroz 1 kg.'])])]);
    }

    /** @param  list<array<string, mixed>>  $lista */
    private function blocosDasFamilias(T $t, Request $r, int $biz, array $lista): void
    {
        $mes = today()->format('Y-m');
        $autoriza = $this->pessoa($r)->can(AlimentosDoados::PERMISSAO_AUTORIZAR);
        $itens = DB::table('assoc_cesta_itens as i')->join('assoc_alimentos as a', 'a.id', '=', 'i.alimento_id')->where('i.business_id', $biz)->orderBy('a.nome')->get(['i.cesta_id', 'i.alimento_id', 'i.quantidade', 'a.nome'])->groupBy('cesta_id');
        $bom = array_column($lista, 'bom', 'id');
        $cestas = DB::table('assoc_cestas')->where('business_id', $biz)->orderBy('nome')->limit(100)->get(['id', 'nome']);
        $prontas = $cestas->filter(fn ($c) => isset($itens[$c->id]))->pluck('nome', 'id')->all();
        $ultimas = DB::table('assoc_cesta_entregas')->where('business_id', $biz)->whereNull('cancelada_em')->groupBy('familia_id')->selectRaw('familia_id, MAX(entregue_em) as dia')->pluck('dia', 'familia_id');
        $familias = DB::table('assoc_familias')->where('business_id', $biz)->whereNull('encerrada_em')->orderBy('id')->limit(1000)->get(['id', 'nome', 'telefone', 'pessoas'])
            ->map(function ($f) use ($ultimas, $mes, $prontas, $autoriza) {
                $ja = isset($ultimas[$f->id]) && str_starts_with((string) $ultimas[$f->id], $mes);

                return ['id' => $f->id, 'nome' => Crypt::decryptString($f->nome), 'telefone' => $f->telefone !== null ? Crypt::decryptString($f->telefone) : null, 'pessoas' => $f->pessoas, 'ultima' => $ultimas[$f->id] ?? null,
                    'mes' => $ja ? T::selo('Já recebeu', 'success') : T::selo('Falta receber', 'warning'),
                    '_acoes' => array_merge($prontas === [] ? [] : (! $ja ? ['entregar'] : ($autoriza ? ['segunda'] : [])), ['encerrar'])];
            })->sortBy('nome', SORT_NATURAL | SORT_FLAG_CASE)->values()->all();
        $entrega = [T::campo('cesta_id', 'Cesta', 'opcao', true, ['padrao' => (string) (array_key_first($prontas) ?? '')] + T::opcoes($prontas)), T::campo('quem_recebeu', 'Quem recebeu', 'texto', false, ['ajuda' => 'Se a cesta ainda vai ser levada, confirme depois.'])];

        $t->tabela('familias', 'Famílias atendidas', ['nome' => 'Quem responde', 'telefone' => 'Telefone', 'pessoas' => 'Pessoas', 'ultima' => ['Última cesta', 'data'], 'mes' => ['Neste mês', 'selo']], $familias, 'Nenhuma família.', [
            'ajuda' => 'Só quem tem a permissão de atender famílias vê esta lista.',
            'novo' => T::fazer('familia', 'Nova família', self::TELA.'/familias', [T::campo('nome', 'Quem responde pela família', 'texto', true), T::campo('telefone', 'Telefone'), T::campo('pessoas', 'Quantas pessoas', 'inteiro')]),
            'acoes' => [T::fazer('entregar', 'Entregar cesta', self::TELA.'/familias/{id}/entregar', $entrega),
                T::fazer('segunda', 'Autorizar outra', self::TELA.'/familias/{id}/entregar', array_merge($entrega, [T::campo('motivo', 'Motivo da segunda no mês', 'texto_longo', true)]), ['confirmar' => 'Esta família já recebeu cesta neste mês. A autorização fica no seu nome.']),
                T::fazer('encerrar', 'Tirar da lista', self::TELA.'/familias/{id}/encerrar', [], ['perigo' => true, 'confirmar' => 'A família sai da lista. As entregas continuam guardadas.'])],
        ]);
        $t->tabela('cestas', 'Cestas', ['nome' => 'Cesta', 'itens' => 'O que leva', 'da' => ['Dá para montar', 'numero']], $cestas->map(function ($c) use ($itens, $bom) {
            $i = $itens[$c->id] ?? collect();

            return ['id' => $c->id, 'nome' => $c->nome, 'itens' => $i->map(fn ($x) => $x->quantidade.' × '.$x->nome)->implode(', ') ?: 'Vazia', 'da' => $i->isEmpty() ? 0 : (int) $i->min(fn ($x) => floor(((float) ($bom[$x->alimento_id] ?? 0) + 0.00005) / (int) $x->quantidade)), '_acoes' => ['item']];
        })->all(), 'Nenhuma cesta.', ['novo' => T::fazer('cesta', 'Nova cesta', self::TELA.'/cestas', [T::campo('nome', 'Nome', 'texto', true)]),
            'acoes' => $lista === [] ? [] : [T::fazer('item', 'Mudar alimento', self::TELA.'/cestas/{id}/itens', [$this->escolheAlimento($lista), T::campo('quantidade', 'Quantos em cada cesta', 'inteiro', true, ['ajuda' => 'Zero tira o alimento da cesta.', 'padrao' => 1])])]]);

        $p = DB::table('assoc_cesta_entregas as x')->join('assoc_familias as f', 'f.id', '=', 'x.familia_id')->join('assoc_cestas as c', 'c.id', '=', 'x.cesta_id')->where('x.business_id', $biz)->orderByDesc('x.id')
            ->paginate(50, ['x.id', 'x.entregue_em', 'x.confirmada_em', 'x.quem_recebeu', 'x.cancelada_em', 'x.autorizada_por', 'f.nome as familia', 'c.nome as cesta'], 'pagina');
        $t->tabela('entregas', 'Entregas', ['familia' => 'Família', 'numero' => 'Nº', 'cesta' => 'Cesta', 'dia' => ['Dia', 'data'], 'quem' => 'Quem recebeu', 'situacao' => ['Situação', 'selo']], collect($p->items())->map(fn ($x) => [
            'id' => $x->id, 'familia' => Crypt::decryptString($x->familia), 'numero' => (string) $x->id, 'cesta' => $x->cesta.($x->autorizada_por !== null ? ' (segunda, autorizada)' : ''), 'dia' => $x->entregue_em, 'quem' => $x->quem_recebeu !== null ? Crypt::decryptString($x->quem_recebeu) : null,
            'situacao' => $x->cancelada_em !== null ? T::selo('Cancelada') : ($x->confirmada_em !== null ? T::selo('Recebida', 'success') : T::selo('Falta confirmar', 'warning')),
            '_acoes' => $x->cancelada_em !== null ? [] : array_merge($x->confirmada_em === null ? ['confirmar'] : [], ['cancelar']),
        ])->all(), 'Nenhuma entrega.', ['paginacao' => T::paginacao($p), 'acoes' => [
            T::fazer('confirmar', 'Confirmar', self::TELA.'/entregas/{id}/confirmar', [T::campo('quem_recebeu', 'Quem recebeu', 'texto', true)]),
            T::fazer('cancelar', 'Cancelar', self::TELA.'/entregas/{id}/cancelar', [], ['perigo' => true, 'confirmar' => 'Os alimentos voltam para o estoque.']),
        ]]);
    }

    /** @param  list<array<string, mixed>>  $lista  @return array<string, mixed> */
    private function escolheAlimento(array $lista): array
    {
        return T::campo('alimento_id', 'Alimento', 'opcao', true, ['padrao' => (string) $lista[0]['id']] + T::opcoes(array_column($lista, 'nome', 'id')));
    }

    private function autor(Request $r): int
    {
        return (int) $this->pessoa($r)->id;
    }

    private function exigir(Request $r, string $permissao): void
    {
        abort_unless($this->pessoa($r)->can($permissao) && $this->tudo($r), 403);
        $this->exigirLigada($r, 'alimentos');
    }
}
