<?php

declare(strict_types=1);

namespace Modules\Producao\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Medidas do item da venda que a OS carrega (US-SELL-082 · UC-PCROT-09): peças, altura, largura,
 * área, tipo de impressão, local de aplicação e o funcionário indicado no item. Com as colunas da
 * UC-V449 nos dois lados, também as instruções de produção (UC-PCROT-16).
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

    /** Colunas das instruções de produção do item (UC-V449), lidas quando a venda e a OS já as têm. */
    private const INSTRUCOES = ['acabamento', 'posto_id', 'prioridade', 'local_estoque_id', 'prazo_equipe', 'prazo_etapa', 'obs_producao', 'arquivo_arte'];

    /**
     * @param  list<int>  $linhaIds
     * @return array<int, array{pecas:?int, altura:?string, largura:?string, area:?string, tipo_impressao:?string, local_aplicacao:?string, funcionario_id:?int, acabamentos?:?string, equipamento?:?string, prioridade?:?string, requisitar_de?:?string, prazo_equipe?:?string, prazo_etapa?:?string, obs_producao?:?string, arquivo_arte?:?string}>
     *         id da linha da venda => medidas
     */
    public function daVenda(int $businessId, array $linhaIds): array
    {
        if ($linhaIds === [] || ! Schema::hasTable(self::TABELA)) {
            return [];
        }

        $medidas = [];
        $comComposicao = Schema::hasColumn(self::TABELA, 'composicao') && Schema::hasColumn('pcp_ordens', 'acabamentos');
        $comInstrucoes = Schema::hasColumn(self::TABELA, 'acabamento') && Schema::hasColumn('pcp_ordens', 'prioridade');
        $linhas = DB::table(self::TABELA)->where('business_id', $businessId)->whereIn('transaction_sell_line_id', $linhaIds)
            ->orderBy('id')->get(['transaction_sell_line_id', 'pecas', 'altura', 'largura', 'area', 'tipo_impressao', 'local_aplicacao', 'funcionario_id',
                ...($comComposicao ? ['composicao'] : []), ...($comInstrucoes ? self::INSTRUCOES : [])]);
        $vendidas = DB::table('transaction_sell_lines')->whereIn('id', $linhas->pluck('transaction_sell_line_id')->all())->pluck('quantity', 'id')->all();
        // Funcionário de outra empresa não vai para a OS (Tier 0), mesmo que o item aponte para ele.
        $daEmpresa = DB::table('users')->where('business_id', $businessId)
            ->whereIn('id', $linhas->pluck('funcionario_id')->filter()->all())->pluck('id')->map(fn ($id) => (int) $id)->all();
        foreach ($linhas as $m) {
            $vale = $this->medidaVale($m, $vendidas[(int) $m->transaction_sell_line_id] ?? null);
            $medidas[(int) $m->transaction_sell_line_id] = [
                'pecas' => $vale && $m->pecas !== null ? (int) $m->pecas : null,
                'altura' => $vale && $m->altura !== null ? (string) $m->altura : null,
                'largura' => $vale && $m->largura !== null ? (string) $m->largura : null,
                'area' => $vale && $m->area !== null ? (string) $m->area : null,
                'tipo_impressao' => $this->texto($m->tipo_impressao, 80),
                'local_aplicacao' => $this->texto($m->local_aplicacao, 160),
                'funcionario_id' => in_array((int) $m->funcionario_id, $daEmpresa, true) ? (int) $m->funcionario_id : null,
            ] + ($comComposicao ? ['acabamentos' => $this->acabamentos($m->composicao)] : []);
        }

        return $comInstrucoes ? $this->comInstrucoes($businessId, $linhas, $medidas) : $medidas;
    }

    /**
     * A quantidade vendida ainda é a que saiu das medidas? A edição de sempre troca a quantidade sem conhecer as medidas, e a
     * OS mandaria fazer a peça antiga (UC-PCROT-18). Aí vai só a quantidade, como no papel e na gaveta
     * (`MedidasDaLinhaV3::queValem`, a mesma folga de um centésimo). As instruções continuam indo.
     */
    private function medidaVale(object $m, mixed $vendida): bool
    {
        $daMedida = json_decode((string) ($m->composicao ?? ''), true)['quantidade'] ?? $m->area;

        return $daMedida === null || $vendida === null || abs((float) $vendida - (float) $daMedida) <= 0.0100001;
    }

    /**
     * Instruções de produção do item (UC-V449 → UC-PCROT-16). Equipamento e local de estoque vão como NOME
     * e só se forem da mesma empresa (Tier 0): um id de outra empresa no item fica de fora da OS. O
     * acabamento escolhido na venda entra em `acabamentos` só quando a linha não tem composição, que já diz
     * os acabamentos com a quantidade. A observação interna do item não vem (UC-V450).
     *
     * @param  \Illuminate\Support\Collection<int, \stdClass>  $linhas
     * @param  array<int, array<string, mixed>>  $medidas
     * @return array<int, array<string, mixed>>
     */
    private function comInstrucoes(int $businessId, $linhas, array $medidas): array
    {
        $postos = Schema::hasTable('pcp_postos')
            ? DB::table('pcp_postos')->where('business_id', $businessId)->whereIn('id', $linhas->pluck('posto_id')->filter()->all())
                ->get(['id', 'nome', 'setor'])->mapWithKeys(fn ($p) => [(int) $p->id => trim($p->nome.($p->setor ? ' · '.$p->setor : ''))])->all()
            : [];
        $locais = DB::table('business_locations')->where('business_id', $businessId)
            ->whereIn('id', $linhas->pluck('local_estoque_id')->filter()->all())->pluck('name', 'id')->all();
        $temAcabamentos = Schema::hasColumn('pcp_ordens', 'acabamentos');
        foreach ($linhas as $m) {
            $id = (int) $m->transaction_sell_line_id;
            $medidas[$id] += [
                'equipamento' => $this->texto($postos[(int) $m->posto_id] ?? null, 160),
                'prioridade' => $this->texto($m->prioridade, 20),
                'requisitar_de' => $this->texto($locais[(int) $m->local_estoque_id] ?? null, 160),
                'prazo_equipe' => $m->prazo_equipe !== null ? substr((string) $m->prazo_equipe, 0, 10) : null,
                'prazo_etapa' => $m->prazo_etapa !== null ? substr((string) $m->prazo_etapa, 0, 10) : null,
                'obs_producao' => $this->texto($m->obs_producao, 1000),
                'arquivo_arte' => $this->texto($m->arquivo_arte, 255),
            ];
            if ($temAcabamentos && ($medidas[$id]['acabamentos'] ?? null) === null && $this->texto($m->acabamento, 80) !== null) {
                $medidas[$id]['acabamentos'] = $this->texto($m->acabamento, 80);
            }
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
