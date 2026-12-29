<?php

declare(strict_types=1);

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Modules\Ponto\Entities\Marcacao;
use Modules\Ponto\Tests\Feature\PontoTestCase;

uses(PontoTestCase::class);

/**
 * A defesa do BANCO para `ponto_marcacoes` — por fora do model.
 *
 * Portaria MTP 671/2021: a marcação de ponto é imutável. O model recusa `update()`/`delete()`
 * (CustomerJourneyTest), mas quem chega por `DB::table`, tinker ou SQL direto só é barrado
 * pelos triggers `trg_ponto_marcacoes_no_update` e `trg_ponto_marcacoes_no_delete`
 * (migration 2026_04_18_000004).
 *
 * ── Por que este arquivo existe (auditoria do Ponto, 2026-12-22, lote 0.3) ─────────────
 * Dois testes do módulo derrubavam o trigger de DELETE para limpar fixture: o
 * `Wave27CrossTenantEscalaTest` fazia `DROP TRIGGER` e não recriava, e o `CustomerJourneyTest`
 * recriava dentro de um `try/catch` que engolia a falha. A base de teste podia ficar sem a
 * defesa, e nenhum caso perceberia — todos os asserts de imutabilidade passavam pelo model.
 *
 * Os três casos:
 *  1. os dois triggers EXISTEM, com o tempo e o evento certos (o que o `SHOW TRIGGERS` diz);
 *  2. UPDATE e DELETE por `DB::table` são recusados e a linha fica intacta (comportamento);
 *  3. nenhum teste do módulo volta a derrubar esses triggers (guard estático).
 *
 * Sem resíduo: o caso 2 roda dentro de uma transação desfeita no fim — colaborador e
 * marcação somem no rollback, sem precisar apagar marcação (o que o trigger impediria).
 * O padrão é o de `CompetenciaAppendOnlyTest` e `EspelhoCienciaContratoTest`.
 */

const MAPT_MARCADOR = 'SDD-MARC-APPEND';
const MAPT_TRIGGERS = [
    'trg_ponto_marcacoes_no_update' => 'UPDATE',
    'trg_ponto_marcacoes_no_delete' => 'DELETE',
];

function maptPrecisaDeMysql(): void
{
    if (DB::connection()->getDriverName() !== 'mysql') {
        test()->markTestSkipped('Triggers de imutabilidade exigem MySQL real (Portaria 671/2021).');
    }
    if (! Schema::hasTable('ponto_marcacoes') || ! Schema::hasTable('ponto_colaborador_config')) {
        test()->markTestSkipped('Schema do Ponto ausente — rode as migrations do módulo.');
    }
}

it('os dois triggers de imutabilidade de ponto_marcacoes existem (BEFORE UPDATE e BEFORE DELETE)', function () {
    maptPrecisaDeMysql();

    $triggers = collect(DB::select("SHOW TRIGGERS LIKE 'ponto_marcacoes'"))
        ->mapWithKeys(fn ($t) => [$t->Trigger => [$t->Timing, $t->Event]]);

    foreach (MAPT_TRIGGERS as $nome => $evento) {
        expect($triggers->get($nome))->toBe(['BEFORE', $evento],
            "O trigger {$nome} tem de existir como BEFORE {$evento} em ponto_marcacoes. Sem ele, "
            . 'qualquer DB::table ou SQL direto reescreve ou apaga marcação (Portaria MTP 671/2021). '
            . 'Restaurar por migration idempotente, nunca por SQL à mão.'
        );
    }
});

it('UPDATE e DELETE direto em ponto_marcacoes são recusados pelo banco e a marcação fica intacta', function () {
    maptPrecisaDeMysql();
    $this->actAsAdmin();
    $biz = (int) $this->business->id;

    DB::beginTransaction();
    try {
        // User próprio: `ponto_colaborador_config.user_id` é UNIQUE e o admin pode já ter config.
        $userId = DB::table('users')->insertGetId([
            'user_type'   => 'user',
            'surname'     => 'Sr',
            'first_name'  => 'Fixture',
            'last_name'   => 'AppendOnly',
            'username'    => strtolower(MAPT_MARCADOR) . '-' . uniqid(),
            'email'       => strtolower(MAPT_MARCADOR) . '-' . uniqid() . '@contrato.test',
            'password'    => bcrypt('irrelevante'),
            'language'    => 'pt_BR',
            'business_id' => $biz,
            'created_at'  => now(),
            'updated_at'  => now(),
        ]);

        $colabId = DB::table('ponto_colaborador_config')->insertGetId([
            'business_id'     => $biz,
            'user_id'         => $userId,
            'matricula'       => MAPT_MARCADOR . '-' . substr(uniqid(), -8),
            'controla_ponto'  => 1,
            'usa_banco_horas' => 0,
            'admissao'        => '2020-01-01',
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        $id = (string) Str::uuid();
        DB::table('ponto_marcacoes')->insert([
            'id'                    => $id,
            'business_id'           => $biz,
            'colaborador_config_id' => $colabId,
            'rep_id'                => null,
            'nsr'                   => random_int(90000000, 99999999),
            'momento'               => '2019-03-11 08:00:00',
            'origem'                => Marcacao::ORIGEM_MANUAL,
            'tipo'                  => Marcacao::TIPO_ENTRADA,
            'ip'                    => MAPT_MARCADOR,
            'hash'                  => hash('sha256', $id),
            'usuario_criador_id'    => $this->admin->id,
            'created_at'            => now(),
        ]);

        $antes = DB::table('ponto_marcacoes')->where('id', $id)->first();
        expect($antes)->not->toBeNull('Pré-condição: a marcação tem de ter sido gravada.');

        expect(fn () => DB::table('ponto_marcacoes')->where('id', $id)->update(['momento' => '2019-03-11 09:00:00']))
            ->toThrow(QueryException::class, 'append-only');
        expect(fn () => DB::table('ponto_marcacoes')->where('id', $id)->delete())
            ->toThrow(QueryException::class, 'append-only');

        $depois = DB::table('ponto_marcacoes')->where('id', $id)->first();
        expect($depois)->not->toBeNull('O DELETE recusado não pode ter apagado a marcação.');
        expect([$depois->momento, $depois->tipo, $depois->hash])
            ->toBe([$antes->momento, $antes->tipo, $antes->hash], 'O UPDATE recusado não pode ter mudado a marcação.');
    } finally {
        DB::rollBack();
    }
});

it('nenhum teste do Ponto derruba os triggers de imutabilidade de ponto_marcacoes', function () {
    // Casa CÓDIGO (a chamada `unprepared` com o DROP do trigger dentro), não comentário: os dois
    // arquivos que faziam isso guardam, em comentário, a explicação de por que pararam. O exemplo
    // não fica escrito por extenso aqui, senão a varredura acusa este próprio arquivo.
    $padrao = '/unprepared\(\s*([\'"]|<<<)[^;]*DROP\s+TRIGGER[^;]*trg_ponto_marcacoes/is';
    $achados = [];
    foreach (glob(base_path('Modules/Ponto/Tests/**/*.php')) ?: [] as $f) {
        if (preg_match($padrao, (string) file_get_contents($f))) {
            $achados[] = str_replace(base_path() . '/', '', $f);
        }
    }

    // Anti-vácuo: o glob tem de ter achado os testes do módulo, inclusive este arquivo.
    expect(glob(base_path('Modules/Ponto/Tests/**/*.php')))->toContain(__FILE__);

    expect($achados)->toBe([],
        'Teste não derruba trigger de imutabilidade de ponto_marcacoes (Portaria MTP 671/2021). '
        . 'Marcação de fixture fica com marcador; o assert usa o id inserido ou uma transação desfeita.'
    );
});
