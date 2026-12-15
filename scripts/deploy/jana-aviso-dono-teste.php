<?php

/**
 * Teste do aviso da Jana no WhatsApp do dono da empresa 1 (pedido [W] 2026-12-15).
 *
 * 1. Lê, sem gravar: de qual campo sai o celular do dono (users.contact_number, senão contact_no) e de
 *    qual canal de WhatsApp da empresa 1 o aviso sai (canal de saída padrão), e se os dois estão
 *    preenchidos. Número só pelos 4 últimos dígitos.
 * 2. Manda UM aviso de teste, só ao dono da empresa 1, pelo caminho normal (AvisaUsuarioWhatsapp),
 *    e só se a Jana reconhece o dono (DonoDaEmpresa) e o canal está pronto. Senão diz o que impede e
 *    não manda. Nunca vai a cliente: o contrato só aceita o dono cadastrado.
 *
 * Não altera usuário, papel nem owner_id. Uso: php scripts/deploy/jana-aviso-dono-teste.php
 * Imprime JSON jana-aviso-dono-teste/v1. Tier 0: a empresa está escrita aqui (1).
 */

use App\Contracts\Atendimento\AvisaUsuarioWhatsapp;
use App\Contracts\Atendimento\CanalDoUsuarioWhatsapp;
use Illuminate\Support\Facades\DB;
use Modules\Forja\Services\Motor\Celular\DonoDaEmpresa;
use Modules\Whatsapp\Services\Notify\NotificadorClienteWhatsapp;

$base = dirname(__DIR__, 2);
require $base . '/vendor/autoload.php';
$app = require $base . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

const EMPRESA = 1;

$fim4 = function ($n): ?string {
    $d = preg_replace('/\D+/', '', (string) $n);

    return $d === '' ? null : '…' . substr($d, -4);
};

$ownerId = (int) DB::table('business')->where('id', EMPRESA)->value('owner_id');
$u = DB::table('users')->where('id', $ownerId)->where('business_id', EMPRESA)->first(['id', 'username', 'contact_number', 'contact_no']);
$wagner01 = DB::table('users')->where('username', 'Wagner-01')->first(['id', 'business_id', 'contact_number', 'contact_no']);

$canal = app(NotificadorClienteWhatsapp::class)->canalDeSaida(EMPRESA);
$reconhecido = app(DonoDaEmpresa::class)->doNegocio(EMPRESA);
$situacao = $ownerId > 0 ? app(CanalDoUsuarioWhatsapp::class)->situacao(EMPRESA, $ownerId) : ['pronto' => false, 'motivo' => 'sem_owner'];

$saida = [
    'formato' => 'jana-aviso-dono-teste/v1',
    'empresa' => EMPRESA,
    'dono' => [
        'owner_id' => $ownerId,
        'login' => $u->username ?? null,
        'campo_usado' => 'users.contact_number (senão users.contact_no)',
        'contact_number' => $fim4($u->contact_number ?? null),
        'contact_no' => $fim4($u->contact_no ?? null),
        'reconhecido_pela_jana' => $reconhecido !== null,
    ],
    'login_wagner_01' => $wagner01 === null ? null : [
        'id' => (int) $wagner01->id,
        'business_id' => (int) $wagner01->business_id,
        'e_o_owner' => (int) $wagner01->id === $ownerId,
        'contact_number' => $fim4($wagner01->contact_number),
        'contact_no' => $fim4($wagner01->contact_no),
    ],
    'canal_de_saida' => $canal === null ? null : [
        'id' => (int) $canal->id,
        'tipo' => (string) $canal->type,
        'numero' => $fim4($canal->display_identifier ?? null),
        'status' => (string) $canal->status,
        'saude' => (string) ($canal->channel_health ?? ''),
    ],
    'situacao' => $situacao,
];

if ($reconhecido === null) {
    $saida['enviou'] = false;
    $saida['impede'] = 'a Jana não reconhece o dono da empresa 1 (owner_id ativo, login liberado e papel Admin#1)';
} elseif (! $situacao['pronto']) {
    $saida['enviou'] = false;
    $saida['impede'] = 'canal não está pronto: ' . (string) $situacao['motivo'];
} else {
    $texto = "Teste da Jana: este é o aviso no seu WhatsApp. Daqui saem o resumo da manhã e o que precisar do seu sim. Não precisa responder.";
    $r = app(AvisaUsuarioWhatsapp::class)->avisarUsuario(EMPRESA, (int) $reconhecido, $texto, $texto);
    $saida['enviou'] = (bool) $r['enviado'];
    $saida['motivo'] = $r['motivo'];
}

echo json_encode($saida, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) . "\n";
