<?php

declare(strict_types=1);

namespace Modules\Jana\Services\IaFora;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\RequestException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Laravel\Ai\Exceptions\FailoverableException;
use Modules\Jana\Exceptions\IaNaoRespondeu;

/**
 * Percebe na hora quando a IA para de responder (incidente 10/12 → 14/12/2026: a conta da OpenAI
 * ficou sem crédito, voltaram cerca de 1.000 HTTP 429 e ninguém soube).
 *
 * A OpenAI não tem API pública de saldo, então o sinal é a própria falha. Quem alimenta este
 * monitor é o {@see \Modules\Jana\Listeners\IaFora\ObservaRespostaDaIa}, que ouve o cliente HTTP
 * do Laravel: toda chamada da camada A (`laravel/ai`, inclusive a conversa em streaming), a sonda
 * horária do `jana:health-check` e o driver direto passam por ele. Não precisa instrumentar agente
 * por agente.
 *
 * Regras:
 *  - conta falha por motivo (sem crédito/limite 429·402, chave recusada 401·403, fora do ar 5xx ou
 *    sem conexão) numa janela curta; erro de pedido (400, 404…) não conta, é defeito nosso;
 *  - com `falhas_para_avisar` falhas dentro de `janela_minutos`, a IA passa a "fora";
 *  - o aviso de começo sai UMA vez por queda e só em horário comercial; queda que começa fora do
 *    horário é avisada pelo `jana:ia-fora` agendado quando o horário abre;
 *  - a primeira resposta boa encerra a queda e manda UM aviso de volta, se o de começo saiu.
 *
 * O estado é da conta da OpenAI, não de uma empresa: por isso a chave de cache não leva
 * business_id. Nada aqui lê ou grava dado de negócio.
 */
final class MonitorDaIa
{
    public const CHAVE_FALHAS = 'jana:ia-fora:falhas';

    public const CHAVE_ESTADO = 'jana:ia-fora:estado';

    public const TRAVA = 'jana:ia-fora:trava';

    /** O que a conversa diz enquanto a IA não responde, no lugar do erro técnico. */
    public const MENSAGEM_NA_CONVERSA = 'Não consigo responder agora: a IA que eu uso não está respondendo. '
        . 'Tente de novo daqui a pouco.';

    public const SEM_CREDITO = 'sem_credito';

    public const CHAVE_INVALIDA = 'chave_invalida';

    public const FORA_DO_AR = 'fora_do_ar';

    public function __construct(private readonly AvisoDaIaFora $aviso) {}

    /**
     * Motivo da falha pelo status HTTP. `null` = não é falha da IA (deu certo, ou foi erro do
     * nosso pedido). Status `null` = não houve resposta (sem conexão).
     */
    public static function motivoDoStatus(?int $status): ?string
    {
        return match (true) {
            $status === null => self::FORA_DO_AR,
            $status === 429, $status === 402 => self::SEM_CREDITO,
            $status === 401, $status === 403 => self::CHAVE_INVALIDA,
            $status >= 500 => self::FORA_DO_AR,
            default => null,
        };
    }

    /** A exceção é a IA de fora recusando ou sumindo (e não um defeito nosso)? */
    public static function ehFalhaDoProvedor(\Throwable $e): bool
    {
        for ($atual = $e; $atual !== null; $atual = $atual->getPrevious()) {
            if ($atual instanceof FailoverableException || $atual instanceof ConnectionException || $atual instanceof IaNaoRespondeu) {
                return true;
            }
            if ($atual instanceof RequestException && $atual->response !== null
                && self::motivoDoStatus($atual->response->status()) !== null) {
                return true;
            }
        }

        return false;
    }

    public function ligado(): bool
    {
        return (bool) config('services.jana_ia_fora.ligado', true);
    }

    /** Registra uma resposta da IA. Nunca lança: monitor não derruba a chamada que observa. */
    public function registrarResposta(?int $status, ?CarbonInterface $agora = null): void
    {
        if (! $this->ligado()) {
            return;
        }

        $agora = CarbonImmutable::instance($agora ?? now());

        try {
            $motivo = self::motivoDoStatus($status);
            $sucesso = $status !== null && $status >= 200 && $status < 300;

            // Caminho quente (toda chamada boa): sem queda e sem falha pendente, nada a fazer.
            if ($sucesso && ! Cache::has(self::CHAVE_ESTADO) && ! Cache::has(self::CHAVE_FALHAS)) {
                return;
            }
            if (! $sucesso && $motivo === null) {
                return;
            }

            Cache::lock(self::TRAVA, 10)->block(3, function () use ($sucesso, $motivo, $agora) {
                $sucesso ? $this->voltou($agora) : $this->falhou($motivo, $agora);
            });
        } catch (\Throwable $e) {
            Log::channel('single')->warning('jana:ia-fora — monitor falhou (não afeta a chamada): '
                . mb_substr($e->getMessage(), 0, 160));
        }
    }

    /** @return array{motivo: string, desde: string, falhas: int, avisado: bool}|null */
    public function estado(): ?array
    {
        $estado = Cache::get(self::CHAVE_ESTADO);

        return is_array($estado) ? $estado : null;
    }

    public function estaFora(): bool
    {
        return $this->estado() !== null;
    }

    /**
     * Manda o aviso de começo se a IA está fora, ainda não avisou e é horário comercial.
     * Chamado a cada falha e pelo `jana:ia-fora` agendado. Devolve se avisou agora.
     */
    public function tentarAvisarComeco(?CarbonInterface $agora = null): bool
    {
        $agora = CarbonImmutable::instance($agora ?? now());
        $estado = $this->estado();

        if ($estado === null || $estado['avisado'] || ! $this->horarioComercial($agora)) {
            return false;
        }

        // Uma queda = um aviso, mesmo com duas execuções ao mesmo tempo.
        if (! Cache::add('jana:ia-fora:avisado:' . $estado['desde'], true, now()->addDays(30))) {
            return false;
        }

        $estado['avisado'] = true;
        Cache::forever(self::CHAVE_ESTADO, $estado);
        $this->aviso->comecou($estado['motivo'], CarbonImmutable::parse($estado['desde']), $estado['falhas']);

        return true;
    }

    public function horarioComercial(CarbonInterface $agora): bool
    {
        $local = CarbonImmutable::instance($agora)->setTimezone((string) config('copiloto.ia_fora.fuso', 'America/Sao_Paulo'));
        $dias = (array) config('copiloto.ia_fora.dias', [1, 2, 3, 4, 5, 6]);

        return in_array($local->dayOfWeekIso, $dias, true)
            && $local->hour >= (int) config('copiloto.ia_fora.hora_inicio', 8)
            && $local->hour < (int) config('copiloto.ia_fora.hora_fim', 20);
    }

    private function falhou(string $motivo, CarbonImmutable $agora): void
    {
        $janela = (int) config('copiloto.ia_fora.janela_minutos', 10);
        $limite = $agora->subMinutes($janela)->getTimestamp();

        $falhas = array_values(array_filter(
            (array) Cache::get(self::CHAVE_FALHAS, []),
            fn ($f) => is_array($f) && ($f[0] ?? 0) >= $limite,
        ));
        $falhas[] = [$agora->getTimestamp(), $motivo];
        Cache::put(self::CHAVE_FALHAS, $falhas, now()->addMinutes($janela + 5));

        $estado = $this->estado();
        if ($estado !== null) {
            $estado['falhas']++;
            Cache::forever(self::CHAVE_ESTADO, $estado);
        } elseif (count($falhas) >= (int) config('copiloto.ia_fora.falhas_para_avisar', 5)) {
            // O motivo da queda é o que mais apareceu na janela.
            $contagem = array_count_values(array_column($falhas, 1));
            arsort($contagem);
            Cache::forever(self::CHAVE_ESTADO, [
                'motivo' => (string) array_key_first($contagem),
                'desde' => CarbonImmutable::createFromTimestamp($falhas[0][0])->toIso8601String(),
                'falhas' => count($falhas),
                'avisado' => false,
            ]);
            Log::channel('single')->alert('jana:ia-fora — a IA parou de responder', ['contagem' => $contagem]);
        }

        $this->tentarAvisarComeco($agora);
    }

    private function voltou(CarbonImmutable $agora): void
    {
        $estado = $this->estado();
        Cache::forget(self::CHAVE_ESTADO);
        Cache::forget(self::CHAVE_FALHAS);

        if ($estado === null) {
            return;
        }

        Log::channel('single')->info('jana:ia-fora — a IA voltou a responder', ['desde' => $estado['desde']]);

        if ($estado['avisado']) {
            $this->aviso->voltou($estado['motivo'], CarbonImmutable::parse($estado['desde']), $agora);
        }
    }
}
