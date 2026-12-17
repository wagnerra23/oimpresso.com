<?php

declare(strict_types=1);

use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Modules\Forja\Entities\Motor\Trabalho;
use Modules\Forja\Services\Motor\Gerente\ArtefatoDaConversa;
use Modules\Forja\Services\Motor\Gerente\ArtefatosDoDono;
use Modules\Forja\Services\Motor\Gerente\TrabalhosDoGerente;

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
        ->and(array_keys($lista[0]))->toBe(['id', 'titulo', 'terminado_em', 'novo', 'relatorio', 'max_frase'])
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

it('UC-JUNICA-54 · Artefatos vale para toda empresa, sem chave (decisão [W] 2026-12-17)', function () {
    config(['feature-flags.forced_on' => '']);
    expect(ArtefatosDoDono::ligada(98))->toBeTrue()
        ->and(ArtefatosDoDono::ligada(99))->toBeTrue()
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

it('UC-JUNICA-60 · Corrigir vale onde Artefatos vale, sem chave própria (decisão [W] 2026-12-17)', function () {
    config(['feature-flags.forced_on' => '']);
    expect(ArtefatosDoDono::corrigirLigada(98))->toBeTrue()
        ->and(ArtefatosDoDono::corrigirLigada(0))->toBeFalse()
        ->and(app('router')->getRoutes()->getByName('forja.motor.artefato.corrigir')?->uri())->toBe('forja/motor/artefatos/{trabalho}/corrigir');
});

/** IA simulada para Pedir uma mudança (UC-JUNICA-61): devolve o arquivo que o teste mandar. */
function artIaMuda(?array $resposta): object
{
    $ia = new class($resposta) extends \Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\IaDoTrabalhador {
        /** @var list<array<string, mixed>> */
        public array $recebeu = [];

        public function __construct(public ?array $resposta) {}

        public function disponivel(): bool
        {
            return true;
        }

        public function mudar(int $businessId, string $pedido, array $arquivo): ?array
        {
            $this->recebeu[] = ['business_id' => $businessId, 'pedido' => $pedido, 'arquivo' => $arquivo];

            return $this->resposta === null ? null : [...$this->resposta, 'custo' => 0.01];
        }
    };
    app()->instance(\Modules\Forja\Services\Motor\Gerente\TrabalhoLongo\IaDoTrabalhador::class, $ia);

    return $ia;
}

it('UC-JUNICA-61 · [T0] a mudança só pode tirar, reordenar, filtrar ou renomear o que está no arquivo', function () {
    $arquivo = ['frase' => 'São 2 OS atrasadas.', 'tabelas' => [['titulo' => 'OS atrasadas', 'colunas' => ['OS', 'Dias'], 'linhas' => [['OS 10', 3], ['OS 11', 5]]]]];
    $conferir = fn (string $frase, array $tabelas): ?array => \Modules\Forja\Services\Motor\Gerente\MudancaNoArtefato::conferir($arquivo, $frase, $tabelas);

    expect($conferir('A pior tem 5 dias.', [['titulo' => 'A pior', 'colunas' => ['Dias', 'Ordem'], 'linhas' => [['5', 'OS 11']]]]))
        ->toBe([['titulo' => 'A pior', 'colunas' => ['Dias', 'Ordem'], 'linhas' => [['5', 'OS 11']]]])
        // Valor inventado, linha a mais, linha torta e número que não está no arquivo derrubam a mudança.
        ->and($conferir('São 2.', [['titulo' => 'x', 'colunas' => ['OS'], 'linhas' => [['OS 12']]]]))->toBeNull()
        ->and($conferir('São 2.', [['titulo' => 'x', 'colunas' => ['OS'], 'linhas' => [['OS 10'], ['OS 11'], ['OS 10']]]]))->toBeNull()
        ->and($conferir('São 2.', [['titulo' => 'x', 'colunas' => ['OS', 'Dias'], 'linhas' => [['OS 10']]]]))->toBeNull()
        ->and($conferir('A soma dá 8 dias.', [['titulo' => 'x', 'colunas' => ['OS'], 'linhas' => [['OS 10']]]]))->toBeNull()
        ->and($conferir('', []))->toBeNull();
});

it('UC-JUNICA-61 · [T0] o pedido vira tarefa da Jana, volta como versão nova e a anterior fica; de outra empresa não muda', function () {
    $a = artComTabela(98, 'OS atrasadas');
    $daOutra = artComTabela(99, 'Da outra empresa');
    $ia = artIaMuda(['frase' => 'A pior tem 5 dias.', 'tabelas' => [['titulo' => 'A pior', 'colunas' => ['OS', 'Dias'], 'linhas' => [['OS 11', '5']]]]]);
    $trabalhos = app(\Modules\Forja\Services\Motor\Gerente\TrabalhosDoGerente::class);

    $r = $trabalhos->criarMudancaDeArtefato(98, 7, (int) $a->id, 'OS atrasadas', 'só a pior');
    $t = $r['trabalho']->fresh();
    $item = app(ArtefatosDoDono::class)->comVersoes(98, app(ArtefatosDoDono::class)->lista(98, artAgora()))[0];

    expect($r['status'])->toBe('criado')
        ->and($t->estado)->toBe(Trabalho::FEITO)
        ->and($t->titulo)->toBe('Mudar o arquivo: OS atrasadas')
        ->and($t->resultado)->toBe('Salvei como versão 2 em Artefatos.')
        ->and(array_column($item['versoes'], 'origem'))->toBe(['jana', 'mudanca'])
        ->and($item['relatorio']['frase'])->toBe('A pior tem 5 dias.')
        ->and($item['versoes'][0]['relatorio']['frase'])->toBe('São 2 OS atrasadas.')
        ->and($ia->recebeu[0]['arquivo']['frase'])->toBe('São 2 OS atrasadas.')
        ->and(array_column($ia->recebeu, 'business_id'))->toBe([98]);

    // O id de um artefato de outra empresa, na tarefa da empresa 98, não acha nada e não grava.
    $invasao = $trabalhos->criarMudancaDeArtefato(98, 7, (int) $daOutra->id, 'x', 'muda tudo')['trabalho']->fresh();
    expect($invasao->estado)->toBe(Trabalho::PARADO)
        ->and($invasao->motivo)->toBe('Não achei mais o arquivo.')
        ->and(array_column(app(ArtefatosDoDono::class)->comVersoes(99, app(ArtefatosDoDono::class)->lista(99, artAgora()))[0]['versoes'], 'numero'))->toBe([1]);
});

it('UC-JUNICA-61 · mudança que inventa dado para a tarefa com o motivo e não grava versão; pedido repetido não vira duas tarefas', function () {
    $a = artComTabela(98, 'OS atrasadas');
    artIaMuda(['frase' => 'São 9 OS.', 'tabelas' => []]);
    $trabalhos = app(\Modules\Forja\Services\Motor\Gerente\TrabalhosDoGerente::class);

    $t = $trabalhos->criarMudancaDeArtefato(98, 7, (int) $a->id, 'OS atrasadas', 'diz que são 9')['trabalho']->fresh();
    expect($t->estado)->toBe(Trabalho::PARADO)
        ->and($t->motivo)->toBe('A mudança usaria um dado que não está no arquivo. Ficou como estava.')
        ->and(array_column(app(ArtefatosDoDono::class)->comVersoes(98, app(ArtefatosDoDono::class)->lista(98, artAgora()))[0]['versoes'], 'numero'))->toBe([1]);

    \Illuminate\Support\Facades\Queue::fake();
    $primeiro = $trabalhos->criarMudancaDeArtefato(98, 7, (int) $a->id, 'OS atrasadas', 'só a pior');
    $segundo = $trabalhos->criarMudancaDeArtefato(98, 7, (int) $a->id, 'OS atrasadas', 'só a pior');
    expect([$primeiro['status'], $segundo['status']])->toBe(['criado', 'ja_existe'])
        ->and($segundo['trabalho']->id)->toBe($primeiro['trabalho']->id)
        ->and(app(ArtefatosDoDono::class)->comMudancas(98, app(ArtefatosDoDono::class)->lista(98, artAgora()))[0])
        ->toMatchArray(['pedir_mudanca' => true, 'mudando' => 'só a pior']);
    \Illuminate\Support\Facades\Queue::assertPushed(\Modules\Forja\Jobs\Motor\MudarArtefatoJob::class, 1);
});

it('UC-JUNICA-61 · Pedir uma mudança vale onde Artefatos vale, sem chave própria (decisão [W] 2026-12-17)', function () {
    config(['feature-flags.forced_on' => '']);
    expect(ArtefatosDoDono::mudancaLigada(98))->toBeTrue()
        ->and(ArtefatosDoDono::mudancaLigada(0))->toBeFalse()
        ->and(app('router')->getRoutes()->getByName('forja.motor.artefato.mudanca')?->uri())->toBe('forja/motor/artefatos/{trabalho}/mudanca');
});

// UC-JUNICA-63 — o que a Jana monta pela conversa entra em Artefatos.
function artResposta(): string
{
    return "Aqui está o relatório das vendas do mês:\n\n| Semana | Vendas |\n|---|---|\n| 1 a 6 | **27.590** |\n| 7 a 13 | 21.310 |\n\nA segunda semana vendeu menos que a primeira.";
}

it('UC-JUNICA-63 · só pedido de montar arquivo vira artefato; pergunta, orçamento e resposta curta não', function () {
    expect(ArtefatoDaConversa::ehPedidoDeMontar('Faça um relatório das vendas do mês'))->toBeTrue()
        ->and(ArtefatoDaConversa::ehPedidoDeMontar('Jana, monta uma tabela dos clientes que mais compraram'))->toBeTrue()
        ->and(ArtefatoDaConversa::ehPedidoDeMontar('escreva um texto para o aviso de fim de ano'))->toBeTrue()
        ->and(ArtefatoDaConversa::ehPedidoDeMontar('quanto tem no caixa?'))->toBeFalse()
        ->and(ArtefatoDaConversa::ehPedidoDeMontar('o relatório de ontem ficou bom?'))->toBeFalse()
        ->and(ArtefatoDaConversa::ehPedidoDeMontar('Faça um orçamento de banner 3 x 1 m'))->toBeFalse()
        ->and(ArtefatoDaConversa::titulo('Faça um relatório das vendas do mês.'))->toBe('Relatório das vendas do mês')
        ->and(ArtefatoDaConversa::daResposta('Pronto.'))->toBeNull();

    $r = ArtefatoDaConversa::daResposta(artResposta());
    expect($r['tabelas'])->toBe([['titulo' => '', 'colunas' => ['Semana', 'Vendas'], 'linhas' => [['1 a 6', '27.590'], ['7 a 13', '21.310']]]])
        ->and($r['frase'])->toBe("Aqui está o relatório das vendas do mês:\n\nA segunda semana vendeu menos que a primeira.")
        ->and($r['de_conversa'])->toBeTrue();
});

it('UC-JUNICA-63 · [T0] a resposta pedida vira artefato novo da empresa, uma vez por mensagem, fora de Tarefas; outra empresa não vê', function () {
    $art = app(ArtefatosDoDono::class);
    $guardado = $art->guardarDaConversa(98, 7, 501, 'Faça um relatório das vendas do mês', artResposta(), artAgora());
    $deNovo = $art->guardarDaConversa(98, 7, 501, 'Faça um relatório das vendas do mês', artResposta(), artAgora());

    expect($guardado['titulo'])->toBe('Relatório das vendas do mês')
        ->and($deNovo['id'])->toBe($guardado['id'])
        ->and($art->guardarDaConversa(98, 7, 502, 'quanto vendi no mês?', artResposta(), artAgora()))->toBeNull();

    $lista = $art->lista(98, artAgora());
    expect(array_column($lista, 'titulo'))->toBe(['Relatório das vendas do mês'])
        ->and($lista[0]['novo'])->toBeTrue()
        ->and($lista[0]['relatorio']['tabelas'][0]['linhas'][0])->toBe(['1 a 6', '27.590'])
        ->and($lista[0]['max_frase'])->toBe(ArtefatoDaConversa::MAX_TEXTO)
        ->and($art->lista(99, artAgora()))->toBe([])
        ->and($art->marcarAberto(99, $guardado['id'], artAgora()))->toBeFalse()
        ->and($art->corrigir(99, $guardado['id'], 8, ['frase' => 'Invadi.', 'tabelas' => [[['1', '2'], ['3', '4']]]], artAgora()))->toBeNull()
        ->and(array_column(app(TrabalhosDoGerente::class)->lista(98, artAgora()), 'id'))->not->toContain($guardado['id']);

    // Corrigir aceita texto maior que a frase da tarefa longa.
    $longo = str_repeat('Texto do arquivo. ', 30);
    expect($art->corrigir(98, $guardado['id'], 7, ['frase' => $longo, 'tabelas' => [[['1 a 6', '27.590'], ['7 a 13', '21.310']]]], artAgora()))->toBe(2);
});
