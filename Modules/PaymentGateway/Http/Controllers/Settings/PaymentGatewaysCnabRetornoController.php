<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Modules\PaymentGateway\Jobs\CnabRetornoProcessor;
use Modules\PaymentGateway\Models\CnabRetornoUpload;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\Cnab\CnabRetornoLeitura;
use Modules\PaymentGateway\Services\Cnab\Inter\InterLoteRemessa;
use Modules\PaymentGateway\Services\Cnab\Inter\InterPassoDoDia;

/**
 * Upload + histórico de arquivos de RETORNO CNAB por credencial.
 *
 * Tela: /settings/payment-gateways/{credentialId}/cnab-retorno
 *   - GET: histórico de uploads + form de upload; com `?previa={uploadId}`, a prévia
 *     antes→depois do arquivo que ainda espera confirmação
 *   - POST: recebe arquivo, valida, salva em Storage e abre a prévia. NÃO aplica nada
 *   - POST {uploadId}/confirmar: marca a confirmação uma vez só e dispatch Job
 *
 * Permissão: `paymentgateway.arquivos.trocar` ou `business_settings.access`, exigida no grupo
 * de rotas (`can:trocar-arquivos-com-o-banco` em Routes/web.php — [W] 2026-12-24).
 *
 * Multi-tenant Tier 0 IRREVOGÁVEL: lookup PaymentGatewayCredential SEMPRE
 * filtra business_id da sessão (HasBusinessScope automático + validação extra).
 *
 * Refs: ADR 0170-bancos-nativos-top5-drivers-separados — Onda 4f.0
 */
class PaymentGatewaysCnabRetornoController extends Controller
{
    /** Tipos MIME aceitos pra upload CNAB (cliente costuma renomear .txt/.RET/.cnab). */
    private const MIME_ACEITOS = [
        'text/plain',
        'application/octet-stream',
        'application/x-cnab',
    ];

    private const EXT_ACEITAS = ['txt', 'ret', 'cnab', 'rem'];

    private const TAMANHO_MAX_KB = 8192; // 8 MB — CNAB típico < 1 MB

    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $request, int $credentialId): Response
    {
        $businessId = $this->resolveBusinessId($request);
        $cred = $this->findCredential($credentialId, $businessId);

        $previaId = $request->integer('previa');
        $aConfirmar = $previaId > 0 ? $this->findUpload($previaId, $cred->id, $businessId) : null;
        if ($aConfirmar?->confirmado_em !== null) {
            $aConfirmar = null; // já aplicado: a prévia recalculada agora diria "nada muda"
        }

        $inter = (new CnabRetornoLeitura())->interPorArquivo($cred);
        $passos = app(InterPassoDoDia::class);

        return Inertia::render('Settings/PaymentGateways/CnabRetorno', [
            'credential' => [
                'id'           => $cred->id,
                'gateway_key'  => $cred->gateway_key,
                'nome_display' => $cred->nome_display,
                'ambiente'     => $cred->ambiente,
                'ativo'        => (bool) $cred->ativo,
            ],
            'previa_upload' => $aConfirmar === null ? null : [
                'id'                    => $aConfirmar->id,
                'arquivo_nome_original' => $aConfirmar->arquivo_nome_original,
            ],
            'previa' => $aConfirmar === null ? null : Inertia::defer(
                function () use ($cred, $aConfirmar, $inter, $passos): array {
                    $previa = (new CnabRetornoLeitura())->previa($cred, $aConfirmar->arquivo_path);

                    return $inter ? $passos->completarPrevia($cred, $previa) : $previa;
                },
                'previa',
            ),
            // Só o Inter por arquivo tem arquivo de envio com o lote; nos outros a remessa nasce com cada boleto.
            'remessa' => $inter
                ? app(InterLoteRemessa::class)->aguardando($cred) + ['arquivos' => app(InterLoteRemessa::class)->arquivos($cred)]
                : null,
            // Com os passos do dia, a página vira a tela guiada "Arquivos do Inter".
            'passos' => $inter ? $passos->resumo($cred) : null,
            'hoje' => now()->toDateString(),
            'uploads' => Inertia::defer(fn () => $this->listarUploads($cred->id, $businessId)),
            'limites' => [
                'tamanho_max_kb' => self::TAMANHO_MAX_KB,
                'extensoes'      => self::EXT_ACEITAS,
            ],
        ]);
    }

    public function store(Request $request, int $credentialId): RedirectResponse
    {
        $businessId = $this->resolveBusinessId($request);
        $cred = $this->findCredential($credentialId, $businessId);

        $request->validate([
            'arquivo' => [
                'required',
                'file',
                'max:' . self::TAMANHO_MAX_KB,
            ],
        ]);

        $arquivo = $request->file('arquivo');
        $ext = strtolower((string) $arquivo->getClientOriginalExtension());

        if (! in_array($ext, self::EXT_ACEITAS, true)) {
            return back()->withErrors([
                'arquivo' => 'Extensão não aceita. Use: ' . implode(', ', self::EXT_ACEITAS),
            ]);
        }

        $path = $arquivo->store(
            sprintf('cnab-retornos/biz-%d/cred-%d', $businessId, $cred->id),
            'local'
        );

        $upload = CnabRetornoUpload::query()->create([
            'business_id'                    => $businessId,
            'payment_gateway_credential_id'  => $cred->id,
            'arquivo_path'                   => $path,
            'arquivo_nome_original'          => $arquivo->getClientOriginalName(),
            'arquivo_tamanho_bytes'          => $arquivo->getSize() ?: 0,
            'processado_por_user_id'         => Auth::id(),
        ]);

        // Nada é aplicado aqui: a tela abre a prévia e quem envia o Job é confirmar().
        return redirect("/settings/payment-gateways/{$cred->id}/cnab-retorno?previa={$upload->id}");
    }

    /**
     * Aplica o arquivo depois da prévia. A marca é atômica (`whereNull`): dois
     * cliques, ou duas abas, enfileiram um Job só. Marca e Job na mesma transação:
     * se enfileirar falhar, o arquivo volta a pedir confirmação.
     */
    public function confirmar(Request $request, int $credentialId, int $uploadId): RedirectResponse
    {
        $businessId = $this->resolveBusinessId($request);
        $cred = $this->findCredential($credentialId, $businessId);
        $upload = $this->findUpload($uploadId, $cred->id, $businessId);

        $confirmou = DB::transaction(function () use ($cred, $upload, $businessId): bool {
            $marcadas = CnabRetornoUpload::query()
                ->where('business_id', $businessId)
                ->whereKey($upload->id)
                ->whereNull('confirmado_em')
                ->update(['confirmado_em' => now(), 'confirmado_por_user_id' => Auth::id()]);

            if ($marcadas !== 1) {
                return false;
            }

            CnabRetornoProcessor::dispatch(
                credentialId: $cred->id,
                arquivoRetornoPath: $upload->arquivo_path,
                uploadId: $upload->id,
                disk: 'local',
            );

            return true;
        });

        return redirect("/settings/payment-gateways/{$cred->id}/cnab-retorno")->with('status', [
            'success' => 1,
            'msg'     => $confirmou
                ? 'Retorno confirmado. As cobranças são atualizadas em alguns segundos.'
                : 'Este arquivo já tinha sido confirmado.',
        ]);
    }

    private function resolveBusinessId(Request $request): int
    {
        return (int) ($request->session()->get('user.business_id')
            ?? $request->session()->get('business.id')
            ?? 0);
    }

    private function findCredential(int $credentialId, int $businessId): PaymentGatewayCredential
    {
        // HasBusinessScope filtra por session automaticamente, mas reforçamos
        // o predicate por defesa (cinto + suspensório Tier 0).
        return PaymentGatewayCredential::query()
            ->where('business_id', $businessId)
            ->findOrFail($credentialId);
    }

    private function findUpload(int $uploadId, int $credentialId, int $businessId): CnabRetornoUpload
    {
        return CnabRetornoUpload::query()
            ->where('business_id', $businessId)
            ->where('payment_gateway_credential_id', $credentialId)
            ->findOrFail($uploadId);
    }

    /** @return array<int, array<string, mixed>> */
    private function listarUploads(int $credentialId, int $businessId): array
    {
        return CnabRetornoUpload::query()
            ->where('business_id', $businessId)
            ->where('payment_gateway_credential_id', $credentialId)
            ->orderByDesc('id')
            ->limit(50)
            ->get()
            ->map(fn (CnabRetornoUpload $u) => [
                'id'                     => $u->id,
                'arquivo_nome_original'  => $u->arquivo_nome_original,
                'arquivo_tamanho_bytes'  => $u->arquivo_tamanho_bytes,
                'confirmado_em'          => $u->confirmado_em?->toIso8601String(),
                'processado_em'          => $u->processado_em?->toIso8601String(),
                'qtd_paga'               => $u->qtd_paga,
                'qtd_cancelada'          => $u->qtd_cancelada,
                'qtd_vencida'            => $u->qtd_vencida,
                'qtd_registrada'         => $u->qtd_registrada,
                'erros'                  => $u->errosArray(),
                'created_at'             => $u->created_at?->toIso8601String(),
            ])
            ->all();
    }
}
