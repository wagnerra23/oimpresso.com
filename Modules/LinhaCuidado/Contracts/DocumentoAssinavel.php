<?php

declare(strict_types=1);

namespace Modules\LinhaCuidado\Contracts;

use Illuminate\Contracts\Auth\Authenticatable;
use Modules\LinhaCuidado\Services\Assinatura\DocumentoClinico;

/**
 * Documento clínico que se assina pelo serviço único de assinatura (US-LC-018 · ADR 0472).
 * Cada módulo dono registra o seu em {@see \Modules\LinhaCuidado\Services\Assinatura\AlvosAssinaveis}:
 * só ele sabe montar o documento e quem pode abri-lo. Fora do alcance → 404; sem direito → 403.
 */
interface DocumentoAssinavel
{
    /** Documento exato que o usuário vai assinar (só quem escreveu, ou quem responde por ele). */
    public function paraAssinar(int $id, Authenticatable $user): DocumentoClinico;

    /** Documento como está agora, para conferir se a assinatura ainda vale (leitura). */
    public function atual(int $id, Authenticatable $user): DocumentoClinico;
}