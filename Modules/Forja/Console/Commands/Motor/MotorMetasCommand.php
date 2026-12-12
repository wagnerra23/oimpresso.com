<?php

declare(strict_types=1);

namespace Modules\Forja\Console\Commands\Motor;

use App\Tenancy\ContextoEmpresa;
use Carbon\Carbon;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Jana\Entities\Meta;
use Modules\Jana\Services\AlertaService;
use Modules\Jana\Services\ApuracaoService;
use Throwable;

/**
 * Fase 0 do motor (ADR 0496, Contexto): liga duas peças da Jana que não rodavam sozinhas.
 * 1. a apuração das metas do cliente (`ApuracaoService::apurar`) só rodava ao criar a meta
 *    ou no backfill manual;
 * 2. `AlertaService::avaliar` não tinha chamador agendado.
 * Agendado 05:15 BRT em live, antes do ciclo das 05:30, para o motor ler metas do dia.
 *
 * Quem é avisado: o desvio vira o evento da Jana, cujo ouvinte avisa SÓ o usuário que
 * criou a meta (sino do sistema: canais database e broadcast). Nenhum cliente final
 * recebe nada (ADR 0497).
 *
 * Tier 0: cada empresa roda com a empresa dela no contexto (ADR 0453), metas filtradas
 * por `business_id` explícito (CLI não tem sessão) e num try/catch próprio. Meta sem
 * fonte ou com erro no driver é contada e pulada; não derruba as outras.
 */
class MotorMetasCommand extends Command
{
    protected $signature = 'forja:motor:metas {--business=all : id da empresa ou "all"} {--data= : AAAA-MM-DD (padrão: hoje em America/Sao_Paulo)}';

    protected $description = 'Apura as metas ativas de cada empresa no dia e avalia o desvio (avisa só quem criou a meta, dentro do sistema).';

    public function handle(ApuracaoService $apuracao, AlertaService $alerta, ContextoEmpresa $contexto): int
    {
        $data = $this->option('data');
        $hoje = $data ? CarbonImmutable::parse((string) $data, 'America/Sao_Paulo') : CarbonImmutable::now('America/Sao_Paulo');

        $opcao = (string) $this->option('business');
        if ($opcao === 'all') {
            $empresas = DB::table('business')->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
        } elseif (ctype_digit($opcao) && (int) $opcao > 0) {
            $empresas = [(int) $opcao];
        } else {
            $this->error('--business precisa ser um id ou "all".');

            return self::FAILURE;
        }

        $falhas = 0;
        foreach ($empresas as $biz) {
            try {
                $r = $contexto->comEmpresa($biz, fn () => $this->rodarEmpresa($biz, $hoje, $apuracao, $alerta));
                if ($r['metas'] === 0) {
                    continue; // empresa sem metas: silêncio, não é falha
                }
                $this->line(sprintf('empresa %d: %d meta(s), %d apurada(s), %d avaliada(s), %d com erro.', $biz, $r['metas'], $r['apuradas'], $r['avaliadas'], $r['erros']));
            } catch (Throwable $e) {
                $falhas++;
                Log::error('forja.motor.metas.falhou', ['business_id' => $biz, 'erro' => $e->getMessage()]);
                $this->error("empresa {$biz}: falhou ({$e->getMessage()}).");
            }
        }

        return $falhas > 0 && $falhas === count($empresas) ? self::FAILURE : self::SUCCESS;
    }

    /** @return array{metas: int, apuradas: int, avaliadas: int, erros: int} */
    private function rodarEmpresa(int $businessId, CarbonImmutable $hoje, ApuracaoService $apuracao, AlertaService $alerta): array
    {
        $r = ['metas' => 0, 'apuradas' => 0, 'avaliadas' => 0, 'erros' => 0];

        // Só metas da própria empresa; as da plataforma (business_id nulo) ficam de fora.
        $metas = Meta::query()
            ->where('business_id', $businessId)
            ->where('ativo', true)
            ->with(['fonte', 'periodoAtual'])
            ->orderBy('id')
            ->get();
        $r['metas'] = $metas->count();

        foreach ($metas as $meta) {
            if ((int) $meta->business_id !== $businessId) {
                continue; // defesa em profundidade (ADR 0093)
            }
            try {
                if ($meta->fonte === null) {
                    $r['erros']++; // meta sem fonte não tem o que apurar

                    continue;
                }
                $apuracao->apurar($meta, Carbon::parse($hoje->toDateString()));
                $r['apuradas']++;

                $meta->unsetRelation('ultimaApuracao'); // a avaliação lê a apuração recém-gravada
                $alerta->avaliar($meta);
                $r['avaliadas']++;
            } catch (Throwable $e) {
                $r['erros']++;
                Log::warning('forja.motor.metas.meta_falhou', ['business_id' => $businessId, 'meta_id' => $meta->id, 'erro' => $e->getMessage()]);
            }
        }

        return $r;
    }
}
