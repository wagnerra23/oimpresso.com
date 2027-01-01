<?php

declare(strict_types=1);

namespace Tests\Support;

use Modules\Crm\Http\Controllers\LeadController;
use Modules\Forja\Http\Controllers\Desenvolvimento\LadoDoClienteController;
use Modules\VozDoCliente\Http\Controllers\DecisaoController;
use Modules\VozDoCliente\Http\Controllers\SinalController;

/**
 * As ações que o RotaQueGravaTest acusaria e que são assim por decisão, uma a uma, com o motivo. Fica pelo controller e pelo
 * método; o endereço não se escreve aqui.
 *
 * Só vale para o achado escrito. A ação que o superadmin faz em todas as empresas não é dispensada: a cada rodada o mesmo
 * pedido é refeito por quem tem só a permissão `com`, e tem de ser recusado no registro da 99. Se deixar de ser, volta a contar.
 */
final class AbertasDeProposito
{
    public const SEM_PERMISSAO = 'sem permissão';

    private const TODAS_AS_EMPRESAS = 'O superadmin cuida dos chamados de todas as empresas (decisão [W] 2026-12-11). Quem só tria alcança a própria.';

    /**
     * achado: o que se aceita. com: a permissão de quem não é superadmin. na_propria: essa pessoa grava na empresa dela?
     *
     * @var array<string, array{achado: string, porque: string, com?: string, na_propria?: bool}>
     */
    public const LISTA = [
        SinalController::class.'@store' => ['achado' => self::SEM_PERMISSAO, 'porque' => 'Abrir chamado é de todo usuário logado, sem pacote nem permissão (ADR 0495). A empresa vem da sessão.'],
        SinalController::class.'@aceitar' => ['achado' => '{id}', 'com' => 'vozdocliente.triar', 'na_propria' => true, 'porque' => self::TODAS_AS_EMPRESAS],
        SinalController::class.'@perguntar' => ['achado' => '{id}', 'com' => 'vozdocliente.triar', 'na_propria' => true, 'porque' => self::TODAS_AS_EMPRESAS],
        SinalController::class.'@fechar' => ['achado' => '{id}', 'com' => 'vozdocliente.triar', 'na_propria' => true, 'porque' => self::TODAS_AS_EMPRESAS],
        SinalController::class.'@reabrir' => ['achado' => '{id}', 'com' => 'vozdocliente.triar', 'na_propria' => true, 'porque' => self::TODAS_AS_EMPRESAS],
        DecisaoController::class.'@decidir' => ['achado' => '{id}', 'com' => 'vozdocliente.triar', 'na_propria' => false, 'porque' => 'Só o superadmin decide, e decide por todas as empresas (ADR 0507). Quem só tria não decide nem na própria.'],
        SinalController::class.'@esquecer' => ['achado' => '{id}', 'com' => 'vozdocliente.triar', 'na_propria' => false, 'porque' => 'Pedido de quem relatou, pela LGPD: só o superadmin apaga, e em todas as empresas. Quem só tria não apaga nem na própria.'],
        LadoDoClienteController::class.'@lidas' => ['achado' => self::SEM_PERMISSAO, 'porque' => 'Ler as Novidades é de todo usuário logado da empresa com a função ligada (US-FORJA-030). Grava só que a própria pessoa leu.'],
        LeadController::class.'@store' => ['achado' => self::SEM_PERMISSAO, 'porque' => 'Criar lead só pede a permissão quando a empresa liga a função permissao_de_vendas. A recusa com ela ligada está em ContatoNovoTest. A empresa vem da sessão.'],
    ];

    /**
     * Os achados do relatório que não são de propósito.
     *
     * @param  list<array<string, mixed>>  $linhas  o que OutraPessoaAntes escreveu
     * @return array<string, true>
     */
    public static function abertas(array $linhas): array
    {
        $achados = [];
        $gravouNaPropria = [];
        foreach ($linhas as $l) {
            if (! isset($l['gravou'])) {
                continue;
            }
            $acao = $l['acao'] ?? '';
            ($l['sem_superadmin']['na_propria'] ?? []) !== [] && $gravouNaPropria[$acao] = true;
            $l['sem_permissao']['mudou'] !== [] && $achados[] = [$l, self::SEM_PERMISSAO];
            foreach ($l['de_outra_empresa'] as $campo => $volta) {
                $volta['mudou'] !== [] && $achados[] = [$l, (string) $campo];
            }
        }

        $abertas = [];
        foreach ($achados as [$l, $achado]) {
            $acao = $l['acao'] ?? '';
            if (! self::provada(self::LISTA[$acao] ?? null, $l, $achado, isset($gravouNaPropria[$acao]))) {
                $abertas["{$l['rota']} {$achado}"] = true;
            }
        }

        return $abertas;
    }

    /** @param ?array{achado: string, porque: string, com?: string, na_propria?: bool} $excecao */
    private static function provada(?array $excecao, array $l, string $achado, bool $gravouNaPropria): bool
    {
        if ($excecao === null || $excecao['achado'] !== $achado) {
            return false;
        }
        if (! isset($excecao['com'])) {
            return true;
        }

        // Gravar na própria é o controle: sem ele, a recusa na outra empresa não prova nada.
        return ($l['superadmin'] ?? false) === true
            && ($l['sem_superadmin']['de_outra'][$achado] ?? null) === []
            && $gravouNaPropria === $excecao['na_propria'];
    }
}
