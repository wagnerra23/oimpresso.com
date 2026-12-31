<?php

declare(strict_types=1);

namespace Modules\Crm\Services\Vendas;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/** Tarefas do negócio (US-CRM-100): próxima ação, com dono e prazo. Tarefa feita guarda quem fez e o resultado. */
final class TarefasDoNegocio
{
    public const TIPOS = ['retorno' => 'Retorno', 'ligacao' => 'Ligação', 'reuniao' => 'Reunião', 'demonstracao' => 'Demonstração', 'proposta' => 'Proposta', 'aviso' => 'Aviso'];

    public function criar(int $businessId, int $dealId, string $tipo, string $titulo, Carbon $venceEm, int $responsavelId, ?string $regra = null, ?string $link = null): int
    {
        if (! isset(self::TIPOS[$tipo]) || trim($titulo) === '') {
            throw new \DomainException('Diga o que é para fazer.');
        }
        $link = trim((string) $link);
        if ($link !== '' && ! preg_match('#^https://[^\s<>"\']+$#', $link)) {
            throw new \DomainException('O link precisa começar com https://.');
        }
        abort_unless(DB::table('users')->where('business_id', $businessId)->where('id', $responsavelId)->exists(), 404);

        return (int) DB::table('crm_negocio_tarefas')->insertGetId([
            'business_id' => $businessId, 'deal_id' => $dealId, 'tipo' => $tipo, 'titulo' => mb_substr(trim($titulo), 0, 191), 'link' => $link !== '' ? mb_substr($link, 0, 500) : null,
            'vence_em' => $venceEm, 'responsavel_id' => $responsavelId, 'regra' => $regra, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    /** A regra não cria outra tarefa igual enquanto a primeira está aberta. */
    public function pelaRegra(int $businessId, int $dealId, string $regra, string $tipo, string $titulo, Carbon $venceEm, int $responsavelId): ?int
    {
        return DB::transaction(function () use ($businessId, $dealId, $regra, $tipo, $titulo, $venceEm, $responsavelId) {
            DB::table('crm_deals')->where('business_id', $businessId)->where('id', $dealId)->lockForUpdate()->value('id');
            if (DB::table('crm_negocio_tarefas')->where('business_id', $businessId)->where('deal_id', $dealId)->where('regra', $regra)->whereNull('feita_em')->exists()) {
                return null;
            }

            return $this->criar($businessId, $dealId, $tipo, $titulo, $venceEm, $responsavelId, $regra);
        });
    }

    public function concluir(int $businessId, int $dealId, int $id, ?string $resultado, int $userId): void
    {
        DB::transaction(function () use ($businessId, $dealId, $id, $resultado, $userId) {
            $t = DB::table('crm_negocio_tarefas')->where('business_id', $businessId)->where('deal_id', $dealId)->where('id', $id)->lockForUpdate()->first();
            abort_if($t === null, 404);
            if ($t->feita_em !== null) {
                return; // segundo clique
            }
            $agora = now();
            DB::table('crm_negocio_tarefas')->where('id', $id)->update(['feita_em' => $agora, 'feita_por' => $userId, 'resultado' => $resultado !== null ? mb_substr(trim($resultado), 0, 1000) : null, 'updated_at' => $agora]);
            if ($t->tipo !== 'aviso') { // o primeiro retorno é a primeira tarefa feita por gente
                DB::table('crm_deals')->where('business_id', $businessId)->where('id', $dealId)->whereNull('primeiro_retorno_em')->update(['primeiro_retorno_em' => $agora]);
            }
            HistoriaDoNegocio::anotar($businessId, $dealId, 'tarefa', trim('Tarefa feita: '.$t->titulo.($resultado ? '. '.$resultado : '')), null, $userId);
        });
    }

    /**
     * Negócio ganho ou perdido: o que o sistema marcou para a venda não fica cobrando ninguém. O que a pessoa
     * marcou à mão continua, porque ligar de novo em seis meses pode ser de propósito.
     */
    public static function encerrar(int $businessId, int $dealId, bool $ganho): void
    {
        DB::table('crm_negocio_tarefas')->where('business_id', $businessId)->where('deal_id', $dealId)->whereNull('feita_em')
            ->when($ganho, fn ($q) => $q->where('regra', 'primeiro_retorno'), fn ($q) => $q->whereNotNull('regra'))
            ->update(['feita_em' => now(), 'feita_por' => null, 'resultado' => $ganho ? 'Encerrada: negócio ganho' : 'Encerrada: negócio perdido', 'updated_at' => now()]);
    }

    public function remarcar(int $businessId, int $dealId, int $id, Carbon $venceEm, int $userId): void
    {
        $t = DB::table('crm_negocio_tarefas')->where('business_id', $businessId)->where('deal_id', $dealId)->where('id', $id)->whereNull('feita_em')->first();
        abort_if($t === null, 404);
        DB::table('crm_negocio_tarefas')->where('id', $id)->update(['vence_em' => $venceEm, 'updated_at' => now()]);
        HistoriaDoNegocio::anotar($businessId, $dealId, 'tarefa', 'Tarefa remarcada: '.$t->titulo, ['de' => (string) $t->vence_em, 'para' => $venceEm->toDateTimeString()], $userId);
    }

    /**
     * Atrasadas e de hoje, na ordem em que vencem.
     *
     * @param  list<int>|null  $responsaveis
     * @return list<array<string, mixed>>
     */
    public function pendentes(int $businessId, ?array $responsaveis, Carbon $ate): array
    {
        return DB::table('crm_negocio_tarefas as t')->join('crm_deals as d', 'd.id', '=', 't.deal_id')
            ->leftJoin('users as u', 'u.id', '=', 't.responsavel_id')
            ->where('t.business_id', $businessId)->where('d.business_id', $businessId)->whereNull('d.deleted_at')->whereNull('t.feita_em')
            ->where('t.vence_em', '<=', $ate)
            ->when($responsaveis !== null, fn ($q) => $q->whereIn('t.responsavel_id', $responsaveis ?: [0]))
            ->orderBy('t.vence_em')->limit(200)
            ->get(['t.id', 't.deal_id', 't.tipo', 't.titulo', 't.vence_em', 't.link', 'd.titulo as negocio', 'u.first_name as responsavel'])
            ->map(fn ($t) => ['id' => (int) $t->id, 'negocio_id' => (int) $t->deal_id, 'negocio' => (string) $t->negocio, 'tipo' => (string) $t->tipo, 'titulo' => (string) $t->titulo, 'link' => $t->link,
                'vence_em' => Carbon::parse($t->vence_em)->toIso8601String(), 'atrasada' => Carbon::parse($t->vence_em)->isPast(), 'responsavel' => (string) $t->responsavel])->all();
    }
}
