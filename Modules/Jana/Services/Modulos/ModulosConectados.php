<?php

declare(strict_types=1);

namespace Modules\Jana\Services\Modulos;

use App\Contracts\Jana\Ajuste;
use App\Contracts\Jana\ModuloConectado;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Access\Authorizable;
use InvalidArgumentException;
use Spatie\Activitylog\Models\Activity;

/**
 * Os módulos que se conectaram à Jana (ADR 0501). Toda leitura e toda mudança de configuração feita pela
 * Jana passa por aqui: permissão do módulo, conferência do valor e registro de quem mudou o quê.
 */
final class ModulosConectados
{
    /** @return list<ModuloConectado> em ordem alfabética do nome */
    public function todos(): array
    {
        $modulos = [];
        foreach (app()->tagged(ModuloConectado::TAG) as $m) {
            if ($m instanceof ModuloConectado) {
                $modulos[$m->modulo()] = $m;
            }
        }
        usort($modulos, fn (ModuloConectado $a, ModuloConectado $b) => strcoll($a->nome(), $b->nome()));

        return $modulos;
    }

    /**
     * O que esta pessoa pode configurar nesta empresa. Módulo sem permissão não aparece nem com o nome.
     * Um módulo com defeito fica de fora e é registrado; não derruba os outros.
     *
     * @return list<array{modulo: string, nome: string, telaCompleta: ?string, ajustes: list<array<string, mixed>>}>
     */
    public function paraTela(Authorizable $usuario, int $businessId): array
    {
        $saida = [];
        foreach ($this->todos() as $m) {
            try {
                if (! $m->podeConfigurar($usuario, $businessId)) {
                    continue;
                }
                $saida[] = [
                    'modulo' => $m->modulo(),
                    'nome' => $m->nome(),
                    'telaCompleta' => $m->telaCompleta(),
                    'ajustes' => array_map(fn (Ajuste $a) => $a->paraTela(), $m->ajustes($businessId)),
                ];
            } catch (\Throwable $e) {
                report($e);
            }
        }

        return $saida;
    }

    /**
     * Módulo desconhecido, sem permissão ou ajuste que não existe dão a MESMA recusa: quem não pode
     * não descobre o que existe.
     *
     * @throws AuthorizationException
     * @throws InvalidArgumentException valor recusado, ou falta o sim
     */
    public function salvar(Authorizable $usuario, int $businessId, string $modulo, string $chave, mixed $valor, bool $confirmado): void
    {
        [$conectado, $ajuste] = $this->achar($usuario, $businessId, $modulo, $chave);
        $novo = $ajuste->conferir($valor);
        if ($novo === $ajuste->valor) {
            return;
        }
        if ($ajuste->pedeConfirmacao && ! $confirmado) {
            throw new InvalidArgumentException("{$ajuste->rotulo}: confirme antes de mudar. {$ajuste->ajuda}");
        }
        $conectado->salvar($businessId, $chave, $novo);

        activity('jana.modulos')
            ->causedBy($usuario instanceof \Illuminate\Database\Eloquent\Model ? $usuario : null)
            ->withProperties(['modulo' => $modulo, 'ajuste' => $chave, 'de' => $ajuste->valor, 'para' => $novo])
            ->tap(fn (Activity $a) => $a->setAttribute('business_id', $businessId))
            ->log("{$conectado->nome()}: {$ajuste->rotulo}");
    }

    /** @return array{ModuloConectado, Ajuste} */
    private function achar(Authorizable $usuario, int $businessId, string $modulo, string $chave): array
    {
        foreach ($this->todos() as $m) {
            if ($m->modulo() !== $modulo || $businessId <= 0 || ! $m->podeConfigurar($usuario, $businessId)) {
                continue;
            }
            foreach ($m->ajustes($businessId) as $a) {
                if ($a->chave === $chave) {
                    return [$m, $a];
                }
            }
        }

        throw new AuthorizationException('Você não pode mudar esta configuração.');
    }
}
