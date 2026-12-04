<?php

namespace Modules\Juridico\Tests\Support;

/**
 * Extrato do CNIS FICTÍCIO para os testes do leitor (US-JURIDICO-004). Nome, NIT e empregadores são inventados;
 * os códigos de empregador são montados aqui (zeros e sequência) para não haver número de inscrição literal no
 * repositório. Nada aqui corresponde a pessoa ou empresa real.
 *
 * Vínculos (referência 2026-11-30):
 *  1. empregado         01/02/1990 a 31/12/1995                      2160 dias
 *  2. contrib. indiv.   01/01/1996 a 31/12/1998, pendência PREC      1096 dias
 *  3. empregado         01/06/1998 a 30/06/2000 (concomitante c/ 2)   761 dias
 *  4. empregado         01/03/2005 sem data de fim                    7945 dias até a referência
 *  5. benefício (auxílio-doença) 10/01/2010 a 30/06/2010 — fora da soma
 *  + uma linha quebrada, que vai para `nao_lidas`.
 * Sem concomitância: 11748 dias (32 anos, 2 meses e 8 dias na convenção 365/30); concomitância: 214 dias.
 */
final class CnisFixture
{
    public const NIT = '100.00000.00-1';

    public static function empregador(int $n): string
    {
        return sprintf('%02d.%03d.%03d/%04d-%02d', 0, 0, $n, 1, 0);
    }

    public static function texto(): string
    {
        $nit = self::NIT;

        return implode("\n", [
            'INSS - Instituto Nacional do Seguro Social',
            'CNIS - Cadastro Nacional de Informações Sociais',
            'Extrato Previdenciário',
            'Identificação do Filiado',
            "NIT: {$nit} Nome: ASSOCIADA FICTICIA DE TESTE",
            'Relações Previdenciárias',
            'Seq. NIT Código Emp. Origem do Vínculo Tipo Filiado no Vínculo Data Início Data Fim Últ. Remun. Indicadores',
            "1 {$nit} ".self::empregador(1).' EMPRESA FICTICIA ALFA LTDA Empregado ou Agente Público 01/02/1990 31/12/1995 12/1995',
            'Remunerações',
            'Competência Remuneração Indicadores',
            "2 {$nit} - RECOLHIMENTO Contribuinte Individual 01/01/1996 31/12/1998 PREC-MENOR-MIN",
            "3 {$nit} ".self::empregador(2).' EMPRESA FICTICIA BETA S.A. Empregado 01/06/1998 30/06/2000 06/2000',
            "4  {$nit}   ".self::empregador(3).'  COMERCIO FICTICIO GAMA ME  Empregado  01/03/2005  11/2026',
            "5 {$nit} - 31 - AUXILIO DOENCA PREVIDENCIARIO Benefício 10/01/2010 30/06/2010",
            "6 {$nit} linha quebrada pelo copiar e colar sem data",
            'Valores consolidados até a competência anterior à emissão do extrato.',
        ])."\n";
    }
    /**
     * O MESMO extrato, no layout que o extrator de PDF (smalot/pdfparser) tira do PDF do Meu INSS: cada relação
     * em bloco, tipo quebrado em linhas, datas coladas no NIT, "Indicadores:" embaixo e o benefício numa linha
     * só, sem NIT. Mais um vínculo antigo aberto, sem remuneração (seq 7), que deve contar só o dia de início.
     * Formato copiado da estrutura de um extrato real; todos os dados são fictícios.
     */
    public static function textoDoPdf(): string
    {
        $nit = self::NIT;
        $t = "\t";

        return implode("\n", [
            'INSS',
            'CNIS - Cadastro Nacional de Informações Sociais',
            'Extrato Previdenciário',
            "NIT:{$nit}{$t}CPF:000.000.000-00 Nome:ASSOCIADA FICTICIA DE TESTE",
            'Código Emp.'.$t.'Origem do Vínculo',
            'Tipo Filiado no',
            'Vínculo Data InícioData Fim Últ. Remun.Seq. NIT',
            'Matrícula do',
            'Trabalhador',
            "1{$t}".self::empregador(1)."{$t}EMPRESA FICTICIA ALFA LTDA",
            'Empregado ou Agente',
            'Público',
            "01/02/199031/12/1995 12/1995{$nit}",
            'Código Emp.'.$t.'Origem do Vínculo',
            "2{$t}RECOLHIMENTO{$t}Contribuinte Individual01/01/199631/12/1998{$nit}",
            'Indicadores:PREC-MENOR-MIN',
            'Competência Remuneração Indicadores',
            'Remunerações',
            "01/1996{$t}100,00",
            "3{$t}".self::empregador(2).' EMPRESA FICTICIA BETA S.A.',
            'Empregado',
            "01/06/199830/06/2000 06/2000{$nit}",
            "4{$t}".self::empregador(3)."{$t}COMERCIO FICTICIO GAMA ME",
            'Empregado',
            "01/03/2005 11/2026{$nit}",
            "5{$t}6400000001{$t}31 - AUXILIO DOENCA PREVIDENCIARIO 10/01/2010 30/06/2010{$t}2 - CESSADO{$t}Benefício",
            "7{$t}".self::empregador(4)."{$t}EMPRESA FICTICIA DELTA LTDA",
            'Empregado ou Agente',
            'Público',
            "15/05/2001{$nit}",
            'Indicadores:PEXT',
            'Relações Previdenciárias',
        ])."\n";
    }
}
