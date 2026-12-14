<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Services\Portal;

use Illuminate\Support\Collection;
use Modules\NucleoPaciente\Entities\DiarioDoDia;
use Modules\NucleoPaciente\Entities\LembreteDoApp;
use Modules\NucleoPaciente\Entities\Paciente;

/**
 * Lembretes que a pessoa liga no app (US-ASSOC-047 · UC-AACONTA-02/03): `diario` e `remedio`.
 *
 *  - Sem linha, ou desligado, nada é enviado (nunca ligou = nunca recebe).
 *  - Desligar vale na hora: quem decide quem recebe relê esta tabela no momento do envio.
 *  - Lembrete do diário não vai para quem já registrou o dia.
 *  - Um envio por tipo e dia por pessoa (`enviado_em`).
 *  - Cada um sai no horário que a pessoa escolheu (`horario`, de meia em meia hora entre 07:00 e 21:30);
 *    sem escolha, no horário da config (UC-AACONTA-04).
 * Escopo: tudo filtra o business explicitamente (rota pública e job sem sessão — ADR 0093).
 */
final class LembretesDoApp
{
    /** @return array<string, bool> tipo => ligado */
    public function situacao(Paciente $paciente): array
    {
        $linhas = LembreteDoApp::withoutGlobalScopes() // SUPERADMIN: rota pública sem sessão; filtra pelo business do paciente.
            ->where('business_id', (int) $paciente->business_id)
            ->where('paciente_id', (int) $paciente->id)
            ->pluck('ligado', 'tipo');
        $saida = [];
        foreach (LembreteDoApp::TIPOS as $t) {
            $saida[$t] = (bool) ($linhas[$t] ?? false);
        }

        return $saida;
    }

    /** @return array<string, string> tipo => HH:MM em que o lembrete sai (o escolhido ou o da config) */
    public function horarios(Paciente $paciente): array
    {
        $linhas = LembreteDoApp::withoutGlobalScopes() // SUPERADMIN: rota pública sem sessão; filtra pelo business do paciente.
            ->where('business_id', (int) $paciente->business_id)
            ->where('paciente_id', (int) $paciente->id)
            ->pluck('horario', 'tipo');
        $saida = [];
        foreach (LembreteDoApp::TIPOS as $t) {
            $saida[$t] = (string) ($linhas[$t] ?? null ?: self::horarioPadrao());
        }

        return $saida;
    }

    /** Horários que a tela oferece: de meia em meia hora, de 07:00 a 21:30. @return list<string> */
    public static function horariosPossiveis(): array
    {
        $saida = [];
        for ($h = 7; $h <= 21; $h++) {
            $saida[] = sprintf('%02d:00', $h);
            $saida[] = sprintf('%02d:30', $h);
        }

        return $saida;
    }

    public static function horarioPadrao(): string
    {
        return (string) config('nucleopaciente.lembretes.horario', '19:30');
    }

    /** @param  ?string  $horario  HH:MM de {@see horariosPossiveis()}; nulo mantém o que estava. */
    public function mudar(Paciente $paciente, string $tipo, bool $ligado, ?string $horario = null): void
    {
        if (! in_array($tipo, LembreteDoApp::TIPOS, true)) {
            throw new \InvalidArgumentException('Tipo de lembrete desconhecido.');
        }
        if ($horario !== null && ! in_array($horario, self::horariosPossiveis(), true)) {
            throw new \InvalidArgumentException('Horário fora da lista.');
        }
        LembreteDoApp::withoutGlobalScopes() // SUPERADMIN: grava no business do PRÓPRIO paciente.
            ->updateOrCreate(
                ['business_id' => (int) $paciente->business_id, 'paciente_id' => (int) $paciente->id, 'tipo' => $tipo],
                ['ligado' => $ligado] + ($horario === null ? [] : ['horario' => $horario]),
            );
    }

    /**
     * Quem recebe hoje o lembrete do tipo, na empresa dada (antes do canal de WhatsApp).
     *
     * @param  ?string  $agora  HH:MM de agora (fuso do app); nulo = não filtra por horário
     * @return Collection<int, LembreteDoApp> ligados, de paciente não bloqueado, ainda não enviados hoje,
     *                                         cujo horário (o escolhido ou o da config) já chegou
     */
    public function quemRecebe(int $businessId, string $tipo, string $hoje, ?string $agora = null): Collection
    {
        $ligados = LembreteDoApp::withoutGlobalScopes() // SUPERADMIN: job sem sessão — empresa explícita.
            ->where('business_id', $businessId)
            ->where('tipo', $tipo)
            ->where('ligado', true)
            ->where(fn ($q) => $q->whereNull('enviado_em')->orWhere('enviado_em', '<', $hoje))
            ->orderBy('id')
            ->get();
        if ($agora !== null) {
            $padrao = self::horarioPadrao();
            // "HH:MM" com zero à esquerda compara como texto na mesma ordem do relógio.
            $ligados = $ligados->filter(fn (LembreteDoApp $l) => (($l->horario ?: $padrao) <= $agora))->values();
        }
        if ($ligados->isEmpty()) {
            return $ligados;
        }
        $ativos = Paciente::withoutGlobalScopes() // SUPERADMIN: idem.
            ->where('business_id', $businessId)->whereIn('id', $ligados->pluck('paciente_id'))->whereNull('blocked_at')
            ->pluck('id')->map('intval')->all();
        $jaRegistraram = $tipo !== 'diario' ? [] : DiarioDoDia::withoutGlobalScopes() // SUPERADMIN: idem.
            ->where('business_id', $businessId)->whereIn('paciente_id', $ativos)->where('data', $hoje)
            ->pluck('paciente_id')->map('intval')->all();

        return $ligados->filter(fn (LembreteDoApp $l) => in_array((int) $l->paciente_id, $ativos, true)
            && ! in_array((int) $l->paciente_id, $jaRegistraram, true))->values();
    }

    /** Marca o envio do dia (idempotência: o mesmo lembrete não sai duas vezes no dia). */
    public function marcarEnviado(LembreteDoApp $lembrete, string $hoje): void
    {
        LembreteDoApp::withoutGlobalScopes() // SUPERADMIN: a própria linha, no business dela.
            ->where('business_id', (int) $lembrete->business_id)->whereKey($lembrete->id)
            ->update(['enviado_em' => $hoje]);
    }
}
