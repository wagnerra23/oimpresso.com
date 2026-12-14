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
 * Avisos do motor ao dono no WhatsApp dele (US-FORJA-014): o resumo da manhã na hora que o dono
 * escolheu e o check-in de 3 em 3 horas (09h–22h, no fuso da empresa) só com cartão urgente novo,
 * cada um com um link novo da tela do celular. Agendado de 15 em 15 min, todo dia, em live: quem
 * decide a hora é cada empresa. Desligado por padrão na empresa (`resumo_whatsapp`); a chave do
 * sistema é só de emergência. Cada empresa roda isolada, com a empresa dela no contexto (ADR 0453).
 *
 * Com `all`, só passa nas empresas que ligaram o aviso (`resumo_whatsapp`): as outras nem são lidas.
 */
class MotorAvisoCelularCommand extends Command
{
    protected $signature = 'forja:motor:aviso-celular {--business=all : id da empresa ou "all"}';

    protected $description = 'Manda ao dono, no WhatsApp dele, o resumo da manhã e os check-ins de cartão urgente, com o link da tela do celular. Desligado por empresa.';

    public function handle(AvisoAoDonoNoCelular $aviso, ContextoEmpresa $contexto): int
    {
        if (! AvisoAoDonoNoCelular::sistemaLigado()) {
            $this->line('Avisos ao dono no WhatsApp desligados no sistema (projectmgmt.motor.aviso_dono_celular).');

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

        $agora = CarbonImmutable::now();
        $falhas = 0;
        foreach ($empresas as $biz) {
            try {
                $r = $contexto->comEmpresa($biz, fn () => $aviso->rodada($biz, $agora));
                $this->line(sprintf('empresa %d: resumo %s, check-in %s', $biz, self::status($r, 'resumo'), self::status($r, 'checkin')));
            } catch (Throwable $e) {
                $falhas++;
                Log::error('forja.motor.aviso_celular.empresa_falhou', ['business_id' => $biz, 'erro' => $e->getMessage()]);
                $this->error("empresa {$biz}: falhou ({$e->getMessage()}).");
            }
        }

        return $falhas > 0 && $falhas === count($empresas) ? self::FAILURE : self::SUCCESS;
    }

    /** "avisado (enviado)" a partir do resultado da rodada. */
    private static function status(mixed $rodada, string $parte): string
    {
        $r = is_array($rodada) && is_array($rodada[$parte] ?? null) ? $rodada[$parte] : [];
        $status = (string) ($r['status'] ?? '?');

        return isset($r['resultado']) ? $status.' ('.$r['resultado'].')' : $status;
    }
}
