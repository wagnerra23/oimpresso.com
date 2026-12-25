<?php

declare(strict_types=1);

namespace Modules\Fiscal\Services;

use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Models\NfeBusinessConfig;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Models\NfeInutilizacao;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NfeBrasil\Services\MotorTributarioService;
use Modules\NfeBrasil\Services\NfeCartaCorrecaoService;
use Modules\NfeBrasil\Services\NfeInutilizacaoService;
use Modules\NfeBrasil\Services\NfeService;
use Modules\NfeBrasil\Services\Tributacao\IbsCbsDoItem;
use Modules\NfeBrasil\Support\ArquivoFiscal;
use Modules\NfeBrasil\Support\NotaDeTeste;
use Modules\NFSe\Exceptions\NfseException;
use Modules\NFSe\Services\NfseDeTeste;
use RuntimeException;
use Throwable;

/**
 * Roteiro de notas na homologação da SEFAZ, sem valor fiscal, com as regras e o certificado da empresa
 * (`NotaDeTeste` garante o ambiente e a série). Um passo por chamada, porque cada um espera a resposta da
 * SEFAZ. A NFS-e vai à produção restrita do padrão nacional (`NfseDeTeste`). O produto é o primeiro ativo com NCM: só o cadastro é lido, o estoque não muda.
 */
final class RoteiroDeTeste
{
    /** passo => o que prova; na ordem em que um depende do outro */
    public const PASSOS = [
        'servico'        => 'A SEFAZ responde com o certificado da empresa',
        'nfe_estado'     => 'NF-e de venda dentro do estado',
        'nfe_fora'       => 'NF-e de venda a consumidor de outro estado',
        'nfe_prazo'      => 'NF-e a prazo, com fatura e duas parcelas',
        'nfe_carta'      => 'Carta de correção da primeira NF-e',
        'nfe_devolucao'  => 'NF-e de devolução que cita a primeira',
        'nfe_cancelar'   => 'Cancelamento da NF-e a prazo',
        'nfe_inutilizar' => 'Inutilização de um número da NF-e',
        'nfce'           => 'NFC-e sem CPF',
        'nfce_cpf'       => 'NFC-e com CPF',
        'nfce_cancelar'  => 'Cancelamento da NFC-e com CPF',
        'nfce_offline'   => 'NFC-e emitida sem internet e transmitida depois',
        'nfe_reforma'    => 'NF-e com CBS e IBS em destaque, fora do total',
        'nfce_reforma'   => 'NFC-e com CBS e IBS em destaque, fora do total',
        'nfse'           => 'NFS-e do serviço padrão, na produção restrita',
        'nfse_cancelar'  => 'Cancelamento da NFS-e',
    ];

    /** Documentos de ninguém, com o dígito certo. O nome quem põe é a regra da homologação. */
    private const CNPJ = '99999999000191'; // pii-allowlist (documento fictício)
    private const CPF = '11144477735'; // pii-allowlist (documento fictício)

    public function __construct(
        private readonly NfeService $nfe,
        private readonly NfeCartaCorrecaoService $carta,
        private readonly NfeInutilizacaoService $inutilizacao,
        private readonly MotorTributarioService $motor,
        private readonly NfseDeTeste $nfse,
    ) {}

    /** @return array{ok:bool,resposta:string,nota:?string,em:string} */
    public function rodar(int $businessId, string $passo): array
    {
        if (! isset(self::PASSOS[$passo])) {
            throw new RuntimeException('Passo desconhecido.');
        }
        if (! FuncoesDoFiscal::ligada($businessId, 'notas_de_teste')) {
            throw new RuntimeException('As notas de teste estão desligadas nesta empresa.');
        }
        try {
            [$ok, $resposta, $nota] = $this->executar($businessId, $passo);
        } catch (Throwable $e) {
            // Na NFS-e a mensagem é geral e o motivo de verdade vem no detalhe.
            $motivo = $e instanceof NfseException && $e->detalhe ? $e->detalhe : $e->getMessage();
            [$ok, $resposta, $nota] = [false, mb_substr($motivo, 0, 500), null];
        }
        $r = ['ok' => $ok, 'resposta' => $resposta, 'nota' => $nota, 'em' => now()->format('Y-m-d H:i')];
        ArquivoFiscal::gravar(self::arquivo($businessId), (string) json_encode([$passo => $r] + self::resultados($businessId), JSON_UNESCAPED_UNICODE));

        return $r;
    }

    /** @return array<string,array{ok:bool,resposta:string,nota:?string,em:string}> a última resposta de cada passo */
    public static function resultados(int $businessId): array
    {
        return (array) json_decode((string) ArquivoFiscal::ler(self::arquivo($businessId)), true);
    }

    /** @return array{0:bool,1:string,2:?string} */
    private function executar(int $biz, string $passo): array
    {
        return match ($passo) {
            'servico'        => $this->servico($biz),
            'nfe_estado'     => $this->emitir($biz, $passo, '55'),
            'nfe_fora'       => $this->emitir($biz, $passo, '55', fora: true),
            'nfe_prazo'      => $this->emitir($biz, $passo, '55', ajuste: self::aPrazo(...)),
            'nfe_devolucao'  => $this->emitir($biz, $passo, '55', ajuste: fn (array $d) => self::devolucao($d, $this->nota($biz, 'nfe_estado'))),
            'nfce'           => $this->emitir($biz, $passo, '65'),
            'nfce_cpf'       => $this->emitir($biz, $passo, '65', ajuste: fn (array $d) => ['dest' => ['cpf' => self::CPF, 'nome' => 'CONSUMIDOR', 'ind_ie_dest' => '9']] + $d),
            'nfce_offline'   => $this->offline($biz),
            'nfe_reforma'    => $this->emitir($biz, $passo, '55', ajuste: self::comReforma(...)),
            'nfce_reforma'   => $this->emitir($biz, $passo, '65', ajuste: self::comReforma(...)),
            'nfe_carta'      => $this->evento($this->carta->aplicar($biz, (int) $this->nota($biz, 'nfe_estado')->id, 'Correção de teste: volume da mercadoria com 2 kg.', 1), 'Carta registrada'),
            'nfe_cancelar'   => $this->cancelar($biz, 'nfe_prazo'),
            'nfce_cancelar'  => $this->cancelar($biz, 'nfce_cpf'),
            'nfe_inutilizar' => $this->inutilizar($biz),
            'nfse'           => $this->nfse($biz),
            'nfse_cancelar'  => $this->cancelarNfse($biz),
            default          => throw new RuntimeException('Passo desconhecido.'),
        };
    }

    /** @return array{0:bool,1:string,2:?string} */
    private function servico(int $biz): array
    {
        $r = $this->nfe->consultarStatusSefaz($biz, NotaDeTeste::HOMOLOGACAO);

        return [$r['ok'], "{$r['cstat']} {$r['xMotivo']}", null];
    }

    /** @return array{0:bool,1:string,2:?string} */
    private function emitir(int $biz, string $passo, string $modelo, bool $fora = false, ?callable $ajuste = null): array
    {
        $dados = $this->dados($biz, $modelo, $fora);

        return self::daNota($this->nfe->emitir($biz, ['teste' => true, 'metadata' => ['teste_passo' => $passo]] + ($ajuste === null ? $dados : $ajuste($dados))));
    }

    /** @return array{0:bool,1:string,2:?string} */
    private function offline(int $biz): array
    {
        $dados = ['teste' => true, 'tp_emis' => NfeEmissao::TP_EMIS_OFFLINE_NFCE, 'metadata' => ['teste_passo' => 'nfce_offline']];
        $nota = $this->nfe->emitir($biz, $dados + $this->dados($biz, '65', false));

        return self::daNota($this->nfe->transmitirContingencia($biz, (int) $nota->id));
    }

    /** @return array{0:bool,1:string,2:?string} */
    private function cancelar(int $biz, string $passo): array
    {
        return $this->evento($this->nfe->cancelar($biz, (int) $this->nota($biz, $passo)->id, 'Cancelamento do roteiro de notas de teste'), 'Cancelada');
    }

    /** @return array{0:bool,1:string,2:?string} */
    private function inutilizar(int $biz): array
    {
        $this->nota($biz, 'nfe_estado'); // sem nota de teste antes, a série não é reconhecida como de teste
        // Do fim da numeração para trás: o número inutilizado nunca volta a ser o próximo.
        $ultimo = NfeInutilizacao::withoutGlobalScope('sem_teste')->where('business_id', $biz)->where('modelo', '55')->where('serie', NotaDeTeste::SERIE)->min('numero_de');
        $numero = $ultimo === null ? 999999999 : (int) $ultimo - 1;
        $i = $this->inutilizacao->inutilizar($biz, '55', NotaDeTeste::SERIE, $numero, $numero, 'Inutilizacao do roteiro de notas de teste');

        return [$i->status === 'autorizado', trim("{$i->cstat} " . ($i->payload_json['x_motivo'] ?? '')), 'NF-e ' . $numero];
    }

    /** @return array{0:bool,1:string,2:?string} o terceiro é a chave, que o cancelamento usa */
    private function nfse(int $biz): array
    {
        $r = $this->nfse->emitir($biz);

        return [$r->sucesso, $r->sucesso ? "Autorizada, número {$r->numero}" : (string) $r->erroMensagem, $r->protocolo];
    }

    /** @return array{0:bool,1:string,2:?string} */
    private function cancelarNfse(int $biz): array
    {
        $feita = self::resultados($biz)['nfse'] ?? null;
        if (! ($feita['ok'] ?? false) || empty($feita['nota'])) {
            throw new RuntimeException('Rode antes: ' . self::PASSOS['nfse'] . '.');
        }
        $ok = $this->nfse->cancelar($biz, (string) $feita['nota']);

        return [$ok, $ok ? 'Cancelada' : 'A Sefin não confirmou o cancelamento', null];
    }

    private function nota(int $biz, string $passo): NfeEmissao
    {
        return NfeEmissao::withoutGlobalScope('sem_teste')->where('business_id', $biz)->where('metadata->teste', true)->where('metadata->teste_passo', $passo)
            ->where('status', 'autorizada')->orderByDesc('id')->first()
            ?? throw new RuntimeException('Rode antes: ' . self::PASSOS[$passo] . '.');
    }

    /** @return array<string,mixed> */
    private function dados(int $biz, string $modelo, bool $fora): array
    {
        $business = DB::table('business')->where('id', $biz)->first() ?? throw new RuntimeException('Empresa não encontrada.');
        $config = NfeBusinessConfig::where('business_id', $biz)->first();
        $emitente = $this->nfe->resolverEmitente($business, null, $modelo);
        $p = DB::table('products')->where('business_id', $biz)->where('is_inactive', 0)->whereNull('deleted_at')
            ->whereRaw("ncm REGEXP '^[0-9]{8}$'")->where('ncm', '!=', '00000000')->orderBy('id')->first(['id', 'name', 'sku', 'ncm', 'origem_mercadoria'])
            ?? throw new RuntimeException('Cadastre ao menos um produto com NCM.');
        $uf = $fora ? ($emitente['uf'] === 'PR' ? 'SC' : 'PR') : $emitente['uf'];
        $sede = $fora ? null : (DB::table('cidades')->where('id', $business->cidade_id ?? 0)->first(['descricao', 'officeimpresso_codigo'])
            ?? throw new RuntimeException('Informe a cidade da empresa no cadastro.'));
        $cidade = match (true) {
            $sede !== null => [$sede->descricao, (string) $sede->officeimpresso_codigo, preg_replace('/\D/', '', (string) $business->cep)],
            $uf === 'PR'   => ['Curitiba', '4106902', '80010000'],
            default        => ['Tubarao', '4218707', '88701000'],
        };

        $itens = $this->nfe->montarItensNfe(
            linhas: [['sell_line_id' => null, 'product_id' => (int) $p->id, 'cprod' => (string) ($p->sku ?: $p->id), 'xprod' => mb_substr((string) $p->name, 0, 120),
                'ncm' => (string) $p->ncm, 'origem' => (int) ($p->origem_mercadoria ?? 0), 'unidade' => 'UN', 'quantidade' => 2.0, 'valor_unitario' => 10.0, 'cest' => null, 'gtin' => null]],
            valorNota: 20.0, frete: 0.0,
            ncmDefault: (string) ($config?->tributacao_default['ncm_default'] ?? $business->ncm_padrao ?? $p->ncm),
            motor: $this->motor, businessId: $biz, ufOrigem: $emitente['uf'], ufDestino: $uf,
            internaDestino: $fora ? $this->nfe->internaDoDestino($biz, $emitente['uf'], $uf) : null,
            destinatarioContribuinte: false, crtEmitente: $emitente['crt'],
            crtDaNota: $this->nfe->crtDaNota($business, $emitente['emit']),
        );

        return [
            'modelo' => $modelo,
            'nat_op' => 'VENDA DE MERCADORIA',
            'dest' => $modelo === '65' ? ['nome' => 'CONSUMIDOR FINAL', 'uf' => $uf] : [
                'cnpj' => self::CNPJ, 'nome' => 'TESTE', 'ind_ie_dest' => '9', 'logradouro' => 'RUA DE TESTE', 'numero' => '1', 'bairro' => 'CENTRO',
                'municipio' => $cidade[0], 'cod_municipio' => $cidade[1], 'uf' => $uf, 'cep' => $cidade[2],
            ],
            'dets' => $itens['dets'],
            'total' => $itens['total'],
            'valor_total' => $itens['total']['v_nf'],
            'pag' => [['tpag' => '01', 'vpag' => $itens['total']['v_nf']]],
            'inf_cpl' => 'Nota de teste, sem valor fiscal.',
        ];
    }

    /** @param array<string,mixed> $d @return array<string,mixed> */
    private static function aPrazo(array $d): array
    {
        $total = (float) $d['valor_total'];
        $metade = round($total / 2, 2);

        return [
            'pag' => [['indpag' => 1, 'tpag' => '99', 'xpag' => 'A prazo', 'vpag' => $total]],
            'cobranca' => ['numero' => '1', 'total' => $total, 'parcelas' => [
                ['numero' => '001', 'vencimento' => now()->addDays(30)->toDateString(), 'valor' => $metade],
                ['numero' => '002', 'vencimento' => now()->addDays(60)->toDateString(), 'valor' => round($total - $metade, 2)],
            ]],
        ] + $d;
    }

    /**
     * A nota do regime normal de 2027, com o CRT da própria empresa: a CBS e o IBS do ano em destaque, sem
     * entrar no total. Responde se a SEFAZ aceita a nota sem `vNFTot` (UC-NFTR-100); vale a partir de 01/01/2027.
     *
     * @param array<string,mixed> $d @return array<string,mixed>
     */
    private static function comReforma(array $d): array
    {
        $ano = IbsCbsDoItem::doAno((int) now()->year, fn (string $m): Throwable => new RuntimeException($m));
        $dets = array_map(function (array $det) use ($ano): array {
            $c = IbsCbsDoItem::campos('000', (float) $det['vprod'], $ano);

            return ['ibscbs' => ['cst' => '000', 'cst_cbs' => '000', 'c_class_trib' => '000001', 'vbc' => $c['ibs_cbs']['base'], 'aliquota_ibs' => $c['aliquota_ibs'],
                'aliquota_cbs' => $c['aliquota_cbs'], 'valor_ibs' => $c['valor_ibs'], 'valor_cbs' => $c['valor_cbs'], 'partes' => $c['ibs_cbs']]] + $det;
        }, $d['dets']);

        return ['teste_reforma' => true, 'dets' => $dets] + $d;
    }

    /** Quem vendeu recebe de volta do consumidor: entrada, 1202, sem cobrança. @param array<string,mixed> $d @return array<string,mixed> */
    private static function devolucao(array $d, NfeEmissao $origem): array
    {
        return [
            'nat_op' => 'DEVOLUCAO DE VENDA', 'fin_nfe' => 4, 'tp_nf' => 0, 'ref_nfe' => (string) $origem->chave_44,
            'dets' => NfeService::comCfop($d['dets'], '1202'), 'pag' => [['tpag' => '90', 'vpag' => 0]],
        ] + $d;
    }

    /** @return array{0:bool,1:string,2:?string} */
    private static function daNota(NfeEmissao $n): array
    {
        return [$n->status === 'autorizada', trim("{$n->cstat} {$n->motivo}"), ((string) $n->modelo === '65' ? 'NFC-e ' : 'NF-e ') . $n->numero];
    }

    /** @return array{0:bool,1:string,2:?string} */
    private function evento(object $e, string $feito): array
    {
        $ok = $e->status === 'autorizado';

        return [$ok, trim("{$e->cstat} " . ($ok ? $feito : (string) (((array) $e->payload_json)['x_motivo'] ?? 'Recusado'))), null];
    }

    private static function arquivo(int $biz): string
    {
        return "nfe-brasil/{$biz}/teste/roteiro.json";
    }
}
