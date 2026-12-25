<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services\Jana;

use App\Contracts\Jana\PreencheAoLado;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Http\Controllers\OrdemController;
use Modules\ComunicacaoVisual\Http\Middleware\ComunicacaoVisualLiberado;
use Modules\ComunicacaoVisual\Services\NumeroDaOs;

/**
 * A Jana propõe a próxima etapa da OS da gráfica, e a pessoa salva na ficha da OS ao lado da conversa
 * (RUNBOOK-tela-unica §8 etapa 2 · UC-JUNICA-34/35).
 *
 * A única mudança que a ficha grava é a etapa (`POST /comunicacao-visual/api/os/{id}/etapa`); peças e
 * arquivos não se editam (charter Non-Goals). Então o rascunho tem um campo só, com a MESMA permissão
 * (`comvis.os.update_status`) e a MESMA regra de próximas etapas do `OrdemController::avancar`.
 * Não grava nada: devolve a proposta.
 */
final class EtapaDaOsAoLado implements PreencheAoLado
{
    public function tipo(): string
    {
        return 'os_grafica';
    }

    public function campos(): string
    {
        return 'etapa: '.implode(', ', array_map(
            fn (string $e) => $e.' ('.OrdemController::rotulo($e).')',
            array_diff(OrdemController::FLUXO, ['concluida']),
        )).' (entregue, não: gera a venda e fica no botão da tela)';
    }

    /** "OS-2026-00012" exato, ou só o número ("12", "OS 12"): vale se houver uma OS só com ele. */
    public function achar(int $businessId, string $referencia): ?int
    {
        $ref = trim($referencia);
        if ($businessId <= 0 || $ref === '') {
            return null;
        }
        $base = fn () => DB::table('comvis_os')->where('business_id', $businessId)->whereNull('deleted_at');
        $exata = $base()->where('numero', mb_strtoupper($ref))->pluck('id');
        if ($exata->count() === 1) {
            return (int) $exata->first();
        }
        if (preg_match('/(\d{1,5})\s*$/', $ref, $m) !== 1) {
            return null;
        }
        $achadas = $base()->where('numero', 'like', 'OS-%-'.str_pad($m[1], 5, '0', STR_PAD_LEFT))->limit(2)->pluck('id');

        return $achadas->count() === 1 ? (int) $achadas->first() : null;
    }

    public function propor(Authorizable $usuario, int $businessId, int $id, array $pedido): array
    {
        $naoAchei = ['ok' => false, 'erro' => 'Não encontrei essa OS para você mudar.'];
        $pode = $usuario->can('superadmin') || $usuario->can('comvis.os.update_status');
        if ($businessId <= 0 || $id <= 0 || ! $pode || ! ComunicacaoVisualLiberado::pacoteAtivo($businessId)) {
            return $naoAchei;
        }
        $os = DB::table('comvis_os')
            ->where('business_id', $businessId)
            ->where('id', $id)
            ->whereNull('deleted_at')
            ->first(['numero', 'status_etapa', 'parada_desde']);
        if ($os === null) {
            return $naoAchei;
        }

        $para = $pedido['etapa'] ?? null;
        if (! is_string($para) || $para === '') {
            return ['ok' => false, 'erro' => 'Diga para qual etapa a OS vai.'];
        }
        // Marcar entregue gera a venda da OS (OsConcluidaPelaTelaViraVendaTest): mexe em valor e não tem
        // volta simples. Fica na tela, pelo botão, até o Salvar saber dizer isso antes (UC-JUNICA-38).
        if ($para === 'concluida') {
            return ['ok' => false, 'erro' => "Marcar a ".NumeroDaOs::com($os->numero)." como entregue gera a venda: faça pelo botão na tela da OS."];
        }
        if ($os->parada_desde !== null && app(\Modules\ComunicacaoVisual\Services\RecursosDaGrafica::class)->ligado($businessId, 'espera_cliente')) {
            return ['ok' => false, 'erro' => "A ".NumeroDaOs::com($os->numero)." está parada esperando o cliente. Marque que ela voltou antes de mudar a etapa."];
        }
        if ($para === 'producao') { // US-COMVIS-082: sem arte aprovada e sinal pago ela não vai para a produção
            $ordem = \Modules\ComunicacaoVisual\Entities\Os::query()->where('comvis_os.business_id', $businessId)->whereKey($id)->first();
            if ($ordem !== null && ($segura = app(\Modules\ComunicacaoVisual\Services\LiberacaoDaOs::class)->oQueSegura($businessId, $ordem)) !== null) {
                return ['ok' => false, 'erro' => $segura];
            }
        }
        $atual = (string) $os->status_etapa;
        $permitidas = OrdemController::proximas($atual);
        if (! in_array($para, $permitidas, true)) {
            $erro = $permitidas === []
                ? "A ".NumeroDaOs::com($os->numero)." está ".OrdemController::rotulo($atual).' e não muda mais de etapa.'
                : "A ".NumeroDaOs::com($os->numero)." está em ".OrdemController::rotulo($atual).': o próximo passo é '
                    .implode(' ou ', array_map(fn ($e) => OrdemController::rotulo($e), $permitidas)).'.';

            return ['ok' => false, 'erro' => $erro];
        }

        return ['ok' => true, 'campos' => [[
            'campo' => 'etapa',
            'rotulo' => 'Etapa',
            'de' => $atual,
            'para' => $para,
            'de_rotulo' => OrdemController::rotulo($atual),
            'para_rotulo' => OrdemController::rotulo($para),
            // A tela da OS só avança etapa (`OrdemController::proximas`): depois de salvo, não há como voltar.
            'sem_volta' => 'Depois de salvar, a OS não volta para '.OrdemController::rotulo($atual).': a tela só avança etapa.',
        ]]];
    }
}
