<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Console\Commands;

use App\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\ComunicacaoVisual\Notifications\AtencaoDoDiaNotification;
use Modules\ComunicacaoVisual\Services\AtencaoDoDia;
use Modules\ComunicacaoVisual\Services\ContratosDeManutencao;
use Ramsey\Uuid\Uuid;

/**
 * Toda manhã, só nas empresas com a função ligada: cria as visitas dos contratos que chegaram no período (US-COMVIS-070) e põe
 * o resumo do dia no sino de quem cuida das OS (US-COMVIS-077). Uma vez por pessoa e por dia. Nada vai a cliente.
 */
class ManhaCommand extends Command
{
    protected $signature = 'comunicacao-visual:manha {--empresa= : só esta empresa}';

    protected $description = 'Visitas dos contratos e resumo da manhã no sino, nas empresas com a função ligada.';

    public function handle(ContratosDeManutencao $contratos, AtencaoDoDia $atencao): int
    {
        if (! Schema::hasTable('comvis_recursos')) {
            return self::SUCCESS;
        }
        $empresas = fn (string $recurso) => DB::table('comvis_recursos')->where('recurso', $recurso)->where('ligado', true)
            ->when($this->option('empresa'), fn ($q, $e) => $q->where('business_id', (int) $e))->orderBy('business_id')->pluck('business_id')->map(fn ($b) => (int) $b);
        foreach ($empresas('manutencao') as $biz) {
            rescue(fn () => $contratos->gerarVisitas($biz)); // uma empresa com erro não tira a manhã das outras
        }
        $avisos = 0;
        foreach ($empresas('atencao_do_dia') as $biz) {
            $frase = rescue(fn () => $atencao->frase($biz));
            if ($frase === null) {
                continue;
            }
            $n = new AtencaoDoDiaNotification($frase);
            foreach (User::query()->where('business_id', $biz)->where('user_type', 'user')->whereNull('deleted_at')->get() as $u) {
                if (! $u->can('comvis.os.update_status')) {
                    continue;
                }
                $avisos += DB::table('notifications')->insertOrIgnore(['id' => Uuid::uuid5(Uuid::NAMESPACE_OID, "comvis_manha:{$u->id}:".now()->format('Y-m-d'))->toString(), 'type' => AtencaoDoDiaNotification::class, 'notifiable_type' => User::class,
                    'notifiable_id' => $u->id, 'data' => json_encode($n->toArray($u), JSON_UNESCAPED_UNICODE), 'read_at' => null, 'created_at' => now(), 'updated_at' => now()]);
            }
        }
        $this->info("Avisos no sino: {$avisos}.");

        return self::SUCCESS;
    }
}
