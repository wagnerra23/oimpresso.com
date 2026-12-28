<?php

declare(strict_types=1);

// @covers-us US-NFE-010 — a tabela NCM oficial do Siscomex e o aviso de produto com NCM fora dela.
// Contrato: resources/js/Pages/NfeBrasil/Tributacao/Index.casos.md — UC-NFTR-97

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Modules\NfeBrasil\Services\Tributacao\NcmOficial;
use Modules\NfeBrasil\Services\Tributacao\SaudeFiscalService;
use Tests\Support\EstoqueFixture;

uses(Tests\TestCase::class, DatabaseTransactions::class);

beforeEach(function () {
    if (DB::connection()->getDriverName() === 'sqlite') {
        $this->markTestSkipped('MySQL-only: produtos vêm do schema real.');
    }
    Http::preventStrayRequests();
    $this->biz = (int) $this->seededTenant()->id;
    DB::table('products')->where('business_id', $this->biz)->update(['is_inactive' => 1]);
    DB::table('nfe_ncm_oficial')->delete();
});

/** @return array{Nomenclaturas:list<array<string,string>>} o arquivo do Siscomex, com enchimento até o mínimo aceito */
function ncmArquivo(array $codigos, int $total = NcmOficial::MINIMO_DE_CODIGOS): array
{
    $linhas = [['Codigo' => '49.11', 'Descricao' => 'Posição, não vai na nota', 'Data_Inicio' => '01/04/2022', 'Data_Fim' => '31/12/9999']];
    foreach ($codigos as $codigo => $fim) {
        $linhas[] = ['Codigo' => $codigo, 'Descricao' => '-- Outros', 'Data_Inicio' => '01/04/2022', 'Data_Fim' => $fim];
    }
    for ($i = count($codigos); $i < $total; $i++) {
        $linhas[] = ['Codigo' => (string) (10000000 + $i), 'Descricao' => 'x', 'Data_Inicio' => '01/04/2022', 'Data_Fim' => '31/12/9999'];
    }

    return ['Nomenclaturas' => $linhas];
}

function ncmProduto(int $biz, string $ncm): int
{
    $id = EstoqueFixture::singleProduct($biz, false)->productId;
    DB::table('products')->where('id', $id)->update(['ncm' => $ncm, 'is_inactive' => 0]);

    return $id;
}

it('UC-NFTR-97 · aponta o NCM que saiu da tabela e o que vai sair, só da empresa', function () {
    [$certo, $fora, $saindo] = [ncmProduto($this->biz, '49111090'), ncmProduto($this->biz, '49119999'), ncmProduto($this->biz, '39199020')];
    ncmProduto(99, '49119999');

    // Sem a tabela carregada não há o que dizer.
    expect(NcmOficial::produtosForaDaTabela($this->biz))->toBe(['fora' => [], 'saindo' => []]);

    Http::fake(['*' => Http::response(ncmArquivo(['4911.10.90' => '31/12/9999', '3919.90.20' => now()->addDays(20)->format('d/m/Y')]))]);
    $this->artisan('fiscal:ncm-atualizar')->assertSuccessful();

    expect(NcmOficial::produtosForaDaTabela($this->biz))->toBe(['fora' => [$fora], 'saindo' => [$saindo]]);
    $itens = collect(app(SaudeFiscalService::class)->avaliar($this->biz)['itens'])->keyBy('tipo');
    expect($itens['ncm_fora_da_tabela'])->toMatchArray(['bloqueante' => false, 'contagem' => 1])
        ->and($itens['ncm_vai_sair'])->toMatchArray(['bloqueante' => false, 'contagem' => 1])
        ->and(DB::table('products')->where('id', $certo)->value('ncm'))->toBe('49111090');
});

it('UC-NFTR-97 · arquivo cortado ou Siscomex fora do ar mantém a tabela que já valia', function () {
    NcmOficial::gravar(ncmArquivo(['4911.10.90' => '31/12/9999']));
    $antes = DB::table('nfe_ncm_oficial')->count();

    Http::fakeSequence()->push(ncmArquivo(['4911.10.90' => '31/12/9999'], 10))->push('erro', 503);
    $this->artisan('fiscal:ncm-atualizar')->expectsOutputToContain('incompleto')->assertFailed();
    $this->artisan('fiscal:ncm-atualizar')->expectsOutputToContain('503')->assertFailed();

    expect(DB::table('nfe_ncm_oficial')->count())->toBe($antes);
});
