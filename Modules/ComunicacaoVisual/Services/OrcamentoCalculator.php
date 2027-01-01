<?php

namespace Modules\ComunicacaoVisual\Services;

use App\Util\OtelHelper;
use App\Support\Privacy\PiiRedactor; // Wave 26 D7.a — redacta texto livre observacoes antes de log/span (PII-LGPD.md §2)
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\ComunicacaoVisual\Entities\Material;

/**
 * OrcamentoCalculator — cálculo authoritative server-side de orçamentos de comunicação visual.
 *
 * US-COMVIS-001: O backend é a fonte de verdade. Valores calculados pelo frontend
 * (area_m2, subtotal, total) são SEMPRE descartados e recalculados aqui.
 *
 * Fórmulas canônicas:
 *   area_m2  = largura_m × altura_m × quantidade  (round 3 casas PHP_ROUND_HALF_UP)
 *   area_cobrada_m2 = max(largura × altura, material.minimo_m2) × (1 + material.perda_pct/100) × quantidade
 *                     (= area_m2 sem mínimo aplicado e sem perda)
 *   emenda (linha junto dos acabamentos) = (N − 1) × maior lado × material.preco_solda_m × quantidade,
 *                     N = ⌈menor lado ÷ material.largura_bobina_m⌉, só quando o menor lado passa da bobina
 *   subtotal_item = area_cobrada_m2 × preco_unitario_m2   (round 2 casas PHP_ROUND_HALF_UP)
 *   subtotal = SUM(item.subtotal)
 *   acabamentos = SUM(item.valor_acabamentos)   (ver acabamentosDoItem)
 *   total    = subtotal - desconto + extras + acabamentos + custo_instalacao + custo_entrega   (nunca abaixo de zero: recusa)
 *
 * Resolução de preço:
 *   1. input.preco_unitario_m2 (override do operador)
 *   2. material->preco_venda_m2 (catálogo — se material_id passado)
 *   3. throw InvalidArgumentException (sem preço disponível)
 *
 * Multi-tenant Tier 0 ([ADR 0093](memory/decisions/0093-multi-tenant-isolation-tier-0.md)):
 * lookup de Material via Model com global scope ativo (filtra business_id da sessão).
 *
 * @see memory/requisitos/ComunicacaoVisual/SPEC.md US-COMVIS-001
 * @see memory/decisions/0121-oimpresso-modular-especializado-por-vertical.md
 */
class OrcamentoCalculator
{
    /**
     * Calcula orçamento completo a partir do payload validado.
     *
     * @param  array{
     *   data_emissao: string,
     *   data_validade?: string|null,
     *   contato_id?: int|null,
     *   vendedor_id?: int|null,
     *   desconto?: float,
     *   extras?: float,
     *   custo_instalacao?: float,
     *   custo_entrega?: float,
     *   observacoes?: string|null,
     *   itens: array<int, array{
     *     material_id?: int|null,
     *     descricao: string,
     *     largura_m: float,
     *     altura_m: float,
     *     quantidade: int,
     *     preco_unitario_m2?: float|null,
     *     observacoes?: string|null,
     *   }>
     * } $payload
     * @return array Resultado authoritative com todos os campos calculados
     * @throws InvalidArgumentException Se validação de negócio falhar
     */
    public function calcular(array $payload, ?int $businessId = null): array
    {
        // Wave 26 D7.a — observacoes é texto livre potencialmente PII (nome/telefone cliente
        // digitado pelo vendedor). Redactamos ANTES de qualquer span/log/audit pra evitar
        // vazamento de PII em telemetria. Persistência em DB mantém valor original (RTBF
        // anonimiza depois via retention.php right_to_be_forgotten).
        $observacoesBruto = (string) ($payload['observacoes'] ?? '');
        $observacoesRedacted = $observacoesBruto === ''
            ? ''
            : app(PiiRedactor::class)->redact($observacoesBruto);

        $businessId ??= session('user.business_id') ?? session('business.id');
        $businessId = $businessId === null ? null : (int) $businessId;

        return OtelHelper::spanBiz('comvis.orcamento.calcular', function () use ($payload, $businessId) {
            return $this->calcularInterno($payload, $businessId);
        }, [
            'itens_count'        => count($payload['itens'] ?? []),
            'observacoes_redact' => $observacoesRedacted, // log sem PII
        ]);
    }

    /**
     * Implementação interna de calcular — envolvida pelo span OTel acima (D9 observability).
     */
    private function calcularInterno(array $payload, ?int $businessId): array
    {
        // Campos de cabeçalho com defaults seguros
        $desconto         = round((float) ($payload['desconto']          ?? 0), 2, PHP_ROUND_HALF_UP);
        $extras           = round((float) ($payload['extras']            ?? 0), 2, PHP_ROUND_HALF_UP);
        $custoInstalacao  = round((float) ($payload['custo_instalacao']  ?? 0), 2, PHP_ROUND_HALF_UP);
        $custoEntrega     = round((float) ($payload['custo_entrega']     ?? 0), 2, PHP_ROUND_HALF_UP);

        $itensCalculados  = [];
        $subtotalGeral    = 0.0;
        $acabamentosGeral = 0.0;

        // US-COMVIS-032: null = função desligada, e a conta é a de sempre.
        $regras = RegrasDePreco::daEmpresa($businessId);
        $contatoId = isset($payload['contato_id']) ? (int) $payload['contato_id'] : null;
        $urgenciaId = $regras !== null && ! empty($payload['regra_urgencia_id']) ? (int) $payload['regra_urgencia_id'] : null;
        foreach ($payload['itens'] as $indice => $item) {
            $itensCalculados[] = $calculado = $this->calcularItem($item, $indice, $businessId, $regras, $contatoId, $urgenciaId);
            $subtotalGeral    += $calculado['subtotal'];
            $acabamentosGeral += $calculado['valor_acabamentos'];
        }
        $complemento = $regras?->complemento(round($subtotalGeral + $acabamentosGeral, 2, PHP_ROUND_HALF_UP));
        if ($complemento !== null) {
            $itensCalculados[0]['acabamentos'][] = $complemento;
            $itensCalculados[0]['valor_acabamentos'] = round($itensCalculados[0]['valor_acabamentos'] + $complemento['valor'], 2, PHP_ROUND_HALF_UP);
            $acabamentosGeral += $complemento['valor'];
        }
        $instalacao = $regras !== null && ! empty($payload['instalacao']) ? $regras->instalacao($payload['instalacao']) : null;
        if ($instalacao !== null) {
            $custoInstalacao = $instalacao['total']; // os componentes mandam no valor digitado
        }

        $subtotalGeral    = round($subtotalGeral, 2, PHP_ROUND_HALF_UP);
        $acabamentosGeral = round($acabamentosGeral, 2, PHP_ROUND_HALF_UP);
        $total            = round(
            $subtotalGeral - $desconto + $extras + $acabamentosGeral + $custoInstalacao + $custoEntrega,
            2,
            PHP_ROUND_HALF_UP
        );
        // Desconto (ou ajuste negativo) maior que o pedido deixaria o cliente com valor a receber: recusado em todo caminho.
        if ($total < 0) {
            throw new InvalidArgumentException('O desconto ficou maior que o orçamento, em R$ '.number_format(-$total, 2, ',', '.').'. Diminua o desconto.');
        }

        return [
            'data_emissao'    => $payload['data_emissao'],
            'data_validade'   => $payload['data_validade']    ?? null,
            // CR-EXT-08: prazo prometido ao cliente. Só passa adiante; não entra em nenhuma conta.
            // Fora do array shape do @param de propósito: o shape entra no texto de um erro que o
            // baseline do PHPStan já conhece ("Offset 'itens' ... always exists"); mexer nele
            // muda a mensagem e o ratchet o lê como erro novo.
            'data_prazo'      => $payload['data_prazo']       ?? null,
            'contato_id'      => $payload['contato_id']       ?? null,
            'vendedor_id'     => $payload['vendedor_id']      ?? null,
            'observacoes'     => $payload['observacoes']      ?? null,
            'subtotal'        => $subtotalGeral,
            'desconto'        => $desconto,
            'extras'          => $extras,
            'acabamentos'     => $acabamentosGeral,
            'custo_instalacao' => $custoInstalacao,
            'custo_entrega'   => $custoEntrega,
            'total'           => $total,
            'itens'           => $itensCalculados,
        ] + (array_key_exists('por_conta_cliente', $payload) ? ['por_conta_cliente' => $payload['por_conta_cliente']] : []) + ($regras === null ? [] : [
            'regra_urgencia_id' => $urgenciaId,
            'instalacao'        => $instalacao,
            'margem_minima'     => $regras->margemMinima(),
            'avisos'            => array_values(array_filter(array_map(
                fn (array $i) => RegrasDePreco::aviso((string) $i['descricao'], $i['largura_m'], $i['altura_m']), $itensCalculados))),
        ]);
    }

    /**
     * Calcula um item individual: area_m2 + preço resolvido + subtotal.
     *
     * @param  array  $item    Dados brutos do item
     * @param  int    $indice  Posição no array (para mensagem de erro)
     * @return array  Item com area_m2, preco_unitario_m2 e subtotal calculados
     * @throws InvalidArgumentException Se dimensão inválida ou preço não resolvível
     */
    private function calcularItem(array $item, int $indice, ?int $businessId, ?RegrasDePreco $regrasDePreco = null, ?int $contatoId = null, ?int $urgenciaId = null): array
    {
        $largura  = (float) ($item['largura_m'] ?? 0);
        $altura   = (float) ($item['altura_m']  ?? 0);
        $qtd      = (int)   ($item['quantidade'] ?? 1);

        // Validações de negócio (devem ser reforçadas pela Form Request antes, mas
        // o Service é authoritative e valida de novo por segurança)
        if ($largura <= 0) {
            throw new InvalidArgumentException(
                "Item #{$indice}: largura_m deve ser maior que zero (recebido: {$largura})."
            );
        }
        if ($altura <= 0) {
            throw new InvalidArgumentException(
                "Item #{$indice}: altura_m deve ser maior que zero (recebido: {$altura})."
            );
        }
        if ($qtd < 1) {
            throw new InvalidArgumentException(
                "Item #{$indice}: quantidade deve ser pelo menos 1 (recebido: {$qtd})."
            );
        }

        // area_m2 = largura × altura × quantidade (3 casas decimais)
        $areaMeta = self::meioParaCima($largura * $altura * $qtd, 3);

        // Resolução de preco_unitario_m2: input override > material > throw
        // US-COMVIS-032: `preco_automatico` = ninguém digitou o preço; valem contrato, faixa e tabela.
        $automatico = $regrasDePreco !== null && ! empty($item['preco_automatico']) && ! empty($item['material_id']);
        if ($automatico) {
            unset($item['preco_unitario_m2']);
        }
        $doCliente = $regrasDePreco !== null && ! empty($item['material_do_cliente']) && ! empty($item['material_id']);
        // US-COMVIS-066: letra caixa e parte de veículo têm preço por peça, sem m².
        $porPeca = $regrasDePreco !== null && ! empty($item['regra_peca_id']) ? $regrasDePreco->porPeca($indice, (int) $item['regra_peca_id'], $altura, $qtd) : null;
        $precoUnitario = $porPeca !== null ? 0.0 : ($doCliente ? $this->precoDeAplicacao($item, $indice, $businessId) : $this->resolverPreco($item, $indice));
        $daRegra = $porPeca ?? ($automatico && ! $doCliente
            ? $regrasDePreco->preco((int) $item['material_id'], $contatoId, $areaMeta, $qtd, $precoUnitario) : null);
        $precoUnitario = $daRegra['preco'] ?? $precoUnitario;

        // US-COMVIS-001: mínimo cobrado POR PEÇA (`comvis_materiais.minimo_m2`). A peça menor que o
        // mínimo é cobrada pelo mínimo; `area_m2` segue sendo a área física (base do custo).
        // Sem mínimo, ou peça já maior, a área cobrada é a própria `area_m2`.
        // Perda % do material ([W] 2026-10-26) soma na área cobrada da peça, depois do mínimo:
        //   peça cobrada = max(L × A, mínimo) × (1 + perda/100)
        // Sem mínimo aplicado e sem perda, a área cobrada é a própria `area_m2` (orçamento antigo igual).
        $regras = $this->regrasDoMaterial($businessId, $item);
        $minimo = $regras['minimo_m2'];
        $perda = $regras['perda_pct'];
        $peca = ($minimo !== null && $largura * $altura < $minimo) ? $minimo : null;
        $areaCobrada = ($peca === null && $perda === null)
            ? $areaMeta
            : self::comPerda($peca ?? $largura * $altura, $perda, $qtd);

        // Material vendido em chapa cobra as chapas inteiras que a peça gasta (US-COMVIS-032); o cliente que traz o
        // material paga a área da peça, sem mínimo, perda nem chapa.
        $chapas = $regrasDePreco !== null && $porPeca === null && ! $doCliente && $regras['chapa_l'] !== null && $regras['chapa_a'] !== null
            ? RegrasDePreco::chapas($largura, $altura, $qtd, $regras['chapa_l'], $regras['chapa_a']) : null;
        if ($chapas !== null) {
            $areaCobrada = round($chapas * $regras['chapa_l'] * $regras['chapa_a'], 3, PHP_ROUND_HALF_UP);
        } elseif ($doCliente || $porPeca !== null) {
            $areaCobrada = $areaMeta;
        }

        // subtotal = area_cobrada_m2 × preco_unitario_m2 (2 casas decimais)
        $subtotalItem = self::meioParaCima($areaCobrada * $precoUnitario, 2);
        if (($daRegra['subtotal'] ?? null) !== null) { // preço por peça: o do m² fica só como referência
            $subtotalItem = $daRegra['subtotal'];
            $precoUnitario = round($subtotalItem / $areaCobrada, 2, PHP_ROUND_HALF_UP);
        }

        $acabamentos = $this->acabamentosDoItem($businessId, $item, $indice, $largura, $altura, $qtd, $areaMeta);
        $emenda = $doCliente || $porPeca !== null ? null : $this->emendaDoItem($regras, $largura, $altura, $qtd);
        if ($emenda !== null) {
            $acabamentos[] = $emenda;
        }
        if ($regrasDePreco !== null) {
            $escolhidas = array_map('intval', is_array($item['regras'] ?? null) ? $item['regras'] : []);
            $acabamentos = array_merge($acabamentos, $regrasDePreco->linhasDaPeca($indice, isset($item['material_id']) ? (int) $item['material_id'] : null, $escolhidas, $areaMeta, $subtotalItem, $largura, $altura, $qtd));
            $urgencia = $regrasDePreco->urgencia($urgenciaId, round($subtotalItem + array_sum(array_column($acabamentos, 'valor')), 2, PHP_ROUND_HALF_UP));
            if ($urgencia !== null) {
                $acabamentos[] = $urgencia;
            }
        }
        $valorAcabamentos = round(array_sum(array_column($acabamentos, 'valor')), 2, PHP_ROUND_HALF_UP);

        return [
            'material_id'      => $item['material_id']  ?? null,
            'descricao'        => $item['descricao'],
            'largura_m'        => $largura,
            'altura_m'         => $altura,
            'quantidade'       => $qtd,
            'observacoes'      => $item['observacoes']  ?? null,
            'area_m2'          => $areaMeta,
            'minimo_m2'        => $minimo,
            'perda_pct'        => $perda,
            'area_cobrada_m2'  => $areaCobrada,
            'preco_unitario_m2' => $precoUnitario,
            'subtotal'         => $subtotalItem,
            // US-COMVIS-001: acabamentos do item, fora do `subtotal` (que é o material) e somados
            // no total do orçamento pelo campo `acabamentos` do cabeçalho.
            'acabamentos'      => $acabamentos,
            'valor_acabamentos' => $valorAcabamentos,
            // UC-FLX-33: só repassados para o custo previsto (OrcamentoGravador). Não entram no
            // preço, no subtotal nem no total do cliente.
            'posto_id'         => isset($item['posto_id']) ? (int) $item['posto_id'] : null,
            'horas_maquina'    => isset($item['horas_maquina']) ? round((float) $item['horas_maquina'], 2, PHP_ROUND_HALF_UP) : null,
        ] + (empty($item['medida_estimada']) ? [] : ['medida_estimada' => true]) + ($regrasDePreco === null ? [] : [
            'preco_origem'        => $daRegra['origem'] ?? ($automatico ? 'tabela' : 'manual'),
            'regra_do_preco'      => $daRegra['regra'] ?? null,
            'material_do_cliente' => $doCliente,
            'regra_peca_id'       => $porPeca === null ? null : (int) $item['regra_peca_id'],
            'custo_da_peca'       => $porPeca['custo'] ?? null, // só para o custo previsto; não vai para a tela
            'chapas'              => $chapas,
            'sobra_m2'            => $chapas === null ? null : round($areaCobrada - $areaMeta, 3, PHP_ROUND_HALF_UP),
        ]);
    }

    /**
     * Meio para cima, como a tela da venda (UC-V464). O PHP 8.4 não corrige mais o resto do ponto flutuante: 29 × 3,55 × 4,35
     * chega como 447,83249999999998 e sairia 447,832. Arredondar antes em 6 casas devolve o meio exato: 447,833.
     */
    private static function meioParaCima(float $valor, int $casas): float
    {
        return round(round($valor, 6), $casas, PHP_ROUND_HALF_UP);
    }

    private static function comPerda(float $m2DaPeca, ?float $perda, int $qtd): float
    {
        return round($m2DaPeca * (1 + ($perda ?? 0) / 100) * $qtd, 3, PHP_ROUND_HALF_UP);
    }

    /**
     * m² de material que o orçamento contou para a peça já gravada (UC-CVBXA-04 e 05): as chapas inteiras, ou a área
     * com a perda. Vale a área cobrada que ficou no item, e não o cadastro de hoje. A exceção é a peça menor que o
     * mínimo: o mínimo é só preço, não gasta material, e o item não guarda a perda separada dele; aí a perda vem do
     * cadastro, sem passar do que foi cobrado.
     *
     * `$deRetalho` unidades não gastam material novo: contam-se as chapas das que restam, se a chapa do cadastro ainda é a
     * orçada; senão, a parte delas no que foi contado.
     *
     * @param  \stdClass  $peca  material_id, largura_m, altura_m, quantidade, area_m2, area_cobrada_m2 e chapas
     */
    public function consumoDaPeca(int $businessId, \stdClass $peca, int $deRetalho = 0): float
    {
        $area = (float) $peca->area_m2;
        $cobrada = (float) ($peca->area_cobrada_m2 ?? $area);
        if ($deRetalho > 0) {
            $qtd = (int) $peca->quantidade;
            $restam = max(0, $qtd - $deRetalho);
            $r = $peca->chapas === null || $restam === 0 ? null : $this->regrasDoMaterial($businessId, ['material_id' => $peca->material_id]);
            if ($r !== null && $r['chapa_l'] !== null && $r['chapa_a'] !== null && abs((int) $peca->chapas * $r['chapa_l'] * $r['chapa_a'] - $cobrada) < 0.001) {
                return min($cobrada, RegrasDePreco::chapas((float) $peca->largura_m, (float) $peca->altura_m, $restam, $r['chapa_l'], $r['chapa_a']) * $r['chapa_l'] * $r['chapa_a']);
            }

            return $qtd > 0 ? $this->consumoDaPeca($businessId, $peca) * $restam / $qtd : 0.0;
        }
        if ($peca->chapas !== null || $cobrada <= $area) {
            return max($cobrada, $area);
        }
        $regras = $this->regrasDoMaterial($businessId, ['material_id' => $peca->material_id]);
        $uma = (float) $peca->largura_m * (float) $peca->altura_m;

        return $regras['minimo_m2'] === null || $uma >= $regras['minimo_m2'] ? $cobrada
            : min($cobrada, self::comPerda($uma, $regras['perda_pct'], (int) $peca->quantidade));
    }

    /**
     * Resolve preco_unitario_m2 com prioridade:
     *   1. input override (preco_unitario_m2 passado no payload)
     *   2. material->preco_venda_m2 (se material_id válido)
     *   3. throw — sem preço disponível
     *
     * Multi-tenant Tier 0: Material::find() usa global scope, filtrando business_id da sessão.
     *
     * @throws InvalidArgumentException
     */
    private function resolverPreco(array $item, int $indice): float
    {
        // Prioridade 1: override explícito do operador
        if (isset($item['preco_unitario_m2']) && $item['preco_unitario_m2'] !== null) {
            $preco = (float) $item['preco_unitario_m2'];
            if ($preco <= 0) {
                throw new InvalidArgumentException(
                    "Item #{$indice}: preco_unitario_m2 deve ser positivo (recebido: {$preco})."
                );
            }
            return round($preco, 2, PHP_ROUND_HALF_UP);
        }

        // Prioridade 2: busca no catálogo de materiais (multi-tenant via global scope)
        if (! empty($item['material_id'])) {
            $material = Material::find((int) $item['material_id']);

            if ($material === null) {
                throw new InvalidArgumentException(
                    "Item #{$indice}: material_id {$item['material_id']} não encontrado ou não pertence a este business."
                );
            }

            $precoMaterial = (float) $material->preco_venda_m2;
            if ($precoMaterial <= 0) {
                throw new InvalidArgumentException(
                    "Item #{$indice}: material '{$material->nome}' não possui preco_venda_m2 configurado."
                );
            }

            return round($precoMaterial, 2, PHP_ROUND_HALF_UP);
        }

        // Prioridade 3: sem preço — erro
        throw new InvalidArgumentException(
            "Item #{$indice}: preco_unitario_m2 é obrigatório quando material_id não é informado."
        );
    }

    /** Preço do m² quando o cliente traz o material (US-COMVIS-032): só a impressão ou a aplicação. */
    private function precoDeAplicacao(array $item, int $indice, ?int $businessId): float
    {
        $m = DB::table('comvis_materiais')->where('business_id', $businessId)->where('id', (int) $item['material_id'])->whereNull('deleted_at')->first(['nome', 'preco_aplicacao_m2']);
        if ($m === null || (float) $m->preco_aplicacao_m2 <= 0) {
            throw new InvalidArgumentException("Item #{$indice}: cadastre em Materiais o preço de aplicação".($m === null ? '' : " de {$m->nome}").' para o cliente que traz o material.');
        }

        return round((float) $m->preco_aplicacao_m2, 2, PHP_ROUND_HALF_UP);
    }

    /**
     * Regras de preço do material do item: mínimo por peça, perda %, largura da bobina e preço do
     * metro de solda. Cada uma é null quando vazia ou zero (sem material, sem empresa conhecida,
     * ou material de outra empresa: tudo null). Tier 0: filtra pelo `$businessId` explícito, sem
     * depender do escopo da sessão (o app chama sem sessão).
     *
     * @return array{minimo_m2: ?float, perda_pct: ?float, largura_bobina_m: ?float, preco_solda_m: ?float, chapa_l: ?float, chapa_a: ?float}
     */
    private function regrasDoMaterial(?int $businessId, array $item): array
    {
        $vazio = ['minimo_m2' => null, 'perda_pct' => null, 'largura_bobina_m' => null, 'preco_solda_m' => null, 'chapa_l' => null, 'chapa_a' => null];
        if ($businessId === null || empty($item['material_id'])) {
            return $vazio;
        }
        $m = DB::table('comvis_materiais')
            ->where('business_id', $businessId)
            ->where('id', (int) $item['material_id'])
            ->whereNull('deleted_at')
            ->first();
        if ($m === null) {
            return $vazio;
        }
        $valor = fn ($v, int $casas) => (float) $v > 0 ? round((float) $v, $casas, PHP_ROUND_HALF_UP) : null;

        return [
            'minimo_m2'        => $valor($m->minimo_m2, 3),
            'perda_pct'        => $valor($m->perda_pct, 2),
            'largura_bobina_m' => $valor($m->largura_bobina_m, 3),
            'preco_solda_m'    => $valor($m->preco_solda_m, 2),
            'chapa_l'          => $valor($m->chapa_largura_m ?? null, 3),
            'chapa_a'          => $valor($m->chapa_altura_m ?? null, 3),
        ];
    }

    /**
     * Emenda ([W] 2026-10-26): a peça precisa de emenda quando passa da largura da bobina nos DOIS
     * lados (girando a peça, o menor lado é o que se divide em tiras). Então:
     *   tiras   N = ⌈menor lado ÷ largura da bobina⌉
     *   emendas   = N − 1, cada uma do tamanho do MAIOR lado
     *   valor     = (N − 1) × maior lado × preço do metro de solda × quantidade
     * Entra como uma linha "Emenda (solda)" junto dos acabamentos (fora do subtotal do material).
     * Null quando o material não tem bobina ou preço de solda, ou a peça cabe na bobina.
     *
     * @param  array{largura_bobina_m: ?float, preco_solda_m: ?float}  $regras
     * @return array{acabamento_id: null, nome: string, tipo: string, preco: float, base: float, valor: float}|null
     */
    private function emendaDoItem(array $regras, float $largura, float $altura, int $qtd): ?array
    {
        $bobina = $regras['largura_bobina_m'];
        $solda = $regras['preco_solda_m'];
        $menor = min($largura, $altura);
        if ($bobina === null || $solda === null || $menor <= $bobina) {
            return null;
        }
        $emendas = (int) ceil(round($menor / $bobina, 6)) - 1;
        $base = round($emendas * max($largura, $altura) * $qtd, 3, PHP_ROUND_HALF_UP);

        return [
            'acabamento_id' => null,
            'nome'          => 'Emenda (solda)',
            'tipo'          => 'emenda',
            'preco'         => $solda,
            'base'          => $base,
            'valor'         => round($base * $solda, 2, PHP_ROUND_HALF_UP),
        ];
    }

    /**
     * Acabamentos do item (`cv_acabamentos`), com o preço do catálogo no dia. A base de cada um
     * depende do `tipo` (SPEC §12.1):
     *   m_linear → metros informados, ou o perímetro da peça × quantidade: 2 × (L + A) × qtd
     *   m2       → área física do item (`area_m2`)
     *   unitario → quantidade informada (ex.: 8 ilhoses), ou a quantidade de peças
     *   fixo     → 1
     * valor = base × preço (2 casas, HALF_UP). Tier 0: acabamento só da `$businessId` explícita;
     * de outra empresa, inativo, apagado ou sem empresa conhecida é recusado.
     *
     * @return list<array{acabamento_id: int, nome: string, tipo: string, preco: float, base: float, valor: float}>
     * @throws InvalidArgumentException
     */
    private function acabamentosDoItem(?int $businessId, array $item, int $indice, float $largura, float $altura, int $qtd, float $areaMeta): array
    {
        $pedidos = $item['acabamentos'] ?? [];
        if (! is_array($pedidos) || $pedidos === []) {
            return [];
        }
        if ($businessId === null) {
            throw new InvalidArgumentException("Item #{$indice}: acabamento sem empresa definida.");
        }

        $ids = array_map(fn ($a) => (int) ($a['acabamento_id'] ?? 0), $pedidos);
        $catalogo = DB::table('cv_acabamentos')
            ->where('business_id', $businessId)
            ->whereIn('id', $ids)
            ->where('ativo', true)
            ->whereNull('deleted_at')
            ->get(['id', 'nome', 'tipo', 'preco'])
            ->keyBy('id');

        $saida = [];
        foreach ($pedidos as $pedido) {
            $id = (int) ($pedido['acabamento_id'] ?? 0);
            $acab = $catalogo->get($id);
            if ($acab === null) {
                throw new InvalidArgumentException("Item #{$indice}: acabamento {$id} não encontrado ou não pertence a este business.");
            }
            $base = match ($acab->tipo) {
                'm_linear' => isset($pedido['metros']) ? (float) $pedido['metros'] : 2 * ($largura + $altura) * $qtd,
                'm2'       => $areaMeta,
                'unitario' => isset($pedido['quantidade']) ? (float) $pedido['quantidade'] : (float) $qtd,
                default    => 1.0,
            };
            $base = round($base, 3, PHP_ROUND_HALF_UP);
            if ($base <= 0) {
                throw new InvalidArgumentException("Item #{$indice}: a quantidade do acabamento '{$acab->nome}' deve ser maior que zero.");
            }
            $preco = round((float) $acab->preco, 2, PHP_ROUND_HALF_UP);
            $saida[] = [
                'acabamento_id' => $id,
                'nome'          => (string) $acab->nome,
                'tipo'          => (string) $acab->tipo,
                'preco'         => $preco,
                'base'          => $base,
                'valor'         => round($base * $preco, 2, PHP_ROUND_HALF_UP),
            ];
        }

        return $saida;
    }
}
