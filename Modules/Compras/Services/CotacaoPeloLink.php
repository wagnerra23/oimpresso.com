<?php

declare(strict_types=1);

namespace Modules\Compras\Services;

use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use stdClass;

/**
 * O fornecedor responde a cotação sozinho, por um endereço só dele (US-ESTOQUE-012, regra `cotacao_pelo_link`).
 *
 * Quem tem o endereço vê o que foi pedido e a própria resposta, nunca o preço de outro fornecedor. O endereço vale 15 dias e
 * enquanto a cotação está aberta. No banco fica só o resumo (sha256) dele. Ninguém recebe nada sozinho: a pessoa copia o
 * endereço e manda como quiser.
 */
final class CotacaoPeloLink
{
    private const DIAS = 15;

    public function __construct(private readonly CotacaoDeCompra $cotacoes) {}

    /** Endereço do fornecedor; pedir de novo devolve o mesmo e renova o prazo. */
    public function endereco(int $empresa, int $cotacao, int $fornecedor): string
    {
        $aberta = DB::table('compras_cotacoes')->where('business_id', $empresa)->where('id', $cotacao)->where('status', CotacaoDeCompra::ABERTA)->exists();
        if (! $aberta || ! DB::table('compras_cotacao_fornecedores')->where('business_id', $empresa)->where('cotacao_id', $cotacao)->where('contact_id', $fornecedor)->exists()) {
            throw new InvalidArgumentException('Só dá para mandar o link de uma cotação aberta, para quem foi convidado.');
        }
        $senha = hash_hmac('sha256', "cotacao|{$empresa}|{$cotacao}|{$fornecedor}", (string) config('app.key'));
        DB::table('compras_cotacao_links')->updateOrInsert(['cotacao_id' => $cotacao, 'contact_id' => $fornecedor],
            ['business_id' => $empresa, 'chave' => hash('sha256', $senha), 'vale_ate' => now()->addDays(self::DIAS), 'updated_at' => now()]);

        return route('cotacao.responder', ['senha' => $senha]);
    }

    /** O que o fornecedor vê. Nulo quando o endereço não existe, venceu ou a cotação fechou. @return array<string, mixed>|null */
    public function abrir(string $senha): ?array
    {
        $l = $this->achar($senha);
        if ($l === null) {
            return null;
        }
        $itens = DB::table('compras_cotacao_itens as i')->join('variations as v', 'v.id', '=', 'i.variation_id')->join('products as p', 'p.id', '=', 'i.product_id')->leftJoin('units as u', 'u.id', '=', 'p.unit_id')
            ->leftJoin('compras_cotacao_respostas as r', fn ($j) => $j->on('r.item_id', '=', 'i.id')->where('r.contact_id', $l->contact_id))->where('i.cotacao_id', $l->cotacao_id)->orderBy('i.id')
            ->selectRaw("i.id, i.quantidade, IF(p.type = 'variable', CONCAT(p.name, ' ', v.name), p.name) as produto, u.short_name as unidade, r.preco_unitario as preco, r.prazo_dias as prazo")->get();

        return ['empresa' => $l->empresa, 'fornecedor' => $l->fornecedor, 'ref' => $l->ref_no, 'vale_ate' => $l->vale_ate, 'respondido_em' => $l->respondido_em, 'frete' => $l->frete, 'itens' => $itens];
    }

    /** @param array<int|string, array{preco?: string|null, prazo?: string|int|null}> $itens @return bool falso quando o endereço não vale mais */
    public function responder(string $senha, array $itens, ?string $frete): bool
    {
        return DB::transaction(function () use ($senha, $itens, $frete): bool {
            $l = $this->achar($senha);
            if ($l === null) {
                return false;
            }
            $respostas = [];
            foreach ($itens as $id => $i) {
                $preco = self::numero($i['preco'] ?? null);
                if ($preco !== null && (float) $preco > 0) {
                    $respostas[(int) $id] = ['preco_unitario' => $preco, 'prazo_dias' => ($i['prazo'] ?? '') === '' ? null : (int) $i['prazo']];
                }
            }
            if ($respostas === []) {
                throw new InvalidArgumentException('Informe o preço de ao menos um item.');
            }
            // Item que ele deixou em branco agora deixa de ter resposta: não vale o preço antigo.
            DB::table('compras_cotacao_respostas')->where('cotacao_id', $l->cotacao_id)->where('contact_id', $l->contact_id)->whereNotIn('item_id', array_keys($respostas))->delete();
            $this->cotacoes->responder((int) $l->business_id, (int) $l->cotacao_id, (int) $l->contact_id, $respostas, self::numero($frete) ?? '0');
            DB::table('compras_cotacao_links')->where('id', $l->id)->update(['respondido_em' => now(), 'updated_at' => now()]);

            return true;
        });
    }

    private function achar(string $senha): ?stdClass
    {
        return DB::table('compras_cotacao_links as l')->join('compras_cotacoes as c', fn ($j) => $j->on('c.id', '=', 'l.cotacao_id')->on('c.business_id', '=', 'l.business_id'))
            ->join('compras_cotacao_fornecedores as f', fn ($j) => $j->on('f.cotacao_id', '=', 'l.cotacao_id')->on('f.contact_id', '=', 'l.contact_id'))->join('business as b', 'b.id', '=', 'l.business_id')->join('contacts as k', 'k.id', '=', 'l.contact_id')
            ->where('l.chave', hash('sha256', $senha))->where('l.vale_ate', '>', now())->where('c.status', CotacaoDeCompra::ABERTA)
            ->selectRaw("l.*, c.ref_no, b.name as empresa, f.frete, COALESCE(NULLIF(k.supplier_business_name, ''), k.name) as fornecedor")->first();
    }

    /** "1.234,56", "1234,56" ou "1234.56" viram "1234.56"; vazio vira nulo. */
    private static function numero(?string $t): ?string
    {
        $t = trim((string) $t);
        if ($t === '') {
            return null;
        }
        $n = str_contains($t, ',') ? str_replace(',', '.', str_replace('.', '', $t)) : $t;
        if (preg_match('/^\d{1,12}(\.\d{1,4})?$/', $n) !== 1) {
            throw new InvalidArgumentException("Não entendi o valor \"{$t}\". Escreva como 12,50.");
        }

        return $n;
    }
}
