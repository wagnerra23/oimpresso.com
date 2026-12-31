<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Rotinas;

use App\User;
use Illuminate\Support\Facades\DB;

/** Contas a pagar e a receber coladas de uma planilha: cada linha com o erro dela, e nada entra enquanto houver erro (US-FIN-100). */
final class ImportarPlanilha extends Rotina
{
    private const MAXIMO = 2000;

    public function chave(): string
    {
        return 'importar_planilha';
    }

    public function paraFazer(): array
    {
        return ['financeiro.lancamentos.create'];
    }

    public function campos(int $biz): array
    {
        return [
            ['nome' => 'linhas', 'rotulo' => 'Linhas da planilha', 'tipo' => 'area', 'obrigatorio' => true,
                'dica' => 'Copie da planilha ou escolha um arquivo CSV. Colunas, nesta ordem: tipo (pagar ou receber), pessoa, valor, vencimento, categoria, observação. As duas últimas são opcionais.'],
            ['nome' => 'com_erro', 'rotulo' => 'Se houver linha com erro', 'tipo' => 'escolha', 'padrao' => 'parar',
                'opcoes' => [['id' => 'parar', 'texto' => 'Não gravar nada até corrigir'], ['id' => 'pular', 'texto' => 'Gravar só as linhas certas']]],
        ];
    }

    public function previa(int $biz, array $d, User $quem): array
    {
        $linhas = $this->ler($biz, (string) ($d['linhas'] ?? ''));
        $certas = array_filter($linhas, fn (array $l) => $l['erros'] === []);
        $soma = fn (string $tipo) => array_sum(array_map(fn (array $l) => $l['tipo'] === $tipo ? $l['centavos'] : 0, $certas));
        $erradas = count($linhas) - count($certas);
        $repetidas = count(array_filter($certas, fn (array $l) => $l['repetida']));

        return $this->quadro(['Linha', 'Tipo', 'Pessoa', 'Valor', 'Vencimento', 'Situação'],
            array_map(fn (array $l) => [(string) $l['n'], $l['tipo'], $l['pessoa'], $l['centavos'] > 0 ? self::reais($l['centavos']) : $l['valor'], $l['vencimento'] ? self::dia($l['vencimento']) : $l['data'],
                $l['erros'] !== [] ? implode(' ', $l['erros']) : ($l['repetida'] ? 'Certa, mas já existe uma igual' : 'Certa')], $linhas),
            [['A receber', self::reais($soma('receber'))], ['A pagar', self::reais($soma('pagar'))], ['Linhas certas', (string) count($certas)], ['Linhas com erro', (string) $erradas]],
            array_values(array_filter([$erradas > 0 ? "{$erradas} linha(s) com erro." : null, $repetidas > 0 ? "{$repetidas} linha(s) iguais a uma conta que já existe." : null])));
    }

    public function fazer(int $biz, array $d, User $quem): string
    {
        $linhas = $this->ler($biz, (string) ($d['linhas'] ?? ''));
        $certas = array_filter($linhas, fn (array $l) => $l['erros'] === []);
        if ($certas === [] || (count($certas) < count($linhas) && ($d['com_erro'] ?? 'parar') !== 'pular')) {
            throw new \DomainException('Há linhas com erro. Corrija a planilha ou escolha gravar só as certas.');
        }
        foreach ($certas as $l) {
            $this->lancar($biz, $l['tipo'], $l['centavos'], $l['pessoa'], $l['vencimento'], $quem, ['categoria_id' => $l['categoria_id'], 'observacoes' => $l['obs'] ?: null,
                'metadata' => ['importada_da_planilha' => true]]);
        }

        return count($certas).' conta(s) importada(s).';
    }

    /** @return list<array{n: int, tipo: string, pessoa: string, valor: string, centavos: int, data: string, vencimento: ?string, categoria_id: ?int, obs: string, repetida: bool, erros: list<string>}> */
    private function ler(int $biz, string $texto): array
    {
        $brutas = array_values(array_filter(preg_split('/\r\n|\r|\n/', trim($texto)) ?: [], fn (string $l) => trim($l) !== ''));
        if ($brutas === []) {
            throw new \DomainException('Cole ao menos uma linha.');
        }
        if (count($brutas) > self::MAXIMO) {
            throw new \DomainException('São no máximo '.self::MAXIMO.' linhas por vez.');
        }
        $separador = str_contains($brutas[0], "\t") ? "\t" : (str_contains($brutas[0], ';') ? ';' : ',');
        $categorias = DB::table('fin_categorias')->where('business_id', $biz)->where('ativo', true)->whereNull('deleted_at')->pluck('id', 'nome')
            ->mapWithKeys(fn ($id, $nome) => [mb_strtolower(trim((string) $nome)) => (int) $id])->all();
        $existentes = DB::table('fin_titulos')->where('business_id', $biz)->where('status', '!=', 'cancelado')->whereNull('deleted_at')
            ->selectRaw("CONCAT(tipo, '|', LOWER(TRIM(COALESCE(cliente_descricao, ''))), '|', ROUND(valor_total * 100), '|', vencimento) AS chave")->pluck('chave')->flip()->all();
        $saida = [];
        foreach ($brutas as $i => $bruta) {
            $c = array_map(fn ($v) => trim((string) $v), str_getcsv($bruta, $separador, '"', '')) + array_fill(0, 6, '');
            if ($i === 0 && mb_strtolower($c[0]) === 'tipo') {
                continue; // cabeçalho
            }
            $erros = [];
            $tipo = match (mb_strtolower($c[0])) {
                'pagar', 'a pagar', 'p' => 'pagar', 'receber', 'a receber', 'r' => 'receber', default => null,
            };
            $tipo ?? $erros[] = 'O tipo é pagar ou receber.';
            $c[1] !== '' || $erros[] = 'Falta a pessoa.';
            $centavos = self::valorEscrito($c[2]);
            $centavos > 0 || $erros[] = 'Valor inválido.';
            $vencimento = self::dataEscrita($c[3]);
            $vencimento ?? $erros[] = 'Vencimento inválido.';
            $categoria = $c[4] === '' ? null : ($categorias[mb_strtolower($c[4])] ?? 0);
            $categoria !== 0 || $erros[] = 'Categoria não encontrada.';
            $chave = $tipo.'|'.mb_strtolower($c[1]).'|'.$centavos.'|'.$vencimento;
            $saida[] = ['n' => $i + 1, 'tipo' => $tipo ?? $c[0], 'pessoa' => mb_substr($c[1], 0, 255), 'valor' => $c[2], 'centavos' => $centavos, 'data' => $c[3], 'vencimento' => $vencimento,
                'categoria_id' => $categoria ?: null, 'obs' => mb_substr($c[5], 0, 2000), 'repetida' => isset($existentes[$chave]), 'erros' => $erros];
            $existentes[$chave] = true; // a repetida dentro da própria planilha também avisa
        }

        return $saida;
    }

    /** "1.234,56", "1234,56", "1234.56" e "R$ 10" em centavos; o que não é claro dá 0. */
    public static function valorEscrito(string $v): int
    {
        $v = trim(str_replace(['R$', ' ', "\u{00A0}"], '', $v));
        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,2})?$/', $v) || preg_match('/^\d+,\d{1,2}$/', $v)) {
            $v = str_replace(['.', ','], ['', '.'], $v);
        }

        return preg_match('/^\d{1,10}(\.\d{1,2})?$/', $v) ? self::centavos($v) : 0;
    }

    private static function dataEscrita(string $v): ?string
    {
        if (preg_match('#^(\d{1,2})/(\d{1,2})/(\d{4})$#', $v, $m)) {
            [$dia, $mes, $ano] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } elseif (preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $v, $m)) {
            [$ano, $mes, $dia] = [(int) $m[1], (int) $m[2], (int) $m[3]];
        } else {
            return null;
        }

        return checkdate($mes, $dia, $ano) && $ano >= 2000 && $ano <= 2100 ? sprintf('%04d-%02d-%02d', $ano, $mes, $dia) : null;
    }
}
