<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services\Jana;

use App\Services\Jana\RascunhosAoLado;
use Illuminate\Support\Facades\DB;
use Modules\ComunicacaoVisual\Entities\Acabamento;
use Modules\ComunicacaoVisual\Entities\Material;

/**
 * O orçamento novo que a Jana preencheu pela conversa, aberto na calculadora para a pessoa conferir e salvar
 * (RUNBOOK-tela-unica §8 · UC-JUNICA-39). A mudança é o formulário, não um cartão: a calculadora é a mesma tela de
 * sempre, e o Salvar é o mesmo `POST /comunicacao-visual/api/orcamentos`, que recalcula tudo no servidor.
 *
 * O rascunho fica em `jana_rascunhos` (tipo {@see self::TIPO}, `registro_id` 0: o orçamento ainda não existe),
 * com UM campo `orcamento`: `cliente_id` e `itens` (material, descrição, medidas, quantidade, acabamentos).
 * Nenhum preço vem do rascunho: o preço por m² é o do cadastro de AGORA, o mesmo que a calculadora põe ao
 * escolher o material, e o total sai do servidor ao conferir (regra mestre de valor).
 *
 * Só a empresa e a pessoa do rascunho (Tier 0): cliente, material e acabamento são relidos na empresa; o que
 * saiu do cadastro volta vazio, para a pessoa escolher de novo na tela.
 */
final class OrcamentoNovoDaJana
{
    public const TIPO = 'orcamento_grafica_novo';

    /**
     * Guarda o orçamento que a Jana preencheu pela conversa (UC-JUNICA-39), substituindo o rascunho aberto anterior
     * desta pessoa. Só ids, medidas e quantidades: nenhum preço entra no rascunho. Devolve o id, que abre a
     * calculadora em `/comunicacao-visual?rascunho={id}`.
     *
     * @param  list<array<string, mixed>>  $itens  saída de {@see \Modules\ComunicacaoVisual\Services\OrcamentoPelaConversa::resolver}
     */
    public function guardar(int $businessId, int $userId, int $clienteId, array $itens, ?string $motivo): int
    {
        $soIds = array_map(fn (array $i): array => [
            'material_id' => (int) ($i['material_id'] ?? 0),
            'descricao' => mb_substr((string) ($i['descricao'] ?? ''), 0, 500),
            'largura_m' => (float) ($i['largura_m'] ?? 0),
            'altura_m' => (float) ($i['altura_m'] ?? 0),
            'quantidade' => max(1, (int) ($i['quantidade'] ?? 1)),
            'acabamentos' => array_values(array_map(
                fn (array $a): array => array_filter([
                    'acabamento_id' => (int) ($a['acabamento_id'] ?? 0),
                    'quantidade' => isset($a['quantidade']) ? (float) $a['quantidade'] : null,
                ], fn ($v) => $v !== null),
                array_filter((array) ($i['acabamentos'] ?? []), 'is_array'),
            )),
        ], array_values(array_filter($itens, 'is_array')));

        return app(RascunhosAoLado::class)->guardar($businessId, $userId, self::TIPO, 0, [
            ['campo' => 'orcamento', 'cliente_id' => $clienteId, 'itens' => $soIds],
        ], $motivo);
    }

    /**
     * O rascunho aberto desta pessoa, no formato que a calculadora preenche, ou `null` se o id não é o rascunho
     * aberto dela nesta empresa.
     *
     * @return array{id: int, motivo: string|null, cliente: array{id: int, nome: string, celular: string|null}|null, itens: list<array<string, mixed>>}|null
     */
    public function paraTela(int $businessId, int $userId, int $rascunhoId): ?array
    {
        if ($businessId <= 0 || $userId <= 0 || $rascunhoId <= 0) {
            return null;
        }
        $r = app(RascunhosAoLado::class)->aberto($businessId, $userId, self::TIPO, 0);
        if ($r === null || $r['id'] !== $rascunhoId) {
            return null;
        }
        $orc = collect($r['campos'])->firstWhere('campo', 'orcamento') ?? [];
        $itens = array_values(array_filter((array) ($orc['itens'] ?? []), 'is_array'));

        $precos = Material::ativos()
            ->where('comvis_materiais.business_id', $businessId)
            ->whereIn('comvis_materiais.id', array_map(fn (array $i) => (int) ($i['material_id'] ?? 0), $itens))
            ->pluck('preco_venda_m2', 'comvis_materiais.id')
            ->map(fn ($v) => (float) $v)
            ->all();
        $acabamentos = Acabamento::ativos()
            ->where('cv_acabamentos.business_id', $businessId)
            ->pluck('cv_acabamentos.id')
            ->map(fn ($v) => (int) $v)
            ->all();

        return [
            'id' => $r['id'],
            'motivo' => $r['motivo'],
            'cliente' => $this->cliente($businessId, (int) ($orc['cliente_id'] ?? 0)),
            'itens' => array_map(function (array $i) use ($precos, $acabamentos): array {
                $material = (int) ($i['material_id'] ?? 0);
                $noCadastro = array_key_exists($material, $precos);

                return [
                    'material_id' => $noCadastro ? $material : null,
                    'descricao' => mb_substr((string) ($i['descricao'] ?? ''), 0, 500),
                    'largura_m' => max(0.0, (float) ($i['largura_m'] ?? 0)),
                    'altura_m' => max(0.0, (float) ($i['altura_m'] ?? 0)),
                    'quantidade' => max(1, (int) ($i['quantidade'] ?? 1)),
                    // O preço do cadastro de agora; material fora do cadastro fica sem preço e a tela pede outro.
                    'preco_unitario_m2' => $noCadastro ? $precos[$material] : 0.0,
                    'acabamentos' => array_values(array_map(
                        fn (array $a): array => array_filter([
                            'acabamento_id' => (int) $a['acabamento_id'],
                            'quantidade' => isset($a['quantidade']) ? (float) $a['quantidade'] : null,
                            'metros' => isset($a['metros']) ? (float) $a['metros'] : null,
                        ], fn ($v) => $v !== null),
                        array_filter((array) ($i['acabamentos'] ?? []), fn ($a) => is_array($a) && in_array((int) ($a['acabamento_id'] ?? 0), $acabamentos, true)),
                    )),
                ];
            }, $itens),
        ];
    }

    /** @return array{id: int, nome: string, celular: string|null}|null */
    private function cliente(int $businessId, int $id): ?array
    {
        if ($id <= 0) {
            return null;
        }
        $c = DB::table('contacts')->where('business_id', $businessId)->where('id', $id)->whereNull('deleted_at')->first(['id', 'name', 'mobile']);

        return $c === null ? null : ['id' => (int) $c->id, 'nome' => (string) $c->name, 'celular' => $c->mobile];
    }
}
