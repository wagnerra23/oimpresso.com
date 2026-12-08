<?php

declare(strict_types=1);
// @covers-us US-JURIDICO-021
// Cobre UC-ESCAS-09..10 (resources/js/Pages/Juridico/EscritorioCaso.casos.md).

use App\Contact;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Modules\Juridico\Entities\Acesso;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\Prova;
use Modules\Juridico\Services\JuridicoAcesso as JUR;
use Modules\Juridico\Tests\Support\JuridicoFixtures as J;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * Encerrar e exportar o caso do escritório (US-JURIDICO-021 · ADR 0468). Decisão [W] de 2026-12-08: encerrar não
 * apaga nada nem marca para descarte. Empresa 98 × 99 (ADR 0358).
 * ⚠️ SKIP em SQLite: leia assertions.
 */
beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('jr_dossies') || ! Schema::hasColumn('jr_provas', 'sha256')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Juridico do lote J2 (ADR 0358).');
    }
    Storage::fake((string) config('juridico.disco'));
    $this->b98 = (int) $this->seededTenant()->id;
    $this->b99 = (int) $this->seededSupportClientTenant()->id;
    J::pacotes([$this->b98, $this->b99], [JUR::PACOTE_ESCRITORIO]);

    $this->adv = $this->usuarioComPermissoes([JUR::PERMISSAO], $this->seededTenant());
    $this->adv99 = $this->usuarioComPermissoes([JUR::PERMISSAO], $this->seededSupportClientTenant());
    $this->perfil = J::advogado($this->adv, '60001');
    $this->perfil99 = J::advogado($this->adv99, '60002');
    $this->caso = jrEncCaso($this->b98, $this->perfil->id, (int) $this->adv->id, 'Cliente Encerramento 98');
    $this->caso99 = jrEncCaso($this->b99, $this->perfil99->id, (int) $this->adv99->id, 'Cliente Encerramento 99');
});

/** Caso do escritório com um cliente inventado na empresa dada. */
function jrEncCaso(int $biz, int $advogadoId, int $userId, string $nome): Caso
{
    $cliente = new Contact();
    $cliente->business_id = $biz;
    $cliente->type = 'customer';
    $cliente->name = $nome;
    $cliente->contact_status = 'active';
    $cliente->created_by = $userId;
    $cliente->save();

    // SUPERADMIN: fixture grava em duas empresas; o escopo é provado nos asserts.
    return Caso::withoutGlobalScopes()->create([
        'business_id' => $biz, 'origem' => Caso::ORIGEM_ESCRITORIO, 'advogado_id' => $advogadoId, 'contact_id' => (int) $cliente->id,
        'tipo' => 'aposentadoria_pcd', 'beneficio_alvo' => 'aposentadoria_pcd', 'situacao' => 'novo',
    ]);
}

it('UC-ESCAS-09 · encerrar pede o resultado, não apaga nada e grava o registro; a 99 não encerra', function () {
    $prova = Prova::withoutGlobalScopes()->create([ // SUPERADMIN: fixture.
        'business_id' => $this->b98, 'caso_id' => $this->caso->id, 'tipo' => 'laudo', 'titulo' => 'Laudo', 'origem' => 'escritorio',
    ]);
    $url = '/juridico/escritorio/casos/'.$this->caso->id.'/encerrar';
    J::como($this, $this->adv);

    $this->from('/juridico/escritorio')->post($url, ['resultado' => ''])->assertSessionHasErrors('resultado');
    $this->from('/juridico/escritorio')->post($url, ['resultado' => 'deferido'])->assertSessionHasNoErrors();

    $caso = $this->caso->fresh();
    expect($caso->situacao)->toBe('encerrado')
        ->and($caso->resultado)->toBe('deferido')
        ->and(Prova::query()->whereKey($prova->id)->exists())->toBeTrue()
        ->and(Acesso::query()->where('caso_id', $this->caso->id)->where('acao', 'caso_encerrado')->count())->toBe(1);

    // Encerrar de novo é recusado.
    $this->from('/juridico/escritorio')->post($url, ['resultado' => 'negado'])->assertSessionHasErrors('resultado');
    expect($this->caso->fresh()->resultado)->toBe('deferido');

    // A 99 não alcança o caso da 98.
    J::como($this, $this->adv99);
    $this->post($url, ['resultado' => 'negado'])->assertNotFound();
});

it('UC-ESCAS-10 · exportar entrega o caso completo em ZIP com o arquivo da prova e o registro; a 99 não exporta', function () {
    $disco = Storage::disk((string) config('juridico.disco'));
    $caminho = 'juridico/provas/'.$this->b98.'/'.$this->caso->id.'/laudo.pdf';
    $disco->put($caminho, '%PDF-fixture-encerramento');
    Prova::withoutGlobalScopes()->create([ // SUPERADMIN: fixture.
        'business_id' => $this->b98, 'caso_id' => $this->caso->id, 'tipo' => 'laudo', 'titulo' => 'Laudo do caso', 'origem' => 'escritorio',
        'arquivo' => $caminho, 'sha256' => hash('sha256', '%PDF-fixture-encerramento'),
    ]);
    J::como($this, $this->adv);

    $resposta = $this->get('/juridico/escritorio/casos/'.$this->caso->id.'/exportar')->assertOk();
    $arquivo = $resposta->baseResponse->getFile()->getPathname();
    $zip = new ZipArchive();
    expect($zip->open($arquivo))->toBeTrue();
    $nomes = [];
    for ($i = 0; $i < $zip->numFiles; $i++) {
        $nomes[] = $zip->getNameIndex($i);
    }
    $provaNoZip = collect($nomes)->first(fn ($n) => str_starts_with($n, 'provas/prova-'));
    $registro = (string) $zip->getFromName('registro-de-acesso.csv');

    expect($nomes)->toContain('caso.json')
        ->and($nomes)->toContain('provas.csv')
        ->and($nomes)->toContain('matriz.csv')
        ->and($provaNoZip)->not->toBeNull()
        ->and($zip->getFromName($provaNoZip))->toBe('%PDF-fixture-encerramento')
        ->and(str_contains($registro, 'exportado'))->toBeTrue()
        ->and(json_decode((string) $zip->getFromName('caso.json'), true)['id'])->toBe((int) $this->caso->id);
    $zip->close();

    J::como($this, $this->adv99);
    $this->get('/juridico/escritorio/casos/'.$this->caso->id.'/exportar')->assertNotFound();
});
