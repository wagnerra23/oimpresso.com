<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\Orcamento;

/**
 * Até três opções na mesma proposta (US-COMVIS-067), com a função "proposta_com_opcoes" ligada. Cada opção é um
 * orçamento inteiro, então preço, PDF, OS e venda seguem o caminho de sempre. O cliente troca de opção no mesmo link; ao
 * aceitar uma, as outras se encerram como perdidas, com o motivo. Tier 0 (ADR 0093): tudo filtra o `$businessId`.
 */
final class OpcoesDaProposta
{
    public const MAXIMO = 3;

    public function __construct(private readonly VersoesDoOrcamento $versoes) {}

    /** Copia o orçamento como mais uma opção. */
    public function acrescentar(int $businessId, int $id, string $nome, ?int $userId): Orcamento
    {
        $nome = mb_substr(trim($nome), 0, 60);
        if ($nome === '') {
            throw new \DomainException('Dê um nome à opção, como "Com iluminação".');
        }

        return DB::transaction(function () use ($businessId, $id, $nome, $userId) {
            $base = Orcamento::query()->where('comvis_orcamentos.business_id', $businessId)->whereKey($id)->lockForUpdate()->firstOrFail();
            if (! in_array($base->status, AceiteDoOrcamento::ABERTOS, true) || $base->os_alterada_id !== null) {
                throw new \DomainException("O orçamento {$base->numero} não recebe mais opções.");
            }
            $grupo = (int) ($base->opcao_grupo ?? $base->id);
            if ($this->doGrupo($businessId, $grupo)->count() >= self::MAXIMO) {
                throw new \DomainException('A proposta já tem '.self::MAXIMO.' opções.');
            }
            if ($base->opcao_grupo === null) {
                $base->forceFill(['opcao_grupo' => $grupo, 'opcao_nome' => $base->opcao_nome ?? 'Opção 1'])->save();
            }
            $nova = $this->versoes->repetir($businessId, $id, $userId, $this->visitaPaga($businessId, $grupo, (float) $base->desconto))['orcamento'];
            $nova->forceFill(['opcao_grupo' => $grupo, 'opcao_nome' => $nome, 'origem_tipo' => 'opcao', 'data_validade' => $base->data_validade, 'data_prazo' => $base->data_prazo,
                'por_conta_cliente' => $base->por_conta_cliente])->save();

            return $nova;
        });
    }

    /**
     * A taxa da visita que o cliente já pagou vale em qualquer opção, ou ele pagaria a visita duas vezes. Só ela: o outro
     * desconto é de quem negociou aquela opção. Quem tirou a taxa do desconto à mão não a vê voltar.
     */
    private function visitaPaga(int $businessId, int $grupo, float $descontoDaBase): float
    {
        $visitas = DB::table('comvis_visitas')->where('business_id', $businessId)->whereIn('orcamento_id', $this->doGrupo($businessId, $grupo)->select('id'))
            ->whereNotNull('taxa_paga_em')->whereNotNull('taxa_abatida_em')->get(['taxa', 'taxa_abatida']);

        return $descontoDaBase >= (float) $visitas->sum('taxa_abatida') ? (float) $visitas->sum('taxa') : 0.0;
    }

    /** @return list<array{id: int, numero: string, nome: string, total: float}> só as que ainda podem ser escolhidas */
    public function abertas(int $businessId, ?int $grupo): array
    {
        $l = $grupo === null ? [] : $this->doGrupo($businessId, $grupo)->whereIn('status', AceiteDoOrcamento::ABERTOS)->orderBy('id')->get(['id', 'numero', 'opcao_nome', 'total'])
            ->map(fn ($o) => ['id' => (int) $o->id, 'numero' => (string) $o->numero, 'nome' => (string) ($o->opcao_nome ?? $o->numero), 'total' => (float) $o->total])->all();

        return count($l) > 1 ? $l : [];
    }

    /** O cliente aceitou `$aceita`: as outras opções abertas se encerram e os links delas fecham. */
    public function encerrarAsOutras(int $businessId, int $aceita): void
    {
        $grupo = DB::table('comvis_orcamentos')->where('business_id', $businessId)->where('id', $aceita)->value('opcao_grupo');
        if ($grupo === null) {
            return;
        }
        $outras = $this->doGrupo($businessId, (int) $grupo)->where('id', '!=', $aceita)->whereIn('status', AceiteDoOrcamento::ABERTOS)->lockForUpdate()->pluck('id')->map(fn ($i) => (int) $i)->all();
        DB::table('comvis_orcamentos')->where('business_id', $businessId)->whereIn('id', $outras)->update(['status' => 'recusado', 'motivo_perda' => 'outra_opcao', 'updated_at' => now()]);
        foreach ($outras as $id) {
            app(AceiteDoOrcamento::class)->fecharLinksAbertos($businessId, $id);
        }
    }

    private function doGrupo(int $businessId, int $grupo): \Illuminate\Database\Query\Builder
    {
        return DB::table('comvis_orcamentos')->where('business_id', $businessId)->where('opcao_grupo', $grupo)->whereNull('deleted_at');
    }
}
