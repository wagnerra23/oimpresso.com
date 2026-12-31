<?php

declare(strict_types=1);

// @covers-us US-NFE-010 — tabela ICMS/FCP por UF curada (D-UF · lei 4 do módulo).
// @covers R-NFE-021 — UF sem alíquota interna cadastrada não inventa valor (thread 09 do playbook Fiscal).

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\NfeBrasil\Database\Seeders\NfeIcmsUfSeeder;
use Modules\NfeBrasil\Exceptions\AliquotaInternaNaoCadastradaException;
use Modules\NfeBrasil\Models\NfeIcmsUf;

uses(Tests\TestCase::class);

/**
 * MySQL-only · tenant fictício 98 e vizinho 99 (ADR 0358).
 *
 * Regra mestre de valor — o seed é conferido por um ORÁCULO escrito aqui, direto do texto da
 * Resolução do Senado nº 22/1989, com as regiões montadas de novo (não as constantes do seeder), e
 * por contagens feitas à mão: 27 UFs → 702 pares interestaduais; origens Sul+Sudeste sem o ES = 6
 * (do ES sai sempre 12%: Lei 7.000/2001 do ES, art. 20, II, "a"), destinos N+NE+CO+ES = 21
 * → 6 × 21 = 126 pares a 7%; 702 − 126 = 576 a 12%.
 */

function icmsBiz(): int
{
    return test()->seededTenant()->id;
}

function icmsLimpar(): void
{
    DB::table('nfe_icms_uf')->whereIn('business_id', [icmsBiz(), test()->seededSupportClientTenant()->id])->delete();
}

/** Oráculo independente: regiões do IBGE escritas por extenso, regra lida da resolução. */
function icmsOraculo(string $origem, string $destino): ?float
{
    $regiao = [
        'Norte'        => ['RO', 'AC', 'AM', 'RR', 'PA', 'AP', 'TO'],
        'Nordeste'     => ['MA', 'PI', 'CE', 'RN', 'PB', 'PE', 'AL', 'SE', 'BA'],
        'Sudeste'      => ['MG', 'ES', 'RJ', 'SP'],
        'Sul'          => ['PR', 'SC', 'RS'],
        'Centro-Oeste' => ['MS', 'MT', 'GO', 'DF'],
    ];
    $de = fn (string $uf) => array_key_first(array_filter($regiao, fn ($ufs) => in_array($uf, $ufs, true)));

    if ($origem === $destino) {
        return null;
    }
    $origemSulSudeste = $origem !== 'ES' && in_array($de($origem), ['Sul', 'Sudeste'], true);
    $destinoAlvo = in_array($de($destino), ['Norte', 'Nordeste', 'Centro-Oeste'], true) || $destino === 'ES';

    return $origemSulSudeste && $destinoAlvo ? 0.07 : 0.12;
}

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: tabela nfe_icms_uf vem da migração 2026_10_07_000003.');
    }
    if (! Schema::hasTable('nfe_icms_uf')) {
        $this->markTestSkipped('Migração 2026_10_07_000003 não rodou — rode as migrations do módulo.');
    }
    icmsLimpar();
});

afterEach(function () {
    if (DB::connection()->getDriverName() !== 'sqlite' && Schema::hasTable('nfe_icms_uf')) {
        icmsLimpar();
    }
});

it('R-NFE-021 · UF sem interna não inventa', function () {
    (new NfeIcmsUfSeeder())->semear(icmsBiz());

    // A interestadual existe (SP→RJ é 12%), a interna de RJ não: erro com a UF no texto, nunca 0.
    expect(NfeIcmsUf::aliquotaInterestadual(icmsBiz(), 'SP', 'RJ'))->toBe(0.12);
    expect(fn () => NfeIcmsUf::aliquotaInterna(icmsBiz(), 'SP', 'RJ'))
        ->toThrow(AliquotaInternaNaoCadastradaException::class, 'Alíquota interna de RJ não cadastrada');

    // A outra empresa não lê o cadastro desta: sem linha própria, também é erro.
    expect(fn () => NfeIcmsUf::aliquotaInterna(test()->seededSupportClientTenant()->id, 'SP', 'RJ'))
        ->toThrow(AliquotaInternaNaoCadastradaException::class);

    // CONTROLE POSITIVO — com a interna preenchida pelo contador, devolve o número cadastrado.
    DB::table('nfe_icms_uf')->where('business_id', icmsBiz())
        ->where('uf_origem', 'SP')->where('uf_destino', 'RJ')->update(['aliquota_interna' => 0.20]);
    expect(NfeIcmsUf::aliquotaInterna(icmsBiz(), 'SP', 'RJ'))->toBe(0.2);
});

it('R-NFE-021 · seed bate com a Resolução do Senado 22/1989 em todos os pares', function () {
    expect((new NfeIcmsUfSeeder())->semear(icmsBiz()))->toBe(729); // 27 × 27

    $linhas = DB::table('nfe_icms_uf')->where('business_id', icmsBiz())->get();
    $divergentes = [];
    $sete = $doze = $internas = 0;
    foreach ($linhas as $l) {
        $esperado = icmsOraculo($l->uf_origem, $l->uf_destino);
        $semeado  = $l->aliquota_interestadual === null ? null : (float) $l->aliquota_interestadual;
        if ($semeado !== $esperado) {
            $divergentes[] = "{$l->uf_origem}→{$l->uf_destino}";
        }
        $semeado === 0.07 ? $sete++ : ($semeado === 0.12 ? $doze++ : $internas++);
        // Lei 4: nada de interna nem FCP no seed.
        expect($l->aliquota_interna)->toBeNull()->and($l->fcp)->toBeNull();
    }

    expect($divergentes)->toBe([])
        ->and($sete)->toBe(126)
        ->and($doze)->toBe(576)
        ->and($internas)->toBe(27);

    // Pontos da resolução, um a um.
    $par = fn (string $o, string $d) => NfeIcmsUf::aliquotaInterestadual(icmsBiz(), $o, $d);
    expect($par('SP', 'BA'))->toBe(0.07)   // Sudeste → Nordeste
        ->and($par('BA', 'SP'))->toBe(0.12) // Nordeste → Sudeste: regra geral
        ->and($par('SP', 'RJ'))->toBe(0.12) // Sudeste → Sudeste
        ->and($par('SP', 'ES'))->toBe(0.07) // "e ao Estado do Espírito Santo"
        ->and($par('ES', 'SP'))->toBe(0.12)
        ->and($par('ES', 'BA'))->toBe(0.12) // do ES sai sempre 12%: Lei 7.000/2001 do ES, art. 20, II, "a"
        ->and($par('RS', 'MT'))->toBe(0.07) // Sul → Centro-Oeste
        ->and($par('SC', 'SC'))->toBeNull(); // interna
});

it('R-NFE-021 · seed idempotente e append-only', function () {
    $seeder = new NfeIcmsUfSeeder();
    expect($seeder->semear(icmsBiz()))->toBe(729);

    // O contador preenche a interna de RJ.
    DB::table('nfe_icms_uf')->where('business_id', icmsBiz())
        ->where('uf_origem', 'SP')->where('uf_destino', 'RJ')->update(['aliquota_interna' => 0.20]);
    $antes = DB::table('nfe_icms_uf')->where('business_id', icmsBiz())->orderBy('id')->get()->toArray();

    // Re-seed: nada novo, e nenhuma linha existente muda (nem a interna que o contador gravou).
    expect($seeder->semear(icmsBiz()))->toBe(0);
    expect(DB::table('nfe_icms_uf')->where('business_id', icmsBiz())->orderBy('id')->get()->toArray())->toEqual($antes);
    expect(NfeIcmsUf::aliquotaInterna(icmsBiz(), 'SP', 'RJ'))->toBe(0.2);
});

it('R-NFE-021 · [valor] a linha do ES gravada a 7% é contada, vai a 12% só com o sim e volta com o desfazer', function () {
    (new NfeIcmsUfSeeder())->semear(icmsBiz());
    $doEs = fn () => DB::table('nfe_icms_uf')->where('business_id', icmsBiz())->where('uf_origem', 'ES')->whereNotNull('aliquota_interestadual');
    $aSete = fn (): int => $doEs()->where('aliquota_interestadual', 0.07)->count();
    // Como nascia até 31/12/2026: 20 destinos do Norte, Nordeste e Centro-Oeste a 7%.
    $sete = ['AC', 'AP', 'AM', 'PA', 'RO', 'RR', 'TO', 'AL', 'BA', 'CE', 'MA', 'PB', 'PE', 'PI', 'RN', 'SE', 'DF', 'GO', 'MT', 'MS'];
    $doEs()->whereIn('uf_destino', $sete)->update(['aliquota_interestadual' => 0.07]);
    // Uma linha que alguém da empresa escreveu, com a própria fonte: não é nossa e não muda.
    $doEs()->where('uf_destino', 'BA')->update(['fonte' => 'Parecer do escritório']);
    expect($aSete())->toBe(20);
    $antes = $doEs()->orderBy('id')->pluck('aliquota_interestadual', 'uf_destino')->all();

    $this->artisan('fiscal:icms-do-es')->expectsOutputToContain('empresa(s) com a linha de 7% gravada')->assertExitCode(0);
    $this->artisan('fiscal:icms-do-es', ['--gravar' => true])->expectsQuestion('Passar para 12% 19 linha(s) de 1 empresa(s)? As notas já autorizadas não mudam.', false)->assertExitCode(0);
    expect($aSete())->toBe(20);

    $this->artisan('fiscal:icms-do-es', ['--gravar' => true])->expectsQuestion('Passar para 12% 19 linha(s) de 1 empresa(s)? As notas já autorizadas não mudam.', true)->assertExitCode(0);
    // À mão: 1.000,00 do ES para GO saíam com 70,00 de ICMS; o certo é 120,00.
    expect($aSete())->toBe(1)->and(round(1000 * NfeIcmsUf::aliquotaInterestadual(icmsBiz(), 'ES', 'GO'), 2))->toBe(120.0)
        ->and(NfeIcmsUf::aliquotaInterestadual(icmsBiz(), 'SP', 'GO'))->toBe(0.07);

    $this->artisan('fiscal:icms-do-es', ['--desfazer' => true])->assertExitCode(0);
    expect($doEs()->orderBy('id')->pluck('aliquota_interestadual', 'uf_destino')->all())->toBe($antes);
});

it('R-NFE-021 · a nota que saiu do ES a 7% entra na conta, e a de outro estado não', function () {
    Illuminate\Support\Facades\Storage::fake(Modules\NfeBrasil\Support\ArquivoFiscal::DISCO);
    $nota = function (string $uf, int $numero, string $picms): void {
        Modules\NfeBrasil\Support\ArquivoFiscal::gravar("es/{$numero}.xml", "<NFe><CFOP>6102</CFOP><pICMS>{$picms}</pICMS></NFe>");
        DB::table('nfe_emissoes')->insert(['business_id' => icmsBiz(), 'modelo' => '55', 'serie' => '9', 'numero' => $numero, 'status' => 'autorizada',
            'chave_44' => str_pad($uf . $numero, 44, '0'), 'xml_path' => "es/{$numero}.xml", 'valor_total' => 1000, 'created_at' => now(), 'updated_at' => now()]);
    };
    try {
        $nota('32', 990001, '7.0000');
        $nota('32', 990002, '12.0000');
        $nota('35', 990003, '7.0000');
        $this->artisan('fiscal:icms-do-es')->expectsOutputToContain('1 nota(s) autorizada(s) do Espírito Santo com 7%.')->assertExitCode(0);
    } finally {
        DB::table('nfe_emissoes')->where('business_id', icmsBiz())->whereBetween('numero', [990001, 990003])->delete();
    }
});

it('R-NFE-021 · empresa de fora que compra do ES aparece à parte, com as compras em que a linha da tabela muda a conta', function () {
    Illuminate\Support\Facades\Storage::fake(Modules\NfeBrasil\Support\ArquivoFiscal::DISCO);
    (new NfeIcmsUfSeeder())->semear(icmsBiz());
    DB::table('nfe_icms_uf')->where('business_id', icmsBiz())->where('uf_origem', 'ES')->where('uf_destino', 'GO')->update(['aliquota_interestadual' => 0.07]);
    $lojas = DB::table('business_locations')->where('business_id', icmsBiz())->pluck('state', 'id')->all();
    $compra = function (string $uf, int $n, string $icms): void {
        Modules\NfeBrasil\Support\ArquivoFiscal::gravar("es/c{$n}.xml", "<NFe><det nItem=\"1\"><ICMS>{$icms}</ICMS></det></NFe>");
        DB::table('nfe_dfe_recebidos')->insert(['business_id' => icmsBiz(), 'chave_44' => str_pad($uf . $n, 44, '0'), 'nsu' => $n, 'cnpj_emitente' => '11222333000181', // pii-allowlist (CNPJ sintético de fixture)
            'nome_emitente' => 'Fornecedor Teste', 'valor_total' => 100, 'data_emissao' => now(), 'xml_path' => "es/c{$n}.xml", 'created_at' => now(), 'updated_at' => now()]);
    };
    try {
        DB::table('business_locations')->where('business_id', icmsBiz())->update(['state' => 'GO']);
        $compra('32', 990011, '<pICMS>12.0000</pICMS>');
        $compra('32', 990012, '<CSOSN>102</CSOSN>');
        $compra('35', 990013, '<CSOSN>102</CSOSN>');
        $this->artisan('fiscal:icms-do-es')->expectsOutputToContain('1 empresa(s) de fora do Espírito Santo com nota de compra vinda de lá')
            ->expectsTable(['Empresa', 'Compras do ES', 'Sem a alíquota na nota (muda a conta)', 'Diferença de ICMS na compra'], [[icmsBiz(), 2, 1, 'desligada']])->assertExitCode(0);
        $this->artisan('fiscal:icms-do-es', ['--gravar' => true])->expectsOutputToContain('muda também as empresas de fora')
            ->expectsQuestion('Passar para 12% 1 linha(s) de 1 empresa(s)? As notas já autorizadas não mudam.', false)->assertExitCode(0);
    } finally {
        DB::table('nfe_dfe_recebidos')->where('business_id', icmsBiz())->whereBetween('nsu', [990011, 990013])->delete();
        foreach ($lojas as $id => $uf) {
            DB::table('business_locations')->where('id', $id)->update(['state' => $uf]);
        }
    }
});
