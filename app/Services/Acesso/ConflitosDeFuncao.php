<?php

declare(strict_types=1);

namespace App\Services\Acesso;

use App\User;
use Illuminate\Support\Facades\DB;

/**
 * Permissões que, juntas na mesma pessoa, deixam uma só fazer e encobrir. Avisa; com a regra `separar_tarefas`
 * da empresa, a função que passaria a juntar é recusada. O que já estava junto continua podendo ser salvo.
 */
final class ConflitosDeFuncao
{
    /** @var array<int, array{0: string, 1: array<int, string>, 2: array<int, string>}> o risco e os dois lados */
    public const PARES = [
        ['Cadastra fornecedor e paga conta', ['supplier.create', 'supplier.update'], ['purchase.payments', 'financeiro.contas_pagar.pagar']],
        ['Lança compra e paga conta', ['purchase.create'], ['financeiro.contas_pagar.pagar']],
        ['Vende e apaga venda', ['sell.create', 'direct_sell.access'], ['sell.delete', 'direct_sell.delete']],
        ['Recebe no caixa e apaga recebimento', ['sell.payments', 'view_cash_register'], ['delete_sell_payment']],
        ['Vende e aprova a própria margem baixa', ['sell.create', 'direct_sell.access'], ['sell.aprovar_margem_baixa']],
        ['Vende e aprova a própria devolução', ['sell.create', 'direct_sell.access'], ['sell_return.aprovar']],
        ['Lança pagamento e concilia o banco', ['financeiro.contas_pagar.pagar', 'financeiro.lancamentos.create'], ['financeiro.conciliacao.manage']],
        ['Cadastra usuário e monta função', ['user.create', 'user.update'], ['roles.create', 'roles.update']],
        ['Lança compra e apaga compra', ['purchase.create'], ['purchase.delete']],
        ['Conta o estoque e aprova a própria contagem', ['estoque.contar'], ['estoque.aprovar_contagem']],
        ['Fecha o mês do estoque e reabre o que fechou', ['estoque.fechar_mes'], ['estoque.reabrir_mes']],
    ];

    /**
     * @param  array<int, string>  $permissoes
     * @return array<int, string> os riscos
     */
    public function em(array $permissoes): array
    {
        $riscos = [];
        foreach (self::PARES as [$risco, $a, $b]) {
            if (array_intersect($a, $permissoes) !== [] && array_intersect($b, $permissoes) !== []) {
                $riscos[] = $risco;
            }
        }

        return $riscos;
    }

    /**
     * Mensagem quando a regra está ligada e a mudança criaria um conflito novo; null quando pode.
     *
     * @param  array<int, string>  $permissoes  como a função ficaria
     * @param  array<int, string>  $antes
     */
    public function recusa(int $businessId, array $permissoes, array $antes = []): ?string
    {
        if (! app(RegrasDaEmpresa::class)->vale('separar_tarefas', $businessId)) {
            return null;
        }
        $novos = array_diff($this->em($permissoes), $this->em($antes));

        return $novos === [] ? null : 'A empresa não aceita na mesma função: '.mb_strtolower(implode('; ', $novos)).'. Separe em duas funções.';
    }

    /** O mesmo para o substituto: o que ele já pode, somado ao que o titular pode. */
    public function recusaDoSubstituto(int $businessId, User $substituto, User $titular): ?string
    {
        if (! app(RegrasDaEmpresa::class)->vale('separar_tarefas', $businessId)) {
            return null;
        }
        $dele = $substituto->getAllPermissions()->pluck('name')->all();
        $doTitular = $titular->getAllPermissions()->pluck('name')->all();
        $novos = array_column($this->novosEntre($dele, $doTitular), 0); // o que um dos dois já junta sozinho não é novo

        return $novos === [] ? null : 'A empresa separa estas tarefas, e as duas pessoas juntas fariam: '.mb_strtolower(implode('; ', $novos)).'. Escolha outra pessoa.';
    }

    /**
     * Do que o titular pode, o que juntaria no substituto um par que nenhum dos dois junta sozinho.
     *
     * @param  array<int, string>  $dele
     * @param  array<int, string>  $doTitular
     * @return array<int, string>
     */
    public function aRetirar(array $dele, array $doTitular): array
    {
        $fora = [];
        foreach ($this->novosEntre($dele, $doTitular) as [, $a, $b]) {
            // Sai o lado que vem do titular; o que a pessoa já podia por conta própria continua.
            $fora = [...$fora, ...(array_intersect($a, $dele) === [] ? $a : []), ...(array_intersect($b, $dele) === [] ? $b : [])];
        }

        return array_values(array_unique($fora));
    }

    /** @return array<int, string> os riscos que a substituição de hoje juntaria e a regra está segurando */
    public function entre(?User $substituto, Substituicao $substituicao): array
    {
        $titular = $substituto === null || $substituicao->naoEmpresta($substituto) === [] ? null : $substituicao->de($substituto);

        return $titular === null ? [] : array_column($this->novosEntre($substituto->getAllPermissions()->pluck('name')->all(), $titular->getAllPermissions()->pluck('name')->all()), 0);
    }

    /**
     * @param  array<int, string>  $dele
     * @param  array<int, string>  $doTitular
     * @return array<int, array{0: string, 1: array<int, string>, 2: array<int, string>}>
     */
    private function novosEntre(array $dele, array $doTitular): array
    {
        $novos = array_diff($this->em([...$dele, ...$doTitular]), $this->em($dele), $this->em($doTitular));

        return array_values(array_filter(self::PARES, fn (array $p) => in_array($p[0], $novos, true)));
    }

    /** Aviso para juntar à mensagem de quem acabou de salvar a função; vazio quando não há conflito. */
    public function aviso(\Spatie\Permission\Contracts\Role $funcao): string
    {
        $riscos = $this->em($this->permissoesDe((int) $funcao->id));

        return $riscos === [] ? '' : ' Atenção: esta função junta tarefas que o ideal é separar ('.mb_strtolower(implode('; ', $riscos)).').';
    }

    /** @return array<int, string> o que está gravado agora, não a cópia em memória */
    private function permissoesDe(int $funcao): array
    {
        return DB::table('role_has_permissions as rp')->join('permissions as p', 'p.id', '=', 'rp.permission_id')->where('rp.role_id', $funcao)->pluck('p.name')->all();
    }

    /**
     * Pessoas que acumulam os dois lados, por qualquer função, permissão direta ou substituição de hoje. Administrador fica de fora: pode tudo.
     *
     * @return array<int, array{id: int, pessoa: string, funcoes: string, riscos: array<int, string>}>
     */
    public function daEmpresa(int $businessId): array
    {
        return User::query()->where('business_id', $businessId)->where('user_type', 'user')->where('status', 'active')->where('allow_login', 1)
            ->with(['roles.permissions', 'permissions'])->orderBy('first_name')->get()
            ->reject(fn (User $u) => $u->hasRole('Admin#'.$businessId))
            ->map(function (User $u) {
                $titular = app(Substituicao::class)->de($u);
                $dele = $u->getAllPermissions()->pluck('name')->all();
                $emprestadas = $titular === null ? [] : array_diff($titular->getAllPermissions()->pluck('name')->all(), app(Substituicao::class)->naoEmpresta($u));

                return ['id' => (int) $u->id, 'pessoa' => trim($u->first_name.' '.$u->last_name) ?: (string) $u->username,
                    'funcoes' => $u->getRoleNames()->map(fn ($n) => (string) preg_replace('/#\d+$/', '', (string) $n))->implode(', ')
                        .($titular === null ? '' : ' · no lugar de '.(trim($titular->first_name.' '.$titular->last_name) ?: (string) $titular->username)),
                    'riscos' => $this->em([...$dele, ...$emprestadas])];
            })
            ->filter(fn (array $l) => $l['riscos'] !== [])->values()->all();
    }
}
