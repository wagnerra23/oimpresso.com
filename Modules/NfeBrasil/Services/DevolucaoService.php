<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services;

use App\Support\BR\EnderecoDoContato;
use Carbon\Carbon;
use DOMDocument;
use DOMElement;
use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\Devolucao\EmissaoSemRepetir;
use Modules\NfeBrasil\Services\Devolucao\IcmsDaOrigemEmCst;
use Modules\NfeBrasil\Services\Devolucao\LeituraDaNotaDeOrigem;
use Modules\NfeBrasil\Services\Tributacao\IbsCbsDoItem;
use Modules\NfeBrasil\Services\Venda\KitNaNota;
use Modules\NfeBrasil\Support\ArquivoFiscal;
use RuntimeException;

/**
 * Playbook Fiscal thread 20 · devolução de venda (R-NFE-026 · R-NFE-027 · US-NFE-064) e onda 2 do
 * roteiro Devolução V3.2 (ADR 0465 decisão 8: uma NF-e de devolução por ocorrência).
 *
 * A regra da devolução é uma só: **a base e as alíquotas vêm da nota de origem, nunca da regra
 * vigente**. Por isso este serviço não recebe o `MotorTributarioService` — ele lê o XML que a
 * SEFAZ autorizou (`nfe_emissoes.xml_path`) e devolve a fração da linha. Se a regra do ICMS mudou
 * de 18% para 12% depois da venda, a devolução continua em 18%: é o crédito que o cliente tomou
 * (ou o débito que a empresa pagou) que está sendo estornado.
 *
 * Valor (REGRA MESTRE, memory/proibicoes.md) — cada campo monetário do item é rateado pela
 * quantidade ACUMULADA, em centavos:
 *
 *     parte = round(c × (já + agora) / q) − round(c × já / q)        c = centavos da origem
 *
 * Assim a soma de todas as devoluções de uma linha bate exatamente com a origem: 4/10 + 6/10 = 10/10,
 * sem centavo sobrando nem faltando. Alíquota, CST, modalidade e o resto que não é valor são
 * copiados como texto da origem.
 *
 * O que a onda 2 acrescentou à nota (roteiro, "Onda 2 · Vendas com NF-e: fiscal completo"):
 *  - grupo ICMS inteiro da origem: ST nos três modos (CST 10/30/70/90 e CSOSN 201/202/900), ST
 *    retido (CST 60, CSOSN 500), FCP e FCP-ST, redução de base;
 *  - IPI devolvido no grupo `impostoDevol` (pDevol + vIPIDevol), e não no grupo O;
 *  - DIFAL (ICMSUFDest) e seguro, pela mesma fração;
 *  - PIS/COFINS com CST de ENTRADA (50 com crédito ou 98), e não o CST da saída;
 *  - CFOP espelho completo (101..110, 116/117, 401..405, 551);
 *  - referência por item (det/DFeReferenciado), exigida pela SEFAZ desde 16/11/2026;
 *  - emitente = o mesmo estabelecimento que vendeu (filial com CNPJ próprio emite pela filial);
 *  - NF-e por ocorrência (`metadata.devolucao.ocorrencia_id`), com prévia antes de emitir;
 *  - devolução de NFC-e (modelo 65), atrás de `fiscal.devolucao_nfce`.
 */
class DevolucaoService
{
    use EmissaoSemRepetir;
    use LeituraDaNotaDeOrigem;

    /** Status de devolução que já consomem saldo (número declarado ou a caminho). */
    public const STATUS_QUE_CONSOMEM_SALDO = ['autorizada', 'pendente', 'enviando', 'contingencia'];

    /** O mesmo pedido de devolução (origem e itens) neste prazo é o clique repetido, não outra devolução. */
    private const REPETICAO_SEGUNDOS = 120;

    public const REFERENCIA_ITEM = 'item';

    public const REFERENCIA_CABECALHO = 'cabecalho';

    /** Prazo do cancelamento, em horas, por modelo: dentro dele, cancelar a nota é o caminho. */
    private const HORAS_PARA_CANCELAR = ['55' => 24, '65' => 0.5];

    /** Prazo de desistência do consumidor (RICMS/SC Anexo 6, art. 75): só aviso. */
    private const DIAS_DESISTENCIA = 30;

    /**
     * CFOP de venda → CFOP da devolução (os três últimos dígitos; o primeiro vira 1, 2 ou 3).
     * Só o que é certo entra; CFOP fora da tabela recusa em vez de inventar (o contador decide o
     * caso raro).
     */
    private const CFOP_ESPELHO = [
        '101' => '201', // venda de produção do estabelecimento
        '102' => '202', // venda de mercadoria adquirida de terceiros
        '103' => '201', // venda de produção, efetuada fora do estabelecimento
        '104' => '202', // venda de mercadoria adquirida, efetuada fora do estabelecimento
        '105' => '201', // venda de produção que não deva por ele transitar
        '106' => '202', // venda de mercadoria adquirida que não deva por ele transitar
        '107' => '201', // venda de produção a não contribuinte (interestadual)
        '108' => '202', // venda de mercadoria adquirida a não contribuinte (interestadual)
        '109' => '203', // venda de produção para a Zona Franca de Manaus ou ALC
        '110' => '204', // venda de mercadoria adquirida para a Zona Franca de Manaus ou ALC
        '116' => '201', // venda de produção originada de encomenda para entrega futura
        '117' => '202', // venda de mercadoria adquirida originada de encomenda para entrega futura
        '401' => '410', // venda de produção com ST (substituto)
        '402' => '410', // venda de produção com ST (substituído)
        '403' => '411', // venda de mercadoria adquirida com ST (substituto)
        '404' => '411', // venda de mercadoria com ST já retido (interestadual)
        '405' => '411', // venda de mercadoria adquirida com ST (substituído)
        '551' => '553', // venda de bem do ativo imobilizado
    ];

    public function __construct(private readonly NfeService $nfeService) {}

    /** 5102 → 1202 · 6102 → 2202 · 5405 → 1411 · 6108 → 2202. */
    public static function cfopEspelho(string $cfop): string
    {
        $cfop = preg_replace('/\D/', '', $cfop);
        $prefixo = ['5' => '1', '6' => '2', '7' => '3'][$cfop[0] ?? ''] ?? null;
        $sufixo = self::CFOP_ESPELHO[substr($cfop, 1)] ?? null;
        if (strlen($cfop) !== 4 || $prefixo === null || $sufixo === null) {
            throw new RuntimeException("CFOP {$cfop} da nota de origem sem espelho de devolução conhecido — informe o CFOP com o contador.");
        }

        return $prefixo . $sufixo;
    }

    /** A emissão pela devolução de venda está ligada para esta empresa? Lista vazia = todas. */
    public static function ligadaPara(int $businessId): bool
    {
        if (! config('nfebrasil.devolucao_pela_venda')) {
            return false;
        }
        $empresas = (array) config('nfebrasil.devolucao_pela_venda_business_ids', []);

        return $empresas === [] || in_array($businessId, $empresas, true);
    }

    /** A devolução de venda feita com NFC-e (modelo 65) está ligada? Exige a de cima. */
    public static function nfceLigadaPara(int $businessId): bool
    {
        return self::ligadaPara($businessId) && (bool) config('fiscal.devolucao_nfce');
    }

    // ── Emissão a partir de uma nota autorizada (tela do Fiscal e o caminho antigo) ────────────

    /**
     * Emite a NF-e (modelo 55) de devolução de uma nota autorizada. A tentativa anterior sem resposta
     * é confirmada na SEFAZ antes, e o mesmo pedido repetido em seguida devolve a nota que já saiu.
     *
     * @param array<int,float> $quantidades nItem da origem => quantidade a devolver
     * @param array<string,mixed> $destOverride destinatário quando a origem não tem (NFC-e anônima)
     * @param array{ocorrencia_id?:int, ocorrencia_numero?:string, inf_cpl_extra?:string} $contexto
     */
    public function emitirDevolucao(int $businessId, int $origemEmissaoId, array $quantidades, array $destOverride = [], array $contexto = []): NfeEmissao
    {
        $mesma = fn (NfeEmissao $n): bool => self::itensIguais((array) ($n->metadata['devolucao']['itens'] ?? []), $quantidades)
            && ($n->metadata['devolucao']['ocorrencia_id'] ?? null) == ($contexto['ocorrencia_id'] ?? null);
        $daOrigem = fn () => NfeEmissao::where('business_id', $businessId)->where('metadata->devolucao->origem_id', $origemEmissaoId);

        return $this->emitirSemRepetir($businessId, "nota-{$origemEmissaoId}", $daOrigem(), function () use ($businessId, $origemEmissaoId, $quantidades, $destOverride, $contexto, $mesma, $daOrigem) {
            $repetida = $daOrigem()->whereIn('status', self::STATUS_QUE_CONSOMEM_SALDO)
                ->where('created_at', '>=', now()->subSeconds(self::REPETICAO_SEGUNDOS))
                ->orderByDesc('id')->get()->first($mesma);

            return $repetida ?? $this->nfeService->emitir($businessId, $this->dadosDaDevolucao($businessId, $origemEmissaoId, $quantidades, $destOverride, $contexto));
        }, $mesma);
    }

    /**
     * @param  array<int|string,mixed>  $a  nItem => quantidade
     * @param  array<int|string,mixed>  $b
     */
    private static function itensIguais(array $a, array $b): bool
    {
        $normal = function (array $itens): array {
            $q = array_map(fn ($v) => self::q4((float) $v), $itens);
            ksort($q);

            return $q;
        };

        return $normal($a) === $normal($b);
    }

    /**
     * O `dadosNfe` que `emitirDevolucao` manda ao NfeService. Sem gravar nada (a prévia usa o mesmo).
     *
     * @param array<int,float> $quantidades
     * @param array<string,mixed> $destOverride
     * @param array{ocorrencia_id?:int, ocorrencia_numero?:string, inf_cpl_extra?:string} $contexto
     * @return array<string,mixed>
     */
    public function dadosDaDevolucao(int $businessId, int $origemEmissaoId, array $quantidades, array $destOverride = [], array $contexto = []): array
    {
        $origem = $this->origemAutorizada($businessId, $origemEmissaoId);
        $xml = $this->xmlDa($origem);

        $montado = $this->montarDevolucao(
            xmlOrigem: $xml,
            quantidades: $quantidades,
            jaDevolvido: $this->saldoDevolvido($businessId, (int) $origem->id),
            opcoes: ['referencia' => self::modoReferencia(), 'pis_cofins' => (string) config('fiscal.devolucao_pis_cofins', 'credito')],
        );

        // Destinatário informado com documento (cliente da venda de NFC-e) substitui o da origem por
        // inteiro: somar os dois deixaria o CPF de quem devolve junto do CNPJ/IE da nota de origem.
        $dest = (! empty($destOverride['cnpj']) || ! empty($destOverride['cpf']))
            ? $destOverride
            : $destOverride + $montado['dest'];
        if (empty($dest['cnpj']) && empty($dest['cpf'])) {
            throw new RuntimeException('A nota de origem não identifica o destinatário — informe CPF ou CNPJ para devolver.');
        }

        $emitente = $this->emitenteDaOrigem($businessId, $origem, $montado['origem']['cnpj_emit']);
        if ($this->crtDeHoje($businessId, (array) ($emitente['emit'] ?? [])) === 2) {
            $emCst = IcmsDaOrigemEmCst::trocar($montado['dets']);
            $montado['dets'] = $emCst['dets'];
            if ($emCst['trocou']) {
                $contexto['inf_cpl_extra'] = trim('Venda emitida pelo Simples Nacional, com CSOSN; ICMS informado com CST pelo regime atual do emitente.'
                    . ($emCst['credito'] > 0 ? ' Credito de ICMS do Simples informado na venda, parte devolvida: ' . number_format($emCst['credito'] / 100, 2, ',', '.') . '.' : '')
                    . ' ' . ($contexto['inf_cpl_extra'] ?? ''));
            }
        }

        $metadata = [
            'origem_id'    => (int) $origem->id,
            'chave_origem' => (string) $origem->chave_44,
            'itens'        => $montado['itens'],
        ];
        if (isset($contexto['ocorrencia_id'])) {
            $metadata['ocorrencia_id'] = (int) $contexto['ocorrencia_id'];
        }

        $dados = [
            'modelo'      => '55',
            'nat_op'      => 'DEVOLUCAO DE VENDA',
            'fin_nfe'     => 4,
            'tp_nf'       => 0,
            // A devolução espelha a operação da origem (5xxx → interna): ver NfeService::buildXml.
            'id_dest'     => $montado['origem']['id_dest'],
            'dest'        => $dest,
            'dets'        => $montado['dets'],
            'total'       => $montado['total'],
            // Devolução não tem pagamento: tPag 90 = sem pagamento.
            'pag'         => [['tpag' => '90', 'vpag' => 0]],
            'valor_total' => $montado['total']['v_nf'],
            'metadata'    => ['devolucao' => $metadata],
            'inf_cpl'     => $this->textoComplementar($montado['origem'], $dest, $contexto),
        ] + $emitente;

        // Referência no cabeçalho só no modo antigo; no modo por item ela vai em cada det (nunca as
        // duas: rejeição 1010).
        if (self::modoReferencia() === self::REFERENCIA_CABECALHO) {
            $dados['ref_nfe'] = (string) $origem->chave_44;
        }

        return $dados;
    }

    /**
     * Quanto de cada item da origem já foi devolvido (R-NFE-027). Devolução rejeitada ou
     * inutilizada não conta — o número não foi declarado.
     *
     * Atenção: até a onda 2 a autorização da SEFAZ apagava o `metadata.devolucao` da nota
     * (NfeService::processarRetorno trocava o metadata inteiro). Nota de devolução autorizada antes
     * disso não aparece aqui; a trava por saldo da ocorrência (`planoDaOcorrencia`) usa também o
     * `quantity_returned` da venda, que não depende do metadata.
     *
     * @return array<int,float> nItem => quantidade
     */
    public function saldoDevolvido(int $businessId, int $origemEmissaoId): array
    {
        $ja = [];
        foreach ($this->devolucoesDaOrigem($businessId, $origemEmissaoId) as $d) {
            foreach ((array) ($d->metadata['devolucao']['itens'] ?? []) as $nItem => $qtd) {
                $ja[(int) $nItem] = ($ja[(int) $nItem] ?? 0.0) + (float) $qtd;
            }
        }

        return $ja;
    }

    // ── Caminho antigo: a devolução da venda inteira (sell_return) ─────────────────────────────

    /**
     * Onda 1 do protótipo Devolução V3.2 · emite a NF-e de devolução a partir de uma devolução de
     * venda já registrada (`transactions.type = sell_return`), declarando só o SALDO: o que a venda
     * tem em `quantity_returned` menos o que outras NF-e de devolução da mesma origem já declararam.
     * Desde a onda 2 a tela emite por ocorrência (`emitirDaOcorrencia`); a rota do Fiscal que chama
     * este caminho continua para a devolução antiga.
     */
    public function emitirDaDevolucaoDeVenda(int $businessId, int $sellReturnId): NfeEmissao
    {
        $plano = $this->planoDaDevolucaoDeVenda($businessId, $sellReturnId);

        return $this->emitirDevolucao($businessId, $plano['origem_id'], $plano['itens']);
    }

    /**
     * Acha a NF-e de origem da venda devolvida e traduz `quantity_returned` por linha em
     * `nItem => quantidade`. Recusa (RuntimeException) sempre que o vínculo linha → item não for
     * provado pelo XML autorizado: a nota não guarda `sell_line_id`, então a ordem é refeita como o
     * emissor faz (`NfeService::linhasDaNota`) e conferida item a item contra cProd e qCom.
     *
     * @return array{origem_id:int, itens:array<int,float>}
     */
    public function planoDaDevolucaoDeVenda(int $businessId, int $sellReturnId): array
    {
        // Tier 0: a devolução e a venda só são achadas dentro da empresa.
        $retorno = DB::table('transactions')
            ->where('business_id', $businessId)
            ->where('id', $sellReturnId)
            ->where('type', 'sell_return')
            ->first(['id', 'return_parent_id']);
        if ($retorno === null || empty($retorno->return_parent_id)) {
            throw new RuntimeException("Devolução {$sellReturnId} não encontrada nesta empresa.");
        }
        $vendaId = (int) $retorno->return_parent_id;

        $origem = $this->origemDaVenda($businessId, $vendaId, ['55']);
        $xml = $this->xmlDa($origem);

        $retornado = DB::table('transaction_sell_lines')
            ->where('transaction_id', $vendaId)
            ->pluck('quantity_returned', 'id')
            ->map(fn ($q) => (float) $q)
            ->all();

        return [
            'origem_id' => (int) $origem->id,
            'itens'     => $this->quantidadesPorItem(
                xmlOrigem: $xml,
                linhas: $this->linhasDaNota($businessId, $vendaId, $xml, (array) (((array) ($origem->metadata ?? []))['kits'] ?? [])),
                retornado: $retornado,
                jaDevolvido: $this->saldoDevolvido($businessId, (int) $origem->id),
            ),
        ];
    }

    /**
     * As linhas que o emissor pôs na nota desta venda, na mesma ordem. Nota emitida antes da R-NFE-051 traz o kit E os
     * componentes: é reconhecida pela quantidade de itens do XML e casa com todas as linhas da venda. A prova item a
     * item (cProd e qCom) continua em `itemDeCadaLinha`.
     *
     * @param  array<int|string,string> $kitsEmPecas `metadata.kits` da nota (R-NFE-052): os kits que saíram em peças
     * @return list<array<string,mixed>>
     */
    private function linhasDaNota(int $businessId, int $vendaId, string $xml = '', array $kitsEmPecas = []): array
    {
        $venda = \App\Transaction::query()->where('business_id', $businessId)->where('id', $vendaId)->first();
        $linhas = $venda === null ? [] : $this->nfeService->linhasDaNota($venda, $kitsEmPecas);

        $dom = new DOMDocument();
        $itens = $xml !== '' && @$dom->loadXML($xml) ? $dom->getElementsByTagName('det')->length : 0;
        if ($kitsEmPecas !== [] || $itens <= count($linhas)) {
            return $linhas;
        }
        $comComponentes = $this->nfeService->linhasDaVenda($businessId, $vendaId);

        return $itens === count($comComponentes) ? $comComponentes : $linhas;
    }

    /**
     * Onde a linha da venda está na nota: nela mesma ou, no kit que saiu em peças (R-NFE-052), nas peças. Null = não está.
     *
     * @param  array<int,int> $porLinha sell_line_id => nItem
     * @return non-empty-array<int,array{por_kit:float, peso:int}>|null
     */
    private function partesNaNota(int $vendaId, int $linha, array $porLinha): ?array
    {
        if (isset($porLinha[$linha])) {
            return [$linha => ['por_kit' => 1.0, 'peso' => 1]];
        }
        $pecas = KitNaNota::pecasDaLinha($vendaId, $linha);

        return $pecas === [] || array_diff_key($pecas, $porLinha) !== [] ? null : $pecas;
    }

    /**
     * Sem banco. `linhas` na ordem do emissor (`linhasDaNota`); `retornado` = sell_line_id =>
     * quantity_returned; `jaDevolvido` = nItem => quantidade já declarada em NF-e de devolução.
     *
     * @param  list<array<string,mixed>> $linhas
     * @param  array<int,float> $retornado
     * @param  array<int,float> $jaDevolvido
     * @return array<int,float> nItem => quantidade a declarar agora
     */
    public function quantidadesPorItem(string $xmlOrigem, array $linhas, array $retornado, array $jaDevolvido): array
    {
        $porLinha = $this->itemDeCadaLinha($xmlOrigem, $linhas);

        $itens = [];
        foreach ($porLinha as $id => $nItem) {
            $saldo = self::q4((float) ($retornado[$id] ?? 0)) - self::q4((float) ($jaDevolvido[$nItem] ?? 0));
            if ($saldo < 0) {
                throw new RuntimeException("Item {$nItem}: a devolução registrada é menor do que a NF-e de devolução já declarada — corrija pela tela do Fiscal.");
            }
            if ($saldo > 0) {
                $itens[$nItem] = $saldo / 10000.0;
            }
        }

        if ($itens === []) {
            throw new RuntimeException('Nada a declarar: tudo o que foi devolvido já está em NF-e de devolução.');
        }

        return $itens;
    }

    // ── Onda 2: uma NF-e por ocorrência ─────────────────────────────────────────────────────────

    /**
     * Plano da NF-e de devolução de UMA ocorrência (ADR 0465 decisão 8): a nota de origem da venda
     * e, para cada item da ocorrência (resolução `devolver`), o nItem da origem e a quantidade.
     *
     * Recusa (RuntimeException, com a frase que a tela mostra) quando:
     *  - a ocorrência não é desta empresa, não é de venda, está cancelada ou ainda não recebeu a
     *    mercadoria (a nota de entrada sai com a mercadoria dentro);
     *  - a ocorrência já tem NF-e de devolução valendo (autorizada ou a caminho);
     *  - a venda não tem nota autorizada (NFC-e só com `fiscal.devolucao_nfce`), tem mais de uma,
     *    saiu separada, está cancelada ou a NFC-e ainda está em contingência;
     *  - o vínculo linha → item do XML não é provado (produto ou quantidade mudou);
     *  - declarar a ocorrência faria a linha passar do que já voltou (`quantity_returned`) somado
     *    ao que outras NF-e de devolução já declararam.
     *
     * @return array{origem:NfeEmissao, itens:array<int,float>, ocorrencia:object, venda_id:int}
     */
    public function planoDaOcorrencia(int $businessId, int $ocorrenciaId): array
    {
        // Tier 0: a ocorrência e a venda só são achadas dentro da empresa.
        $ocorrencia = DB::table('devolucao_ocorrencias')
            ->where('business_id', $businessId)
            ->where('id', $ocorrenciaId)
            ->where('area', 'venda')
            ->first();
        if ($ocorrencia === null) {
            throw new RuntimeException("Devolução {$ocorrenciaId} não encontrada nesta empresa.");
        }
        if ($ocorrencia->estado === 'cancelada') {
            throw new RuntimeException("A devolução {$ocorrencia->numero} está cancelada: não cabe NF-e de devolução.");
        }
        if ($ocorrencia->efetivada_em === null) {
            throw new RuntimeException("A devolução {$ocorrencia->numero} ainda não recebeu a mercadoria: a NF-e de devolução sai no recebimento.");
        }
        $existente = $this->nfeDaOcorrencia($businessId, $ocorrenciaId);
        if ($existente !== null) {
            throw new RuntimeException("A devolução {$ocorrencia->numero} já tem a NF-e de devolução {$existente->numero} ({$existente->status}).");
        }

        $vendaId = (int) $ocorrencia->origem_transaction_id;
        $modelos = self::nfceLigadaPara($businessId) ? ['55', '65'] : ['55'];
        $origem = $this->origemDaVenda($businessId, $vendaId, $modelos);
        $xml = $this->xmlDa($origem);

        $porLinha = $this->itemDeCadaLinha($xml, $this->linhasDaNota($businessId, $vendaId, $xml, (array) (((array) ($origem->metadata ?? []))['kits'] ?? [])));

        $itensOcorrencia = DB::table('devolucao_ocorrencia_itens')
            ->where('business_id', $businessId)
            ->where('ocorrencia_id', $ocorrenciaId)
            ->where(fn ($q) => $q->whereNull('resolucao')->orWhere('resolucao', 'devolver'))
            ->get(['transaction_sell_line_id', 'quantidade']);

        $retornado = DB::table('transaction_sell_lines')
            ->where('transaction_id', $vendaId)
            ->pluck('quantity_returned', 'id')
            ->map(fn ($q) => (float) $q)
            ->all();
        $jaDevolvido = $this->saldoDevolvido($businessId, (int) $origem->id);

        // Onda 4 · item que teve Nota de Crédito valendo: a NF-e de devolução dele espera o contador
        // definir como declarar a devolução depois do crédito (escolha registrada no PR da onda 4).
        $comCredito = $this->linhasComNotaDeCredito($businessId, $vendaId);

        $itens = [];
        $emPecas = []; // linha da peça => nItem, dos kits que saíram em peças
        foreach ($itensOcorrencia as $i) {
            $linha = (int) $i->transaction_sell_line_id;
            if (isset($comCredito[$linha])) {
                throw new RuntimeException("Um item da devolução {$ocorrencia->numero} já teve a Nota de Crédito {$comCredito[$linha]}: a NF-e de devolução dele fica com o Fiscal até o contador definir como declarar.");
            }
            $partes = $this->partesNaNota($vendaId, $linha, $porLinha);
            if ($partes === null) {
                throw new RuntimeException("Um item da devolução {$ocorrencia->numero} não está na nota da venda — emita pela tela do Fiscal.");
            }
            foreach ($partes as $parte => $p) {
                $nItem = $porLinha[$parte];
                $itens[$nItem] = ($itens[$nItem] ?? 0.0) + round((float) $i->quantidade * $p['por_kit'], 4);
            }
            $emPecas += isset($partes[$linha]) ? [] : array_intersect_key($porLinha, $partes);
        }
        if ($itens === []) {
            throw new RuntimeException("A devolução {$ocorrencia->numero} não tem item a devolver.");
        }

        // Trava contra declarar duas vezes: o que esta nota declara, somado ao que outras NF-e de
        // devolução já declararam, não passa do que efetivamente voltou na linha.
        $linhaDoItem = array_flip($porLinha);
        foreach ($itens as $nItem => $qtd) {
            $voltou = self::q4((float) ($retornado[$linhaDoItem[$nItem]] ?? 0));
            // Peça de kit devolvido aos poucos: a fração arredondada pode passar do que voltou na quarta casa.
            $sobra = self::q4((float) ($jaDevolvido[$nItem] ?? 0)) + self::q4($qtd) - $voltou;
            if ($sobra > 0 && $sobra <= 10 && in_array($nItem, $emPecas, true)) {
                $itens[$nItem] = $qtd = (self::q4($qtd) - $sobra) / 10000.0;
            }
            if (self::q4((float) ($jaDevolvido[$nItem] ?? 0)) + self::q4($qtd) > $voltou) {
                throw new RuntimeException("Item {$nItem}: com esta nota a NF-e de devolução declararia mais do que voltou na venda — outra nota já declarou parte dele. Confira no Fiscal.");
            }
        }

        return ['origem' => $origem, 'itens' => $itens, 'ocorrencia' => $ocorrencia, 'venda_id' => $vendaId];
    }

    /** Emite a NF-e de devolução de uma ocorrência (ver `planoDaOcorrencia`). */
    public function emitirDaOcorrencia(int $businessId, int $ocorrenciaId): NfeEmissao
    {
        return $this->emitirSemRepetir($businessId, "ocorrencia-{$ocorrenciaId}",
            NfeEmissao::where('business_id', $businessId)->where('metadata->devolucao->ocorrencia_id', $ocorrenciaId),
            fn () => $this->nfeService->emitir($businessId, $this->dadosDaOcorrencia($businessId, $ocorrenciaId)));
    }

    /**
     * Prévia da NF-e de devolução de uma ocorrência: o que a nota vai declarar, o texto
     * complementar, o destinatário, os avisos e o XML (sem número reservado, sem assinatura, sem
     * SEFAZ). Só leitura.
     *
     * @return array<string,mixed>
     */
    public function previaDaOcorrencia(int $businessId, int $ocorrenciaId): array
    {
        $plano = $this->planoDaOcorrencia($businessId, $ocorrenciaId);
        $dados = $this->dadosDaOcorrencia($businessId, $ocorrenciaId, $plano);
        $origem = $plano['origem'];

        try {
            $xml = $this->nfeService->previaXml($businessId, $dados);
            $erroXml = null;
        } catch (\Throwable $e) {
            $xml = null;
            $erroXml = $e->getMessage();
        }

        return [
            'origem' => [
                'modelo' => (string) $origem->modelo,
                'numero' => (string) $origem->numero,
                'serie'  => (string) $origem->serie,
                'chave'  => (string) $origem->chave_44,
            ],
            'referencia'   => self::modoReferencia(),
            'destinatario' => [
                'nome'      => (string) ($dados['dest']['nome'] ?? ''),
                'documento' => (string) ($dados['dest']['cnpj'] ?? $dados['dest']['cpf'] ?? ''),
            ],
            'itens' => array_map(fn (array $d) => [
                'descricao'  => (string) $d['xprod'],
                'cfop'       => (string) $d['cfop'],
                'cst'        => (string) ($d['icms']['cst_csosn'] ?? ''),
                'quantidade' => (float) $d['qcom'],
                'valor'      => (float) $d['vprod'],
                'icms'       => (float) ($d['icms']['vicms'] ?? 0),
                'st'         => (float) ($d['icms']['st_total'] ?? 0),
                'ipi'        => (float) ($d['ipi_devol']['v_ipi_devol'] ?? 0),
            ], $dados['dets']),
            'totais' => [
                'produtos' => (float) $dados['total']['v_prod'],
                'desconto' => (float) $dados['total']['v_desc'],
                'icms'     => (float) $dados['total']['v_icms'],
                'st'       => (float) $dados['total']['v_st'],
                'ipi'      => (float) $dados['total']['v_ipi_devol'],
                'nota'     => (float) $dados['total']['v_nf'],
            ],
            'inf_cpl' => (string) $dados['inf_cpl'],
            'avisos'  => $this->avisosDaOrigem($origem),
            'xml'     => $xml,
            'erro_xml' => $erroXml,
        ];
    }

    /**
     * O `dadosNfe` da NF-e da ocorrência. Para NFC-e, o destinatário é o cliente da venda, com CPF ou
     * CNPJ e endereço (a NF-e 55 não aceita consumidor sem identificação).
     *
     * @param  array{origem:NfeEmissao, itens:array<int,float>, ocorrencia:object, venda_id:int}|null  $plano
     * @return array<string,mixed>
     */
    public function dadosDaOcorrencia(int $businessId, int $ocorrenciaId, ?array $plano = null): array
    {
        $plano ??= $this->planoDaOcorrencia($businessId, $ocorrenciaId);
        $origem = $plano['origem'];

        $dest = [];
        if ((string) $origem->modelo === '65') {
            $dest = $this->destinatarioDaVenda($businessId, $plano['venda_id'], $this->ufDoEmitente($this->xmlDa($origem)));
        }

        return $this->dadosDaDevolucao($businessId, (int) $origem->id, $plano['itens'], $dest, [
            'ocorrencia_id'     => (int) $plano['ocorrencia']->id,
            'ocorrencia_numero' => (string) $plano['ocorrencia']->numero,
        ]);
    }

    /** A NF-e de devolução que vale para a ocorrência (autorizada ou a caminho), se houver. */
    public function nfeDaOcorrencia(int $businessId, int $ocorrenciaId): ?NfeEmissao
    {
        return NfeEmissao::where('business_id', $businessId)
            ->where('metadata->devolucao->ocorrencia_id', $ocorrenciaId)
            ->whereIn('status', self::STATUS_QUE_CONSOMEM_SALDO)
            ->orderByDesc('id')
            ->first();
    }

    /**
     * A última tentativa de NF-e da ocorrência que NÃO vale (rejeitada, erro de envio): a tela
     * mostra o motivo para a pessoa corrigir e tentar de novo.
     */
    public function ultimaRecusaDaOcorrencia(int $businessId, int $ocorrenciaId): ?NfeEmissao
    {
        return NfeEmissao::where('business_id', $businessId)
            ->where('metadata->devolucao->ocorrencia_id', $ocorrenciaId)
            ->whereNotIn('status', self::STATUS_QUE_CONSOMEM_SALDO)
            ->orderByDesc('id')
            ->first();
    }

    /**
     * A venda pode ter NF-e de devolução? Para a tela de registro avisar antes de concluir.
     *
     * @return array{disponivel:bool, motivo:?string, modelo:?string, numero:?string, avisos:list<string>}
     */
    public function situacaoDaVenda(int $businessId, int $vendaId): array
    {
        $modelos = self::nfceLigadaPara($businessId) ? ['55', '65'] : ['55'];
        try {
            $origem = $this->origemDaVenda($businessId, $vendaId, $modelos);
        } catch (RuntimeException $e) {
            return ['disponivel' => false, 'motivo' => $e->getMessage(), 'modelo' => null, 'numero' => null, 'avisos' => []];
        }

        return [
            'disponivel' => true,
            'motivo'     => null,
            'modelo'     => (string) $origem->modelo,
            'numero'     => "{$origem->numero} série {$origem->serie}",
            'avisos'     => $this->avisosDaOrigem($origem),
        ];
    }

    // ── Onda 4: Nota de Crédito do "Abater" (finNFe 5 · tpNFCredito 04) ────────────────────────

    /**
     * A Nota de Crédito (redução de valores) está ligada para esta empresa? Exige a emissão pela
     * devolução de venda ligada e `fiscal.nota_credito` (desligada até o contador e o [W] validarem
     * em homologação). Lista vazia = todas.
     */
    public static function notaCreditoLigadaPara(int $businessId): bool
    {
        if (! self::ligadaPara($businessId) || ! config('fiscal.nota_credito')) {
            return false;
        }
        $empresas = (array) config('fiscal.nota_credito_business_ids', []);

        return $empresas === [] || in_array($businessId, $empresas, true);
    }

    /**
     * Como a venda pode abater (decisões do Luiz em 2026-12-08):
     *  - `nota`: uma NF-e 55 autorizada e a Nota de Crédito ligada → abate com a nota;
     *  - `financeiro`: sem NF-e 55 autorizada (sem nota, só NFC-e, nota cancelada) → abate só no
     *    financeiro, sem documento fiscal;
     *  - `bloqueado`: NF-e 55 autorizada com a Nota de Crédito ainda desligada, mais de uma nota,
     *    nota separada ou a caminho (pendente, contingência) → não abate.
     *
     * @return array{modo:string, motivo:?string, nota:?string}
     */
    public function situacaoParaCredito(int $businessId, int $vendaId): array
    {
        $notas = $this->notasDeVenda($businessId, $vendaId);

        $aCaminho = $notas->filter(fn (NfeEmissao $e) => in_array($e->status, ['pendente', 'enviando', 'contingencia'], true));
        if ($aCaminho->isNotEmpty()) {
            return ['modo' => 'bloqueado', 'motivo' => 'A nota da venda ainda está a caminho da SEFAZ: abata depois que ela for autorizada.', 'nota' => null];
        }

        $nfe55 = $notas->filter(fn (NfeEmissao $e) => $e->status === 'autorizada' && (string) $e->modelo === '55')->values();
        if ($nfe55->isEmpty()) {
            $soNfce = $notas->contains(fn (NfeEmissao $e) => $e->status === 'autorizada' && (string) $e->modelo === '65');

            return [
                'modo'   => 'financeiro',
                'motivo' => $soNfce
                    ? 'A venda saiu com NFC-e, que não tem Nota de Crédito: o abatimento fica só no financeiro.'
                    : 'Venda sem NF-e autorizada: o abatimento fica só no financeiro, sem documento fiscal.',
                'nota'   => null,
            ];
        }
        if ($nfe55->count() > 1) {
            return ['modo' => 'bloqueado', 'motivo' => 'A venda tem mais de uma NF-e autorizada: o abatimento com Nota de Crédito fica com o Fiscal, nota a nota.', 'nota' => null];
        }
        /** @var NfeEmissao $origem */
        $origem = $nfe55->first();
        $numero = "{$origem->numero} série {$origem->serie}";
        if (isset(((array) ($origem->metadata ?? []))['separacao'])) {
            return ['modo' => 'bloqueado', 'motivo' => 'A NF-e desta venda saiu separada (mercadoria e serviço): o abatimento fica com o Fiscal.', 'nota' => $numero];
        }
        if (! self::notaCreditoLigadaPara($businessId)) {
            return ['modo' => 'bloqueado', 'motivo' => "A venda tem a NF-e {$numero}: abater pede Nota de Crédito, que ainda espera a validação do contador.", 'nota' => $numero];
        }

        return ['modo' => 'nota', 'motivo' => null, 'nota' => $numero];
    }

    /**
     * Plano da Nota de Crédito de UMA ocorrência: a NF-e 55 da venda e, por nItem, a quantidade com
     * o cliente e o valor abatido (soma dos itens `abater`).
     *
     * @return array{origem:NfeEmissao, itens:array<int,array{quantidade:float, valor:float}>, linhas:list<int>, ocorrencia:object, venda_id:int}
     */
    public function planoDaNotaDeCredito(int $businessId, int $ocorrenciaId): array
    {
        // Tier 0: a ocorrência e a venda só são achadas dentro da empresa.
        $ocorrencia = DB::table('devolucao_ocorrencias')
            ->where('business_id', $businessId)
            ->where('id', $ocorrenciaId)
            ->where('area', 'venda')
            ->first();
        if ($ocorrencia === null) {
            throw new RuntimeException("Devolução {$ocorrenciaId} não encontrada nesta empresa.");
        }
        if ($ocorrencia->estado === 'cancelada') {
            throw new RuntimeException("A ocorrência {$ocorrencia->numero} está cancelada: não cabe Nota de Crédito.");
        }
        if ($ocorrencia->efetivada_em === null) {
            throw new RuntimeException("A ocorrência {$ocorrencia->numero} ainda não foi concluída: a Nota de Crédito sai na conclusão.");
        }
        $existente = $this->notaDeCreditoDaOcorrencia($businessId, $ocorrenciaId);
        if ($existente !== null) {
            throw new RuntimeException("A ocorrência {$ocorrencia->numero} já tem a Nota de Crédito {$existente->numero} ({$existente->status}).");
        }

        $vendaId = (int) $ocorrencia->origem_transaction_id;
        $situacao = $this->situacaoParaCredito($businessId, $vendaId);
        if ($situacao['modo'] !== 'nota') {
            throw new RuntimeException((string) ($situacao['motivo'] ?? 'Esta venda não emite Nota de Crédito.'));
        }
        $origem = $this->origemDaVenda($businessId, $vendaId, ['55']);
        $xml = $this->xmlDa($origem);
        $porLinha = $this->itemDeCadaLinha($xml, $this->linhasDaNota($businessId, $vendaId, $xml, (array) (((array) ($origem->metadata ?? []))['kits'] ?? [])));

        $abatidos = DB::table('devolucao_ocorrencia_itens')
            ->where('business_id', $businessId)
            ->where('ocorrencia_id', $ocorrenciaId)
            ->where('resolucao', 'abater')
            ->get(['transaction_sell_line_id', 'quantidade', 'total']);

        $itens = [];
        $linhas = [];
        foreach ($abatidos as $a) {
            $linha = (int) $a->transaction_sell_line_id;
            $partes = $this->partesNaNota($vendaId, $linha, $porLinha);
            if ($partes === null) {
                throw new RuntimeException("Um item abatido na ocorrência {$ocorrencia->numero} não está na NF-e da venda — emita a Nota de Crédito pelo Fiscal.");
            }
            // R-NFE-052: o abatimento de um kit que saiu em peças é repartido entre elas, fechando no centavo.
            $valores = array_combine(array_keys($partes), KitNaNota::ratear((int) round((float) $a->total * 100), array_column($partes, 'peso')));
            foreach ($partes as $parte => $p) {
                if ($valores[$parte] === 0 && count($partes) > 1) {
                    continue; // abatimento de poucos centavos: não chega a todas as peças
                }
                $nItem = $porLinha[$parte];
                // Onda 4 · partes: duas partes "abater" no mesmo item (motivos/causas diferentes) valem
                // sobre as MESMAS unidades que ficam com o cliente — soma o valor, não a quantidade.
                $itens[$nItem] = [
                    'quantidade' => max($itens[$nItem]['quantidade'] ?? 0.0, round((float) $a->quantidade * $p['por_kit'], 4)),
                    'valor'      => ($itens[$nItem]['valor'] ?? 0.0) + (isset($partes[$linha]) ? (float) $a->total : $valores[$parte] / 100),
                ];
            }
            $linhas[] = $linha;
        }
        if ($itens === []) {
            throw new RuntimeException("A ocorrência {$ocorrencia->numero} não tem item abatido.");
        }

        return ['origem' => $origem, 'itens' => $itens, 'linhas' => $linhas, 'ocorrencia' => $ocorrencia, 'venda_id' => $vendaId];
    }

    /**
     * O `dadosNfe` da Nota de Crédito da ocorrência: finNFe 5, tpNFCredito 04, tpNF 0, NFref = a
     * chave da NF-e da venda (uma só: rejeição 254/255), mesmo estabelecimento que vendeu.
     *
     * @param  array{origem:NfeEmissao, itens:array<int,array{quantidade:float, valor:float}>, linhas:list<int>, ocorrencia:object, venda_id:int}|null  $plano
     * @return array<string,mixed>
     */
    public function dadosDaNotaDeCredito(int $businessId, int $ocorrenciaId, ?array $plano = null): array
    {
        $plano ??= $this->planoDaNotaDeCredito($businessId, $ocorrenciaId);
        $origem = $plano['origem'];
        $montado = $this->montarNotaDeCredito($this->xmlDa($origem), $plano['itens']);
        if (empty($montado['dest']['cnpj']) && empty($montado['dest']['cpf'])) {
            throw new RuntimeException('A NF-e da venda não identifica o destinatário — a Nota de Crédito precisa de CPF ou CNPJ.');
        }
        $emitente = $this->emitenteDaOrigem($businessId, $origem, $montado['origem']['cnpj_emit']);
        $numeroOc = (string) $plano['ocorrencia']->numero;

        return [
            'modelo'        => '55',
            'nat_op'        => 'NOTA DE CREDITO - REDUCAO DE VALORES',
            'fin_nfe'       => 5,
            'tp_nf_credito' => '04',
            'tp_nf'         => 0,
            'id_dest'       => $montado['origem']['id_dest'],
            'dest'          => $montado['dest'],
            'dets'          => $montado['dets'],
            'total'         => $montado['total'],
            'pag'           => [['tpag' => '90', 'vpag' => 0]],
            'valor_total'   => $montado['total']['v_nf'],
            'ref_nfe'       => (string) $origem->chave_44,
            'metadata'      => ['nota_credito' => [
                'ocorrencia_id' => (int) $plano['ocorrencia']->id,
                'origem_id'     => (int) $origem->id,
                'chave_origem'  => (string) $origem->chave_44,
                'venda_id'      => (int) $plano['venda_id'],
                'linhas'        => array_values(array_unique($plano['linhas'])),
                'itens'         => array_map(fn (array $i) => $i['valor'], $plano['itens']),
            ]],
            'inf_cpl'       => self::semAcento(
                "Nota de credito - reducao de valores (abatimento da ocorrencia {$numeroOc})"
                . " referente a NF-e {$montado['origem']['numero']} serie {$montado['origem']['serie']}"
                . ($montado['origem']['data'] !== '' ? " de {$montado['origem']['data']}" : '')
                . ', valor ' . number_format((float) $montado['origem']['valor'], 2, ',', '.')
                . ", chave {$montado['origem']['chave']}."
            ),
        ] + $emitente;
    }

    /** Emite a Nota de Crédito de uma ocorrência (ver `planoDaNotaDeCredito`). */
    public function emitirNotaDeCreditoDaOcorrencia(int $businessId, int $ocorrenciaId): NfeEmissao
    {
        return $this->emitirSemRepetir($businessId, "credito-{$ocorrenciaId}",
            NfeEmissao::where('business_id', $businessId)->where('metadata->nota_credito->ocorrencia_id', $ocorrenciaId),
            fn () => $this->nfeService->emitir($businessId, $this->dadosDaNotaDeCredito($businessId, $ocorrenciaId)));
    }

    /** A Nota de Crédito que vale para a ocorrência (autorizada ou a caminho), se houver. */
    public function notaDeCreditoDaOcorrencia(int $businessId, int $ocorrenciaId): ?NfeEmissao
    {
        return NfeEmissao::where('business_id', $businessId)
            ->where('metadata->nota_credito->ocorrencia_id', $ocorrenciaId)
            ->whereIn('status', self::STATUS_QUE_CONSOMEM_SALDO)
            ->orderByDesc('id')
            ->first();
    }

    /** A última tentativa de Nota de Crédito da ocorrência que NÃO vale (rejeitada, erro de envio). */
    public function ultimaRecusaDaNotaDeCredito(int $businessId, int $ocorrenciaId): ?NfeEmissao
    {
        return NfeEmissao::where('business_id', $businessId)
            ->where('metadata->nota_credito->ocorrencia_id', $ocorrenciaId)
            ->whereNotIn('status', self::STATUS_QUE_CONSOMEM_SALDO)
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Sem banco. Os itens da Nota de Crédito a partir do XML da NF-e da venda: cada item abatido
     * leva o cadastro da origem, o CFOP espelho [VAR], a quantidade que estava com o cliente e o
     * VALOR ABATIDO (vProd). Sem ICMS, PIS e COFINS (`sem_tributos_classicos`). IBS/CBS: a mesma
     * fração da origem, quando a origem tinha o grupo:
     *
     *     r = abatido ÷ (vProd − vDesc + vFrete + vSeg + vOutro) do item da origem
     *     vBC, vIBS, vCBS = round(origem × r)            (centavos)
     *
     * @param  array<int,array{quantidade:float, valor:float}>  $itens nItem => quantidade e valor
     * @return array{dets:list<array<string,mixed>>,total:array<string,float>,dest:array<string,string>,chave:string,origem:array<string,mixed>}
     */
    public function montarNotaDeCredito(string $xmlOrigem, array $itens): array
    {
        $dom = new DOMDocument();
        if (! @$dom->loadXML($xmlOrigem)) {
            throw new RuntimeException('XML da nota de origem ilegível.');
        }
        $chave = '';
        $inf = $dom->getElementsByTagName('infNFe')->item(0);
        if ($inf instanceof DOMElement) {
            $chave = (string) preg_replace('/\D/', '', $inf->getAttribute('Id'));
        }

        $dets = [];
        $achados = [];
        $primeiroCfop = null;
        $tot = ['v_prod' => 0, 'v_ibs' => 0, 'v_cbs' => 0];
        foreach ($dom->getElementsByTagName('det') as $det) {
            /** @var DOMElement $det */
            $nItem = (int) $det->getAttribute('nItem');
            if (! isset($itens[$nItem])) {
                continue;
            }
            $achados[] = $nItem;
            $prod = $this->filho($det, 'prod');
            $q = (float) $itens[$nItem]['quantidade'];
            $vAbatido = (int) round((float) $itens[$nItem]['valor'] * 100);
            if ($q <= 0 || $vAbatido <= 0) {
                throw new RuntimeException("Item {$nItem}: a Nota de Crédito precisa de quantidade e valor maiores que zero.");
            }
            $baseOrigem = self::c($this->texto($prod, 'vProd')) - self::c($this->texto($prod, 'vDesc'))
                + self::c($this->texto($prod, 'vFrete')) + self::c($this->texto($prod, 'vSeg')) + self::c($this->texto($prod, 'vOutro'));
            if ($baseOrigem <= 0 || $vAbatido > $baseOrigem) {
                throw new RuntimeException("Item {$nItem}: o valor abatido passa do valor do item na NF-e da venda.");
            }
            $cfopOrigem = (string) preg_replace('/\D/', '', $this->texto($prod, 'CFOP'));
            $primeiroCfop ??= $cfopOrigem;

            $ibscbs = $this->filho($this->filho($det, 'imposto'), 'IBSCBS');
            $fracao = fn (string $valor): int => (int) round(self::c($valor) * $vAbatido / $baseOrigem);
            $ibsPartes = IbsCbsDoItem::doXml($ibscbs, $fracao);
            $vIbs = (int) round(($ibsPartes['v_uf'] + $ibsPartes['v_mun']) * 100);
            $vCbs = $fracao($this->texto($ibscbs, 'vCBS'));

            $item = [
                'cprod'   => $this->texto($prod, 'cProd'),
                'gtin'    => $this->gtin($this->texto($prod, 'cEAN')),
                'xprod'   => $this->texto($prod, 'xProd'),
                'ncm'     => $this->texto($prod, 'NCM'),
                'cest'    => $this->texto($prod, 'CEST'),
                'cbenef'  => $this->texto($prod, 'cBenef'),
                'cfop'    => self::cfopEspelho($cfopOrigem),
                'ucm'     => $this->texto($prod, 'uCom') ?: 'UN',
                'qcom'    => $q,
                'vuncom'  => round($vAbatido / 100 / $q, 10),
                'vprod'   => $vAbatido / 100.0,
                'utrib'   => $this->texto($prod, 'uTrib') ?: 'UN',
                'qtrib'   => $q,
                'vuntrib' => round($vAbatido / 100 / $q, 10),
                'dec_vun' => 10,
                'ind_tot' => 1,
                'sem_tributos_classicos' => true,
                'ibscbs'  => [
                    'cst'          => $this->texto($ibscbs, 'CST') ?: null,
                    'c_class_trib' => $this->texto($ibscbs, 'cClassTrib') ?: null,
                    'vbc'          => $fracao($this->texto($ibscbs, 'vBC')) / 100.0,
                    'aliquota_ibs' => ($ibsPartes['p_uf'] + $ibsPartes['p_mun']) * (1 - $ibsPartes['red']),
                    'aliquota_cbs' => $ibsPartes['p_cbs'] * (1 - $ibsPartes['red']),
                    'valor_ibs'    => $vIbs / 100.0,
                    'valor_cbs'    => $vCbs / 100.0,
                    'partes'       => $ibsPartes,
                ],
            ];
            $dets[] = array_filter($item, fn ($v) => $v !== '');
            $tot['v_prod'] += $vAbatido;
            $tot['v_ibs'] += $vIbs;
            $tot['v_cbs'] += $vCbs;
        }

        $faltando = array_diff(array_keys($itens), $achados);
        if ($faltando !== []) {
            throw new RuntimeException('Item(ns) ' . implode(', ', $faltando) . ' não existem na nota de origem.');
        }

        $total = array_fill_keys(['v_desc', 'v_frete', 'v_seg', 'v_outro', 'v_bc_icms', 'v_icms', 'v_bc_st', 'v_st',
            'v_fcp_st', 'v_ipi_devol', 'v_pis', 'v_cofins', 'v_fcp_uf_dest', 'v_icms_uf_dest'], 0.0);
        $total['v_prod'] = $tot['v_prod'] / 100.0;
        $total['v_ibs'] = $tot['v_ibs'] / 100.0;
        $total['v_cbs'] = $tot['v_cbs'] / 100.0;
        $total['v_nf'] = $tot['v_prod'] / 100.0;

        return [
            'dets'   => $dets,
            'total'  => $total,
            'dest'   => $this->dest($dom),
            'chave'  => $chave,
            'origem' => $this->dadosDaOrigem($dom, $chave, (string) $primeiroCfop),
        ];
    }

    /**
     * Linhas da venda com Nota de Crédito valendo (autorizada ou a caminho): a NF-e de devolução
     * delas fica travada até o contador definir como declarar a devolução depois do crédito.
     *
     * @return array<int,string> sell_line_id => número da Nota de Crédito
     */
    public function linhasComNotaDeCredito(int $businessId, int $vendaId): array
    {
        $saida = [];
        NfeEmissao::where('business_id', $businessId)
            ->where('metadata->nota_credito->venda_id', $vendaId)
            ->whereIn('status', self::STATUS_QUE_CONSOMEM_SALDO)
            ->get(['id', 'numero', 'metadata'])
            ->each(function (NfeEmissao $e) use (&$saida) {
                foreach ((array) ($e->metadata['nota_credito']['linhas'] ?? []) as $linha) {
                    $saida[(int) $linha] = (string) $e->numero;
                }
            });

        return $saida;
    }

    // ── Montagem (sem banco) ────────────────────────────────────────────────────────────────────

    /**
     * Monta `dets` + `total` + `dest` da devolução a partir do XML da origem. Sem banco.
     *
     * @param array<int,float> $quantidades nItem => quantidade a devolver agora
     * @param array<int,float> $jaDevolvido nItem => quantidade já devolvida antes
     * @param array{referencia?:string, pis_cofins?:string} $opcoes
     * @return array{dets:list<array<string,mixed>>,total:array<string,float>,dest:array<string,string>,itens:array<int,float>,chave:string,origem:array<string,mixed>}
     */
    public function montarDevolucao(string $xmlOrigem, array $quantidades, array $jaDevolvido = [], array $opcoes = []): array
    {
        $dom = new DOMDocument();
        if (! @$dom->loadXML($xmlOrigem)) {
            throw new RuntimeException('XML da nota de origem ilegível.');
        }
        $quantidades = array_filter($quantidades, fn ($q) => (float) $q > 0);
        if ($quantidades === []) {
            throw new RuntimeException('Informe ao menos um item com quantidade a devolver.');
        }
        $referencia = (string) ($opcoes['referencia'] ?? self::REFERENCIA_ITEM);
        $comCredito = ($opcoes['pis_cofins'] ?? 'credito') !== 'sem_credito';

        $chave = '';
        $inf = $dom->getElementsByTagName('infNFe')->item(0);
        if ($inf instanceof DOMElement) {
            $chave = (string) preg_replace('/\D/', '', $inf->getAttribute('Id'));
        }

        $dets = [];
        $itens = [];
        $tot = array_fill_keys(['v_prod', 'v_desc', 'v_frete', 'v_seg', 'v_outro', 'v_bc_icms', 'v_icms',
            'v_bc_st', 'v_st', 'v_fcp_st', 'v_ipi_devol', 'v_pis', 'v_cofins', 'v_ibs', 'v_cbs',
            'v_fcp_uf_dest', 'v_icms_uf_dest'], 0);
        $achados = [];
        $primeiroCfop = null;

        foreach ($dom->getElementsByTagName('det') as $det) {
            /** @var DOMElement $det */
            $nItem = (int) $det->getAttribute('nItem');
            if (! isset($quantidades[$nItem])) {
                continue;
            }
            $achados[] = $nItem;
            $prod = $this->filho($det, 'prod');
            $qOrig = (float) $this->texto($prod, 'qCom');
            $qJa = (float) ($jaDevolvido[$nItem] ?? 0);
            $qAgora = (float) $quantidades[$nItem];
            // Quantidade em décimos de milésimo (qCom tem 4 casas no leiaute): conta inteira.
            [$q, $ja, $depois] = [self::q4($qOrig), self::q4($qJa), self::q4($qJa + $qAgora)];
            if ($q <= 0) {
                throw new RuntimeException("Item {$nItem} da origem sem quantidade.");
            }
            if ($depois > $q) {
                $saldo = ($q - $ja) / 10000.0;
                throw new RuntimeException("Item {$nItem}: devolver {$qAgora} passa da quantidade vendida (saldo {$saldo}).");
            }
            $parte = fn (string $valor): int => self::parte(self::c($valor), $ja, $depois, $q);

            $cfopOrigem = (string) preg_replace('/\D/', '', $this->texto($prod, 'CFOP'));
            $primeiroCfop ??= $cfopOrigem;

            $vProd = $parte($this->texto($prod, 'vProd'));
            $vDesc = $parte($this->texto($prod, 'vDesc'));
            $vFrete = $parte($this->texto($prod, 'vFrete'));
            $vSeg = $parte($this->texto($prod, 'vSeg'));
            $vOutro = $parte($this->texto($prod, 'vOutro'));

            $imposto = $this->filho($det, 'imposto');
            $icms = $this->grupo($imposto, 'ICMS');
            $ibscbs = $this->filho($imposto, 'IBSCBS');

            if (self::c($this->texto($icms, 'vICMSDeson')) > 0) {
                throw new RuntimeException("Item {$nItem}: a nota de origem tem ICMS desonerado — emita esta devolução com o contador.");
            }

            // Grupo ICMS inteiro, tag a tag: valor (v*) pela fração; quantidade (q*) pela fração em
            // 4 casas; o resto (CST, orig, mod*, p*, motivos) como texto.
            $camposIcms = [];
            $somaIcms = [];
            foreach ($icms?->childNodes ?? [] as $n) {
                if (! $n instanceof DOMElement) {
                    continue;
                }
                $tag = $n->localName;
                $texto = trim($n->textContent);
                if ($tag[0] === 'v') {
                    $c = $parte($texto);
                    $somaIcms[$tag] = $c;
                    $camposIcms[$tag] = number_format($c / 100, 2, '.', '');
                } elseif ($tag[0] === 'q') {
                    $camposIcms[$tag] = number_format(self::parte(self::q4((float) $texto), $ja, $depois, $q) / 10000, 4, '.', '');
                } else {
                    $camposIcms[$tag] = $texto;
                }
            }
            $vBcIcms = $somaIcms['vBC'] ?? 0;
            $vIcms = $somaIcms['vICMS'] ?? 0;
            $vBcSt = $somaIcms['vBCST'] ?? 0;
            $vSt = $somaIcms['vICMSST'] ?? 0;
            $vFcpSt = $somaIcms['vFCPST'] ?? 0;

            // IPI: na devolução vai no impostoDevol (pDevol = % devolvido da quantidade da origem).
            $ipiDevol = null;
            $vIpi = $parte($this->texto($this->grupoIpiTrib($imposto), 'vIPI'));
            if ($vIpi > 0) {
                $ipiDevol = [
                    'p_devol'     => round(($depois - $ja) * 100 / $q, 2),
                    'v_ipi_devol' => $vIpi / 100.0,
                ];
            }

            // PIS/COFINS: CST de ENTRADA. 50 = com crédito (a fração do que a venda pagou); 98 = outras
            // entradas, zerado.
            [$pisDet, $vPis] = $this->pisCofinsDeEntrada($this->grupo($imposto, 'PIS'), 'PIS', $parte, $comCredito);
            [$cofinsDet, $vCofins] = $this->pisCofinsDeEntrada($this->grupo($imposto, 'COFINS'), 'COFINS', $parte, $comCredito);

            $ibsPartes = IbsCbsDoItem::doXml($ibscbs, $parte);
            $vIbs = (int) round(($ibsPartes['v_uf'] + $ibsPartes['v_mun']) * 100);
            $vCbs = $parte($this->texto($ibscbs, 'vCBS'));

            // DIFAL da origem, pela mesma fração (alíquotas do XML em percentual; o `det` usa fração).
            $difal = null;
            $ufDest = $this->filho($imposto, 'ICMSUFDest');
            if ($ufDest !== null) {
                $difal = [
                    'vbc'       => $parte($this->texto($ufDest, 'vBCUFDest')) / 100.0,
                    'p_fcp'     => (float) $this->texto($ufDest, 'pFCPUFDest') / 100.0,
                    'v_fcp'     => $parte($this->texto($ufDest, 'vFCPUFDest')) / 100.0,
                    'p_interna' => (float) $this->texto($ufDest, 'pICMSUFDest') / 100.0,
                    'p_inter'   => (float) $this->texto($ufDest, 'pICMSInter') / 100.0,
                    'v_difal'   => $parte($this->texto($ufDest, 'vICMSUFDest')) / 100.0,
                ];
                $tot['v_fcp_uf_dest'] += (int) round($difal['v_fcp'] * 100);
                $tot['v_icms_uf_dest'] += (int) round($difal['v_difal'] * 100);
            }

            $vUn = (float) $this->texto($prod, 'vUnCom');
            $item = [
                'cprod'   => $this->texto($prod, 'cProd'),
                'gtin'    => $this->gtin($this->texto($prod, 'cEAN')),
                'xprod'   => $this->texto($prod, 'xProd'),
                'ncm'     => $this->texto($prod, 'NCM'),
                'cest'    => $this->texto($prod, 'CEST'),
                'cbenef'  => $this->texto($prod, 'cBenef'),
                'cfop'    => self::cfopEspelho($cfopOrigem),
                'ucm'     => $this->texto($prod, 'uCom') ?: 'UN',
                'qcom'    => $qAgora,
                'vuncom'  => $vUn,
                'vprod'   => $vProd / 100.0,
                'utrib'   => $this->texto($prod, 'uTrib') ?: 'UN',
                'qtrib'   => $qAgora,
                'vuntrib' => (float) ($this->texto($prod, 'vUnTrib') ?: $vUn),
                'dec_vun' => 10,
                'vdesc'   => $vDesc / 100.0,
                'vfrete'  => $vFrete / 100.0,
                'vseg'    => $vSeg / 100.0,
                'voutro'  => $vOutro / 100.0,
                'ind_tot' => 1,
                'icms'    => [
                    'cst_csosn' => $this->texto($icms, 'CST') ?: $this->texto($icms, 'CSOSN'),
                    'orig'      => (int) $this->texto($icms, 'orig'),
                    'modbc'     => (int) ($this->texto($icms, 'modBC') ?: 3),
                    'vbc'       => $vBcIcms / 100.0,
                    'picms'     => (float) $this->texto($icms, 'pICMS'),
                    'vicms'     => $vIcms / 100.0,
                    'st_total'  => $vSt / 100.0,
                    'xml'       => $camposIcms,
                ],
                'pis'     => $pisDet,
                'cofins'  => $cofinsDet,
                'ibscbs'  => [
                    'cst'          => $this->texto($ibscbs, 'CST') ?: null,
                    'c_class_trib' => $this->texto($ibscbs, 'cClassTrib') ?: null,
                    'vbc'          => $parte($this->texto($ibscbs, 'vBC')) / 100.0,
                    // O XML guarda percentual; o `det` guarda fração (adicionarItem × 100).
                    'aliquota_ibs' => ($ibsPartes['p_uf'] + $ibsPartes['p_mun']) * (1 - $ibsPartes['red']),
                    'aliquota_cbs' => $ibsPartes['p_cbs'] * (1 - $ibsPartes['red']),
                    'valor_ibs'    => $vIbs / 100.0,
                    'valor_cbs'    => $vCbs / 100.0,
                    'partes'       => $ibsPartes,
                ],
            ];
            if ($ipiDevol !== null) {
                $item['ipi_devol'] = $ipiDevol;
            }
            if ($difal !== null) {
                $item['difal'] = $difal;
            }
            if ($referencia === self::REFERENCIA_ITEM) {
                $item['dfe_referenciado'] = ['chave' => $chave, 'n_item' => $nItem];
            }
            $dets[] = array_filter($item, fn ($v) => $v !== '');
            $itens[$nItem] = $qAgora;

            foreach (['v_prod' => $vProd, 'v_desc' => $vDesc, 'v_frete' => $vFrete, 'v_seg' => $vSeg,
                'v_outro' => $vOutro, 'v_bc_icms' => $vBcIcms, 'v_icms' => $vIcms, 'v_bc_st' => $vBcSt,
                'v_st' => $vSt, 'v_fcp_st' => $vFcpSt, 'v_ipi_devol' => $vIpi, 'v_pis' => $vPis,
                'v_cofins' => $vCofins, 'v_ibs' => $vIbs, 'v_cbs' => $vCbs] as $k => $v) {
                $tot[$k] += $v;
            }
        }

        $faltando = array_diff(array_keys($quantidades), $achados);
        if ($faltando !== []) {
            throw new RuntimeException('Item(ns) ' . implode(', ', $faltando) . ' não existem na nota de origem.');
        }

        $total = array_map(fn (int $c) => $c / 100.0, $tot);
        // vNF do leiaute: produtos − desconto + ST + FCP-ST + frete + seguro + outras + IPI devolvido.
        $total['v_nf'] = ($tot['v_prod'] - $tot['v_desc'] + $tot['v_st'] + $tot['v_fcp_st'] + $tot['v_frete']
            + $tot['v_seg'] + $tot['v_outro'] + $tot['v_ipi_devol']) / 100.0;

        return [
            'dets'   => $dets,
            'total'  => $total,
            'dest'   => $this->dest($dom),
            'itens'  => $itens,
            'chave'  => $chave,
            'origem' => $this->dadosDaOrigem($dom, $chave, (string) $primeiroCfop),
        ];
    }

    /**
     * PIS ou COFINS da devolução, com CST de entrada. Devolve [det, centavos do valor].
     *
     * @param  callable(string):int  $parte
     * @return array{0:array<string,mixed>, 1:int}
     */
    private function pisCofinsDeEntrada(?DOMElement $grupo, string $tributo, callable $parte, bool $comCredito): array
    {
        $chaveP = $tributo === 'PIS' ? 'ppis' : 'pcofins';
        $chaveV = $tributo === 'PIS' ? 'vpis' : 'vcofins';
        $valor = $parte($this->texto($grupo, 'v' . $tributo));
        if ($comCredito && $valor > 0) {
            return [[
                'cst'   => '50',
                'vbc'   => $parte($this->texto($grupo, 'vBC')) / 100.0,
                $chaveP => (float) $this->texto($grupo, 'p' . $tributo),
                $chaveV => $valor / 100.0,
            ], $valor];
        }

        return [['cst' => '98', 'vbc' => 0.0, $chaveP => 0.0, $chaveV => 0.0], 0];
    }

    /**
     * Texto complementar da NF-e de devolução. Cita a nota de origem com número, série, data e valor
     * (RICMS/SC Anexo 6, art. 74: condição do crédito) e a ocorrência. Na devolução de NFC-e, traz quem
     * devolve e o espaço para a assinatura com RG e CPF (COPAT 91/2018): a pessoa assina o DANFE.
     *
     * @param array<string,mixed> $origem
     * @param array<string,mixed> $dest
     * @param array{ocorrencia_numero?:string, inf_cpl_extra?:string} $contexto
     */
    public function textoComplementar(array $origem, array $dest, array $contexto = []): string
    {
        $doc = $origem['modelo'] === '65' ? 'NFC-e' : 'NF-e';
        $partes = [];
        $partes[] = 'Devolucao de venda'
            . (isset($contexto['ocorrencia_numero']) ? " (ocorrencia {$contexto['ocorrencia_numero']})" : '')
            . " referente a {$doc} {$origem['numero']} serie {$origem['serie']}"
            . ($origem['data'] !== '' ? " de {$origem['data']}" : '')
            . ', valor ' . number_format((float) $origem['valor'], 2, ',', '.')
            . ", chave {$origem['chave']}.";
        if ($origem['modelo'] === '65') {
            $documento = (string) ($dest['cpf'] ?? $dest['cnpj'] ?? '');
            $endereco = trim(implode(', ', array_filter([
                $dest['logradouro'] ?? '', $dest['numero'] ?? '', $dest['bairro'] ?? '', $dest['municipio'] ?? '', $dest['uf'] ?? '',
            ])));
            $partes[] = "Mercadoria devolvida por {$dest['nome']}, CPF/CNPJ {$documento}, {$endereco}.";
            $partes[] = 'Assinatura de quem devolve: ______________________ RG/orgao: ______________ CPF: ______________';
        }
        if (! empty($contexto['inf_cpl_extra'])) {
            $partes[] = (string) $contexto['inf_cpl_extra'];
        }

        return self::semAcento(implode(' ', $partes));
    }

    // ── Peças internas ──────────────────────────────────────────────────────────────────────────

    private static function modoReferencia(): string
    {
        return config('fiscal.devolucao_referencia') === self::REFERENCIA_CABECALHO
            ? self::REFERENCIA_CABECALHO
            : self::REFERENCIA_ITEM;
    }

    private function origemAutorizada(int $businessId, int $origemEmissaoId): NfeEmissao
    {
        // Tier 0: a origem só é achada dentro da empresa.
        $origem = NfeEmissao::where('business_id', $businessId)->where('id', $origemEmissaoId)->first();
        if (! $origem) {
            throw new RuntimeException("Nota {$origemEmissaoId} não encontrada nesta empresa.");
        }
        if ($origem->status !== 'autorizada' || strlen((string) $origem->chave_44) !== 44 || empty($origem->xml_path)) {
            throw new RuntimeException("Só se devolve nota autorizada com XML guardado (nota {$origem->numero}: {$origem->status}).");
        }

        return $origem;
    }

    private function xmlDa(NfeEmissao $origem): string
    {
        $xml = ArquivoFiscal::ler((string) $origem->xml_path);
        if ($xml === null || $xml === '') {
            throw new RuntimeException("XML da nota {$origem->numero} não foi encontrado em {$origem->xml_path}.");
        }

        return $xml;
    }

    /**
     * A nota de venda (não de devolução) da venda, num dos modelos aceitos. Uma só, autorizada,
     * sem separação mercadoria/serviço.
     *
     * @param list<string> $modelos
     */
    private function origemDaVenda(int $businessId, int $vendaId, array $modelos): NfeEmissao
    {
        $notas = $this->notasDeVenda($businessId, $vendaId);

        $autorizadas = $notas->filter(fn (NfeEmissao $e) => $e->status === 'autorizada' && in_array((string) $e->modelo, $modelos, true))->values();
        if ($autorizadas->isEmpty()) {
            if ($notas->contains(fn (NfeEmissao $e) => $e->status === 'cancelada')) {
                throw new RuntimeException('A nota da venda está cancelada: não cabe NF-e de devolução.');
            }
            if ($notas->contains(fn (NfeEmissao $e) => $e->status === 'contingencia')) {
                throw new RuntimeException('A nota da venda ainda está em contingência: emita a devolução depois que ela for autorizada.');
            }
            if ($notas->contains(fn (NfeEmissao $e) => $e->status === 'autorizada' && (string) $e->modelo === '65')) {
                throw new RuntimeException('A venda saiu com NFC-e: a devolução de NFC-e ainda não está ligada para esta empresa.');
            }

            throw new RuntimeException('A venda não tem NF-e (modelo 55) autorizada — não há nota a devolver.');
        }
        if ($autorizadas->count() > 1) {
            throw new RuntimeException('A venda tem mais de uma nota autorizada — emita a devolução pela tela do Fiscal, nota a nota.');
        }
        /** @var NfeEmissao $origem */
        $origem = $autorizadas->first();
        if (isset(((array) ($origem->metadata ?? []))['separacao'])) {
            throw new RuntimeException('A NF-e desta venda saiu separada (mercadoria e serviço) — emita a devolução pela tela do Fiscal.');
        }

        return $origem;
    }

    /**
     * As notas de VENDA (55/65) da venda: sem as de devolução nem as Notas de Crédito.
     *
     * @return \Illuminate\Support\Collection<int, NfeEmissao>
     */
    private function notasDeVenda(int $businessId, int $vendaId)
    {
        return NfeEmissao::where('business_id', $businessId)
            ->where('transaction_id', $vendaId)
            ->whereIn('modelo', ['55', '65'])
            ->get()
            ->filter(function (NfeEmissao $e) {
                $meta = (array) ($e->metadata ?? []);

                return ! isset($meta['devolucao']) && ! isset($meta['nota_credito']);
            })
            ->values();
    }

    /** @return \Illuminate\Support\Collection<int, NfeEmissao> */
    private function devolucoesDaOrigem(int $businessId, int $origemEmissaoId)
    {
        return NfeEmissao::where('business_id', $businessId)
            ->where('metadata->devolucao->origem_id', $origemEmissaoId)
            ->whereIn('status', self::STATUS_QUE_CONSOMEM_SALDO)
            ->get(['id', 'metadata']);
    }

    /**
     * O nItem da nota de cada linha da venda (sell_line_id => nItem), provado pelo XML: a nota não
     * guarda `sell_line_id`, então a ordem é refeita como o emissor faz e conferida contra cProd e
     * qCom.
     *
     * @param  list<array<string,mixed>> $linhas
     * @return array<int,int>
     */
    private function itemDeCadaLinha(string $xmlOrigem, array $linhas): array
    {
        $dom = new DOMDocument();
        if (! @$dom->loadXML($xmlOrigem)) {
            throw new RuntimeException('XML da nota de origem ilegível.');
        }

        $dets = [];
        foreach ($dom->getElementsByTagName('det') as $det) {
            /** @var DOMElement $det */
            $prod = $this->filho($det, 'prod');
            $dets[(int) $det->getAttribute('nItem')] = [
                'cprod' => $this->texto($prod, 'cProd'),
                'qcom'  => self::q4((float) $this->texto($prod, 'qCom')),
            ];
        }
        ksort($dets);

        if (count($dets) !== count($linhas) || array_keys($dets) !== range(1, count($linhas))) {
            throw new RuntimeException('Os itens da nota não batem com as linhas da venda — emita a devolução pela tela do Fiscal.');
        }

        $porLinha = [];
        foreach ($linhas as $i => $linha) {
            $nItem = $i + 1;
            $cprod = substr((string) ($linha['cprod'] ?? ''), 0, 60);
            if ($dets[$nItem]['cprod'] !== $cprod || $dets[$nItem]['qcom'] !== self::q4((float) ($linha['quantidade'] ?? 0))) {
                throw new RuntimeException("O item {$nItem} da nota não é a linha {$nItem} da venda (produto ou quantidade mudou depois da nota) — emita a devolução pela tela do Fiscal.");
            }
            $porLinha[(int) ($linha['sell_line_id'] ?? 0)] = $nItem;
        }

        return $porLinha;
    }

    /**
     * Quem emite a devolução: o MESMO estabelecimento que vendeu (COPAT 83/2025). Nota de filial com
     * emissor próprio sai pela filial (CNPJ, IE, endereço e série dela); sem isso, pela empresa.
     * Recusa quando o CNPJ que emitiria não é o CNPJ que emitiu a nota de origem.
     *
     * @return array<string,mixed> chaves `emit`, `serie` e `location_id` do dadosNfe (vazio = a empresa)
     */
    private function emitenteDaOrigem(int $businessId, NfeEmissao $origem, string $cnpjDaOrigem): array
    {
        $business = DB::table('business')->where('id', $businessId)->first();
        if ($business === null) {
            throw new RuntimeException("Empresa {$businessId} não encontrada.");
        }
        $local = $origem->getAttribute('location_id');
        $locationId = $local !== null ? (int) $local : null;
        $emitente = $this->nfeService->resolverEmitente($business, $locationId, '55');

        $cnpjAgora = (string) preg_replace('/\D/', '', (string) ($emitente['emit']['cnpj'] ?? $business->cnpj ?? ''));
        // A coluna business.cnpj nasce preenchida só com zeros (o padrão da migration): isso é "não cadastrado", não um
        // CNPJ diferente (a emissão recusa a empresa sem CNPJ por conta própria).
        if (trim($cnpjAgora, '0') === '') {
            $cnpjAgora = '';
        }
        if ($cnpjAgora !== '' &&$cnpjDaOrigem !== '' && $cnpjAgora !== $cnpjDaOrigem) {
            throw new RuntimeException("A nota de origem foi emitida pelo CNPJ {$cnpjDaOrigem} e a devolução sairia pelo {$cnpjAgora}: só o mesmo estabelecimento que vendeu recebe a devolução.");
        }

        $dados = [];
        if ($emitente['emit'] !== []) {
            $dados['emit'] = $emitente['emit'];
        }
        if ($emitente['serie'] !== null) {
            $dados['serie'] = $emitente['serie'];
        }
        if ($emitente['location_id'] !== null) {
            $dados['location_id'] = $emitente['location_id'];
        }

        return $dados;
    }

    /** @param array<string,mixed> $emit emitente do local; vazio = o da empresa */
    private function crtDeHoje(int $businessId, array $emit): int
    {
        $business = DB::table('business')->where('id', $businessId)->first();

        return $business === null ? 0 : $this->nfeService->crtDaNota($business, $emit);
    }

    /**
     * Cliente da venda como destinatário da NF-e de devolução de NFC-e. Exige CPF/CNPJ e endereço:
     * a NF-e 55 não aceita consumidor não identificado.
     *
     * @return array<string,mixed>
     */
    private function destinatarioDaVenda(int $businessId, int $vendaId, string $ufEmitente): array
    {
        $contato = DB::table('transactions as t')
            ->join('contacts as c', function ($j) use ($businessId) {
                $j->on('c.id', '=', 't.contact_id')->where('c.business_id', $businessId);
            })
            ->where('t.business_id', $businessId)
            ->where('t.id', $vendaId)
            ->first(['c.*']);
        if ($contato === null) {
            throw new RuntimeException('A venda não tem cliente: a NF-e de devolução de NFC-e precisa de CPF, nome e endereço de quem devolve.');
        }
        if (EnderecoDoContato::rua($contato) === '' || trim((string) ($contato->city ?? '')) === '') {
            throw new RuntimeException('Cadastre o endereço do cliente (rua e cidade): a NF-e de devolução de NFC-e exige o endereço de quem devolve.');
        }
        $dest = $this->nfeService->destinatarioDoContato($contato, $ufEmitente);
        if ($dest === null) {
            throw new RuntimeException('Cadastre o CPF ou CNPJ do cliente: a NF-e de devolução de NFC-e precisa do documento de quem devolve.');
        }
        // Consumidor de NFC-e: não contribuinte (RICMS/SC: indIEDest 9).
        $dest['ind_ie_dest'] = $dest['ind_ie_dest'] === '1' ? '1' : '9';

        return $dest;
    }

    /**
     * Avisos que não bloqueiam: nota da venda ainda dentro do prazo de cancelamento (o certo é
     * cancelar, se a mercadoria não saiu) e devolução depois do prazo de desistência.
     *
     * @return list<string>
     */
    private function avisosDaOrigem(NfeEmissao $origem): array
    {
        $avisos = [];
        $emitida = $origem->emitido_em ?? $origem->created_at;
        if ($emitida === null) {
            return $avisos;
        }
        $emitida = Carbon::parse($emitida);
        $horas = self::HORAS_PARA_CANCELAR[(string) $origem->modelo] ?? 24;
        if ($emitida->diffInMinutes(now(), true) < $horas * 60) {
            $prazo = $horas >= 1 ? "{$horas} h" : (int) ($horas * 60) . ' min';
            $avisos[] = "A nota da venda foi autorizada há menos de {$prazo}. Se a mercadoria não saiu, cancele a nota da venda no Fiscal em vez de emitir a devolução.";
        }
        if ($emitida->diffInDays(now(), true) > self::DIAS_DESISTENCIA) {
            $avisos[] = 'A venda tem mais de ' . self::DIAS_DESISTENCIA . ' dias: fora do prazo de desistência. Confira se é troca em garantia.';
        }

        return $avisos;
    }

    /**
     * Dados da nota de origem para o texto complementar e as travas.
     *
     * @return array{modelo:string, numero:string, serie:string, data:string, valor:float, chave:string, cnpj_emit:string, id_dest:int}
     */
    private function dadosDaOrigem(DOMDocument $dom, string $chave, string $cfop): array
    {
        $ide = $dom->getElementsByTagName('ide')->item(0);
        $ide = $ide instanceof DOMElement ? $ide : null;
        $emit = $dom->getElementsByTagName('emit')->item(0);
        $emit = $emit instanceof DOMElement ? $emit : null;
        $icmsTot = $dom->getElementsByTagName('ICMSTot')->item(0);
        $icmsTot = $icmsTot instanceof DOMElement ? $icmsTot : null;

        $dhEmi = $this->texto($ide, 'dhEmi');
        $data = '';
        if ($dhEmi !== '') {
            try {
                $data = Carbon::parse($dhEmi)->format('d/m/Y');
            } catch (\Throwable) {
                $data = '';
            }
        }

        return [
            'modelo'    => $this->texto($ide, 'mod') ?: '55',
            'numero'    => $this->texto($ide, 'nNF'),
            'serie'     => $this->texto($ide, 'serie'),
            'data'      => $data,
            'valor'     => (float) $this->texto($icmsTot, 'vNF'),
            'chave'     => $chave,
            'cnpj_emit' => (string) preg_replace('/\D/', '', $this->texto($emit, 'CNPJ')),
            'id_dest'   => ['5' => 1, '6' => 2, '7' => 3][$cfop[0] ?? '5'] ?? 1,
        ];
    }

    private function ufDoEmitente(string $xml): string
    {
        $dom = new DOMDocument();
        if (! @$dom->loadXML($xml)) {
            return '';
        }
        $emit = $dom->getElementsByTagName('enderEmit')->item(0);

        return $emit instanceof DOMElement ? $this->texto($emit, 'UF') : '';
    }

    /** Destinatário da origem no formato do `dadosNfe['dest']`. */
    private function dest(DOMDocument $dom): array
    {
        $dest = $dom->getElementsByTagName('dest')->item(0);
        if (! $dest instanceof DOMElement) {
            return [];
        }
        $end = $this->filho($dest, 'enderDest');
        $out = [
            'cnpj'          => $this->texto($dest, 'CNPJ'),
            'cpf'           => $this->texto($dest, 'CPF'),
            'nome'          => $this->texto($dest, 'xNome'),
            'ind_ie_dest'   => $this->texto($dest, 'indIEDest') ?: '9',
            'ie'            => $this->texto($dest, 'IE'),
            'email'         => $this->texto($dest, 'email'),
            'logradouro'    => $this->texto($end, 'xLgr'),
            'numero'        => $this->texto($end, 'nro'),
            'bairro'        => $this->texto($end, 'xBairro'),
            'cod_municipio' => $this->texto($end, 'cMun'),
            'municipio'     => $this->texto($end, 'xMun'),
            'uf'            => $this->texto($end, 'UF'),
            'cep'           => $this->texto($end, 'CEP'),
        ];

        return array_filter($out, fn ($v) => $v !== '');
    }
}
