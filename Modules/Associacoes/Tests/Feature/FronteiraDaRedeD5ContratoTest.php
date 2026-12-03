<?php

declare(strict_types=1);
// Cobre o D5 da ADR 0485: a associação lê projetos e emendas da Captação por contrato do núcleo,
// e os módulos da plataforma de saúde leem a tabela alheia pelo Model do dono.

use App\Contracts\Rede\Nulo\SemProjetosDaCaptacao;
use App\Contracts\Rede\ProjetosDaCaptacao;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Captacao\Services\ProjetosParaAssociacao;

uses(Tests\TestCase::class, DatabaseTransactions::class);

/**
 * D5 · ADR 0485 — fronteira pelo dono. A 98 e a 99 são duas empresas fictícias (ADR 0358): o que a
 * 98 pergunta à Captação nunca traz linha da 99. Nomes fictícios.
 */
function d5Projeto(int $biz, string $titulo, string $situacao, array $extra = []): int
{
    return (int) DB::table('captacao_projetos')->insertGetId($extra + [
        'business_id' => $biz, 'titulo' => $titulo, 'proponente_nome' => 'Proponente Fixture D5',
        'tipo' => 'outro', 'situacao' => $situacao, 'situacao_desde' => '2026-11-01',
        'created_at' => now(), 'updated_at' => now(),
    ]);
}

it('D5 · a Captação liga a implementação real do contrato; sem ela, o padrão do núcleo é vazio', function () {
    expect(app(ProjetosDaCaptacao::class))->toBeInstanceOf(ProjetosParaAssociacao::class);

    $nulo = new SemProjetosDaCaptacao;
    expect($nulo->projetos(98)->all())->toBe([])
        ->and($nulo->emendas(98)->all())->toBe([])
        ->and($nulo->emAndamento(98, 3)->all())->toBe([])
        ->and($nulo->contar(98))->toBeNull()
        ->and($nulo->titulos(98))->toBe([]);
});

it('D5 · Tier 0: projetos, andamento, contagem e títulos vêm só da empresa pedida', function () {
    if (DB::connection()->getDriverName() === 'sqlite' || ! Schema::hasTable('captacao_projetos')) {
        $this->markTestSkipped('Exige MySQL com as migrations do Modules/Captacao (ADR 0358).');
    }
    $b98 = (int) $this->seededTenant()->id;
    $b99 = (int) $this->seededSupportClientTenant()->id;
    $marca = uniqid();
    $ativo98 = d5Projeto($b98, "B D5 ativo 98 {$marca}", 'elaboracao', ['valor_solicitado' => 100]);
    $encerrado98 = d5Projeto($b98, "A D5 encerrado 98 {$marca}", 'encerrado');
    $alheio99 = d5Projeto($b99, "C D5 da 99 {$marca}", 'elaboracao');

    $contrato = app(ProjetosDaCaptacao::class);

    $ids = $contrato->projetos($b98)->pluck('id')->map(fn ($id) => (int) $id)->all();
    expect($ids)->toContain($ativo98)->toContain($encerrado98)->not->toContain($alheio99);
    $linha = $contrato->projetos($b98)->firstWhere('id', $ativo98);
    expect(array_keys((array) $linha))->toBe(['id', 'titulo', 'proponente_nome', 'proponente_cnpj', 'situacao', 'valor_solicitado', 'valor_aprovado'])
        ->and((float) $linha->valor_solicitado)->toBe(100.0);

    $andamento = $contrato->emAndamento($b98, 200)->pluck('id')->map(fn ($id) => (int) $id)->all();
    expect($andamento)->toContain($ativo98)->not->toContain($encerrado98)->not->toContain($alheio99);

    expect($contrato->contar($b98))->toBe((int) DB::table('captacao_projetos')->where('business_id', $b98)->count());

    $titulos = $contrato->titulos($b98);
    expect($titulos)->toHaveKey($ativo98)->not->toHaveKey($alheio99)
        ->and($titulos[$ativo98])->toBe("B D5 ativo 98 {$marca}");
});

it('D5 · nenhum módulo da plataforma de saúde lê com DB::table a tabela de outro dono consertada aqui', function () {
    $proibidos = [
        'Modules/Associacoes' => ['captacao_', 'fisio_', 'dr_'],
        'Modules/Captacao' => ['assoc_'],
        'Modules/Clinica' => ['np_'],
    ];
    foreach ($proibidos as $dir => $prefixos) {
        $arquivos = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(base_path($dir), FilesystemIterator::SKIP_DOTS));
        $lidos = 0;
        foreach ($arquivos as $f) {
            $caminho = str_replace('\\', '/', (string) $f->getPathname());
            if (! str_ends_with($caminho, '.php') || str_contains($caminho, '/Tests/')) {
                continue;
            }
            $lidos++;
            $fonte = (string) file_get_contents($caminho);
            foreach ($prefixos as $prefixo) {
                $this->assertStringNotContainsString("DB::table('{$prefixo}", $fonte, "{$caminho} lê `{$prefixo}*` cru; use o Model ou o contrato do dono (D5 · ADR 0485).");
            }
        }
        // Âncora positiva: a varredura leu arquivo de verdade, não passou por pasta vazia.
        $this->assertGreaterThan(0, $lidos, "nenhum PHP lido em {$dir}");
    }
});
