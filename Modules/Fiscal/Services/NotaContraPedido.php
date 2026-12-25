<?php

declare(strict_types=1);

namespace Modules\Fiscal\Services;

use App\Services\Purchase\PedidosAbertosDoFornecedor;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Fiscal\Services\Sped\NotaNoSped;
use Modules\NfeBrasil\Models\NfeDfeRecebido;
use Modules\NfeBrasil\Support\ArquivoFiscal;
use RuntimeException;

/**
 * A nota do fornecedor contra o que a empresa pediu a ele: quantidade a mais, preço maior, item que ninguém pediu e item
 * que não veio. Compara com os pedidos de compra ainda abertos do fornecedor. Só lê: não recebe, não manifesta, não muda preço.
 */
class NotaContraPedido
{
    public function __construct(private readonly PedidosAbertosDoFornecedor $pedidos) {}

    /** @return array{pedidos:list<string>,itens:list<array{nome:string,situacao:string,nota:array{quantidade:float,preco:float}|null,pedido:array{quantidade:float,preco:float}|null}>,a_mais:float} */
    public function conferir(int $businessId, int $dfeId): array
    {
        $dfe = NfeDfeRecebido::where('business_id', $businessId)->whereKey($dfeId)->firstOrFail();
        $disco = Storage::disk(config('nfebrasil.dfes_recebidos_disk', ArquivoFiscal::DISCO));
        $nota = NotaNoSped::ler($dfe->xml_path && $disco->exists($dfe->xml_path) ? (string) $disco->get($dfe->xml_path) : ArquivoFiscal::ler((string) $dfe->xml_path), true)
            ?? throw new RuntimeException('Esta nota ainda não tem o XML completo. Dê ciência e busque de novo.');
        $cnpj = (string) preg_replace('/\D/', '', (string) $dfe->cnpj_emitente);
        $fornecedores = DB::table('contacts')->where('business_id', $businessId)->whereNull('deleted_at')->whereIn('type', ['supplier', 'both'])
            ->whereRaw("REPLACE(REPLACE(REPLACE(COALESCE(tax_number, ''), '.', ''), '/', ''), '-', '') = ?", [$cnpj])->pluck('id');
        $abertos = $cnpj === '' ? [] : array_merge(...$fornecedores->map(fn ($id) => $this->pedidos->listar($businessId, (int) $id))->all(), ...[[]]);
        if ($abertos === []) {
            throw new RuntimeException('Não há pedido de compra aberto deste fornecedor.');
        }

        $ligados = DB::table('nfe_dfe_itens')->where('business_id', $businessId)->where('dfe_recebido_id', $dfeId)->orderBy('id')->pluck('variation_id')->all();
        $pedido = [];
        foreach ($abertos as $p) {
            foreach ($p['linhas'] as $l) {
                $a = $pedido[$l['variation_id']] ?? ['nome' => $l['product_name'], 'quantidade' => 0.0, 'preco' => 0.0];
                // Mais de um pedido do mesmo produto: soma a quantidade e fica com o maior preço combinado.
                $pedido[$l['variation_id']] = ['nome' => $a['nome'], 'quantidade' => $a['quantidade'] + $l['a_receber'], 'preco' => max($a['preco'], $l['purchase_price'])];
            }
        }
        $porCodigo = DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $businessId)->whereNull('v.deleted_at')
            ->whereIn('v.sub_sku', array_column($nota->itens, 'codigo'))->pluck('v.id', 'v.sub_sku');

        $itens = $veio = [];
        foreach ($nota->itens as $k => $i) {
            $v = (int) ($ligados[$k] ?? 0) ?: (int) ($porCodigo[$i['codigo']] ?? 0);
            $preco = $i['quantidade'] > 0 ? round(($i['valor'] - $i['desconto']) / 100 / $i['quantidade'], 4) : 0.0;
            $daNota = ['quantidade' => $i['quantidade'], 'preco' => $preco];
            if ($v === 0) {
                $itens[] = ['nome' => $i['descricao'], 'situacao' => 'sem_ligacao', 'nota' => $daNota, 'pedido' => null];
                continue;
            }
            // O mesmo produto em duas linhas da nota conta junto, pelo maior preço.
            $veio[$v] = ['nome' => $pedido[$v]['nome'] ?? $i['descricao'], 'quantidade' => ($veio[$v]['quantidade'] ?? 0.0) + $i['quantidade'], 'preco' => max($veio[$v]['preco'] ?? 0.0, $preco)];
        }
        $aMais = 0.0;
        foreach ($veio as $v => $n) {
            $p = $pedido[$v] ?? null;
            $situacao = match (true) {
                $p === null => 'nao_pedido',
                $n['quantidade'] > $p['quantidade'] + 0.0001 => 'quantidade_maior',
                $n['preco'] > $p['preco'] + 0.005 => 'preco_maior',
                $n['quantidade'] < $p['quantidade'] - 0.0001 => 'parcial',
                default => 'ok',
            };
            $aMais += $p === null ? $n['quantidade'] * $n['preco']
                : max(0.0, $n['quantidade'] - $p['quantidade']) * $n['preco'] + min($n['quantidade'], $p['quantidade']) * max(0.0, $n['preco'] - $p['preco']);
            $itens[] = ['nome' => $n['nome'], 'situacao' => $situacao, 'nota' => ['quantidade' => $n['quantidade'], 'preco' => $n['preco']], 'pedido' => $p === null ? null : ['quantidade' => $p['quantidade'], 'preco' => $p['preco']]];
        }
        foreach (array_diff_key($pedido, $veio) as $p) {
            $itens[] = ['nome' => $p['nome'], 'situacao' => 'nao_veio', 'nota' => null, 'pedido' => ['quantidade' => $p['quantidade'], 'preco' => $p['preco']]];
        }

        return ['pedidos' => array_map(fn (array $p): string => (string) ($p['ref_no'] ?: $p['id']), $abertos), 'itens' => $itens, 'a_mais' => round($aMais, 2)];
    }
}
