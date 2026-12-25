<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\MudancaDaOs;
use Modules\ComunicacaoVisual\Entities\Os;

/**
 * O que a tela pergunta antes de a OS mudar de etapa. Nada aqui barra: a gráfica decide, e a decisão fica no histórico.
 *
 *   pronta para entrega   nome ou número para reimprimir, e peça que ninguém marcou como feita quando as outras têm registro
 *   entregue              saldo a receber (US-COMVIS-081) e o que ainda está para reimprimir
 *
 * O valor só aparece para quem vê orçamento. Tier 0 (ADR 0093): filtra o `$businessId`.
 */
final class AvisosAntesDeSeguir
{
    public function __construct(private readonly RecursosDaGrafica $recursos, private readonly SaldoDaOs $saldo) {}

    /** @return list<string> */
    public function para(int $businessId, Os $os, string $etapa, bool $veValor): array
    {
        $avisos = [];
        if ($etapa === 'concluida' && ($falta = $this->falta($businessId, $os)) > 0) {
            $avisos[] = $veValor ? 'Faltam R$ '.number_format($falta, 2, ',', '.').' desta OS.' : 'O cliente ainda não pagou tudo desta OS.';
        }
        if (in_array($etapa, ['entrega', 'concluida'], true)) {
            foreach ($this->paraReimprimir($businessId, (int) $os->id) as $peca => $n) {
                $avisos[] = ($n === 1 ? '1 item' : "{$n} itens")." de \"{$peca}\" para reimprimir.";
            }
        }
        if ($etapa === 'entrega' && ($sem = $this->semRegistro($businessId, (int) $os->id)) !== []) {
            $avisos[] = 'Sem produção registrada: '.implode(', ', $sem).'.';
        }

        return $avisos;
    }

    /** A pessoa leu o aviso e seguiu. O valor vai à parte: a frase é lida por quem não vê preço. */
    public function anotar(int $businessId, Os $os, string $etapa, ?int $userId): void
    {
        $falta = $etapa === 'concluida' ? $this->falta($businessId, $os) : 0.0;
        MudancaDaOs::create(['business_id' => $businessId, 'os_id' => (int) $os->id, 'tipo' => 'seguiu_com_aviso', 'responsavel' => 'grafica', 'valor_cobrar' => 0, 'user_id' => $userId,
            'motivo' => mb_substr(implode(' ', $this->para($businessId, $os, $etapa, false)), 0, 500), 'dados_json' => $falta > 0 ? ['faltava' => number_format($falta, 2, '.', '')] : null]);
    }

    private function falta(int $businessId, Os $os): float
    {
        return $this->recursos->ligado($businessId, 'saldo_da_os') ? max(0.0, (float) $this->saldo->daOs($businessId, (int) $os->id)['saldo']) : 0.0;
    }

    /** @return array<string, int> peça => quantos falharam e não foram refeitos */
    private function paraReimprimir(int $businessId, int $osId): array
    {
        return ! $this->recursos->ligado($businessId, 'dado_variavel') ? [] : DB::table('comvis_dados_variaveis as d')->join('comvis_os_itens as i', fn ($j) => $j->on('i.id', '=', 'd.os_item_id')->on('i.business_id', '=', 'd.business_id'))
            ->where('d.business_id', $businessId)->where('i.os_id', $osId)->where('d.situacao', 'falhou')->groupBy('i.id', 'i.descricao')->orderBy('i.id')->selectRaw('i.descricao, COUNT(*) as n')->pluck('n', 'i.descricao')->map(fn ($n) => (int) $n)->all();
    }

    /** Só cobra registro de quem usa: ninguém marcou nada, ou marcou "a OS inteira", não falta nada. @return list<string> */
    private function semRegistro(int $businessId, int $osId): array
    {
        $feitas = DB::table('comvis_apontamentos')->where('business_id', $businessId)->where('os_id', $osId)->whereNotNull('finalizado_em')->where('m2_produzido', '>', 0)->pluck('orcamento_item_id');

        return $feitas->isEmpty() || $feitas->contains(null) ? [] : DB::table('comvis_os_itens')->where('business_id', $businessId)->where('os_id', $osId)->whereNotNull('orcamento_item_id')->whereNotNull('material_id')->whereNotIn('orcamento_item_id', $feitas)
            ->orderBy('ordem')->orderBy('id')->pluck('descricao')->map(fn ($d) => (string) $d)->all();
    }
}
