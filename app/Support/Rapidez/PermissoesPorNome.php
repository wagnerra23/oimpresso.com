<?php

declare(strict_types=1);

namespace App\Support\Rapidez;

use Illuminate\Database\Eloquent\Collection;
use Spatie\Permission\PermissionRegistrar;

/**
 * Acha a permissão pelo nome, sem percorrer a lista inteira.
 *
 * O pacote compara uma a uma as cerca de 900 permissões a cada `can()`. O índice é só do catálogo (qual permissão tem
 * este nome); quem a tem continua sendo conferido pelo pacote, a cada pergunta. Trocou o catálogo, o índice é refeito.
 */
final class PermissoesPorNome extends PermissionRegistrar
{
    /** @var array<string, \Illuminate\Database\Eloquent\Model> */
    private array $porNome = [];

    /** Catálogo de que o índice saiu. */
    private ?Collection $indexado = null;

    public function getPermissions(array $params = [], bool $onlyOne = false): Collection
    {
        if (! $onlyOne || count($params) !== 2 || ! is_string($params['name'] ?? null) || ! is_string($params['guard_name'] ?? null)) {
            return parent::getPermissions($params, $onlyOne);
        }
        if (! $this->permissions instanceof Collection || $this->permissions !== $this->indexado) {
            parent::getPermissions([], true); // carrega o catálogo, se ainda não carregou
            $this->porNome = [];
            foreach ($this->permissions as $p) {
                $this->porNome[$p->getAttribute('guard_name')."\0".$p->getAttribute('name')] ??= $p;
            }
            $this->indexado = $this->permissions;
        }
        $achada = $this->porNome[$params['guard_name']."\0".$params['name']] ?? null;

        return new Collection($achada ? [$achada] : []);
    }
}
