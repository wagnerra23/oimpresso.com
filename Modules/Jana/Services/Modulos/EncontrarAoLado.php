<?php

declare(strict_types=1);

namespace Modules\Jana\Services\Modulos;

use App\Contracts\Jana\EncontraAoLado;
use Illuminate\Contracts\Auth\Access\Authorizable;

/**
 * Acha o registro que a pessoa pediu na conversa, pelo módulo dono do tipo (UC-JUNICA-31).
 *
 * Cada candidato passa pela MESMA porta do painel ({@see FichasAoLado}): o que ela não abre fica de
 * fora, e o rótulo é o título da ficha, escrito pelo módulo dono.
 */
final class EncontrarAoLado
{
    /** Quantos candidatos a Jana mostra quando há dúvida. */
    public const LISTA_CURTA = 5;

    public function __construct(private readonly FichasAoLado $fichas) {}

    /** @return list<EncontraAoLado> */
    public static function modulos(): array
    {
        return array_values(array_filter(iterator_to_array(app()->tagged(EncontraAoLado::TAG), false), fn ($m) => $m instanceof EncontraAoLado));
    }

    /**
     * Os registros que casam com o pedido e que esta pessoa abre, no máximo a lista curta.
     * Tipo que nenhum módulo acha: lista vazia.
     *
     * @return list<array{tipo: string, id: int, titulo: string}>
     */
    public function procurar(Authorizable $usuario, int $businessId, string $tipo, string $pedido): array
    {
        $pedido = trim(mb_substr($pedido, 0, 80));
        $modulo = collect(self::modulos())->first(fn (EncontraAoLado $m) => $m->tipo() === $tipo);
        if ($businessId <= 0 || $pedido === '' || $modulo === null) {
            return [];
        }

        $achados = [];
        // Um a mais que a lista: o que a ficha recusar não deixa a lista curta vazia à toa.
        foreach (array_unique($modulo->encontrar($usuario, $businessId, $pedido, self::LISTA_CURTA + 1)) as $id) {
            $ficha = $this->fichas->abrir($usuario, $businessId, $tipo, (int) $id);
            if ($ficha !== null) {
                $achados[] = ['tipo' => $tipo, 'id' => (int) $id, 'titulo' => $ficha->titulo];
            }
            if (count($achados) === self::LISTA_CURTA) {
                break;
            }
        }

        return $achados;
    }
}
