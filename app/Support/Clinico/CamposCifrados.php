<?php

declare(strict_types=1);

namespace App\Support\Clinico;

/**
 * Catálogo ÚNICO dos campos clínicos cifrados em repouso (ADR 0473 · C1-09).
 *
 * Fonte para o comando `clinico:cifrar-legado`, para o teste C1-09 e para o RIPD. O Model de cada
 * linha declara o cast {@see \App\Casts\CifradoEmRepouso}; o teste confere que os dois batem.
 * Texto livre de prontuário entra aqui; número (dor 0-10, Borg) e código (CID) ficam de fora porque
 * são agregados e filtrados pelo banco.
 */
final class CamposCifrados
{
    /** @var array<class-string, array{tabela: string, campos: list<string>}> */
    public const MAPA = [
        \Modules\Medicina\Entities\Registro::class => ['tabela' => 'med_registros', 'campos' => ['subjetivo', 'objetivo', 'avaliacao', 'conduta', 'adendo']],
        \Modules\Psicologia\Entities\Evolucao::class => ['tabela' => 'psi_evolucoes', 'campos' => ['texto']],
        \Modules\Nutricao\Entities\Registro::class => ['tabela' => 'nut_registros', 'campos' => ['texto']],
        \Modules\TerapiaOcupacional\Entities\Registro::class => ['tabela' => 'to_registros', 'campos' => ['texto']],
        \Modules\ServicoSocial\Entities\Laudo::class => ['tabela' => 'ss_laudos', 'campos' => ['conclusao_texto']],
        \Modules\ServicoSocial\Entities\Secao::class => ['tabela' => 'ss_laudo_secoes', 'campos' => ['texto']],
        \Modules\EducacaoFisica\Entities\AjusteDose::class => ['tabela' => 'ef_ajustes_dose', 'campos' => ['nota']],
        \Modules\EducacaoFisica\Entities\Passagem::class => ['tabela' => 'ef_passagens', 'campos' => ['resumo_alta']],
        \Modules\EducacaoFisica\Entities\PlanoIndividual::class => ['tabela' => 'ef_planos_individuais', 'campos' => ['objetivo']],
        \Modules\Fisio\Entities\Patient::class => ['tabela' => 'fisio_patients', 'campos' => ['main_complaint']],
    ];
}
