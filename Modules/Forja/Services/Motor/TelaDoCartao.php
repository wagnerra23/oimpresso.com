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
            default => null,
        };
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
