<?php

declare(strict_types=1);

namespace Modules\Fiscal\Http\Controllers\Api;

use App\Scopes\NotasDaLoja;
use App\Services\Acesso\LojasPermitidas;
use App\Transaction;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Modules\Fiscal\Services\FiscalPacote;
use Modules\NfeBrasil\Exceptions\VendaNaoFechadaException;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NfeBrasil\Services\NfeService;
use Modules\NfeBrasil\Support\AlcanceDaNota;
use Modules\NfeBrasil\Support\ArquivoFiscal;

/**
 * NF-e e NFC-e para outro sistema: lista, situação, XML e emissão da nota de uma venda. A empresa é a do usuário do token,
 * nunca a que o pedido disser. Quem pode ver e emitir é o mesmo da tela.
 */
class NotasController extends Controller
{
    private const POR_PAGINA = 50;

    /** GET /api/fiscal/notas?desde=2026-12-01&situacao=autorizada&modelo=55&pagina=1 */
    public function index(Request $request): JsonResponse
    {
        $biz = $this->empresa($request, 'fiscal.nfe.view');
        $f = $request->validate([
            'desde' => ['nullable', 'date_format:Y-m-d'], 'situacao' => ['nullable', 'string', 'max:20'], 'modelo' => ['nullable', 'in:55,65'],
            'venda' => ['nullable', 'integer'], 'pagina' => ['nullable', 'integer', 'min:1'],
        ]);
        $pagina = (int) ($f['pagina'] ?? 1);
        $lojas = LojasPermitidas::de($request->user());
        $notas = NfeEmissao::where('business_id', $biz)
            // Com `conferir_loja` quem limita é o escopo da nota, que também olha a loja dela.
            ->when($lojas !== null && NotasDaLoja::lojas() === null, fn ($q) => $q->where(fn ($q) => $q->whereNull('transaction_id')
                ->orWhereIn('transaction_id', Transaction::query()->select('id')->where('business_id', $biz)->whereIn('location_id', $lojas))))
            ->when($f['desde'] ?? null, fn ($q, $v) => $q->where('created_at', '>=', $v))
            ->when($f['situacao'] ?? null, fn ($q, $v) => $q->where('status', $v))
            ->when($f['modelo'] ?? null, fn ($q, $v) => $q->where('modelo', $v))
            ->when($f['venda'] ?? null, fn ($q, $v) => $q->where('transaction_id', $v))
            ->orderByDesc('id')->forPage($pagina, self::POR_PAGINA + 1)->get();

        return response()->json(['notas' => $notas->take(self::POR_PAGINA)->map(fn (NfeEmissao $n) => $this->nota($n))->values(), 'pagina' => $pagina, 'tem_mais' => $notas->count() > self::POR_PAGINA]);
    }

    public function show(Request $request, int $nota): JsonResponse
    {
        return response()->json($this->nota($this->achar($this->empresa($request, 'fiscal.nfe.view'), $nota)));
    }

    public function xml(Request $request, int $nota): Response
    {
        $xml = ArquivoFiscal::ler((string) $this->achar($this->empresa($request, 'fiscal.nfe.view'), $nota)->xml_path);
        abort_if(! $xml, 404, 'Esta nota não tem XML guardado.');

        return response($xml, 200, ['Content-Type' => 'application/xml; charset=UTF-8']);
    }

    /** POST /api/fiscal/vendas/{venda}/nota {modelo: 55|65}. Pedir de novo devolve a nota que já existe. */
    public function emitir(Request $request, int $venda, NfeService $nfe): JsonResponse
    {
        $biz = $this->empresa($request, 'fiscal.nfe.acoes');
        $modelo = (string) $request->validate(['modelo' => ['required', 'in:55,65']])['modelo'];
        $tx = Transaction::where('business_id', $biz)->where('type', 'sell')->tap(AlcanceDaNota::venda($request->user()))->whereKey($venda)->firstOrFail();
        $existe = NfeEmissao::where('business_id', $biz)->where('transaction_id', $tx->id)->where('modelo', $modelo)->whereIn('status', ['autorizada', 'enviando', 'contingencia'])->orderByDesc('id')->first();
        if ($existe !== null) {
            return response()->json($this->nota($existe) + ['ja_existia' => true]);
        }
        try {
            VendaNaoFechadaException::exigirFechada($tx);
            $nota = $nfe->emitirParaTransaction($tx, $modelo);
        } catch (\RuntimeException $e) {
            Log::warning('api.fiscal.emitir recusada', ['business_id' => $biz, 'venda_id' => $tx->id, 'erro' => class_basename($e)]);

            // Recusa escrita para gente (cadastro, tributação, venda aberta). Erro do banco não sai daqui.
            return response()->json(['message' => $e instanceof \PDOException ? 'Não foi possível emitir a nota. Tente de novo.' : $e->getMessage()], 422);
        }

        return response()->json($this->nota($nota) + ['ja_existia' => false], $nota->status === 'autorizada' ? 201 : 200);
    }

    private function empresa(Request $request, string $permissao): int
    {
        $u = $request->user();
        $biz = (int) $u->business_id;
        abort_unless($biz > 0 && FuncoesDoFiscal::ligada($biz, 'api_notas'), 404);
        abort_unless($u->can('superadmin') || ($u->can($permissao) && app(FiscalPacote::class)->ativo($biz)), 403, "Sem permissão {$permissao}");

        return $biz;
    }

    private function achar(int $biz, int $id): NfeEmissao
    {
        return NfeEmissao::where('business_id', $biz)->whereKey($id)->firstOrFail();
    }

    /** @return array<string,mixed> */
    private function nota(NfeEmissao $n): array
    {
        return ['id' => (int) $n->id, 'venda_id' => $n->transaction_id === null ? null : (int) $n->transaction_id, 'modelo' => (string) $n->modelo, 'serie' => (string) $n->serie, 'numero' => (int) $n->numero,
            'situacao' => (string) $n->status, 'chave' => $n->status === 'autorizada' ? (string) $n->chave_44 : null, 'valor' => round((float) $n->valor_total, 2),
            'codigo_sefaz' => $n->cstat === null ? null : (string) $n->cstat, 'motivo' => $n->status === 'autorizada' ? null : ($n->motivo ?: null), 'emitida_em' => $n->emitido_em?->toIso8601String()];
    }
}
