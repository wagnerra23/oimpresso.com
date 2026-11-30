<?php

declare(strict_types=1);

namespace Modules\DiagnosticoFibro\Core;

/**
 * Versão única do núcleo regulado (ADR 0458 D5 · US-DFIB-006). Lida pela tela, pelo PDF e pelo
 * registro auditável; `config('diagnosticofibro.versao_algoritmo')` aponta para cá.
 *
 * SemVer: MAJOR = mudança reportável (T3); MINOR e PATCH = não reportáveis (T1, T2).
 * Toda mudança aqui exige `qms/mudancas/CR-DFIB-NNNN.md` (gate `dfib-dispositivo-gate`).
 */
final class VersaoNucleo
{
    public const VERSAO = '0.1.0';

    /** Fonte clínica do cálculo. */
    public const FONTE = 'Wolfe F et al. 2016 Revisions to the 2010/2011 fibromyalgia diagnostic criteria. Semin Arthritis Rheum 46(3):319-329';
}
