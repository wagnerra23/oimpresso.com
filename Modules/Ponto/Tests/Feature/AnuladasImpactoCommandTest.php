<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Ponto\Entities\ApuracaoDia;
use Modules\Ponto\Entities\Colaborador;
use Modules\Ponto\Entities\Marcacao;
use Modules\Ponto\Tests\Feature\PontoTestCase;

uses(PontoTestCase::class);

/**
 * `ponto:anuladas-impacto` — o dry-run do lote 0.4 (auditoria do Ponto, 2026-12-22).
 *
 * Cenário igual ao UC-ESPSH-03: entrada errada às 07:00 anulada, entrada 08:00, saída 17:00.
 * O dia está gravado como a apuração ANTIGA o deixava (entrada 07:00, 3 batidas, 600 min).
 * O comando tem de listar 600 → 540 e 07:00 → 08:00, e não pode gravar nada.
 *
 * Tudo numa transação desfeita no fim: marcação é append-only e não se apaga para limpar.
 */

const ANIMP_MARCADOR = 'SDD-ANUL-IMPACTO';

it('ponto:anuladas-impacto lista o dia que mudaria (600 → 540 min) e não grava nada', function () {
    if (DB::connection()->getDriverName() !== 'mysql' || ! Schema::hasTable('ponto_apuracao_dia')) {
        $this->markTestSkipped('Exige MySQL com o schema do Ponto.');
    }
    $this->actAsAdmin();
    $biz = (int) $this->business->id;
    $dia = '2019-04-08';

    DB::beginTransaction();
    try {
        $userId = DB::table('users')->insertGetId([
            'user_type' => 'user', 'surname' => 'Sr', 'first_name' => 'Fixture', 'last_name' => 'Impacto',
            'username' => strtolower(ANIMP_MARCADOR) . '-' . uniqid(),
            'email' => strtolower(ANIMP_MARCADOR) . '-' . uniqid() . '@contrato.test',
            'password' => bcrypt('irrelevante'), 'language' => 'pt_BR', 'business_id' => $biz,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        $colab = Colaborador::create([
            'business_id' => $biz, 'user_id' => $userId, 'matricula' => ANIMP_MARCADOR . '-' . substr(uniqid(), -6),
            'controla_ponto' => true, 'admissao' => '2019-01-01',
        ]);

        $bater = fn (string $hora, string $tipo) => Marcacao::create([
            'business_id' => $biz, 'colaborador_config_id' => $colab->id, 'momento' => "{$dia} {$hora}",
            'origem' => Marcacao::ORIGEM_REP_P, 'tipo' => $tipo, 'usuario_criador_id' => $this->admin->id,
        ]);
        $errada = $bater('07:00:00', Marcacao::TIPO_ENTRADA);
        $bater('08:00:00', Marcacao::TIPO_ENTRADA);
        $bater('17:00:00', Marcacao::TIPO_SAIDA);
        $errada->anular($this->admin->id, 'Entrada batida por engano — texto neutro de teste.');

        // O que a apuração antiga gravou (batida anulada contando).
        $antigo = new ApuracaoDia();
        $antigo->forceFill([
            'business_id' => $biz, 'colaborador_config_id' => $colab->id, 'data' => $dia,
            'estado' => ApuracaoDia::ESTADO_DIVERGENCIA, 'qtd_marcacoes' => 3,
            'realizada_entrada' => '07:00:00', 'realizada_saida' => '17:00:00',
            'realizada_trabalhada_minutos' => 600,
        ])->save();

        Artisan::call('ponto:anuladas-impacto', ['--business-id' => $biz, '--json' => true]);
        $saida = json_decode(Artisan::output(), true);

        $linha = collect($saida['dias_que_mudam'] ?? [])
            ->first(fn ($l) => $l['colaborador_config_id'] === (int) $colab->id && $l['data'] === $dia);
        expect($linha)->not->toBeNull('O dia com batida anulada tem de aparecer no dry-run.');
        expect($linha['mudancas']['realizada_trabalhada_minutos'])->toBe(['antes' => '600', 'depois' => '540']);
        expect($linha['mudancas']['realizada_entrada'])->toBe(['antes' => '07:00:00', 'depois' => '08:00:00']);
        expect($linha['mudancas']['qtd_marcacoes'])->toBe(['antes' => '3', 'depois' => '2']);

        // Só leitura: o que estava gravado continua igual.
        $gravado = DB::table('ponto_apuracao_dia')->where('id', $antigo->id)->first();
        expect([(int) $gravado->realizada_trabalhada_minutos, (int) $gravado->qtd_marcacoes])
            ->toBe([600, 3], 'O dry-run não pode reapurar o dia.');
    } finally {
        DB::rollBack();
    }
});
