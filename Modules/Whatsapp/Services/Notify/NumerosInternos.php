<?php

declare(strict_types=1);

namespace Modules\Whatsapp\Services\Notify;

use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Query\Builder as QueryBuilder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Números internos da empresa no WhatsApp (US-FORJA-014): hoje, o celular do dono que recebe os
 * avisos do motor pelo canal da própria empresa. A conversa desse número não é de cliente:
 *
 *  - some da caixa de entrada (Caixa Unificada, endpoints do Inbox e app das lojas) e do disparo em massa;
 *  - o robô de menu não responde a ela e a memória de cliente não a conta;
 *  - a mensagem que o dono manda dali vai, com o texto, para {@see \App\Contracts\Atendimento\RecebeMensagemDoDono}
 *    (código curto do cartão, resumo, pergunta ou link novo; a resposta volta só ao dono).
 *
 * Celular brasileiro chega do canal com ou sem o 9 (o WhatsApp de números antigos usa 12 dígitos):
 * guardamos as duas formas, "+55DD9XXXXXXXX" e "+55DDXXXXXXXX", para casar com `customer_external_id`
 * e `phone_e164` sem normalizar a coluna na consulta.
 *
 * Tier 0 (ADR 0093): toda leitura e escrita leva o `business_id`. Antes da migration rodar (ou em
 * suíte com esquema sintético sem a tabela) nada é excluído: a ausência da tabela nunca derruba a caixa.
 */
final class NumerosInternos
{
    public const TABELA = 'whatsapp_numeros_internos';

    public const MOTIVO_DONO = 'aviso_do_dono';

    /** A tabela existe nesta conexão? Uma consulta por ciclo de vida do container. */
    public static function tabelaExiste(): bool
    {
        $chave = 'whatsapp.numeros_internos.tabela';
        if (! app()->bound($chave)) {
            app()->instance($chave, Schema::hasTable(self::TABELA));
        }

        return (bool) app($chave);
    }

    /**
     * Só os dígitos, com o 55 quando é celular brasileiro sem DDI. Null quando não é número.
     */
    public static function digitos(string $numero): ?string
    {
        $d = preg_replace('/\D+/', '', $numero) ?? '';
        if (strlen($d) < 10) {
            return null;
        }
        if (strlen($d) <= 11) {
            $d = '55'.$d;
        }

        return $d;
    }

    /**
     * Chave para comparar dois números: brasileiro vira "55" + DDD + os 8 últimos dígitos (sem o 9).
     */
    public static function chave(string $numero): ?string
    {
        $d = self::digitos($numero);
        if ($d === null) {
            return null;
        }
        if (str_starts_with($d, '55') && (strlen($d) === 12 || strlen($d) === 13)) {
            return substr($d, 0, 4).substr($d, -8);
        }

        return $d;
    }

    /** Os dois números são o mesmo celular (com ou sem o 9)? */
    public static function mesmoNumero(string $a, string $b): bool
    {
        $ca = self::chave($a);

        return $ca !== null && $ca === self::chave($b);
    }

    /**
     * As formas "+…" com que o número pode chegar do canal.
     *
     * @return list<string>
     */
    public static function formas(string $numero): array
    {
        $d = self::digitos($numero);
        if ($d === null) {
            return [];
        }
        $formas = ['+'.$d];
        if (str_starts_with($d, '55') && strlen($d) === 13 && $d[4] === '9') {
            $formas[] = '+'.substr($d, 0, 4).substr($d, 5);
        } elseif (str_starts_with($d, '55') && strlen($d) === 12 && in_array($d[4], ['6', '7', '8', '9'], true)) {
            $formas[] = '+'.substr($d, 0, 4).'9'.substr($d, 4);
        }

        return $formas;
    }

    /** Marca o celular do usuário como número interno da empresa; troca as linhas antigas dele. */
    public static function reservar(int $businessId, int $userId, string $numero, string $motivo = self::MOTIVO_DONO): void
    {
        if ($businessId <= 0 || $userId <= 0 || ! self::tabelaExiste()) {
            return;
        }
        $formas = self::formas($numero);
        if ($formas === []) {
            return;
        }

        DB::transaction(function () use ($businessId, $userId, $formas, $motivo): void {
            DB::table(self::TABELA)->where('business_id', $businessId)->where('user_id', $userId)->where('motivo', $motivo)
                ->whereNotIn('numero', $formas)->delete();
            foreach ($formas as $forma) {
                DB::table(self::TABELA)->updateOrInsert(
                    ['business_id' => $businessId, 'numero' => $forma],
                    ['user_id' => $userId, 'motivo' => $motivo, 'created_at' => now(), 'updated_at' => now()],
                );
            }
        });
    }

    /** Dono do número interno, ou null quando o número é de cliente (ou de outra empresa). */
    public static function usuarioDoNumero(int $businessId, ?string $numero, string $motivo = self::MOTIVO_DONO): ?int
    {
        if ($businessId <= 0 || $numero === null || $numero === '' || ! self::tabelaExiste()) {
            return null;
        }
        $formas = self::formas($numero);
        if ($formas === []) {
            return null;
        }
        $user = DB::table(self::TABELA)->where('business_id', $businessId)->where('motivo', $motivo)
            ->whereIn('numero', $formas)->value('user_id');

        return $user !== null ? (int) $user : null;
    }

    /**
     * A conversa é de um número interno? Olha `customer_external_id` e `phone_e164`.
     */
    public static function conversaInterna(int $businessId, ?string $customerExternalId, ?string $phoneE164 = null): bool
    {
        if (! self::tabelaExiste()) {
            return false;
        }
        $numeros = array_values(array_filter([$customerExternalId, $phoneE164], fn ($n) => is_string($n) && $n !== ''));
        if ($numeros === []) {
            return false;
        }

        return DB::table(self::TABELA)->where('business_id', $businessId)->whereIn('numero', $numeros)->exists();
    }

    /**
     * Tira da consulta de conversas as dos números internos da empresa.
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  EloquentBuilder<TModel>|QueryBuilder  $query
     * @param  string  $tabela  nome (ou alias) da tabela de conversas na consulta
     */
    public static function excluirDaConsulta(EloquentBuilder|QueryBuilder $query, int $businessId, string $tabela = 'conversations'): void
    {
        if (! self::tabelaExiste()) {
            return;
        }
        $sub = fn ($q) => $q->select('numero')->from(self::TABELA)->where('business_id', $businessId);

        $query->whereNotIn($tabela.'.customer_external_id', $sub)
            ->where(function ($q) use ($tabela, $sub): void {
                $q->whereNull($tabela.'.phone_e164')->orWhereNotIn($tabela.'.phone_e164', $sub);
            });
    }
}
