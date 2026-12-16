<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services\Jana;

use App\Contracts\Jana\Ficha;
use App\Contracts\Jana\FichaAoLado;
use App\User;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Carbon;
use Modules\ComunicacaoVisual\Http\Controllers\OrdemController;
use Modules\ComunicacaoVisual\Http\Middleware\ComunicacaoVisualLiberado;
use Modules\ComunicacaoVisual\Services\FichaDaOs;

/** A OS da gráfica (`comvis_os`) ao lado da conversa da Jana, com os portões de `/comunicacao-visual/ordens/{id}`. */
final class OsAoLado implements FichaAoLado
{
    public function __construct(private readonly FichaDaOs $fichas) {}

    public function tipo(): string
    {
        return 'os_grafica';
    }

    public function ficha(Authorizable $usuario, int $businessId, int $id): ?Ficha
    {
        $pode = $usuario->can('superadmin') || $usuario->can('comvis.os.view') || $usuario->can('comvis.os.update_status');
        if (! $usuario instanceof User || ! $pode || ! ComunicacaoVisualLiberado::pacoteAtivo($businessId)) {
            return null;
        }
        $f = $this->fichas->montar($businessId, $id, (int) $usuario->id);
        if ($f === null) {
            return null;
        }

        $os = $f['os'];
        $mais = count($f['itens']) - 1;

        return new Ficha(
            caminho: 'Comunicação visual › Ordens de serviço',
            titulo: 'OS '.preg_replace('/^OS[\s-]*/i', '', $os['numero']),
            campos: Ficha::campos([
                ['cliente', 'Cliente', (string) $os['cliente']],
                ['item', 'Item', ($f['itens'][0]['descricao'] ?? '').($mais > 0 ? " e mais {$mais} ".($mais === 1 ? 'item' : 'itens') : '')],
                ['prazo', 'Prazo', $os['prazo'] !== null ? Carbon::parse($os['prazo'])->format('d/m/Y') : ''],
                ['etapa', 'Etapa', OrdemController::rotulo($os['etapa'])],
                ['venda', 'Venda', (string) ($f['venda']['numero'] ?? '')],
            ]),
            href: "/comunicacao-visual/ordens/{$id}",
            rotuloDoLink: 'Abrir na Comunicação visual',
        );
    }
}
