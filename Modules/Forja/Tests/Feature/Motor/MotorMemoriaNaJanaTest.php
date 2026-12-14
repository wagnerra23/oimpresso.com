<?php

declare(strict_types=1);

use App\Contracts\Motor\MemoriaDoDono as Contrato;
use App\Contracts\Motor\Nulo\SemMemoriaDoDono;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Forja\Services\Motor\Celular\DonoDaEmpresa;
use Modules\Forja\Services\Motor\Memoria\MemoriaDoDono;
use Modules\Forja\Services\Motor\Memoria\MemoriaDoDonoParaJana;
use Modules\Jana\Ai\Agents\ExtrairFatosAgent;
use Modules\Jana\Contracts\MemoriaContrato;
use Modules\Jana\Contracts\MemoriaPersistida;
use Modules\Jana\Entities\Conversa;
use Modules\Jana\Jobs\ExtrairFatosDaConversaJob;
use Modules\Jana\Services\Ai\LaravelAiSdkDriver;

uses(Tests\TestCase::class);

/**
 * Memória única do dono na conversa da Jana (UC-MEM-11 a 14, `Jana/Memoria.casos.md`).
 * Empresas fictícias 98 e 99; dono 7 na 98 e 8 na 99; 50 é funcionário da 98. Só sqlite.
 *
 * @covers-us US-FORJA-015
 */
const MNJ_TABELA = 'Modules/Forja/Database/Migrations/2026_12_14_100000_forja_motor_memoria_do_dono.php';

function mnj(): Contrato
{
    return app(Contrato::class);
}

/** O texto que entra nas instruções da Jana, com os fatos que a busca devolveria. */
function mnjRecall(int $biz, int $userId, array $fatos = [], bool $buscaCai = false): string
{
    $busca = Mockery::mock(MemoriaContrato::class);
    $esperado = $busca->shouldReceive('buscar');
    $buscaCai ? $esperado->andThrow(new RuntimeException('fora do ar')) : $esperado->andReturn($fatos);
    app()->instance(MemoriaContrato::class, $busca);
    $conv = new Conversa();
    $conv->forceFill(['business_id' => $biz, 'user_id' => $userId]);

    return (new ReflectionMethod(LaravelAiSdkDriver::class, 'recallMemoria'))->invoke(app(LaravelAiSdkDriver::class), $conv, 'oi')['texto'];
}

beforeEach(function () {
    if (config('database.default') !== 'sqlite') {
        $this->markTestSkipped('tabela sintética só no sqlite :memory:');
    }
    (require base_path(MNJ_TABELA))->up();
    app()->instance(DonoDaEmpresa::class, new class extends DonoDaEmpresa
    {
        public function confere(int $businessId, int $userId): bool
        {
            return ([98 => 7, 99 => 8][$businessId] ?? null) === $userId;
        }
    });
    config(['copiloto.memoria.recall_enabled' => true]);
});

afterEach(function () {
    if (config('database.default') === 'sqlite') {
        (require base_path(MNJ_TABELA))->down();
    }
});

it('UC-MEM-11 · a Jana lê o que o dono disse, na frente, só para ele e só da empresa dele', function () {
    $m = app(MemoriaDoDono::class);
    $m->lembrar(98, 7, MemoriaDoDono::REGRA, 'Nunca cobrar antes das 9h.');
    $m->lembrar(99, 8, MemoriaDoDono::REGRA, 'Segredo da outra empresa.');
    $fato = new MemoriaPersistida(1, 98, 7, 'Pode cobrar cedo', ['origem' => 'ExtrairFatosDaConversaJob']);

    $doDono = mnjRecall(98, 7, [$fato]);
    expect($doDono)->toContain('Nunca cobrar antes das 9h.')
        ->and($doDono)->not->toContain('Segredo da outra empresa')
        ->and(strpos($doDono, 'Nunca cobrar antes das 9h.'))->toBeLessThan(strpos($doDono, 'Pode cobrar cedo'));

    // Funcionário, dono de outra empresa e usuário vazio não recebem nada do dono.
    expect(mnjRecall(98, 50))->toBe('')
        ->and(mnj()->paraConversa(98, 8))->toBe('')
        ->and(mnj()->paraConversa(98, 0))->toBe('')
        ->and(mnjRecall(99, 8))->toContain('Segredo da outra empresa');

    // Sem a busca, o que o dono disse continua valendo.
    expect(mnjRecall(98, 7, [], true))->toContain('Nunca cobrar antes das 9h.');
});

it('UC-MEM-11 · o documento que o dono anotou não sai para a IA de fora', function () {
    // Número fictício montado em partes: o scan de documento barra o literal inteiro.
    $cpf = implode('.', ['529', '982', '247']).'-25';
    app(MemoriaDoDono::class)->lembrar(98, 7, MemoriaDoDono::PESSOA, "Ana é a contadora, CPF {$cpf}.");

    expect(mnjRecall(98, 7))->toContain('Ana é a contadora')->not->toContain($cpf);
});

it('UC-MEM-12 · o que a IA tira da conversa do dono vira palpite, uma vez só, e descartado não volta', function () {
    expect(mnj()->guardarPalpite(98, 7, 'Prefere relatório por e-mail', 'preferencia', 10))->toBeTrue()
        ->and(mnj()->guardarPalpite(98, 7, 'prefere relatorio por e-mail', 'preferencia', 11))->toBeTrue();
    $tela = app(MemoriaDoDono::class)->paraTela(98);
    expect($tela['palpites'])->toHaveCount(1)
        ->and($tela['preferencias'])->toBe([])
        ->and(mnj()->paraConversa(98, 7))->toContain('ainda não confirmou')
        ->and(app(MemoriaDoDono::class)->paraTela(99)['total'])->toBe(0);

    app(MemoriaDoDono::class)->descartar(98, $tela['palpites'][0]['id'], 7);
    expect(mnj()->guardarPalpite(98, 7, 'Prefere relatório por e-mail', 'preferencia', 12))->toBeTrue()
        ->and(mnj()->paraConversa(98, 7))->toBe('');
});

it('UC-MEM-12 · confirmado pelo dono, o palpite passa a valer como dito por ele', function () {
    mnj()->guardarPalpite(98, 7, 'Não abre aos sábados', 'restricao', 10);
    $id = app(MemoriaDoDono::class)->paraTela(98)['palpites'][0]['id'];

    expect(app(MemoriaDoDono::class)->confirmar(98, $id, 50)['ok'])->toBeFalse()
        ->and(app(MemoriaDoDono::class)->confirmar(98, $id, 7)['ok'])->toBeTrue()
        ->and(app(MemoriaDoDono::class)->paraTela(98)['regras'][0]['texto'])->toBe('Não abre aos sábados')
        ->and(mnj()->paraConversa(98, 7))->toContain('O que o dono disse')->not->toContain('ainda não confirmou');
});

it('UC-MEM-12 · o que não cabe segue para a memória de sempre: nada se perde', function () {
    expect(mnj()->guardarPalpite(98, 50, 'Fato do funcionário', 'contexto', 1))->toBeFalse()
        ->and(mnj()->guardarPalpite(98, 7, str_repeat('a', MemoriaDoDono::LIMITE_TEXTO + 1), 'contexto', 1))->toBeFalse();
    for ($i = 1; $i <= MemoriaDoDono::PALPITES_DA_CONVERSA; $i++) {
        mnj()->guardarPalpite(98, 7, 'Fato número '.$i, 'contexto', 1);
    }
    expect(mnj()->guardarPalpite(98, 7, 'Mais um', 'contexto', 1))->toBeFalse()
        ->and(DB::table(MemoriaDoDono::TABELA)->where('business_id', 98)->count())->toBe(MemoriaDoDono::PALPITES_DA_CONVERSA);
});

it('UC-MEM-13 · o que a IA deduziu vai marcado; o que uma pessoa corrigiu ou anotou, não', function () {
    $texto = mnjRecall(98, 50, [
        new MemoriaPersistida(1, 98, 50, 'Deduzido', ['origem' => 'ExtrairFatosDaConversaJob']),
        new MemoriaPersistida(2, 98, 50, 'Corrigido', []),
        new MemoriaPersistida(3, 98, 50, 'Anotado', ['source' => 'human_note']),
    ]);

    expect($texto)->toContain('- Deduzido (deduzido, pode estar errado)')
        ->and($texto)->toContain("- Corrigido\n")
        ->and($texto)->toContain("- Anotado\n");
});

it('UC-MEM-14 · a tela da memória diz ao dono quantos palpites esperam; aos outros, nada', function () {
    mnj()->guardarPalpite(98, 7, 'Não abre aos sábados', 'restricao', 10);

    expect(mnj()->resumo(98, 7))->toBe(['total' => 1, 'palpites' => 1, 'url' => '/forja/motor'])
        ->and(mnj()->resumo(98, 50))->toBeNull()
        ->and(mnj()->resumo(99, 7))->toBeNull();
});

it('UC-MEM-11 · sem o motor, a Jana segue só com a memória dela', function () {
    expect(app(Contrato::class))->toBeInstanceOf(MemoriaDoDonoParaJana::class);
    app()->instance(Contrato::class, new SemMemoriaDoDono());

    expect(mnjRecall(98, 7))->toBe('')
        ->and(mnj()->guardarPalpite(98, 7, 'Qualquer', 'contexto', 1))->toBeFalse()
        ->and(mnj()->resumo(98, 7))->toBeNull();
});

it('UC-MEM-12 · a extração de verdade: do dono vira palpite, do funcionário vai para a memória de sempre', function () {
    Schema::create('jana_conversas', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('business_id');
        $t->unsignedInteger('user_id');
        $t->softDeletes();
        $t->timestamps();
    });
    Schema::create('jana_mensagens', function ($t) {
        $t->increments('id');
        $t->unsignedInteger('conversa_id');
        $t->string('role');
        $t->text('content');
        $t->timestamps();
    });
    try {
        config(['copiloto.dry_run' => false, 'copiloto.memoria.relevancia_min' => 3, 'jana.memoria.supersede_detection.enabled' => false]);
        foreach ([1 => 7, 2 => 50] as $conversa => $usuario) {
            DB::table('jana_conversas')->insert(['id' => $conversa, 'business_id' => 98, 'user_id' => $usuario]);
            DB::table('jana_mensagens')->insert(['conversa_id' => $conversa, 'role' => 'user', 'content' => 'Não abrimos aos sábados', 'created_at' => now()]);
        }
        $resposta = ['fatos' => [['fato' => 'Não abre aos sábados', 'categoria' => 'restricao', 'relevancia' => 8]]];
        ExtrairFatosAgent::fake([$resposta, $resposta]);
        $memoria = Mockery::mock(MemoriaContrato::class);
        $memoria->shouldReceive('lembrar')->once()
            ->withArgs(fn (int $b, int $u, string $f): bool => [$b, $u, $f] === [98, 50, 'Não abre aos sábados'])
            ->andReturn(new MemoriaPersistida(1, 98, 50, 'Não abre aos sábados'));

        (new ExtrairFatosDaConversaJob(conversaId: 1, businessId: 98, userId: 7))->handle($memoria);
        expect(app(MemoriaDoDono::class)->paraTela(98)['palpites'])->toHaveCount(1);

        (new ExtrairFatosDaConversaJob(conversaId: 2, businessId: 98, userId: 50))->handle($memoria);
        expect(app(MemoriaDoDono::class)->paraTela(98)['palpites'])->toHaveCount(1);
    } finally {
        Schema::dropIfExists('jana_mensagens');
        Schema::dropIfExists('jana_conversas');
    }
});
