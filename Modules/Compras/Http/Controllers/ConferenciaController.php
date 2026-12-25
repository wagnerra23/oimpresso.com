<?php

declare(strict_types=1);

namespace Modules\Compras\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use App\Support\FiliaisDoUsuario;
use App\Transaction;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use InvalidArgumentException;
use Modules\Compras\Services\InspecaoDoRecebimento;

/**
 * Conferência da mercadoria que chegou (tela da US-COM-034), na empresa que ligou a inspeção. Quem confere diz quanto
 * chegou bom e quanto veio com defeito; o que falta e o que tem defeito saem do estoque como devolução ao fornecedor.
 * Com `conferencia_cega`, a quantidade da compra não vai para a tela.
 */
class ConferenciaController extends Controller
{
    public function __construct(private readonly InspecaoDoRecebimento $inspecao, private readonly RegrasDeSuprimentos $regras) {}

    public function show(Request $request, int $compra): Response
    {
        [$empresa, $c] = $this->compra($request, $compra);
        $cega = $this->regras->ligada($empresa, 'conferencia_cega');

        return Inertia::render('Compras/Conferencia', [
            'compra' => ['id' => (int) $c->id, 'ref' => (string) $c->ref_no, 'recebida' => $c->status === 'received',
                'fornecedor' => (string) DB::table('contacts')->where('id', $c->contact_id)->selectRaw("COALESCE(NULLIF(supplier_business_name, ''), name) as nome")->value('nome')],
            'cega' => $cega,
            'linhas' => $this->linhas($empresa, (int) $c->id)->map(fn ($l) => [
                'id' => (int) $l->id, 'produto' => (string) $l->produto, 'sku' => (string) $l->sub_sku, 'unidade' => (string) $l->short_name, 'lote' => $l->lot_number,
                'quantidade' => $cega && $l->resultado === null ? null : (float) $l->entrou,
                'conferida' => $l->resultado === null ? null : ['resultado' => (string) $l->resultado, 'boa' => (float) $l->quantidade_aprovada, 'fora' => (float) $l->quantidade_reprovada, 'motivo' => $l->motivo],
            ])->values(),
        ]);
    }

    public function store(Request $request, int $compra): RedirectResponse
    {
        [$empresa, $c] = $this->compra($request, $compra);
        $d = $request->validate([
            'linhas' => 'required|array|min:1', 'linhas.*.id' => 'required|integer|distinct', 'linhas.*.boa' => 'required|numeric|min:0',
            'linhas.*.defeito' => 'required|numeric|min:0', 'linhas.*.motivo' => 'nullable|string|max:150',
        ], ['linhas.*.boa.*' => 'Informe quanto chegou bom em cada item.', 'linhas.*.defeito.*' => 'Informe quanto veio com defeito em cada item.']);

        $linhas = $this->linhas($empresa, (int) $c->id)->keyBy('id');
        $resultado = [];
        foreach ($d['linhas'] as $n => $l) {
            $daCompra = $linhas[(int) $l['id']] ?? abort(404);
            $boa = round((float) $l['boa'], 4);
            $defeito = round((float) $l['defeito'], 4);
            $falta = round((float) $daCompra->entrou - $boa - $defeito, 4);
            if ($falta < 0) {
                throw ValidationException::withMessages(["linhas.{$n}.boa" => "{$daCompra->produto}: chegou mais do que a compra diz. Lance o que veio a mais em outra compra."]);
            }
            if ($defeito > 0 && trim((string) ($l['motivo'] ?? '')) === '') {
                throw ValidationException::withMessages(["linhas.{$n}.motivo" => "{$daCompra->produto}: diga qual é o defeito."]);
            }
            $resultado[(int) $l['id']] = [
                'aprovada' => $this->texto($boa), 'reprovada' => $this->texto($defeito + $falta),
                'motivo' => implode('; ', array_filter([
                    $defeito > 0 ? $this->legivel($defeito).' com defeito: '.trim((string) $l['motivo']) : null,
                    $falta > 0 ? 'faltou '.$this->legivel($falta) : null,
                ])) ?: null,
            ];
        }
        try {
            $feito = $this->inspecao->registrar($empresa, (int) $c->id, (int) auth()->id(), $resultado);
        } catch (InvalidArgumentException $e) {
            throw ValidationException::withMessages(['linhas' => $e->getMessage()]);
        }

        return back()->with('status', ['success' => 1, 'msg' => $feito['devolucao_id'] === null
            ? 'Conferência gravada: tudo certo.' : 'Conferência gravada. O que faltou ou veio com defeito saiu do estoque como devolução ao fornecedor.']);
    }

    /** @return array{0: int, 1: Transaction} */
    private function compra(Request $request, int $id): array
    {
        abort_unless(auth()->user()->can('purchase.update'), 403);
        $empresa = (int) $request->session()->get('user.business_id');
        abort_unless($this->inspecao->ativa($empresa), 404);
        $filiais = FiliaisDoUsuario::lista($empresa);

        return [$empresa, Transaction::where('business_id', $empresa)->where('type', 'purchase')
            ->when($filiais !== null, fn ($q) => $q->whereIn('location_id', $filiais))->findOrFail($id)];
    }

    /** @return \Illuminate\Support\Collection<int, \stdClass> */
    private function linhas(int $empresa, int $compraId): \Illuminate\Support\Collection
    {
        return DB::table('purchase_lines as pl')->join('products as p', 'p.id', '=', 'pl.product_id')->join('variations as v', 'v.id', '=', 'pl.variation_id')
            ->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
            ->leftJoin('compras_inspecoes as i', fn ($j) => $j->on('i.purchase_line_id', '=', 'pl.id')->where('i.business_id', $empresa))
            ->where('p.business_id', $empresa)->where('pl.transaction_id', $compraId)->orderBy('pl.id')
            ->selectRaw("pl.id, IF(p.type = 'variable', CONCAT(p.name, ' ', v.name), p.name) as produto, v.sub_sku, u.short_name, pl.lot_number,
                CAST(COALESCE(i.quantidade_inspecionada, pl.quantity - pl.quantity_returned) AS DECIMAL(22,4)) as entrou,
                i.resultado, i.quantidade_aprovada, i.quantidade_reprovada, i.motivo")->get();
    }

    private function texto(float $v): string
    {
        return number_format($v, 4, '.', '');
    }

    private function legivel(float $v): string
    {
        return rtrim(rtrim(number_format($v, 4, ',', '.'), '0'), ',');
    }
}
