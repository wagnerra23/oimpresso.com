<?php

/**
 * Envio ao cliente da Jana (ADR 0497) na empresa 1, pelo mesmo caminho do botão da tela
 * "Decisões do dia" (MotorController::envio): grava `forja_motor_politicas.envio_cliente`.
 * Decisão [W] 2026-12-14: ligar só na empresa 1 para testar com números de teste. Cada mensagem
 * ao cliente continua saindo só depois do sim do dono no cartão.
 *
 * Uso: php scripts/deploy/jana-envio-cliente.php ler   → só lê
 *      php scripts/deploy/jana-envio-cliente.php ligar → liga na empresa 1
 *
 * Também conta, só lendo, quantos cartões as fontes de cobrança, lembrete e aviso de atraso
 * proporiam hoje na empresa 1 (o motor não roda, nada é gravado, nenhum nome ou valor sai).
 *
 * Imprime JSON jana-envio-cliente/v1. Tier 0: a empresa está escrita aqui (1) e entra em toda consulta.
 */

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Modules\Forja\Entities\Motor\Politica;
use Modules\Forja\Services\Motor\Acoes\ChaveDeEnvio;
use Modules\Forja\Services\Motor\Coletores\FaturamentoColetor;
use Modules\Forja\Services\Motor\Coletores\OsAtrasadaBloqueio;
use Modules\Forja\Services\Motor\ContextoDoCiclo;
use Modules\Forja\Services\Motor\Fontes\AtrasoPrevistoFonte;
use Modules\Forja\Services\Motor\Fontes\CobrancaVencidosFonte;
use Modules\Forja\Services\Motor\Fontes\OsAtrasadaFonte;

$base = dirname(__DIR__, 2);
require $base . '/vendor/autoload.php';
$app = require $base . '/bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

const EMPRESA = 1;
const CONFERIR = [1, 4, 98, 99];

$modo = (string) ($argv[1] ?? 'ler');
if (! in_array($modo, ['ler', 'ligar'], true)) {
    fwrite(STDERR, "uso: php scripts/deploy/jana-envio-cliente.php ler|ligar\n");
    exit(2);
}

$chave = app(ChaveDeEnvio::class);
$politica = fn (int $biz) => Politica::query()->where('business_id', $biz)->first();

$antes = [
    'politica_existe' => $politica(EMPRESA) !== null,
    'envio_cliente'   => $chave->empresaLigada(EMPRESA),
    'motor_ligado'    => (bool) ($politica(EMPRESA)?->ligado ?? true),
];

$gravou = false;
if ($modo === 'ligar') {
    Politica::query()->updateOrCreate(['business_id' => EMPRESA], ['envio_cliente' => true]);
    Log::info('forja.motor.envio.alterado', ['business_id' => EMPRESA, 'user_id' => 0, 'ligado' => true, 'origem' => 'jana-envio-cliente-liga-biz1']);
    $gravou = true;
}

$depois = [];
foreach (CONFERIR as $biz) {
    $depois[$biz] = ['empresa' => $chave->empresaLigada($biz), 'envio_efetivo' => $chave->ligado($biz)];
}

// Contagem só lendo: as fontes não gravam nada; o contexto fica em memória.
$hoje = CarbonImmutable::now('America/Sao_Paulo')->startOfDay();
$contagem = [];
try {
    $cfg = (array) config('projectmgmt.motor', []);
    $fat30 = app(FaturamentoColetor::class)->ultimos30Dias(EMPRESA, $hoje);
    $bloq = app(OsAtrasadaBloqueio::class)->clientesBloqueados(EMPRESA, $hoje);
    $ctx = new ContextoDoCiclo(EMPRESA, $hoje, $cfg, $politica(EMPRESA), $fat30, $bloq);
    foreach ([CobrancaVencidosFonte::class, AtrasoPrevistoFonte::class, OsAtrasadaFonte::class] as $classe) {
        $fonte = app($classe);
        try {
            $cs = $fonte->candidatas($ctx);
            $contagem[$fonte->acaoTipo()] = [
                'cartoes'        => count($cs),
                'chaves_unicas'  => count(array_unique(array_map(fn ($c) => $c->chave, $cs))),
                'na_lista_envio' => $chave->acaoNaLista($fonte->acaoTipo()),
            ];
        } catch (\Throwable $e) {
            $contagem[$fonte->acaoTipo()] = ['erro' => class_basename($e)];
        }
    }
} catch (\Throwable $e) {
    $contagem = ['erro' => class_basename($e) . ': ' . mb_substr($e->getMessage(), 0, 120)];
}

echo json_encode([
    'formato'        => 'jana-envio-cliente/v1',
    'modo'           => $modo,
    'empresa'        => EMPRESA,
    'sistema_ligado' => $chave->sistemaLigado(),
    'antes'          => $antes,
    'gravou'         => $gravou,
    'depois'         => $depois,
    'candidatas_hoje_empresa_1' => $contagem,
], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE) . "\n";
exit(0);
