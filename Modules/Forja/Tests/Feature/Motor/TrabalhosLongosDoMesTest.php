<?php

declare(strict_types=1);

use App\Contracts\Motor\TrabalhosLongosDoMes;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\TrabalhoLongoReceita;
use Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\TrabalhosLongosDoMesDoMotor;

uses(Tests\TestCase::class);

/**
 * UC-JUNICA-49 (resources/js/Pages/Jana/TelaUnica.casos.md): quantos trabalhos longos a empresa
 * pediu no mês, para Ajustes › Plano da Jana. Empresas fictícias 98 e 99 (ADR 0358). Tabela do
 * gerente pela migration do motor; só no sqlite em memória.
 */
function tldMigration(): object
{
    return require base_path('Modules/Forja/Database/Migrations/2026_12_13_200000_create_forja_motor_gerente_tables.php');
}

function tldTrabalho(int $biz, string $tipo, string $quando, string $estado = 'trabalhando'): void
{
    static $n = 0;
    $n++;
    DB::table('forja_motor_trabalhos')->insert([
        'business_id' => $biz, 'user_id' => 10, 'chave' => "conversa:t{$n}", 'origem' => 'conversa', 'origem_id' => null,
        'tipo' => $tipo, 'titulo' => "t{$n}", 'pedido' => null, 'estado' => $estado, 'proxima_acao' => '',
        'passos' => '[]', 'dados' => '{}', 'created_at' => $quando, 'updated_at' => $quando,
    ]);
}

beforeEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite') {
        $this->markTestSkipped('Cria a tabela do gerente: só no sqlite em memória.');
    }
    tldMigration()->down();
    tldMigration()->up();
});

afterEach(function () {
    if (Schema::hasTable('forja_motor_trabalhos')) {
        tldMigration()->down();
    }
});

it('UC-JUNICA-49 · [T0] conta os trabalhos longos da empresa desde o dia 1º, em qualquer estado', function () {
    $desde = CarbonImmutable::parse('2026-12-01 00:00:00');
    tldTrabalho(98, TrabalhoLongoReceita::TIPO, '2026-12-02 09:00:00');
    tldTrabalho(98, TrabalhoLongoReceita::TIPO, '2026-12-15 18:00:00', 'feito');
    tldTrabalho(98, TrabalhoLongoReceita::TIPO, '2026-12-10 10:00:00', 'parado');      // cancelado também conta
    tldTrabalho(98, TrabalhoLongoReceita::TIPO, '2026-11-30 23:59:59');                // mês passado
    tldTrabalho(98, 'cobrar_vencidos', '2026-12-05 10:00:00');                          // outro tipo de trabalho
    tldTrabalho(99, TrabalhoLongoReceita::TIPO, '2026-12-05 10:00:00');                 // outra empresa

    $contar = new TrabalhosLongosDoMesDoMotor();

    expect($contar->quantos(98, $desde))->toBe(3)
        ->and($contar->quantos(99, $desde))->toBe(1)
        ->and($contar->quantos(0, $desde))->toBe(0);
});

it('UC-JUNICA-49 · com a Forja carregada, a Jana recebe a contagem do motor', function () {
    expect(app(TrabalhosLongosDoMes::class))->toBeInstanceOf(TrabalhosLongosDoMesDoMotor::class);
});
