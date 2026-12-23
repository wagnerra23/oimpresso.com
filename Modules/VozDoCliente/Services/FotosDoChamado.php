<?php

declare(strict_types=1);

namespace Modules\VozDoCliente\Services;

use App\Contracts\Arquivos\AnexosDoApp;
use Illuminate\Http\UploadedFile;
use Modules\VozDoCliente\Entities\Sinal;
use Throwable;

/**
 * As fotos do chamado. O arquivo mora no módulo Arquivos, pelo contrato do núcleo; o chamado guarda
 * só os ids, e a leitura passa pela permissão do chamado.
 */
final class FotosDoChamado
{
    public function __construct(private readonly AnexosDoApp $anexos) {}

    /**
     * Guarda as fotos e devolve quantas ficaram de fora. Uma foto que falha não perde o relato.
     *
     * @param  list<UploadedFile>  $fotos
     */
    public function guardar(Sinal $chamado, array $fotos): int
    {
        $ids = self::ids($chamado);
        $fora = 0;
        foreach ($fotos as $foto) {
            try {
                $id = $this->anexos->anexar((int) $chamado->business_id, Sinal::class, (int) $chamado->id, $foto);
            } catch (Throwable $e) {
                report($e);
                $id = null;
            }
            $id === null ? $fora++ : $ids[] = $id;
        }
        if ($ids !== []) {
            $chamado->forceFill(['fotos' => json_encode(array_values(array_unique($ids)))])->save();
        }

        return $fora;
    }

    /** @return list<int> */
    public static function ids(Sinal $chamado): array
    {
        $ids = json_decode((string) $chamado->getAttribute('fotos'), true);

        return is_array($ids) ? array_values(array_map('intval', $ids)) : [];
    }

    /** @return list<string> */
    public static function enderecos(Sinal $chamado): array
    {
        return array_map(fn (int $id): string => "/voz-do-cliente/{$chamado->id}/foto/{$id}", self::ids($chamado));
    }
}
