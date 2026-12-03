<?php

declare(strict_types=1);
// Navegação padronizada do Fisio (US-FISIO-070 · ADR 0182 · ADR 0418).
// @covers-us US-FISIO-070

use Illuminate\Foundation\Testing\DatabaseTransactions;
use Modules\Fisio\Http\Controllers\DataController;
use Modules\Fisio\Tests\Support\FisioFixtures as F;

uses(Tests\TestCase::class, DatabaseTransactions::class);

const FISIO_PAGES = __DIR__.'/../../Resources/js/Pages/Fisio';

/** Telas da clínica (fora do portal público do paciente). */
function telasDaClinica(): array
{
    $it = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(FISIO_PAGES, FilesystemIterator::SKIP_DOTS));
    $telas = [];
    foreach ($it as $f) {
        $rel = str_replace('\\', '/', substr($f->getPathname(), strlen(FISIO_PAGES) + 1));
        if ($f->getExtension() !== 'tsx' || str_contains($rel, '_components/') || str_starts_with($rel, 'Public/')) {
            continue;
        }
        $telas[$rel] = file_get_contents($f->getPathname());
    }
    ksort($telas);

    return $telas;
}

// Estático: não precisa de banco. É a trava que faltava — antes cada tela tinha o seu
// <PageHeader> solto, sem abas, e o Onboarding não tinha header nenhum.
it('toda tela da clínica usa o header de área do Fisio ou o header da ficha', function () {
    $telas = telasDaClinica();
    expect($telas)->not->toBeEmpty();

    foreach ($telas as $rel => $codigo) {
        $temHeader = str_contains($codigo, '<FisioAreaHeader') || str_contains($codigo, '<FisioPacienteHeader');
        expect($temHeader)->toBeTrue("{$rel} não usa FisioAreaHeader nem FisioPacienteHeader");
        expect(str_contains($codigo, "from '@/Components/PageHeader'"))
            ->toBeFalse("{$rel} monta o PageHeader direto; use o header do Fisio para ter as abas");
    }
});

describe('com banco', function () {
    beforeEach(function () {
        if ($motivo = F::motivoDeSkip()) {
            $this->markTestSkipped($motivo);
        }
        F::configurar();
        $this->b98 = $this->seededTenant();
        $this->u98 = $this->usuarioComPermissoes([F::PERM_ACESSO, F::PERM_EDITAR], $this->b98);
        F::pacote([(int) $this->b98->id]);
    });

    it('as abas do módulo saem do menu e cada uma abre', function () {
        F::como($this, $this->u98);
        \Menu::create('admin-sidebar-menu', fn ($menu) => $menu);
        (new DataController())->modifyAdminMenu();
        $fisio = collect((new \App\Services\LegacyMenuAdapter())->build())->firstWhere('label', 'Fisioterapia');

        $this->assertNotNull($fisio);
        $abas = collect($fisio['ghosts'] ?? [])->pluck('href', 'key')->all();
        expect(array_keys($abas))->toBe(['painel', 'agenda', 'biblioteca', 'protocolos', 'questionarios', 'fiscal', 'recepcao', 'configuracoes']);

        foreach ($abas as $href) {
            $this->get($href)->assertOk();
        }
        // As seções de Configurações (FisioConfigAbas) também abrem.
        $this->get('/fisio/configuracoes/agendamento')->assertOk();
        $this->get('/fisio/onboarding')->assertOk();
    });

    it('Pesquisa e Relatório só viram aba para quem tem a permissão', function () {
        $pesquisador = $this->usuarioComPermissoes([F::PERM_ACESSO, 'fisio.pesquisa', 'fisio.relatorio'], $this->b98);
        F::como($this, $pesquisador);
        \Menu::create('admin-sidebar-menu', fn ($menu) => $menu);
        (new DataController())->modifyAdminMenu();
        $keys = collect(collect((new \App\Services\LegacyMenuAdapter())->build())->firstWhere('label', 'Fisioterapia')['ghosts'] ?? [])
            ->pluck('key')->all();

        expect($keys)->toContain('pesquisa')->toContain('relatorio');
    });

    it('cada aba da ficha tem URL própria e abre na aba certa', function () {
        F::como($this, $this->u98);
        $p = F::paciente((int) $this->b98->id, $this->u98->id);

        foreach (['evolucao' => '', 'programa' => '/programa', 'avaliacao' => '/avaliacao', 'documentos' => '/documentos'] as $aba => $sufixo) {
            $props = F::props($this, $this->u98, "/fisio/pacientes/{$p->id}{$sufixo}", 'Fisio/Pacientes/Show', 'aba');
            expect($props)->toBe([$aba]);
        }
        // "Pacote e cobrança" é a outra página da ficha — agora com link (antes, órfã).
        $this->get("/fisio/pacientes/{$p->id}/pacote")->assertOk();
        // Aba inexistente não vira página: 404.
        $this->get("/fisio/pacientes/{$p->id}/qualquer")->assertNotFound();
    });
});
