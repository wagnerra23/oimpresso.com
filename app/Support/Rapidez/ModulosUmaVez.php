<?php

declare(strict_types=1);

namespace App\Support\Rapidez;

use Nwidart\Modules\Laravel\LaravelFileRepository;

/**
 * As pastas dos módulos são lidas uma vez por pedido.
 *
 * O pacote relê o `module.json` de todos os módulos a cada `Module::has()` (cerca de 3 ms), e o menu pergunta isso
 * dezenas de vezes por clique. Só a lista de pastas fica guardada: ligado ou desligado segue sendo perguntado na hora.
 */
final class ModulosUmaVez extends LaravelFileRepository
{
    /** @var array<string, \Nwidart\Modules\Module>|null */
    private ?array $lidos = null;

    public function scan()
    {
        return $this->lidos ??= parent::scan();
    }

    public function addLocation($path)
    {
        $this->lidos = null;

        return parent::addLocation($path);
    }
}
