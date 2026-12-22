<?php

declare(strict_types=1);

namespace Modules\Producao\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Medidas do item da venda que a OS carrega (US-SELL-082 · UC-PCROT-09): peças, altura, largura,
 * área, tipo de impressão, local de aplicação e o funcionário indicado no item.
 *
 * Fonte: `sell_line_producao`, gravada pela Venda V3 (frente F1 do núcleo da gráfica). A tabela
 * pode não existir ainda (a F1 entra em outro merge): sem ela, nenhum item tem medida e a OS nasce
 * como antes. Tier 0: lê só o `$businessId` recebido.
 *
 * Não é `final` de propósito: o teste troca a fonte quando a tabela da F1 não está no banco.
 */
class MedidasDoItemDaVenda
{
    public const TABELA = 'sell_line_producao';

    /**
     * @param  list<int>  $linhaIds
     * @return array<int, array{pecas:?int, altura:?string, largura:?string, area:?string, tipo_impressao:?string, local_aplicacao:?string, funcionario_id:?int, acabamentos?:?string}>
     *         id da linha da venda => medidas
     */
    public function daVenda(int $businessId, array $linhaIds): array
    {
        if ($linhaIds === [] || ! Schema::hasTable(self::TABELA)) {
            return [];
        }

        $medidas = [];
        $comComposicao = Schema::hasColumn(self::TABELA, 'composicao') && Schema::hasColumn('pcp_ordens', 'acabamentos');
        $linhas = DB::table(self::TABELA)->where('business_id', $businessId)->whereIn('transaction_sell_line_id', $linhaIds)
            ->orderBy('id')->get(['transaction_sell_line_id', 'pecas', 'altura', 'largura', 'area', 'tipo_impressao', 'local_aplicacao', 'funcionario_id',
                ...($comComposicao ? ['composicao'] : [])]);
        // Funcionário de outra empresa não vai para a OS (Tier 0), mesmo que o item aponte para ele.
        $daEmpresa = DB::table('users')->where('business_id', $businessId)
            ->whereIn('id', $linhas->pluck('funcionario_id')->filter()->all())->pluck('id')->map(fn ($id) => (int) $id)->all();
        foreach ($linhas as $m) {
            $medidas[(int) $m->transaction_sell_line_id] = [
                'pecas' => $m->pecas !== null ? (int) $m->pecas : null,
                'altura' => $m->altura !== null ? (string) $m->altura : null,
                'largura' => $m->largura !== null ? (string) $m->largura : null,
                'area' => $m->area !== null ? (string) $m->area : null,
                'tipo_impressao' => $this->texto($m->tipo_impressao, 80),
                'local_aplicacao' => $this->texto($m->local_aplicacao, 160),
                'funcionario_id' => in_array((int) $m->funcionario_id, $daEmpresa, true) ? (int) $m->funcionario_id : null,
            ] + ($comComposicao ? ['acabamentos' => $this->acabamentos($m->composicao)] : []);
        }

        return $medidas;
    }

    /**
     * Acabamentos da linha da gráfica para quem produz (US-SELL-087 · UC-PCROT-15): nome e quanto,
     * sem preço. Ex.: "Ilhós 8 un · Bainha 9 m · Emenda (solda) 5 m".
     */
    private function acabamentos(mixed $json): ?string
    {
        $lista = json_decode((string) $json, true)['acabamentos'] ?? null;
        if (! is_array($lista)) {
            return null;
        }
        $partes = [];
        foreach (array_filter($lista, 'is_array') as $a) {
            $quanto = rtrim(rtrim(number_format((float) ($a['base'] ?? 0), 3, ',', '.'), '0'), ',');
            $partes[] = trim((string) ($a['nome'] ?? '')).match ($a['tipo'] ?? '') {
                'unitario' => " {$quanto} un", 'm_linear', 'emenda' => " {$quanto} m", 'm2' => " {$quanto} m²", default => '',
            };
        }

        return $this->texto(implode(' · ', $partes), 500);
    }

    /** Texto vazio vira nulo e o longo é cortado no tamanho da coluna da OS. */
    private function texto(mixed $valor, int $max): ?string
    {
        $t = trim((string) $valor);

        return $t === '' ? null : mb_substr($t, 0, $max);
    }
}
