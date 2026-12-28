<?php

namespace App\Observers;

use App\Business;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Activity;

/**
 * US-AUDIT-006 — resolve causer_kind + agent_run_id antes de gravar Activity.
 *
 * Detecta contexto e popula a coluna causer_kind ENUM (adicionada em
 * 2026_05_10_160000_add_causer_kind_and_revert_to_activity_log) com:
 *
 *   - 'agent'  : acao veio de tool MCP / Jana Agent. Detecta via container
 *                binding `jana.agent_run_id` (Modules/Copiloto/Ai/Agents/*
 *                bind o ID do run atual antes de chamar tools que mexem em
 *                Models). agent_run_id e populado tambem.
 *   - 'system' : runningInConsole() — comando Artisan / cron / queue worker
 *                rodando sem request HTTP (ex: arquivos:health-check daily).
 *   - 'api'    : request veio em rota /api/* (clientes terceiros via Passport).
 *   - 'user'   : default — request HTTP web autenticado por usuario humano.
 *
 * Refs: ADR 0127 §princípio 3 (causer dual), ADR 0093 multi-tenant Tier 0.
 *
 * Defensive: se Activity ja tem causer_kind setado (consumer override), respeita.
 *
 * TAMBEM resolve o business_id (Tier 0, ADR 0093) — este observer e o unico ponto
 * por onde TODA linha de activity_log passa (trait LogsActivity, helper activity(),
 * Util::activityLog, Activity::create). Medido 2026-10-01: o trait LogsActivity
 * nao setava business_id NUNCA (Contact/Transaction/Product... gravavam NULL e
 * sumiam da tela /auditoria, que filtra por business_id), e o Util::activityLog
 * usava a SESSAO antes do registro — superadmin com sessao do negocio A editando
 * registro do negocio B gravava o log no tenant A. Regra: o tenant do log e o do
 * REGISTRO auditado (subject). Sem subject com tenant, mantem o que o chamador
 * setou (nunca inventa a partir da sessao aqui).
 */
class ActivityCauserKindObserver
{
    public function saving(Activity $activity): void
    {
        $this->resolverBusinessId($activity);
        $this->resolverCauserKind($activity);
        $this->anotarQuemOpera($activity);
    }

    /**
     * Suporte trabalhando na conta de um usuário do cliente: a linha fica com o usuário em `causer` e com o
     * nome de quem fez de verdade em `properties.feito_por`. Só na criação: a trilha não muda depois.
     */
    private function anotarQuemOpera(Activity $activity): void
    {
        if ($activity->exists || ! request()->hasSession()) {
            return;
        }
        $quem = self::quemOpera((int) $activity->getAttribute('causer_id'));
        if ($quem === null) {
            return;
        }
        $propriedades = collect($activity->getAttribute('properties'));
        if (! $propriedades->has('feito_por')) {
            $activity->setAttribute('properties', $propriedades->put('feito_por', $quem));
        }
    }

    /**
     * Quem está de verdade na conta aberta agora, quando não é a própria pessoa.
     *
     * @return array{id: int, nome: string}|null
     */
    public static function quemOpera(int $contaId): ?array
    {
        $quem = (int) (session('acesso_plataforma_por') ?: session('previous_user_id'));

        return $quem <= 0 || $quem === $contaId ? null : ['id' => $quem, 'nome' => (string) (session('previous_username') ?: 'suporte')];
    }

    /** Nome de quem operou a conta, quando não foi o próprio usuário. */
    public static function feitoPor(Activity $activity): ?string
    {
        $f = collect($activity->getAttribute('properties'))->get('feito_por');

        return is_array($f) && ! empty($f['id']) ? (string) ($f['nome'] ?? 'suporte') : null;
    }

    /**
     * business_id do REGISTRO auditado. Vence qualquer valor setado pelo chamador:
     * o subject e a verdade do tenant; sessao/causer podem ser de outro negocio.
     */
    private function resolverBusinessId(Activity $activity): void
    {
        // Log SEM subject (activity('x')->withProperties([...])->log(), sem performedOn):
        // não há registro auditado para ancorar o tenant. Vale o que o CHAMADOR declarou —
        // a coluna, se ele setou; senão o `business_id` que ele pôs em properties. Nunca a
        // sessão daqui. Medido 2026-10-01: 7 chamadores (NfeBrasil Certificado ×3,
        // Tributacao, ConfigDefault, ImportRegras; JanaAuditService) punham o tenant só em
        // properties, e 100% dos logs `nfe.certificado` saíram com business_id NULL.
        if (empty($activity->getAttribute('subject_type'))) {
            $this->resolverBusinessIdSemSubject($activity);

            return;
        }

        try {
            $subject = $activity->getRelationValue('subject'); // performedOn() já deixa carregada
        } catch (\Throwable $e) {
            return; // subject_type de classe que não existe mais: mantém o do chamador
        }

        // Log da PLATAFORMA (ex.: licenças do Officeimpresso — [W] 2026-10-01: "as
        // licenças são minhas, eu controlo as máquinas dos clientes, eles não precisam
        // ver isso"): nunca recebe tenant de cliente, nem o que o chamador mandou.
        $plataforma = self::ehLogDaPlataforma($subject);
        $doSubject = $plataforma ? null : self::businessIdDoSubject($subject);
        if ($doSubject === null && ! $plataforma) {
            return;
        }

        // Schema mínimo (sqlite das lanes Unit) pode não ter a coluna: setar o atributo
        // faria o INSERT morrer com "no column named business_id" (medido 2026-10-01,
        // 214 falhas no PR #8384). Mesmo padrão defensivo do causer_kind abaixo.
        try {
            $temColuna = \Schema::hasColumn('activity_log', 'business_id');
        } catch (\Throwable $e) {
            return;
        }
        if ($temColuna) {
            $activity->setAttribute('business_id', $doSubject);
        }
    }

    private function resolverBusinessIdSemSubject(Activity $activity): void
    {
        if (! empty($activity->getAttribute('business_id'))) {
            return; // o chamador já setou a coluna (ex.: Financeiro, Ponto)
        }

        $declarado = self::businessIdDeclarado($activity->getAttribute('properties'));
        if ($declarado === null) {
            return;
        }

        try {
            $temColuna = \Schema::hasColumn('activity_log', 'business_id');
        } catch (\Throwable $e) {
            return;
        }
        if ($temColuna) {
            $activity->setAttribute('business_id', $declarado);
        }
    }

    /** `business_id` inteiro positivo dentro de properties (Collection, array ou JSON). */
    public static function businessIdDeclarado($properties): ?int
    {
        if (is_string($properties)) {
            $properties = json_decode($properties, true);
        }
        if ($properties instanceof \Illuminate\Support\Collection) {
            $properties = $properties->all();
        }
        if (! is_array($properties)) {
            return null;
        }

        $v = $properties['business_id'] ?? null;
        if (is_int($v) || (is_string($v) && ctype_digit($v))) {
            return (int) $v > 0 ? (int) $v : null;
        }

        return null;
    }

    /**
     * Logs da PLATAFORMA — dado do operador, não do negócio-cliente: ficam SEM business_id
     * (fora da /auditoria de qualquer cliente). [W] 2026-10-01: "as licenças são minhas, eu
     * controlo as máquinas dos clientes. eles não precisam ver isso".
     *
     * A lista mora AQUI, e não como marcador nos models, porque LicencaLog/Licenca_Computador
     * são grandfathered sem escopo de tenant: tocá-los acorda a dívida no gate
     * MultiTenantScopeArchitectureTest (medido no 1º push do PR #8410), e dar escopo a eles
     * muda as telas de superadmin e a API do Connector — outro assunto.
     */
    public const LOGS_DA_PLATAFORMA = [
        'Modules\Officeimpresso\Entities\LicencaLog',
        'Modules\Officeimpresso\Entities\Licenca_Computador',
    ];

    /** Aceita instância ou FQCN. Também honra `const AUDITORIA_LOG_DA_PLATAFORMA = true` no model. */
    public static function ehLogDaPlataforma($subject): bool
    {
        $classe = is_object($subject) ? get_class($subject) : (string) $subject;
        if ($classe === '') {
            return false;
        }

        return in_array(ltrim($classe, '\\'), self::LOGS_DA_PLATAFORMA, true)
            || (defined($classe.'::AUDITORIA_LOG_DA_PLATAFORMA') && constant($classe.'::AUDITORIA_LOG_DA_PLATAFORMA') === true);
    }

    /**
     * Tenant de um registro: Business -> o proprio id; coluna business_id; ou,
     * sem a coluna, o business_id da Transaction-pai (SellLine, PurchaseLine...).
     * Null quando o registro nao carrega tenant.
     */
    public static function businessIdDoSubject($subject): ?int
    {
        if (! $subject instanceof Model) {
            return null;
        }

        if ($subject instanceof Business) {
            return $subject->getKey() ? (int) $subject->getKey() : null;
        }

        $direto = $subject->getAttribute('business_id');
        if (! empty($direto)) {
            return (int) $direto;
        }

        if (method_exists($subject, 'transaction')) {
            if ($subject->transaction() instanceof BelongsTo) {
                $pai = $subject->getRelationValue('transaction');
                if ($pai instanceof Model && ! empty($pai->getAttribute('business_id'))) {
                    return (int) $pai->getAttribute('business_id');
                }
            }
        }

        return null;
    }

    private function resolverCauserKind(Activity $activity): void
    {
        // Respeita override explicito do consumer (ex: testes setando manualmente)
        if (! empty($activity->causer_kind)) {
            return;
        }

        // Migration US-AUDIT-005 ainda nao aplicada? Sai silenciosamente.
        // (defensivo pra dev environment com schema desatualizado — nao quebra
        // o flow de logging do Spatie)
        try {
            $hasColumn = \Schema::hasColumn('activity_log', 'causer_kind');
        } catch (\Throwable $e) {
            return;
        }
        if (! $hasColumn) {
            return;
        }

        // Prioridade 1: tool MCP / Jana Agent
        if (app()->bound('jana.agent_run_id')) {
            $activity->causer_kind = 'agent';
            $activity->agent_run_id = app('jana.agent_run_id');

            return;
        }

        // Prioridade 2: console (Artisan / cron / queue worker)
        // (excluindo testing pra nao mascarar testes web simulando user)
        if (app()->runningInConsole() && ! app()->runningUnitTests()) {
            $activity->causer_kind = 'system';

            return;
        }

        // Prioridade 3: API publica (Passport / token-based)
        if (request()->is('api/*')) {
            $activity->causer_kind = 'api';

            return;
        }

        // Default: web request usuario humano autenticado
        $activity->causer_kind = 'user';
    }
}
