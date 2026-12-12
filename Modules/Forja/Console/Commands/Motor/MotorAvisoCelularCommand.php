<?php

declare(strict_types=1);

namespace Modules\Forja\Console\Commands\Motor;

use App\Tenancy\ContextoEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Forja\Services\Motor\Celular\AvisoAoDonoNoCelular;
use Throwable;

/**
 * Aviso ao dono no celular (motor fase 4): "Você tem N cobranças para aprovar hoje, total R$ X:
 * <link>". Agendado de hora em hora em dia útil, das 08h às 18h BRT, em live. Desligado por
 * padrão (chave do sistema + chave da empresa); no máximo um aviso por dia por dono e só com
 * cartão pendente. Cada empresa roda isolada, com a empresa dela no contexto (ADR 0453).
 *
 * Com `all`, só passa nas empresas que ligaram o aviso (`resumo_whatsapp`): as outras nem são lidas.
 */
class MotorAvisoCelularCommand extends Command
{
    protected $signature = 'forja:motor:aviso-celular {--business=all : id da empresa ou "all"}';

    protected $description = 'Avisa o dono no celular, uma vez por dia, das cobranças para aprovar, com o link da tela do celular. Desligado por padrão.';

    public function handle(AvisoAoDonoNoCelular $aviso, ContextoEmpresa $contexto): int
    {
        if (! AvisoAoDonoNoCelular::sistemaLigado()) {
            $this->line('Aviso ao dono no celular desligado no sistema (projectmgmt.motor.aviso_dono_celular).');

            return self::SUCCESS;
        }

        $opcao = (string) $this->option('business');
        if ($opcao === 'all') {
            $empresas = DB::table('forja_motor_politicas')->where('resumo_whatsapp', true)->orderBy('business_id')
                ->pluck('business_id')->map(fn ($id) => (int) $id)->all();
        } elseif (ctype_digit($opcao) && (int) $opcao > 0) {
            $empresas = [(int) $opcao];
        } else {
            $this->error('--business precisa ser um id ou "all".');

            return self::FAILURE;
        }

        $agora = CarbonImmutable::now('America/Sao_Paulo');
        $falhas = 0;
        foreach ($empresas as $biz) {
            try {
                $r = $contexto->comEmpresa($biz, fn () => $aviso->avisar($biz, $agora));
                $this->line(sprintf('empresa %d: %s%s', $biz, $r['status'], isset($r['resultado']) ? ' ('.$r['resultado'].')' : ''));
            } catch (Throwable $e) {
                $falhas++;
                Log::error('forja.motor.aviso_celular.empresa_falhou', ['business_id' => $biz, 'erro' => $e->getMessage()]);
                $this->error("empresa {$biz}: falhou ({$e->getMessage()}).");
            }
        }

        return $falhas > 0 && $falhas === count($empresas) ? self::FAILURE : self::SUCCESS;
    }
}
