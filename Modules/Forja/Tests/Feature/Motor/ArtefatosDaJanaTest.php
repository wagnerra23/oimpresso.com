<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Modules\Forja\Entities\Motor\Trabalho;
use Modules\Forja\Services\Motor\Gerente\ArtefatosDoDono;

uses(Tests\TestCase::class);

require_once __DIR__.'/../../Support/gerente-do-motor.php';

/**
 * UC-JUNICA-54 — Artefatos na tela única da Jana: o resultado de cada tarefa longa feita, o mais
 * novo primeiro, com "Novo" até a pessoa abrir. Duas empresas (1 e 2, nunca a 4); só roda no
 * sqlite :memory: (tabelas do motor montadas pelo gerente-do-motor). Relógio: 16/12/2026.
 */
function artAgora(): CarbonImmutable
{
    return CarbonImmutable::parse('2026-12-16 10:00', 'America/Sao_Paulo');
}

function artTrabalho(int $biz, string $titulo, ?string $terminou, string $tipo = 'trabalho_longo', string $estado = Trabalho::FEITO, bool $comRelatorio = true): Trabalho
{
    return Trabalho::query()->create([
        'business_id'  => $biz,
        'user_id'      => $biz === 1 ? 7 : 8,
        'chave'        => 'art:'.$biz.':'.$titulo,
        'origem'       => Trabalho::ORIGEM_CONVERSA,
        'tipo'         => $tipo,
        'titulo'       => $titulo,
        'estado'       => $estado,
        'proxima_acao' => '',
        'passos'       => [],
        'dados'        => $comRelatorio ? ['relatorio' => ['frase' => "Resultado de {$titulo}.", 'tabelas' => []]] : [],
        'concluido_em' => $terminou === null ? null : CarbonImmutable::parse($terminou, 'America/Sao_Paulo'),
    ]);
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('tabelas do motor só no sqlite :memory:');
    }
    Carbon::setTestNow(artAgora());
    gerenteMontar();
});

it('UC-JUNICA-54 · [T0] Artefatos traz só as tarefas longas feitas com resultado, da própria empresa, a mais nova primeiro', function () {
    artTrabalho(1, 'Clientes parados', '2026-12-10 09:00');
    artTrabalho(1, 'OS atrasadas', '2026-12-15 16:40');
    artTrabalho(1, 'Ainda trabalhando', null, estado: Trabalho::TRABALHANDO);
    artTrabalho(1, 'Cobrança simples', '2026-12-15 10:00', tipo: 'cobrar_vencidos');
    artTrabalho(1, 'Cancelada sem ler nada', '2026-12-15 11:00', comRelatorio: false);
    artTrabalho(2, 'Da outra empresa', '2026-12-16 08:00');

    $lista = app(ArtefatosDoDono::class)->lista(1, artAgora());

    expect(array_column($lista, 'titulo'))->toBe(['OS atrasadas', 'Clientes parados'])
        ->and(array_keys($lista[0]))->toBe(['id', 'titulo', 'terminado_em', 'novo', 'relatorio'])
        ->and($lista[0]['relatorio']['frase'])->toBe('Resultado de OS atrasadas.')
        ->and(array_column(app(ArtefatosDoDono::class)->lista(2, artAgora()), 'titulo'))->toBe(['Da outra empresa'])
        ->and(app(ArtefatosDoDono::class)->lista(0, artAgora()))->toBe([]);
});

it('UC-JUNICA-54 · [T0] "Novo" até abrir, só para o que terminou nos últimos 14 dias; abrir artefato de outra empresa não marca', function () {
    $recente = artTrabalho(1, 'Recente', '2026-12-15 16:40');
    artTrabalho(1, 'Velho', '2026-11-20 09:00');
    $daOutra = artTrabalho(2, 'Da outra empresa', '2026-12-16 08:00');
    $art = app(ArtefatosDoDono::class);
    $novos = fn (int $biz): array => array_column(array_filter($art->lista($biz, artAgora()), fn (array $a): bool => $a['novo']), 'titulo');

    expect($novos(1))->toBe(['Recente']);

    expect($art->marcarAberto(1, (int) $daOutra->id, artAgora()))->toBeFalse()
        ->and($novos(2))->toBe(['Da outra empresa']);

    expect($art->marcarAberto(1, (int) $recente->id, artAgora()))->toBeTrue()
        ->and($novos(1))->toBe([])
        ->and($recente->fresh()->dados['relatorio']['frase'])->toBe('Resultado de Recente.')
        ->and(app('router')->getRoutes()->getByName('forja.motor.artefato.aberto')?->uri())->toBe('forja/motor/artefatos/{trabalho}/aberto');
});

it('UC-JUNICA-54 · Artefatos fica atrás da própria chave, por empresa', function () {
    config(['feature-flags.forced_on' => '']);
    expect(ArtefatosDoDono::ligada(1))->toBeFalse();

    config(['feature-flags.forced_on' => ArtefatosDoDono::CHAVE]);
    expect(ArtefatosDoDono::ligada(1))->toBeTrue()
        ->and(ArtefatosDoDono::ligada(0))->toBeFalse();
});

/** Artefato com uma tabela de 2 linhas, para Corrigir (UC-JUNICA-60). */
function artComTabela(int $biz, string $titulo): Trabalho
{
    $t = artTrabalho($biz, $titulo, '2026-12-15 16:40');
    $t->dados = ['relatorio' => [
        'frase'   => 'São 2 OS atrasadas.',
        'tabelas' => [['titulo' => 'OS atrasadas', 'colunas' => ['OS', 'Dias'], 'linhas' => [['OS 10', 3], ['OS 11', 5]]]],
        'origens' => [], 'numeros' => [['numero' => '2', 'de' => 'OS atrasadas']], 'redigido_por' => 'regra', 'barrado' => false, 'parcial' => false, 'propostas' => null,
    ]];
    $t->save();

    return $t;
}

it('UC-JUNICA-60 · [T0] Corrigir salva uma versão nova e a anterior continua; artefato de outra empresa não se corrige', function () {
    $a = artComTabela(98, 'OS atrasadas');
    $daOutra = artComTabela(99, 'Da outra empresa');
    $art = app(ArtefatosDoDono::class);
    $tabelas = [[['OS 10', '3'], ['OS 11', '6']]];

    expect($art->corrigir(98, (int) $a->id, 7, ['frase' => 'São 2 OS atrasadas, a pior com 6 dias.', 'tabelas' => $tabelas], artAgora()))->toBe(2)
        ->and($art->corrigir(98, (int) $a->id, 7, ['frase' => 'Agora sim.', 'tabelas' => $tabelas], artAgora()))->toBe(3)
        ->and($art->corrigir(98, (int) $daOutra->id, 7, ['frase' => 'Invadi.', 'tabelas' => $tabelas], artAgora()))->toBeNull()
        ->and($art->corrigir(99, (int) $a->id, 8, ['frase' => 'Invadi.', 'tabelas' => $tabelas], artAgora()))->toBeNull();

    $item = $art->comVersoes(98, $art->lista(98, artAgora()))[0];
    expect(array_column($item['versoes'], 'numero'))->toBe([1, 2, 3])
        ->and(array_column($item['versoes'], 'origem'))->toBe(['jana', 'correcao', 'correcao'])
        ->and($item['versoes'][0]['relatorio']['frase'])->toBe('São 2 OS atrasadas.')
        ->and($item['versoes'][1]['relatorio']['frase'])->toBe('São 2 OS atrasadas, a pior com 6 dias.')
        ->and($item['relatorio']['frase'])->toBe('Agora sim.')
        // A célula igual guarda o valor de antes; a mudada vem como foi escrita; a origem dos números deixa de valer.
        ->and($item['relatorio']['tabelas'][0]['linhas'])->toBe([['OS 10', 3], ['OS 11', '6']])
        ->and($item['relatorio']['numeros'])->toBe([])
        ->and($item['relatorio']['redigido_por'])->toBe('dono')
        ->and($a->fresh()->dados['relatorio']['frase'])->toBe('São 2 OS atrasadas.')
        ->and(array_column($art->comVersoes(99, $art->lista(99, artAgora()))[0]['versoes'], 'numero'))->toBe([1]);
});

it('UC-JUNICA-60 · Corrigir não muda colunas nem linhas, não aceita frase vazia e, sem mudança, não cria versão', function () {
    $a = artComTabela(98, 'OS atrasadas');
    $art = app(ArtefatosDoDono::class);
    $igual = [[['OS 10', '3'], ['OS 11', '5']]];

    expect($art->corrigir(98, (int) $a->id, 7, ['frase' => ' São 2 OS atrasadas. ', 'tabelas' => $igual], artAgora()))->toBe(0)
        ->and(fn () => $art->corrigir(98, (int) $a->id, 7, ['frase' => '  ', 'tabelas' => $igual], artAgora()))->toThrow(InvalidArgumentException::class, 'A frase não pode ficar vazia.')
        ->and(fn () => $art->corrigir(98, (int) $a->id, 7, ['frase' => 'x', 'tabelas' => [[['OS 10', '3']]]], artAgora()))->toThrow(InvalidArgumentException::class, 'A tabela mudou')
        ->and(fn () => $art->corrigir(98, (int) $a->id, 7, ['frase' => 'x', 'tabelas' => [[['OS 10', '3', 'a mais'], ['OS 11', '5']]]], artAgora()))->toThrow(InvalidArgumentException::class, 'A tabela mudou')
        ->and(fn () => $art->corrigir(98, (int) $a->id, 7, ['frase' => 'x', 'tabelas' => [[['OS 10', str_repeat('9', 201)], ['OS 11', '5']]]], artAgora()))->toThrow(InvalidArgumentException::class, 'Uma célula passou');

    expect(array_column($art->comVersoes(98, $art->lista(98, artAgora()))[0]['versoes'], 'numero'))->toBe([1]);
});

it('UC-JUNICA-60 · Corrigir fica atrás da própria chave, que só vale com Artefatos ligado', function () {
    config(['feature-flags.forced_on' => ArtefatosDoDono::CHAVE]);
    expect(ArtefatosDoDono::corrigirLigada(98))->toBeFalse();

    config(['feature-flags.forced_on' => ArtefatosDoDono::CHAVE_CORRIGIR]);
    expect(ArtefatosDoDono::corrigirLigada(98))->toBeFalse();

    config(['feature-flags.forced_on' => ArtefatosDoDono::CHAVE.','.ArtefatosDoDono::CHAVE_CORRIGIR]);
    expect(ArtefatosDoDono::corrigirLigada(98))->toBeTrue()
        ->and(ArtefatosDoDono::corrigirLigada(0))->toBeFalse()
        ->and(app('router')->getRoutes()->getByName('forja.motor.artefato.corrigir')?->uri())->toBe('forja/motor/artefatos/{trabalho}/corrigir');
});
