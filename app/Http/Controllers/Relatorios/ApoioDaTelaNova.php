<?php

declare(strict_types=1);

namespace App\Http\Controllers\Relatorios;

use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Peças das telas novas de Relatórios (onda F-backend, 2026-12-14) usadas pelo ReportController:
 * ordem por coluna com whitelist, exportação CSV com os mesmos filtros e participação no total.
 *
 * Nenhuma conta de valor mora aqui: o CSV escreve o número que a consulta já devolveu, formatado
 * como a tela formata (`formatDecimalPtBR`: milhar com ponto, decimal com vírgula), e a
 * participação divide a linha pelo total que a própria tela soma.
 */
trait ApoioDaTelaNova
{
    /**
     * Coluna e direção pedidas na query string (`ordem`, `direcao`), aceitas só se a coluna estiver na
     * whitelist. Fora dela vale o padrão, que é a ordem que a tela já tinha.
     *
     * @param  list<string>  $permitidas
     * @return array{0: string, 1: 'asc'|'desc'}
     */
    protected function ordemPedida(Request $request, array $permitidas, string $padrao, string $direcaoPadrao): array
    {
        $ordem = (string) $request->query('ordem', '');
        if (! in_array($ordem, $permitidas, true)) {
            return [$padrao, $direcaoPadrao === 'asc' ? 'asc' : 'desc'];
        }
        $direcao = (string) $request->query('direcao', '');

        return [$ordem, in_array($direcao, ['asc', 'desc'], true) ? $direcao : $direcaoPadrao];
    }

    /** A tela pediu o arquivo CSV (mesma URL e mesmos filtros, `formato=csv`). */
    protected function pediuCsv(Request $request): bool
    {
        return $request->query('formato') === 'csv';
    }

    /**
     * Arquivo CSV para o Excel: separador `;`, UTF-8 com BOM. Célula de texto que começa com `=`, `+`,
     * `-` ou `@` ganha um apóstrofo na frente, para o Excel não ler nome de cliente como fórmula.
     *
     * @param  list<string>  $cabecalho
     * @param  iterable<list<string|int|float|null>>  $linhas
     */
    protected function csvDoRelatorio(string $arquivo, array $cabecalho, iterable $linhas): StreamedResponse
    {
        return response()->streamDownload(function () use ($cabecalho, $linhas) {
            $saida = fopen('php://output', 'w');
            fwrite($saida, "\xEF\xBB\xBF");
            fputcsv($saida, $cabecalho, ';');
            foreach ($linhas as $linha) {
                fputcsv($saida, array_map(fn ($c) => $this->celulaCsv($c), $linha), ';');
            }
            fclose($saida);
        }, $arquivo.'-'.now()->format('Y-m-d-His').'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    private function celulaCsv(string|int|float|null $valor): string
    {
        $texto = (string) ($valor ?? '');

        return preg_match('/^[=+\-@]/', $texto) ? "'".$texto : $texto;
    }

    /** Dinheiro como a tela mostra: símbolo, espaço e número com ponto no milhar e vírgula no decimal (casas da moeda do negócio). */
    protected function dinheiroComoNaTela(float $valor, Request $request): string
    {
        $simbolo = (string) $request->session()->get('business.currency_symbol', 'R$');
        $casas = (int) $request->session()->get('business.currency_precision', 2);

        return $simbolo.' '.number_format($valor, $casas, ',', '.');
    }

    /** "2026-10-07 14:32:00" → "07/10/2026 14:32", a mesma troca de texto que a tela faz. */
    protected function dataHoraComoNaTela(string $valor): string
    {
        return (string) preg_replace('/^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2}).*$/', '$3/$2/$1 $4:$5', $valor);
    }

    /**
     * Participação da linha no total, em percentual com uma casa (o que a tela mostra). Total zero ou
     * negativo não tem participação que faça sentido: null, e a tela mostra "—".
     */
    protected function participacao(float $valorDaLinha, float $total): ?float
    {
        return $total > 0 ? round($valorDaLinha / $total * 100, 1) : null;
    }

    /**
     * React padrão ([W] 2026-12-25, "Começar agora"): o endereço abre a tela nova, também na visita Inertia, que manda
     * X-Requested-With. A clássica só com `?classico=1`; o JSON do DataTable dela (XHR sem X-Inertia) não muda.
     */
    protected function abreATelaNova(Request $request): bool
    {
        return $request->query('tela') === 'nova'
            || (! $request->has('classico') && (! $request->ajax() || $request->hasHeader('X-Inertia')));
    }

    /**
     * Filtro em lista no endereço (`start_date[]=…`, link quebrado ou mexido à mão) dava erro 500: nenhum filtro das telas
     * aceita lista, então ele é ignorado, como já acontece com a data inválida. O JSON do DataTable da clássica usa listas
     * de verdade (`columns[]`, `order[]`) e fica de fora.
     */
    protected function tiraFiltroEmLista(Request $request): void
    {
        if ($request->ajax() && ! $request->hasHeader('X-Inertia')) {
            return;
        }
        foreach ($request->query->all() as $nome => $valor) {
            if (is_array($valor)) {
                $request->query->remove($nome);
            }
        }
    }

    /**
     * Busca `q` da tela, no servidor (vale em todas as páginas): o texto em qualquer uma das colunas dadas.
     *
     * @template T of \Illuminate\Database\Eloquent\Builder
     *
     * @param  T  $consulta
     * @param  list<string>  $colunas
     * @return T
     */
    protected function comBusca($consulta, Request $request, array $colunas)
    {
        $busca = $this->buscaPedida($request);
        if ($busca !== '') {
            $termo = '%'.addcslashes($busca, '%_\\').'%';
            $consulta->where(function ($q) use ($colunas, $termo) {
                foreach ($colunas as $coluna) {
                    $q->orWhere($coluna, 'like', $termo);
                }
            });
        }

        return $consulta;
    }

    protected function buscaPedida(Request $request): string
    {
        $busca = $request->query('q', '');

        return is_string($busca) ? trim($busca) : '';
    }

    /** Quantidade como a tela mostra: duas casas, vírgula no decimal, e a unidade. */
    protected function quantidadeComoNaTela(float $valor, string $unidade = ''): string
    {
        return trim(number_format($valor, 2, ',', '.').' '.$unidade);
    }

    /** Número do cheque, do cartão, da conta ou da transação do pagamento, como a coluna "Forma" da clássica. */
    protected function detalheDaForma(object $pagamento): string
    {
        [$rotulo, $numero] = match ((string) $pagamento->method) {
            'cheque' => ['cheque nº', $pagamento->cheque_number],
            'card' => ['cartão nº', $pagamento->card_transaction_number],
            'bank_transfer' => ['conta nº', $pagamento->bank_account_number],
            'custom_pay_1', 'custom_pay_2', 'custom_pay_3' => ['transação nº', $pagamento->transaction_no],
            default => ['', ''],
        };

        return (string) $numero === '' ? '' : '('.$rotulo.' '.$numero.')';
    }

    /** Endereço do documento anexado ao pagamento, o mesmo do botão da clássica. */
    protected function documentoDoPagamento(object $pagamento): ?string
    {
        return empty($pagamento->document) ? null : asset('uploads/documents/'.rawurlencode((string) $pagamento->document));
    }

    /** O filtro "só os fabricados" existe onde o módulo de Fabricação está no sistema e no pacote da empresa, como no estoque. */
    protected function mostraFabricacao(int $business_id): bool
    {
        return $this->moduleUtil->isModuleInstalled('Manufacturing')
            && (auth()->user()->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($business_id, 'manufacturing_module'));
    }

    /**
     * @param  array<string, mixed>  $filtros
     * @return array<string, mixed>
     */
    protected function semProducaoSemModulo(array $filtros, int $business_id): array
    {
        return $this->mostraFabricacao($business_id) ? $filtros : array_diff_key($filtros, ['only_mfg_products' => 1]);
    }

    /** @return \Illuminate\Support\Collection<int, array{id: int, nome: string}> */
    protected function subcategoriasDe(int $business_id, mixed $categoria): \Illuminate\Support\Collection
    {
        return empty($categoria) ? collect() : \App\Category::where('business_id', $business_id)->where('parent_id', $categoria)
            ->orderBy('name')->get(['id', 'name'])->map(fn (\App\Category $c) => ['id' => (int) $c->id, 'nome' => (string) $c->name])->values();
    }
}
