<?php

declare(strict_types=1);

use Modules\Associacoes\Http\Controllers\PortalAssociadaController;
use Modules\Associacoes\Services\DossieDoPaciente;

it('UC-PAC-01 sem o aceite da associada nenhum dado de saúde sai do servidor', function () {
    expect(DossieDoPaciente::saude(false, '2026-12-02'))->toBeNull();
});

it('UC-PAC-02 com o aceite o bloco de saúde abre e mostra desde quando', function () {
    $s = DossieDoPaciente::saude(true, '2026-12-02');
    expect($s)->toBeArray()
        ->and($s['desde'])->toBe('2026-12-02')
        ->and($s)->toHaveKeys(['cid', 'dor', 'laudo'])
        ->and($s['dor'])->toBe([]);
});

it('UC-PAC-03 documentos da carteirinha entregues a partir da etapa 2', function () {
    expect(array_column(DossieDoPaciente::documentos(null), 'entregue'))->toBe([false, false, false, false])
        ->and(array_column(DossieDoPaciente::documentos(1), 'entregue'))->toBe([false, false, false, false])
        ->and(array_column(DossieDoPaciente::documentos(2), 'entregue'))->toBe([true, true, true, true])
        ->and(DossieDoPaciente::documentos(5)[0]['titulo'])->toBe('Laudo médico com o CID M79.7');
});

it('UC-PAC-04 direitos vêm na ordem federal, estadual e municipal, com o nível', function () {
    $d = DossieDoPaciente::direitos([
        'municipal' => [['numero' => 'Lei 8.394']],
        'federal' => [['numero' => 'Lei 14.705'], ['numero' => 'Lei 15.176']],
        'estadual' => [['numero' => 'Lei 18.928']],
    ]);
    expect(array_column($d, 'numero'))->toBe(['Lei 14.705', 'Lei 15.176', 'Lei 18.928', 'Lei 8.394'])
        ->and(array_column($d, 'nivel'))->toBe(['federal', 'federal', 'estadual', 'municipal']);
});

it('UC-AMB-09 a associada autoriza pela área dela só o que é opcional; a filiação não', function () {
    $versoes = ['associada' => '1', 'whatsapp' => '1', 'visivel_rede' => '1', 'dossie_saude' => '1'];
    expect(PortalAssociadaController::podeAceitar('dossie_saude', $versoes))->toBeTrue()
        ->and(PortalAssociadaController::podeAceitar('whatsapp', $versoes))->toBeTrue()
        ->and(PortalAssociadaController::podeAceitar('associada', $versoes))->toBeFalse()
        ->and(PortalAssociadaController::podeAceitar('inventada', $versoes))->toBeFalse();

    $cfg = require __DIR__.'/../../../Modules/Associacoes/Config/config.php';
    expect($cfg['consentimento_versoes'])->toHaveKey('dossie_saude')
        ->and($cfg['consentimento_textos']['dossie_saude']['obrigatorio'])->toBeFalse();
});
