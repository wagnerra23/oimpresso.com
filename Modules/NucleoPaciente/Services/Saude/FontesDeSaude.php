<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Services\Saude;

use Illuminate\Support\Carbon;
use Modules\NucleoPaciente\Contracts\FonteDeSaudeDoApp;
use Modules\NucleoPaciente\Entities\Paciente;
use Throwable;

/**
 * Junta o que cada módulo de cuidado entrega às telas de saúde do app (contrato {@see FonteDeSaudeDoApp},
 * lista `nucleopaciente.portal_saude`). Uma fonte que falha some, sem derrubar a tela — como os cartões.
 */
class FontesDeSaude
{
    /** Programa prescrito da primeira fonte que tiver um, ou null. */
    public function exercicios(Paciente $paciente): ?array
    {
        foreach ($this->fontes() as $fonte) {
            $p = $this->tentar(fn () => $fonte->exercicios($paciente));
            if (is_array($p)) {
                return $p;
            }
        }

        return null;
    }

    /**
     * Um dia por data, juntando as fontes: crise se alguma marcou crise, a maior dor do dia, ajuda se
     * alguma disse que sim (null quando nenhuma fonte pergunta).
     *
     * @return list<array{data: string, dor: ?int, crise: bool, ajuda: ?bool}>
     */
    public function diario(Paciente $paciente, Carbon $de, Carbon $ate): array
    {
        $dias = [];
        foreach ($this->fontes() as $fonte) {
            foreach ((array) $this->tentar(fn () => $fonte->diario($paciente, $de, $ate)) as $d) {
                if (! is_array($d) || ! is_string($d['data'] ?? null)) {
                    continue;
                }
                $k = substr($d['data'], 0, 10);
                $atual = $dias[$k] ?? ['data' => $k, 'dor' => null, 'crise' => false, 'ajuda' => null];
                $dor = isset($d['dor']) ? (int) $d['dor'] : null;
                $atual['dor'] = $dor === null ? $atual['dor'] : max($dor, (int) ($atual['dor'] ?? $dor));
                $atual['crise'] = $atual['crise'] || (bool) ($d['crise'] ?? false);
                if (isset($d['ajuda'])) {
                    $atual['ajuda'] = ($atual['ajuda'] ?? false) || (bool) $d['ajuda'];
                }
                $dias[$k] = $atual;
            }
        }
        ksort($dias);

        return array_values($dias);
    }

    /** @return list<array{origem: string, pdf: string, fhir: string, envio: string}> */
    public function historicos(Paciente $paciente, string $token): array
    {
        $out = [];
        foreach ($this->fontes() as $fonte) {
            $h = $this->tentar(fn () => $fonte->historico($paciente, $token));
            if (is_array($h)) {
                $out[] = $h;
            }
        }

        return $out;
    }

    /** @return list<FonteDeSaudeDoApp> */
    private function fontes(): array
    {
        $out = [];
        foreach (array_unique((array) config('nucleopaciente.portal_saude', [])) as $classe) {
            if (! is_string($classe) || ! class_exists($classe)) {
                continue;
            }
            $obj = $this->tentar(fn () => app($classe));
            if ($obj instanceof FonteDeSaudeDoApp) {
                $out[] = $obj;
            }
        }

        return $out;
    }

    private function tentar(callable $f): mixed
    {
        try {
            return $f();
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }
}
