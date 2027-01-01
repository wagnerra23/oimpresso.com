<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Tributacao;

use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Database\Seeders\NfeIcmsUfSeeder;
use Modules\NfeBrasil\Models\NfeBusinessConfig;
use Modules\NfeBrasil\Models\NfeFiscalRule;
use Modules\NfeBrasil\Services\MotorTributarioService;
use Modules\NfeBrasil\Services\NfeService;
use Modules\NfeBrasil\Services\Operacoes\CatalogoDeOperacoes;
use RuntimeException;

/**
 * Todas as notas que o sistema tira e de onde vem o imposto de cada uma (UC-NFTR-113). A venda é calculada pelo mesmo
 * código da emissão, com a regra proposta no lugar da atual; as outras notas são descritas pelo catálogo que as emite.
 */
final class SituacoesDeNota
{
    /** Valor do exemplo: a tela mostra percentual, e com 100 o valor do item é o próprio percentual. */
    private const EXEMPLO = 100.0;

    public function __construct(private readonly NfeService $nfe) {}

    /**
     * A venda do NCM para cada tipo de cliente, como se `$regra` já valesse.
     *
     * @return list<array{caso:string,cfop:?string,codigo:?string,icms:?float,difal:?float,aviso:?string}>
     */
    public function daVenda(NfeFiscalRule $regra, int $origemMercadoria): array
    {
        $biz = (int) $regra->business_id;
        $de = (string) $regra->uf_origem;
        $business = DB::table('business')->where('id', $biz)->first();
        $ncmPadrao = (string) (NfeBusinessConfig::where('business_id', $biz)->first()?->tributacao_default['ncm_default'] ?? '');
        $motor = MotorTributarioService::comHipotese($regra);
        $crt = $this->nfe->crtDaNota($business, []);

        $casos = [['Pessoa física ou empresa sem inscrição estadual, no estado', $de, false], ['Empresa com inscrição estadual, no estado', $de, true]];
        foreach ($this->destinos($de) as $uf) {
            $casos[] = ["Empresa com inscrição estadual, {$uf}", $uf, true];
            $casos[] = ["Pessoa física ou empresa sem inscrição estadual, {$uf}", $uf, false];
        }

        return array_map(function (array $c) use ($biz, $de, $regra, $origemMercadoria, $ncmPadrao, $motor, $crt): array {
            [$caso, $para, $contribuinte] = $c;
            try {
                $interna = $this->nfe->internaDoSt($biz, $de, $para, $contribuinte);
                $this->nfe->garantirInternaDoDifal(true, $de, $para, $contribuinte, $interna, $motor->simplesSemDifal($biz, $crt, $de, $para, 1.0));
                $det = $this->nfe->montarItensNfe(
                    linhas: [['sell_line_id' => null, 'product_id' => null, 'cprod' => 'EXEMPLO', 'xprod' => 'EXEMPLO', 'ncm' => $regra->ncm, 'origem' => $origemMercadoria,
                        'unidade' => 'UN', 'quantidade' => 1, 'valor_unitario' => self::EXEMPLO]],
                    valorNota: self::EXEMPLO, frete: 0.0, ncmDefault: strlen($ncmPadrao) === 8 ? $ncmPadrao : (string) $regra->ncm, motor: $motor, businessId: $biz,
                    ufOrigem: $de, ufDestino: $para, internaDestino: $interna, destinatarioContribuinte: $contribuinte, crtDaNota: $crt,
                )['dets'][0];
            } catch (RuntimeException $e) {
                return ['caso' => $caso, 'cfop' => null, 'codigo' => null, 'icms' => null, 'difal' => null, 'aviso' => $e->getMessage()];
            }

            return ['caso' => $caso, 'cfop' => $det['cfop'], 'codigo' => $det['icms']['cst_csosn'], 'icms' => round($det['icms']['picms'] / 100, 6),
                'difal' => $det['difal'] === null ? null : round(max(0, $det['difal']['p_interna'] - $det['difal']['p_inter']), 6), 'aviso' => null];
        }, $casos);
    }

    /**
     * As notas que não dependem da classificação do NCM, ou que só herdam a regra dele.
     *
     * @return list<array{nota:string,sentido:string,cfop:string,imposto:string}>
     */
    public function outras(int $businessId): array
    {
        $business = DB::table('business')->where('id', $businessId)->first();
        $usaCst = CoerenciaFiscalDoItem::usaCst($this->nfe->crtDaNota($business, []));
        $linhas = [
            ['nota' => 'Bonificação ou brinde', 'sentido' => 'saída', 'cfop' => '5910 ou 6910', 'imposto' => 'O da regra do produto, sem cobrança. A natureza de bonificação da empresa, se houver, vale no lugar.'],
            ['nota' => 'Devolução de venda (o cliente devolve)', 'sentido' => 'entrada', 'cfop' => 'o de devolução da nota de venda', 'imposto' => 'Copiado da nota de venda. Mudar a regra não muda a devolução do que já foi vendido.'],
            ['nota' => 'Devolução de compra (ao fornecedor)', 'sentido' => 'saída', 'cfop' => 'o de devolução da compra', 'imposto' => 'Copiado da nota do fornecedor.'],
            ['nota' => 'Compra do fornecedor', 'sentido' => 'entrada', 'cfop' => 'o da compra', 'imposto' => 'O da nota do fornecedor. O sistema só registra, não emite.'],
        ];
        foreach (array_keys(CatalogoDeOperacoes::OPERACOES) as $chave) {
            $o = CatalogoDeOperacoes::de($chave);
            $linhas[] = [
                'nota' => $o['nome'], 'sentido' => $o['entrada'] ? 'entrada' : 'saída', 'cfop' => $this->cfops($o),
                'imposto' => match (true) {
                    $chave === 'importacao' => 'O da declaração de importação, digitado na nota.',
                    $chave === 'zona_franca' => 'O da regra do produto, com as contas que a lei da Zona Franca manda.',
                    $chave === 'complemento_icms' => 'A diferença de ICMS da nota complementada, digitada.',
                    $chave === 'estorno' => 'O mesmo da nota estornada.',
                    $o['imposto'] => 'O da regra do produto, com o CFOP da operação. A natureza da empresa com esse CFOP, se houver, vale no lugar.',
                    default => 'Sem destaque de imposto (' . ($usaCst ? 'CST ' . $o['cst'] : 'CSOSN ' . $o['csosn']) . '). A natureza da empresa com esse CFOP, se houver, vale no lugar.',
                },
            ];
        }

        return $linhas;
    }

    /** @param array{cfop:?string,entrada:bool} $o */
    private function cfops(array $o): string
    {
        if ($o['cfop'] === null) {
            return 'pela nota de origem';
        }
        $dentro = CatalogoDeOperacoes::cfop($o['cfop'], $o['entrada'], true);
        $fora = CatalogoDeOperacoes::cfop($o['cfop'], $o['entrada'], false);

        return $dentro === $fora ? $dentro : "{$dentro} ou {$fora}";
    }

    /** Um estado de cada alíquota interestadual que a origem usa. @return list<string> */
    private function destinos(string $de): array
    {
        $ufs = [];
        foreach (['SP', 'RJ', 'BA'] as $uf) {
            $p = NfeIcmsUfSeeder::interestadual($de, $uf);
            if ($p !== null) {
                $ufs[(string) $p] ??= $uf;
            }
        }

        return array_values($ufs);
    }
}
