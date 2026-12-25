<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Modules\Financeiro\Services\DreService;

/** Os lançamentos que formam uma linha do resultado, e a soma deles contra o número da tela (US-FIN-105). */
final class AbrirLinhaDoResultado extends ConsultaDoResultado
{
    public function chave(): string
    {
        return 'abrir_linha_do_resultado';
    }

    public function campos(int $biz): array
    {
        return [['nome' => 'mes', 'rotulo' => 'Mês', 'tipo' => 'mes', 'obrigatorio' => true, 'padrao' => now()->format('Y-m')],
            ['nome' => 'linha', 'rotulo' => 'Linha do resultado', 'tipo' => 'escolha', 'obrigatorio' => true, 'opcoes' => self::secoes()],
            ['nome' => 'plano', 'rotulo' => 'Só uma conta (opcional)', 'tipo' => 'escolha', 'opcoes' => $this->opcoesDePlanos($biz, ['receita', 'despesa', 'custo'])]];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        [$mes] = self::mesInteiro($d);
        $secao = collect(self::secoes())->firstWhere('id', (string) ($d['linha'] ?? '')) ?? throw new \DomainException('Escolha a linha do resultado.');
        $plano = $this->planoDaEmpresa($biz, $d['plano'] ?? null);
        $itens = app(DreService::class)->lancamentosDaLinha($biz, $mes, $secao['id'], $plano);
        $soma = array_sum(array_column($itens, 'centavos'));
        $resumo = [['Lançamentos', (string) count($itens)], ['Soma', self::reais($soma)]];
        $avisos = [];
        if ($plano === null) {
            $naTela = self::linhas($biz, $mes)[$secao['texto']]['centavos'] ?? 0;
            $resumo[] = ['Número na tela do resultado', self::reais($naTela)];
            $avisos = $naTela === $soma ? [] : ['A soma não fecha com a tela: diferença de '.self::reais($naTela - $soma).'.'];
        }

        return $this->quadro(['Data', 'Número', 'Pessoa', 'Conta', 'Valor'],
            array_map(fn (array $i) => [$i['data'] === null ? '' : self::dia($i['data']), $i['numero'], $i['pessoa'], $i['conta'], self::reais($i['centavos'])], $itens), $resumo, $avisos);
    }
}
