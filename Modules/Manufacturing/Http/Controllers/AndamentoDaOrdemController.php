<?php

declare(strict_types=1);

namespace Modules\Manufacturing\Http\Controllers;

use App\Exceptions\PurchaseSellMismatch;
use App\Http\Controllers\Controller;
use App\Services\Suprimentos\RegrasDeSuprimentos;
use App\Support\FiliaisDoUsuario;
use App\Transaction;
use App\Utils\ModuleUtil;
use Closure;
use Illuminate\Http\Request;
use InvalidArgumentException;
use Modules\Manufacturing\Services\AndamentoDaOrdem;

/**
 * Ordem em rascunho: terminar uma parte e trocar um insumo (US-ESTOQUE-010, UC-EST-64 e 65).
 * Só na empresa que ligou `andamento_da_ordem`; mesmas permissões e filiais da tela de ordens.
 */
class AndamentoDaOrdemController extends Controller
{
    public function __construct(
        private readonly ModuleUtil $moduleUtil,
        private readonly RegrasDeSuprimentos $regras,
        private readonly AndamentoDaOrdem $andamento,
    ) {}

    public function terminarParte(Request $request, int $id): array
    {
        $empresa = $this->liberar($id);
        $dados = $request->validate(['quantidade' => 'required|numeric|gt:0']);

        return $this->responder(function () use ($empresa, $id, $dados): string {
            $parte = $this->andamento->terminarParte($empresa, $id, (float) $dados['quantidade']);

            return "Ordem {$parte->ref_no} finalizada: o que está pronto entrou no estoque.";
        });
    }

    public function trocarInsumo(Request $request, int $id): array
    {
        $empresa = $this->liberar($id);
        $dados = $request->validate(['linha_id' => 'required|integer', 'variation_id' => 'required|integer', 'quantidade' => 'required|numeric|gt:0']);

        return $this->responder(function () use ($empresa, $id, $dados): string {
            $this->andamento->trocarInsumo($empresa, $id, (int) $dados['linha_id'], (int) $dados['variation_id'], (float) $dados['quantidade']);

            return 'Insumo trocado nesta ordem. A receita continua como estava.';
        });
    }

    private function liberar(int $ordemId): int
    {
        $empresa = (int) session('user.business_id');
        $user = auth()->user();
        abort_unless($user->can('superadmin') || $this->moduleUtil->hasThePermissionInSubscription($empresa, 'manufacturing_module'), 403);
        abort_unless($user->can('manufacturing.access_production'), 403);
        abort_unless($this->regras->ligada($empresa, 'andamento_da_ordem'), 404);

        $filial = Transaction::where('business_id', $empresa)->where('type', 'production_purchase')->findOrFail($ordemId)->location_id;
        $filiais = FiliaisDoUsuario::lista($empresa);
        abort_if($filiais !== null && ! in_array((int) $filial, $filiais, true), 404);

        return $empresa;
    }

    /** @param  Closure(): string  $acao */
    private function responder(Closure $acao): array
    {
        try {
            return ['success' => true, 'msg' => $acao()];
        } catch (InvalidArgumentException|\DomainException|PurchaseSellMismatch $e) {
            return ['success' => false, 'msg' => $e->getMessage()];
        }
    }
}
