<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Services\Portal;

use DateTimeImmutable;
use DateTimeZone;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\NucleoPaciente\Entities\DiarioDoDia;
use Modules\NucleoPaciente\Entities\Paciente;

/**
 * Diário do dia no app do paciente (US-ASSOC-039 · UC-AAHOJE, UC-AAMAIS, UC-AACRISE). Vale para qualquer
 * paciente do núcleo, com ou sem clínica: o registro é da pessoa (`np_diario`).
 *
 * Invariantes:
 *  - UM registro por paciente e dia civil (fuso de São Paulo); mandar de novo no mesmo dia troca a dor, sem
 *    criar outro (UNIQUE no banco). Envio com a chave já aplicada ao dia não grava nada.
 *  - Só a dor é obrigatória no registro do dia. As perguntas opcionais vêm uma por vez e cada resposta é
 *    gravada sozinha; pular não grava nada, nem marca de falta. Resposta fora da lista fechada é recusada.
 *  - "Estou em crise" marca o dia em um toque, sem formulário; a dor pode ficar sem valor.
 *  - Nada de sequência, ranking ou cobrança: o serviço não conta dias faltando.
 *  - Escopo: tudo filtra pelo business do paciente, que veio assinado no token (ADR 0093).
 */
final class DiarioDoApp
{
    public const FUSO = 'America/Sao_Paulo';

    /** Dia civil de hoje no fuso do app. */
    public static function hoje(): string
    {
        return (new DateTimeImmutable('now'))->setTimezone(new DateTimeZone(self::FUSO))->format('Y-m-d');
    }

    /**
     * Perguntas opcionais da config, na ordem da tela.
     *
     * @return array<string, array{titulo: string, opcoes: array<string, string>}>
     */
    public function perguntas(): array
    {
        $saida = [];
        foreach ((array) config('nucleopaciente.diario.perguntas', []) as $chave => $p) {
            if (! is_string($chave) || ! is_array($p) || ! is_array($p['opcoes'] ?? null)) {
                continue;
            }
            $saida[$chave] = ['titulo' => (string) ($p['titulo'] ?? $chave), 'opcoes' => array_map('strval', $p['opcoes'])];
        }

        return $saida;
    }

    public function deHoje(Paciente $paciente): ?DiarioDoDia
    {
        return $this->doDia($paciente, self::hoje());
    }

    /**
     * Registra (ou troca) a dor de hoje.
     *
     * @return array{dia: DiarioDoDia, criado: bool}
     */
    public function registrarDor(Paciente $paciente, int $dor, ?string $chave): array
    {
        if ($dor < 0 || $dor > 10) {
            throw ValidationException::withMessages(['dor' => 'Escolha a dor de 0 a 10.']);
        }
        $chave = $chave !== null && $chave !== '' ? $chave : null;
        $hoje = $this->deHoje($paciente);
        if ($chave !== null && $hoje !== null && $hoje->client_key === $chave) {
            return ['dia' => $hoje, 'criado' => false];
        }

        return $this->gravar($paciente, ['dor' => $dor, 'client_key' => $chave]);
    }

    /**
     * Uma resposta opcional (uma pergunta por vez). Fora da lista: 422 e nada é gravado.
     *
     * @return array{dia: DiarioDoDia, criado: bool}
     */
    public function responder(Paciente $paciente, string $pergunta, string $opcao): array
    {
        $perguntas = $this->perguntas();
        if (! isset($perguntas[$pergunta]) || ! array_key_exists($opcao, $perguntas[$pergunta]['opcoes'])) {
            throw ValidationException::withMessages(['resposta' => 'Escolha uma das opções.']);
        }

        return DB::transaction(function () use ($paciente, $pergunta, $opcao): array {
            $dia = $this->doDia($paciente, self::hoje(), true);
            if ($dia === null) {
                // As perguntas vêm depois do registro do dia (UC-AAMAIS-01): sem ele, nada é gravado.
                throw ValidationException::withMessages(['resposta' => 'Marque a dor de hoje primeiro.']);
            }
            $respostas = (array) ($dia->respostas ?? []);
            $respostas[$pergunta] = $opcao;

            return $this->gravar($paciente, ['respostas' => $respostas]);
        });
    }

    /** @return array{dia: DiarioDoDia, criado: bool} "Estou em crise" — um toque, sem formulário. */
    public function marcarCrise(Paciente $paciente): array
    {
        return $this->gravar($paciente, ['crise' => true]);
    }

    /**
     * O que a tela mostra do dia: a dor, a crise e as respostas já dadas (para retomar de onde parou).
     *
     * @return array{data: string, dor: ?int, crise: bool, respostas: array<string, string>}|null
     */
    public function resumo(?DiarioDoDia $dia): ?array
    {
        if ($dia === null) {
            return null;
        }

        return ['data' => $dia->data->toDateString(), 'dor' => $dia->dor, 'crise' => (bool) $dia->crise, 'respostas' => (array) ($dia->respostas ?? [])];
    }

    /**
     * @param  array<string, mixed>  $campos
     * @return array{dia: DiarioDoDia, criado: bool}
     */
    private function gravar(Paciente $paciente, array $campos): array
    {
        try {
            return $this->gravarUmaVez($paciente, $campos);
        } catch (UniqueConstraintViolationException) {
            // Dois envios ao mesmo tempo no mesmo dia: o segundo vira troca do primeiro.
            return $this->gravarUmaVez($paciente, $campos);
        }
    }

    /**
     * @param  array<string, mixed>  $campos
     * @return array{dia: DiarioDoDia, criado: bool}
     */
    private function gravarUmaVez(Paciente $paciente, array $campos): array
    {
        return DB::transaction(function () use ($paciente, $campos): array {
            $data = self::hoje();
            $dia = $this->doDia($paciente, $data, true);
            if ($dia === null) {
                $dia = DiarioDoDia::withoutGlobalScopes() // SUPERADMIN: grava no business do PRÓPRIO paciente (rota pública, sem sessão).
                    ->create(['business_id' => (int) $paciente->business_id, 'paciente_id' => (int) $paciente->id, 'data' => $data] + $campos);

                return ['dia' => $dia, 'criado' => true];
            }
            $dia->fill($campos)->save();

            return ['dia' => $dia, 'criado' => false];
        });
    }

    private function doDia(Paciente $paciente, string $data, bool $travar = false): ?DiarioDoDia
    {
        $q = DiarioDoDia::withoutGlobalScopes() // SUPERADMIN: rota pública sem sessão; filtra pelo business do paciente.
            ->where('business_id', (int) $paciente->business_id)
            ->where('paciente_id', (int) $paciente->id)
            ->where('data', $data);
        if ($travar) {
            $q->lockForUpdate();
        }

        return $q->first();
    }
}
