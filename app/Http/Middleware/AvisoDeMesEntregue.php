<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Contracts\Fiscal\MesesEntregues;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * US-ESTOQUE-096: o estoque inicial que muda o saldo de um mês já entregue no SPED só grava depois do "Lançar assim mesmo".
 * Quem quer impedir usa o período fechado, que continua valendo mesmo com o "sim".
 *
 * Não adivinha pelo formulário: deixa a gravação correr dentro de uma transação, compara o estoque inicial de antes e de
 * depois no fim de cada mês entregue e desfaz se mudou. Serve igual para tela, cadastro rápido e planilha, e salvar sem
 * mudar nada não avisa. Empresa sem arquivo guardado não passa por nada disso.
 */
final class AvisoDeMesEntregue
{
    public const REGRA = 'aviso_de_mes_entregue';

    public const SIM = 'confirmar_mes_entregue';

    public function __construct(private readonly RegrasDeSuprimentos $regras) {}

    public function handle(Request $request, Closure $next): mixed
    {
        $empresa = (int) ($request->user()->business_id ?? 0);
        // `conferir` é a simulação da planilha: ela mesma desfaz tudo.
        if ($request->isMethodSafe() || $empresa <= 0 || $request->boolean(self::SIM) || $request->boolean('conferir')
            || ! app()->bound(MesesEntregues::class) || ! $this->regras->ligada($empresa, self::REGRA)) {
            return $next($request);
        }
        $meses = app(MesesEntregues::class)->daEmpresa($empresa);
        if ($meses === []) {
            return $next($request);
        }
        $produto = is_numeric($request->input('product_id')) ? (int) $request->input('product_id') : null;
        $antes = $this->porMes($empresa, $produto);
        $nivel = DB::transactionLevel();
        DB::beginTransaction();
        try {
            $resposta = $next($request);
            $mudou = $this->mesesQueMudaram($meses, $antes, $this->porMes($empresa, $produto));
        } catch (\Throwable $e) {
            DB::rollBack($nivel);
            throw $e;
        }
        if ($mudou !== []) {
            DB::rollBack($nivel);

            return $this->perguntar($request, $mudou);
        }
        DB::commit();

        return $resposta;
    }

    /** Quantidade de estoque inicial por variação, local e mês. @return array<string, array<string, float>> */
    private function porMes(int $empresa, ?int $produto): array
    {
        $saida = [];
        foreach (DB::table('transactions as t')->join('purchase_lines as pl', 'pl.transaction_id', '=', 't.id')
            ->where('t.business_id', $empresa)->where('t.type', 'opening_stock')->when($produto !== null, fn ($q) => $q->where('t.opening_stock_product_id', $produto))
            ->groupBy('pl.variation_id', 't.location_id', DB::raw("DATE_FORMAT(t.transaction_date, '%Y-%m')"))
            ->selectRaw("pl.variation_id, t.location_id, DATE_FORMAT(t.transaction_date, '%Y-%m') as mes, SUM(pl.quantity) as qtd")->get() as $l) {
            $saida["{$l->variation_id}|{$l->location_id}"][(string) $l->mes] = (float) $l->qtd;
        }

        return $saida;
    }

    /**
     * Os meses entregues em que o saldo do último dia ficou diferente.
     *
     * @param  list<string>  $meses
     * @param  array<string, array<string, float>>  $antes
     * @param  array<string, array<string, float>>  $depois
     * @return list<string>
     */
    private function mesesQueMudaram(array $meses, array $antes, array $depois): array
    {
        $ate = fn (array $porMes, string $fim): float => array_sum(array_filter($porMes, fn (string $mes): bool => $mes <= $fim, ARRAY_FILTER_USE_KEY));
        $itens = array_keys(array_filter($antes + $depois, fn (string $i): bool => ($antes[$i] ?? []) != ($depois[$i] ?? []), ARRAY_FILTER_USE_KEY));

        return array_values(array_filter($meses, function (string $mes) use ($itens, $antes, $depois, $ate): bool {
            foreach ($itens as $i) {
                if (abs($ate($antes[$i] ?? [], $mes) - $ate($depois[$i] ?? [], $mes)) > 0.00005) {
                    return true;
                }
            }

            return false;
        }));
    }

    /** @param list<string> $meses */
    private function perguntar(Request $request, array $meses): mixed
    {
        $nomes = array_map(fn (string $m): string => substr($m, 5, 2).'/'.substr($m, 0, 4), $meses);
        $lista = count($nomes) > 3 ? "{$nomes[0]} a ".end($nomes) : implode(' e ', array_filter([implode(', ', array_slice($nomes, 0, -1)), end($nomes)]));
        $msg = "Este lançamento muda o estoque de {$lista}, que ".(count($nomes) > 1 ? 'já foram entregues' : 'já foi entregue')
            .' à Receita. O próximo SPED vai levar uma correção. Nada foi gravado ainda.';
        $aviso = ['success' => false, 'confirmar' => true, 'msg' => $msg];

        if ($request->header('X-Inertia')) {
            $request->session()->forget('status');

            return redirect()->back()->with('notification', $aviso);
        }
        if ($request->ajax() || $request->expectsJson()) {
            return response()->json($aviso);
        }
        $request->session()->forget('status');

        return response()->view('opening_stock.confirmar_mes', ['msg' => $msg, 'url' => $request->url(), 'campos' => $this->campos($request->except(['_token']))]);
    }

    /** O formulário de volta, achatado em `a[b][c] => valor`. @param array<int|string, mixed> $dados @return array<string, string> */
    private function campos(array $dados, string $dentro = ''): array
    {
        $saida = [];
        foreach ($dados as $chave => $valor) {
            $nome = $dentro === '' ? (string) $chave : "{$dentro}[{$chave}]";
            $saida += is_array($valor) ? $this->campos($valor, $nome) : [$nome => (string) $valor];
        }

        return $saida;
    }
}
