<?php

declare(strict_types=1);

namespace App\Services\Loja\Ia;

use App\Contracts\Ia\LimiteDeIa;
use App\Exceptions\LimiteDeIaAtingido;
use App\Services\Loja\LojaException;
use App\Support\Saude\AnaliseDeTerceiros;
use Laravel\Ai\Contracts\Agent;
use Throwable;

/**
 * A única porta das funções da loja para a IA paga: confere e conta no limite da empresa (`LimiteDeIa::usar`) e só então
 * chama. No limite, ou sem limite definido, a IA não é chamada e sobe `LimiteDeIaAtingido`, que já vira a mensagem da tela.
 * Falha do provedor não conta uso e vira recusa em português; nada aqui grava cadastro nem manda mensagem a cliente.
 */
final class IaDaLoja
{
    public function __construct(private readonly LimiteDeIa $limite) {}

    /**
     * @param  string  $funcao  vira `loja.<funcao>` no registro de uso
     * @param  list<mixed>  $anexos
     */
    public function pedir(int $businessId, int $userId, string $funcao, Agent $agente, string $pedido, array $anexos = []): mixed
    {
        if (AnaliseDeTerceiros::bloqueada($businessId)) {
            throw new LojaException('A IA fica desligada nesta empresa: ela guarda dado de saúde, que não vai a provedor de fora.');
        }
        if (config('copiloto.dry_run')) {
            throw new LojaException('A IA está em modo de teste neste servidor: nada foi enviado.');
        }
        try {
            return $this->limite->usar($businessId, 'loja.'.$funcao, fn () => $agente->prompt($pedido, $anexos), $userId);
        } catch (LimiteDeIaAtingido $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);
            throw new LojaException('A IA não respondeu agora. Tente de novo daqui a pouco; nada foi gravado.');
        }
    }

    /** Texto de uma resposta estruturada, sem o que a pessoa não deve receber: vazio vira nulo e o tamanho tem teto. */
    public static function texto(mixed $resposta, string $campo, int $maximo): ?string
    {
        $v = $resposta[$campo] ?? null;
        $v = is_scalar($v) ? trim((string) $v) : '';

        return $v === '' || strtolower($v) === 'null' ? null : mb_substr($v, 0, $maximo);
    }
}
