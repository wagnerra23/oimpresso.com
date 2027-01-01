<?php

declare(strict_types=1);

namespace Modules\NFSe\Services;

use App\Support\BR\CodigoDaCidade;
use Carbon\Carbon;
use DOMDocument;
use DOMXPath;
use Milon\Barcode\DNS2D;
use Modules\NFSe\Http\Controllers\NfseController;
use Modules\NFSe\Models\NfseEmissao;
use Mpdf\Mpdf;
use RuntimeException;

/**
 * DANFSe: o PDF da NFS-e nacional, montado do XML autorizado (UC-NFSD-12). A API que gerava o PDF foi desligada em 2026, e
 * a Nota Técnica SE/CGNFS-e 008/2026 passou a obrigação para o sistema de quem emite: blocos, ordem, títulos e textos daqui
 * são os do item 2 e do Anexo I dela. Nada é calculado: campo que o XML não traz sai como "-".
 */
final class Danfse
{
    private const CONSULTA = 'https://www.nfse.gov.br/ConsultaPublica/?tpc=1&chave=';

    private const EMITENTE = ['1' => 'Prestador', '2' => 'Tomador', '3' => 'Intermediário'];

    private const SITUACAO = ['100' => 'NFS-e Gerada', '102' => 'NFS-e de Decisão Judicial', '103' => 'NFS-e Avulsa', '107' => 'NFS-e MEI'];

    private const SIMPLES = ['1' => 'Não Optante', '2' => 'Optante - Microempreendedor Individual (MEI)', '3' => 'Optante - Microempresa ou Empresa de Pequeno Porte (ME/EPP)'];

    private const APURACAO = [
        '1' => 'Regime de apuração dos tributos federais e municipal pelo Simples Nacional',
        '2' => 'Tributos federais pelo Simples Nacional e ISSQN por fora, conforme a legislação municipal',
        '3' => 'Tributos federais e municipal por fora do Simples Nacional, conforme as legislações',
    ];

    private const ESPECIAL = ['0' => 'Nenhum', '1' => 'Ato Cooperado (Cooperativa)', '2' => 'Estimativa', '3' => 'Microempresa Municipal', '4' => 'Notário ou Registrador',
        '5' => 'Profissional Autônomo', '6' => 'Sociedade de Profissionais', '9' => 'Outros'];

    private const TRIBUTACAO = ['1' => 'Operação Tributável', '2' => 'Imunidade', '3' => 'Exportação de Serviço', '4' => 'Não Incidência'];

    private const RETENCAO = ['1' => 'Não Retido', '2' => 'Retido pelo Tomador', '3' => 'Retido pelo Intermediário'];

    private const RETENCAO_FEDERAL = ['0' => 'PIS/COFINS/CSLL Não Retidos', '1' => 'PIS/COFINS Retidos', '2' => 'PIS/COFINS Não Retidos', '3' => 'PIS/COFINS/CSLL Retidos',
        '4' => 'PIS/COFINS Retidos, CSLL Não Retido', '5' => 'PIS Retido, COFINS/CSLL Não Retido', '6' => 'COFINS Retido, PIS/CSLL Não Retido',
        '7' => 'PIS Não Retido, COFINS/CSLL Retidos', '8' => 'PIS/COFINS Não Retidos, CSLL Retido', '9' => 'COFINS Não Retido, PIS/CSLL Retidos'];

    private DOMXPath $x;

    /** A nota tem PDF para mostrar: o do provedor, quando ele devolve, ou o daqui, quando há o XML autorizado. */
    public static function disponivel(NfseEmissao $nota): bool
    {
        return filled($nota->pdf_url) || (in_array($nota->status, ['emitida', 'cancelada'], true) && NfseController::temXmlDaNota($nota->xml_retorno));
    }

    /** Bytes do PDF. */
    public function pdf(NfseEmissao $nota): string
    {
        $dados = $this->dados((string) $nota->xml_retorno, $nota->status === 'cancelada', $this->foiSubstituida($nota));
        $mpdf = new Mpdf(['tempDir' => storage_path('app/mpdf'), 'mode' => 'utf-8', 'format' => 'A4', 'default_font' => 'freesans', 'default_font_size' => 7,
            'margin_left' => 2, 'margin_right' => 2, 'margin_top' => 2, 'margin_bottom' => 2, 'margin_header' => 0, 'margin_footer' => 0, 'autoPageBreak' => false]);
        if ($dados['marca'] !== null) {
            $mpdf->SetWatermarkText($dados['marca'], 0.35);
            $mpdf->showWatermarkText = true;
            $mpdf->watermark_font = 'freesans';
        }
        $mpdf->SetTitle('NFS-e ' . $dados['numero']);
        $mpdf->shrink_tables_to_fit = 1;
        $mpdf->WriteHTML(view('nfse::danfse.nota', $dados)->render());

        return (string) $mpdf->Output('', 'S');
    }

    /**
     * O que vai no papel, lido do XML. Público para o teste conferir cada campo sem abrir o PDF.
     *
     * @return array<string,mixed>
     */
    public function dados(string $xml, bool $cancelada = false, bool $substituida = false): array
    {
        $doc = new DOMDocument();
        if ($xml === '' || ! @$doc->loadXML($xml)) {
            throw new RuntimeException('O XML desta nota não pôde ser lido.');
        }
        $this->x = new DOMXPath($doc);
        $chave = preg_replace('/^NFS/', '', (string) $this->x->evaluate('string(//*[local-name()="infNFSe"]/@Id)')) ?? '';
        if ($chave === '') {
            throw new RuntimeException('O arquivo guardado não é o XML de uma NFS-e autorizada.');
        }
        $n = fn (string $caminho): string => $this->ler('infNFSe/' . $caminho);
        $d = fn (string $caminho): string => $this->ler('infNFSe/DPS/infDPS/' . $caminho);
        $prest = $this->pessoa('infNFSe/DPS/infDPS/prest');
        $emit = $this->emitente();
        // O prestador da DPS vai só com documento e regime: o nome e o endereço são os que a Receita devolve em `emit`.
        $prest = $d('tpEmit') === '1' || $d('tpEmit') === '' ? array_map(fn (string $a, string $b): string => $a === '-' ? $b : $a, $prest, $emit) : array_values($prest);
        $prest = array_combine(self::PESSOA, $prest);
        $toma = $this->tem('infNFSe/DPS/infDPS/toma') ? $this->pessoa('infNFSe/DPS/infDPS/toma') : null;
        $dest = $this->tem('infNFSe/DPS/infDPS/IBSCBS/dest') ? $this->pessoa('infNFSe/DPS/infDPS/IBSCBS/dest') : null;
        $indDest = $d('IBSCBS/indDest') ?: $d('indDest');
        $regime = $d('prest/regTrib/regApTribSN');
        $codigo = $d('serv/cServ/cTribNac');
        $avulso = str_starts_with($codigo, '99');

        return [
            'homologacao' => $d('tpAmb') === '2',
            'marca' => $substituida ? 'SUBSTITUÍDA' : ($cancelada ? 'CANCELADA' : null),
            'municipio' => $avulso ? '' : trim($n('xLocEmi') . ($n('emit/enderNac/UF') !== '' ? ' / ' . $n('emit/enderNac/UF') : '')),
            'ambiente' => ['1' => 'Prefeitura', '2' => 'Sistema Nacional da NFS-e'][$n('ambGer')] ?? '-',
            'tipoAmbiente' => $d('tpAmb') === '2' ? 'Homologação' : 'Produção',
            'chave' => $chave,
            'qr' => app(DNS2D::class)->getBarcodePNG(self::CONSULTA . $chave, 'QRCODE', 4, 4),
            'numero' => $n('nNFSe') ?: '-',
            'nota' => [
                'Número da NFS-e' => $n('nNFSe') ?: '-', 'Competência da NFS-e' => $this->data($d('dCompet'), 'd/m/Y'), 'Data e Hora da Emissão da NFS-e' => $this->data($n('dhProc'), 'd/m/Y H:i:s'),
                'Número da DPS' => $d('nDPS') ?: '-', 'Série da DPS' => $d('serie') ?: '-', 'Data e Hora da Emissão da DPS' => $this->data($d('dhEmi'), 'd/m/Y H:i:s'),
                'Emitente da NFS-e' => self::EMITENTE[$d('tpEmit')] ?? '-', 'Situação da NFS-e' => self::curto(self::SITUACAO[$n('cStat')] ?? '-', 37),
                'Finalidade' => ($d('finNFSe') ?: $d('IBSCBS/finNFSe')) === '0' ? 'NFS-e regular' : '-',
            ],
            'prestador' => $prest + [
                'simples' => self::curto(self::SIMPLES[$d('prest/regTrib/opSimpNac')] ?? '-', 77),
                'apuracao' => self::curto(self::APURACAO[$regime] ?? '-', 90),
            ],
            'tomador' => $toma,
            'destinatario' => $dest,
            'destinatarioTexto' => $toma !== null && $indDest !== '1' ? 'O DESTINATÁRIO É O PRÓPRIO TOMADOR/ADQUIRENTE DA OPERAÇÃO' : 'DESTINATÁRIO DA OPERAÇÃO NÃO IDENTIFICADO NA NFS-e',
            'intermediario' => $this->tem('infNFSe/DPS/infDPS/interm') ? $this->pessoa('infNFSe/DPS/infDPS/interm') : null,
            'servico' => [
                'codigo' => ($codigo === '' ? '-' : preg_replace('/^(\d{2})(\d{2})(\d{2})$/', '$1.$2.$3', $codigo)) . ' / ' . ($d('serv/cServ/cTribMun') ?: '-'),
                'nbs' => $d('serv/cServ/cNBS') ?: '-',
                'local' => ($n('xLocPrestacao') ?: '-') . $this->uf($d('serv/locPrest/cLocPrestacao')) . ' / ' . ($d('serv/locPrest/cPaisPrestacao') ?: 'BR'),
                'nome' => self::curto($n('xTribMun') ?: ($n('xTribNac') ?: '-'), 167),
                'descricao' => self::curto($d('serv/cServ/xDescServ') ?: '-', 1297),
            ],
            'municipal' => [
                'Tipo de Tributação do ISSQN' => self::TRIBUTACAO[$d('valores/trib/tribMun/tribISSQN')] ?? '-',
                'Município / Sigla UF / País da Incidência do ISSQN' => ($n('xLocIncid') ?: '-') . $this->uf($n('cLocIncid')) . ($d('valores/trib/tribMun/cPaisResult') !== '' ? ' / ' . $d('valores/trib/tribMun/cPaisResult') : ''),
                'Regime Especial de Tributação do ISSQN' => self::ESPECIAL[$d('prest/regTrib/regEspTrib')] ?? '-',
                'Tipo de Imunidade do ISSQN' => $d('valores/trib/tribMun/tpImunidade') ?: '-',
                'Suspensão da Exigibilidade do ISSQN' => ['1' => 'Por decisão judicial', '2' => 'Por processo administrativo'][$d('valores/trib/tribMun/exigSusp/tpSusp')] ?? 'Não',
                'Número Processo Suspensão' => $d('valores/trib/tribMun/exigSusp/nProcesso') ?: '-',
                'Benefício Municipal' => $n('valores/tpBM') ?: '-',
                'Cálculo do BM' => $this->reais($n('valores/vCalcBM')),
                'Total Deduções/Reduções' => $this->reais($n('valores/vCalcDR') ?: $d('valores/vDedRed/vDR')),
                'Desconto Incondicionado' => $this->reais($d('valores/vDescCondIncond/vDescIncond')),
                'BC ISSQN' => $this->reais($n('valores/vBC')),
                'Alíquota Aplicada' => $this->pontos($n('valores/pAliqAplic')),
                'Retenção do ISSQN' => self::RETENCAO[$d('valores/trib/tribMun/tpRetISSQN')] ?? '-',
                'ISSQN Apurado' => $this->reais($n('valores/vISSQN')),
            ],
            'federal' => [
                'IRRF' => $this->reais($d('valores/trib/tribFed/vRetIRRF')),
                'Contribuição Previdenciária - Retida' => $this->reais($d('valores/trib/tribFed/vRetCP')),
                'Contribuições Sociais - Retidas' => $this->reais($d('valores/trib/tribFed/vRetCSLL')),
                'Descrição Contrib. Sociais - Retidas' => self::RETENCAO_FEDERAL[$d('valores/trib/tribFed/piscofins/tpRetPisCofins')] ?? '-',
            ] + ($d('dCompet') < '2027-01-01' ? [
                'PIS - Débito Apuração Própria' => $this->reais($d('valores/trib/tribFed/piscofins/vPis')),
                'COFINS - Débito Apuração Própria' => $this->reais($d('valores/trib/tribFed/piscofins/vCofins')),
            ] : []),
            'ibscbs' => $this->ibsCbs(),
            'totais' => [
                'Valor da Operação / Serviço' => $this->reais($d('valores/vServPrest/vServ')),
                'Desconto Incondicionado' => $this->reais($d('valores/vDescCondIncond/vDescIncond')),
                'Desconto Condicionado' => $this->reais($d('valores/vDescCondIncond/vDescCond')),
                'Total das Retenções (ISSQN / Federais)' => $this->reais($n('valores/vTotalRet')),
                'Valor Líquido da NFS-e' => $this->reais($n('valores/vLiq')),
                'Total do IBS/CBS' => $this->reais($this->soma([$n('IBSCBS/totCIBS/gIBS/vIBSTot'), $n('IBSCBS/totCIBS/gCBS/vCBS')])),
                'Valor Líquido da NFS-e + IBS/CBS' => $this->reais($n('IBSCBS/totCIBS/vTotNF') ?: $n('valores/vLiq')),
            ],
            'complementares' => $this->complementares(),
            'tributos' => $this->tributosAproximados(),
        ];
    }

    private const PESSOA = ['documento', 'im', 'fone', 'nome', 'municipio', 'ibge', 'endereco', 'email'];

    /** @return array<string,string> */
    private function pessoa(string $base): array
    {
        $l = fn (string $c): string => $this->ler("{$base}/{$c}");
        $exterior = $l('end/endExt/xCidade');
        $cidade = $l('end/endNac/cMun');

        return array_combine(self::PESSOA, [
            $this->documento($l('CNPJ') ?: $l('CPF')) ?: ($l('NIF') ?: '-'), $l('IM') ?: '-', $this->telefone($l('fone')), self::curto($l('xNome') ?: '-', 77),
            $exterior ?: ($cidade === '' ? '-' : trim(CodigoDaCidade::nome($cidade) . $this->uf($cidade), ' /')),
            $cidade === '' ? ($l('end/endExt/cEndPost') ?: '-') : "{$cidade} / " . $this->cep($l('end/endNac/CEP')),
            self::curto(implode(', ', array_filter([$l('end/xLgr'), $l('end/nro'), $l('end/xCpl'), $l('end/xBairro')])) ?: '-', 77), $l('email') ?: '-',
        ]);
    }

    /** @return array<string,string> quem emitiu, como a Receita devolve */
    private function emitente(): array
    {
        $l = fn (string $c): string => $this->ler("infNFSe/emit/{$c}");

        return array_combine(self::PESSOA, [
            $this->documento($l('CNPJ') ?: $l('CPF')) ?: '-', $l('IM') ?: '-', $this->telefone($l('fone')), self::curto($l('xNome') ?: '-', 77),
            ($this->ler('infNFSe/xLocEmi') ?: '-') . ($l('enderNac/UF') !== '' ? ' / ' . $l('enderNac/UF') : ''),
            $l('enderNac/cMun') === '' ? '-' : $l('enderNac/cMun') . ' / ' . $this->cep($l('enderNac/CEP')),
            self::curto(implode(', ', array_filter([$l('enderNac/xLgr'), $l('enderNac/nro'), $l('enderNac/xCpl'), $l('enderNac/xBairro')])) ?: '-', 77), $l('email') ?: '-',
        ]);
    }

    /** @return array<string,string>|null nulo quando a nota não leva o grupo */
    private function ibsCbs(): ?array
    {
        if (! $this->tem('infNFSe/IBSCBS') && ! $this->tem('infNFSe/DPS/infDPS/IBSCBS')) {
            return null;
        }
        $n = fn (string $c): string => $this->ler("infNFSe/IBSCBS/{$c}");
        $d = fn (string $c): string => $this->ler("infNFSe/DPS/infDPS/IBSCBS/{$c}");
        $v = 'valores/';

        return [
            'CST / cClassTrib' => ($d('valores/trib/gIBSCBS/CST') ?: ($d('valores/trib/CST') ?: '-')) . ' / ' . ($d('valores/trib/gIBSCBS/cClassTrib') ?: ($d('valores/trib/cClassTrib') ?: '-')),
            'Indicador de Operação / Código IBGE / Município de Incidência' => ($d('cIndOp') ?: '-') . ' / ' . ($n('cLocalidadeIncid') ?: '-') . ' / ' . ($n('xLocalidadeIncid') ?: '-') . $this->uf($n('cLocalidadeIncid')),
            'Base de Cálculo após Exclusões e Reduções' => $this->reais($n($v . 'vBC')),
            'Red. Alíquota IBS / CBS' => $this->pontos($n($v . 'uf/pRedAliqUF')) . ' / ' . $this->pontos($n($v . 'fed/pRedAliqCBS')),
            'Alíquota - IBS UF / IBS Mun' => $this->pontos($n($v . 'uf/pIBSUF')) . ' / ' . $this->pontos($n($v . 'mun/pIBSMun')),
            'Alíq. Efetiva Municipal - IBS' => $this->pontos($n($v . 'mun/pAliqEfetMun')),
            'Valor Apurado Municipal - IBS' => $this->reais($n('totCIBS/gIBS/gIBSMunTot/vIBSMun')),
            'Alíq. Efetiva Estadual - IBS' => $this->pontos($n($v . 'uf/pAliqEfetUF')),
            'Valor Apurado Estadual - IBS' => $this->reais($n('totCIBS/gIBS/gIBSUFTot/vIBSUF')),
            'Valor Total Apurado - IBS' => $this->reais($n('totCIBS/gIBS/vIBSTot')),
            'Alíquota - CBS / Efetiva' => $this->pontos($n($v . 'fed/pCBS')) . ' / ' . $this->pontos($n($v . 'fed/pAliqEfetCBS')),
            'Valor Total Apurado - CBS' => $this->reais($n('totCIBS/gCBS/vCBS')),
        ];
    }

    private function complementares(): string
    {
        $d = fn (string $c): string => $this->ler("infNFSe/DPS/infDPS/{$c}");
        $partes = array_filter([
            'Inf. Cont.' => $d('serv/infoCompl/xInfComp'), 'NFS-e Subst.' => $d('subst/chSubstda'), 'Doc. Ref.' => $d('serv/infoCompl/docRef'), 'Cod. Obra' => $d('serv/obra/cObra'),
            'Insc. Imob.' => $d('serv/obra/inscImobFisc'), 'Cod. Evt.' => $d('serv/atvEvento/idAtvEvt'), 'Doc. Tec.' => $d('serv/infoCompl/idDocTec'), 'Núm. Ped.' => $d('serv/infoCompl/xPed'),
            'Inf. A. T. Mun.' => $this->ler('infNFSe/xOutInf'),
        ], fn (string $v): bool => $v !== '');

        return self::curto(implode(' | ', array_map(fn (string $k, string $v): string => "{$k}: {$v}", array_keys($partes), $partes)), 1997);
    }

    /** Linha fixa e obrigatória (Lei 12.741/2012). O Simples informa um percentual só, que é o da empresa. */
    private function tributosAproximados(): string
    {
        $t = fn (string $c): string => $this->ler("infNFSe/DPS/infDPS/valores/trib/totTrib/{$c}");
        $um = fn (string $s): string => $t("vTotTrib/vTotTrib{$s}") !== '' ? $this->reais($t("vTotTrib/vTotTrib{$s}")) : $this->pontos($t("pTotTrib/pTotTrib{$s}"));

        return 'Totais Aproximados dos Tributos cfe. Lei nº 12.741/2012: ' . ($t('pTotTribSN') !== ''
            ? 'Simples Nacional: ' . $this->pontos($t('pTotTribSN'))
            : 'Federais: ' . $um('Fed') . '; Estaduais: ' . $um('Est') . '; Municipais: ' . $um('Mun'));
    }

    private function foiSubstituida(NfseEmissao $nota): bool
    {
        // SUPERADMIN: o PDF também sai no job do e-mail, sem sessão; a empresa é a da própria nota.
        return $nota->exists && NfseEmissao::withoutGlobalScopes()->where('business_id', $nota->business_id)
            ->where('substitui_id', $nota->id)->where('status', 'emitida')->exists();
    }

    private function no(string $caminho): string
    {
        return '//*[local-name()="' . implode('"]/*[local-name()="', explode('/', $caminho)) . '"]';
    }

    private function ler(string $caminho): string
    {
        return trim((string) $this->x->evaluate('string(' . $this->no($caminho) . ')'));
    }

    private function tem(string $caminho): bool
    {
        return (float) $this->x->evaluate('count(' . $this->no($caminho) . ')') > 0;
    }

    /** @param list<string> $valores */
    private function soma(array $valores): string
    {
        $preenchidos = array_filter($valores, fn (string $v): bool => $v !== '');

        return $preenchidos === [] ? '' : (string) round(array_sum(array_map('floatval', $preenchidos)), 2);
    }

    private function reais(string $v): string
    {
        return is_numeric($v) ? 'R$ ' . number_format((float) $v, 2, ',', '.') : '-';
    }

    private function pontos(string $v): string
    {
        return is_numeric($v) ? number_format((float) $v, 2, ',', '.') . '%' : '-';
    }

    private function data(string $v, string $formato): string
    {
        return $v === '' ? '-' : Carbon::parse($v)->format($formato);
    }

    private function documento(string $v): string
    {
        return match (strlen($v)) {
            14 => (string) preg_replace('/^(.{2})(.{3})(.{3})(.{4})(.{2})$/', '$1.$2.$3/$4-$5', $v),
            11 => (string) preg_replace('/^(.{3})(.{3})(.{3})(.{2})$/', '$1.$2.$3-$4', $v),
            default => $v,
        };
    }

    private function telefone(string $v): string
    {
        return $v === '' ? '-' : (string) preg_replace('/^(\d{2})(\d{4,5})(\d{4})$/', '($1) $2-$3', $v);
    }

    private function cep(string $v): string
    {
        return $v === '' ? '-' : (string) preg_replace('/^(\d{5})(\d{3})$/', '$1-$2', $v);
    }

    private function uf(string $ibge): string
    {
        $uf = CodigoDaCidade::uf($ibge);

        return $uf === null ? '' : " / {$uf}";
    }

    /** Reticências acima do limite da nota técnica (item de truncamento). */
    private static function curto(string $v, int $max): string
    {
        return mb_strlen($v) > $max ? mb_substr($v, 0, $max - 3) . '...' : $v;
    }
}
