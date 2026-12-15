<?php

/**
 * Troca o dono cadastrado da empresa 1 (decisão [W] 2026-12-15): business.owner_id passa de 1 (WR23)
 * para 635 (Wagner-01), o usuário que o [W] diz ser o dele e que já cumpre as três condições de dono
 * da Jana (ativo, login liberado, papel Admin#1).
 *
 * Só esta troca. Não mexe em usuário, papel nem outra empresa. Idempotente:
 *  - owner_id já 635  → não grava, só confere;
 *  - owner_id 1       → grava 635 (UPDATE com WHERE id=1 AND owner_id=1);
 *  - qualquer outro   → não grava e sai com código 3 (o estado não é o que o [W] aprovou).
 * Antes de gravar confere que o 635 é da empresa 1. Rollback: o mesmo UPDATE com 1.
 *
 * Uso: php scripts/deploy/jana-dono-troca-biz1.php → JSON jana-dono-troca/v1
 */

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Forja\Services\Motor\Celular\DonoDaEmpresa;

$base = dirname(__DIR__, 2);
require $base . '/vendor/autoload.php';
$app = require $base . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

const EMPRESA = 1;
const DE = 1;
const PARA = 635;

$antes = (int) DB::table('business')->where('id', EMPRESA)->value('owner_id');
$paraDaEmpresa = DB::table('users')->where('id', PARA)->where('business_id', EMPRESA)->exists();
$saida = ['formato' => 'jana-dono-troca/v1', 'empresa' => EMPRESA, 'antes' => $antes];
$codigo = 0;

if (! $paraDaEmpresa) {
    $saida['gravou'] = false;
    $saida['parou'] = 'o usuário ' . PARA . ' não é da empresa ' . EMPRESA;
    $codigo = 3;
} elseif ($antes === PARA) {
    $saida['gravou'] = false;
    $saida['nota'] = 'owner_id já era ' . PARA;
} elseif ($antes !== DE) {
    $saida['gravou'] = false;
    $saida['parou'] = 'owner_id é ' . $antes . ', não ' . DE . ': não é a troca aprovada';
    $codigo = 3;
} else {
    $n = DB::table('business')->where('id', EMPRESA)->where('owner_id', DE)->update(['owner_id' => PARA]);
    Log::info('jana.dono.troca', ['business_id' => EMPRESA, 'de' => DE, 'para' => PARA, 'linhas' => $n, 'origem' => 'scripts/deploy/jana-dono-troca-biz1.php']);
    $saida['gravou'] = $n === 1;
    $saida['linhas'] = $n;
}

$saida['depois'] = (int) DB::table('business')->where('id', EMPRESA)->value('owner_id');
$saida['dono_reconhecido'] = app(DonoDaEmpresa::class)->doNegocio(EMPRESA);
if ($saida['dono_reconhecido'] !== PARA && $codigo === 0) {
    $codigo = 4;
    $saida['parou'] = 'depois da troca a Jana não reconhece o ' . PARA . ' como dono';
}

echo json_encode($saida, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
exit($codigo);
