<?php

declare(strict_types=1);

namespace Modules\Fiscal\Http\Controllers;

use App\Services\Loja\NotaDaCondicional;
use App\Services\Loja\NotaDaTransferencia;
use App\Services\Loja\RegrasDaLoja;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Modules\NfeBrasil\Models\NfeRascunho;
use Modules\NfeBrasil\Services\Rascunho\MontadorDeRascunho;
use Modules\NfeBrasil\Services\Rascunho\RascunhosNfeBrasil;
use Modules\NfeBrasil\Services\Rascunho\TransmissaoDoRascunho;
use RuntimeException;

/**
 * Notas a transmitir (`/fiscal/rascunhos`): as que a condicional e a transferência prepararam (UC-VLOJ-658, 659 e 666).
 *
 * Nada sai sozinho: `transmitir` é o clique da pessoa, com `fiscal.nfe.acoes`, e refaz a conta antes. Sem `nota_da_condicional` nem
 * `transferencia_com_nota` ligada: 404. Tier 0 (ADR 0093): empresa da sessão.
 */
class RascunhosController extends Controller
{
    /** @var list<string> chaves da loja que criam rascunho */
    public const CHAVES = [NotaDaCondicional::CHAVE, NotaDaTransferencia::CHAVE];

    public function __construct(private readonly RascunhosNfeBrasil $rascunhos) {}

    public static function ligada(int $biz): bool
    {
        return array_intersect_key(array_filter(app(RegrasDaLoja::class)->todas($biz)), array_flip(self::CHAVES)) !== [];
    }

    public function index(Request $request): Response
    {
        $biz = $this->entrar($request, 'fiscal.nfe.view');

        return Inertia::render('Fiscal/Rascunhos', [
            'rascunhos' => NfeRascunho::where('business_id', $biz)->where('situacao', NfeRascunho::RASCUNHO)->tap(\App\Services\Acesso\LojasPermitidas::limite('nfe_rascunhos.location_id'))->orderBy('id')->limit(300)->get()
                ->filter(fn (NfeRascunho $r) => $this->rascunhos->notaValendo($r) === null)
                ->map(fn (NfeRascunho $r) => ['id' => $r->id, 'titulo' => $r->titulo, 'tipo' => $r->tipo, 'cfop' => $r->cfop, 'valor' => (float) $r->valor, 'pendencias' => (array) $r->pendencias,
                    'criado_em' => substr((string) $r->getAttribute('created_at'), 0, 10)])->values(),
            'podeTransmitir' => $this->pode($request, 'fiscal.nfe.acoes'),
        ]);
    }

    /** A nota aberta, com a conta refeita agora. */
    public function ver(Request $request, MontadorDeRascunho $montador, int $id): JsonResponse
    {
        $r = $this->rascunho($this->entrar($request, 'fiscal.nfe.view'), $id);
        $m = $montador->montar($r);

        return response()->json(['id' => $r->id, 'titulo' => $r->titulo, 'natureza' => (string) ($m['dados']['nat_op'] ?? ''), 'cfop' => $m['cfop'], 'destinatario' => $m['destinatario'], 'itens' => $m['itens'],
            'valor' => $m['valor'], 'icms' => $m['icms'], 'texto' => (string) ($m['dados']['inf_cpl'] ?? ''), 'pendencias' => $m['pendencias'], 'avisos' => $m['avisos'],
            'podeLevarCredito' => $m['pode_levar_credito'], 'levarCredito' => (bool) $r->levar_credito], 200, [], JSON_PRESERVE_ZERO_FRACTION);
    }

    /** Transferência para outro estado, no regime normal: leva ou não o crédito do ICMS. */
    public function credito(Request $request, MontadorDeRascunho $montador, int $id): JsonResponse
    {
        $r = $this->rascunho($this->entrar($request, 'fiscal.nfe.acoes'), $id);
        $levar = $request->validate(['levar' => ['required', 'boolean']])['levar'];
        if ((bool) $levar && ! $montador->montar($r)['pode_levar_credito']) {
            return response()->json(['message' => 'Só a transferência para outro estado, no regime normal, leva o crédito do ICMS.'], 422);
        }
        $r->fill(['levar_credito' => (bool) $levar]);
        $this->rascunhos->conferir($r);

        return $this->ver($request, $montador, $id);
    }

    public function descartar(Request $request, int $id): JsonResponse
    {
        $r = $this->rascunho($this->entrar($request, 'fiscal.nfe.acoes'), $id);
        $this->rascunhos->descartar((int) $r->business_id, $r->origem, $r->origem_id);

        return response()->json(['ok' => true]);
    }

    public function transmitir(Request $request, TransmissaoDoRascunho $transmissao, int $id): JsonResponse
    {
        $biz = $this->entrar($request, 'fiscal.nfe.acoes');
        $this->rascunho($biz, $id);
        try {
            $nota = $transmissao->transmitir($biz, $id, (int) $request->user()->id);
        } catch (RuntimeException $e) {
            Log::warning('Fiscal.rascunhos.transmitir recusou', ['business_id' => $biz, 'rascunho_id' => $id, 'error' => $e->getMessage()]);

            return response()->json(['message' => $e->getMessage()], 422);
        }
        Log::info('Fiscal.rascunhos.transmitir', ['business_id' => $biz, 'rascunho_id' => $id, 'nfe_emissao_id' => $nota->id, 'status' => $nota->status]);
        $numero = $nota->getAttribute('numero');

        return in_array($nota->status, ['autorizada', 'contingencia'], true)
            ? response()->json(['numero' => $numero, 'status' => $nota->status])
            : response()->json(['message' => "A SEFAZ não autorizou a nota {$numero}: {$nota->getAttribute('motivo')}"], 422);
    }

    private function rascunho(int $biz, int $id): NfeRascunho
    {
        return NfeRascunho::where('business_id', $biz)->where('situacao', NfeRascunho::RASCUNHO)->findOrFail($id);
    }

    private function entrar(Request $request, string $permissao): int
    {
        abort_unless($this->pode($request, $permissao), 403, "Sem permissão {$permissao}");
        $biz = (int) $request->session()->get('user.business_id');
        abort_unless(self::ligada($biz), 404);

        return $biz;
    }

    private function pode(Request $request, string $permissao): bool
    {
        return $request->user()->can('superadmin') || $request->user()->can($permissao);
    }
}
