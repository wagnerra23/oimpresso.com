<?php

declare(strict_types=1);

namespace Modules\NucleoPaciente\Services\Portal;

use Modules\NucleoPaciente\Contracts\AutorizacoesDoPortal;
use Modules\NucleoPaciente\Entities\Paciente;
use Throwable;

/**
 * Autorizações dos outros donos na tela de autorizações do app (ADR 0488 D4 · US-NP-018 passo d). Lê a
 * lista `nucleopaciente.portal_autorizacoes` (classes {@see AutorizacoesDoPortal}). Uma origem que falha
 * some da tela, sem derrubar o app.
 */
class AutorizacoesDasOrigens
{
    /** @return list<array{origem: string, finalidade: string, titulo: string, detalhe: string, ativo: bool, mudavel: bool, origem_nome: string}> */
    public function lista(Paciente $paciente): array
    {
        $saida = [];
        foreach ($this->origens() as $o) {
            try {
                foreach ($o->autorizacoes($paciente) as $a) {
                    $saida[] = ['origem' => $o->origem()] + $a;
                }
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $saida;
    }

    /** null = origem desconhecida; false = não mudou (finalidade fora ou não mudável); true = gravado. */
    public function mudar(Paciente $paciente, string $origem, string $finalidade, bool $ligar): ?bool
    {
        foreach ($this->origens() as $o) {
            if ($o->origem() === $origem) {
                return $o->mudar($paciente, $finalidade, $ligar);
            }
        }

        return null;
    }

    /** @return list<AutorizacoesDoPortal> */
    private function origens(): array
    {
        $lista = [];
        foreach (array_unique((array) config('nucleopaciente.portal_autorizacoes', [])) as $classe) {
            if (is_string($classe) && class_exists($classe)) {
                $obj = app($classe);
                if ($obj instanceof AutorizacoesDoPortal) {
                    $lista[] = $obj;
                }
            }
        }

        return $lista;
    }
}
