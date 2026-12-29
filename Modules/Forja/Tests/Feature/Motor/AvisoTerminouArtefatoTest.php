<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Modules\Forja\Entities\Motor\Trabalho;
use Modules\Forja\Services\Motor\Gerente\TrabalhosDoGerente;

uses(Tests\TestCase::class);

require_once __DIR__.'/../../Support/gerente-do-motor.php';

/**
 * UC-JUNICA-68 — o aviso "Terminei" da tela única abre o arquivo em Artefatos. O servidor diz, em
 * cada tarefa, qual arquivo ela deixou (`artefato_id`): o próprio trabalho longo feito com resultado,
 * ou o arquivo que o pedido de mudança mudou. Empresas fictícias 98 e 99 (nunca a 4); só no sqlite
 * :memory: (tabelas do motor montadas pelo gerente-do-motor). Quem recebe a lista é só o dono:
 * isso é o portão de `TelaDoDonoDoMotor::trabalhos`, coberto em `TelaUnicaTest` (UC-JUNICA-14).
 */
function avtAgora(): CarbonImmutable
{
    return CarbonImmutable::parse('2026-12-17 10:00', 'America/Sao_Paulo');
}

function avtTrabalho(int $biz, string $titulo, string $tipo = 'trabalho_longo', string $estado = Trabalho::FEITO, array $dados = ['relatorio' => ['frase' => 'Pronto.', 'tabelas' => []]]): Trabalho
{
    return Trabalho::query()->create([
        'business_id'  => $biz,
        'user_id'      => $biz === 98 ? 7 : 8,
        'chave'        => 'avt:'.$biz.':'.$titulo,
        'origem'       => Trabalho::ORIGEM_CONVERSA,
        'tipo'         => $tipo,
        'titulo'       => $titulo,
        'estado'       => $estado,
        'proxima_acao' => '',
        'passos'       => [],
        'dados'        => $dados,
        'concluido_em' => $estado === Trabalho::FEITO ? avtAgora()->subHour() : null,
    ]);
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('tabelas do motor só no sqlite :memory:');
    }
    Carbon::setTestNow(avtAgora());
    gerenteMontar();
});

it('UC-JUNICA-68 · [T0] a tarefa feita diz qual arquivo deixou; sem arquivo ou sem terminar, nenhum; outra empresa não aparece', function () {
    $longa = avtTrabalho(98, 'OS atrasadas');
    $mudanca = avtTrabalho(98, 'Mudar OS atrasadas', 'mudar_artefato', dados: ['artefato_id' => (int) $longa->id]);
    $trabalhando = avtTrabalho(98, 'Ainda lendo', estado: Trabalho::TRABALHANDO);
    $semResultado = avtTrabalho(98, 'Cancelada sem ler', dados: []);
    $cobranca = avtTrabalho(98, 'Cobrança simples', 'cobrar_vencidos');
    $daOutra = avtTrabalho(99, 'Da outra empresa');

    $ids = fn (int $biz): array => array_column(app(TrabalhosDoGerente::class)->lista($biz, avtAgora()), 'artefato_id', 'id');
    $da98 = $ids(98);

    expect($da98[(int) $longa->id])->toBe((int) $longa->id)
        // O pedido de mudança aponta o arquivo que ele mudou, não ele mesmo.
        ->and($da98[(int) $mudanca->id])->toBe((int) $longa->id)
        ->and($da98[(int) $trabalhando->id])->toBeNull()
        ->and($da98[(int) $semResultado->id])->toBeNull()
        ->and($da98[(int) $cobranca->id])->toBeNull()
        ->and(array_key_exists((int) $daOutra->id, $da98))->toBeFalse()
        ->and($ids(99))->toBe([(int) $daOutra->id => (int) $daOutra->id]);
});

it('UC-JUNICA-68 · pedido de mudança sem arquivo guardado não aponta arquivo nenhum', function () {
    $semAlvo = avtTrabalho(98, 'Mudança perdida', 'mudar_artefato', dados: []);

    expect(TrabalhosDoGerente::artefatoDe($semAlvo))->toBeNull();
});
