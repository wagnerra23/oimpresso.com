<?php

declare(strict_types=1);
// @covers-us US-ASSOC-002

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Contrato do `associacoes:importar-documentos`: simulação não grava; --aplicar grava só na
 * associação da empresa pedida; segunda rodada não duplica; arquivo adulterado, tipo fora do
 * catálogo e associação de outra empresa são pulados; sem --business/--autor recusa (ADR 0093).
 *
 * ⚠️ SKIP em SQLite: schema UltimatePOS (ADR 0358). Lane verticais-pest (MySQL).
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('SQLite-incompatível: schema MySQL do UltimatePOS (ADR 0358).');
    }
    if (! Schema::hasTable('assoc_documentos')) {
        $this->markTestSkipped('Tabela assoc_documentos ausente — migrations do Modules/Associacoes não rodaram.');
    }
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    $this->autor98 = (int) DB::table('users')->where('business_id', $this->b98)->value('id');

    // SUPERADMIN: fixture com empresa explícita.
    $this->assoc98 = (int) DB::table('assoc_associacoes')->insertGetId([
        'business_id' => $this->b98, 'nome' => 'Associação Teste Importação', 'sigla' => 'ATI',
        'situacao' => 'ativa', 'created_at' => now(), 'updated_at' => now(),
    ]);
    DB::table('assoc_associacoes')->insert([
        'business_id' => $this->b99, 'nome' => 'Outra empresa', 'sigla' => 'OUT',
        'situacao' => 'ativa', 'created_at' => now(), 'updated_at' => now(),
    ]);

    $this->pasta = sys_get_temp_dir().'/assoc-import-'.uniqid();
    mkdir($this->pasta);
    $pdf = "%PDF-1.4\n1 0 obj<<>>endobj\ntrailer<<>>\n%%EOF\n";
    $sha = hash('sha256', $pdf);
    file_put_contents("{$this->pasta}/{$sha}.pdf", $pdf);
    $this->manifesto = "{$this->pasta}/manifesto.json";
    file_put_contents($this->manifesto, json_encode([
        ['sigla' => 'ATI', 'tipo' => 'estatuto', 'descricao' => 'Estatuto registrado', 'arquivo' => 'Estatuto.pdf', 'sha256' => $sha],
        ['sigla' => 'ATI', 'tipo' => 'nao_existe', 'descricao' => 'Tipo inválido', 'arquivo' => 'x.pdf', 'sha256' => $sha],
        ['sigla' => 'OUT', 'tipo' => 'estatuto', 'descricao' => 'De outra empresa', 'arquivo' => 'Estatuto.pdf', 'sha256' => $sha],
        ['sigla' => 'ATI', 'tipo' => 'outro', 'descricao' => 'Adulterado', 'arquivo' => 'y.pdf', 'sha256' => str_repeat('0', 64)],
    ]));
});

function importarArgs(object $t, bool $aplicar): array
{
    return ['--business' => $t->b98, '--autor' => $t->autor98, '--manifesto' => $t->manifesto, '--pasta' => $t->pasta] + ($aplicar ? ['--aplicar' => true] : []);
}

function docsDe(int $assoc): int
{
    // SUPERADMIN: contagem explícita por associação.
    return DB::table('assoc_documentos')->where('associacao_id', $assoc)->whereNull('removido_em')->count();
}

test('sem --business ou --autor o comando recusa', function () {
    $this->artisan('associacoes:importar-documentos')->assertFailed();
    $this->artisan('associacoes:importar-documentos', ['--business' => $this->b98])->assertFailed();
});

test('autor de outra empresa é recusado', function () {
    $autor99 = (int) DB::table('users')->where('business_id', $this->b99)->value('id');
    $this->artisan('associacoes:importar-documentos', ['--business' => $this->b98, '--autor' => $autor99, '--manifesto' => $this->manifesto, '--pasta' => $this->pasta])->assertFailed();
});

test('simulação lista e não grava', function () {
    $this->artisan('associacoes:importar-documentos', importarArgs($this, false))->assertSuccessful();

    expect(docsDe($this->assoc98))->toBe(0);
});

test('--aplicar grava só o documento válido da associação da empresa, e a segunda rodada não duplica', function () {
    $this->artisan('associacoes:importar-documentos', importarArgs($this, true))->assertSuccessful();

    expect(docsDe($this->assoc98))->toBe(1);
    // SUPERADMIN: confere que nada foi para a empresa 99.
    expect(DB::table('assoc_documentos')->where('business_id', $this->b99)->where('descricao', 'De outra empresa')->exists())->toBeFalse();
    $doc = DB::table('assoc_documentos')->where('associacao_id', $this->assoc98)->first();
    expect($doc->tipo)->toBe('estatuto')->and((int) $doc->enviado_por)->toBe($this->autor98)->and($doc->arquivo_id)->not->toBeNull();

    $this->artisan('associacoes:importar-documentos', importarArgs($this, true))->assertSuccessful();
    expect(docsDe($this->assoc98))->toBe(1);
});
