<?php

/**
 * Avisos da Jana no WhatsApp do dono (US-FORJA-014), na empresa 1, pelo mesmo caminho do botão
 * "Avisos no meu WhatsApp" (MotorController::avisoCelular): grava `resumo_whatsapp` na política da
 * empresa e reserva o celular do dono como número interno.
 *
 * Uso: php scripts/deploy/jana-aviso-dono.php ler   → só lê
 *      php scripts/deploy/jana-aviso-dono.php ligar → liga na empresa 1, e só se o canal estiver pronto
 *
 * O celular é o do cadastro do dono (users.contact_number/contact_no), conferido pelo módulo
 * Whatsapp. Sem celular cadastrado (ou igual ao número do canal) não grava nada: sai com código 3
 * e o motivo. Nunca usa confirmarCelular nem sugere número. O número não é impresso.
 *
 * Imprime JSON jana-aviso-dono/v1. Tier 0: a empresa está escrita aqui (1) e entra em toda consulta.
 */

use App\Contracts\Atendimento\CanalDoUsuarioWhatsapp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Modules\Forja\Entities\Motor\Politica;
use Modules\Forja\Services\Motor\Celular\AvisoAoDonoNoCelular;
use Modules\Forja\Services\Motor\Celular\DonoDaEmpresa;

$base = dirname(__DIR__, 2);
require $base . '/vendor/autoload.php';
$app = require $base . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

const EMPRESA = 1;
const CONFERIR = [1, 4, 98, 99];

$modo = (string) ($argv[1] ?? 'ler');
if (! in_array($modo, ['ler', 'ligar'], true)) {
    fwrite(STDERR, "uso: php scripts/deploy/jana-aviso-dono.php ler|ligar\n");
    exit(2);
}

$dono = app(DonoDaEmpresa::class)->doNegocio(EMPRESA);
$canal = app(CanalDoUsuarioWhatsapp::class);
$situacao = $dono !== null ? $canal->situacao(EMPRESA, $dono) : ['pronto' => false, 'motivo' => 'nao_e_o_dono'];
$politica = Politica::query()->where('business_id', EMPRESA)->first(['ligado', 'resumo_whatsapp', 'hora_resumo']);

$saida = [
    '_meta' => ['schema' => 'jana-aviso-dono/v1', 'modo' => $modo, 'empresa' => EMPRESA],
    'antes' => [
        'tem_dono' => $dono !== null,
        'canal_pronto' => (bool) $situacao['pronto'],
        'motivo' => $situacao['motivo'],
        'motor_ligado' => (bool) ($politica?->ligado ?? false),
        'resumo_whatsapp' => (bool) ($politica?->resumo_whatsapp ?? false),
        'sistema_ligado' => AvisoAoDonoNoCelular::sistemaLigado(),
    ],
];
$codigo = 0;

if ($modo === 'ligar') {
    if (! $situacao['pronto']) {
        $saida['gravou'] = false;
        $saida['parou'] = 'canal não está pronto: ' . (string) $situacao['motivo'];
        $codigo = 3;
    } else {
        Politica::query()->updateOrCreate(['business_id' => EMPRESA], ['resumo_whatsapp' => true]);
        $r = $canal->reservar(EMPRESA, (int) $dono);
        Log::info('forja.motor.aviso_celular.alterado', ['business_id' => EMPRESA, 'user_id' => (int) $dono, 'ligado' => true, 'hora' => null, 'origem' => 'scripts/deploy/jana-aviso-dono.php']);
        $saida['gravou'] = true;
        $saida['reservou'] = (bool) $r['pronto'];
    }
}

$saida['depois'] = [];
foreach (CONFERIR as $b) {
    $saida['depois'][(string) $b] = AvisoAoDonoNoCelular::ligadoNaEmpresa($b);
}
$saida['empresas_com_resumo_whatsapp'] = DB::table('forja_motor_politicas')
    ->where('resumo_whatsapp', true)->orderBy('business_id')->pluck('business_id')->map(fn ($v) => (int) $v)->all();
$hora = $politica?->hora_resumo;
$saida['hora_do_resumo'] = AvisoAoDonoNoCelular::horaDoResumo(is_string($hora) ? $hora : null);

echo json_encode($saida, JSON_UNESCAPED_UNICODE), "\n";
exit($codigo);
