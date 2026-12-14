<?php

declare(strict_types=1);

namespace Modules\Associacoes\Services;

use Modules\Associacoes\Entities\DocumentoAssociacao;

/**
 * Catálogo de tipos do motor de documentos (US-ASSOC-007 · ADR 0463 D3): para cada tipo, quem envia,
 * a validade padrão em dias, os formatos aceitos, se é dado sensível e, nas certidões, a esfera.
 *
 * Dado sensível (laudo, exame, receita) NÃO fica no módulo da associação: o envio é recusado aqui e
 * vai para o núcleo do paciente (ADR 0459), onde a pessoa guarda e autoriza quem vê. A associação vê
 * só a situação.
 *
 * As 5 certidões seguem o que órgão de parceria costuma pedir (Lei 13.019/2014, art. 34): três federais
 * (Receita/PGFN, FGTS e trabalhista), a estadual e a municipal. A validade padrão é a usual de cada
 * órgão; quem envia pode informar outra.
 */
final class CatalogoDeDocumentos
{
    /** Tipos sensíveis: nunca entram em assoc_documentos. */
    public const SENSIVEIS = ['laudo', 'exame', 'receita'];

    public const ESFERAS = ['federal' => 'Federal', 'estadual' => 'Estadual', 'municipal' => 'Municipal'];

    /** Esfera → âmbito do tempo de CNPJ no {@see AlcanceMrosc}. */
    public const AMBITO_DA_ESFERA = ['federal' => 'estado_uniao', 'estadual' => 'estado_uniao', 'municipal' => 'municipio'];

    /**
     * @return array<string, array{nome: string, quem_envia: string, validade_dias: int|null, formatos: list<string>, sensivel: bool, esfera: string|null}>
     */
    public static function tipos(): array
    {
        $a = static fn (string $nome, ?int $validade = null, ?string $esfera = null, string $quem = 'associacao') => [
            'nome' => $nome, 'quem_envia' => $quem, 'validade_dias' => $validade, 'formatos' => ['pdf', 'foto'], 'sensivel' => false, 'esfera' => $esfera,
        ];
        $s = static fn (string $nome) => [
            'nome' => $nome, 'quem_envia' => 'associada', 'validade_dias' => null, 'formatos' => ['pdf', 'foto'], 'sensivel' => true, 'esfera' => null,
        ];

        return [
            'estatuto' => $a('Estatuto'),
            'ata_diretoria' => $a('Ata da diretoria'),
            'certidao' => $a('Certidão negativa (outra)', 180),
            'certidao_federal' => $a('Certidão da Receita Federal e PGFN', 180, 'federal'),
            'certidao_fgts' => $a('Certificado de regularidade do FGTS', 30, 'federal'),
            'certidao_trabalhista' => $a('Certidão negativa de débitos trabalhistas', 180, 'federal'),
            'certidao_estadual' => $a('Certidão negativa estadual', 90, 'estadual'),
            'certidao_municipal' => $a('Certidão negativa municipal', 90, 'municipal'),
            'relacao_dirigentes' => $a('Relação dos dirigentes'),
            'comprovante_endereco' => $a('Comprovante de endereço', 90),
            'conta_bancaria' => $a('Conta bancária'),
            'relatorio_anual' => $a('Relatório de atividades', 365),
            'utilidade_publica_municipal' => $a('Utilidade pública municipal'),
            'utilidade_publica_estadual' => $a('Utilidade pública estadual'),
            'ata_assembleia' => $a('Ata de assembleia'),
            'lista_presenca' => $a('Lista de presença de atividade'),
            'documento_identidade' => $a('Documento de identidade', null, null, 'associada'),
            'comprovante_residencia' => $a('Comprovante de residência', 90, null, 'associada'),
            'negativa_pedido' => $a('Negativa de um pedido', null, null, 'associada'),
            'outro' => $a('Outro'),
            'laudo' => $s('Laudo médico'),
            'exame' => $s('Exame'),
            'receita' => $s('Receita'),
        ];
    }

    public static function sensivel(string $tipo): bool
    {
        return in_array($tipo, self::SENSIVEIS, true);
    }

    /** As 5 certidões, por esfera. @return array<string, list<string>> */
    public static function certidoesPorEsfera(): array
    {
        $saida = [];
        foreach (self::tipos() as $chave => $t) {
            if ($t['esfera'] !== null) {
                $saida[$t['esfera']][] = $chave;
            }
        }

        return $saida;
    }

    /** O que a associada pode enviar pelo link + PIN (não sensível). @return list<string> */
    public static function daAssociada(): array
    {
        $saida = [];
        foreach (self::tipos() as $chave => $t) {
            if ($t['quem_envia'] === 'associada' && ! $t['sensivel'] && in_array($chave, DocumentoAssociacao::TIPOS, true)) {
                $saida[] = $chave;
            }
        }

        return $saida;
    }

    /** Para a tela: lista com a chave. @return list<array<string, mixed>> */
    public static function paraTela(): array
    {
        $saida = [];
        foreach (self::tipos() as $chave => $t) {
            $saida[] = ['chave' => $chave] + $t;
        }

        return $saida;
    }
}
