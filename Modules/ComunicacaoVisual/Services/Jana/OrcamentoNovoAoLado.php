<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services\Jana;

use App\Contracts\Jana\Ficha;
use App\Contracts\Jana\FichaAoLado;
use App\User;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Modules\ComunicacaoVisual\Http\Middleware\ComunicacaoVisualLiberado;

/**
 * O orçamento novo que a Jana preencheu pela conversa, ao lado dela (UC-JUNICA-39). O id é o do rascunho
 * (`jana_rascunhos`, tipo {@see OrcamentoNovoDaJana::TIPO}): o orçamento ainda não existe.
 *
 * Mesmos portões da calculadora com `?rascunho={id}`: pacote da empresa, quem cria orçamento e só o rascunho
 * aberto DESTA pessoa ({@see OrcamentoNovoDaJana::paraTela}). A ficha não mostra valor: o total é o da
 * calculadora, calculado no servidor ao conferir (UC-JUNICA-36). Só lê.
 */
final class OrcamentoNovoAoLado implements FichaAoLado
{
    public function tipo(): string
    {
        return OrcamentoNovoDaJana::TIPO;
    }

    public function ficha(Authorizable $usuario, int $businessId, int $id): ?Ficha
    {
        $pode = $usuario->can('superadmin') || $usuario->can('comvis.orcamento.create');
        if (! $usuario instanceof User || ! $pode || ! ComunicacaoVisualLiberado::pacoteAtivo($businessId)) {
            return null;
        }
        $r = app(OrcamentoNovoDaJana::class)->paraTela($businessId, (int) $usuario->id, $id);
        if ($r === null) {
            return null;
        }
        $itens = $r['itens'];
        $mais = count($itens) - 1;
        $area = array_sum(array_map(fn (array $i) => $i['largura_m'] * $i['altura_m'] * $i['quantidade'], $itens));

        return new Ficha(
            caminho: 'Comunicação visual › Orçamentos',
            titulo: 'Orçamento novo',
            campos: Ficha::campos([
                ['cliente', 'Cliente', (string) ($r['cliente']['nome'] ?? '')],
                ['item', 'Item', (string) ($itens[0]['descricao'] ?? '').($mais > 0 ? " e mais {$mais} ".($mais === 1 ? 'item' : 'itens') : '')],
                ['area', 'Área', $area > 0 ? number_format($area, 2, ',', '.').' m²' : ''],
                ['situacao', 'Situação', 'Preenchido pela Jana, falta salvar'],
            ]),
            href: "/comunicacao-visual?rascunho={$id}",
            rotuloDoLink: 'Abrir na calculadora',
        );
    }
}
