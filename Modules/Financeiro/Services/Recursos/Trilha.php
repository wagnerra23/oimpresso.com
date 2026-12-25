<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Recursos;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Models\TituloBaixa;

/**
 * Trilha encadeada do Financeiro (US-FIN-101): cada registro leva a marca do anterior, então mudar, apagar ou trocar de
 * lugar uma linha quebra a corrente daquele ponto em diante. Só grava na empresa que ligou a função.
 */
final class Trilha
{
    private const INICIO = '0000000000000000000000000000000000000000000000000000000000000000';

    /** @param array<string, mixed> $dados */
    public function gravar(int $biz, string $oque, array $dados): void
    {
        if ($biz <= 0 || ! app(RecursosDoFinanceiro::class)->ligado($biz, 'trilha')) {
            return;
        }
        DB::transaction(function () use ($biz, $oque, $dados): void {
            // Um de cada vez. O número e a marca de antes vêm da própria linha travada: uma leitura comum da trilha mostraria a
            // foto do começo da transação, e duas pessoas gravariam o mesmo número.
            $opcoes = (array) json_decode((string) DB::table('fin_recursos')->where('business_id', $biz)->where('recurso', 'trilha')->lockForUpdate()->value('opcoes'), true);
            $fim = (array) ($opcoes['fim'] ?? []);
            if ($fim === [] || ! hash_equals(self::selo($biz, (int) ($fim['ordem'] ?? 0), (string) ($fim['marca'] ?? '')), (string) ($fim['selo'] ?? ''))) {
                // Sem fecho válido só a trilha vazia começa do zero. Com registros, alguém mexeu: pula um número, e a falta fica acusada.
                $ultima = DB::table('fin_trilha')->where('business_id', $biz)->orderByDesc('ordem')->lockForUpdate()->first(['ordem', 'marca']);
                $fim = $ultima === null && $fim === [] ? ['ordem' => 0, 'marca' => self::INICIO] : ['ordem' => (int) ($ultima->ordem ?? 0) + 1, 'marca' => (string) ($ultima->marca ?? self::INICIO)];
            }
            $l = ['business_id' => $biz, 'ordem' => (int) $fim['ordem'] + 1, 'oque' => $oque, 'dados' => (string) json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'user_id' => auth()->id(), 'quando' => now()->format('Y-m-d H:i:s.u'), 'anterior' => (string) $fim['marca']];
            $marca = self::marca($l);
            DB::table('fin_trilha')->insert($l + ['marca' => $marca, 'created_at' => now(), 'updated_at' => now()]);
            // O fecho novo não apaga a falta de um registro: o número seguinte sai do fecho anterior, e a conferência acha o buraco.
            $novo = ['fim' => ['ordem' => $l['ordem'], 'marca' => $marca, 'selo' => self::selo($biz, $l['ordem'], $marca)]];
            DB::table('fin_recursos')->where('business_id', $biz)->where('recurso', 'trilha')->update(['opcoes' => json_encode($novo + $opcoes), 'updated_at' => now()]);
        });
    }

    /** @return array{registros: int, quebra: int|null} quebra = a primeira ordem em que a corrente não fecha */
    public function conferir(int $biz): array
    {
        $anterior = self::INICIO;
        $ordem = 0;
        foreach (DB::table('fin_trilha')->where('business_id', $biz)->orderBy('ordem')->lazy(1000) as $l) {
            $ordem++;
            if ((int) $l->ordem !== $ordem || $l->anterior !== $anterior || self::marca((array) $l) !== $l->marca) {
                return ['registros' => $ordem, 'quebra' => $ordem];
            }
            $anterior = $l->marca;
        }

        // Apagar do fim não quebra a corrente: quem acusa é a última marca, guardada à parte e assinada com a chave do servidor.
        $fim = app(RecursosDoFinanceiro::class)->opcoes($biz, 'trilha')['fim'] ?? null;
        $inteira = $fim === null ? $ordem === 0 : (int) $fim['ordem'] === $ordem && $fim['marca'] === $anterior && hash_equals(self::selo($biz, $ordem, $anterior), (string) $fim['selo']);

        return ['registros' => $ordem, 'quebra' => $inteira ? null : $ordem + 1];
    }

    private static function selo(int $biz, int $ordem, string $marca): string
    {
        return hash_hmac('sha256', "{$biz}|{$ordem}|{$marca}", (string) config('app.key'));
    }

    public static function vigiar(): void
    {
        $campos = ['numero', 'tipo', 'status', 'plano_conta_id', 'competencia_mes', 'cliente_descricao', 'valor_total', 'valor_aberto', 'vencimento', 'aprovacao_status', 'valor_baixa', 'juros', 'multa', 'desconto', 'data_baixa', 'meio_pagamento', 'titulo_id', 'estorno_de_id'];
        $registrar = function (string $modelo, string $nome) use ($campos): void {
            $modelo::created(fn (Model $m) => app(self::class)->gravar((int) $m->getAttribute('business_id'), "{$nome} criada", ['id' => $m->getKey()] + array_intersect_key($m->getAttributes(), array_flip($campos))));
            $modelo::updated(function (Model $m) use ($nome, $campos): void {
                $mudou = array_intersect_key($m->getChanges(), array_flip($campos));
                if ($mudou !== []) {
                    app(self::class)->gravar((int) $m->getAttribute('business_id'), "{$nome} mudada", ['id' => $m->getKey(), 'de' => array_intersect_key($m->getRawOriginal(), $mudou), 'para' => $mudou]);
                }
            });
            $modelo::deleted(fn (Model $m) => app(self::class)->gravar((int) $m->getAttribute('business_id'), "{$nome} apagada", ['id' => $m->getKey()]));
        };
        $registrar(Titulo::class, 'Conta');
        $registrar(TituloBaixa::class, 'Baixa');
    }

    /** @param array<string, mixed> $l */
    private static function marca(array $l): string
    {
        return hash('sha256', implode('|', [$l['business_id'], $l['ordem'], $l['oque'], $l['dados'], $l['user_id'] ?? '', $l['quando'], $l['anterior']]));
    }
}
