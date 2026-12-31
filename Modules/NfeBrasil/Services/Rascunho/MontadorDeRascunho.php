<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Rascunho;

use App\Contracts\Fiscal\RascunhosDeNota;
use App\Domain\Produto\CodigoDeBarras;
use App\Support\BR\Cnpj;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Modules\NfeBrasil\Models\NfeBusinessConfig;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Models\NfeIcmsUf;
use Modules\NfeBrasil\Models\NfeRascunho;
use Modules\NfeBrasil\Services\NfeService;
use Modules\NfeBrasil\Services\Tributacao\CoerenciaFiscalDoItem;
use Modules\NfeBrasil\Services\Tributacao\GtinCest;
use Modules\NfeBrasil\Support\CnpjDoEmitente;
use RuntimeException;

/**
 * Do pedido da loja ao `dadosNfe` que `NfeService::emitir` recebe. Só monta e confere: não numera, não assina, não envia.
 *
 * FONTES (lidas em 2026-12-25):
 *  - Demonstração: Ajuste SINIEF 2/18, pelo Decreto PE 46.178/2018, arts. 542, 543-A, 543-B e 543-D
 *    https://www.sefaz.pe.gov.br/Legislacao/Tributaria/Documents/Legislacao/Decretos/2018/Dec46178_2018.htm
 *    ICMS suspenso se a mercadoria volta em 60 dias da saída; nota de remessa sem destaque, com "Mercadoria remetida para
 *    demonstração" e "Imposto suspenso nos termos do Ajuste Sinief 02/2018"; quem não é contribuinte não emite, então a loja faz a
 *    nota de entrada citando a chave da remessa; vendida sem voltar, primeiro a entrada simbólica e depois a venda.
 *  - CFOP: tabela do Convênio s/nº de 1970 publicada pela SEFAZ/PE (1.913 = retorno do que a própria loja remeteu para
 *    demonstração; 1.xxx vira 2.xxx, e 5.xxx vira 6.xxx, com outro estado)
 *    https://www.sefaz.pe.gov.br/Legislacao/Tributaria/Documents/Legislacao/Tabelas/CFOP.htm
 *  - Transferência: LC 87/1996, art. 12, §§ 4º e 5º (redação da LC 204/2023): não há fato gerador, e os créditos se mantêm
 *    https://www.planalto.gov.br/ccivil_03/leis/lcp/lcp87.htm
 *    Convênio ICMS 109/2024, pelo informativo da SEFAZ/PE de nov/2024: CST 90; vICMS leva só o crédito a transferir, se houver, até a
 *    alíquota interestadual sobre o custo; texto "Procedimento autorizado conforme Convênio ICMS nº 109/24"
 *    https://www.sefaz.pe.gov.br/Legislacao/Tributaria/Documents/Legislacao/Informativos%20Fiscais/TRANSFER%C3%8ANCIA%20DE%20MERCADORIA%20ENTRE%20ESTABELECIMENTOS%20DO%20MESMO%20TITULAR%20nov24.pdf
 *
 * O QUE O CONTADOR CONFERE (nenhuma fonte acima fecha sozinha): CSOSN 400 no Simples, PIS/COFINS em "outras operações" sem valor, o
 * CST 50 da demonstração no regime normal, e o cClassTrib 410002 (transferência) e 410999 (demonstração). Vai escrito nos avisos.
 *
 * Tier 0 (ADR 0093): `business_id` explícito em toda consulta.
 */
final class MontadorDeRascunho
{
    /** Dias que a suspensão do ICMS dura (Ajuste SINIEF 2/18). */
    public const DIAS_DA_SUSPENSAO = 60;

    /** Final do CFOP por tipo; o primeiro dígito sai do estado e do sentido. */
    private const CFOP = [
        RascunhosDeNota::DEMONSTRACAO => '912',
        RascunhosDeNota::RETORNO => '913',
        RascunhosDeNota::RETORNO_SIMBOLICO => '913',
        RascunhosDeNota::TRANSFERENCIA => '152',
    ];

    private const NATUREZA = [
        RascunhosDeNota::DEMONSTRACAO => 'REMESSA PARA DEMONSTRACAO',
        RascunhosDeNota::RETORNO => 'RETORNO DE MERCADORIA REMETIDA PARA DEMONSTRACAO',
        RascunhosDeNota::RETORNO_SIMBOLICO => 'ENTRADA SIMBOLICA EM RETORNO DE DEMONSTRACAO',
        RascunhosDeNota::TRANSFERENCIA => 'TRANSFERENCIA DE MERCADORIA MESMO TITULAR',
    ];

    /** Mercadoria importada: 4% entre estados, seja qual for o par (Resolução do Senado 13/2012), como no motor. */
    private const ORIGEM_IMPORTADA = [1, 2, 3, 8];

    public function __construct(private readonly NfeService $nfe) {}

    /**
     * @return array{dados: ?array<string, mixed>, itens: list<array<string, mixed>>, valor: float, cfop: ?string, pendencias: list<string>, avisos: list<string>,
     *     pode_levar_credito: bool, icms: float, destinatario: string}
     */
    public function montar(NfeRascunho $r): array
    {
        $biz = (int) $r->business_id;
        $pedido = $r->pedido;
        $pendencias = [];
        $avisos = [];
        $entrada = in_array($r->tipo, [RascunhosDeNota::RETORNO, RascunhosDeNota::RETORNO_SIMBOLICO], true);
        $business = DB::table('business')->where('id', $biz)->first() ?? throw new RuntimeException("Empresa {$biz} não encontrada.");

        try {
            $emitente = $this->nfe->resolverEmitente($business, (int) $r->location_id, '55');
        } catch (RuntimeException $e) {
            $emitente = ['uf' => $this->ufDaLoja($biz, (int) $r->location_id), 'emit' => [], 'serie' => null, 'location_id' => null, 'crt' => null];
            $pendencias[] = $e->getMessage();
        }
        // Loja com CNPJ próprio e sem cadastro de emissora sairia com o CNPJ da matriz, sem ninguém ver.
        if ($emitente['location_id'] === null && ($propria = $this->lojaForaDoCadastro($biz, (int) $r->location_id)) !== null) {
            $pendencias[] = "A loja {$propria} tem CNPJ próprio e ainda não está cadastrada como emissora: a nota sairia com o CNPJ da empresa. Cadastre em Fiscal › Certificado.";
        }
        if ($emitente['location_id'] === null) {
            $semCidade = ! DB::table('cidades')->where('id', $business->cidade_id ?? 0)->exists();
            $falta = array_keys(array_filter(['inscrição estadual' => trim((string) $business->ie) === '', 'rua' => trim((string) $business->rua) === '', 'bairro' => trim((string) $business->bairro) === '',
                'cidade' => $semCidade, 'CEP' => preg_match('/^\d{8}$/', (string) preg_replace('/\D/', '', (string) $business->cep)) !== 1]));
            if ($falta !== []) {
                $pendencias[] = 'Falta no cadastro da empresa: '.implode(', ', $falta).'. Preencha em Fiscal › Certificado.';
            }
        }
        $crt = (int) ($emitente['crt'] ?? $business->regime ?? 1);

        $dest = $r->tipo === RascunhosDeNota::TRANSFERENCIA
            ? $this->lojaDeDestino($biz, $business, (int) ($pedido['destino_location_id'] ?? 0), $pendencias)
            : $this->cliente($biz, (int) ($pedido['contact_id'] ?? 0), $emitente['uf'], $pendencias, $avisos);
        $fora = ($dest['uf'] ?? $emitente['uf']) !== $emitente['uf'];
        $cfop = ($entrada ? ($fora ? '2' : '1') : ($fora ? '6' : '5')).self::CFOP[$r->tipo];

        $config = NfeBusinessConfig::where('business_id', $biz)->first();
        $ncmPadrao = (string) preg_replace('/\D/', '', (string) ($config?->tributacao_default['ncm_default'] ?? $business->ncm_padrao ?? ''));
        $podeLevar = $r->tipo === RascunhosDeNota::TRANSFERENCIA && $crt === 3 && $fora;
        [$dets, $itens, $tot] = $this->itens($biz, $r, $cfop, $crt, $ncmPadrao, $podeLevar && $r->levar_credito ? [$emitente['uf'], (string) $dest['uf']] : null, $entrada, $pendencias, $avisos);

        $chave = null;
        if ($entrada) {
            $chave = $this->notaDaSaida($biz, $pedido, $pendencias);
        }
        $this->avisosDoTipo($r->tipo, $crt, $podeLevar, (bool) $r->levar_credito, $avisos);

        $dados = $dest === null || $dets === [] ? null : [
            'modelo' => '55', 'nat_op' => self::NATUREZA[$r->tipo], 'fin_nfe' => 1, 'tp_nf' => $entrada ? 0 : 1,
            'dest' => $dest, 'dets' => $dets, 'total' => $tot, 'valor_total' => $tot['v_nf'],
            // Nada é cobrado nestas notas: 90 = sem pagamento.
            'pag' => [['tpag' => '90', 'vpag' => 0]],
            'inf_cpl' => $this->texto($r, (bool) $r->levar_credito && $podeLevar, $tot['v_icms']),
            'metadata' => ['origem' => 'rascunho', 'rascunho' => ['id' => (int) $r->id, 'tipo' => $r->tipo, 'origem' => $r->origem, 'origem_id' => (int) $r->origem_id]],
        ] + ($chave === null ? [] : ['ref_nfe' => $chave])
            + ($emitente['location_id'] === null ? [] : ['emit' => $emitente['emit'], 'serie' => $emitente['serie'], 'location_id' => $emitente['location_id']]);

        if ($dados !== null && $pendencias === []) {
            try {
                $this->nfe->previaXml($biz, $dados);
            } catch (\Throwable $e) {
                report($e);
                $pendencias[] = 'A nota não fecha. Confira o cadastro da loja, do cliente e o NCM das peças. '.Str::limit($e->getMessage(), 200);
            }
        }

        return ['dados' => $dados, 'itens' => $itens, 'valor' => $tot['v_nf'], 'cfop' => $cfop, 'pendencias' => array_values(array_unique($pendencias)),
            'avisos' => array_values(array_unique($avisos)), 'pode_levar_credito' => $podeLevar, 'icms' => $tot['v_icms'], 'destinatario' => (string) ($dest['nome'] ?? '')];
    }

    /**
     * @param  array{0: string, 1: string}|null  $credito  UF de origem e de destino, quando a pessoa escolheu levar o crédito
     * @param  list<string>  $pendencias
     * @param  list<string>  $avisos
     * @return array{0: list<array<string, mixed>>, 1: list<array<string, mixed>>, 2: array<string, float>}
     */
    private function itens(int $biz, NfeRascunho $r, string $cfop, int $crt, string $ncmPadrao, ?array $credito, bool $entrada, array &$pendencias, array &$avisos): array
    {
        $pedidos = (array) ($r->pedido['itens'] ?? []);
        $pecas = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
            ->where('p.business_id', $biz)->whereIn('v.id', array_column($pedidos, 'variation_id'))
            ->get(['v.id', 'v.name as grade', 'v.sub_sku', 'v.ean', 'p.name', 'p.type', 'p.sku', 'p.ncm', 'p.cest', 'p.origem_mercadoria', 'u.short_name'])->keyBy('id');
        $dets = $itens = [];
        $prod = $base = $icms = 0;
        $padrao = [];
        foreach ($pedidos as $i) {
            $p = $pecas[(int) $i['variation_id']] ?? null;
            $qtd = (float) $i['quantidade'];
            $unit = round((float) $i['valor_unitario'], 10);
            $cent = (int) round($qtd * $unit * 100);
            if ($p === null || $qtd <= 0) {
                continue;
            }
            $nome = $p->type === 'variable' ? $p->name.' '.$p->grade : (string) $p->name;
            if ($cent <= 0) {
                $pendencias[] = "{$nome} está sem valor: a nota não aceita item zerado.";

                continue;
            }
            $ncm = (string) preg_replace('/\D/', '', (string) $p->ncm);
            if (strlen($ncm) !== 8 || $ncm === '00000000') {
                $ncm = $ncmPadrao;
                strlen($ncm) === 8 ? $padrao[] = $nome : $pendencias[] = "{$nome} está sem NCM, e a empresa não tem NCM padrão. Preencha no cadastro do produto.";
            }
            $origem = (int) $p->origem_mercadoria;
            [$vbc, $pct, $vicms] = [0, 0.0, 0];
            if ($credito !== null) {
                $aliquota = in_array($origem, self::ORIGEM_IMPORTADA, true) ? 0.04 : NfeIcmsUf::aliquotaInterestadual($biz, $credito[0], $credito[1]);
                if ($aliquota === null) {
                    $pendencias[] = "A alíquota interestadual de {$credito[0]} para {$credito[1]} não está cadastrada (Fiscal › Tributação).";
                } else {
                    [$vbc, $pct, $vicms] = [$cent, round($aliquota * 100, 4), (int) round($cent * $aliquota)];
                }
            }
            $cest = GtinCest::cest($p->cest);
            if ($cest !== null && $r->tipo === RascunhosDeNota::TRANSFERENCIA) {
                $avisos[] = "{$nome} tem CEST: se ela é de substituição tributária no estado, o contador pode pedir outro CFOP (5.409/6.409).";
            }
            $dets[] = [
                'cprod' => substr((string) ($p->sub_sku ?: $p->sku ?: $i['product_id']), 0, 60), 'xprod' => mb_substr($nome, 0, 120), 'ncm' => $ncm, 'cest' => $cest,
                'gtin' => CodigoDeBarras::daVariacao($p->ean, $p->sub_sku), 'cfop' => $cfop, 'ucm' => substr((string) ($p->short_name ?: 'UN'), 0, 6), 'qcom' => $qtd, 'vuncom' => $unit,
                'vprod' => $cent / 100, 'utrib' => substr((string) ($p->short_name ?: 'UN'), 0, 6), 'qtrib' => $qtd, 'vuntrib' => $unit, 'dec_vun' => 10, 'ind_tot' => 1,
                'icms' => ['cst_csosn' => CoerenciaFiscalDoItem::usaCst($crt) ? ($r->tipo === RascunhosDeNota::TRANSFERENCIA ? '90' : '50') : '400', 'orig' => $origem,
                    'vbc' => $vbc / 100, 'picms' => $pct, 'vicms' => $vicms / 100],
                // Não há receita: "outras operações" de saída (49) ou de entrada (98), sem valor.
                'pis' => ['cst' => $entrada ? '98' : '49', 'vbc' => 0, 'ppis' => 0, 'vpis' => 0],
                'cofins' => ['cst' => $entrada ? '98' : '49', 'vbc' => 0, 'pcofins' => 0, 'vcofins' => 0],
                // Regime normal: a SEFAZ exige o grupo; o CST 410 vai só com o código, sem base nem valor.
                'ibscbs' => $crt === 3 ? ['cst' => '410', 'c_class_trib' => $r->tipo === RascunhosDeNota::TRANSFERENCIA ? '410002' : '410999'] : [],
            ];
            $itens[] = ['nome' => $nome, 'sku' => (string) $p->sub_sku, 'ncm' => $ncm, 'quantidade' => $qtd, 'unitario' => $unit, 'total' => $cent / 100, 'icms' => $vicms / 100];
            $prod += $cent;
            $base += $vbc;
            $icms += $vicms;
        }
        if ($dets === [] && $pendencias === []) {
            $pendencias[] = 'Nenhuma peça para pôr na nota.';
        }
        if ($padrao !== []) {
            $avisos[] = 'Sem NCM no cadastro, vai o NCM padrão da empresa: '.implode(', ', array_slice(array_unique($padrao), 0, 5)).'.';
        }

        return [$dets, $itens, ['v_prod' => $prod / 100, 'v_bc_icms' => $base / 100, 'v_icms' => $icms / 100, 'v_nf' => $prod / 100]];
    }

    /**
     * @param  list<string>  $pendencias
     * @param  list<string>  $avisos
     * @return array<string, mixed>|null
     */
    private function cliente(int $biz, int $contato, string $uf, array &$pendencias, array &$avisos): ?array
    {
        $c = DB::table('contacts')->where('business_id', $biz)->where('id', $contato)->first();
        $dest = $c === null ? null : $this->nfe->destinatarioDoContato($c, $uf);
        if ($dest === null) {
            $pendencias[] = 'O cliente está sem CPF ou CNPJ no cadastro.';

            return null;
        }
        if (trim((string) ($c->address_line_1 ?? '')) === '' || trim((string) ($c->city ?? '')) === '') {
            $avisos[] = 'O endereço do cliente está incompleto. A SEFAZ pode recusar: complete o cadastro antes de transmitir.';
        }

        return $dest;
    }

    /**
     * A outra loja como destinatária: os dados dela, ou os da empresa quando ela não tem CNPJ próprio.
     *
     * @param  list<string>  $pendencias
     * @return array<string, mixed>|null
     */
    private function lojaDeDestino(int $biz, object $business, int $loja, array &$pendencias): ?array
    {
        $l = DB::table('business_locations')->where('business_id', $biz)->where('id', $loja)->first();
        if ($l === null) {
            $pendencias[] = 'A loja de destino não existe mais.';

            return null;
        }
        if (! Cnpj::valido((string) $l->cnpj)) {
            $cidade = DB::table('cidades')->where('id', $business->cidade_id ?? 0)->first();
            $dados = ['cnpj' => (string) CnpjDoEmitente::resolver($biz), 'nome' => (string) ($business->razao_social ?: $business->name), 'ie' => (string) $business->ie, 'logradouro' => (string) $business->rua,
                'numero' => (string) ($business->numero ?: 'SN'), 'bairro' => (string) $business->bairro, 'municipio' => (string) ($cidade->descricao ?? $l->city),
                'cod_municipio' => (string) ($cidade->officeimpresso_codigo ?? '9999999'), 'uf' => strtoupper(trim((string) $l->state)), 'cep' => (string) $business->cep];
        } else {
            $e = DB::table('nfe_locais_emissores')->where('business_id', $biz)->where('location_id', $loja)->first();
            $dados = ['cnpj' => Cnpj::documentoFiscal((string) $l->cnpj), 'nome' => (string) ($l->razao_social ?: $l->name), 'ie' => (string) $l->inscricao_estadual, 'logradouro' => (string) ($e->logradouro ?? ''),
                'numero' => (string) (($e->numero ?? '') ?: 'SN'), 'bairro' => (string) ($e->bairro ?? ''), 'municipio' => (string) $l->city,
                'cod_municipio' => (string) ($e->cod_municipio ?? '9999999'), 'uf' => strtoupper(trim((string) $l->state)), 'cep' => (string) (($e->cep ?? '') ?: $l->zip_code)];
        }
        $falta = array_keys(array_filter(['IE' => trim($dados['ie']) === '', 'rua' => trim($dados['logradouro']) === '', 'bairro' => trim($dados['bairro']) === '',
            'estado' => ! preg_match('/^[A-Z]{2}$/', $dados['uf'])]));
        if ($falta !== []) {
            $pendencias[] = "Falta no cadastro da loja {$l->name}: ".implode(', ', $falta).'. Preencha em Fiscal › Certificado.';
        }
        $dados['nome'] = mb_substr($dados['nome'], 0, 60);
        $dados['cep'] = (string) preg_replace('/\D/', '', $dados['cep']);

        return $dados + ['ind_ie_dest' => '1'];
    }

    /**
     * A chave da nota da saída, que toda nota de retorno cita.
     *
     * @param  array<string, mixed>  $pedido
     * @param  list<string>  $pendencias
     */
    private function notaDaSaida(int $biz, array $pedido, array &$pendencias): ?string
    {
        $ref = (array) ($pedido['referencia'] ?? []);
        $saida = $ref === [] ? null : NfeRascunho::where('business_id', $biz)->where('origem', $ref['origem'])->where('origem_id', $ref['origem_id'])->first();
        $nota = $saida?->nfe_emissao_id === null ? null : NfeEmissao::where('business_id', $biz)->find($saida->nfe_emissao_id);
        if ($nota === null || $nota->status !== 'autorizada' || strlen((string) $nota->getAttribute('chave_44')) !== 44) {
            $pendencias[] = 'Transmita antes a nota da saída: a de volta cita a chave dela.';

            return null;
        }
        $saiu = Carbon::parse($nota->getAttribute('emitido_em') ?? $nota->getAttribute('created_at'));
        if ($saiu->copy()->startOfDay()->addDays(self::DIAS_DA_SUSPENSAO)->lt(Carbon::parse($pedido['saiu_em'] ?? 'today')->startOfDay())) {
            $pendencias[] = 'As peças voltaram depois de 60 dias da saída: o ICMS deixou de estar suspenso, e a nota de volta tem imposto. Faça esta com o contador.';
        }

        return (string) $nota->getAttribute('chave_44');
    }

    private function texto(NfeRascunho $r, bool $comCredito, float $icms): string
    {
        $texto = match ($r->tipo) {
            RascunhosDeNota::DEMONSTRACAO => 'Mercadoria remetida para demonstracao. Imposto suspenso nos termos do Ajuste Sinief 02/2018.',
            RascunhosDeNota::RETORNO => 'Retorno de mercadoria remetida para demonstracao. Imposto suspenso nos termos do Ajuste Sinief 02/2018.',
            RascunhosDeNota::RETORNO_SIMBOLICO => 'Entrada simbolica em retorno de mercadoria remetida para demonstracao. Imposto suspenso nos termos da clausula quarta do Ajuste Sinief 02/2018.',
            default => 'Transferencia de mercadoria entre estabelecimentos do mesmo titular, sem incidencia do ICMS (LC 87/1996, art. 12, par. 4). '
                .'Procedimento autorizado conforme Convenio ICMS n. 109/24.'.($comCredito ? ' Credito de ICMS transferido: R$ '.number_format($icms, 2, ',', '.').'.' : ''),
        };

        return $texto.' Ref.: '.Str::ascii($r->titulo).'.';
    }

    /** @param  list<string>  $avisos */
    private function avisosDoTipo(string $tipo, int $crt, bool $podeLevar, bool $levou, array &$avisos): void
    {
        $avisos[] = $crt === 3
            ? 'Regime normal: confira com o contador o CST do ICMS, o PIS/COFINS e a classificação do IBS e da CBS antes da primeira nota deste tipo.'
            : ($crt === 2 ? 'Simples acima do sublimite: confira com o contador o CST do ICMS antes da primeira nota deste tipo.'
                : 'Simples Nacional: confira com o contador o CSOSN 400 antes da primeira nota deste tipo.');
        if ($tipo === RascunhosDeNota::RETORNO_SIMBOLICO) {
            $avisos[] = 'Depois desta, emita a nota da venda e cite nela a nota da saída.';
        }
        if ($podeLevar && ! $levou) {
            $avisos[] = 'O crédito do ICMS fica na loja que envia. Para mandar junto, marque "Levar o crédito do ICMS".';
        }
        if ($tipo === RascunhosDeNota::TRANSFERENCIA && $crt === 3 && ! $podeLevar) {
            $avisos[] = 'Dentro do estado, o crédito do ICMS fica na loja que envia. Se o seu estado permite levar, faça com o contador.';
        }
    }

    private function ufDaLoja(int $biz, int $loja): string
    {
        $uf = strtoupper(trim((string) DB::table('business_locations')->where('business_id', $biz)->where('id', $loja)->value('state')));

        return preg_match('/^[A-Z]{2}$/', $uf) === 1 ? $uf : 'SP';
    }

    /** Nome da loja que tem CNPJ próprio, diferente do da empresa, e não está em `nfe_locais_emissores`. */
    private function lojaForaDoCadastro(int $biz, int $loja): ?string
    {
        $l = DB::table('business_locations')->where('business_id', $biz)->where('id', $loja)->first(['name', 'cnpj']);
        if ($l === null || ! Cnpj::valido((string) $l->cnpj) || Cnpj::documentoFiscal((string) $l->cnpj) === (string) CnpjDoEmitente::resolver($biz)) {
            return null;
        }

        return DB::table('nfe_locais_emissores')->where('business_id', $biz)->where('location_id', $loja)->exists() ? null : (string) $l->name;
    }
}
