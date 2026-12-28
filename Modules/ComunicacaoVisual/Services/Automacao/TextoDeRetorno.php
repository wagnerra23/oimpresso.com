<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services\Automacao;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Orçamento enviado e sem resposta há DIAS dias ou mais, com o texto de retorno pronto para copiar (US-COMVIS-059).
 * O sistema NÃO manda nada: quem fala com o cliente é a pessoa. Sem IA. Tier 0 (ADR 0093): filtra o `$businessId`.
 */
final class TextoDeRetorno
{
    public const DIAS = 3;

    /** @return list<array{orcamento_id: int, numero: string, cliente: string|null, dias: int, total: float, texto: string}> */
    public function listar(int $businessId): array
    {
        return DB::table('comvis_orcamentos as q')->leftJoin('contacts as c', fn ($j) => $j->on('c.id', '=', 'q.contato_id')->on('c.business_id', '=', 'q.business_id'))
            ->where('q.business_id', $businessId)->whereNull('q.deleted_at')->where('q.status', 'enviado')->where('q.data_emissao', '<=', Carbon::today()->subDays(self::DIAS)->toDateString())
            ->where(fn ($q) => $q->whereNull('q.data_validade')->orWhere('q.data_validade', '>=', Carbon::today()->toDateString()))
            ->orderByDesc('q.total')->orderBy('q.id')->limit(20)->get(['q.id', 'q.numero', 'q.data_emissao', 'q.data_validade', 'q.total', 'c.name as cliente'])
            ->map(function ($q) {
                $nome = $q->cliente === null ? '' : ' '.explode(' ', trim((string) $q->cliente))[0];
                $vale = $q->data_validade === null ? '' : ' Ele vale até '.Carbon::parse($q->data_validade)->format('d/m').'.';

                return ['orcamento_id' => (int) $q->id, 'numero' => (string) $q->numero, 'cliente' => $q->cliente, 'dias' => (int) Carbon::parse($q->data_emissao)->diffInDays(Carbon::today()), 'total' => (float) $q->total,
                    'texto' => "Oi{$nome}, tudo bem? Passando para saber se ficou alguma dúvida no orçamento {$q->numero}, de R$ ".number_format((float) $q->total, 2, ',', '.').".{$vale} Se quiser mudar medida, material ou prazo, eu refaço."];
            })->all();
    }
}
