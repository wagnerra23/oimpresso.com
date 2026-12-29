<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use App\Services\Funcoes\FuncoesDaEmpresa;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Avisos de alimento e de empréstimo nas pendências do Início (US-ASSOC-061 e 062). Só para quem abre a tela
 * e só contagem: nome de quem recebe cesta ou de quem atrasou fica na tela de cada um.
 */
final class AvisosDaGestao
{
    public function __construct(private readonly FuncoesDaEmpresa $funcoes, private readonly AssociacoesAcesso $acesso, private readonly AlimentosDoados $alimentos, private readonly EmprestimosAoAssociado $emprestimos) {}

    /** @return list<array{chave: string, titulo: string, detalhe: string, tom: string, href: string}> */
    public function itens(Authenticatable $u, int $biz): array
    {
        if ($this->acesso->associacoesVisiveis($u) !== null) {
            return [];
        }
        $l = [];
        if ($this->funcoes->ligada($biz, 'associacoes', 'alimentos') && $u->can(AlimentosDoados::PERMISSAO)) {
            $dias = (int) $this->funcoes->ajuste($biz, 'associacoes', 'alimentos', 'dias_aviso');
            $a = $this->alimentos->avisos($biz, $dias);
            if ($a['vencido'] > 0) {
                $l[] = $this->item('alimento_vencido', $this->conta($a['vencido'], 'alimento vencido', 'alimentos vencidos').' no estoque', 'Tire do estoque: não entra em cesta.', 'danger', 'alimentos');
            }
            if ($a['vence_logo'] > 0) {
                $l[] = $this->item('alimento_vencendo', $this->conta($a['vence_logo'], 'alimento vence', 'alimentos vencem')." em até {$dias} dias", 'Monte as cestas com eles primeiro.', 'warning', 'alimentos');
            }
        }
        if ($this->funcoes->ligada($biz, 'associacoes', 'emprestimos') && $u->can(AssociacoesAcesso::PERMISSAO_EDITAR)) {
            $e = $this->emprestimos->avisos($biz);
            if ($e['atrasados'] > 0) {
                $l[] = $this->item('emprestimo_atrasado', $this->conta($e['atrasados'], 'empréstimo atrasado', 'empréstimos atrasados'), 'Veja o nome e o telefone e combine a devolução.', 'danger', 'emprestimos');
            }
            if ($e['vespera'] > 0) {
                $l[] = $this->item('emprestimo_vespera', $this->conta($e['vespera'], 'empréstimo vence', 'empréstimos vencem').' até amanhã', 'Lembre o associado da devolução.', 'warning', 'emprestimos');
            }
        }

        return $l;
    }

    /** @return array{chave: string, titulo: string, detalhe: string, tom: string, href: string} */
    private function item(string $chave, string $titulo, string $detalhe, string $tom, string $tela): array
    {
        return ['chave' => $chave, 'titulo' => $titulo, 'detalhe' => $detalhe, 'tom' => $tom, 'href' => '/associacoes/gestao/'.$tela];
    }

    private function conta(float|int $n, string $um, string $varios): string
    {
        return ((int) $n).' '.((int) $n === 1 ? $um : $varios);
    }
}
