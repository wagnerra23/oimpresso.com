<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Pedido pela internet com preço na hora (US-COMVIS-053). A gráfica escolhe os materiais que aparecem e passa o link dela.
 * O preço é o da calculadora do servidor, com as mesmas regras; o cliente nunca escolhe preço nem vê custo.
 *
 * O pedido entra como orçamento em rascunho, com nome e telefone na observação: nada é produzido, cobrado nem enviado até
 * alguém da gráfica conferir. Limite de ABERTOS_NO_DIA por empresa contra abuso.
 * Tier 0 (ADR 0093): o código do link acha a empresa e tudo depois filtra por ela.
 */
final class PedidoPelaInternet
{
    public const ABERTOS_NO_DIA = 50;

    public const ITENS = 10;

    public function __construct(private readonly RecursosDaGrafica $recursos, private readonly OrcamentoCalculator $calculadora, private readonly OrcamentoGravador $gravador) {}

    /** @param list<int> $materiais @return array{codigo: string, materiais: list<int>} */
    public function ajustar(int $businessId, array $materiais): array
    {
        $validos = DB::table('comvis_materiais')->where('business_id', $businessId)->whereNull('deleted_at')->where('ativo', true)->where('preco_venda_m2', '>', 0)->whereIn('id', $materiais)->orderBy('id')->pluck('id')->map(fn ($i) => (int) $i)->all();
        if ($validos === []) {
            throw new \DomainException('Escolha ao menos um material com preço.');
        }
        $config = ['codigo' => $this->recursos->config($businessId, 'pedido_internet')['codigo'] ?? Str::random(48), 'materiais' => $validos];
        $this->recursos->ajustar($businessId, 'pedido_internet', $config);

        return $config;
    }

    /** @return array{business_id: int, empresa: string, materiais: list<array{id: int, nome: string}>}|null */
    public function loja(string $codigo): ?array
    {
        $r = DB::table('comvis_recursos')->where('recurso', 'pedido_internet')->where('ligado', true)->where('config_json->codigo', $codigo)->first(['business_id', 'config_json']);
        if ($r === null) {
            return null;
        }
        $biz = (int) $r->business_id;
        $ids = json_decode((string) $r->config_json, true)['materiais'] ?? [];

        return ['business_id' => $biz, 'empresa' => (string) DB::table('business')->where('id', $biz)->value('name'),
            'materiais' => DB::table('comvis_materiais')->where('business_id', $biz)->whereNull('deleted_at')->where('ativo', true)->where('preco_venda_m2', '>', 0)->whereIn('id', $ids)->orderBy('nome')->get(['id', 'nome'])
                ->map(fn ($m) => ['id' => (int) $m->id, 'nome' => (string) $m->nome])->all()];
    }

    /**
     * @param  array{business_id: int, materiais: list<array{id: int, nome: string}>}  $loja
     * @param  list<array<string, mixed>>  $itens  material_id, largura_m, altura_m, quantidade
     * @return array{itens: list<float>, total: float}
     */
    public function preco(array $loja, array $itens): array
    {
        $c = $this->calcular($loja, $itens);

        return ['itens' => array_map(fn (array $i) => round((float) $i['subtotal'] + (float) $i['valor_acabamentos'], 2), $c['itens']), 'total' => (float) $c['total']];
    }

    /** @param array<string, mixed> $loja @param list<array<string, mixed>> $itens @return string número do pedido */
    public function pedir(array $loja, array $itens, string $nome, string $telefone, ?string $recado): string
    {
        $biz = $loja['business_id'];
        if (DB::table('comvis_orcamentos')->where('business_id', $biz)->where('pela_internet', true)->where('created_at', '>=', now()->startOfDay())->count() >= self::ABERTOS_NO_DIA) {
            throw new \DomainException('Recebemos muitos pedidos hoje. Fale direto com a gráfica.');
        }
        $calc = $this->calcular($loja, $itens, 'Pedido pela internet de '.trim($nome).', telefone '.trim($telefone).'.'.(trim((string) $recado) === '' ? '' : ' '.trim((string) $recado)));
        $orc = $this->gravador->gravar($biz, $calc);
        $orc->forceFill(['pela_internet' => true])->save();

        return (string) $orc->numero;
    }

    /** @param array<string, mixed> $loja @param list<array<string, mixed>> $itens @return array<string, mixed> */
    private function calcular(array $loja, array $itens, ?string $obs = null): array
    {
        $nomes = array_column($loja['materiais'], 'nome', 'id');
        $pecas = array_map(fn (array $i) => ['material_id' => (int) $i['material_id'], 'descricao' => $nomes[(int) $i['material_id']] ?? throw new \DomainException('Escolha um dos produtos da lista.'),
            'largura_m' => (float) $i['largura_m'], 'altura_m' => (float) $i['altura_m'], 'quantidade' => (int) $i['quantidade'], 'preco_automatico' => true], $itens);
        try {
            return $this->calculadora->calcular(['data_emissao' => now()->toDateString(), 'observacoes' => $obs, 'itens' => $pecas], $loja['business_id']);
        } catch (\InvalidArgumentException $e) {
            throw new \DomainException('Confira as medidas e a quantidade.', 0, $e);
        }
    }
}
