<?php

declare(strict_types=1);
// Painel no padrão do protótipo `Main.dc.html`, com "Prescrever" direto (US-FISIO-071).
// Estático: lê a tela e o componente; não precisa de banco. Os números do Painel seguem
// cobertos pelo FisioPainelTest (lane Verticais · MySQL).
// @covers-us US-FISIO-071

const FPP_PAINEL = __DIR__.'/../../Resources/js/Pages/Fisio/Painel.tsx';
const FPP_KPI = __DIR__.'/../../../../resources/js/Components/shared/KpiCard.tsx';

it('UC-FPN-10 · "Prescrever" é a ação primária do Painel e leva à aba Programa do paciente escolhido', function () {
    $tela = file_get_contents(FPP_PAINEL);

    expect($tela)
        ->toContain('data-contract="fisio-painel-btn-prescrever"')
        ->toContain('data-contract="fisio-painel-prescrever"')
        ->toContain('/fisio/pacientes/${p.id}/programa')
        // atalho P, que não dispara dentro de campo de texto
        ->toContain("e.key.toLowerCase() !== 'p'")
        ->toContain("['INPUT', 'TEXTAREA', 'SELECT']");
});

it('UC-FPN-11 · KPIs no tamanho do protótipo (mono 30px), o primeiro em destaque', function () {
    $tela = file_get_contents(FPP_PAINEL);
    $kpi = file_get_contents(FPP_KPI);

    expect(substr_count($tela, 'size="hero"'))->toBe(4);
    expect(substr_count($tela, 'variant="feature"'))->toBe(1);
    expect($kpi)
        ->toContain("hero: 'p-4 gap-1.5'")
        ->toContain('font-mono text-[30px]')
        ->toContain("feature: 'border-transparent bg-foreground text-background shadow-none'");
});

it('UC-FPN-11 · a fila única mantém os contratos das duas filas e a agenda de hoje fica ao lado', function () {
    $tela = file_get_contents(FPP_PAINEL);

    expect($tela)
        ->toContain('data-contract="fisio-painel-fila-clinico"')
        ->toContain('data-contract="fisio-painel-fila-abandono"')
        ->toContain('contrato="fisio-painel-agenda-hoje"')
        ->toContain('data-contract="fisio-painel-tabela"')
        ->toContain('data-contract="fisio-painel-envios-falhos"');
});
