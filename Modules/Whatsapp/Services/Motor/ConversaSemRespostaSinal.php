<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Motor;

use App\Contracts\Motor\SinaisDoModulo;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sinal `whatsapp_sem_resposta`: conversa de WhatsApp de um contato cadastrado esperando resposta da
 * empresa há `horas` horas ou mais (onda D do gerente, fonte `responder_whatsapp` da Forja).
 *
 * A mesma regra do SLA "primeira mensagem sem resposta" (`SlaEnforcer`, gatilho
 * `first_inbound_no_reply`) na conversa canônica (`conversations` + `channels`):
 *  - canal de WhatsApp (`channels.type` começa com `whatsapp`) da própria empresa;
 *  - conversa aberta ou esperando atendente, não bloqueada, ligada a um contato (`contact_id`);
 *  - a última mensagem do cliente (`last_inbound_at`) tem `horas` horas ou mais e nenhuma resposta
 *    saiu depois dela (`last_outbound_at` vazio ou anterior).
 * Os números internos da empresa (o celular do dono, `whatsapp_numeros_internos`) ficam de fora.
 * Nunca lê o texto das mensagens: só quem, quando e quantas não lidas.
 *
 * `$hoje` é o INSTANTE da consulta (a hora importa): quem chama passa o relógio, não o começo do dia.
 * Só leitura, só a empresa pedida (`business_id` em toda consulta), tabela ausente = vazio.
 */
final class ConversaSemRespostaSinal implements SinaisDoModulo
{
    public const SINAL = 'whatsapp_sem_resposta';

    private const HORAS_PADRAO = 4;

    public function sinal(): string
    {
        return self::SINAL;
    }

    public function fatos(int $businessId, CarbonImmutable $hoje, array $parametros = []): array
    {
        if ($businessId <= 0 || ! Schema::hasTable('conversations') || ! Schema::hasTable('channels')) {
            return [];
        }
        $horas = max(1, (int) ($parametros['horas'] ?? self::HORAS_PADRAO));
        $limite = $hoje->subHours($horas)->toDateTimeString();

        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito abaixo (CLI, sem sessão)
        $q = DB::table('conversations as c')
            ->join('channels as ch', function ($j) use ($businessId): void {
                $j->on('ch.id', '=', 'c.channel_id')->where('ch.business_id', '=', $businessId);
            })
            ->where('c.business_id', $businessId)
            ->where('ch.type', 'like', 'whatsapp%')
            ->whereIn('c.status', ['open', 'awaiting_human'])
            ->whereNotNull('c.contact_id')
            ->whereNotNull('c.last_inbound_at')
            ->where('c.last_inbound_at', '<=', $limite)
            ->where(function ($w): void {
                $w->whereNull('c.last_outbound_at')->orWhereColumn('c.last_outbound_at', '<', 'c.last_inbound_at');
            });
        if (Schema::hasColumn('conversations', 'is_blocked')) {
            $q->where('c.is_blocked', false);
        }
        $colunas = ['c.id', 'c.contact_id', 'c.contact_name', 'c.customer_external_id', 'c.status', 'c.assigned_user_id', 'c.last_inbound_at', 'c.unread_count', 'ch.label as canal'];
        $temTelefone = Schema::hasColumn('conversations', 'phone_e164');
        if ($temTelefone) {
            $colunas[] = 'c.phone_e164';
        }
        $linhas = $q->orderBy('c.id')->get($colunas);
        if ($linhas->isEmpty()) {
            return [];
        }

        $internos = $this->numerosInternos($businessId);
        $fatos = [];
        foreach ($linhas as $l) {
            if (isset($internos[(string) $l->customer_external_id]) || ($temTelefone && isset($internos[(string) ($l->phone_e164 ?? '')]))) {
                continue;
            }
            $doCliente = CarbonImmutable::parse((string) $l->last_inbound_at);
            $fatos[] = [
                'referencia' => 'conversa:'.(int) $l->id,
                'dados'      => [
                    'conversa_id'         => (int) $l->id,
                    'contato_id'          => (int) $l->contact_id,
                    'nome_na_conversa'    => $l->contact_name !== null ? (string) $l->contact_name : null,
                    'canal'               => (string) $l->canal,
                    'status'              => (string) $l->status,
                    'atendente_id'        => $l->assigned_user_id !== null ? (int) $l->assigned_user_id : null,
                    'ultima_do_cliente'   => $doCliente->toDateTimeString(),
                    'horas_sem_resposta'  => (int) floor(abs($doCliente->diffInMinutes($hoje)) / 60),
                    'horas_minimo'        => $horas,
                    'nao_lidas'           => (int) $l->unread_count,
                ],
            ];
        }

        usort($fatos, static fn (array $a, array $b): int => strnatcmp($a['referencia'], $b['referencia']));

        return $fatos;
    }

    public function situacao(int $businessId, string $referencia, CarbonImmutable $hoje): ?array
    {
        $id = str_starts_with($referencia, 'conversa:') ? (int) substr($referencia, 9) : 0;
        if ($businessId <= 0 || $id <= 0 || ! Schema::hasTable('conversations')) {
            return null;
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $c = DB::table('conversations')
            ->where('business_id', $businessId)
            ->where('id', $id)
            ->first(['status', 'last_inbound_at', 'last_outbound_at']);
        if ($c === null) {
            return null;
        }

        return [
            'status'            => (string) $c->status,
            'ultima_do_cliente' => $c->last_inbound_at !== null ? CarbonImmutable::parse((string) $c->last_inbound_at)->toDateTimeString() : null,
            'ultima_resposta'   => $c->last_outbound_at !== null ? CarbonImmutable::parse((string) $c->last_outbound_at)->toDateTimeString() : null,
        ];
    }

    /** @return array<string, true> números internos da empresa (dono e equipe), como as conversas os guardam */
    private function numerosInternos(int $businessId): array
    {
        if (! Schema::hasTable('whatsapp_numeros_internos')) {
            return [];
        }
        $tenancy = 'business_id'; // marker NoMissingTenantScopeRule — filtro explícito
        $saida = [];
        foreach (DB::table('whatsapp_numeros_internos')->where('business_id', $businessId)->pluck('numero') as $n) {
            $saida[(string) $n] = true;
        }

        return $saida;
    }
}
