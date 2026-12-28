<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Services\InvoiceGeneratorService;
use Modules\RecurringBilling\Support\CicloDaAssinatura;
use Modules\RecurringBilling\Support\DiaDoVencimento;

/**
 * `rb:conferir-assinaturas` — lista, SÓ LENDO, as assinaturas que uma pessoa precisa olhar antes de ligar
 * chaves: (a) a tela mostra um valor ou ciclo e a fatura sai com o do plano; (b) pausada com vencimento
 * que já passou, e as que têm data de volta vencida (RB_RETOMAR_PAUSADAS_BIZ as reativaria); (c) o
 * vencimento que perdeu o dia 29, 30 ou 31 num mês curto e volta a ele na próxima fatura. Mostra só ids e valores, sem nome de cliente. Não grava nada.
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
        $voltam = [];
        $voltamAoDia = [];
        $emDias = [];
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
            if (($dias = CicloDaAssinatura::diasDoPlano($s)) !== null && CicloDaAssinatura::dias($s) === null && $vence !== null) {
                $emDias[] = [$s->id, $s->status, $dias, $vence, CicloDaAssinatura::avancar(Carbon::parse($vence), 1, DiaDoVencimento::de($s))->toDateString(), Carbon::parse($vence)->addDays($dias)->toDateString()];
            }
            if ($s->status === 'paused' && $vence !== null && $vence < Carbon::today()->toDateString()) {
                $paradas[] = [$s->id, $vence, self::aoReativar($s)];
            }
            if ($s->status === 'paused' && $s->paused_until !== null && $s->paused_until->lte(Carbon::today())) {
                $voltam[] = [$s->id, $s->paused_until->toDateString(), self::aoReativar($s), self::reais(InvoiceGeneratorService::efetivo($s)[0])];
            }
            if ($s->status !== 'paused' && ($dia = DiaDoVencimento::de($s)) !== null) {
                $meses = CicloDaAssinatura::meses(CicloDaAssinatura::de($s));
                $antes = CicloDaAssinatura::avancar(Carbon::parse($vence), $meses)->toDateString();
                $agora = CicloDaAssinatura::avancar(Carbon::parse($vence), $meses, $dia)->toDateString();
                if ($antes !== $agora) {
                    $voltamAoDia[] = [$s->id, $vence, $dia, $antes, $agora];
                }
            }
        }

        $this->info(sprintf('Empresa %d: %d assinatura(s) lida(s). Nada foi gravado.', $biz, $assinaturas->count()));
        $this->line(sprintf('%d com valor ou ciclo diferente do plano (a fatura sai pelo plano):', count($divergem)));
        if ($divergem !== []) {
            $this->table(['assinatura', 'status', 'valor do plano', 'ciclo do plano', 'valor da tela', 'ciclo da tela'], $divergem);
        }
        $this->line(sprintf('%d em plano "a cada tantos dias", cobrada(s) hoje uma vez por mês (ligar ciclo_em_dias muda):', count($emDias)));
        if ($emDias !== []) {
            $this->table(['assinatura', 'status', 'dias do plano', 'próxima fatura', 'a seguinte hoje', 'a seguinte se ligar'], $emDias);
        }
        $this->line(sprintf('%d pausada(s) com vencimento que já passou:', count($paradas)));
        if ($paradas !== []) {
            $this->table(['assinatura', 'vencimento parado', 'próximo ao reativar'], $paradas);
        }
        $this->line(sprintf('%d pausada(s) com a data de volta vencida (voltariam sozinhas com RB_RETOMAR_PAUSADAS_BIZ):', count($voltam)));
        if ($voltam !== []) {
            $this->table(['assinatura', 'pausada até', 'próxima fatura', 'valor da tela'], $voltam);
        }
        $this->line(sprintf('%d com o vencimento encurtado pelo mês, que volta(m) ao dia do cliente depois da próxima fatura:', count($voltamAoDia)));
        if ($voltamAoDia !== []) {
            $this->table(['assinatura', 'próxima fatura', 'dia do cliente', 'a seguinte seria', 'a seguinte será'], $voltamAoDia);
        }

        return self::SUCCESS;
    }

    private static function aoReativar(Subscription $s): ?string
    {
        return $s->next_due_date === null ? null : CicloDaAssinatura::primeiroDeHojeEmDiante(
            Carbon::parse($s->next_due_date), CicloDaAssinatura::de($s), Carbon::today(), DiaDoVencimento::de($s),
        )->toDateString();
    }

    private static function reais(float $valor): string
    {
        return number_format($valor, 2, ',', '.');
    }
}
