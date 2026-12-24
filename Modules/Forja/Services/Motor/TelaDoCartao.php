<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor;

/**
 * A tela onde o dono FAZ o que o cartão propõe (onda E, "telas da gráfica no ar").
 *
 * O cartão do gerente explica e propõe; quem age é a tela do módulo dono (manifestar a nota, corrigir
 * o cadastro e reenviar). Aqui fica só o caminho até ela, por tipo de ação: um mapa pequeno, sem
 * consulta ao banco e sem nenhuma regra de negócio. Ação fora do mapa = sem link (o cartão segue igual).
 *
 * O link é interno (começa com `/`) e só carrega ids que a própria tarefa já guarda na explicação;
 * a tela de destino refaz o filtro da empresa (id de outra empresa não abre nada).
 */
final class TelaDoCartao
{
    /**
     * @param  array<string, mixed>  $explicacao
     * @return array{rotulo: string, href: string}|null
     */
    public static function para(string $acao, array $explicacao): ?array
    {
        return match ($acao) {
            // Fiscal · notas de fornecedor com o prazo acabando → Manifestação, prazo mais curto primeiro.
            'manifestar_nota_recebida' => [
                'rotulo' => 'Abrir as notas recebidas',
                'href'   => '/fiscal/dfe?status=pendentes&ordem=prazo',
            ],
            // Fiscal · nota que não saiu → a gaveta daquela nota (NF-e/NFC-e) ou a lista de NFS-e.
            'corrigir_nfe_rejeitada' => self::notaRejeitada($explicacao),
            // Fiscal · certificado vencendo → aba do certificado.
            'renovar_certificado' => [
                'rotulo' => 'Abrir o certificado',
                'href'   => '/fiscal/config?tab=cert',
            ],
            // Pessoas · o cartão só avisa; aprovar e recusar é na tela do módulo, com a permissão de lá.
            'decidir_intercorrencia', 'decidir_marcacao_celular' => [
                'rotulo' => 'Abrir as aprovações do ponto',
                'href'   => '/ponto/aprovacoes',
            ],
            'decidir_licenca' => [
                'rotulo' => 'Abrir as licenças',
                'href'   => '/hrm/leave?status=pending',
            ],
            // Oficina · o cartão só avisa: reenviar o link é na aba, e quem aprova é o cliente.
            'cobrar_aprovacao_oficina' => [
                'rotulo' => 'Abrir as aprovações da oficina',
                'href'   => '/oficina-auto/aprovacoes',
            ],
            default => null,
        };
    }

    /**
     * Os registros que o motor usou nesta decisão, para abrir ao lado da conversa da Jana (ADR 0501).
     * `destaque` é o campo que pesou, quando há um. Só ids que a tarefa já guarda; quem abre confere empresa e permissão.
     *
     * @param  array<string, mixed>  $explicacao
     * @return list<array{tipo: string, id: int, rotulo: string, valor: ?float, destaque: ?string}>
     */
    public static function ligadas(array $explicacao): array
    {
        $ligadas = array_values(array_filter([self::osLigada($explicacao), self::vendaLigada($explicacao)]));
        $cliente = (int) ($explicacao['cliente_id'] ?? 0);
        if ($cliente > 0) {
            $nome = trim((string) ($explicacao['cliente'] ?? ''));
            $ligadas[] = [
                'tipo' => 'cliente', 'id' => $cliente, 'rotulo' => $nome === '' ? 'Cliente' : "Cliente: {$nome}", 'valor' => null,
                'destaque' => isset($explicacao['dias_sem_comprar']) ? 'ultima_compra' : null,
            ];
        }
        $ligadas = [...$ligadas, ...self::produtosLigados($explicacao)];
        // O caixa não tem id: o número é quantos dias a projeção olhou.
        $dias = (int) ($explicacao['horizonte_dias'] ?? $explicacao['dias_projecao'] ?? 0);
        if ($dias > 0 && (isset($explicacao['furo']) || isset($explicacao['descoberto']))) {
            $ligadas[] = ['tipo' => 'caixa', 'id' => $dias, 'rotulo' => 'Caixa previsto', 'valor' => null, 'destaque' => 'pior_dia'];
        }
        if ((int) ($explicacao['titulo_id'] ?? 0) > 0) {
            $ligadas[] = ['tipo' => 'titulo', 'id' => (int) $explicacao['titulo_id'], 'rotulo' => 'Título', 'valor' => null, 'destaque' => 'vencimento'];
        }
        foreach ((array) ($explicacao['titulos'] ?? []) as $id => $valor) {
            if ((int) $id > 0 && is_numeric($valor)) {
                $ligadas[] = ['tipo' => 'titulo', 'id' => (int) $id, 'rotulo' => 'Título', 'valor' => (float) $valor, 'destaque' => 'vencimento'];
            }
        }

        return $ligadas;
    }

    /**
     * O produto do preço a revisar, ou os que estão abaixo do mínimo (um por produto, mesmo em vários locais).
     *
     * @param  array<string, mixed>  $e
     * @return list<array{tipo: string, id: int, rotulo: string, valor: null, destaque: string}>
     */
    private static function produtosLigados(array $e): array
    {
        $saida = [];
        foreach (isset($e['product_id']) ? [$e] : (array) ($e['itens'] ?? []) as $p) {
            $id = is_array($p) ? (int) ($p['product_id'] ?? 0) : 0;
            if ($id > 0) {
                $saida[$id] ??= ['tipo' => 'produto', 'id' => $id, 'rotulo' => trim((string) ($p['produto'] ?? '')) ?: 'Produto', 'valor' => null,
                    'destaque' => isset($e['product_id']) ? 'preco' : 'estoque'];
            }
        }

        return array_values($saida);
    }

    /**
     * A OS da decisão: a que atrasou, a da instalação em risco ou a da arte esperando o cliente.
     *
     * @param  array<string, mixed>  $e
     * @return array{tipo: string, id: int, rotulo: string, valor: null, destaque: ?string}|null
     */
    private static function osLigada(array $e): ?array
    {
        $tipo = match (true) {
            ($e['os_tipo'] ?? null) === 'pcp_ordem', isset($e['ordem_id']) => 'op',
            ($e['os_tipo'] ?? null) === 'comvis_os', isset($e['instalacao_id']) => 'os_grafica',
            default => null,
        };
        $id = (int) ($e['os_id'] ?? $e['ordem_id'] ?? 0);

        return $tipo === null || $id <= 0 ? null : [
            'tipo' => $tipo, 'id' => $id, 'rotulo' => trim((string) ($e['numero'] ?? '')) ?: "OS {$id}", 'valor' => null,
            'destaque' => isset($e['os_tipo']) ? 'prazo' : null,
        ];
    }

    /**
     * A venda da decisão. `pedido_id` nunca serve: é o pedido de compra ou o pedido de aprovação da arte.
     *
     * @param  array<string, mixed>  $e
     * @return array{tipo: string, id: int, rotulo: string, valor: null, destaque: null}|null
     */
    private static function vendaLigada(array $e): ?array
    {
        $numero = trim((string) ($e['numero'] ?? ''));
        [$id, $rotulo] = match (true) {
            isset($e['venda_id']) => [$e['venda_id'], trim("Venda {$numero}")],
            ($e['origem'] ?? null) === 'venda' => [$e['orcamento_id'] ?? 0, trim("Orçamento {$numero}")],
            isset($e['ultima_venda_id']) => [$e['ultima_venda_id'], 'Última venda'],
            isset($e['emissao_id'], $e['transaction_id']) => [$e['transaction_id'], 'Venda'],
            default => [0, ''],
        };

        return (int) $id <= 0 ? null : ['tipo' => 'venda', 'id' => (int) $id, 'rotulo' => $rotulo, 'valor' => null, 'destaque' => null];
    }

    /**
     * @param  array<string, mixed>  $explicacao
     * @return array{rotulo: string, href: string}
     */
    private static function notaRejeitada(array $explicacao): array
    {
        $id = (int) ($explicacao['emissao_id'] ?? 0);
        if (($explicacao['tabela'] ?? '') === 'nfe_emissoes' && $id > 0) {
            return ['rotulo' => 'Abrir a nota', 'href' => '/fiscal/nfe?tab=todos&status=rejeitadas&nota='.$id];
        }
        if (($explicacao['tabela'] ?? '') === 'nfse_emissoes') {
            return ['rotulo' => 'Abrir as notas de serviço', 'href' => '/fiscal/nfse?status=rejeitadas'];
        }

        return ['rotulo' => 'Abrir as notas', 'href' => '/fiscal/nfe?tab=todos&status=rejeitadas'];
    }
}
