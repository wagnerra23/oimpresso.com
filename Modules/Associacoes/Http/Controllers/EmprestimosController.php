<?php

declare(strict_types=1);

namespace Modules\Associacoes\Http\Controllers;

use App\Contracts\Patrimonio\EmprestimoDeBens;
use App\Support\Telas\TelaDeGestao as T;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Response;
use Modules\Associacoes\Services\EmprestimosAoAssociado;

/**
 * Cadeira de rodas e outros bens emprestados a associado (US-ASSOC-062), em Gestão › Empréstimos. Os bens são os
 * do Patrimônio, sem segundo cadastro. O aviso de véspera e de atraso é na tela e no Início: nada é enviado.
 */
final class EmprestimosController extends GestaoAssociativaController
{
    private const TELA = self::U.'/emprestimos';

    public function emprestimos(Request $r, EmprestimosAoAssociado $s, EmprestimoDeBens $b): Response
    {
        $this->exigir($r, $b);
        $biz = $this->empresa($r);
        $bens = $b->bens($biz);
        $abertos = $s->abertos($biz);
        $soma = fn (string $c) => (float) array_sum(array_column($bens, $c));
        $atrasados = array_filter($abertos, fn ($x) => $x['dias'] < 0);
        $aviso = fn (int $d) => $d < 0 ? T::selo('Atrasado há '.abs($d).(abs($d) === 1 ? ' dia' : ' dias'), 'danger') : ($d === 0 ? T::selo('Vence hoje', 'warning') : ($d === 1 ? T::selo('Vence amanhã', 'warning') : T::selo('No prazo', 'success')));
        $quantos = fn (string $rotulo) => T::campo('quantidade', $rotulo, 'inteiro', true, ['padrao' => 1]);

        return $this->tela($r, 'Empréstimos', $this->abas($r), self::TELA, 'O aviso aparece aqui e no Início, na véspera e no atraso. O sistema não manda mensagem.')
            ->numeros([
                ['rotulo' => 'Livres', 'valor' => $soma('livres'), 'formato' => 'numero'],
                ['rotulo' => 'Emprestados', 'valor' => $soma('emprestados'), 'formato' => 'numero'],
                ['rotulo' => 'No conserto', 'valor' => $soma('conserto'), 'formato' => 'numero'],
                ['rotulo' => 'Atrasados', 'valor' => count($atrasados), 'formato' => 'numero', 'tom' => $atrasados === [] ? 'neutral' : 'danger'],
            ])
            ->tabela('abertos', 'Com associados', ['nome' => 'Associado', 'telefone' => 'Telefone', 'bem' => 'Bem', 'quantidade' => ['Quantos', 'numero'], 'saiu_em' => ['Saiu', 'data'], 'prazo' => ['Prazo', 'data'], 'aviso' => ['Aviso', 'selo']],
                array_map(fn ($x) => ['aviso' => $aviso($x['dias']), '_acoes' => ['devolver']] + $x, $abertos), 'Nada emprestado.', ['acoes' => [
                    T::fazer('devolver', 'Devolveu', self::TELA.'/{id}/devolver', [T::campo('quantidade', 'Quantos voltaram', 'inteiro', true), T::campo('conserto', 'Desses, quantos vão para conserto', 'inteiro', false, ['padrao' => 0])]),
                ]])
            ->tabela('bens', 'Bens para emprestar', ['nome' => 'Bem', 'codigo' => 'Código', 'total' => ['Total', 'numero'], 'emprestados' => ['Emprestados', 'numero'], 'conserto' => ['No conserto', 'numero'], 'livres' => ['Livres', 'numero']],
                array_map(fn ($x) => $x + ['_acoes' => $x['livres'] > 0 ? ['emprestar', 'conserto_'] : []], $bens), 'Nenhum bem.', ['ajuda' => 'É a mesma lista do Patrimônio.',
                    'novo' => T::fazer('bem', 'Novo bem', self::TELA.'/bens', [T::campo('nome', 'Nome', 'texto', true, ['ajuda' => 'Exemplo: Cadeira de rodas.']), $quantos('Quantos')]),
                    'acoes' => [T::fazer('emprestar', 'Emprestar', self::TELA.'/bens/{id}/emprestar', [T::campo('contact_id', 'Associado', 'busca', true, ['busca' => self::U.'/contatos.json']), $quantos('Quantos'),
                        T::campo('prazo', 'Devolver até', 'data', true, ['padrao' => today()->addDays((int) $this->ajuste($r, 'emprestimos', 'dias'))->toDateString()])]),
                        T::fazer('conserto_', 'Mandar para conserto', self::TELA.'/bens/{id}/conserto', [$quantos('Quantos')])]])
            ->tabela('consertos', 'No conserto', ['bem' => 'Bem', 'quantidade' => ['Quantos', 'numero'], 'desde' => ['Desde', 'data']], array_map(fn ($x) => $x + ['_acoes' => ['pronto']], $b->emConserto($biz)), 'Nada no conserto.', ['acoes' => [
                T::fazer('pronto', 'Ficou pronto', self::TELA.'/consertos/{id}/pronto', [], ['confirmar' => 'Volta a ficar livre para emprestar.']),
            ]])
            ->resposta();
    }

    public function bem(Request $r, EmprestimoDeBens $b): RedirectResponse
    {
        $this->exigir($r, $b);
        $d = $this->quantidade($r);

        return $this->fazer(fn () => $this->com('Bem cadastrado.', fn () => $b->cadastrar($this->empresa($r), $this->autor($r), $this->escrito($r, 'nome'), $d)), true);
    }

    public function doBem(Request $r, EmprestimosAoAssociado $s, EmprestimoDeBens $b, int $id, string $acao): RedirectResponse
    {
        $this->exigir($r, $b);
        $q = $this->quantidade($r);
        if ($acao === 'conserto') {
            return $this->fazer(fn () => $this->com('Separado para conserto.', fn () => $b->mandarParaConserto($this->empresa($r), $this->autor($r), $id, $q)), true);
        }
        $d = $r->validate(['contact_id' => ['required', 'integer'], 'prazo' => ['required', 'date_format:Y-m-d']]);

        return $this->fazer(fn () => $this->com('Emprestado.', fn () => $s->emprestar($this->empresa($r), $this->autor($r), $id, (int) $d['contact_id'], $q, $d['prazo'])), true);
    }

    public function devolver(Request $r, EmprestimoDeBens $b, int $id): RedirectResponse
    {
        $this->exigir($r, $b);
        $q = $this->quantidade($r);
        $c = (int) ($r->validate(['conserto' => ['nullable', 'integer', 'min:0', 'max:1000000']])['conserto'] ?? 0);

        return $this->fazer(fn () => $this->com($c > 0 ? 'Devolvido. O que precisa de conserto ficou separado.' : 'Devolvido.', fn () => $b->devolver($this->empresa($r), $this->autor($r), $id, $q, $c)), true);
    }

    public function consertoPronto(Request $r, EmprestimoDeBens $b, int $id): RedirectResponse
    {
        $this->exigir($r, $b);

        return $this->fazer(fn () => $this->com('Livre de novo.', fn () => $b->consertoPronto($this->empresa($r), $id)));
    }

    private function quantidade(Request $r): int
    {
        return (int) $r->validate(['quantidade' => ['required', 'integer', 'min:1', 'max:1000000']])['quantidade'];
    }

    private function autor(Request $r): int
    {
        return (int) $this->pessoa($r)->id;
    }

    private function exigir(Request $r, EmprestimoDeBens $b): void
    {
        abort_unless($this->edita($r) && $this->tudo($r), 403);
        $this->exigirLigada($r, 'emprestimos');
        abort_unless($b->disponivel(), 404);
    }
}
