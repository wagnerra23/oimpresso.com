<?php

declare(strict_types=1);

namespace Modules\Juridico\Console;

use App\Tenancy\ContextoEmpresa;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\Juridico\Services\AvisosDePrazo;
use Modules\Juridico\Services\JuridicoAcesso;

/**
 * `juridico:avisar-prazos` — aviso de prazo ao associado que pediu no app (US-JURIDICO-007). Uma empresa por vez,
 * só as com o pacote do Jurídico e algum pedido de aviso ativo. Idempotente: um aviso por prazo
 * (`jr_avisos_prazo`). Agendado diariamente pelo JuridicoServiceProvider (`juridico.aviso_horario`).
 */
class AvisarPrazosCommand extends Command
{
    protected $signature = 'juridico:avisar-prazos {--data= : dia de referência (Y-m-d); padrão hoje no fuso da empresa}';

    protected $description = 'Avisa pelo WhatsApp o associado que pediu: perícia, recurso ou audiência daqui a poucos dias.';

    public function handle(JuridicoAcesso $acesso, AvisosDePrazo $avisos, ContextoEmpresa $contexto): int
    {
        $empresas = DB::table('jr_pedidos_aviso')->whereNull('cancelado_em')->distinct()->orderBy('business_id')->pluck('business_id')->map('intval');
        $total = 0;
        foreach ($empresas as $biz) {
            if (! $acesso->pacoteAtivo($biz) || $acesso->escritorioAtivo($biz)) {
                continue;
            }
            $hoje = $this->hoje($biz);
            $total += (int) $contexto->comEmpresa($biz, fn () => $avisos->enviarDoDia($biz, $hoje));
        }
        $this->info("Avisos de prazo enviados: {$total}.");

        return self::SUCCESS;
    }

    private function hoje(int $businessId): CarbonImmutable
    {
        $data = $this->option('data');
        if (is_string($data) && $data !== '') {
            return CarbonImmutable::createFromFormat('Y-m-d', $data)->startOfDay();
        }
        $fuso = (string) DB::table('business')->where('id', $businessId)->value('time_zone');

        return CarbonImmutable::now($fuso !== '' ? $fuso : 'America/Sao_Paulo')->startOfDay();
    }
}
