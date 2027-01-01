<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Funcoes;

use App\Support\BR\Cnpj;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

/**
 * Funções novas do fiscal, por empresa, em `business.common_settings`. Tudo nasce desligado: quem não
 * ligar nada emite exatamente como antes. Ligar é decisão do dono, na Configuração do Fiscal ou no comando.
 */
final class FuncoesDoFiscal
{
    public const CHAVE = 'fiscal_funcoes';

    /** chave => o que muda para quem usa */
    public const FUNCOES = [
        'cadastro_emitente' => 'A empresa preenche aqui o CNPJ, a inscrição e o endereço que saem na nota',
        'parcelas' => 'A NF-e leva a fatura e as parcelas da venda a prazo, com os vencimentos',
        'observacao' => 'A observação da venda vai nas informações da nota',
        'tributos' => 'A nota ao consumidor mostra o valor aproximado dos tributos (Lei 12.741)',
        'pedido' => 'O número do pedido de compra do cliente vai em cada item da NF-e',
        'kit_em_pecas' => 'A nota da venda com kit lista as peças, com o preço do kit repartido entre elas. Desligado, lista só o kit. Cada kit pode ter a própria escolha no cadastro',
        'autorizados' => 'O contador e outros autorizados podem baixar o XML no portal da NF-e',
        'carta' => 'A carta de correção avisa quando o texto trata do que ela não pode corrigir',
        'operacoes' => 'Notas de remessa, retorno, consignação, entrega futura, transferência, complemento e estorno',
        'corrigir_recusa' => 'Nota recusada pela inscrição do cliente: busca o cadastro na SEFAZ, mostra o que muda e reenvia com um clique',
        'substituir_nfse' => 'Trocar uma NFS-e errada por outra, com o cancelamento da antiga feito pela prefeitura',
        'nfse_inss_irrf' => 'NFS-e com retenção de INSS e de imposto de renda, na alíquota que quem emite marcar',
        'nfse_obra' => 'NFS-e de obra: o número ou o endereço dela, e o material fora da base do ISS',
        'simples_2027' => 'Simples: a nota mostra a parte do IBS e da CBS que vai dentro do DAS, a partir de 01/03/2027',
        'simples_por_fora' => 'Simples que optou por pagar o IBS e a CBS por fora: a nota sai com o imposto destacado, como a do regime normal',
        'nfse_por_fora' => 'Simples que optou por pagar o IBS e a CBS por fora: a nota de serviço já leva a classificação dos dois em janeiro de 2027, sem esperar março',
        'sped_das_notas' => 'O SPED sai das notas autorizadas, item por item, com as compras recebidas e a lista do que falta o contador decidir',
        'sped_saldos' => 'O SPED leva o saldo de estoque do fim do mês e corrige o mês já entregue (Bloco K, K200 e K280), para indústria e atacado obrigados',
        'sped_contribuicoes' => 'Lucro Presumido: o SPED Contribuições sai das notas de produto e de serviço, com o PIS e a Cofins do mês',
        'gnre' => 'A nota com imposto de outro estado mostra o valor da guia e gera o arquivo da GNRE',
        'nota_com_pedido' => 'Conferir a nota do fornecedor com o pedido de compra: quantidade, preço e item que ninguém pediu',
        'difal_compra' => 'Na compra de outro estado, mostrar a diferença de ICMS devida aqui: uso próprio, imobilizado e a antecipação do Simples',
        'mudancas_de_regra' => 'O Fiscal avisa a mudança de regra oficial com 60 dias, e quantos produtos ela pega',
        'api_notas' => 'Outro sistema consulta as notas e pede a emissão pela API, com o token de um usuário daqui',
        'aviso_nota' => 'Outro sistema é avisado quando a nota é autorizada, recusada ou cancelada',
        'mdfe' => 'MDF-e da entrega própria: transmitir, encerrar, cancelar e trocar o motorista, por enquanto só no ambiente de teste da SEFAZ',
        'cte' => 'CT-e de quem faz o transporte: transmitir e cancelar, por enquanto só no ambiente de teste da SEFAZ',
        'cte_do_frete' => 'O frete que a empresa contratou chega sozinho da SEFAZ, com o valor e as notas de cada CT-e',
        'notas_de_teste' => 'Notas de teste: roteiro na homologação da SEFAZ, sem valor fiscal, numa série só de teste',
    ];

    public const AJUSTES = [
        'tributos_pct' => 0.0,          // Simples e MEI: percentual do contador. 0 = só o imposto calculado na nota
        'pedido_campo' => 'ref_no',     // coluna da venda que guarda o pedido do cliente
        'autorizados' => [],            // CNPJ ou CPF, até 10 (leiaute 4.00, grupo GA)
        'simples_anexo' => 'I',         // I = comércio, II = indústria: quem diz é o contador
        'sped_atividade' => 'revenda',  // revenda ou industria: decide o CFOP da compra
        'sped_perfil' => 'A',           // A ou B: o enquadramento no estado, do contador. Sem enquadramento, A (NT EFD 2026.001, 2.6.1, j)
        'sped_cod_receita' => '',       // código da guia do ICMS no estado, do contador
        'sped_saldo_credor' => 0.0,     // crédito que sobrou do mês anterior ao arquivo
        'difal_compra_base' => 'dupla', // dupla (LC 87, art. 13, § 6º) ou unica, no estado que cobra só a diferença
        'simples_rbt12' => 0.0,         // receita dos 12 meses do contador. 0 = soma das vendas do sistema
    ];

    public const CAMPOS_DO_PEDIDO = ['ref_no', 'custom_field_1', 'custom_field_2', 'custom_field_3', 'custom_field_4'];

    public static function ligada(int $businessId, string $funcao): bool
    {
        return in_array($funcao, self::ligadas($businessId), true);
    }

    /** O leiaute da NT 2026.005 veio na versão de dezembro de 2026 da biblioteca da NF-e; sem ele, as duas funções esperam. */
    private const ESPERAM_O_LEIAUTE = ['simples_2027', 'simples_por_fora'];

    /** @return array<string,string> as funções que podem ser ligadas com a biblioteca instalada */
    public static function disponiveis(): array
    {
        return is_dir(base_path('vendor/nfephp-org/sped-nfe/schemes/PL_010h'))
            ? self::FUNCOES
            : array_diff_key(self::FUNCOES, array_flip(self::ESPERAM_O_LEIAUTE));
    }

    /** @return list<string> */
    public static function ligadas(int $businessId): array
    {
        return array_values(array_intersect(array_keys(self::disponiveis()), (array) (self::ler($businessId)['ligadas'] ?? [])));
    }

    /** @return array{tributos_pct:float,pedido_campo:string,autorizados:list<string>,simples_anexo:string,simples_rbt12:float,difal_compra_base:string,sped_atividade:string,sped_perfil:string,sped_cod_receita:string,sped_saldo_credor:float} */
    public static function ajustes(int $businessId): array
    {
        return array_intersect_key((array) (self::ler($businessId)['ajustes'] ?? []), self::AJUSTES) + self::AJUSTES;
    }

    /**
     * @param list<string> $ligadas
     * @param array<string,mixed> $ajustes só o que muda
     */
    public static function definir(int $businessId, array $ligadas, array $ajustes = []): void
    {
        if (($estranhas = array_diff($ligadas, array_keys(self::FUNCOES))) !== []) {
            throw new InvalidArgumentException('Função desconhecida: ' . implode(', ', $estranhas));
        }
        if (($esperam = array_diff_key(array_intersect_key(self::FUNCOES, array_flip($ligadas)), self::disponiveis())) !== []) {
            throw new InvalidArgumentException('Espera a versão nova da biblioteca da NF-e: ' . implode('; ', $esperam));
        }
        if (isset($ajustes['autorizados'])) {
            $ajustes['autorizados'] = self::documentos((array) $ajustes['autorizados']);
        }
        if (isset($ajustes['pedido_campo']) && ! in_array($ajustes['pedido_campo'], self::CAMPOS_DO_PEDIDO, true)) {
            throw new InvalidArgumentException('Campo do pedido desconhecido.');
        }
        if (isset($ajustes['simples_anexo']) && ! in_array($ajustes['simples_anexo'], ['I', 'II'], true)) {
            throw new InvalidArgumentException('A nota de mercadoria do Simples é do Anexo I (comércio) ou II (indústria).');
        }
        if (isset($ajustes['sped_atividade']) && ! in_array($ajustes['sped_atividade'], ['revenda', 'industria'], true)) {
            throw new InvalidArgumentException('Atividade do SPED: revenda ou indústria.');
        }
        if (isset($ajustes['sped_perfil']) && ! in_array($ajustes['sped_perfil'], ['A', 'B'], true)) {
            throw new InvalidArgumentException('Perfil do SPED: A ou B.');
        }
        if (isset($ajustes['difal_compra_base']) && ! in_array($ajustes['difal_compra_base'], ['dupla', 'unica'], true)) {
            throw new InvalidArgumentException('Base da diferença de ICMS: dupla ou única.');
        }
        if (in_array('simples_2027', $ligadas, true) && in_array('simples_por_fora', $ligadas, true)) {
            throw new InvalidArgumentException('Escolha uma das duas: o IBS e a CBS dentro do DAS ou por fora.');
        }
        if (in_array('sped_saldos', $ligadas, true) && ! in_array('sped_das_notas', $ligadas, true)) {
            throw new InvalidArgumentException('O saldo de estoque vai no SPED lido das notas: ligue as duas funções.');
        }
        DB::transaction(function () use ($businessId, $ligadas, $ajustes) {
            $tudo = json_decode((string) DB::table('business')->where('id', $businessId)->lockForUpdate()->value('common_settings'), true);
            $tudo = is_array($tudo) ? $tudo : [];
            $antes = (array) ($tudo[self::CHAVE] ?? []);
            $tudo[self::CHAVE] = [
                'ligadas' => array_values(array_unique($ligadas)),
                'ajustes' => array_intersect_key($ajustes, self::AJUSTES) + (array) ($antes['ajustes'] ?? []),
            ];
            DB::table('business')->where('id', $businessId)->update(['common_settings' => json_encode($tudo)]);
        });
    }

    /**
     * CNPJ (também o de letras) e CPF sem pontuação; o que não tem o tamanho certo é recusado.
     *
     * @param list<string> $documentos
     * @return list<string>
     */
    private static function documentos(array $documentos): array
    {
        $saida = [];
        foreach ($documentos as $d) {
            $limpo = Cnpj::documentoFiscal((string) $d);
            if ($limpo === '') {
                continue;
            }
            if (! in_array(strlen($limpo), [11, 14], true)) {
                throw new InvalidArgumentException("Documento inválido: {$d}. Use CNPJ ou CPF.");
            }
            $saida[] = $limpo;
        }
        if (count(array_unique($saida)) > 10) {
            throw new InvalidArgumentException('A nota aceita até 10 autorizados.');
        }

        return array_values(array_unique($saida));
    }

    private static function ler(int $businessId): array
    {
        if ($businessId <= 0) {
            return []; // sem empresa na sessão, nada está ligado
        }
        $tudo = json_decode((string) DB::table('business')->where('id', $businessId)->value('common_settings'), true);

        return is_array($tudo) ? (array) ($tudo[self::CHAVE] ?? []) : [];
    }
}
