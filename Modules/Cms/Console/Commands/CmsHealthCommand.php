<?php

declare(strict_types=1);

namespace Modules\Cms\Console\Commands;

use App\Util\OtelHelper;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Modules\Cms\Entities\CmsPage;
use Modules\Cms\Entities\CmsSiteDetail;
use Modules\Jana\Services\TaskRegistry\HitlEscalationService;

/**
 * Conferência diária do site público (módulo Cms).
 *
 * Checks (cada um reprova com a base migrada, que é o estado real de produção):
 *   - home_published:    existe página `type=page`, `layout=home` ligada
 *   - lead_recipient:    `notifiable_email` preenchido, válido e diferente do valor de fábrica
 *                        (sem isso o contato do site se perde: ele só sai por e-mail)
 *   - last_update_age:   última edição há até 365 dias
 *
 * As tabelas `cms_*` são globais (sem `business_id`): o comando não tem opção de empresa.
 *
 * Com `--notify`, a falha vira UMA task `blocked` para o dono em `mcp_tasks`, o canal que o brief
 * lê, pelo `HitlEscalationService` do Jana. Só o log não serve de aviso: ninguém o lê
 * (proibicoes.md §5 2026-08-08). A chave é fixa, então a mesma falha amanhã atualiza a mesma task.
 *
 * Uso:
 *   php artisan cms:health
 *   php artisan cms:health --detail (uma linha por check)
 *   php artisan cms:health --notify (avisa no brief se algo falhou)
 */
class CmsHealthCommand extends Command
{
    /** Valor semeado por 2022_09_16_130337_create_default_data_for_cms. */
    public const EMAIL_DE_FABRICA = 'notifyme@example.com';

    public const CHAVE_HITL = 'CMS-HEALTH';

    protected $signature = 'cms:health
                            {--detail : Uma linha por check}
                            {--notify : Abre task no brief se algo falhou}';

    protected $description = 'Conferência diária do site público (home no ar, destinatário dos contatos, idade do conteúdo)';

    public function handle(): int
    {
        return OtelHelper::spanBiz('cms.health.run', function () {
            return $this->runChecks();
        }, ['detail' => (bool) $this->option('detail')]);
    }

    private function runChecks(): int
    {
        $checks = [
            'home_published' => $this->checkHomePublished(),
            'lead_recipient' => $this->checkLeadRecipient(),
            'last_update_age' => $this->checkLastUpdateAge(),
        ];

        $issues = collect($checks)->filter(fn ($result) => $result['ok'] === false);
        $allOk = $issues->isEmpty();

        Log::info('cms:health', ['ok' => $allOk, 'checks' => $checks]);

        if ($this->option('detail')) {
            foreach ($checks as $name => $result) {
                $icon = $result['ok'] ? 'OK' : 'FAIL';
                $this->line("[{$icon}] {$name}: {$result['message']}");
            }
        }

        if ($this->option('notify') && ! $allOk) {
            $this->avisar($issues->map(fn ($r, $name) => "- {$name}: {$r['message']}")->implode("\n"));
        }

        return $allOk ? self::SUCCESS : self::FAILURE;
    }

    /** Nunca derruba a conferência: se o aviso falhar, fica o erro no log e o exit 1. */
    private function avisar(string $falhas): void
    {
        Log::error('cms:health ALERT', ['falhas' => $falhas]);

        if (! class_exists(HitlEscalationService::class)) {
            return;
        }

        try {
            app(HitlEscalationService::class)->escalar(
                chave: self::CHAVE_HITL,
                titulo: 'Site público: a conferência diária do Cms falhou',
                descricao: "O `cms:health` reprovou:\n{$falhas}\n\n"
                    ."Onde corrigir: /cms/cms-page (páginas) e /cms/site-details (e-mail que recebe os contatos).\n\n"
                    .'Fechar esta task (done/cancelled) silencia o aviso.',
                modulo: 'Cms',
                prioridade: 'p2',
                origem: 'cms:health',
            );
        } catch (\Throwable $e) {
            Log::error('cms.health.aviso_nao_escalado', ['erro' => $e->getMessage()]);
        }
    }

    /** A home (`layout=home`) está publicada. Outra página ligada não compensa a home desligada. */
    private function checkHomePublished(): array
    {
        try {
            $ok = CmsPage::where('type', 'page')->where('layout', 'home')->where('is_enabled', 1)->exists();
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'erro consultando cms_pages: '.substr($e->getMessage(), 0, 80)];
        }

        return ['ok' => $ok, 'message' => $ok ? 'home publicada' : 'nenhuma página com layout home publicada'];
    }

    /** Quem recebe os contatos do site. A mensagem nunca traz o endereço (LGPD). */
    private function checkLeadRecipient(): array
    {
        try {
            $email = CmsSiteDetail::getValue('notifiable_email');
        } catch (\Throwable $e) {
            return ['ok' => false, 'message' => 'erro lendo notifiable_email: '.substr($e->getMessage(), 0, 80)];
        }

        $email = is_string($email) ? trim($email) : '';

        $problema = match (true) {
            $email === '' => 'notifiable_email vazio: os contatos do site se perdem',
            strcasecmp($email, self::EMAIL_DE_FABRICA) === 0 => 'notifiable_email ainda é o valor de fábrica: os contatos do site se perdem',
            filter_var($email, FILTER_VALIDATE_EMAIL) === false => 'notifiable_email não é um e-mail válido',
            default => null,
        };

        return ['ok' => $problema === null, 'message' => $problema ?? 'destinatário dos contatos configurado'];
    }

    /**
     * Idade do último update — alerta se > 365 dias (site abandonado).
     */
    private function checkLastUpdateAge(): array
    {
        try {
            $last = CmsPage::orderByDesc('updated_at')->value('updated_at');
        } catch (\Throwable $e) {
            return [
                'ok' => false,
                'message' => 'erro lendo updated_at: '.substr($e->getMessage(), 0, 80),
            ];
        }

        if (! $last) {
            return ['ok' => true, 'message' => 'sem páginas pra medir idade (skip)'];
        }

        $days = (int) $last->diffInDays(now());
        $ok = $days <= 365;

        return [
            'ok' => $ok,
            'message' => $ok
                ? "última edição há {$days} dias"
                : "última edição há {$days} dias (>365 — site abandonado?)",
            'days' => $days,
        ];
    }
}
