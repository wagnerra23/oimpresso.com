<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Services;

use App\User;
use App\Utils\ModuleUtil;
use Illuminate\Contracts\Auth\Authenticatable;

/**
 * Onda 9 do roteiro Devolução V3.2 · "Não é devolução?" (desvios). Protótipo: `blocoDesvio`,
 * `painelDesvio`, `asideDesvio` e a tabela `RETORNOS` de prototipo-ui/cowork/Wagner/devolucao-v3-2.html.
 *
 * Garantia com troca de peça e as operações de remessa e retorno (conserto, industrialização,
 * demonstração, comodato/locação, consignação com nota) NÃO desfazem a venda nem a compra: o bem nunca
 * mudou de dono, ou volta sem desfazer o negócio. Esta classe só monta o painel que explica isso, com os
 * CFOPs de remessa e retorno, e diz para onde o "Abrir" leva quando o processo já existe no sistema.
 * Não grava nada, não mexe em estoque nem em valor.
 *
 * Decisões do Luiz (2026-12-14):
 *  1. processo que ainda não existe (garantia, industrialização, demonstração): botão cinza com aviso;
 *  2. garantia: só informa (SPEC Garantia é do Wagner), não abre chamado nem OS;
 *  3. modo compra: as mesmas linhas, com o texto do lado da empresa;
 *  4. chave própria, desligada (DEVOLUCAO_DESVIOS + DEVOLUCAO_DESVIOS_BIZ). Ligar para todas = decisão 8 (Wagner).
 *
 * Os CFOPs ainda precisam ser validados com o contador e o RICMS da UF.
 */
final class DesviosDaDevolucao
{
    public const MODO_VENDA = 'venda';

    public const MODO_COMPRA = 'compra';

    public const AVISO_NAO_EXISTE = 'Ainda não existe no sistema.';

    /** A chave da onda 9 está ligada para esta empresa? Lista vazia = todas. */
    public static function ligadaPara(int $businessId): bool
    {
        if (! config('sells.devolucao_desvios.ligada')) {
            return false;
        }
        $empresas = (array) config('sells.devolucao_desvios.business_ids', []);

        return $empresas === [] || in_array($businessId, $empresas, true);
    }

    /**
     * O painel para a tela, ou null com a chave desligada para a empresa.
     *
     * @return array{
     *   modo: string,
     *   garantia: array{titulo: string, texto: string, itens: list<array{rotulo: string, valor: string}>, aviso: string},
     *   retornos: list<array{chave: string, operacao: string, cfops: string, onde: string, href: ?string, aviso: ?string}>
     * }|null
     */
    public function paraTela(int $businessId, string $modo, ?Authenticatable $usuario): ?array
    {
        if (! self::ligadaPara($businessId)) {
            return null;
        }
        $modo = $modo === self::MODO_COMPRA ? self::MODO_COMPRA : self::MODO_VENDA;

        return [
            'modo' => $modo,
            'garantia' => $this->garantia($modo),
            'retornos' => $modo === self::MODO_COMPRA ? $this->retornosDaCompra() : $this->retornosDaVenda($businessId, $usuario),
        ];
    }

    /** @return array{titulo: string, texto: string, itens: list<array{rotulo: string, valor: string}>, aviso: string} */
    private function garantia(string $modo): array
    {
        $aviso = 'O processo de garantia ainda não existe no sistema (planejado na SPEC Garantia).';

        if ($modo === self::MODO_COMPRA) {
            return [
                'titulo' => 'Garantia do fornecedor não desfaz a compra.',
                'texto' => 'A empresa envia a peça com defeito e recebe a nova, sem nota de devolução. Se o fornecedor vai devolver o dinheiro ou dar um crédito, isso é devolução: volte e continue aqui.',
                'itens' => [
                    ['rotulo' => 'Peça com defeito', 'valor' => 'vai ao fornecedor em garantia · CFOP 5.949'],
                    ['rotulo' => 'Peça nova', 'valor' => 'entra sem destaque · CFOP 1.949'],
                    ['rotulo' => 'Antes', 'valor' => 'a peça com defeito pode ter chegado do cliente pela garantia da venda'],
                    ['rotulo' => 'Processo', 'valor' => 'Garantia · SPEC Garantia (planejado)'],
                ],
                'aviso' => $aviso,
            ];
        }

        return [
            'titulo' => 'Garantia com troca de peça não desfaz a venda.',
            'texto' => 'A empresa envia a peça nova e recebe a defeituosa, sem nota de devolução. Se o cliente quer o dinheiro de volta ou um crédito, isso é devolução: volte e use a devolução de venda.',
            'itens' => [
                ['rotulo' => 'Peça nova', 'valor' => 'remessa em garantia · CFOP 5.949'],
                ['rotulo' => 'Peça defeituosa', 'valor' => 'entrada sem destaque · CFOP 1.949'],
                ['rotulo' => 'Depois', 'valor' => 'a defeituosa volta ao fornecedor pela devolução de compra'],
                ['rotulo' => 'Processo', 'valor' => 'Garantia · SPEC Garantia (planejado)'],
            ],
            'aviso' => $aviso,
        ];
    }

    /**
     * Venda: o bem é do cliente (conserto, industrialização) ou da empresa (demonstração, comodato,
     * consignação) e só está indo ou voltando. Conserto, comodato/locação e consignação já têm tela.
     *
     * @return list<array{chave: string, operacao: string, cfops: string, onde: string, href: ?string, aviso: ?string}>
     */
    private function retornosDaVenda(int $businessId, ?Authenticatable $usuario): array
    {
        [$hrefConserto, $avisoConserto] = $this->destinoConserto($businessId, $usuario);
        [$hrefContrato, $avisoContrato] = $this->destinoContrato($businessId, $usuario);
        [$hrefConsig, $avisoConsig] = $this->destinoConsignacao($businessId, $usuario);

        return [
            $this->linha('conserto', 'Conserto', 'Cliente envia 1.915 → volta 5.916 · empresa envia 5.915 → volta 1.916', 'OS de reparo', $hrefConserto, $avisoConserto),
            $this->linha('industrializacao', 'Industrialização por encomenda', 'Entrada 1.901 → retorno 5.902 / 5.903; mão de obra 5.124', 'Remessa e retorno (processo novo)', null, self::AVISO_NAO_EXISTE),
            $this->linha('demonstracao', 'Demonstração', '5.912 → 1.913', 'Remessa e retorno (processo novo)', null, self::AVISO_NAO_EXISTE),
            $this->linha('comodato', 'Comodato ou locação', 'Comodato 5.908 → 1.909 · locação 5.949 → 1.949', 'Contrato recorrente', $hrefContrato, $avisoContrato),
            $this->linha('consignacao', 'Consignação com nota', '5.917 → 1.918 / 1.919', 'Vendas › Consignações', $hrefConsig, $avisoConsig),
        ];
    }

    /**
     * Compra: o lado da empresa. Ela manda o próprio bem para conserto ou industrialização fora, ou devolve
     * o que recebeu em demonstração, comodato ou consignação. Nenhum desses processos existe ainda do lado
     * da compra: a OS de reparo, o contrato recorrente e a consignação de Vendas são do lado do cliente.
     *
     * @return list<array{chave: string, operacao: string, cfops: string, onde: string, href: ?string, aviso: ?string}>
     */
    private function retornosDaCompra(): array
    {
        $novo = 'Remessa e retorno (processo novo)';

        return [
            $this->linha('conserto', 'Conserto', 'Empresa envia 5.915 → volta 1.916 · recebeu para conserto 1.915 → devolve 5.916', $novo, null, self::AVISO_NAO_EXISTE),
            $this->linha('industrializacao', 'Industrialização por encomenda', 'Empresa remete 5.901 → retorno 1.902 / 1.903; serviço cobrado 1.124', $novo, null, self::AVISO_NAO_EXISTE),
            $this->linha('demonstracao', 'Demonstração', 'Recebido 1.912 → devolve 5.913', $novo, null, self::AVISO_NAO_EXISTE),
            $this->linha('comodato', 'Comodato ou locação', 'Comodato recebido 1.908 → devolve 5.909 · locação 1.949 → 5.949', 'Contrato com o fornecedor (processo novo)', null, self::AVISO_NAO_EXISTE),
            $this->linha('consignacao', 'Consignação com nota', 'Recebido 1.917 → devolve 5.918; o vendido 5.115 + 5.919', $novo, null, self::AVISO_NAO_EXISTE),
        ];
    }

    /** @return array{chave: string, operacao: string, cfops: string, onde: string, href: ?string, aviso: ?string} */
    private function linha(string $chave, string $operacao, string $cfops, string $onde, ?string $href, ?string $aviso): array
    {
        return ['chave' => $chave, 'operacao' => $operacao, 'cfops' => $cfops, 'onde' => $onde, 'href' => $href, 'aviso' => $href === null ? $aviso : null];
    }

    // ── Destinos que já existem: a mesma regra de acesso da tela de destino ───────────────────────

    /**
     * OS de reparo (Modules/Repair, JobSheetController@create): pacote `repair_module` + `job_sheet.create`.
     *
     * @return array{0: ?string, 1: ?string}  [href, aviso]
     */
    private function destinoConserto(int $businessId, ?Authenticatable $usuario): array
    {
        if ($this->pode($usuario, 'superadmin')
            || ($this->pode($usuario, 'job_sheet.create') && $this->pacote($businessId, 'repair_module'))) {
            return ['/repair/job-sheet/create', null];
        }

        return [null, 'A OS de reparo não está liberada para você nesta empresa.'];
    }

    /**
     * Contrato recorrente (Modules/RecurringBilling): pacote `recurringbilling_module` + `recurringbilling.access`.
     *
     * @return array{0: ?string, 1: ?string}  [href, aviso]
     */
    private function destinoContrato(int $businessId, ?Authenticatable $usuario): array
    {
        $acesso = $this->pode($usuario, 'superadmin') || $this->pode($usuario, 'recurringbilling.access');
        if ($acesso && $this->pacote($businessId, 'recurringbilling_module', 'superadmin_package')) {
            return ['/recurring-billing', null];
        }

        return [null, 'A cobrança recorrente não está liberada para você nesta empresa.'];
    }

    /**
     * Vendas › Consignações (onda 8): chave VENDAS_CONSIGNACAO ligada para a empresa + `sell.view`.
     *
     * @return array{0: ?string, 1: ?string}  [href, aviso]
     */
    private function destinoConsignacao(int $businessId, ?Authenticatable $usuario): array
    {
        if (! ConsignacaoDaVenda::ligadaPara($businessId)) {
            return [null, 'A consignação ainda não está ligada nesta empresa.'];
        }
        if (! $this->pode($usuario, 'sell.view')) {
            return [null, 'A consignação não está liberada para você.'];
        }

        return ['/vendas/consignacoes', null];
    }

    private function pode(?Authenticatable $usuario, string $permissao): bool
    {
        return $usuario instanceof User && $usuario->can($permissao);
    }

    private function pacote(int $businessId, string $pacote, ?string $callback = null): bool
    {
        return (bool) app(ModuleUtil::class)->hasThePermissionInSubscription($businessId, $pacote, $callback);
    }
}
