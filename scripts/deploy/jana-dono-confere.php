<?php

/**
 * Confere, só lendo, quem o sistema tem como dono da empresa 1 e por que a Jana não o reconhece
 * (DonoDaEmpresa: usuário de business.owner_id, da própria empresa, ativo, com login liberado e
 * com o papel Admin#1). Não grava nada. Não imprime e-mail nem telefone.
 *
 * Uso: php scripts/deploy/jana-dono-confere.php
 * Imprime JSON jana-dono-confere/v1. Tier 0: a empresa está escrita aqui (1) e entra em toda consulta.
 */

use App\User;
use Illuminate\Support\Facades\DB;
use Modules\Forja\Services\Motor\Celular\DonoDaEmpresa;

$base = dirname(__DIR__, 2);
require $base . '/vendor/autoload.php';
$app = require $base . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

const EMPRESA = 1;

$admins = array_values(array_filter(array_map('trim', explode(',', (string) config('constants.administrator_usernames')))));
$ownerId = (int) DB::table('business')->where('id', EMPRESA)->value('owner_id');

$descreve = function (?User $u) use ($admins): ?array {
    if ($u === null) {
        return null;
    }

    return [
        'id'              => (int) $u->id,
        'nome'            => trim((string) $u->first_name . ' ' . (string) $u->last_name),
        'login'           => (string) $u->username,
        'business_id'     => (int) $u->business_id,
        'status'          => (string) $u->status,
        'allow_login'     => (int) $u->allow_login,
        'papeis'          => $u->getRoleNames()->values()->all(),
        'tem_admin_1'     => $u->hasRole('Admin#' . EMPRESA),
        'e_superadmin'    => in_array((string) $u->username, $admins, true),
        'dono_pela_jana'  => app(DonoDaEmpresa::class)->confere(EMPRESA, (int) $u->id),
    ];
};

$owner = $ownerId > 0 ? User::query()->whereKey($ownerId)->first() : null;
$falta = [];
if ($owner === null) {
    $falta[] = 'business.owner_id da empresa 1 não aponta para um usuário que existe';
} else {
    if ((int) $owner->business_id !== EMPRESA) $falta[] = 'o usuário é de outra empresa (business_id ' . (int) $owner->business_id . ')';
    if ((string) $owner->status !== 'active') $falta[] = 'status não é active (' . (string) $owner->status . ')';
    if ((int) $owner->allow_login !== 1) $falta[] = 'login não liberado (allow_login=' . (int) $owner->allow_login . ')';
    if (! $owner->hasRole('Admin#' . EMPRESA)) $falta[] = 'sem o papel Admin#1';
}

// Login que o [W] diz ser o dele (2026-12-15): qual id tem, e se é o dono cadastrado.
$loginDoWagner = User::query()->where('username', 'Wagner-01')->first();

// Superadmins com usuário na empresa 1 (candidatos óbvios a "o usuário do Wagner").
$superDaEmpresa = User::query()->where('business_id', EMPRESA)->whereIn('username', $admins ?: ['__nenhum__'])->get();

echo json_encode([
    'formato'          => 'jana-dono-confere/v1',
    'empresa'          => EMPRESA,
    'owner_id'         => $ownerId,
    'dono_cadastrado'  => $descreve($owner),
    'falta'            => $falta,
    'login_wagner_01'  => $descreve($loginDoWagner),
    'wagner_01_e_o_owner' => $loginDoWagner !== null && (int) $loginDoWagner->id === $ownerId,
    'superadmins_na_empresa_1' => $superDaEmpresa->map($descreve)->values()->all(),
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
