<?php

declare(strict_types=1);

namespace App\Console\Scheduling;

use Carbon\CarbonImmutable;
use Cron\CronExpression;
use Illuminate\Console\Events\CommandFinished;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Console\Events\ScheduledTaskSkipped;
use Illuminate\Console\Events\ScheduledTaskStarting;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Anota quando cada rotina de horário marcado começou, roda a que perdeu o minuto e diz
 * quais não começaram.
 *
 * Regra de segurança (há rotina que envia e que cobra): no máximo uma execução por horário
 * devido. A recuperação só vale para rotina que NUNCA começou, e a vaga é tomada por
 * INSERT com chave única antes de rodar. Rotina que começou e falhou não é repetida.
 * Também não roda fora da janela (config `agenda.recuperar_ate_minutos`) nem depois da
 * meia-noite, porque muitas usam a data de hoje.
 *
 * Só entra aqui rotina com hora fixa. As de todo minuto ou toda hora voltam sozinhas.
 */
class RegistroDaAgenda
{
    private const TABELA = 'agenda_execucoes';

    /** Atraso a partir do qual o vigia cobra. Maior que a janela de recuperação. */
    public const TOLERANCIA_MINUTOS = 90;

    public function iniciou(ScheduledTaskStarting $e): void
    {
        $this->semDerrubar(fn () => $this->gravar($e->task, 'iniciada', CarbonImmutable::now()));
    }

    public function terminou(ScheduledTaskFinished $e): void
    {
        if (! $e->task->runInBackground) {
            $this->semDerrubar(fn () => $this->gravar($e->task, $this->desfecho($e->task)));
        }
    }

    public function falhou(ScheduledTaskFailed $e): void
    {
        $this->semDerrubar(fn () => $this->gravar($e->task, 'falhou'));
    }

    public function pulou(ScheduledTaskSkipped $e): void
    {
        $this->semDerrubar(fn () => $this->gravar($e->task, 'desligada'));
    }

    public function comandoTerminou(CommandFinished $e): void
    {
        if ($e->command === 'schedule:run') {
            $this->semDerrubar(fn () => $this->anotarEstreias(app(Schedule::class)));
            $this->semDerrubar(fn () => $this->recuperar(app(Schedule::class)));
        }
    }

    /**
     * Anota a primeira vez que o agendador viu cada rotina de hora fixa. Rotina nova não é
     * cobrada nem recuperada por um horário em que ainda não existia (incidente 2026-12-22:
     * `team-mcp:retention-prune` entrou no main às 08:15 e o vigia cobrou as 04:15).
     * Rotina que já tem execução anotada estreia no marco zero, para o deploy deste código
     * não cegar o vigia das rotinas antigas. Depois da primeira passada custa uma leitura.
     */
    public function anotarEstreias(Schedule $schedule): void
    {
        $marco = $this->marcoZero();

        if ($marco === null) {
            return;
        }

        $eventos = $this->acompanhadas($schedule);
        $chaves = [];

        foreach ($eventos as $evento) {
            $chaves[] = $this->chave($evento);
            $chaves[] = $this->chaveEstreia($evento);
        }

        $existentes = DB::table(self::TABELA)->whereIn('chave', $chaves)->distinct()->pluck('chave')->flip();
        $agora = CarbonImmutable::now()->startOfMinute();

        foreach ($eventos as $evento) {
            if ($existentes->has($this->chaveEstreia($evento))) {
                continue;
            }

            DB::table(self::TABELA)->insertOrIgnore([
                'chave' => $this->chaveEstreia($evento),
                'comando' => mb_substr($this->nome($evento), 0, 500),
                'devido_em' => ($existentes->has($this->chave($evento)) ? $marco : $agora)->toDateTimeString(),
                'situacao' => 'estreia',
            ]);
        }
    }

    /**
     * Roda o que perdeu o minuto. Chamado quando o `schedule:run` termina, depois das
     * rotinas do minuto: o `flock` do cron garante que não há outro em andamento.
     *
     * @return list<string> comandos recuperados
     */
    public function recuperar(Schedule $schedule): array
    {
        $janela = (int) config('agenda.recuperar_ate_minutos');
        $marco = $janela > 0 ? $this->marcoZero() : null;

        if ($marco === null || (Schedule::$pausable && cache()->get('illuminate:schedule:paused', false))) {
            return [];
        }

        $recuperadas = [];
        $eventos = $this->acompanhadas($schedule);
        $estreias = $this->estreias($eventos);

        foreach ($eventos as $evento) {
            // Um deploy pode começar enquanto a rotina anterior roda.
            if (app()->isDownForMaintenance()) {
                break;
            }

            $agora = CarbonImmutable::now();
            $devido = $this->devidoEm($evento, $agora);
            $fuso = $evento->timezone ?: config('app.timezone');

            if ($devido >= $agora->startOfMinute()
                || $devido < $agora->subMinutes($janela)
                || ! $devido->setTimezone($fuso)->isSameDay($agora->setTimezone($fuso))
                || $devido <= $this->inicio($evento, $marco, $estreias)
                || $this->registro($evento, $devido) !== null
                || ! $evento->filtersPass(app())
                || ! $this->tomarVaga($evento, $devido, $agora)) {
                continue;
            }

            $nome = $this->nome($evento);
            Log::channel('single')->warning("Agenda: rodando rotina que perdeu o horário de {$devido->format('H:i')} — {$nome}");
            $recuperadas[] = $nome;

            try {
                $evento->run(app());
                $situacao = $evento->runInBackground ? 'iniciada' : $this->desfecho($evento);
            } catch (Throwable $erro) {
                $situacao = 'falhou';
                report($erro);
            }

            $this->semDerrubar(fn () => $this->linha($evento, $devido)->update([
                'situacao' => $situacao,
                'terminado_em' => CarbonImmutable::now()->toDateTimeString(),
            ]));
        }

        return $recuperadas;
    }

    /**
     * Rotinas cujo último horário (nas últimas 26 h, para o vigia diário ver cada falta
     * uma vez) passou da tolerância sem que tenham começado.
     *
     * @return array{marco: string, acompanhadas: int, nao_comecaram: list<array{comando: string, devido_em: string, motivo: string}>}
     */
    public function vigiar(Schedule $schedule): array
    {
        $marco = $this->marcoZero() ?? throw new \RuntimeException('agenda_execucoes sem marco zero: nada foi medido');
        $limite = CarbonImmutable::now()->subMinutes(self::TOLERANCIA_MINUTOS);
        $eventos = $this->acompanhadas($schedule);
        $estreias = $this->estreias($eventos);
        $faltas = [];

        foreach ($eventos as $evento) {
            $devido = $this->devidoEm($evento, $limite);

            if ($devido <= $this->inicio($evento, $marco, $estreias) || $devido < CarbonImmutable::now()->subHours(26)) {
                continue;
            }

            $situacao = $this->registro($evento, $devido);

            // Sem registro e com o filtro fechado: está desligada por configuração.
            if ($situacao === null && ! $evento->filtersPass(app())) {
                continue;
            }

            if ($situacao === null || $situacao === 'travada') {
                $faltas[] = [
                    'comando' => $this->nome($evento),
                    'devido_em' => $devido->format('Y-m-d H:i'),
                    'motivo' => $situacao === null ? 'não começou' : 'a execução anterior ainda segurava a trava',
                ];
            }
        }

        return ['marco' => $marco->toDateTimeString(), 'acompanhadas' => count($eventos), 'nao_comecaram' => $faltas];
    }

    /** @return list<Event> com hora fixa e deste ambiente, pelo horário devido */
    private function acompanhadas(Schedule $schedule): array
    {
        $agora = CarbonImmutable::now();

        return collect($schedule->events())
            ->filter(fn (Event $e) => $this->temHoraFixa($e) && $e->runsInEnvironment(app()->environment()))
            ->sortBy(fn (Event $e) => $this->devidoEm($e, $agora)->getTimestamp())
            ->values()
            ->all();
    }

    private function temHoraFixa(Event $evento): bool
    {
        [$minuto, $hora] = explode(' ', $evento->expression) + [1 => '*'];

        return ctype_digit($minuto) && $hora !== '*' && $this->nome($evento) !== '';
    }

    private function devidoEm(Event $evento, CarbonImmutable $ate): CarbonImmutable
    {
        $fuso = $evento->timezone ?: config('app.timezone');
        $fuso = $fuso instanceof \DateTimeZone ? $fuso->getName() : $fuso;

        return CarbonImmutable::instance((new CronExpression($evento->expression))->getPreviousRunDate($ate, 0, true, $fuso))
            ->setTimezone(config('app.timezone'));
    }

    /** Comando sem o caminho do PHP; para Job ou closure, o nome dado. Vazio = sem identidade. */
    private function nome(Event $evento): string
    {
        if ($evento->command !== null) {
            return trim((string) preg_replace('/^.*?[\'"]?artisan[\'"]?\s+/', '', $evento->command));
        }

        return (string) $evento->description;
    }

    private function chave(Event $evento): string
    {
        return sha1($this->nome($evento));
    }

    private function chaveEstreia(Event $evento): string
    {
        return sha1('estreia|'.$this->nome($evento));
    }

    /**
     * @param  list<Event>  $eventos
     * @return \Illuminate\Support\Collection<string, string> chave da estreia => quando
     */
    private function estreias(array $eventos)
    {
        return DB::table(self::TABELA)
            ->whereIn('chave', array_map(fn (Event $e) => $this->chaveEstreia($e), $eventos))
            ->pluck('devido_em', 'chave');
    }

    /** O mais tarde entre o marco zero e a estreia. Sem estreia anotada vale o marco. */
    private function inicio(Event $evento, CarbonImmutable $marco, $estreias): CarbonImmutable
    {
        $estreia = $estreias->get($this->chaveEstreia($evento));

        return $estreia ? max($marco, CarbonImmutable::parse($estreia)) : $marco;
    }

    private function linha(Event $evento, CarbonImmutable $devido)
    {
        return DB::table(self::TABELA)
            ->where('chave', $this->chave($evento))
            ->where('devido_em', $devido->toDateTimeString());
    }

    /**
     * Situação do horário devido. Um início posterior conta como feito: cobre a rotina que
     * mudou de horário no meio do dia e já tinha rodado no horário antigo.
     */
    private function registro(Event $evento, CarbonImmutable $devido): ?string
    {
        return $this->linha($evento, $devido)->value('situacao')
            ?? DB::table(self::TABELA)
                ->where('chave', $this->chave($evento))
                ->where('iniciado_em', '>=', $devido->toDateTimeString())
                ->value('situacao');
    }

    private function tomarVaga(Event $evento, CarbonImmutable $devido, CarbonImmutable $agora): bool
    {
        return DB::table(self::TABELA)->insertOrIgnore([
            'chave' => $this->chave($evento),
            'comando' => mb_substr($this->nome($evento), 0, 500),
            'devido_em' => $devido->toDateTimeString(),
            'iniciado_em' => $agora->toDateTimeString(),
            'situacao' => 'iniciada',
            'recuperada' => true,
        ]) === 1;
    }

    private function gravar(Event $evento, string $situacao, ?CarbonImmutable $inicio = null): void
    {
        if (! $this->temHoraFixa($evento)) {
            return;
        }

        $devido = $this->devidoEm($evento, CarbonImmutable::now());
        $campos = ['situacao' => $situacao, 'comando' => mb_substr($this->nome($evento), 0, 500)];
        $campos += $inicio ? ['iniciado_em' => $inicio->toDateTimeString()] : ['terminado_em' => CarbonImmutable::now()->toDateTimeString()];

        DB::table(self::TABELA)->updateOrInsert(
            ['chave' => $this->chave($evento), 'devido_em' => $devido->toDateTimeString()],
            $campos,
        );
    }

    private function desfecho(Event $evento): string
    {
        return match (true) {
            (bool) $evento->skippedBecauseOverlapping => 'travada',
            (int) $evento->exitCode !== 0 => 'falhou',
            default => 'concluida',
        };
    }

    private function marcoZero(): ?CarbonImmutable
    {
        $marco = DB::table(self::TABELA)->where('chave', 'marco-zero')->value('devido_em');

        return $marco ? CarbonImmutable::parse($marco) : null;
    }

    /** O registro nunca impede a rotina de rodar. */
    private function semDerrubar(callable $gravar): void
    {
        try {
            $gravar();
        } catch (Throwable $erro) {
            report($erro);
        }
    }
}
