<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services\Jana;

use App\Contracts\Jana\DesfazAoLado;
use App\Contracts\Jana\PreencheAoLado;
use App\Services\Jana\RascunhosAoLado;
use Illuminate\Contracts\Auth\Access\Authorizable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Http\Controllers\OrcamentoController;
use Modules\ComunicacaoVisual\Entities\Orcamento;
use Modules\ComunicacaoVisual\Http\Middleware\ComunicacaoVisualLiberado;

/**
 * A Jana propõe o prazo de entrega de um orçamento já gravado, e a pessoa salva na calculadora ao lado da
 * conversa (`/comunicacao-visual?orcamento={id}`) · UC-JUNICA-34/35.
 *
 * Mesma regra do Salvar da calculadora (`OrcamentoController::update`): quem cria orçamento, pacote da
 * empresa ativo, orçamento ainda editável (`EDITAVEIS`) e sem OS; prazo a partir de hoje (o Salvar manda
 * `data_emissao` = hoje e o prazo não pode ser antes dela). O prazo não muda o valor.
 * Não grava nada: devolve a proposta. Tier 0 (ADR 0093): `business_id` explícito em toda consulta.
 */
final class PrazoDoOrcamentoAoLado implements DesfazAoLado, PreencheAoLado
{
    public const TIPO = 'orcamento_grafica';

    public function tipo(): string
    {
        return self::TIPO;
    }

    public function campos(): string
    {
        return 'prazo: data de entrega prometida ao cliente, AAAA-MM-DD';
    }

    /** "ORC-2026-00012" exato, ou só o número ("12", "orçamento 12"): vale se houver um orçamento só com ele. */
    public function achar(int $businessId, string $referencia): ?int
    {
        $ref = trim($referencia);
        if ($businessId <= 0 || $ref === '') {
            return null;
        }
        $base = fn () => DB::table('comvis_orcamentos')->where('business_id', $businessId)->whereNull('deleted_at');
        $exato = $base()->where('numero', mb_strtoupper($ref))->pluck('id');
        if ($exato->count() === 1) {
            return (int) $exato->first();
        }
        if (preg_match('/(\d{1,5})\s*$/', $ref, $m) !== 1) {
            return null;
        }
        $achados = $base()->where('numero', 'like', 'ORC-%-'.str_pad($m[1], 5, '0', STR_PAD_LEFT))->limit(2)->pluck('id');

        return $achados->count() === 1 ? (int) $achados->first() : null;
    }

    public function propor(Authorizable $usuario, int $businessId, int $id, array $pedido): array
    {
        $naoAchei = ['ok' => false, 'erro' => 'Não encontrei esse orçamento para você mudar.'];
        $pode = $usuario->can('superadmin') || $usuario->can('comvis.orcamento.create');
        if ($businessId <= 0 || $id <= 0 || ! $pode || ! ComunicacaoVisualLiberado::pacoteAtivo($businessId)) {
            return $naoAchei;
        }
        $o = DB::table('comvis_orcamentos')
            ->where('business_id', $businessId)
            ->where('id', $id)
            ->whereNull('deleted_at')
            ->first(['numero', 'status', 'data_prazo']);
        if ($o === null) {
            return $naoAchei;
        }
        $temOs = DB::table('comvis_os')->where('business_id', $businessId)->where('orcamento_id', $id)->whereNull('deleted_at')->exists();
        if (! in_array($o->status, OrcamentoController::EDITAVEIS, true) || $temOs) {
            return ['ok' => false, 'erro' => "O orçamento {$o->numero} está {$o->status} e não pode mais ser alterado."];
        }

        $para = self::data($pedido['prazo'] ?? null);
        if ($para === null) {
            return ['ok' => false, 'erro' => 'Diga a data de entrega, com dia, mês e ano.'];
        }
        if ($para->lt(Carbon::today())) {
            return ['ok' => false, 'erro' => 'O prazo de entrega não pode ser antes de hoje.'];
        }
        $de = $o->data_prazo ? Carbon::parse($o->data_prazo)->toDateString() : null;

        return ['ok' => true, 'campos' => [[
            'campo' => 'prazo',
            'rotulo' => 'Prazo de entrega',
            'de' => $de,
            'para' => $para->toDateString(),
            'de_rotulo' => $de ? Carbon::parse($de)->format('d/m/Y') : 'sem prazo',
            'para_rotulo' => $para->format('d/m/Y'),
        ]]];
    }

    /**
     * O rascunho aberto desta pessoa para este orçamento, no formato da calculadora: `{id, motivo, de, para,
     * para_rotulo, vencido}`. `vencido` quando o prazo gravado já não é o `de` que a Jana viu. Null sem rascunho.
     *
     * @return array{id: int, motivo: string|null, de: string|null, para: string, para_rotulo: string, vencido: bool}|null
     */
    public static function paraTela(int $businessId, int $userId, int $orcamentoId, ?string $prazoGravado): ?array
    {
        $r = app(RascunhosAoLado::class)->aberto($businessId, $userId, self::TIPO, $orcamentoId);
        $campo = $r === null ? null : collect($r['campos'])->firstWhere('campo', 'prazo');
        if ($campo === null || ! is_string($campo['para'] ?? null)) {
            return null;
        }

        return [
            'id' => (int) $r['id'],
            'motivo' => $r['motivo'],
            'de' => $campo['de'] ?? null,
            'para' => $campo['para'],
            'para_rotulo' => (string) ($campo['para_rotulo'] ?? $campo['para']),
            'vencido' => ($campo['de'] ?? null) !== $prazoGravado,
        ];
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
            $volta = $rascunhoId > 0 ? $rascunhos->paraDesfazer($businessId, $userId, $rascunhoId, self::TIPO, (int) $orcamento->id) : null;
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
            $rascunhos->desfeito($businessId, $userId, $rascunhoId, self::TIPO, (int) $orcamento->id);

            return ['ok' => true, 'mensagem' => 'Desfeito: o prazo voltou para '.self::rotuloDaData($de).'.'];
        });
    }

    private static function rotuloDaData(?string $data): string
    {
        return $data === null ? 'sem prazo' : Carbon::parse($data)->format('d/m/Y');
    }

    /** AAAA-MM-DD ou DD/MM/AAAA, só data que existe no calendário. */
    private static function data(mixed $valor): ?Carbon
    {
        if (! is_string($valor)) {
            return null;
        }
        foreach (['Y-m-d', 'd/m/Y'] as $formato) {
            $d = \DateTimeImmutable::createFromFormat('!'.$formato, trim($valor));
            if ($d !== false && $d->format($formato) === trim($valor)) {
                return Carbon::instance($d)->startOfDay();
            }
        }

        return null;
    }
}
