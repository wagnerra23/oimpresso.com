<?php

declare(strict_types=1);

namespace Modules\Jana\Services\Modulos;

use App\Contracts\Jana\DesfazAoLado;
use App\Services\Jana\RascunhosAoLado;

/**
 * O "Desfazer" na conversa (UC-JUNICA-38): a pessoa salvou na tela ao lado o que a Jana preencheu, e a
 * conversa oferece voltar, pelo mesmo caminho do módulo dono ({@see DesfazAoLado}). Quem decide se tem volta
 * é o módulo, no Salvar; aqui só se acha o rascunho salvo e o módulo que sabe voltar.
 */
final class DesfazerAoLado
{
    public function __construct(private readonly RascunhosAoLado $rascunhos) {}

    /** O módulo que sabe voltar este tipo de registro, ou `null`. */
    public function doTipo(string $tipo): ?DesfazAoLado
    {
        foreach (app()->tagged(DesfazAoLado::TAG) as $d) {
            if ($d instanceof DesfazAoLado && $d->tipo() === $tipo) {
                return $d;
            }
        }

        return null;
    }

    /**
     * O botão para a conversa, ou `null` quando não há o que desfazer (nenhum Salvar recente desta pessoa
     * neste registro com volta, ou o módulo não sabe voltar).
     *
     * @return array{rascunho: int, ate: string, rotulo: string}|null
     */
    public function oferta(int $businessId, int $userId, string $tipo, int $registroId): ?array
    {
        $modulo = $this->doTipo($tipo);
        $salvo = $modulo === null ? null : $this->rascunhos->ultimoParaDesfazer($businessId, $userId, $tipo, $registroId);

        return $salvo === null ? null : [
            'rascunho' => $salvo['id'],
            'ate' => $salvo['ate'],
            'rotulo' => $modulo->rotulo($salvo['volta']),
        ];
    }
}
