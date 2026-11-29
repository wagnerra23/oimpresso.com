<?php

declare(strict_types=1);

namespace Modules\DiagnosticoFibro\Core;

/**
 * As 19 áreas do WPI e as 5 regiões da dor generalizada (Wolfe et al. 2016). Cópia literal de
 * `Modules\Fisio\Services\Questionarios\CatalogoQuestionarios::ACR2016_AREAS` (software legado,
 * qms/02 §5): o núcleo não pode depender do Fisio (ADR 0458 D3).
 */
final class AreasAcr2016
{
    public const AREAS = [
        1 => ['area' => 'mandibula_esquerda', 'regiao' => 'superior_esquerda'],
        2 => ['area' => 'cintura_escapular_esquerda', 'regiao' => 'superior_esquerda'],
        3 => ['area' => 'braco_esquerdo', 'regiao' => 'superior_esquerda'],
        4 => ['area' => 'antebraco_esquerdo', 'regiao' => 'superior_esquerda'],
        5 => ['area' => 'mandibula_direita', 'regiao' => 'superior_direita'],
        6 => ['area' => 'cintura_escapular_direita', 'regiao' => 'superior_direita'],
        7 => ['area' => 'braco_direito', 'regiao' => 'superior_direita'],
        8 => ['area' => 'antebraco_direito', 'regiao' => 'superior_direita'],
        9 => ['area' => 'quadril_esquerdo', 'regiao' => 'inferior_esquerda'],
        10 => ['area' => 'coxa_esquerda', 'regiao' => 'inferior_esquerda'],
        11 => ['area' => 'perna_esquerda', 'regiao' => 'inferior_esquerda'],
        12 => ['area' => 'quadril_direito', 'regiao' => 'inferior_direita'],
        13 => ['area' => 'coxa_direita', 'regiao' => 'inferior_direita'],
        14 => ['area' => 'perna_direita', 'regiao' => 'inferior_direita'],
        15 => ['area' => 'pescoco', 'regiao' => 'axial'],
        16 => ['area' => 'parte_superior_das_costas', 'regiao' => 'axial'],
        17 => ['area' => 'parte_inferior_das_costas', 'regiao' => 'axial'],
        18 => ['area' => 'torax', 'regiao' => 'axial'],
        19 => ['area' => 'abdome', 'regiao' => 'axial'],
    ];

    /** Contam no WPI, mas não abrem região na dor generalizada. */
    public const FORA_DA_DOR_GENERALIZADA = ['mandibula_esquerda', 'mandibula_direita', 'torax', 'abdome'];
}
