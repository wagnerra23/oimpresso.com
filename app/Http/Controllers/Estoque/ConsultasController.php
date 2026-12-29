<?php

declare(strict_types=1);

namespace App\Http\Controllers\Estoque;

use App\BusinessLocation;
use App\Http\Controllers\Controller;
use App\Services\Estoque\ConsultasDeEstoque;
use App\Services\Estoque\RastreioDoLote;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use App\Support\FiliaisDoUsuario;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * Consultas de estoque (US-ESTOQUE-011), só na empresa que ligou `consultas_de_estoque`. Permissão do relatório de
 * estoque (`stock_report.view`); valor e custo só para quem tem `view_purchase_price`. Nada aqui grava.
 */
class ConsultasController extends Controller
{
    /** A tela mostra as primeiras; a planilha leva todas. */
    private const NA_TELA = 200;

    private const VISOES = ['situacao', 'data', 'lote', 'estranhos', 'fornecedores'];

    public function __construct(
        private readonly ConsultasDeEstoque $consultas,
        private readonly RastreioDoLote $rastreio,
        private readonly RegrasDeSuprimentos $regras,
    ) {}

    public function index(Request $request): Response|\Inertia\Response
    {
        abort_unless(auth()->user()->can('stock_report.view'), 403);
        $empresa = (int) $request->session()->get('user.business_id');
        abort_unless($this->regras->ligada($empresa, 'consultas_de_estoque'), 404);
        $f = $request->validate([
            'ver' => 'nullable|in:'.implode(',', self::VISOES), 'local' => 'nullable|integer', 'busca' => 'nullable|string|max:100', 'lote' => 'nullable|string|max:191',
            'dia' => 'nullable|date_format:Y-m-d', 'situacao' => 'nullable|in:ruptura,vai_faltar,parado,excesso,normal', 'planilha' => 'nullable|boolean',
        ]);
        $f += ['ver' => 'situacao', 'dia' => now()->toDateString(), 'busca' => '', 'lote' => ''];
        $f = ['ver' => $f['ver'] ?? 'situacao', 'dia' => $f['dia'] ?? now()->toDateString(), 'busca' => (string) $f['busca'], 'lote' => (string) $f['lote'],
            'local' => isset($f['local']) ? (int) $f['local'] : null, 'situacao' => $f['situacao'] ?? null];
        $filiais = FiliaisDoUsuario::lista($empresa);
        if ($f['local'] !== null) {
            abort_if($filiais !== null && ! in_array($f['local'], $filiais, true), 404);
            $filiais = [$f['local']];
        }
        $verCusto = (bool) auth()->user()->can('view_purchase_price');

        if ($request->boolean('planilha') && $f['ver'] === 'data') {
            return $this->planilha($this->consultas->naData($empresa, $filiais, $f['dia'], $f['busca']), $f['dia'], $verCusto);
        }

        return Inertia::render('Estoque/Consultas/Index', [
            'filtros' => $f,
            'filiais' => collect(BusinessLocation::forDropdown($empresa))->map(fn ($nome, $id) => ['id' => (int) $id, 'nome' => (string) $nome])->values(),
            'ver_custo' => $verCusto,
            'dados' => match ($f['ver']) {
                'data' => $this->naTela($this->consultas->naData($empresa, $filiais, $f['dia'], $f['busca']), $verCusto),
                'lote' => trim($f['lote']) === '' ? null : ($this->rastreio->rastrear($empresa, $filiais, trim($f['lote'])) ?? ['nada' => true]),
                'estranhos' => $this->estranhos($empresa, $filiais, $verCusto),
                'fornecedores' => ['linhas' => $this->consultas->fornecedores($empresa, $filiais)],
                default => $this->situacao($empresa, $filiais, $f, $verCusto),
            },
        ]);
    }

    /** @param  list<int>|null  $filiais */
    private function situacao(int $empresa, ?array $filiais, array $f, bool $verCusto): array
    {
        $todas = $this->consultas->situacao($empresa, $filiais, $f['busca']);
        $resumo = $this->consultas->resumo($todas);
        if (! $verCusto) {
            $resumo['valor'] = null;
            $resumo['situacoes'] = array_map(fn ($s) => ['valor' => null] + $s, $resumo['situacoes']);
        }
        $ordem = ['ruptura' => 0, 'vai_faltar' => 1, 'parado' => 2, 'excesso' => 3, 'normal' => 4];
        $linhas = $todas->when($f['situacao'] !== null, fn ($c) => $c->where('situacao', $f['situacao']))
            ->sortBy([fn ($a, $b) => $ordem[$a->situacao] <=> $ordem[$b->situacao], fn ($a, $b) => (float) $b->valor <=> (float) $a->valor]);

        return $this->naTela($linhas, $verCusto) + ['resumo' => $resumo, 'pedidos_atrasados' => $this->consultas->pedidosAtrasados($empresa, $filiais)];
    }

    /** @param  list<int>|null  $filiais */
    private function estranhos(int $empresa, ?array $filiais, bool $verCusto): array
    {
        $linhas = $this->consultas->estranhos($empresa, $filiais);

        return $this->naTela($verCusto ? $linhas : $linhas->where('motivo', '<>', 'custo'), $verCusto);
    }

    /** @param  Collection<int, \stdClass>  $linhas */
    private function naTela(Collection $linhas, bool $verCusto): array
    {
        return [
            'total' => $linhas->count(), 'valor' => $verCusto ? round((float) $linhas->sum('valor'), 2) : null,
            'linhas' => $linhas->take(self::NA_TELA)->map(function (\stdClass $l) use ($verCusto): array {
                $l = (array) $l;
                foreach (['saldo', 'esperado', 'prometido', 'a_chegar', 'bloqueado', 'previsto', 'saiu', 'custo', 'valor'] as $numero) {
                    if (array_key_exists($numero, $l)) {
                        $l[$numero] = ! $verCusto && in_array($numero, ['custo', 'valor'], true) ? null : (float) $l[$numero];
                    }
                }

                return $l;
            })->values(),
        ];
    }

    /** Posição de estoque do dia para o contador: código, descrição, NCM, unidade, filial, quantidade e valor. */
    private function planilha(Collection $linhas, string $dia, bool $verCusto): Response
    {
        $numero = fn ($v, int $casas) => number_format((float) $v, $casas, ',', '');
        // Texto que começa com sinal de fórmula seria executado pela planilha.
        $texto = fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) === 1 ? "'".$v : (string) $v;

        return response()->streamDownload(function () use ($linhas, $verCusto, $numero, $texto): void {
            $saida = fopen('php://output', 'w');
            fwrite($saida, "\xEF\xBB\xBF");
            fputcsv($saida, array_merge(['Código', 'Descrição', 'NCM', 'Unidade', 'Filial', 'Quantidade'], $verCusto ? ['Valor unitário', 'Valor total'] : []), ';', '"', '');
            foreach ($linhas as $l) {
                fputcsv($saida, array_merge([$texto($l->sku), $texto($l->produto), $texto($l->ncm), $texto($l->unidade), $texto($l->local), $numero($l->saldo, 4)],
                    $verCusto ? [$numero($l->custo, 4), $numero($l->valor, 2)] : []), ';', '"', '');
            }
            fclose($saida);
        }, "estoque-{$dia}.csv", ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
