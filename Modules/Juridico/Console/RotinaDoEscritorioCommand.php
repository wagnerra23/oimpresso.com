<?php

namespace Modules\Juridico\Console;

use App\Services\Funcoes\FuncoesDaEmpresa;
use App\Tenancy\ContextoEmpresa;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Juridico\Services\Escritorio\HonorariosDoCaso;
use Modules\Juridico\Services\Escritorio\PrazosDoEscritorio;
use Modules\Juridico\Services\Escritorio\PublicacoesDoDiario;
use Modules\Juridico\Services\JuridicoAcesso;

/**
 * Rotina diária do escritório (US-JURIDICO-030): publicações da OAB, aviso de prazo ao advogado e honorário do mês.
 * Só na empresa que ligou cada função. Repetir no mesmo dia não duplica nada; erro em uma empresa não para as outras.
 */
class RotinaDoEscritorioCommand extends Command
{
    protected $signature = 'juridico:escritorio {--empresa= : só esta empresa}';

    protected $description = 'Publicações, avisos de prazo e honorário do mês dos escritórios que ligaram.';

    public function handle(JuridicoAcesso $acesso, FuncoesDaEmpresa $f, ContextoEmpresa $ctx, PublicacoesDoDiario $pub, PrazosDoEscritorio $prazos, HonorariosDoCaso $hon): int
    {
        $ids = DB::table('empresa_funcoes')->where('area', 'juridico')->where('ligada', true)->when($this->option('empresa'), fn ($q, $e) => $q->where('business_id', (int) $e))->distinct()->orderBy('business_id')->pluck('business_id')->map('intval');
        $falhou = false;
        foreach ($ids as $biz) {
            if (! $acesso->escritorioAtivo($biz)) {
                continue;
            }
            foreach (['diario' => fn () => $pub->buscar($biz)['novas'], 'aviso_advogado' => fn () => $prazos->avisar($biz), 'honorarios' => fn () => $f->ajuste($biz, 'juridico', 'honorarios', 'mensal_sozinho') ? $hon->gerarMes($biz, today())['criadas'] : 0] as $funcao => $fazer) {
                if (! $f->ligada($biz, 'juridico', $funcao)) {
                    continue;
                }
                try {
                    $this->line($biz.' '.$funcao.': '.(int) $ctx->comEmpresa($biz, $fazer));
                } catch (\Throwable $e) {
                    $falhou = true;
                    Log::error('juridico:escritorio', ['business_id' => $biz, 'funcao' => $funcao, 'erro' => $e->getMessage()]);
                    $this->error($biz.' '.$funcao.': falhou.');
                }
            }
        }

        return $falhou ? self::FAILURE : self::SUCCESS;
    }
}
