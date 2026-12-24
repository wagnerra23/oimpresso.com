<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Services\InvoiceGeneratorService;
use Modules\RecurringBilling\Support\CicloDaAssinatura;

/**
 * `rb:conferir-assinaturas` — lista, SÓ LENDO, as assinaturas que uma pessoa precisa olhar antes de ligar
 * chaves: (a) a tela mostra um valor ou ciclo e a fatura sai com o do plano; (b) pausada com vencimento
 * que já passou. Mostra só ids e valores, sem nome de cliente. Não grava nada.
 */
class ConferirAssinaturasCommand extends Command
{
    protected $signature = 'rb:conferir-assinaturas {--business= : a empresa (obrigatório)}';

    protected $description = 'Lista, só lendo, assinaturas com valor diferente do plano e pausadas já vencidas.';

    public function handle(): int
    {
        $biz = (int) $this->option('business');
        if ($biz <= 0) {
            $this->error('Informe --business=ID.');

            return self::FAILURE;
        }

        // SUPERADMIN: CLI sem sessão; a empresa pedida filtra a busca.
        $assinaturas = Subscription::withoutGlobalScopes()->where('business_id', $biz)->whereNull('deleted_at')
            ->whereIn('status', ['active', 'trialing', 'past_due', 'paused'])
            ->with(['plan' => fn ($q) => $q->withoutGlobalScopes()->where('business_id', $biz)])
            ->orderBy('id')->get();

        $divergem = [];
        $paradas = [];
        foreach ($assinaturas as $s) {
            if ($s->plan !== null) {
                [$valor, $ciclo] = InvoiceGeneratorService::efetivo($s);
                $doPlano = round((float) $s->plan->getAttribute('valor'), 2);
                $cicloDoPlano = (string) $s->plan->getAttribute('ciclo');
                if (abs($valor - $doPlano) > 0.001 || $ciclo !== $cicloDoPlano) {
                    $divergem[] = [$s->id, $s->status, self::reais($doPlano), CicloDaAssinatura::daTela($cicloDoPlano), self::reais($valor), CicloDaAssinatura::daTela($ciclo)];
                }
            }
            $vence = $s->next_due_date?->toDateString();
            if ($s->status === 'paused' && $vence !== null && $vence < Carbon::today()->toDateString()) {
                $paradas[] = [$s->id, $vence, CicloDaAssinatura::primeiroDeHojeEmDiante(Carbon::parse($vence), CicloDaAssinatura::de($s), Carbon::today())->toDateString()];
            }
        }

        $this->info(sprintf('Empresa %d: %d assinatura(s) lida(s). Nada foi gravado.', $biz, $assinaturas->count()));
        $this->line(sprintf('%d com valor ou ciclo diferente do plano (a fatura sai pelo plano):', count($divergem)));
        if ($divergem !== []) {
            $this->table(['assinatura', 'status', 'valor do plano', 'ciclo do plano', 'valor da tela', 'ciclo da tela'], $divergem);
        }
        $this->line(sprintf('%d pausada(s) com vencimento que já passou:', count($paradas)));
        if ($paradas !== []) {
            $this->table(['assinatura', 'vencimento parado', 'próximo ao reativar'], $paradas);
        }

        return self::SUCCESS;
    }

    private static function reais(float $valor): string
    {
        return number_format($valor, 2, ',', '.');
    }
}
