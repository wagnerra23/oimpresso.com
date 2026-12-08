<?php

declare(strict_types=1);

namespace App\Contracts\Producao;

/**
 * Cadastro de máquina como posto do PCP, pedido por quem não é dono de `pcp_postos`.
 *
 * Nasceu para o catálogo da gráfica fictícia da Comunicação Visual (GraficaExtremeFicticiaSeeder),
 * que gravava a tabela da Produção direto no banco e acendia a catraca de acoplamento por tabela.
 *
 * O núcleo (`app/`) não importa de módulo (tests/Feature/Architecture/DependencyDirectionTest).
 * Quem implementa é `Modules\Producao\Services\CadastroDeMaquinaService`, ligado pelo
 * ProducaoServiceProvider. Sem o módulo, a interface não está ligada: quem consome confere
 * `app()->bound(CadastroDeMaquina::class)` e segue sem máquina.
 */
interface CadastroDeMaquina
{
    /**
     * Id do posto de máquina com este código na empresa. Se ainda não existe, cria com o nome e o
     * custo da hora informados; se já existe, devolve o id sem alterar nada do que a empresa editou.
     * Null quando a tabela do PCP não existe ou a empresa é inválida.
     */
    public function garantirMaquina(int $businessId, string $codigo, string $nome, string $custoHora): ?int;
}
