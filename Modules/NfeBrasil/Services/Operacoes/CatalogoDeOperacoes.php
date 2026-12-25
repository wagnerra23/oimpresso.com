<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Operacoes;

use RuntimeException;

/**
 * Notas que não são venda. CFOP do Convênio S/N de 15/12/1970 (Anexo CFOP); "?" vira 5 ou 6 na saída e
 * 1 ou 2 na entrada. `imposto` diz se a nota destaca o imposto da regra do produto e `ibs`, se leva o IBS e a
 * CBS do fornecimento; as outras vão com o CST 410, sem valor. Sem imposto, vai o CST
 * mais usado: 50 (suspensão) ou 41 (não tributada) no regime normal e CSOSN 400 no Simples. Quem precisa
 * de outro cadastra a natureza na Tributação com o mesmo CFOP: a natureza da empresa vence o padrão daqui.
 */
final class CatalogoDeOperacoes
{
    private const PAIS = ['pais_codigo' => 'Código do país no Banco Central', 'pais_nome' => 'País', 'cidade' => 'Cidade no exterior'];

    /** CFOP de quem revende => de quem fabrica ou usa na produção. */
    private const FABRICADO = ['102' => '101', '110' => '109'];

    /** `origem` = parte de uma nota já emitida; `campos` = o que a tela pergunta a mais; `fabrica` = o CFOP muda para quem fabrica */
    public const OPERACOES = [
        'conserto_ida' => ['nome' => 'Mandar para conserto', 'nat' => 'REMESSA PARA CONSERTO OU REPARO', 'cfop' => '?915', 'cst' => '50'],
        'conserto_volta' => ['nome' => 'Devolver o que veio para conserto', 'nat' => 'RETORNO DE MERCADORIA RECEBIDA PARA CONSERTO', 'cfop' => '?916', 'cst' => '50'],
        'conserto_entrada' => ['nome' => 'Receber de volta do conserto', 'nat' => 'RETORNO DE MERCADORIA REMETIDA PARA CONSERTO', 'cfop' => '?916', 'cst' => '50', 'entrada' => true, 'origem' => true],
        'demonstracao_ida' => ['nome' => 'Mandar para demonstração', 'nat' => 'REMESSA PARA DEMONSTRACAO', 'cfop' => '?912', 'cst' => '50'],
        'demonstracao_volta' => ['nome' => 'Receber de volta da demonstração', 'nat' => 'RETORNO DE REMESSA PARA DEMONSTRACAO', 'cfop' => '?913', 'cst' => '50', 'entrada' => true, 'origem' => true],
        'feira_ida' => ['nome' => 'Mandar para feira ou exposição', 'nat' => 'REMESSA PARA EXPOSICAO OU FEIRA', 'cfop' => '?914', 'cst' => '50'],
        'feira_volta' => ['nome' => 'Voltar da feira ou exposição', 'nat' => 'RETORNO DE EXPOSICAO OU FEIRA', 'cfop' => '?914', 'cst' => '50', 'entrada' => true, 'origem' => true],
        'industrializacao_ida' => ['nome' => 'Mandar para industrialização', 'nat' => 'REMESSA PARA INDUSTRIALIZACAO', 'cfop' => '?901', 'cst' => '50'],
        'industrializacao_volta' => ['nome' => 'Devolver o que veio para industrialização', 'nat' => 'RETORNO DE INDUSTRIALIZACAO POR ENCOMENDA', 'cfop' => '?902', 'cst' => '50'],
        'industrializacao_entrada' => ['nome' => 'Receber de volta da industrialização', 'nat' => 'RETORNO DE MERCADORIA REMETIDA PARA INDUSTRIALIZACAO', 'cfop' => '?902', 'cst' => '50', 'entrada' => true, 'origem' => true],
        'consignacao_ida' => ['nome' => 'Mandar em consignação', 'nat' => 'REMESSA EM CONSIGNACAO', 'cfop' => '?917', 'imposto' => true],
        'consignacao_venda' => ['nome' => 'Faturar o que foi vendido da consignação', 'nat' => 'VENDA DE MERCADORIA EM CONSIGNACAO', 'cfop' => '?114', 'cst' => '41', 'origem' => true, 'cobra' => true, 'ibs' => true],
        'consignacao_volta' => ['nome' => 'Receber de volta da consignação', 'nat' => 'DEVOLUCAO DE MERCADORIA EM CONSIGNACAO', 'cfop' => '?918', 'entrada' => true, 'origem' => true, 'imposto' => true],
        'futura_fatura' => ['nome' => 'Faturar para entregar depois', 'nat' => 'SIMPLES FATURAMENTO PARA ENTREGA FUTURA', 'cfop' => '?922', 'cst' => '41', 'cobra' => true],
        'futura_remessa' => ['nome' => 'Entregar o que já foi faturado', 'nat' => 'REMESSA DE VENDA PARA ENTREGA FUTURA', 'cfop' => '?117', 'origem' => true, 'imposto' => true, 'ibs' => true],
        'transferencia' => ['nome' => 'Transferir para outra filial', 'nat' => 'TRANSFERENCIA DE MERCADORIA', 'cfop' => '?152', 'cst' => '41', 'classe' => '410002', 'filial' => true],
        'exportacao' => ['nome' => 'Exportar', 'nat' => 'EXPORTACAO DE MERCADORIA', 'cfop' => '7102', 'cst' => '41', 'csosn' => '300', 'pc' => '08', 'classe' => '410004', 'cobra' => true, 'exterior' => true,
            'fabrica' => true, 'campos' => self::PAIS + ['embarque_uf' => 'Estado do embarque (2 letras)', 'embarque_local' => 'Porto, aeroporto ou fronteira']],
        'importacao' => ['nome' => 'Receber importação', 'nat' => 'COMPRA NO EXTERIOR', 'cfop' => '3102', 'entrada' => true, 'imposto' => true, 'ibs' => true, 'exterior' => true, 'fabrica' => true, 'campos' => self::PAIS + [
            'di_numero' => 'Número da DI ou Duimp', 'di_data' => 'Data do registro', 'di_local' => 'Local do desembaraço', 'di_uf' => 'Estado do desembaraço (2 letras)', 'di_desembaraco' => 'Data do desembaraço',
            'di_via' => 'Transporte (1 marítimo, 4 aéreo, 7 rodoviário)', 'di_afrmm' => 'AFRMM, se marítimo', 'di_exportador' => 'Código do exportador'],
            'campos_item' => ['ii' => 'Imposto de importação', 'ipi' => 'IPI', 'pis' => 'PIS', 'cofins' => 'COFINS', 'despesas' => 'Despesas aduaneiras', 'icms' => 'Alíquota do ICMS (%)', 'adicao' => 'Adição', 'fabricante' => 'Código do fabricante']],
        'zona_franca' => ['nome' => 'Vender para a Zona Franca', 'nat' => 'VENDA PARA A ZONA FRANCA', 'cfop' => '?110', 'imposto' => true, 'ibs' => true, 'cobra' => true, 'fabrica' => true, 'campos' => ['suframa' => 'Inscrição do cliente na SUFRAMA']],
        'produtor_rural' => ['nome' => 'Comprar de produtor rural', 'nat' => 'COMPRA DE PRODUTOR RURAL', 'cfop' => '?102', 'entrada' => true, 'cst' => '51', 'csosn' => '900', 'pc' => '98', 'classe' => '410014', 'fabrica' => true,
            'campos' => ['produtor_chave' => 'Chave da nota do produtor, se eletrônica', 'produtor_numero' => 'Número da nota do produtor, se em papel', 'produtor_serie' => 'Série', 'produtor_mes' => 'Mês e ano da nota (mm/aaaa)']],
        'complemento_preco' => ['nome' => 'Complementar preço', 'nat' => 'COMPLEMENTO DE PRECO', 'cfop' => null, 'fin' => 2, 'origem' => true, 'imposto' => true, 'cobra' => true, 'ibs' => true],
        'complemento_icms' => ['nome' => 'Complementar ICMS', 'nat' => 'COMPLEMENTO DE ICMS', 'cfop' => null, 'fin' => 2, 'origem' => true],
        'estorno' => ['nome' => 'Estornar nota fora do prazo de cancelar', 'nat' => '999 - Estorno de NF-e nao cancelada no prazo legal', 'cfop' => null, 'fin' => 3, 'entrada' => true, 'origem' => true],
    ];

    /** Operação não onerosa sem previsão de tributação do IBS e da CBS (tabela cClassTrib, CST 410). */
    public const CLASSE_SEM_ONUS = '410999';

    /** @return array{nome:string,nat:string,cfop:?string,cst:?string,entrada:bool,origem:bool,imposto:bool,filial:bool,cobra:bool,ibs:bool,fin:int,classe:string,exterior:bool,fabrica:bool,csosn:string,pc:?string,campos:array<string,string>,campos_item:array<string,string>} */
    public static function de(string $chave): array
    {
        $o = self::OPERACOES[$chave] ?? throw new RuntimeException('Operação desconhecida.');

        return $o + ['cst' => null, 'entrada' => false, 'origem' => false, 'imposto' => false, 'filial' => false, 'cobra' => false, 'ibs' => false, 'fin' => 1,
            'classe' => self::CLASSE_SEM_ONUS, 'exterior' => false, 'fabrica' => false, 'csosn' => '400', 'pc' => null, 'campos' => [], 'campos_item' => []];
    }

    public static function cfop(string $modelo, bool $entrada, bool $mesmaUf, bool $fabricado = false): string
    {
        if ($fabricado) {
            $modelo = $modelo[0] . (self::FABRICADO[substr($modelo, -3)] ?? substr($modelo, -3));
        }
        if ($modelo[0] !== '?') {
            return $modelo; // comércio exterior: 3 na entrada e 7 na saída
        }

        return ($entrada ? ($mesmaUf ? '1' : '2') : ($mesmaUf ? '5' : '6')) . substr($modelo, -3);
    }

    /** CFOP inverso ao da nota estornada (5.102 vira 1.102); o que não tem inverso direto fica com o contador. */
    public static function cfopInverso(string $cfop): string
    {
        $fim = ['101' => '101', '102' => '102', '107' => '101', '108' => '102', '401' => '401', '403' => '403', '405' => '403', '117' => '117', '910' => '910',
            '912' => '912', '915' => '915', '917' => '917', '922' => '922', '949' => '949'][substr($cfop, 1)] ?? null;
        $inicio = ['5' => '1', '6' => '2'][$cfop[0] ?? ''] ?? null;
        if ($fim === null || $inicio === null) {
            throw new RuntimeException("O CFOP {$cfop} não tem inverso direto para estorno. Confirme o CFOP com o contador.");
        }

        return $inicio . $fim;
    }
}
