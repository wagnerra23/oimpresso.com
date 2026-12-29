<?php

declare(strict_types=1);

namespace Modules\PaymentGateway\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Financeiro\Models\ContaBancaria;
use Modules\NfeBrasil\Models\NfeCertificado;
use Modules\PaymentGateway\Models\Cobranca;
use Modules\PaymentGateway\Models\GatewayWebhookEvent;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Modules\PaymentGateway\Services\HealthCheckService;
use Modules\PaymentGateway\Services\Webhook\EnderecoWebhook;
use Modules\PaymentGateway\Support\PastaDoCertificado;
use Spatie\Activitylog\Models\Activity;

/**
 * Tela /settings/payment-gateways — F3 PaymentGateway UI Tela 2.
 *
 * Persona-foco: Wagner (superadmin / dono). Tela read+toggle — emissão
 * full de credencial fica no SheetNovoGateway (3-step wizard, frontend);
 * health check real via HealthCheckService (Onda 4d.3).
 *
 * Origem: Cowork F1+F1.5 (score 93/100) aprovado [W] 2026-05-19.
 * ADR 0144 + ADR 0170. Charter:
 * Modules/PaymentGateway/Resources/js/Pages/Settings/PaymentGateways/Index.charter.md.
 *
 * Multi-tenant Tier 0 IRREVOGÁVEL — `PaymentGatewayCredential` herda
 * business_id global scope via HasBusinessScope.
 *
 * Permissão: `business_settings.access`, exigida no grupo de rotas
 * (`can:` em Routes/web.php); o construtor só exige login. Granulares
 * `paymentgateway.*` são decisão B1 do [W].
 */
class PaymentGatewaysController extends Controller
{
    public function __construct()
    {
        $this->middleware('auth');
    }

    public function index(Request $request): Response
    {
        $businessId = (int) $request->session()->get('user.business_id', $request->session()->get('business.id', 0));

        return Inertia::render('Settings/PaymentGateways/Index', [
            'today' => CarbonImmutable::today()->toDateString(),

            'accounts' => Inertia::defer(fn () => $this->listarContasDestino($businessId)),
            'gateways' => Inertia::defer(fn () => $this->listarGateways($businessId)),
            'kpis' => Inertia::defer(fn () => $this->kpis($businessId)),
            // US-FIN-046 — wizard Sicoob mostra status do cert A1 (reusa NfeCertificado)
            'nfeCertificadoAtivo' => $this->nfeCertificadoAtivoPayload($businessId),
        ]);
    }

    /**
     * US-FIN-046 — info do NfeCertificado ativo pro wizard SheetNovoGateway
     * step 2 Sicoob mostrar "✅ Cert A1 cadastrado" OU "⚠️ Cadastre em /fiscal".
     *
     * @return array{cnpjTitular: string, validoAteBr: string, diasRestantes: int}|null
     */
    private function nfeCertificadoAtivoPayload(int $businessId): ?array
    {
        if ($businessId <= 0) {
            return null;
        }

        $cert = NfeCertificado::query()
            ->where('business_id', $businessId)
            ->where('ativo', true)
            ->orderByDesc('valido_ate')
            ->first();

        if (! $cert || ! $cert->valido_ate) {
            return null;
        }

        $dias = (int) now()->startOfDay()->diffInDays($cert->valido_ate, false);

        return [
            'cnpjTitular'    => (string) $cert->cnpj_titular,
            'validoAteBr'    => $cert->valido_ate->format('d/m/Y'),
            'diasRestantes'  => $dias,
            'vencido'        => $dias < 0,
            'proximoVencer'  => $dias >= 0 && $dias <= 30,
        ];
    }

    /**
     * Health check endpoint — rodar 1 credencial OU todas (?all=1).
     * Retorna JSON (chamado via fetch/axios direto do frontend).
     */
    public function healthCheck(Request $request, HealthCheckService $svc, ?int $credentialId = null): JsonResponse
    {
        $businessId = (int) $request->session()->get('user.business_id', $request->session()->get('business.id', 0));

        if ($credentialId) {
            $cred = PaymentGatewayCredential::query()
                ->where('business_id', $businessId)
                ->findOrFail($credentialId);

            $h = $svc->check($cred);

            return response()->json([
                'credential_id' => $cred->id,
                'status' => $h->status,
                'latency_ms' => $h->latencyMs,
                'message' => $h->errorMessage,
                'checked_at' => $h->checkedAt->format('c'),
            ]);
        }

        $results = $svc->checkAll($businessId);

        return response()->json(['results' => $results]);
    }

    /**
     * Cria nova credencial PaymentGateway.
     *
     * Onda 5 (2026-05-19) — completa o wizard SheetNovoGateway (frontend
     * F3 PR #1135 entregou UI, faltava endpoint backend).
     *
     * Trust L3 — secrets em config_json. NÃO cifra automaticamente nesta
     * onda (config_json cast 'array' — armazena JSON literal). Encryption
     * automática por field fica em ondas futuras (atualmente .env do prod
     * é fonte primária; credencial é gestão UI complementar).
     *
     * Multi-tenant Tier 0 — business_id derivado de session, NUNCA do payload.
     */
    public function store(Request $request): RedirectResponse|JsonResponse
    {
        $businessId = (int) $request->session()->get('user.business_id', $request->session()->get('business.id', 0));

        if ($businessId <= 0) {
            return response()->json(['success' => false, 'msg' => 'Sessão sem business_id'], 403);
        }

        $validated = $request->validate([
            'gateway_key'      => 'required|string|in:inter,c6,asaas,bcb_pix,pagarme,sicoob_api,bb_api,cora,sicredi_api,inter_cnab',
            'ambiente'         => 'required|string|in:production,sandbox',
            'nome_display'     => 'nullable|string|max:191',
            'conta_bancaria_id' => 'nullable|integer|exists:accounts,id',
            'config_json'      => 'required|array',
            'ativo'            => 'sometimes|boolean',
            'cert_file'        => self::regrasDoArquivo('crt,pem,cer', '/-----BEGIN CERTIFICATE-----/', 'O arquivo não é um certificado em texto (PEM). Envie o .crt que o banco mandou.'),
            'key_file'         => self::regrasDoArquivo('key,pem', '/-----BEGIN (?:[A-Z]+ )?PRIVATE KEY-----/', 'O arquivo não é uma chave privada em texto (PEM). Envie o .key que o banco mandou.'),
            'cert_password'    => 'sometimes|nullable|string|max:191',
            // US-FIN-046 (2026-05-27): pfx_file/pfx_password REMOVIDOS.
            // Sicoob API reusa NfeCertificado canon — cliente upload UMA vez
            // em /fiscal/configuracao/certificado.
        ]);

        // Tier 0: garantir conta_bancaria_id pertence ao business_id session
        if (!empty($validated['conta_bancaria_id'])) {
            $ownsAccount = \App\Account::where('id', $validated['conta_bancaria_id'])
                ->where('business_id', $businessId)
                ->exists();
            if (!$ownsAccount) {
                return response()->json(['success' => false, 'msg' => 'Conta não pertence ao business'], 403);
            }
        }

        // Anti-dupla — (business_id, gateway_key, ambiente) é unique no schema
        // SUPERADMIN: checa a UNIQUE (business_id, gateway_key, ambiente) reaplicando o business_id derivado da sessão (NUNCA do payload), pra a mensagem casar exatamente com a constraint do banco.
        $duplicate = PaymentGatewayCredential::query()
            ->withoutGlobalScopes()
            ->where('business_id', $businessId)
            ->where('gateway_key', $validated['gateway_key'])
            ->where('ambiente', $validated['ambiente'])
            ->exists();

        if ($duplicate) {
            return response()->json([
                'success' => false,
                'msg' => sprintf('Já existe credencial %s (%s) em biz=%d. Edite a existente.', $validated['gateway_key'], $validated['ambiente'], $businessId),
            ], 422);
        }

        $configJson = $validated['config_json'];

        $cred = PaymentGatewayCredential::create([
            'business_id'        => $businessId,
            'gateway_key'        => $validated['gateway_key'],
            'ambiente'           => $validated['ambiente'],
            'nome_display'       => $validated['nome_display'] ?? null,
            'conta_bancaria_id'  => $validated['conta_bancaria_id'] ?? null,
            'config_json'        => $configJson,
            'ativo'              => (bool) ($validated['ativo'] ?? true),
            'health_status'      => 'unknown',
        ]);

        if ($request->hasFile('cert_file') || $request->hasFile('key_file')) {
            $certPaths = $this->storeCertFiles($request, $cred, $businessId);
            if (!empty($certPaths)) {
                $configJson = array_merge($configJson, $certPaths);
                if (!empty($validated['cert_password'])) {
                    $configJson['cert_password'] = $validated['cert_password'];
                }
                $cred->update(['config_json' => $configJson]);
            }
        }

        // US-FIN-046 (2026-05-27): bloco upload .pfx removido. Sicoob API
        // reusa NfeCertificado canon via CertificadoService::carregarParaSefaz.

        Log::info('[paymentgateway.credential.created]', [
            'business_id'   => $businessId,
            'credential_id' => $cred->id,
            'gateway_key'   => $cred->gateway_key,
            'ambiente'      => $cred->ambiente,
            'has_cert'      => isset($configJson['certificado_crt']),
        ]);

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'credential_id' => $cred->id,
                'gateway_key' => $cred->gateway_key,
            ], 201);
        }

        return redirect()->route('settings.payment-gateways.index')
            ->with('status', ['success' => 1, 'msg' => 'Credencial criada: ' . ($cred->nome_display ?: $cred->gateway_key)]);
    }

    /**
     * Atualiza credencial existente. Pattern store — apenas campos enviados.
     *
     * Resposta dual: Inertia request → redirect (Inertia router espera 302).
     * Plain JSON request → JSON {success, credential_id} (futuro API).
     */
    public function update(Request $request, int $credentialId): RedirectResponse|JsonResponse
    {
        $businessId = (int) $request->session()->get('user.business_id', $request->session()->get('business.id', 0));

        $cred = PaymentGatewayCredential::query()
            ->where('business_id', $businessId)
            ->findOrFail($credentialId);

        $validated = $request->validate([
            'nome_display'      => 'sometimes|nullable|string|max:191',
            'conta_bancaria_id' => 'sometimes|nullable|integer|exists:accounts,id',
            'config_json'       => 'sometimes|array',
            'ambiente'          => 'sometimes|string|in:production,sandbox',
            'ativo'             => 'sometimes|boolean',
            'cert_file'         => self::regrasDoArquivo('crt,pem,cer', '/-----BEGIN CERTIFICATE-----/', 'O arquivo não é um certificado em texto (PEM). Envie o .crt que o banco mandou.'),
            'key_file'          => self::regrasDoArquivo('key,pem', '/-----BEGIN (?:[A-Z]+ )?PRIVATE KEY-----/', 'O arquivo não é uma chave privada em texto (PEM). Envie o .key que o banco mandou.'),
            'cert_password'     => 'sometimes|nullable|string|max:191',
        ]);

        if (!empty($validated['conta_bancaria_id'])) {
            $ownsAccount = \App\Account::where('id', $validated['conta_bancaria_id'])
                ->where('business_id', $businessId)
                ->exists();
            if (!$ownsAccount) {
                return response()->json(['success' => false, 'msg' => 'Conta não pertence ao business'], 403);
            }
        }

        $payload = array_diff_key($validated, array_flip(['cert_file', 'key_file', 'cert_password']));

        if (array_key_exists('config_json', $payload)) {
            $payload['config_json'] = array_merge($cred->config_json ?? [], $payload['config_json']);
        }

        if ($request->hasFile('cert_file') || $request->hasFile('key_file')) {
            $certPaths = $this->storeCertFiles($request, $cred, $businessId);
            if (!empty($certPaths)) {
                $existing = $payload['config_json'] ?? ($cred->config_json ?? []);
                $payload['config_json'] = array_merge($existing, $certPaths);
                if (!empty($validated['cert_password'])) {
                    $payload['config_json']['cert_password'] = $validated['cert_password'];
                }
            }
        }

        $cred->update($payload);

        Log::info('[paymentgateway.credential.updated]', [
            'business_id'   => $businessId,
            'credential_id' => $cred->id,
            'fields'        => array_keys($payload),
            'has_cert_upload' => $request->hasFile('cert_file') || $request->hasFile('key_file'),
        ]);

        if ($request->header('X-Inertia') || !$request->expectsJson()) {
            return redirect()->route('settings.payment-gateways.index')
                ->with('status', ['success' => 1, 'msg' => 'Credencial atualizada']);
        }

        return response()->json([
            'success' => true,
            'credential_id' => $cred->id,
        ]);
    }

    /**
     * Regras do certificado e da chave. A extensão vem do nome e o conteúdo é lido aqui: a regra `mimes`
     * adivinha a extensão pelo conteúdo, e um PEM é texto puro (`text/plain` → txt), então ela recusava
     * todo certificado de verdade.
     *
     * @return list<string|\Closure>
     */
    private static function regrasDoArquivo(string $extensoes, string $marca, string $mensagem): array
    {
        return ['sometimes', 'file', "extensions:{$extensoes}", 'max:32',
            static function (string $campo, mixed $arquivo, \Closure $falhar) use ($marca, $mensagem): void {
                if (! $arquivo instanceof UploadedFile || preg_match($marca, (string) $arquivo->get()) !== 1) {
                    $falhar($mensagem);
                }
            },
        ];
    }

    /**
     * Salva cert.crt + key.key em storage privado.
     * Path: storage/app/private/payment-gateway/{biz}/{cred}/{cert,key}.{ext}
     * Permissions: 0600. Tier 0: business_id no path previne leak.
     * LGPD/PCI: log nunca emite conteúdo.
     *
     * US-FIN-046 (2026-05-27): helper storeSicoobPfx() REMOVIDO. Sicoob API
     * reusa NfeCertificado canon — cliente upload UMA vez em
     * /fiscal/configuracao/certificado.
     *
     * @return array<string, string>
     */
    private function storeCertFiles(Request $request, PaymentGatewayCredential $cred, int $businessId): array
    {
        $paths = [];
        foreach (['cert_file' => ['certificado_crt', 'cert'], 'key_file' => ['certificado_key', 'key']] as $campo => [$chave, $nome]) {
            $arquivo = $request->file($campo);
            if ($arquivo instanceof UploadedFile && (int) $cred->business_id === $businessId) {
                $paths[$chave] = PastaDoCertificado::guardar($cred, $arquivo, $nome);
            }
        }

        return $paths;
    }

    /**
     * Exclui credencial + apaga storage de certs.
     *
     * Onda 5+ (Wagner 2026-05-19) — DELETE /settings/payment-gateways/{id}.
     *
     * Tier 0: business_id da session — credencial cross-tenant NÃO pode
     * ser deletada por business não-owner. findOrFail dentro do scope
     * garante 404 se credential pertence a outro biz.
     *
     * Side effects:
     *   - Apaga arquivos cert.* + key.* em storage/app/private/payment-gateway/{biz}/{cred}/
     *   - Remove o diretório completo se vazio
     *
     * Hard delete (PaymentGatewayCredential não tem soft deletes no schema)
     * SÓ para credencial sem histórico. Com cobrança, webhook recebido ou
     * retorno CNAB, a credencial é DESATIVADA (ativo=false) e os certificados
     * ficam: apagar deixaria a trilha órfã e, com log do Inter, a FK
     * iwl_cred_fk (restrict) estourava em 500 depois de já ter apagado os
     * certificados (auditoria PaymentGateway 2026-11-19, 3.4).
     */
    public function destroy(Request $request, int $credentialId): RedirectResponse|JsonResponse
    {
        $businessId = (int) $request->session()->get('user.business_id', $request->session()->get('business.id', 0));

        $cred = PaymentGatewayCredential::query()
            ->where('business_id', $businessId)
            ->findOrFail($credentialId);

        if ($this->temHistorico($businessId, (int) $cred->id)) {
            $cred->forceFill(['ativo' => false])->save();

            Log::info('[paymentgateway.credential.desativada_em_vez_de_excluida]', [
                'business_id'   => $businessId,
                'credential_id' => $credentialId,
            ]);

            $msg = 'A credencial tem cobranças ou webhooks registrados e foi desativada em vez de excluída.';
            if ($request->header('X-Inertia') || ! $request->expectsJson()) {
                return redirect()->route('settings.payment-gateways.index')
                    ->with('status', ['success' => 1, 'msg' => $msg]);
            }

            return response()->json([
                'success'       => true,
                'credential_id' => $credentialId,
                'desativada'    => true,
                'msg'           => $msg,
            ]);
        }

        try {
            PastaDoCertificado::apagar($cred);
        } catch (\Throwable $e) {
            Log::warning('[paymentgateway.credential.destroy.storage_cleanup_failed]', [
                'credential_id' => $cred->id,
                'business_id'   => $businessId,
                'exception'     => $e->getMessage(),
            ]);
        }

        $cred->delete();

        Log::info('[paymentgateway.credential.destroyed]', [
            'business_id'   => $businessId,
            'credential_id' => $credentialId,
            'gateway_key'   => $cred->gateway_key,
            'ambiente'      => $cred->ambiente,
        ]);

        if ($request->header('X-Inertia') || !$request->expectsJson()) {
            return redirect()->route('settings.payment-gateways.index')
                ->with('status', ['success' => 1, 'msg' => 'Credencial excluída']);
        }

        return response()->json([
            'success' => true,
            'credential_id' => $credentialId,
        ]);
    }

    /**
     * A credencial já foi usada? (cobrança emitida, webhook recebido ou retorno
     * CNAB processado). Filtra business_id explícito — não depende do scope.
     */
    private function temHistorico(int $businessId, int $credentialId): bool
    {
        foreach (['cobrancas', 'gateway_webhook_events', 'inter_webhook_log', 'cnab_retorno_uploads'] as $tabela) {
            $existe = DB::table($tabela)
                ->where('business_id', $businessId)
                ->where('payment_gateway_credential_id', $credentialId)
                ->exists();
            if ($existe) {
                return true;
            }
        }

        return false;
    }

    /**
     * GET /settings/payment-gateways/{credentialId}/history
     *
     * Trilha de auditoria read-only — agrega rows da `activity_log` (Spatie
     * ActivityLog) com subject_type=PaymentGatewayCredential + subject_id=$credentialId,
     * filtrado por business_id pra Tier 0 safety (ADR 0093).
     *
     * Shape espelha contrato Financeiro `auditTrail` pra reuso de componente UI:
     *   { entries: [{ id, when, when_iso, who, action, event, diff?: {field, from, to} }], total }
     *
     * LGPD/PCI: `config_json` (segredos) NÃO está em `logOnly` do model (linhas 50-58),
     * portanto NUNCA aparece em properties.old/attributes — diff só expõe gateway_key,
     * ambiente, ativo, nome_display, conta_bancaria_id, health_status, health_checked_at.
     *
     * Onda 4e.UI (gap P0 catalogado em estado-da-arte 2026-05-23 — nota 78/100 → 82+).
     */
    public function history(Request $request, int $credentialId): JsonResponse
    {
        $businessId = (int) $request->session()->get('user.business_id', $request->session()->get('business.id', 0));

        // Tier 0: credential precisa ser do business da sessão; senão 404
        $credential = PaymentGatewayCredential::query()
            ->where('business_id', $businessId)
            ->find($credentialId);

        if (! $credential) {
            return response()->json(['entries' => [], 'total' => 0], 404);
        }

        $rows = Activity::query()
            ->where('subject_type', PaymentGatewayCredential::class)
            ->where('subject_id', $credentialId)
            ->where('business_id', $businessId)
            ->with('causer:id,first_name,last_name,username')
            ->orderBy('created_at', 'desc')
            ->limit(50)
            ->get();

        $entries = $rows->map(function (Activity $a) {
            $causer = $a->causer;
            $who = $causer
                ? (trim(($causer->first_name ?? '').' '.($causer->last_name ?? '')) ?: ($causer->username ?? 'Sistema'))
                : 'Sistema';

            $action = match ($a->event) {
                'created' => 'criou',
                'updated' => 'editou',
                'deleted' => 'deletou',
                default => $a->description ?: ($a->event ?? 'alterou'),
            };

            $entry = [
                'id'       => $a->id,
                'when'     => $a->created_at?->locale('pt_BR')->isoFormat('DD/MM HH:mm'),
                'when_iso' => $a->created_at?->toIso8601String(),
                'who'      => $who,
                'action'   => $action,
                'event'    => $a->event,
            ];

            // Diff: Spatie LogsActivity grava ['old' => [...], 'attributes' => [...]]
            // quando logOnly + logOnlyDirty ativo (este model usa, line 50-58).
            $props = is_array($a->properties) ? $a->properties : ($a->properties?->toArray() ?? []);
            $old = $props['old'] ?? null;
            $new = $props['attributes'] ?? null;

            if (is_array($old) && is_array($new)) {
                foreach ($new as $field => $to) {
                    $from = $old[$field] ?? null;
                    if ($from !== $to) {
                        $entry['diff'] = [
                            'field' => $field,
                            'from'  => $from,
                            'to'    => $to,
                        ];
                        break; // primeiro campo alterado representa o evento na UI
                    }
                }
            }

            return $entry;
        });

        return response()->json([
            'entries' => $entries,
            'total'   => $entries->count(),
        ]);
    }

    /**
     * GET /settings/payment-gateways/{credentialId}/webhook-events
     *
     * Lista eventos de webhook recebidos pra esta credencial (últimos 50, DESC).
     *
     * Tier 0 (ADR 0093): credential precisa ser do business_id da sessão; eventos
     * herdam mesmo filtro via FK payment_gateway_credential_id + business_id explícito.
     *
     * Shape (espelha contract HistoryEntry pra reuso UI pattern):
     *   { events: [{ id, when, when_iso, evento, gateway_event_id, signature_valid,
     *                processed_at, error_message, cobranca_id }], total }
     *
     * LGPD/PCI: payload completo NÃO retorna (pode conter PII redacted-via-PiiRedactor
     * na hora de gravar, mas evita re-exposição). Só metadados.
     *
     * Onda 4e.UI #2 (gap P0 catalogado em estado-da-arte 2026-05-23) — fecha visibilidade
     * do `gateway_webhook_events` que já existia no DB desde Onda 2 mas nunca foi exposto.
     */
    public function webhookEvents(Request $request, int $credentialId): JsonResponse
    {
        $businessId = (int) $request->session()->get('user.business_id', $request->session()->get('business.id', 0));

        $credential = PaymentGatewayCredential::query()
            ->where('business_id', $businessId)
            ->find($credentialId);

        if (! $credential) {
            return response()->json(['events' => [], 'total' => 0], 404);
        }

        $rows = GatewayWebhookEvent::query()
            ->where('business_id', $businessId)
            ->where('payment_gateway_credential_id', $credentialId)
            ->orderByDesc('created_at')
            ->limit(50)
            ->get();

        $events = $rows->map(fn (GatewayWebhookEvent $e) => [
            'id'                => $e->id,
            'when'              => $e->created_at?->locale('pt_BR')->isoFormat('DD/MM HH:mm:ss'),
            'when_iso'          => $e->created_at?->toIso8601String(),
            'evento'            => $e->evento,
            'gateway_event_id'  => $e->gateway_event_id,
            'signature_valid'   => (bool) $e->signature_valid,
            'processed_at'      => $e->processed_at?->toIso8601String(),
            'error_message'     => $e->error_message,
            'cobranca_id'       => $e->cobranca_id,
        ]);

        return response()->json([
            'events' => $events,
            'total'  => $events->count(),
        ]);
    }

    /**
     * GET /settings/payment-gateways/{credentialId}/quota
     *
     * Quota tracking MVP — contagem de cobranças emitidas no mês corrente,
     * agrupada por `tipo` (boleto / pix_cob / pix_cobv / pix_recv / card).
     *
     * Gap P1 catalogado em auditoria 2026-05-23: Wagner só descobre que
     * estourou cota grátis do banco (Inter 250 boletos/mês, C6 200/2000)
     * quando vê tarifa cobrada. UI passa a mostrar "Cota usada: X" no
     * DrawerGateway tab Health.
     *
     * MVP: query agregada em `cobrancas` (sem contador persistido). OK até
     * ~10k cobranças/mês per credencial — índice
     * `(business_id, payment_gateway_credential_id)` em created_at via
     * `cobrancas_biz_status_venc` cobre prefix da query.
     *
     * Tier 0 (ADR 0093): credencial precisa ser do business_id da sessão;
     * count herda mesmo filtro via FK + business_id explícito (defense in
     * depth, mesmo com HasBusinessScope no model).
     *
     * Limite per driver (Inter 250 / C6 200|2000) NÃO é avaliado aqui —
     * UI mostra apenas total + breakdown; warning amber/rose fica em
     * follow-up (parse complexo de DRIVERS[*].pricing).
     *
     * Shape:
     *   {
     *     "month": "2026-05",
     *     "counts": {"boleto": 142, "pix_cob": 8, "card": 0},
     *     "total": 150,
     *     "gateway_key": "inter"
     *   }
     *
     * Onda 4e gap #3 — Refs: ADR 0170 + audit 2026-05-23.
     */
    public function quota(Request $request, int $credentialId): JsonResponse
    {
        $businessId = (int) $request->session()->get('user.business_id', $request->session()->get('business.id', 0));

        $credential = PaymentGatewayCredential::query()
            ->where('business_id', $businessId)
            ->find($credentialId);

        if (! $credential) {
            return response()->json([
                'month'       => CarbonImmutable::now()->format('Y-m'),
                'counts'      => [],
                'total'       => 0,
                'gateway_key' => null,
            ], 404);
        }

        $now = CarbonImmutable::now();

        $counts = Cobranca::query()
            ->where('business_id', $businessId)
            ->where('payment_gateway_credential_id', $credentialId)
            ->whereYear('created_at', $now->year)
            ->whereMonth('created_at', $now->month)
            ->selectRaw('tipo, COUNT(*) as total')
            ->groupBy('tipo')
            ->pluck('total', 'tipo')
            ->map(fn ($v) => (int) $v)
            ->toArray();

        return response()->json([
            'month'       => $now->format('Y-m'),
            'counts'      => $counts,
            'total'       => array_sum($counts),
            'gateway_key' => $credential->gateway_key,
        ]);
    }

    /**
     * Toggle ativo/inativo da credencial (Trust L3 — confirma front-end).
     */
    public function toggle(Request $request, int $credentialId): JsonResponse
    {
        $businessId = (int) $request->session()->get('user.business_id', $request->session()->get('business.id', 0));

        $cred = PaymentGatewayCredential::query()
            ->where('business_id', $businessId)
            ->findOrFail($credentialId);

        $cred->update(['ativo' => ! $cred->ativo]);

        return response()->json([
            'credential_id' => $cred->id,
            'ativo' => $cred->ativo,
        ]);
    }

    /**
     * Lista contas destino do wizard (step 3).
     *
     * Wagner 2026-05-19 — fix bug crítico: id retornado DEVE ser `account_id`
     * (FK pra `accounts` UPOS), NÃO `fin_contas_bancarias.id`. PaymentGatewayCredential.conta_bancaria_id
     * aponta pra `accounts.id`. Mismatch anterior causou credencial id=1 ser
     * vinculada a Account 12 (CAIXA) quando Wagner escolheu fcb_id=12 (que
     * apontava pra Account 19 - BANCO INTER CNPJ NOVO).
     *
     * @return array<int, array<string, mixed>>
     */
    private function listarContasDestino(int $businessId): array
    {
        return ContaBancaria::query()
            ->where('business_id', $businessId)
            ->whereNull('deleted_at')
            ->with('account:id,name')
            ->orderBy('id')
            ->get()
            ->map(fn (ContaBancaria $c) => [
                'id' => (int) $c->account_id, // FK pra accounts.id (NÃO fcb.id)
                'name' => $c->account?->name ?? '(sem nome)',
                'agencia' => $c->agencia ?? null,
                'conta' => $c->conta ?? null,
                'banco' => $c->banco_codigo,
                // fcb_id exposto pra possíveis usos futuros (atualmente não usado pelo wizard)
                'fcb_id' => (int) $c->id,
            ])
            ->all();
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function listarGateways(int $businessId): array
    {
        return PaymentGatewayCredential::query()
            ->where('business_id', $businessId)
            ->orderByDesc('ativo')
            ->orderBy('gateway_key')
            ->get()
            ->map(fn (PaymentGatewayCredential $c) => [
                'id' => $c->id,
                'driver' => $c->gateway_key,
                'nome' => $c->nome_display ?: $c->gateway_key,
                'ambiente' => $c->ambiente,
                'ativo' => (bool) $c->ativo,
                'account_id' => $c->conta_bancaria_id,
                'last_check' => $c->health_checked_at?->toIso8601String(),
                'health' => $c->health_status ?? 'ok',
                'latencia' => null,
                'created_at' => $c->created_at?->toDateString(),
                'warn' => $this->warnFor($c),
                'webhook' => EnderecoWebhook::para($c),
            ])
            ->all();
    }

    /**
     * @return array<string, mixed>
     */
    private function kpis(int $businessId): array
    {
        $ativos = PaymentGatewayCredential::query()
            ->where('business_id', $businessId)
            ->where('ativo', true)
            ->count();
        $total = PaymentGatewayCredential::query()
            ->where('business_id', $businessId)
            ->count();
        $fail = PaymentGatewayCredential::query()
            ->where('business_id', $businessId)
            ->where('ativo', true)
            ->where('health_status', '!=', 'ok')
            ->count();
        $cobsHoje = Cobranca::query()
            ->where('business_id', $businessId)
            ->whereDate('created_at', CarbonImmutable::today())
            ->count();

        return [
            'ativos' => $ativos,
            'total' => $total,
            'fail' => $fail,
            'cobs_hoje' => $cobsHoje,
        ];
    }

    private function warnFor(PaymentGatewayCredential $c): ?string
    {
        // Driver legacy = warn
        if ($c->gateway_key === 'pesapal') {
            return 'Deprecated — migrar pra Asaas (BR nativo + 3DS)';
        }
        // mTLS expira em ≤30d (heurística simples — config_json poderia ter expira_em real)
        // Não implementado por enquanto.

        return null;
    }
}
