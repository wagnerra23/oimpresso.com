<?php

declare(strict_types=1);

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Ponto\Entities\Importacao;
use Modules\Ponto\Entities\Marcacao;
use Modules\Ponto\Services\AfdParserService;

/**
 * Importação AFD: conferência do trailer e trilha dos tipos 4, 5 e 6 (Portaria MTP 671/2021,
 * Anexo I; auditoria Ponto 2026-12-22, eixo 4, P2-R3).
 *
 * Fonte do contrato (a norma, não o código):
 *   - o trailer (tipo 9) declara quantos registros de cada tipo o arquivo tem; arquivo com
 *     cabeçalho e sem trailer, ou com menos registros que o declarado, é arquivo truncado;
 *   - tipos 4 (ajuste do relógio), 5 (cadastro de empregado) e 6 (evento sensível) não são
 *     marcação, mas são trilha do REP e não podem sumir em silêncio.
 * Decisão [W] 2026-09-28 mantida: divergência REGISTRA no log, não rejeita o arquivo.
 *
 * Fixture SINTÉTICA, gerada aqui: CPF aleatório a cada caso, nome fictício, nenhum AFD real.
 *
 * @covers-us US-PONTO-002
 *
 * Tier 0 (ADR 0358): tenant fictício 98. NUNCA biz=4, nunca biz=1. Transação revertida no
 * afterEach (`ponto_marcacoes` é append-only por lei).
 */
uses(Tests\TestCase::class);

const ATR_BIZ = 98;
const ATR_DH = '2026-09-24T08:00:00-0300';

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('Triggers append-only de ponto_marcacoes exigem MySQL.');
    }
    foreach (['ponto_marcacoes', 'ponto_colaborador_config', 'ponto_importacoes', 'ponto_reps'] as $t) {
        if (! Schema::hasTable($t)) {
            $this->markTestSkipped("Tabela {$t} ausente.");
        }
    }
    if (! DB::table('business')->where('id', ATR_BIZ)->exists()) {
        $this->markTestSkipped('Tenant fictício 98 não semeado.');
    }

    DB::beginTransaction();

    $this->cpf = str_pad((string) random_int(1, 99999999999), 11, '0', STR_PAD_LEFT);
    $this->userId = DB::table('users')->insertGetId([
        'first_name' => 'ATR Teste', 'username' => 'atr_' . uniqid(), 'password' => 'x',
        'business_id' => ATR_BIZ, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->colabId = DB::table('ponto_colaborador_config')->insertGetId([
        'business_id' => ATR_BIZ, 'user_id' => $this->userId, 'cpf' => $this->cpf,
        'controla_ponto' => 1, 'usa_banco_horas' => 0, 'created_at' => now(), 'updated_at' => now(),
    ]);
    $this->arquivos = [];
});

afterEach(function () {
    if (DB::transactionLevel() > 0) {
        DB::rollBack();
    }
    foreach ($this->arquivos ?? [] as $p) {
        Storage::delete($p);
    }
});

/** Registro 671 com o CRC-16 no fim (tipos 1-5 levam CRC). */
function atrComCrc(string $corpo): string
{
    return $corpo . AfdParserService::crc16Kermit($corpo);
}

function atrCabecalho(): string
{
    $l = '000000000' . '1' . '1' . '11222333000181' . str_repeat(' ', 14)
        . str_pad('EMPRESA FICTICIA ATR', 150) . 'BR512021000999999'
        . '2026-09-24' . '2026-09-24' . '2026-09-25T09:00:00-0300' . '004'
        . '1' . '44555666000199' . str_pad('', 30);
    expect(strlen($l))->toBe(298);

    return atrComCrc($l);
}

function atrTipo3($test, string $nsr, string $dh = ATR_DH): string
{
    return atrComCrc($nsr . '3' . $dh . '0' . $test->cpf);
}

/** Trailer 671: "999999999" + contadores dos tipos 2..7 + "9" (64 posições). */
function atrTrailer(array $qtd): string
{
    $l = '999999999';
    foreach (['2', '3', '4', '5', '6', '7'] as $t) {
        $l .= sprintf('%09d', $qtd[$t] ?? 0);
    }
    $l .= '9';
    expect(strlen($l))->toBe(64);

    return $l;
}

function atrImportar($test, array $linhas): Importacao
{
    $path = 'ponto/afd-trailer-contrato/' . uniqid() . '.txt';
    Storage::put($path, implode("\r\n", $linhas) . "\r\n");
    $test->arquivos[] = $path;

    $imp = new Importacao();
    $imp->forceFill([
        'business_id' => ATR_BIZ, 'usuario_id' => $test->userId, 'tipo' => 'AFD',
        'nome_arquivo' => basename($path), 'arquivo_path' => $path,
        'hash_arquivo' => hash('sha256', uniqid('', true)), 'tamanho_bytes' => 1,
        'estado' => Importacao::ESTADO_PENDENTE,
        'linhas_total' => 0, 'linhas_processadas' => 0, 'linhas_sucesso' => 0, 'linhas_erro' => 0,
    ])->save();

    app(AfdParserService::class)->processar($imp);

    return $imp->fresh();
}

function atrQtdMarcacoes($test): int
{
    return Marcacao::withoutGlobalScopes() // SUPERADMIN: teste lê o próprio tenant fictício
        ->where('business_id', ATR_BIZ)
        ->where('colaborador_config_id', $test->colabId)
        ->count();
}

it('AFD-TRL-01 · trailer que confere com o arquivo não gera aviso de conferência', function () {
    $imp = atrImportar($this, [
        atrCabecalho(),
        atrTipo3($this, '000000001'),
        atrTipo3($this, '000000002', '2026-09-24T12:00:00-0300'),
        atrTrailer(['3' => 2]),
    ]);

    expect($imp->estado)->toBe(Importacao::ESTADO_CONCLUIDA)
        ->and($imp->linhas_erro)->toBe(0)
        ->and((string) $imp->log)->not->toContain('Conferência do trailer')
        ->and(atrQtdMarcacoes($this))->toBe(2);
});

it('AFD-TRL-02 · trailer que declara mais registros do que o arquivo trouxe avisa que pode estar truncado', function () {
    $imp = atrImportar($this, [
        atrCabecalho(),
        atrTipo3($this, '000000001'),
        atrTrailer(['3' => 3]),
    ]);

    expect((string) $imp->log)->toContain('Conferência do trailer')
        ->and((string) $imp->log)->toContain('tipo 3: o trailer declara 3, o arquivo trouxe 1')
        // registra, não rejeita ([W] 2026-09-28): o que foi lido entrou
        ->and($imp->estado)->toBe(Importacao::ESTADO_CONCLUIDA)
        ->and(atrQtdMarcacoes($this))->toBe(1);
});

it('AFD-TRL-03 · arquivo com cabeçalho e sem trailer é apontado como possivelmente truncado', function () {
    $imp = atrImportar($this, [atrCabecalho(), atrTipo3($this, '000000001')]);

    expect((string) $imp->log)->toContain('TRUNCADO')
        ->and(atrQtdMarcacoes($this))->toBe(1);
});

it('AFD-TRL-04 · exportação parcial (só marcações, sem cabeçalho) não acusa trailer ausente', function () {
    $imp = atrImportar($this, [atrTipo3($this, '000000001')]);

    expect((string) $imp->log)->not->toContain('Conferência do trailer');
});

it('AFD-REP-01 · tipos 4, 5 e 6 do 671 ficam no log, contam no trailer e não viram marcação', function () {
    $nome = str_pad('EMPREGADO FICTICIO ATR', 52);
    $linhas = [
        atrCabecalho(),
        atrTipo3($this, '000000001'),
        atrComCrc('000000002' . '4' . ATR_DH . '2026-09-24T08:05:00-0300' . $this->cpf),
        atrComCrc('000000003' . '5' . ATR_DH . 'I' . '0' . $this->cpf . $nome . $this->cpf),
        '000000004' . '6' . ATR_DH . '02',
        atrTrailer(['3' => 1, '4' => 1, '5' => 1, '6' => 1]),
    ];

    $imp = atrImportar($this, $linhas);
    $log = (string) $imp->log;

    expect($imp->linhas_erro)->toBe(0)
        ->and(atrQtdMarcacoes($this))->toBe(1)
        ->and($log)->toContain('Registros do REP sem marcação (3')
        ->and($log)->toContain('NSR 2 (24/09/2026 08:00): ajuste do relógio de 24/09/2026 08:00 para 24/09/2026 08:05')
        ->and($log)->toContain('NSR 3 (24/09/2026 08:00): cadastro de empregado (inclusão)')
        ->and($log)->toContain('NSR 4 (24/09/2026 08:00): evento sensível do REP código 02')
        ->and($log)->not->toContain('Conferência do trailer');

    // LGPD: CPF e nome do tipo 5 não vão ao log, que aparece na tela.
    expect($log)->not->toContain($this->cpf)
        ->and($log)->not->toContain('EMPREGADO FICTICIO');
});

it('AFD-REP-02 · ajuste do relógio no leiaute 1510 também fica no log', function () {
    $imp = atrImportar($this, ['000000005' . '4' . '24092026' . '0800' . '24092026' . '0805']);

    expect((string) $imp->log)->toContain('NSR 5 (24/09/2026 08:00): ajuste do relógio de 24/09/2026 08:00 para 24/09/2026 08:05');
});

// A mensagem depois do upload diz o que aconteceu de fato. Com a fila sync o job
// já terminou quando o redirect sai; "enfileirado" era falso.
it('AFD-MSG-01 · a mensagem depois do envio segue o estado real da importação', function () {
    $msg = function (string $estado, int $ok = 0, int $err = 0): array {
        $i = new Importacao();
        $i->forceFill(['estado' => $estado, 'linhas_sucesso' => $ok, 'linhas_erro' => $err]);

        return $i->mensagemDoResultado();
    };

    [$k, $m] = $msg(Importacao::ESTADO_CONCLUIDA, 12);
    expect($k)->toBe('success');
    expect($m)->toContain('12 linha(s)');
    expect($m)->not->toContain('enfileirado');

    [$k, $m] = $msg(Importacao::ESTADO_CONCLUIDA_COM_ERROS, 10, 3);
    expect($k)->toBe('error');
    expect($m)->toContain('10 linha(s) aceita(s) e 3 com erro');

    [$k] = $msg(Importacao::ESTADO_FALHOU);
    expect($k)->toBe('error');

    // Fila assíncrona: o job ainda não rodou, e aí "em segundo plano" é verdade.
    [$k, $m] = $msg(Importacao::ESTADO_PENDENTE);
    expect($k)->toBe('success');
    expect($m)->toContain('segundo plano');
});
