<?php

declare(strict_types=1);

namespace Modules\Ponto\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Ponto\Entities\ApuracaoDia;
use Modules\Ponto\Entities\Colaborador;
use Modules\Ponto\Entities\Marcacao;
use Modules\Ponto\Services\ApuracaoService;

/**
 * ponto:anuladas-impacto — SÓ LEITURA. Lista os dias apurados que mudariam ao reapurar
 * com a regra "batida anulada não conta" (auditoria do Ponto 2026-12-22, lote 0.4).
 *
 * Até essa data a apuração tirava só a linha `origem=ANULACAO` e a batida que ela anulou
 * (`marcacao_anulada_id`) seguia contando. Este comando mostra, por dia afetado, o que está
 * gravado em `ponto_apuracao_dia` (antes) e o que a apuração calcularia hoje (depois).
 *
 * Nunca grava: cada dia é apurado dentro de uma transação desfeita no fim (o `apurar()`
 * abre a dele como savepoint). REGRA MESTRE de valor: mostrar este antes→depois ao [W]
 * ANTES de qualquer reapuração em produção — este comando não reapura.
 *
 * Dias afetados: o dia da batida anulada e, se ela era SAÍDA, o dia seguinte (interjornada).
 * Sem PII na saída: só ids, datas e minutos.
 *
 * Uso:
 *   php artisan ponto:anuladas-impacto
 *   php artisan ponto:anuladas-impacto --business-id=98 --json
 */
class AnuladasImpactoCommand extends Command
{
    protected $signature = 'ponto:anuladas-impacto
        {--business-id= : Só este empregador (default: todos)}
        {--json : Saída JSON}';

    protected $description = 'SÓ LEITURA: dias apurados que mudariam porque a batida anulada deixou de contar (antes → depois).';

    /** Campos comparados — os que viram jornada, hora extra e banco de horas. */
    private const CAMPOS = [
        'qtd_marcacoes', 'realizada_entrada', 'realizada_saida', 'realizada_trabalhada_minutos',
        'atraso_minutos', 'falta_minutos', 'he_diurna_minutos', 'he_noturna_minutos',
        'interjornada_violacao_minutos', 'banco_horas_credito_minutos', 'banco_horas_debito_minutos',
        'estado',
    ];

    public function handle(ApuracaoService $apuracao): int
    {
        $biz = $this->option('business-id');

        $originais = DB::table('ponto_marcacoes as anul')
            ->join('ponto_marcacoes as orig', function ($j) {
                $j->on('orig.id', '=', 'anul.marcacao_anulada_id')
                    ->on('orig.business_id', '=', 'anul.business_id');
            })
            ->where('anul.origem', Marcacao::ORIGEM_ANULACAO)
            ->when($biz !== null, fn ($q) => $q->where('anul.business_id', (int) $biz))
            ->get(['orig.business_id', 'orig.colaborador_config_id', 'orig.momento', 'orig.tipo']);

        $dias = [];
        foreach ($originais as $o) {
            $data = Carbon::parse($o->momento)->toDateString();
            $dias["{$o->business_id}|{$o->colaborador_config_id}|{$data}"] = true;
            if ($o->tipo === Marcacao::TIPO_SAIDA) {
                $seguinte = Carbon::parse($data)->addDay()->toDateString();
                $dias["{$o->business_id}|{$o->colaborador_config_id}|{$seguinte}"] = true;
            }
        }
        ksort($dias);

        $linhas = [];
        foreach (array_keys($dias) as $chave) {
            [$bizId, $colabId, $data] = explode('|', $chave);

            // SUPERADMIN: CLI sem sessão; filtro explícito por business_id.
            $colab = Colaborador::withoutGlobalScopes()->where('business_id', (int) $bizId)->find((int) $colabId);
            if (! $colab) {
                continue;
            }

            // SUPERADMIN: CLI sem sessão; filtro explícito por business_id.
            $gravado = ApuracaoDia::withoutGlobalScopes()
                ->where('business_id', (int) $bizId)
                ->where('colaborador_config_id', (int) $colabId)
                ->whereDate('data', $data)
                ->first();
            if (! $gravado) {
                continue; // dia nunca apurado: nada muda no que está gravado
            }

            DB::beginTransaction();
            try {
                $novo = $apuracao->apurar($colab, Carbon::parse($data));
                $depois = $this->campos($novo);
            } finally {
                DB::rollBack();
            }

            $antes = $this->campos($gravado);
            $mudou = array_keys(array_diff_assoc($depois, $antes));
            if ($mudou === []) {
                continue;
            }

            $linhas[] = [
                'business_id' => (int) $bizId,
                'colaborador_config_id' => (int) $colabId,
                'data' => $data,
                'mudancas' => array_combine($mudou, array_map(fn ($c) => ['antes' => $antes[$c], 'depois' => $depois[$c]], $mudou)),
            ];
        }

        if ($this->option('json')) {
            $this->line((string) json_encode(['dias_avaliados' => count($dias), 'dias_que_mudam' => $linhas], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        }

        $this->info('Batidas anuladas encontradas: ' . $originais->count() . ' · dias avaliados: ' . count($dias) . ' · dias que mudam: ' . count($linhas) . '. Nada foi gravado.');
        foreach ($linhas as $l) {
            foreach ($l['mudancas'] as $campo => $v) {
                $this->line(sprintf('biz=%d colab=%d %s  %s: %s → %s', $l['business_id'], $l['colaborador_config_id'], $l['data'], $campo, $v['antes'], $v['depois']));
            }
        }

        return self::SUCCESS;
    }

    /** @return array<string,string> */
    private function campos(ApuracaoDia $a): array
    {
        $out = [];
        foreach (self::CAMPOS as $c) {
            $v = $a->getAttribute($c);
            $out[$c] = $v instanceof \DateTimeInterface ? $v->format('H:i:s') : (string) ($v ?? '');
        }

        return $out;
    }
}
