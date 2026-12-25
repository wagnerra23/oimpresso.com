<?php

declare(strict_types=1);

namespace Modules\Ponto\Console\Commands;

use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Ponto\Entities\ApuracaoDia;
use Modules\Ponto\Entities\Colaborador;
use Modules\Ponto\Services\ApuracaoAutomatica;
use Modules\Ponto\Services\ApuracaoService;
use Modules\Ponto\Services\FechamentoService;

/**
 * `ponto:apurar-dias` — calcula os dias do ponto das empresas que ligaram a apuração automática.
 *
 * O padrão são os dois dias anteriores (o turno da noite de anteontem termina ontem). Com
 * `--comparar`, nada é gravado: mostra o que a conta nova mudaria, para a empresa ver antes de ligar.
 *
 * Dia de mês fechado não muda, qualquer que seja a conta da empresa.
 *
 * Tier 0 (ADR 0093): sem sessão, toda consulta leva o `business_id`.
 */
class ApurarDiasCommand extends Command
{
    protected $signature = 'ponto:apurar-dias
        {--business-id= : Só esta empresa (vale mesmo com a apuração automática desligada)}
        {--inicio= : Primeiro dia, AAAA-MM-DD (padrão: anteontem)}
        {--fim= : Último dia, AAAA-MM-DD (padrão: ontem)}
        {--comparar : Só mostra o que mudaria, sem gravar}';

    protected $description = 'Calcula horas, atraso, falta e extra dos dias do ponto.';

    private const CAMPOS = [
        'prevista_carga_minutos', 'realizada_trabalhada_minutos', 'atraso_minutos', 'saida_antecipada_minutos',
        'falta_minutos', 'he_diurna_minutos', 'he_noturna_minutos', 'he_feriado_minutos',
        'adicional_noturno_minutos', 'banco_horas_credito_minutos', 'banco_horas_debito_minutos',
    ];

    public function handle(ApuracaoService $apuracao, ApuracaoAutomatica $automatica): int
    {
        $ontem  = CarbonImmutable::yesterday();
        $inicio = $this->option('inicio') ? CarbonImmutable::parse($this->option('inicio')) : $ontem->subDay();
        $fim    = $this->option('fim') ? CarbonImmutable::parse($this->option('fim')) : $ontem;
        if ($inicio->gt($fim) || $inicio->diffInDays($fim) > 366) {
            $this->error('Período inválido: o início vem antes do fim, e o máximo é um ano.');

            return self::INVALID;
        }

        $so = $this->option('business-id');
        $empresas = $so !== null
            ? collect([(int) $so])
            : DB::table('ponto_colaborador_config')->whereNull('deleted_at')->distinct()->pluck('business_id')
                ->map(fn ($id) => (int) $id)->filter(fn (int $id) => $automatica->ligada($id));

        $dias = $falhas = $mudam = $fechados = 0;
        foreach ($empresas as $biz) {
            // SUPERADMIN: CLI sem sessão; filtro explícito por business_id.
            $colaboradores = Colaborador::withoutGlobalScopes()->whereNull('deleted_at')
                ->where('business_id', $biz)->where('controla_ponto', true)
                ->where(fn ($q) => $q->whereNull('desligamento')->orWhere('desligamento', '>=', $inicio->toDateString()))
                ->with('escalaAtual')->orderBy('id')->get();

            foreach ($colaboradores as $c) {
                for ($d = $inicio; $d->lte($fim); $d = $d->addDay()) {
                    if (FechamentoService::mesFechado($biz, $d)) {
                        $fechados++;
                        continue;
                    }
                    $dias++;
                    try {
                        $mudam += $this->option('comparar')
                            ? $this->comparar($apuracao, $c, $d)
                            : (int) (bool) $apuracao->apurar($c, $d->toMutable());
                    } catch (\Throwable $e) {
                        $falhas++;
                        Log::error('ponto.apurar_dias.falhou', [
                            'business_id' => $biz, 'colaborador_id' => $c->id, 'data' => $d->toDateString(), 'erro' => $e->getMessage(),
                        ]);
                    }
                }
            }
        }

        $this->info($this->option('comparar')
            ? "{$dias} dia(s) conferidos, {$mudam} mudariam. Nada foi gravado."
            : "{$dias} dia(s) calculados em {$empresas->count()} empresa(s)." . ($falhas ? " Falharam: {$falhas}." : ''));
        if ($fechados > 0) {
            $this->line("{$fechados} dia(s) de mês fechado ficaram como estavam.");
        }

        return $falhas > 0 ? self::FAILURE : self::SUCCESS;
    }

    /** Calcula, compara com o gravado e desfaz. */
    private function comparar(ApuracaoService $apuracao, Colaborador $c, CarbonImmutable $dia): int
    {
        // SUPERADMIN: CLI sem sessão; filtro explícito por business_id.
        $antes = ApuracaoDia::withoutGlobalScopes()->where('business_id', $c->business_id)
            ->where('colaborador_config_id', $c->id)->whereDate('data', $dia->toDateString())->first();

        DB::beginTransaction();
        try {
            $depois = $apuracao->apurarContaNova($c, $dia->toMutable());
        } finally {
            DB::rollBack();
        }

        $mudou = 0;
        foreach (self::CAMPOS as $campo) {
            $de = (int) ($antes->{$campo} ?? 0);
            $para = (int) $depois->{$campo};
            if ($de !== $para) {
                $mudou = 1;
                $this->line("empresa {$c->business_id} · colaborador {$c->id} · {$dia->toDateString()} · {$campo}: {$de} → {$para}");
            }
        }

        return $mudou;
    }
}
