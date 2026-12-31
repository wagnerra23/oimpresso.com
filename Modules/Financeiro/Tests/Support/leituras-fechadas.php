<?php

use App\Http\Middleware\SoComTodasAsContas;
use Modules\Auditoria\Http\Controllers\AuditoriaController;
use Modules\Auditoria\Http\Middleware\AuditoriaLiberado;
use Modules\Forja\Http\Controllers\Motor\ConferenciaController;

// Leituras de contas que só chegam a alguém por uma tela da empresa inteira: arquivo => [quantas, a trava, o controller da tela, rotas dele que não
// leem conta]. Só valem enquanto toda rota desse controller leva a trava. Ver FiltroPorLojaContratoTest.
return [
    'Modules/Auditoria/Services/AuditEntryService.php' => [1, AuditoriaLiberado::class, AuditoriaController::class, ['auditoria.revert']],
    'Modules/Forja/Services/Motor/ConferenciaDeCobrancas.php' => [20, SoComTodasAsContas::class, ConferenciaController::class, []],
];
