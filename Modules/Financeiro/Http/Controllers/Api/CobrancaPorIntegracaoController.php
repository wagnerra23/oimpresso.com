<?php

declare(strict_types=1);

namespace Modules\Financeiro\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Services\EmissaoDeBoletoDoTitulo;
use Modules\Financeiro\Services\LancamentoDeTitulo;
use Modules\PaymentGateway\Contracts\PaymentGatewayContract;

/**
 * Cobrança criada por outro sistema (US-FIN-102): vira conta a receber e, se pedido, boleto. O mesmo `referencia` devolve a
 * conta que já existe, então repetir o pedido não cobra duas vezes.
 */
final class CobrancaPorIntegracaoController extends Controller
{
    public function store(Request $request, LancamentoDeTitulo $lancamento, EmissaoDeBoletoDoTitulo $emissao, PaymentGatewayContract $gateway): JsonResponse
    {
        $d = $request->validate(['referencia' => 'required|string|max:60|regex:/^[A-Za-z0-9._-]+$/', 'valor' => 'required|numeric|min:0.01|max:99999999', 'vencimento' => 'required|date_format:Y-m-d|after_or_equal:today',
            'nome' => 'required|string|max:191', 'documento' => 'nullable|string|max:20', 'email' => 'nullable|email|max:191', 'descricao' => 'nullable|string|max:255', 'boleto' => 'sometimes|boolean']);
        $biz = (int) $request->attributes->get('empresa');
        [$titulo, $nova] = DB::transaction(function () use ($biz, $d, $request, $lancamento): array {
            DB::table('business')->where('id', $biz)->lockForUpdate()->value('id'); // dois pedidos iguais ao mesmo tempo
            $chave = "integracao:{$d['referencia']}";
            $ja = Titulo::query()->where('business_id', $biz)->where('origem_chave', $chave)->first();

            return $ja !== null ? [$ja, false] : [$lancamento->criar(['business_id' => $biz, 'tipo' => 'receber', 'valor_total' => round((float) $d['valor'], 2), 'cliente_descricao' => $d['nome'], 'vencimento' => $d['vencimento'],
                'competencia_mes' => substr($d['vencimento'], 0, 7), 'origem_chave' => $chave, 'observacoes' => $d['descricao'] ?? null, 'created_by' => (int) $request->attributes->get('autor'),
                'metadata' => array_filter(['cliente_documento' => $d['documento'] ?? null, 'cliente_email' => $d['email'] ?? null])]), true];
        });
        if (! $nova && (int) round((float) $titulo->valor_total * 100) !== (int) round((float) $d['valor'] * 100)) {
            return response()->json(['message' => 'Já existe cobrança com esta referência e outro valor.', 'numero' => $titulo->numero], 409);
        }
        $boleto = $request->boolean('boleto') ? $emissao->emitir($titulo, $gateway) : null;

        return response()->json($this->dizer($titulo->refresh()) + ($boleto !== null && ! $boleto['ok'] ? ['aviso' => $boleto['mensagem']] : []), $nova ? 201 : 200);
    }

    public function show(Request $request, string $numero): JsonResponse
    {
        // Só as que a integração criou: a chave não abre o resto do financeiro.
        return response()->json($this->dizer(Titulo::query()->where('business_id', (int) $request->attributes->get('empresa'))->where('origem_chave', 'like', 'integracao:%')->where('numero', $numero)->firstOrFail()));
    }

    /** @return array<string, mixed> */
    private function dizer(Titulo $t): array
    {
        return ['numero' => $t->numero, 'referencia' => substr((string) $t->getAttribute('origem_chave'), 11), 'situacao' => $t->status, 'valor' => round((float) $t->valor_total, 2), 'em_aberto' => round((float) $t->valor_aberto, 2),
            'vencimento' => $t->vencimento->toDateString(), 'linha_digitavel' => ((array) $t->metadata)['boleto']['linha_digitavel'] ?? null];
    }
}
