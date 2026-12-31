<?php

declare(strict_types=1);

namespace Modules\OficinaAuto\Services\Recursos;

/** Com a função `equipe` ligada, quem não tem `oficinaauto.valores.view` não recebe preço nem custo do servidor. */
final class ValoresDaOs
{
    public const PERMISSAO = 'oficinaauto.valores.view';

    private const CAMPOS = ['valor_unitario', 'valor_total', 'valor_recomendado', 'items_total', 'valor_receber', 'valor', 'valor_em_curso', 'final_total',
        'total', 'total_recomendado', 'daily_rate', 'venda_derivada', 'cobranca', 'custo', 'custo_previsto', 'casco_valor'];

    public function __construct(private readonly RecursosDaOficina $recursos) {}

    public function podeVer(): bool
    {
        $u = auth()->user();

        return $u === null || $u->can('superadmin') || $u->can(self::PERMISSAO) || ! $this->recursos->ligado((int) $u->business_id, 'equipe');
    }

    /** O custo da peça é preço de compra: segue também a regra `custo_so_para_quem_ve` da empresa (UC-EST-94). */
    public function veCusto(): bool
    {
        $u = auth()->user();

        return ! $u instanceof \App\User || app(\App\Services\Estoque\CustoSoParaQuemVe::class)->ve((int) $u->business_id, $u);
    }

    /** @param array<mixed> $dados @return array<mixed> mesmos campos, com o que é dinheiro em branco */
    public function filtrar(array $dados): array
    {
        $dados = $this->podeVer() ? $dados : $this->apagar($dados);

        return $this->veCusto() ? $dados : (array) \App\Services\Estoque\CustoSoParaQuemVe::tirar($dados, ['custo', 'custo_previsto', 'margem_pct']);
    }

    private function apagar(array $dados): array
    {
        foreach ($dados as $chave => $valor) {
            if (is_string($chave) && in_array($chave, self::CAMPOS, true) && ! ($chave === 'total' && is_int($valor))) {
                $dados[$chave] = null;
            } elseif ($valor instanceof \Illuminate\Contracts\Support\Arrayable) {
                $dados[$chave] = $this->apagar($valor->toArray());
            } elseif (is_array($valor)) {
                $dados[$chave] = $this->apagar($valor);
            }
        }

        return $dados;
    }
}
