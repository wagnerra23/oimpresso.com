<?php

declare(strict_types=1);

namespace Modules\Fiscal\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Modules\Fiscal\Mail\CertificadoVencendoMail;
use App\Scopes\ScopeByBusiness;
use Modules\NfeBrasil\Models\NfeCertificado;
use Modules\NfeBrasil\Models\NfeCertificadoDaLoja;

/**
 * US-FISCAL-022 (cap #13 CAPTERRA-INVENTARIO Fiscal 2026-07-03) — Health-check
 * proativo do certificado A1 por business.
 *
 * O mercado (todos middlewares + Bling/Omie) alerta vencimento de cert; o oimpresso
 * só exibia validade estática no ConfigController. Este comando fecha o gap: roda
 * diariamente (cron 06:30 BRT em app/Console/Kernel.php), calcula dias-a-vencer por
 * business com cert A1 ativo, e — quando ≤ `fiscal.cert_health_check_alert_days` (padrão 30) dias — cria/atualiza um evento em
 * `mcp_alertas_eventos` (ADR 0055), escopado ao business (multi-tenant ADR 0093).
 *
 * Distinção de tabelas (ver migration create_mcp_alertas_eventos_table):
 *   - `mcp_alertas`         = regras/config (kind enum fixo, sem "cert")
 *   - `mcp_alertas_eventos` = instâncias disparadas (é aqui que escrevemos)
 *
 * Dedup por business+cert via `chave_idempotencia` UNIQUE — SEM data no hash, então
 * o alerta NÃO é reemitido todo dia: a 1ª execução insere, as seguintes só atualizam
 * o payload (dias/severidade) mantendo o `status` (respeita ack do usuário). Cert
 * renovado gera uuid novo → chave nova → alerta novo (comportamento desejado).
 *
 * Convenção `--detail` em vez de `--verbose` (.claude/rules/commands.md — Symfony
 * reserva --verbose).
 *
 * Uso:
 *   php artisan fiscal:cert-health-check            # apura + persiste alertas
 *   php artisan fiscal:cert-health-check --dry-run  # apura, NADA persiste
 *   php artisan fiscal:cert-health-check --json      # output machine-readable
 *   php artisan fiscal:cert-health-check --detail    # lista cert-a-cert
 */
class CertHealthCheckCommand extends Command
{
    /**
     * Limiar padrão de dias-a-vencer, usado quando `fiscal.cert_health_check_alert_days`
     * não está definido. Até 2026-11-05 o comando usava só este número e ignorava a
     * config (D13 da auditoria do Fiscal) — quem mudava FISCAL_CERT_HEALTH_ALERT_DAYS
     * não mudava nada.
     */
    private const LIMIAR_DIAS_PADRAO = 30;

    protected $signature = 'fiscal:cert-health-check
                            {--dry-run : Apura mas NÃO persiste alertas}
                            {--json : Output JSON machine-readable em vez de tabela}
                            {--detail : Lista cert-a-cert (substitui --verbose por convenção Symfony)}';

    protected $description = 'US-FISCAL-022 — Health-check do certificado A1: alerta vencimento dentro de fiscal.cert_health_check_alert_days (padrão 30d) em mcp_alertas_eventos (dedup por business+cert)';

    public function handle(): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $limiar = $this->limiarDias();

        // SUPERADMIN: cron cross-business — itera certs A1 ativos de TODOS os tenants.
        // Dropa apenas o ScopeByBusiness (mantém SoftDeletes ativo). Cada alerta
        // resultante é escopado ao business_id do próprio cert (ADR 0093).
        $certs = NfeCertificado::query()
            ->withoutGlobalScope(ScopeByBusiness::class)
            ->where('ativo', true)
            ->whereNotNull('valido_ate')
            ->get()
            // R-NFE-053: o da loja emissora vence igual, e ninguém mais avisa.
            ->concat(NfeCertificadoDaLoja::query()->withoutGlobalScope(ScopeByBusiness::class)->where('ativo', true)->get());

        $stats = [
            'certs_ativos'      => $certs->count(),
            'limiar_dias'       => $limiar,
            'vencendo'          => 0, // dias <= limiar (inclui vencidos)
            'alertas_criados'   => 0,
            'alertas_atualizados' => 0,
            'emails_enviados'   => 0,
            'dry_run'           => $dryRun,
        ];

        $detalhes = [];

        foreach ($certs as $cert) {
            $dias = $cert->diasAteVencimento();

            $detalhes[] = [
                'business_id' => (int) $cert->business_id,
                'uuid'        => $cert->uuid,
                'valido_ate'  => $cert->valido_ate?->format('Y-m-d'),
                'dias'        => $dias,
                'alertavel'   => $dias <= $limiar,
            ];

            if ($dias > $limiar) {
                continue;
            }

            $stats['vencendo']++;

            if ($dryRun) {
                continue;
            }

            if ($this->persistirAlerta($cert, $dias, $limiar) === 'inserido') {
                $stats['alertas_criados']++;
            } else {
                $stats['alertas_atualizados']++;
            }

            if ((bool) config('fiscal.cert_aviso_email', false) && $this->avisarDono($cert, $dias)) {
                $stats['emails_enviados']++;
            }
        }

        // Log estruturado (auditável pós-cron).
        Log::info('fiscal:cert-health-check', $stats);

        $this->render($stats, $detalhes);

        return self::SUCCESS;
    }

    /**
     * Cria ou atualiza o evento de alerta em `mcp_alertas_eventos`, escopado ao
     * business do cert. Retorna 'inserido' ou 'atualizado'.
     */
    private function persistirAlerta(NfeCertificado $cert, int $dias, int $limiar): string
    {
        $businessId = (int) $cert->business_id;
        // Ref estável do cert: uuid (sempre presente em cert criado via
        // CertificadoService); fallback pra PK protege cert legado com uuid vazio.
        $certRef = $cert->uuid ?: ('id' . $cert->getKey());
        $cnpjTitular = $cert->cnpj_titular ?: '—';
        $chave = "cert_a1_vencimento:{$businessId}:{$certRef}";
        $severidade = $this->severidade($dias);
        $agora = now();

        $titulo = $dias < 0
            ? "Certificado A1 VENCIDO há " . abs($dias) . 'd — emissão fiscal bloqueada'
            : "Certificado A1 vence em {$dias}d — renovar antes do vencimento";

        $validoAteBr = $cert->valido_ate?->format('d/m/Y') ?? '—';
        $descricao = "O certificado digital A1 (CNPJ {$cnpjTitular}) do business {$businessId} "
            . "tem validade até {$validoAteBr} (dias-a-vencer: {$dias}). "
            . 'Sem cert válido a emissão de NF-e/NFC-e/NFS-e é bloqueada pela SEFAZ.';

        $metadata = json_encode([
            'cert_uuid'    => $cert->uuid,
            'cnpj_titular' => $cnpjTitular,
            'valido_ate'   => $cert->valido_ate?->toIso8601String(),
            'dias'         => $dias,
            'limiar_dias'  => $limiar,
            'origem'       => 'fiscal:cert-health-check',
        ], JSON_UNESCAPED_UNICODE);

        $existente = DB::table('mcp_alertas_eventos')
            ->where('chave_idempotencia', $chave)
            ->first();

        if ($existente !== null) {
            // A faixa já avisada por e-mail sobrevive à atualização do payload.
            $anterior = json_decode((string) $existente->metadata, true);
            if (is_array($anterior) && isset($anterior['faixa_avisada'])) {
                $novo = json_decode($metadata, true);
                $novo['faixa_avisada'] = $anterior['faixa_avisada'];
                $metadata = json_encode($novo, JSON_UNESCAPED_UNICODE);
            }

            // Atualiza payload (dias/severidade mudam ao longo do tempo) sem
            // reabrir/mexer no status — respeita ack do usuário.
            DB::table('mcp_alertas_eventos')
                ->where('id', $existente->id)
                ->update([
                    'severidade' => $severidade,
                    'titulo'     => $titulo,
                    'descricao'  => $descricao,
                    'metadata'   => $metadata,
                    'updated_at' => $agora,
                ]);

            return 'atualizado';
        }

        DB::table('mcp_alertas_eventos')->insert([
            'user_id'            => null,
            'business_id'        => $businessId,
            'tipo'               => 'cert_a1_vencimento',
            'severidade'         => $severidade,
            'titulo'             => $titulo,
            'descricao'          => $descricao,
            'chave_idempotencia' => $chave,
            'metadata'           => $metadata,
            'status'             => 'aberto',
            'criado_em'          => $agora,
            'created_at'         => $agora,
            'updated_at'         => $agora,
        ]);

        return 'inserido';
    }

    /**
     * Faixa de aviso por e-mail: o dono recebe um e-mail ao entrar em cada faixa, não todo dia.
     * Null = fora das faixas (ex.: 45 dias com limiar 60).
     */
    public static function faixaDeAviso(int $dias): ?string
    {
        return match (true) {
            $dias < 0   => 'vencido',
            $dias <= 1  => '1',
            $dias <= 7  => '7',
            $dias <= 15 => '15',
            $dias <= 30 => '30',
            default     => null,
        };
    }

    /**
     * Manda o e-mail ao dono da empresa do certificado quando o certificado entrou numa faixa
     * nova; grava a faixa no próprio evento de alerta (dedup). Tier 0: o destinatário é o
     * dono do business do certificado, lido pelo business_id do certificado.
     */
    private function avisarDono(NfeCertificado $cert, int $dias): bool
    {
        $faixa = self::faixaDeAviso($dias);
        if ($faixa === null) {
            return false;
        }

        $businessId = (int) $cert->business_id;
        $certRef = $cert->uuid ?: ('id' . $cert->getKey());
        $chave = "cert_a1_vencimento:{$businessId}:{$certRef}";
        $evento = DB::table('mcp_alertas_eventos')->where('chave_idempotencia', $chave)->first();
        if ($evento === null) {
            return false;
        }
        $metadata = json_decode((string) $evento->metadata, true) ?: [];
        if (($metadata['faixa_avisada'] ?? null) === $faixa) {
            return false;
        }

        $empresa = DB::table('business')->where('id', $businessId)->first(['name', 'owner_id']);
        $email = $empresa?->owner_id
            ? DB::table('users')->where('id', $empresa->owner_id)->where('business_id', $businessId)->value('email')
            : null;
        if (! is_string($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            Log::info('fiscal:cert-health-check.sem_email_do_dono', ['business_id' => $businessId]);

            return false;
        }

        try {
            Mail::to($email)->send(new CertificadoVencendoMail(
                empresa: (string) $empresa->name,
                certUuid: (string) $certRef,
                validoAte: $cert->valido_ate?->format('d/m/Y') ?? '—',
                dias: $dias,
                linkConfig: url('/fiscal/config'),
            ));
        } catch (\Throwable $e) {
            Log::warning('fiscal:cert-health-check.email_falhou', ['business_id' => $businessId, 'erro' => $e->getMessage()]);

            return false;
        }

        $metadata['faixa_avisada'] = $faixa;
        DB::table('mcp_alertas_eventos')->where('id', $evento->id)
            ->update(['metadata' => json_encode($metadata, JSON_UNESCAPED_UNICODE), 'updated_at' => now()]);

        return true;
    }

    /**
     * Limiar de dias-a-vencer que dispara alerta: `fiscal.cert_health_check_alert_days`.
     * Valor vazio ou não numérico (ex.: `FISCAL_CERT_HEALTH_ALERT_DAYS=` no .env) cai no
     * padrão — virar 0 calaria todo alerta de "vence em breve" sem ninguém notar.
     */
    private function limiarDias(): int
    {
        $valor = config('fiscal.cert_health_check_alert_days');

        return is_numeric($valor) ? max(0, (int) $valor) : self::LIMIAR_DIAS_PADRAO;
    }

    /** Escala a severidade conforme a proximidade do vencimento. */
    private function severidade(int $dias): string
    {
        return match (true) {
            $dias < 0   => 'critical', // já vencido
            $dias <= 7  => 'high',
            default     => 'medium',   // 8..limiar
        };
    }

    /** @param array<int, array<string, mixed>> $detalhes */
    private function render(array $stats, array $detalhes): void
    {
        if ($this->option('json')) {
            $this->line(json_encode([
                'checked_at' => now()->toIso8601String(),
                'stats'      => $stats,
                'detalhes'   => $this->option('detail') ? $detalhes : null,
            ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            return;
        }

        $this->info('═══ Health-check Certificado A1 ═══');
        $this->line("Certs ativos:        {$stats['certs_ativos']}");
        $this->line("Vencendo (≤{$stats['limiar_dias']}d):     {$stats['vencendo']}");

        if ($stats['dry_run']) {
            $this->warn('DRY-RUN — nenhum alerta persistido.');
        } else {
            $this->line("Alertas criados:     {$stats['alertas_criados']}");
            $this->line("Alertas atualizados: {$stats['alertas_atualizados']}");
        }

        if ($this->option('detail')) {
            $this->line('');
            $this->info('--- Certificados ---');
            foreach ($detalhes as $d) {
                $flag = $d['alertavel'] ? '⚠️ ' : '   ';
                $this->line(sprintf(
                    '  %sbiz=%d  vence=%s  dias=%d',
                    $flag,
                    $d['business_id'],
                    $d['valido_ate'] ?? '—',
                    $d['dias'],
                ));
            }
        }
    }
}
