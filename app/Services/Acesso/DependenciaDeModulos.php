<?php

declare(strict_types=1);

namespace App\Services\Acesso;

/** Módulo do plano que não funciona sem outro. Só o que o código usa de verdade para trabalhar. */
final class DependenciaDeModulos
{
    /** @var array<string, array<int, string>> módulo => do que precisa */
    public const PRECISA = [
        'nfse_module' => ['nfebrasil_module'],
        'fiscal_module' => ['nfebrasil_module'],
        'recurringbilling_module' => ['paymentgateway_module', 'financeiro_module'],
        'paymentgateway_module' => ['financeiro_module'],
    ];

    private const NOMES = ['nfse_module' => 'NFS-e', 'fiscal_module' => 'Fiscal', 'nfebrasil_module' => 'NF-e', 'recurringbilling_module' => 'Cobrança recorrente',
        'paymentgateway_module' => 'Contas de cobrança', 'financeiro_module' => 'Financeiro'];

    /**
     * Mensagem quando a mudança deixa um módulo sem o que ele precisa. O que já estava assim antes não impede de salvar.
     *
     * @param  array<string, mixed>  $depois
     * @param  array<string, mixed>  $antes
     */
    public static function problema(array $depois, array $antes = []): ?string
    {
        $novas = array_diff(self::faltas($depois), self::faltas($antes));

        return $novas === [] ? null : implode(' ', $novas).' Marque os dois ou desmarque o que depende.';
    }

    /** @param  array<string, mixed>  $modulos @return array<int, string> */
    private static function faltas(array $modulos): array
    {
        $ligados = array_keys(array_filter($modulos));
        $faltas = [];
        foreach (array_intersect_key(self::PRECISA, array_flip($ligados)) as $modulo => $precisa) {
            foreach (array_diff($precisa, $ligados) as $outro) {
                $faltas[] = self::NOMES[$modulo].' precisa de '.self::NOMES[$outro].'.';
            }
        }

        return $faltas;
    }
}
