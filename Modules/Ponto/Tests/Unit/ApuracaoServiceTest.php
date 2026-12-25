<?php

namespace Modules\Ponto\Tests\Unit;

use Carbon\Carbon;
use Modules\Ponto\Entities\ApuracaoDia;
use Modules\Ponto\Services\ApuracaoService;
use Modules\Ponto\Services\BancoHorasService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

/**
 * Testes das regras CLT do ApuracaoService que operam sobre ApuracaoDia em memória.
 *
 * Cobertura (o que este arquivo PROVA):
 *   - Art. 58 §1º — tolerância de 5min por marcação (aplicarRegraTolerancia)
 *   - Art. 59 — soma diurna + noturna do excedente de HE (aplicarRegraHoraExtra)
 *   - Art. 71 — intrajornada mínima de 60min quando jornada > 6h (aplicarRegraIntrajornada)
 *   - divisão diurno/noturno da janela 22h-5h (dividirDiurnoNoturno)
 *
 * NÃO cobre (precisam de marcações gravadas; vão para um teste Feature, lote 3.2 da auditoria
 * do Ponto de 2026-12-22):
 *   - Art. 66 — interjornada de 11h (aplicarRegraInterjornada lê a saída de ontem no banco)
 *   - Art. 73 — adicional noturno do dia (aplicarRegraAdicionalNoturno)
 *   - Art. 59 — aviso `he_acima_limite` acima de 2h
 * O docblock anterior listava Art. 66 e Art. 73 como cobertos; nenhum caso aqui os exercia.
 *
 * Não é teste sem banco: os parâmetros vêm de ParametrosDaEmpresa, que lê
 * `ponto_configuracoes` da empresa e só cai no `config('pontowr2.clt.*')` quando ela nunca
 * ajustou. Por isso o ApuracaoDia é do tenant fictício 98 (ADR 0358), e o setUp apaga os
 * ajustes dele dentro da transação do teste (revertida no fim): o caso mede o padrão do
 * sistema, não o que outra execução gravou no banco persistente do CT 100.
 */
class ApuracaoServiceTest extends TestCase
{
    use DatabaseTransactions;

    /** Tenant fictício de teste (ADR 0358). Nunca biz=1 nem biz=4. */
    private const BIZ = 98;

    /** @var ApuracaoService */
    protected $service;

    protected function setUp(): void
    {
        parent::setUp();

        // Apaga os ajustes da empresa só dentro desta transação: o caso mede o padrão.
        if (Schema::hasTable('ponto_configuracoes')) {
            DB::table('ponto_configuracoes')->where('business_id', self::BIZ)->delete();
        }

        $this->service = new ApuracaoService(new BancoHorasService());
    }

    /** Art. 58 §1º — atraso dentro da tolerância não conta */
    #[\PHPUnit\Framework\Attributes\Test]
    public function atraso_dentro_da_tolerancia_nao_registra()
    {
        config(['pontowr2.clt.tolerancia_minutos_por_marcacao' => 5]);
        config(['pontowr2.clt.tolerancia_maxima_diaria_minutos' => 10]);

        $a = $this->novaApuracaoBase();
        $a->prevista_entrada  = '08:00:00';
        $a->realizada_entrada = '08:04:00'; // +4min

        $this->service->aplicarRegraTolerancia($a);

        $this->assertEquals(0, $a->atraso_minutos);
    }

    /** Art. 58 §1º — atraso além da tolerância registra */
    #[\PHPUnit\Framework\Attributes\Test]
    public function atraso_alem_da_tolerancia_registra()
    {
        config(['pontowr2.clt.tolerancia_minutos_por_marcacao' => 5]);

        $a = $this->novaApuracaoBase();
        $a->prevista_entrada  = '08:00:00';
        $a->realizada_entrada = '08:07:00'; // +7min

        $this->service->aplicarRegraTolerancia($a);

        $this->assertEquals(7, $a->atraso_minutos);
    }

    /** Art. 71 — intrajornada insuficiente em jornada > 6h registra violação */
    #[\PHPUnit\Framework\Attributes\Test]
    public function intrajornada_insuficiente_em_jornada_longa_registra_violacao()
    {
        config(['pontowr2.clt.intrajornada_minima_minutos' => 60]);

        $a = $this->novaApuracaoBase();
        $a->realizada_trabalhada_minutos   = 480; // 8h trabalhadas
        $a->realizada_intrajornada_minutos = 30;  // só 30min de almoço

        $this->service->aplicarRegraIntrajornada($a);

        $this->assertEquals(30, $a->intrajornada_violacao_minutos);
    }

    /** Art. 71 — jornada curta não exige intrajornada mínima */
    #[\PHPUnit\Framework\Attributes\Test]
    public function jornada_curta_nao_exige_intrajornada_minima()
    {
        config(['pontowr2.clt.intrajornada_minima_minutos' => 60]);

        $a = $this->novaApuracaoBase();
        $a->realizada_trabalhada_minutos   = 300; // 5h — abaixo de 6h
        $a->realizada_intrajornada_minutos = 0;

        $this->service->aplicarRegraIntrajornada($a);

        $this->assertEquals(0, $a->intrajornada_violacao_minutos);
    }

    /** Art. 59 — HE até 2h/dia */
    #[\PHPUnit\Framework\Attributes\Test]
    public function he_separa_diurna_e_noturna()
    {
        $a = $this->novaApuracaoBase();
        $a->prevista_carga_minutos         = 480;
        $a->realizada_trabalhada_minutos   = 600;   // 10h — excedente 120min (2h)
        $a->realizada_intrajornada_minutos = 60;
        $a->realizada_entrada              = '08:00:00';
        $a->realizada_saida                = '19:00:00';

        $colab = new \Modules\Ponto\Entities\Colaborador();
        $this->service->aplicarRegraHoraExtra($a, $colab, Carbon::parse('2026-04-15'));

        $total = $a->he_diurna_minutos + $a->he_noturna_minutos;
        $this->assertEquals(120, $total);
    }

    /** Divisão diurno/noturno com janela inteiramente na madrugada */
    #[\PHPUnit\Framework\Attributes\Test]
    public function divisao_diurno_noturno_madrugada_inteira()
    {
        $inicio = Carbon::parse('2026-04-15 23:00:00');
        $fim    = Carbon::parse('2026-04-16 04:00:00'); // 5h, tudo noturno

        $d = $this->service->dividirDiurnoNoturno($inicio, $fim);

        $this->assertEquals(300, $d['noturno_minutos']);
        $this->assertEquals(0,   $d['diurno_minutos']);
    }

    /** Divisão diurno/noturno com cruzamento das 22h */
    #[\PHPUnit\Framework\Attributes\Test]
    public function divisao_diurno_noturno_cruza_22h()
    {
        $inicio = Carbon::parse('2026-04-15 20:00:00');
        $fim    = Carbon::parse('2026-04-15 23:00:00'); // 3h, 2h diurna + 1h noturna

        $d = $this->service->dividirDiurnoNoturno($inicio, $fim);

        $this->assertEquals(120, $d['diurno_minutos']);
        $this->assertEquals(60,  $d['noturno_minutos']);
    }

    /** Divisão diurno/noturno inteiramente diurna */
    #[\PHPUnit\Framework\Attributes\Test]
    public function divisao_diurno_noturno_inteiramente_diurna()
    {
        $inicio = Carbon::parse('2026-04-15 09:00:00');
        $fim    = Carbon::parse('2026-04-15 17:00:00'); // 8h

        $d = $this->service->dividirDiurnoNoturno($inicio, $fim);

        $this->assertEquals(480, $d['diurno_minutos']);
        $this->assertEquals(0,   $d['noturno_minutos']);
    }

    protected function novaApuracaoBase()
    {
        $a = new ApuracaoDia([
            'business_id'           => self::BIZ,
            'colaborador_config_id' => 1,
            'data'                  => '2026-04-15',
        ]);
        // data é cast para date — força instância Carbon
        $a->data = Carbon::parse('2026-04-15');
        $a->estado = ApuracaoDia::ESTADO_PENDENTE;
        $a->divergencias = [];

        // zera calculáveis
        foreach ([
            'realizada_trabalhada_minutos', 'realizada_intrajornada_minutos',
            'atraso_minutos', 'saida_antecipada_minutos', 'falta_minutos',
            'he_diurna_minutos', 'he_noturna_minutos', 'adicional_noturno_minutos',
            'dsr_repercussao_minutos',
            'interjornada_violacao_minutos', 'intrajornada_violacao_minutos',
            'banco_horas_credito_minutos', 'banco_horas_debito_minutos',
            'prevista_carga_minutos', 'qtd_marcacoes',
        ] as $campo) {
            $a->{$campo} = 0;
        }
        return $a;
    }
}
