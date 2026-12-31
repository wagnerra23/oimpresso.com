<?php

declare(strict_types=1);

namespace Modules\Financeiro\Services\Recursos;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Events\ConnectionEvent;
use Illuminate\Database\Events\TransactionCommitted;
use Illuminate\Database\Events\TransactionCommitting;
use Illuminate\Database\Events\TransactionRolledBack;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Models\TituloBaixa;

/**
 * Trilha encadeada do Financeiro (US-FIN-101): cada registro leva a marca do anterior, então mudar, apagar ou trocar de
 * lugar uma linha quebra a corrente daquele ponto em diante. Só grava na empresa que ligou a função.
 */
final class Trilha
{
    private const INICIO = '0000000000000000000000000000000000000000000000000000000000000000';

    /** @var list<array{nivel: int, linha: array{business_id: int, oque: string, dados: string, user_id: int|string|null, quando: string}}> o que espera o fim da transação */
    private static array $fila = [];

    private static bool $escrevendo = false;

    /**
     * O registro entra no fim da transação de quem mudou a conta, logo antes de confirmar. A trava da trilha é assim sempre a
     * última: antes ela cruzava com a da numeração do pagamento, e dois recebimentos no mesmo instante se recusavam.
     *
     * @param array<string, mixed> $dados
     */
    public function gravar(int $biz, string $oque, array $dados): void
    {
        if ($biz <= 0 || ! app(RecursosDoFinanceiro::class)->ligado($biz, 'trilha')) {
            return;
        }
        $linha = ['business_id' => $biz, 'oque' => $oque, 'dados' => (string) json_encode($dados, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
            'user_id' => auth()->id(), 'quando' => now()->format('Y-m-d H:i:s.u')];
        if (DB::transactionLevel() <= self::base()) {
            $this->escrever([$linha]);

            return;
        }
        self::$fila[] = ['nivel' => DB::transactionLevel(), 'linha' => $linha];
    }

    /** Nos testes, a transação que desfaz tudo no fim conta como fora de transação. */
    private static function base(): int
    {
        return app()->runningUnitTests() ? 1 : 0;
    }

    /** Escreve o que espera. Se não der, nada da transação fica: conta mudada sem registro seria um furo na trilha. */
    private function descarregar(): void
    {
        [$linhas, self::$fila] = [array_column(self::$fila, 'linha'), []];
        usort($linhas, fn ($a, $b) => $a['business_id'] <=> $b['business_id']); // uma ordem só, se houver mais de uma empresa
        if ($linhas !== []) {
            $this->escrever($linhas);
        }
    }

    /** @param list<array{business_id: int, oque: string, dados: string, user_id: int|string|null, quando: string}> $linhas */
    private function escrever(array $linhas): void
    {
        self::$escrevendo = true;
        try {
            DB::transaction(function () use ($linhas): void {
                foreach ($linhas as $l) {
                    $this->encadear($l);
                }
            });
        } finally {
            self::$escrevendo = false;
        }
    }

    /** @param array{business_id: int, oque: string, dados: string, user_id: int|string|null, quando: string} $l */
    private function encadear(array $l): void
    {
        $biz = $l['business_id'];
        // Um de cada vez. O número e a marca de antes vêm da própria linha travada: uma leitura comum da trilha mostraria a
        // foto do começo da transação, e duas pessoas gravariam o mesmo número.
        $opcoes = (array) json_decode((string) DB::table('fin_recursos')->where('business_id', $biz)->where('recurso', 'trilha')->lockForUpdate()->value('opcoes'), true);
        $fim = (array) ($opcoes['fim'] ?? []);
        if ($fim === [] || ! hash_equals(self::selo($biz, (int) ($fim['ordem'] ?? 0), (string) ($fim['marca'] ?? '')), (string) ($fim['selo'] ?? ''))) {
            // Sem fecho válido só a trilha vazia começa do zero. Com registros, alguém mexeu: pula um número, e a falta fica acusada.
            $ultima = DB::table('fin_trilha')->where('business_id', $biz)->orderByDesc('ordem')->lockForUpdate()->first(['ordem', 'marca']);
            $fim = $ultima === null && $fim === [] ? ['ordem' => 0, 'marca' => self::INICIO] : ['ordem' => (int) ($ultima->ordem ?? 0) + 1, 'marca' => (string) ($ultima->marca ?? self::INICIO)];
        }
        $l += ['ordem' => (int) $fim['ordem'] + 1, 'anterior' => (string) $fim['marca']];
        $marca = self::marca($l);
        DB::table('fin_trilha')->insert($l + ['marca' => $marca, 'created_at' => now(), 'updated_at' => now()]);
        // O fecho novo não apaga a falta de um registro: o número seguinte sai do fecho anterior, e a conferência acha o buraco.
        $novo = ['fim' => ['ordem' => $l['ordem'], 'marca' => $marca, 'selo' => self::selo($biz, $l['ordem'], $marca)]];
        DB::table('fin_recursos')->where('business_id', $biz)->where('recurso', 'trilha')->update(['opcoes' => json_encode($novo + $opcoes), 'updated_at' => now()]);
    }

    /** A fila acompanha a transação: sai antes de confirmar, e o que foi desfeito não vira registro. */
    private static function acompanharTransacao(): void
    {
        $daqui = fn (ConnectionEvent $e): bool => ! self::$escrevendo && self::$fila !== [] && $e->connectionName === DB::getDefaultConnection();
        Event::listen(TransactionCommitting::class, function (TransactionCommitting $e) use ($daqui): void {
            if (! $daqui($e)) {
                return;
            }
            try {
                app(self::class)->descarregar();
            } catch (\Throwable $erro) {
                if ($e->connection->getPdo()->inTransaction()) {
                    $e->connection->getPdo()->rollBack(); // quem chamou recebe o erro, e a conexão não fica com a transação aberta
                }

                throw $erro;
            }
        });
        Event::listen(TransactionCommitted::class, function (TransactionCommitted $e) use ($daqui): void {
            if (! $daqui($e)) {
                return;
            }
            $nivel = $e->connection->transactionLevel();
            if ($nivel <= self::base()) {
                app(self::class)->descarregar();

                return;
            }
            self::$fila = array_map(fn (array $f) => ['nivel' => min($f['nivel'], $nivel)] + $f, self::$fila);
        });
        Event::listen(TransactionRolledBack::class, function (TransactionRolledBack $e) use ($daqui): void {
            if ($daqui($e)) {
                self::$fila = array_values(array_filter(self::$fila, fn (array $f) => $f['nivel'] <= $e->connection->transactionLevel()));
            }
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
        self::acompanharTransacao();
        $campos = ['numero', 'tipo', 'status', 'plano_conta_id', 'competencia_mes', 'cliente_descricao', 'valor_total', 'valor_aberto', 'vencimento', 'aprovacao_status', 'valor_baixa', 'juros', 'multa', 'desconto', 'data_baixa', 'meio_pagamento', 'titulo_id', 'estorno_de_id'];
        $registrar = function (string $modelo, string $nome, array $mais = []) use ($campos): void {
            $campos = [...$campos, ...$mais];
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
        $registrar(TituloBaixa::class, 'Baixa', ['observacoes']); // o motivo de desfazer mora aqui
    }

    /** @param array<string, mixed> $l */
    private static function marca(array $l): string
    {
        return hash('sha256', implode('|', [$l['business_id'], $l['ordem'], $l['oque'], $l['dados'], $l['user_id'] ?? '', $l['quando'], $l['anterior']]));
    }
}
