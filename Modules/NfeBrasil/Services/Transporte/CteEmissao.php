<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Transporte;

use App\Support\BR\CodigoDaCidade;
use Closure;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Models\NfeBusinessConfig;
use Modules\NfeBrasil\Models\NfeCte;
use Modules\NfeBrasil\Models\NfeMdfe;
use Modules\NfeBrasil\Services\CertificadoService;
use Modules\NfeBrasil\Services\NfeService;
use Modules\NfeBrasil\Services\Tributacao\IbsCbsDoItem;
use NFePHP\Common\Certificate;
use NFePHP\Common\UFList;
use NFePHP\CTe\Complements;
use NFePHP\CTe\MakeCTe;
use NFePHP\CTe\Tools as ToolsCte;
use NFePHP\DA\CTe\Dacte;
use NFePHP\MDFe\Tools as ToolsMdfe;
use RuntimeException;

/**
 * CT-e modelo 57, rodoviário, de quem presta o transporte: transmitir e cancelar (US-FISCAL-029).
 *
 * ICMS: o Simples e o MEI saem no grupo próprio (ICMSSN), sem destaque. No regime normal, o CST e a alíquota são de
 * quem emite: 00 (tributado), 40, 41 ou 51. Se o transporte começa em outro estado, o imposto é daquele estado e sai
 * no grupo ICMSOutraUF. IBS e CBS: só no regime normal (NT 2025.001, exceção para CRT 1, 2 e 4), na alíquota do ano,
 * sobre o frete sem o ICMS. O total (vTotDFe) soma os dois a partir de 2027; em 2026 repete o frete. Em janeiro e
 * fevereiro de 2027 o PIS e a Cofins ainda existem e sairiam da base, mas o CT-e não os traz: ficou para o contador.
 *
 * @extends DocumentoDeTransporte<NfeCte>
 */
class CteEmissao extends DocumentoDeTransporte
{
    /** Situações do ICMS que o CT-e aceita aqui, no regime normal. */
    public const CSTS = ['00' => 'Tributado', '40' => 'Isento', '41' => 'Não tributado', '51' => 'Diferido'];

    private const TOMA = ['remetente' => 0, 'expedidor' => 1, 'recebedor' => 2, 'destinatario' => 3];

    public function __construct(CertificadoService $certificados, private readonly NfeService $nfe, ?Closure $toolsFactory = null)
    {
        parent::__construct($certificados, $toolsFactory);
    }

    protected function tipo(): string
    {
        return 'cte';
    }

    protected function nome(): string
    {
        return 'CT-e';
    }

    protected function modelo(): string
    {
        return NfeCte::class;
    }

    protected function horasParaCancelar(): int
    {
        return 168; // Ajuste SINIEF 09/2007, cláusula 14
    }

    protected function leiaute(): array
    {
        return ['versao' => '4.00', 'schemes' => 'PL_CTe_400_RTC'];
    }

    protected function novoTools(string $config, Certificate $certificado): ToolsCte
    {
        $t = new ToolsCte($config, $certificado);
        $t->model(57);

        return $t;
    }

    protected function assinar(ToolsMdfe|ToolsCte $tools, string $xml): string
    {
        return $tools instanceof ToolsCte ? $tools->signCTe($xml) : throw new RuntimeException('Serviço errado para o CT-e.');
    }

    protected function enviar(ToolsMdfe|ToolsCte $tools, string $assinado): string
    {
        return $tools instanceof ToolsCte ? $tools->sefazEnviaCTe($assinado) : throw new RuntimeException('Serviço errado para o CT-e.');
    }

    protected function protocolar(string $xml, string $resposta): string
    {
        return Complements::toAuthorize($xml, $resposta);
    }

    protected function desenhar(string $xml): string
    {
        return (string) (new Dacte($xml))->render();
    }

    /** Regime de quem emite: 1 Simples, 2 Simples acima do sublimite, 3 normal, 4 MEI. A mesma conta da NF-e. */
    public static function regime(int $businessId): int
    {
        $crt = (int) (DB::table('business')->where('id', $businessId)->value('regime') ?? 1) ?: 1;

        return $crt === 1 && NfeBusinessConfig::withoutGlobalScopes()->where('business_id', $businessId)->value('regime') === 'mei' ? 4 : $crt; // SUPERADMIN: roda em fila, empresa no where
    }

    /**
     * Imposto do frete, em centavos exatos: ICMS por dentro e, no regime normal, IBS e CBS do ano por fora.
     *
     * @return array{icms:float,base_ibs_cbs:float,total:float,ibs_cbs:?array<string,mixed>}
     */
    public static function impostos(int $crt, float $frete, ?string $cst, float $aliquotaIcms, int $ano): array
    {
        $icms = in_array($crt, [1, 4], true) || $cst !== '00' ? 0.0 : round($frete * $aliquotaIcms / 100, 2);
        $grupo = null;
        $total = $frete;
        if ($crt === 3) {
            $recusa = fn (string $m): RuntimeException => new RuntimeException("CT-e: {$m}");
            $grupo = IbsCbsDoItem::campos('000', IbsCbsDoItem::base($frete, $icms), IbsCbsDoItem::doAno($ano, $recusa));
            $total = $ano >= 2027 ? round($frete + $grupo['valor_ibs'] + $grupo['valor_cbs'], 2) : $frete;
        }

        return ['icms' => $icms, 'base_ibs_cbs' => (float) ($grupo['ibs_cbs']['base'] ?? 0), 'total' => $total, 'ibs_cbs' => $grupo];
    }

    protected function montar(NfeMdfe|NfeCte $doc): string
    {
        if (! $doc instanceof NfeCte) {
            throw new RuntimeException('Documento errado para o CT-e.');
        }
        $emit = $this->emitente((int) $doc->business_id);
        $frete = (float) $doc->valor_prestacao;
        $peso = (float) $doc->peso_kg;
        if ($frete <= 0 || $peso <= 0 || preg_match('/^\d{8}$/', (string) $doc->rntrc) !== 1) {
            throw new RuntimeException('Informe o valor do frete, o peso da carga e o RNTRC (8 números da ANTT).');
        }
        $partes = [];
        foreach (['remetente' => $doc->remetente_contact_id, 'expedidor' => $doc->expedidor_contact_id, 'recebedor' => $doc->recebedor_contact_id, 'destinatario' => $doc->destinatario_contact_id] as $papel => $contato) {
            if ($contato !== null) {
                $partes[$papel] = $this->parte((int) $doc->business_id, (int) $contato, $emit['uf'], $papel);
            }
        }
        $toma = $partes[$doc->tomador] ?? throw new RuntimeException("Escolha quem é o {$doc->tomador}: é quem paga este frete.");
        $ufIni = $doc->uf_inicio ?: ($partes['expedidor'] ?? $partes['remetente'])['uf'];
        $ufFim = $doc->uf_fim ?: ($partes['recebedor'] ?? $partes['destinatario'])['uf'];
        if (($ufIni === $ufFim) !== ($doc->cfop[0] === '5')) {
            throw new RuntimeException("O CFOP {$doc->cfop} não combina com um transporte de {$ufIni} para {$ufFim}: dentro do estado começa com 5, entre estados com 6.");
        }

        $crt = $emit['crt'];
        $simples = in_array($crt, [1, 4], true);
        $cst = $simples ? null : (string) $doc->cst_icms;
        if (! $simples && ! isset(self::CSTS[$cst])) {
            throw new RuntimeException('Informe a situação do ICMS do frete: tributado, isento, não tributado ou diferido.');
        }
        if ($cst === '00' && (float) $doc->aliquota_icms <= 0) {
            throw new RuntimeException('Informe a alíquota do ICMS do frete.');
        }
        if (! $simples && $ufIni !== $ufFim && $doc->tomador !== 'remetente' && $toma['ind'] === 9) {
            throw new RuntimeException('Neste frete parte do ICMS é do estado de destino, porque quem paga não é contribuinte. Essa divisão ainda não sai por aqui: veja com o contador.');
        }
        $imp = self::impostos($crt, $frete, $cst, (float) $doc->aliquota_icms, (int) now()->format('Y'));
        $doc->forceFill(['valor_icms' => number_format($imp['icms'], 2, '.', ''), 'uf_inicio' => $ufIni, 'uf_fim' => $ufFim])->save();

        $m = new MakeCTe('PL_CTe_400_RTC');
        $m->setOnlyAscii(true);
        $m->taginfCTe((object) ['Id' => '', 'versao' => '4.00']); // a biblioteca monta a chave
        $m->tagide((object) ['cUF' => UFList::getCodeByUF($emit['uf']), 'cCT' => (string) random_int(10000000, 99999999), 'CFOP' => $doc->cfop, 'natOp' => 'PRESTACAO DE SERVICO DE TRANSPORTE',
            'mod' => '57', 'serie' => (int) $doc->serie, 'nCT' => $doc->numero, 'dhEmi' => now()->format('Y-m-d\TH:i:sP'), 'tpImp' => '1', 'tpEmis' => '1', 'cDV' => '0', 'tpAmb' => $doc->ambiente,
            'tpCTe' => '0', 'procEmi' => '0', 'verProc' => '1.0', 'cMunEnv' => $emit['cod'], 'xMunEnv' => $emit['municipio'], 'UFEnv' => $emit['uf'], 'modal' => '01', 'tpServ' => '0',
            'cMunIni' => $this->municipio($ufIni, $doc->municipio_inicio), 'xMunIni' => mb_strtoupper($doc->municipio_inicio), 'UFIni' => $ufIni,
            'cMunFim' => $this->municipio($ufFim, $doc->municipio_fim), 'xMunFim' => mb_strtoupper($doc->municipio_fim), 'UFFim' => $ufFim, 'retira' => '1', 'indIEToma' => $toma['ind']]);
        $m->tagtoma3((object) ['toma' => (string) self::TOMA[$doc->tomador]]);
        $m->tagemit((object) ['CNPJ' => $emit['cnpj'], 'IE' => $emit['ie'], 'xNome' => $emit['nome'], 'xFant' => $emit['fantasia'] ?: null, 'CRT' => $crt]);
        $m->tagenderEmit((object) ['xLgr' => $emit['rua'], 'nro' => $emit['numero'], 'xBairro' => $emit['bairro'], 'cMun' => $emit['cod'], 'xMun' => $emit['municipio'], 'CEP' => $emit['cep'], 'UF' => $emit['uf']]);
        foreach (['remetente' => ['tagrem', 'tagenderReme'], 'expedidor' => ['tagexped', 'tagenderExped'], 'recebedor' => ['tagreceb', 'tagenderReceb'], 'destinatario' => ['tagdest', 'tagenderDest']] as $papel => [$quem, $onde]) {
            if (isset($partes[$papel])) {
                $m->{$quem}((object) $partes[$papel]['quem']);
                $m->{$onde}((object) $partes[$papel]['onde']);
            }
        }
        $m->tagvPrest((object) ['vTPrest' => $frete, 'vRec' => $frete]);
        $m->tagComp((object) ['xNome' => 'FRETE', 'vComp' => $frete]);
        $m->tagicms((object) match (true) {
            $simples => ['cst' => 'SN'],
            $cst !== '00' => ['cst' => $cst],
            $ufIni !== $emit['uf'] => ['cst' => '90', 'outraUF' => true, 'vBCOutraUF' => $frete, 'pICMSOutraUF' => (float) $doc->aliquota_icms, 'vICMSOutraUF' => $imp['icms']],
            default => ['cst' => '00', 'vBC' => $frete, 'pICMS' => (float) $doc->aliquota_icms, 'vICMS' => $imp['icms']],
        });
        if (($g = $imp['ibs_cbs']) !== null) {
            $m->tagIBSCBS((object) ['CST' => '000', 'cClassTrib' => '000001', 'vBC' => $g['ibs_cbs']['base'], 'gIBSUF_pIBSUF' => $g['ibs_cbs']['p_uf'] * 100, 'gIBSUF_vIBSUF' => $g['ibs_cbs']['v_uf'],
                'gIBSMun_pIBSMun' => $g['ibs_cbs']['p_mun'] * 100, 'gIBSMun_vIBSMun' => $g['ibs_cbs']['v_mun'], 'vIBS' => $g['valor_ibs'], 'gCBS_pCBS' => $g['ibs_cbs']['p_cbs'] * 100, 'gCBS_vCBS' => $g['valor_cbs']]);
        }
        $m->tagVTotDFe((object) ['vTotDFe' => $imp['total']]);
        $m->taginfCTeNorm();
        $m->taginfCarga((object) ['vCarga' => (float) $doc->valor_carga, 'proPred' => mb_substr($doc->produto_predominante, 0, 60)]);
        $m->taginfQ((object) ['cUnid' => '01', 'tpMed' => 'PESO BRUTO', 'qCarga' => $peso]);
        $doc->chave_nfe_44 !== null
            ? $m->taginfNFe((object) ['chave' => $doc->chave_nfe_44])
            : $m->taginfOutros((object) ['tpDoc' => '00', 'vDocFisc' => (float) $doc->valor_carga]);
        $m->taginfModal((object) ['versaoModal' => '4.00']);
        $m->tagrodo((object) ['RNTRC' => $doc->rntrc]);
        if (($resp = $this->responsavelTecnico()) !== null) {
            $m->taginfRespTec($resp);
        }
        try {
            return $m->getXML();
        } catch (RuntimeException $e) {
            throw new RuntimeException('Falta dado no CT-e, e nada foi enviado: ' . (self::errosDaMontagem($m->getErrors()) ?: $e->getMessage()), 0, $e);
        }
    }

    /** @return array{cnpj:string,ie:string,nome:string,fantasia:string,rua:string,numero:string,bairro:string,cod:string,municipio:string,cep:string,uf:string,crt:int} */
    private function emitente(int $businessId): array
    {
        $b = DB::table('business')->where('id', $businessId)->first() ?? throw new RuntimeException('Empresa não encontrada.');
        $uf = $this->nfe->resolverEmitente($b, null, '55')['uf'];
        $cidade = DB::table('cidades')->where('id', $b->cidade_id ?? 0)->first(['descricao', 'officeimpresso_codigo']);
        $e = ['cnpj' => (string) preg_replace('/\D/', '', (string) ($b->cnpj ?? '')), 'ie' => (string) preg_replace('/\D/', '', (string) ($b->ie ?? '')),
            'nome' => mb_substr((string) (($b->razao_social ?? '') ?: $b->name), 0, 60), 'fantasia' => mb_substr((string) $b->name, 0, 60), 'rua' => (string) ($b->rua ?? ''),
            'numero' => (string) (($b->numero ?? '') ?: 'SN'), 'bairro' => (string) ($b->bairro ?? ''), 'cod' => CodigoDaCidade::doEstado($cidade?->officeimpresso_codigo, $uf) ? (string) $cidade->officeimpresso_codigo : (string) CodigoDaCidade::achar($uf, $cidade?->descricao),
            'municipio' => mb_strtoupper((string) ($cidade->descricao ?? '')), 'cep' => (string) preg_replace('/\D/', '', (string) ($b->cep ?? '')), 'uf' => $uf, 'crt' => self::regime($businessId)];
        $falta = array_keys(array_filter(['CNPJ' => strlen($e['cnpj']) !== 14, 'inscrição estadual' => $e['ie'] === '', 'rua' => $e['rua'] === '', 'bairro' => $e['bairro'] === '',
            'cidade' => strlen($e['cod']) !== 7, 'CEP' => strlen($e['cep']) !== 8]));

        return $falta === [] ? $e : throw new RuntimeException('Complete o cadastro fiscal da empresa: falta ' . implode(', ', $falta) . '.');
    }

    /** @return array{uf:string,ind:int,quem:array<string,mixed>,onde:array<string,mixed>} */
    private function parte(int $businessId, int $id, string $ufEmit, string $papel): array
    {
        $c = DB::table('contacts')->where('business_id', $businessId)->where('id', $id)->whereNull('deleted_at')->first() ?? throw new RuntimeException("O {$papel} não foi encontrado nesta empresa.");
        $d = $this->nfe->destinatarioDoContato($c, $ufEmit) ?? throw new RuntimeException("{$c->name} está sem CPF ou CNPJ. Complete o cadastro.");
        if (($d['falta_no_endereco'] ?? null) !== null) {
            throw new RuntimeException("{$c->name}: falta " . Arr::join($d['falta_no_endereco'], ', ', ' e ') . ' no cadastro.');
        }
        $ind = (int) $d['ind_ie_dest'];
        $cod = CodigoDaCidade::doEstado($d['cod_municipio'], $d['uf']) ? $d['cod_municipio'] : $this->municipio($d['uf'], $d['municipio']);

        return ['uf' => $d['uf'], 'ind' => $ind,
            'quem' => ['CNPJ' => $d['cnpj'] ?? '', 'CPF' => $d['cpf'] ?? '', 'IE' => $ind === 2 ? 'ISENTO' : ($d['ie'] ?? null), 'xNome' => $d['nome'], 'xFant' => null, 'fone' => null, 'email' => null],
            'onde' => ['xLgr' => $d['logradouro'], 'nro' => $d['numero'], 'xCpl' => null, 'xBairro' => $d['bairro'], 'cMun' => $cod, 'xMun' => mb_strtoupper($d['municipio']), 'CEP' => ($d['cep'] ?? '') ?: null,
                'UF' => $d['uf'], 'cPais' => '1058', 'xPais' => 'BRASIL']];
    }
}
