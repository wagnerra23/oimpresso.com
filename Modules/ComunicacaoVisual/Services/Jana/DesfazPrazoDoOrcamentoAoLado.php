<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services\Jana;

use App\Contracts\Jana\DesfazAoLado;
use App\Services\Jana\RascunhosAoLado;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\Orcamento;
use Modules\ComunicacaoVisual\Http\Controllers\OrcamentoController;
use Modules\ComunicacaoVisual\Http\Middleware\ComunicacaoVisualLiberado;

/**
 * O "Desfazer" do prazo do orçamento salvo pela Jana (UC-JUNICA-38). Fica separado de
 * {@see PrazoDoOrcamentoAoLado} porque as duas interfaces declaram a constante `TAG` com valores
 * diferentes, e o PHP não deixa uma classe herdar as duas (erro fatal ao carregar a classe).
 */
final class DesfazPrazoDoOrcamentoAoLado implements DesfazAoLado
{
    public function tipo(): string
    {
        return PrazoDoOrcamentoAoLado::TIPO;
    }

    /** @param  array<string, mixed>  $volta */
    public function rotulo(array $volta): string
    {
        return 'Desfazer: o prazo volta para '.self::rotuloDaData(is_string($volta['de'] ?? null) ? $volta['de'] : null);
    }

    /**
     * UC-JUNICA-38: volta o prazo de antes do Salvar, o mesmo caminho para a calculadora
     * (`OrcamentoController::desfazerDaJana`) e para a conversa. Só o prazo; não mexe em valor.
     */
    public function desfazer(Authorizable $usuario, int $businessId, int $rascunhoId, int $registroId): array
    {
        $naoAchei = ['ok' => false, 'erro' => 'Não encontrei esse orçamento para você mudar.', 'status' => 404];
        $pode = $usuario->can('superadmin') || $usuario->can('comvis.orcamento.create');
        if ($businessId <= 0 || $registroId <= 0 || ! $pode || ! ComunicacaoVisualLiberado::pacoteAtivo($businessId)) {
            return $naoAchei;
        }
        $userId = (int) $usuario->getAuthIdentifier();
        $rascunhos = app(RascunhosAoLado::class);

        return DB::transaction(function () use ($businessId, $registroId, $rascunhoId, $userId, $rascunhos, $naoAchei) {
            $orcamento = Orcamento::query()->where('comvis_orcamentos.business_id', $businessId)
                ->whereKey($registroId)->lockForUpdate()->first();
            if ($orcamento === null) {
                return $naoAchei;
            }
            $volta = $rascunhoId > 0 ? $rascunhos->paraDesfazer($businessId, $userId, $rascunhoId, PrazoDoOrcamentoAoLado::TIPO, (int) $orcamento->id) : null;
            if ($volta === null || ($volta['campo'] ?? null) !== 'prazo') {
                return ['ok' => false, 'erro' => 'Não dá mais para desfazer: passou o tempo ou já foi desfeito.', 'status' => 410];
            }
            if (! in_array($orcamento->status, OrcamentoController::EDITAVEIS, true)
                || $orcamento->os()->where('business_id', $businessId)->exists()) {
                return ['ok' => false, 'erro' => "O orçamento {$orcamento->numero} está {$orcamento->status} e não pode mais ser alterado.", 'status' => 422];
            }
            $agora = $orcamento->data_prazo === null ? null : Carbon::parse($orcamento->data_prazo)->toDateString();
            if ($agora !== ($volta['para'] ?? null)) {
                return ['ok' => false, 'erro' => 'O prazo mudou depois que você salvou: está '.self::rotuloDaData($agora).'. Nada foi desfeito.', 'status' => 409];
            }

            $de = is_string($volta['de'] ?? null) ? $volta['de'] : null;
            $orcamento->data_prazo = $de;
            $orcamento->save();
            $rascunhos->desfeito($businessId, $userId, $rascunhoId, PrazoDoOrcamentoAoLado::TIPO, (int) $orcamento->id);

            return ['ok' => true, 'mensagem' => 'Desfeito: o prazo voltou para '.self::rotuloDaData($de).'.'];
        });
    }

    private static function rotuloDaData(?string $data): string
    {
        return $data === null ? 'sem prazo' : Carbon::parse($data)->format('d/m/Y');
    }

}
