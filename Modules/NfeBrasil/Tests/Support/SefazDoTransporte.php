<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Tests\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Mockery;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\CertificadoService;
use Modules\NfeBrasil\Services\NfeService;
use Modules\NfeBrasil\Services\Transporte\CteDoFrete;
use Modules\NfeBrasil\Services\Transporte\CteEmissao;
use Modules\NfeBrasil\Services\Transporte\MdfeEmissao;
use NFePHP\Common\Certificate;
use Tests\Support\EstoqueFixture;

/**
 * SEFAZ simulada do MDF-e e do CT-e. A montagem, a assinatura e a conferência no XSD oficial são as de verdade, com
 * certificado gerado aqui; só a ida à rede é trocada pela resposta que o teste pediu.
 */
final class SefazDoTransporte
{
    /** @var list<array{string, string}> [endereço do serviço, corpo] */
    public array $enviados = [];

    /** @var list<string|\Throwable> respostas na ordem; 'ok' autoriza o que chegou */
    public array $respostas = [];

    /** @var list<array<string, mixed>> configuração de cada conexão */
    public array $configs = [];

    public function __construct()
    {
        Storage::fake('nfe_fiscal');
        $k = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
        openssl_pkcs12_export(openssl_csr_sign(openssl_csr_new(['commonName' => 'TESTE LTDA:11222333000181'], $k), null, $k, 365), $pfx, $k, 'x');
        $cert = Mockery::mock(CertificadoService::class);
        $cert->shouldReceive('carregarParaSefaz')->andReturn(['pfx_binary' => (string) $pfx, 'senha' => 'x']);
        app()->instance(MdfeEmissao::class, new MdfeEmissao($cert, $this->tools(\NFePHP\MDFe\Tools::class)));
        app()->instance(CteEmissao::class, new CteEmissao($cert, app(NfeService::class), $this->tools(\NFePHP\CTe\Tools::class)));
        app()->instance(CteDoFrete::class, new CteDoFrete($cert, $this->tools(\NFePHP\CTe\Tools::class)));
    }

    public function responder(string $servico, string $corpo): string
    {
        $this->enviados[] = [$servico, $corpo];
        $r = array_shift($this->respostas) ?? 'ok';
        if ($r instanceof \Throwable) {
            throw $r;
        }

        return $r === 'ok' ? self::autoriza($corpo) : $r;
    }

    /** O último XML que chegou à SEFAZ, aberto. */
    public function xml(): string
    {
        return self::abrir($this->enviados[count($this->enviados) - 1][1]);
    }

    public static function abrir(string $corpo): string
    {
        return preg_match('#DadosMsg[^>]*>([A-Za-z0-9+/=]{60,})<#', $corpo, $m) === 1 ? (string) gzdecode((string) base64_decode($m[1])) : $corpo;
    }

    /** Autoriza o documento ou aceita o evento que está no corpo. */
    public static function autoriza(string $corpo): string
    {
        $xml = self::abrir($corpo);
        if (preg_match('#<evento(MDFe|CTe) #', $xml, $t) === 1) {
            preg_match('#<ch' . $t[1] . '>(\d{44})#', $xml, $c);

            preg_match('#<tpEvento>(\d+)#', $xml, $e);

            return self::evento($t[1], $c[1], '135', 'Evento registrado e vinculado', $e[1]);
        }
        preg_match('#Id="(MDFe|CTe)(\d{44})"#', $xml, $m);
        preg_match('#<DigestValue>([^<]+)#', $xml, $d);

        return self::protocolo($m[1], $m[2], '100', "Autorizado o uso do {$m[1]}", $d[1]);
    }

    public static function protocolo(string $tipo, string $chave, string $cstat, string $motivo, string $digest = ''): string
    {
        $ns = 'http://www.portalfiscal.inf.br/' . strtolower($tipo);

        return "<ret{$tipo} xmlns=\"{$ns}\" versao=\"4.00\"><cStat>{$cstat}</cStat><xMotivo>{$motivo}</xMotivo><prot{$tipo} versao=\"4.00\"><infProt><tpAmb>2</tpAmb><ch{$tipo}>{$chave}</ch{$tipo}>"
            . '<dhRecbto>' . now()->toIso8601String() . '</dhRecbto>' . ($cstat === '100' ? "<nProt>942260000000001</nProt><digVal>{$digest}</digVal>" : '') . "<cStat>{$cstat}</cStat><xMotivo>{$motivo}</xMotivo></infProt></prot{$tipo}></ret{$tipo}>";
    }

    public static function semProtocolo(string $tipo, string $cstat, string $motivo): string
    {
        return "<retConsSit{$tipo} xmlns=\"http://www.portalfiscal.inf.br/" . strtolower($tipo) . "\"><cStat>{$cstat}</cStat><xMotivo>{$motivo}</xMotivo></retConsSit{$tipo}>";
    }

    public static function evento(string $tipo, string $chave, string $cstat, string $motivo, string $evento = '110112'): string
    {
        return "<retEvento{$tipo} xmlns=\"http://www.portalfiscal.inf.br/" . strtolower($tipo) . "\" versao=\"4.00\"><infEvento><tpAmb>2</tpAmb><cStat>{$cstat}</cStat><xMotivo>{$motivo}</xMotivo><ch{$tipo}>{$chave}</ch{$tipo}><tpEvento>{$evento}</tpEvento><nProt>942260000000002</nProt></infEvento></retEvento{$tipo}>";
    }

    /** Município do IBGE na tabela, se faltar. */
    public static function cidade(int $biz, string $nome, string $uf, int $ibge): int
    {
        $id = DB::table('cidades')->where('uf', $uf)->where('descricao', $nome)->where('officeimpresso_codigo', $ibge)->whereNull('deleted_at')->value('id');

        return (int) ($id ?? DB::table('cidades')->insertGetId(['descricao' => $nome, 'uf' => $uf, 'officeimpresso_codigo' => $ibge, 'business_id' => $biz]));
    }

    /** NF-e autorizada, com o XML guardado, para um município. */
    public static function nota(int $biz, string $municipio, string $uf, int $ibge, string $valor, string $entrega = ''): NfeEmissao
    {
        $contato = (int) DB::table('contacts')->insertGetId(['business_id' => $biz, 'type' => 'customer', 'name' => 'Cliente ' . uniqid(), 'city' => $municipio, 'state' => $uf,
            'created_by' => EstoqueFixture::userId($biz), 'created_at' => now(), 'updated_at' => now()]);
        $tx = (int) DB::table('transactions')->insertGetId(['business_id' => $biz, 'location_id' => EstoqueFixture::locationId($biz), 'type' => 'sell', 'status' => 'final', 'payment_status' => 'due',
            'transaction_date' => now(), 'invoice_no' => 'MD-' . uniqid(), 'contact_id' => $contato, 'total_before_tax' => 10, 'final_total' => 10, 'created_by' => EstoqueFixture::userId($biz),
            'essentials_duration' => 0, 'created_at' => now(), 'updated_at' => now()]);
        $numero = random_int(900000, 999999);
        $chave = \NFePHP\Common\Keys::build('42', now()->format('y'), now()->format('m'), '11222333000181', '55', '1', (string) $numero, '1', '12345678');
        $caminho = "nfe-brasil/{$biz}/notas/1-{$numero}.xml";
        Storage::disk('nfe_fiscal')->put($caminho, "<nfeProc xmlns=\"http://www.portalfiscal.inf.br/nfe\"><NFe><infNFe Id=\"NFe{$chave}\"><emit><CNPJ>11222333000181</CNPJ><xNome>GRAFICA TESTE LTDA</xNome><xFant>GRAFICA</xFant>"
            . '<enderEmit><xLgr>RUA A</xLgr><nro>10</nro><xBairro>CENTRO</xBairro><cMun>4218707</cMun><xMun>TUBARAO</xMun><UF>SC</UF><CEP>88701000</CEP></enderEmit><IE>251234560</IE></emit>'
            . "<dest><enderDest><cMun>{$ibge}</cMun><xMun>" . mb_strtoupper($municipio) . "</xMun><UF>{$uf}</UF></enderDest></dest>{$entrega}<total><ICMSTot><vNF>{$valor}</vNF></ICMSTot></total></infNFe></NFe></nfeProc>");

        return NfeEmissao::withoutGlobalScopes()->create(['business_id' => $biz, 'transaction_id' => $tx, 'modelo' => '55', 'serie' => '1', 'numero' => $numero, 'status' => 'autorizada', // teste: vale nos dois tenants
            'chave_44' => $chave, 'xml_path' => $caminho, 'valor_total' => $valor, 'tp_emis' => 1, 'emitido_em' => now()]);
    }

    private function tools(string $classe): \Closure
    {
        return function (string $config, array $cert) use ($classe) {
            $this->configs[] = (array) json_decode($config, true);
            $c = Certificate::readPfx($cert['pfx_binary'], $cert['senha']);
            $t = $classe === \NFePHP\MDFe\Tools::class
                ? new class($config, $c) extends \NFePHP\MDFe\Tools
                {
                    public SefazDoTransporte $sefaz;

                    protected function sendRequest($request, array $parameters = [])
                    {
                        return $this->sefaz->responder($this->urlService, $request);
                    }
                }
                : new class($config, $c) extends \NFePHP\CTe\Tools
                {
                    public SefazDoTransporte $sefaz;

                    protected function sendRequest($request, array $parameters = [])
                    {
                        return $this->sefaz->responder($this->urlService, $request);
                    }
                };
            $t->sefaz = $this;
            if ($t instanceof \NFePHP\CTe\Tools) {
                $t->model('57');
            }

            return $t;
        };
    }
}
