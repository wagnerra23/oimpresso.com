<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\ModeloDeProduto;

/**
 * Modelo de produto composto (US-COMVIS-033): da largura × altura do trabalho saem as peças da calculadora.
 *
 *  area       a frente inteira              largura × altura
 *  perimetro  estrutura, moldura, LED       2 × (largura + altura) metros corridos, na altura da tira (`medida_m`)
 *  fixa       elétrica, sapata, mão de obra `medida_m` × 1, não depende do tamanho
 *
 * Só monta as peças; o preço é o da calculadora, com as mesmas regras de uma peça digitada.
 * Tier 0 (ADR 0093): modelo e materiais do `$businessId`.
 */
final class MontagemPorModelo
{
    public const FORMAS = ['area', 'perimetro', 'fixa'];

    /** @param list<array<string, mixed>> $pecas */
    public function salvar(int $businessId, ?int $id, string $nome, array $pecas, bool $ativo = true): ModeloDeProduto
    {
        $nome = mb_substr(trim($nome), 0, 80);
        if ($nome === '' || $pecas === []) {
            throw new \DomainException('Dê um nome e ao menos uma peça ao modelo.');
        }
        $materiais = array_values(array_unique(array_map(fn (array $p) => (int) $p['material_id'], $pecas)));
        if (DB::table('comvis_materiais')->where('business_id', $businessId)->whereIn('id', $materiais)->whereNull('deleted_at')->count() !== count($materiais)) {
            throw new \DomainException('Há um material que não é desta empresa.');
        }
        if (DB::table('comvis_modelos')->where('business_id', $businessId)->where('nome', $nome)->when($id !== null, fn ($q) => $q->where('id', '!=', $id))->exists()) {
            throw new \DomainException('Já existe um modelo com esse nome.');
        }
        $m = $id === null ? new ModeloDeProduto : $this->achar($businessId, $id);
        $m->forceFill(['business_id' => $businessId, 'nome' => $nome, 'ativo' => $ativo, 'pecas_json' => array_map(fn (array $p) => [
            'descricao' => mb_substr(trim((string) $p['descricao']), 0, 200), 'material_id' => (int) $p['material_id'],
            'forma' => in_array($p['forma'], self::FORMAS, true) ? $p['forma'] : 'area', 'medida_m' => max(0.001, round((float) ($p['medida_m'] ?? 1), 3)),
            'quantidade' => max(1, (int) ($p['quantidade'] ?? 1)),
        ], $pecas)])->save();

        return $m;
    }

    /** @return list<array<string, mixed>> peças no formato da calculadora */
    public function montar(int $businessId, int $id, float $largura, float $altura, int $quantidade): array
    {
        if ($largura <= 0 || $altura <= 0 || $quantidade < 1) {
            throw new \DomainException('Informe largura, altura e quantidade.');
        }

        return array_map(function (array $p) use ($largura, $altura, $quantidade) {
            [$l, $a] = match ($p['forma']) {
                'perimetro' => [round(2 * ($largura + $altura), 3), (float) $p['medida_m']],
                'fixa' => [(float) $p['medida_m'], 1.0],
                default => [$largura, $altura],
            };

            return ['material_id' => (int) $p['material_id'], 'descricao' => (string) $p['descricao'], 'largura_m' => $l, 'altura_m' => $a,
                'quantidade' => (int) $p['quantidade'] * $quantidade, 'preco_automatico' => true];
        }, $this->achar($businessId, $id)->pecas_json);
    }

    private function achar(int $businessId, int $id): ModeloDeProduto
    {
        return ModeloDeProduto::query()->where('comvis_modelos.business_id', $businessId)->whereKey($id)->first()
            ?? throw (new ModelNotFoundException)->setModel(ModeloDeProduto::class, [$id]);
    }
}
