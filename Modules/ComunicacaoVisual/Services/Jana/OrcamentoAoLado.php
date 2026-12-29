<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services\Jana;

use App\Contracts\Jana\Ficha;
use App\Contracts\Jana\FichaAoLado;
use App\User;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Http\Middleware\ComunicacaoVisualLiberado;

/**
 * O orçamento da gráfica (`comvis_orcamentos`) ao lado da conversa da Jana (UC-JUNICA-30), com os
 * portões de reabrir o orçamento em `/comunicacao-visual?orcamento={id}`: pacote da empresa e
 * `comvis.orcamento.view` ou `comvis.orcamento.create` (quem só vê OS não vê orçamento).
 *
 * Só lê. Tier 0 (ADR 0093): `business_id` explícito em toda consulta, inclusive no cliente e nos
 * itens; apagado ou de outra empresa = null, sem dizer qual.
 */
final class OrcamentoAoLado implements FichaAoLado
{
    private const SITUACAO = [
        'rascunho' => 'Rascunho',
        'enviado' => 'Enviado ao cliente',
        'aprovado' => 'Aprovado',
        'recusado' => 'Recusado',
        'expirado' => 'Expirado',
    ];

    public function tipo(): string
    {
        return 'orcamento_grafica';
    }

    public function ficha(Authorizable $usuario, int $businessId, int $id): ?Ficha
    {
        $pode = $usuario->can('superadmin') || $usuario->can('comvis.orcamento.view') || $usuario->can('comvis.orcamento.create');
        if (! $usuario instanceof User || ! $pode || ! ComunicacaoVisualLiberado::pacoteAtivo($businessId)) {
            return null;
        }

        $o = DB::table('comvis_orcamentos as o')
            ->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'o.contato_id')->where('c.business_id', $businessId))
            ->where('o.business_id', $businessId)
            ->whereNull('o.deleted_at')
            ->where('o.id', $id)
            ->first(['o.numero', 'o.status', 'o.total', 'o.data_emissao', 'o.data_validade', 'o.data_prazo', 'c.name as cliente']);
        if ($o === null) {
            return null;
        }

        $itens = DB::table('comvis_orcamento_itens')
            ->where('business_id', $businessId)
            ->where('orcamento_id', $id)
            ->orderBy('ordem')
            ->orderBy('id')
            ->get(['descricao', 'area_m2']);
        $area = (float) $itens->sum(fn ($i) => (float) $i->area_m2);
        $mais = $itens->count() - 1;
        $data = fn ($v) => $v ? Carbon::parse($v)->format('d/m/Y') : '';

        return new Ficha(
            caminho: 'Comunicação visual › Orçamentos',
            titulo: 'Orçamento '.preg_replace('/^ORC[\s-]*/i', '', (string) $o->numero),
            campos: Ficha::campos([
                ['cliente', 'Cliente', (string) $o->cliente],
                ['item', 'Item', (string) ($itens->first()->descricao ?? '').($mais > 0 ? " e mais {$mais} ".($mais === 1 ? 'item' : 'itens') : '')],
                ['area', 'Área', $area > 0 ? number_format($area, 2, ',', '.').' m²' : ''],
                ['valor', 'Valor', Ficha::reais($o->total)],
                ['data', 'Data', $data($o->data_emissao)],
                ['validade', 'Válido até', $data($o->data_validade)],
                // UC-JUNICA-38: o prazo entra na linha do que mudou e no Desfazer da conversa.
                ['prazo', 'Prazo de entrega', $data($o->data_prazo)],
                ['situacao', 'Situação', self::SITUACAO[$o->status] ?? (string) $o->status],
            ]),
            href: "/comunicacao-visual?orcamento={$id}",
            rotuloDoLink: 'Abrir na Comunicação visual',
        );
    }
}
