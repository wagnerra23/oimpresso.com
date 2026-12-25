<?php

declare(strict_types=1);

namespace Modules\Superadmin\Console;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * SÓ LEITURA. Conta as empresas que ficaram com duas assinaturas: a que alguém escolheu ao cadastrar
 * (aprovada) e a automática (`waiting`, Pix automático), que a cobrança do fim do teste iria atrás.
 * Mostra só números de identificação e datas: nenhum nome, valor ou documento. Não corrige nada.
 */
class AssinaturasEmDobroCommand extends Command
{
    protected $signature = 'superadmin:assinaturas-em-dobro {--json : saída em JSON}';

    protected $description = 'Conta (sem mudar nada) as empresas com assinatura aprovada e assinatura automática ao mesmo tempo';

    public function handle(): int
    {
        $linhas = DB::table('subscriptions as a')->join('subscriptions as e', 'e.business_id', '=', 'a.business_id')
            ->where('a.paid_via', 'paymentgateway_pix_automatico')->where('a.status', 'waiting')->whereNull('a.deleted_at')
            ->where('e.status', 'approved')->whereNull('e.deleted_at')->whereColumn('e.id', '!=', 'a.id')
            ->groupBy('a.business_id', 'a.id', 'a.trial_end_date', 'a.created_at')->orderBy('a.business_id')
            ->selectRaw('a.business_id as empresa, a.id as automatica, a.trial_end_date as fim_do_teste, a.created_at as criada_em, MAX(e.end_date) as escolhida_ate')->get();
        $cobradas = \Illuminate\Support\Facades\Schema::hasTable('cobrancas')
            ? DB::table('cobrancas')->whereIn('origem_id', $linhas->pluck('automatica')->all() ?: [0])->where('origem_type', 'subscription_license')->pluck('origem_id')->map(fn ($i) => (int) $i)->all() : [];
        $linhas = $linhas->map(fn ($l) => (array) $l + ['ja_cobrada' => in_array((int) $l->automatica, $cobradas, true) ? 'sim' : 'não']);
        $resumo = ['empresas' => $linhas->pluck('empresa')->unique()->count(), 'assinaturas_automaticas' => $linhas->count(), 'ja_cobradas' => $linhas->where('ja_cobrada', 'sim')->count(), 'pacote_automatico_definido' => ! empty(\App\System::getProperty('default_saas_package_id'))];
        if ($this->option('json')) {
            $this->line((string) json_encode($resumo + ['lista' => $linhas->values()->all()], JSON_PRETTY_PRINT));

            return self::SUCCESS;
        }
        $this->table(['Empresa', 'Assinatura automática', 'Fim do teste', 'Criada em', 'Escolhida vale até', 'Já cobrada'], $linhas->all());
        foreach ($resumo as $k => $v) {
            $this->line($k.': '.(is_bool($v) ? ($v ? 'sim' : 'não') : $v));
        }

        return self::SUCCESS;
    }
}
