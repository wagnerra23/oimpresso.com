<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Transporte;

use DOMDocument;
use DOMElement;
use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Models\NfeCte;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Models\NfeMdfe;
use Modules\NfeBrasil\Models\NfeTransporteEvento;
use Modules\NfeBrasil\Support\ArquivoFiscal;
use NFePHP\Common\Certificate;
use NFePHP\Common\UFList;
use NFePHP\CTe\Tools as ToolsCte;
use NFePHP\DA\MDFe\Damdfe;
use NFePHP\MDFe\Complements;
use NFePHP\MDFe\Make;
use NFePHP\MDFe\Tools as ToolsMdfe;
use RuntimeException;

/**
 * MDF-e de carga própria, rodoviário: transmitir, encerrar, cancelar e incluir condutor (US-FISCAL-029).
 *
 * Emitente, municípios de descarga e valor da carga saem do XML das NF-e autorizadas, e não do cadastro: o manifesto
 * tem de bater com as notas que ele leva. Carga própria (tpEmit 2) não leva produto predominante (rejeição 725) nem
 * CIOT (NT 2026.001), que são de quem transporta para terceiros.
 *
 * @extends DocumentoDeTransporte<NfeMdfe>
 */
class MdfeEmissao extends DocumentoDeTransporte
{
    /** Tabela tpRod do leiaute. */
    public const RODADOS = ['01' => 'Truck', '02' => 'Toco', '03' => 'Cavalo mecânico', '04' => 'Van', '05' => 'Utilitário', '06' => 'Outros'];

    /** Tabela tpCar do leiaute. */
    public const CARROCERIAS = ['00' => 'Não aplicável', '01' => 'Aberta', '02' => 'Fechada (baú)', '03' => 'Granelera', '04' => 'Porta contêiner', '05' => 'Sider'];

    protected function tipo(): string
    {
        return 'mdfe';
    }

    protected function nome(): string
    {
        return 'MDF-e';
    }

    protected function modelo(): string
    {
        return NfeMdfe::class;
    }

    protected function horasParaCancelar(): int
    {
        return 24; // Ajuste SINIEF 21/2010, cláusula 13
    }

    protected function leiaute(): array
    {
        return ['versao' => '3.00', 'schemes' => 'PL_MDFe_300b'];
    }

    protected function novoTools(string $config, Certificate $certificado): ToolsMdfe
    {
        return new ToolsMdfe($config, $certificado);
    }

    protected function assinar(ToolsMdfe|ToolsCte $tools, string $xml): string
    {
        return $tools instanceof ToolsMdfe ? $tools->signMDFe($xml) : throw new RuntimeException('Serviço errado para o MDF-e.');
    }

    protected function enviar(ToolsMdfe|ToolsCte $tools, string $assinado): string
    {
        return $tools instanceof ToolsMdfe ? $tools->sefazEnviaLote([$assinado], (string) random_int(1, 999999999), 1) : throw new RuntimeException('Serviço errado para o MDF-e.');
    }

    protected function protocolar(string $xml, string $resposta): string
    {
        return Complements::toAuthorize($xml, $resposta);
    }

    protected function desenhar(string $xml): string
    {
        // A carga própria não tem o grupo infANTT, e a biblioteca do DAMDFE só abre o XML que tem. Vai vazio, só para desenhar.
        return (string) (new Damdfe(str_contains($xml, '<infANTT') ? $xml : (string) preg_replace('#<rodo( [^>]*)?>#', '$0<infANTT/>', $xml, 1)))->render();
    }

    /** Encerra no município de descarga do manifesto, ou no que for dito (a viagem pode terminar antes). */
    public function encerrar(int $businessId, int $id, ?string $uf = null, ?string $municipio = null, ?int $usuario = null): NfeMdfe
    {
        $doc = $this->autorizado($businessId, $id);
        $uf = strtoupper(trim((string) ($uf ?: $doc->uf_descarregamento)));
        $codigo = $this->municipio($uf, trim((string) ($municipio ?: $doc->municipio_descarregamento)));
        $this->evento($doc, NfeTransporteEvento::ENCERRAMENTO, 1, fn ($t) => $t instanceof ToolsMdfe
            ? $t->sefazEncerra($doc->chave_44, $doc->protocolo, (string) UFList::getCodeByUF($uf), $codigo, now()->format('Y-m-d')) : '', $usuario);
        $doc->forceFill(['status' => 'encerrado', 'encerrado_em' => now()])->save();

        return $doc;
    }

    public function incluirCondutor(int $businessId, int $id, string $nome, string $cpf, ?int $usuario = null): NfeTransporteEvento
    {
        $doc = $this->autorizado($businessId, $id);
        $cpf = (string) preg_replace('/\D/', '', $cpf);
        $nome = trim($nome);
        if (mb_strlen($nome) < 2 || strlen($cpf) !== 11) {
            throw new RuntimeException('Informe o nome e o CPF do condutor.');
        }
        $sequencia = 1 + NfeTransporteEvento::query()->where('business_id', $businessId)->where('documento', 'mdfe')->where('documento_id', $doc->id)
            ->where('tipo', NfeTransporteEvento::CONDUTOR)->where('aceito', true)->count();

        return $this->evento($doc, NfeTransporteEvento::CONDUTOR, $sequencia, fn ($t) => $t instanceof ToolsMdfe
            ? $t->sefazIncluiCondutor($doc->chave_44, (string) $sequencia, htmlspecialchars(mb_substr($nome, 0, 60), ENT_XML1), $cpf) : '', $usuario);
    }

    protected function montar(NfeMdfe|NfeCte $doc): string
    {
        if (! $doc instanceof NfeMdfe) {
            throw new RuntimeException('Documento errado para o MDF-e.');
        }
        if (strlen((string) $doc->condutor_cpf) !== 11) {
            throw new RuntimeException('Informe o CPF do condutor: a SEFAZ exige no MDF-e.');
        }
        $notas = $this->notas($doc);
        $emit = $notas[0]['emit'];
        $descargas = [];
        foreach ($notas as $n) {
            if ($n['emit']['cnpj'] !== $emit['cnpj']) {
                throw new RuntimeException('As notas são de estabelecimentos diferentes. Faça um MDF-e para cada um.');
            }
            if ($n['uf'] !== $doc->uf_descarregamento) {
                throw new RuntimeException("A nota {$n['numero']} vai para {$n['uf']}, e o MDF-e descarrega em {$doc->uf_descarregamento}. Faça um MDF-e por estado de destino.");
            }
            $descargas[$n['cod']] = ['municipio' => $n['municipio'], 'chaves' => [...($descargas[$n['cod']]['chaves'] ?? []), $n['chave']]];
        }
        $valor = array_sum(array_column($notas, 'centavos')) / 100;
        $primeira = $descargas[array_key_first($descargas)];
        $doc->forceFill(['valor_carga' => number_format($valor, 2, '.', ''), 'municipio_descarregamento' => $primeira['municipio']])->save();

        $m = new Make();
        $m->setOnlyAscii(true);
        $m->tagide((object) ['cUF' => UFList::getCodeByUF($emit['uf']), 'tpAmb' => $doc->ambiente, 'tpEmit' => 2, 'mod' => 58, 'serie' => (int) $doc->serie, 'nMDF' => $doc->numero,
            'cMDF' => (string) random_int(10000000, 99999999), 'cDV' => 0, 'modal' => 1, 'dhEmi' => now()->format('Y-m-d\TH:i:sP'), 'tpEmis' => 1, 'procEmi' => 0,
            'verProc' => '1.0', 'UFIni' => $doc->uf_carregamento, 'UFFim' => $doc->uf_descarregamento]);
        $m->taginfMunCarrega((object) ['cMunCarrega' => $this->municipio($doc->uf_carregamento, $doc->municipio_carregamento), 'xMunCarrega' => mb_strtoupper($doc->municipio_carregamento)]);
        foreach (array_diff($doc->ufs_percurso ?? [], [$doc->uf_carregamento, $doc->uf_descarregamento]) as $uf) {
            $m->taginfPercurso((object) ['UFPer' => $uf]);
        }
        $m->tagemit((object) ['CNPJ' => $emit['cnpj'], 'IE' => $emit['ie'], 'xNome' => $emit['nome'], 'xFant' => $emit['fantasia'] ?: null]);
        $m->tagenderEmit((object) ['xLgr' => $emit['rua'], 'nro' => $emit['numero'], 'xBairro' => $emit['bairro'], 'cMun' => $emit['cod'], 'xMun' => $emit['municipio'],
            'CEP' => $emit['cep'] ?: null, 'UF' => $emit['uf']]);
        $m->tagveicTracao((object) ['placa' => $doc->placa, 'tara' => $doc->tara_kg, 'tpRod' => $doc->tipo_rodado ?: '06', 'tpCar' => $doc->tipo_carroceria ?: '00', 'UF' => null,
            'condutor' => [(object) ['xNome' => mb_substr($doc->condutor_nome, 0, 60), 'CPF' => $doc->condutor_cpf]]]);
        $i = 0;
        foreach ($descargas as $cod => $d) {
            $m->taginfMunDescarga((object) ['cMunDescarga' => $cod, 'xMunDescarga' => $d['municipio'], 'nItem' => $i]);
            foreach ($d['chaves'] as $chave) {
                $m->taginfNFe((object) ['chNFe' => $chave, 'nItem' => $i]);
            }
            $i++;
        }
        $m->tagtot((object) ['qNFe' => count($notas), 'vCarga' => $valor, 'cUnid' => '01', 'qCarga' => (float) $doc->peso_bruto_kg]);
        if (($resp = $this->responsavelTecnico()) !== null) {
            $m->taginfRespTec($resp);
        }
        try {
            return (string) $m->getXML();
        } catch (\RuntimeException $e) {
            throw new RuntimeException('Falta dado no MDF-e, e nada foi enviado: ' . (self::errosDaMontagem($m->getErrors()) ?: $e->getMessage()), 0, $e);
        }
    }

    /**
     * As notas do manifesto, lidas do XML autorizado. O destino é o local de entrega, quando a nota tem um.
     *
     * @return non-empty-list<array{numero:int,chave:string,centavos:int,uf:string,municipio:string,cod:string,emit:array<string,string>}>
     */
    private function notas(NfeMdfe $doc): array
    {
        $presas = DB::table('nfe_mdfe_notas as mn')->join('nfe_mdfes as m', 'm.id', '=', 'mn.mdfe_id')->where('mn.business_id', $doc->business_id)
            ->where('m.id', '<>', $doc->id)->whereIn('m.status', NfeMdfe::STATUS_ABERTOS)->pluck('mn.nfe_emissao_id')->all();
        $notas = [];
        foreach ($doc->notas()->where('nfe_emissoes.business_id', $doc->business_id)->orderBy('nfe_emissoes.id')->get() as $nota) {
            /** @var NfeEmissao $nota */
            if ($nota->status !== 'autorizada' || in_array($nota->id, $presas, true)) {
                throw new RuntimeException("A nota {$nota->numero} foi cancelada ou já está em outro MDF-e. Monte o MDF-e de novo.");
            }
            $dom = new DOMDocument();
            $xml = (string) ArquivoFiscal::ler($nota->xml_path);
            if ($xml === '' || ! $dom->loadXML($xml, LIBXML_NONET)) {
                throw new RuntimeException("O XML da nota {$nota->numero} não foi encontrado, e o MDF-e sai dele.");
            }
            $v = function (string $grupo, string $tag) use ($dom): string {
                $no = $dom->getElementsByTagName($grupo)->item(0);

                return $no instanceof DOMElement ? trim((string) $no->getElementsByTagName($tag)->item(0)?->textContent) : '';
            };
            $destino = $v('entrega', 'cMun') !== '' ? 'entrega' : 'enderDest';
            $notas[] = [
                'numero' => (int) $nota->numero, 'chave' => (string) $nota->chave_44, 'centavos' => (int) round((float) $v('ICMSTot', 'vNF') * 100),
                'uf' => $v($destino, 'UF'), 'municipio' => $v($destino, 'xMun'), 'cod' => $v($destino, 'cMun'),
                'emit' => ['cnpj' => $v('emit', 'CNPJ'), 'ie' => $v('emit', 'IE'), 'nome' => $v('emit', 'xNome'), 'fantasia' => $v('emit', 'xFant'),
                    'rua' => $v('enderEmit', 'xLgr'), 'numero' => $v('enderEmit', 'nro') ?: 'SN', 'bairro' => $v('enderEmit', 'xBairro'), 'cod' => $v('enderEmit', 'cMun'),
                    'municipio' => $v('enderEmit', 'xMun'), 'cep' => $v('enderEmit', 'CEP'), 'uf' => $v('enderEmit', 'UF')],
            ];
        }

        return $notas !== [] ? $notas : throw new RuntimeException('Este MDF-e não tem nota nenhuma.');
    }
}
