<?php

/**
 * Mede em produção quantas empresas passariam do limite de IA escolhido — SÓ LEITURA, não grava nada no banco.
 *
 * Roda pelo workflow ia-uso-medida.yml depois do deploy, antes de publicar `copiloto.limite_ia`. Conta do mesmo jeito que
 * LimiteDeIaDaJana (respostas da Jana + usos em `ai_usage_log`, fora `operation = llm`), mês a mês, nos últimos 4 meses.
 * O log do GitHub é público: a saída traz só QUANTAS empresas passam, nunca id, nome nem consumo de empresa.
 */

use App\Support\Plataforma\PlanoDaJana;
use Illuminate\Support\Facades\DB;
use Modules\Jana\Support\RespostaQueFalhou;

$base = dirname(__DIR__, 2);
require $base . '/vendor/autoload.php';
$app = require $base . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$semPro = 100;
$tetoBrl = 50.0;
$pro = (int) config('copiloto.pro_franquia.respostas', 1000);
$cambio = (float) config('copiloto.ai.cambio_brl_usd', 5.50);
$tabela = (array) config('copiloto.ai.pricing.' . config('copiloto.ai.pricing_default_model'), []);
$precos = ['input' => (float) ($tabela['input'] ?? 0), 'output' => (float) ($tabela['output'] ?? 0)];
$plano = app(PlanoDaJana::class);

$meses = [];
for ($i = 0; $i < 4; $i++) {
    $de = now()->startOfMonth()->subMonthsNoOverflow($i);
    $ate = $de->copy()->addMonthNoOverflow();
    $brl = [];

    $falas = fn () => DB::table('jana_mensagens as m')->join('jana_conversas as c', 'c.id', '=', 'm.conversa_id')
        ->where('m.created_at', '>=', $de)->where('m.created_at', '<', $ate)->where('m.role', 'assistant')
        ->groupBy('c.business_id');
    $uso = RespostaQueFalhou::tirarDe($falas(), 'm.content')->selectRaw('c.business_id b, COUNT(*) n')->pluck('n', 'b')->map(fn ($n) => (int) $n)->all();
    foreach ($falas()->selectRaw('c.business_id b, COALESCE(SUM(m.tokens_in),0) e, COALESCE(SUM(m.tokens_out),0) s')->get() as $l) {
        $brl[$l->b] = ($l->e / 1000 * $precos['input'] + $l->s / 1000 * $precos['output']) * $cambio;
    }
    foreach (DB::table('ai_usage_log')->where('created_at', '>=', $de)->where('created_at', '<', $ate)->groupBy('business_id')
        ->selectRaw("business_id b, SUM(status = 'ok' AND operation <> 'llm') n, COALESCE(SUM(cost_usd),0) usd")->get() as $l) {
        $uso[$l->b] = ($uso[$l->b] ?? 0) + (int) $l->n;
        $brl[$l->b] = ($brl[$l->b] ?? 0) + (float) $l->usd * $cambio;
    }

    $m = ['com_uso' => 0, 'sem_pro_com_uso' => 0, 'sem_pro_acima' => 0, 'pro_acima' => 0, 'gasto_acima' => 0, 'propria_acima' => false];
    foreach ($uso as $b => $n) {
        $ehPro = $plano->ehPro((int) $b);
        $passa = $n > ($ehPro ? $pro : $semPro);
        $gasta = ($brl[$b] ?? 0) > $tetoBrl;
        $m['com_uso']++;
        $m['sem_pro_com_uso'] += $ehPro ? 0 : 1;
        $m['gasto_acima'] += $gasta ? 1 : 0;
        // Empresa 1 é a da própria plataforma: sai da conta dos clientes e vai à parte.
        if ((int) $b === 1) {
            $m['propria_acima'] = $passa;
        } elseif ($passa) {
            $m[$ehPro ? 'pro_acima' : 'sem_pro_acima']++;
        }
    }
    $meses[$de->format('Y-m')] = $m;
}

echo json_encode(['_meta' => ['schema' => 'ia-uso-medida/v1', 'sem_pro' => $semPro, 'pro' => $pro], 'meses' => $meses],
    JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT), "\n";
