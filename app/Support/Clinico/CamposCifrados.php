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
        \Modules\ServicoSocial\Entities\RascunhoIa::class => ['tabela' => 'ss_rascunhos_ia', 'campos' => ['texto', 'texto_anterior']],
        \Modules\NucleoPaciente\Entities\Importacao::class => ['tabela' => 'np_importacoes', 'campos' => ['conteudo']],
    ];

    /**
     * Rótulo em linguagem simples de cada tabela e campo do MAPA, para o item "Textos cifrados" do RIPD
     * (gerado daqui pelo {@see \App\Services\VivaFibro\Documentos}). O teste exige as mesmas chaves do MAPA.
     *
     * @var array<string, array{titulo: string, campos: array<string, string>}>
     */
    public const ROTULOS = [
        'med_registros' => ['titulo' => 'Medicina — registro da consulta', 'campos' => ['subjetivo' => 'relato do paciente', 'objetivo' => 'exame', 'avaliacao' => 'avaliação', 'conduta' => 'conduta', 'adendo' => 'adendo']],
        'psi_evolucoes' => ['titulo' => 'Psicologia — evolução', 'campos' => ['texto' => 'texto da evolução']],
        'nut_registros' => ['titulo' => 'Nutrição — registro do atendimento', 'campos' => ['texto' => 'texto do registro']],
        'to_registros' => ['titulo' => 'Terapia Ocupacional — registro do atendimento', 'campos' => ['texto' => 'texto do registro']],
        'ss_laudos' => ['titulo' => 'Serviço Social — laudo', 'campos' => ['conclusao_texto' => 'conclusão']],
        'ss_laudo_secoes' => ['titulo' => 'Serviço Social — seções do laudo', 'campos' => ['texto' => 'texto de cada seção']],
        'ef_ajustes_dose' => ['titulo' => 'Educação Física — ajuste de carga', 'campos' => ['nota' => 'nota do ajuste']],
        'ef_passagens' => ['titulo' => 'Educação Física — passagem de cuidado', 'campos' => ['resumo_alta' => 'resumo da alta']],
        'ef_planos_individuais' => ['titulo' => 'Educação Física — plano individual', 'campos' => ['objetivo' => 'objetivo']],
        'fisio_patients' => ['titulo' => 'Fisioterapia — ficha do paciente', 'campos' => ['main_complaint' => 'queixa principal']],
        'ss_rascunhos_ia' => ['titulo' => 'Laudo conjunto — rascunho da IA', 'campos' => ['texto' => 'texto do rascunho', 'texto_anterior' => 'texto do profissional guardado para voltar']],
        'np_importacoes' => ['titulo' => 'Prontuário trazido de outro sistema', 'campos' => ['conteudo' => 'conteúdo importado']],
    ];

    /** @return list<string> uma linha por tabela do MAPA: "Título: campo, campo e campo." */
    public static function linhasParaLeitura(): array
    {
        $linhas = [];
        foreach (self::MAPA as $mapa) {
            $r = self::ROTULOS[$mapa['tabela']];
            $nomes = array_map(fn (string $c) => $r['campos'][$c], $mapa['campos']);
            $ultimo = array_pop($nomes);
            $lista = $nomes === [] ? $ultimo : implode(', ', $nomes).' e '.$ultimo;
            $linhas[] = $r['titulo'].': '.$lista.'.';
        }

        return $linhas;
    }
}
