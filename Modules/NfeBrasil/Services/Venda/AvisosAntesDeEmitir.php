<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Venda;

use App\Support\BR\Uf;
use App\Transaction;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\SeparacaoNotasDaVenda;
use Modules\NfeBrasil\Services\Tributacao\SimplesNaReforma;

/**
 * O que conferir na venda antes de emitir: nota que parece repetida e preço fora do comum.
 * Só avisa, nunca bloqueia: a pessoa decide.
 */
final class AvisosAntesDeEmitir
{
    /** Janela da nota parecida, em dias. */
    public const DIAS = 7;

    /** Quantas vezes acima ou abaixo do preço do cadastro já é fora do comum. */
    public const VEZES = 5;

    /**
     * @param string $modelo 55 (NF-e) ou 65 (NFC-e, que não exige o cadastro do cliente)
     * @return list<string>
     */
    public static function de(Transaction $venda, string $modelo = '55'): array
    {
        $biz = (int) $venda->business_id;
        $avisos = [];

        $daVenda = NfeEmissao::where('business_id', $biz)->where('transaction_id', $venda->id)->where('status', 'autorizada')->orderByDesc('id')->first();
        if ($daVenda !== null) {
            $avisos[] = "Esta venda já tem a nota {$daVenda->numero} autorizada.";
        } elseif ($venda->contact_id) {
            $parecida = NfeEmissao::where('nfe_emissoes.business_id', $biz)->where('nfe_emissoes.status', 'autorizada')
                ->where('nfe_emissoes.valor_total', $venda->final_total)->where('nfe_emissoes.emitido_em', '>=', now()->subDays(self::DIAS))
                ->whereIn('nfe_emissoes.transaction_id', fn ($q) => $q->select('id')->from('transactions')
                    ->where('business_id', $biz)->where('contact_id', $venda->contact_id)->where('id', '<>', $venda->id))
                ->orderByDesc('nfe_emissoes.id')->first();
            // O cliente genérico do balcão compra o mesmo valor o dia todo: não é sinal de repetição.
            $balcao = (bool) DB::table('contacts')->where('business_id', $biz)->where('id', $venda->contact_id)->value('is_default');
            if ($parecida !== null && ! $balcao) {
                $avisos[] = "Este cliente já tem a nota {$parecida->numero} do mesmo valor, de {$parecida->emitido_em?->format('d/m/Y')}. Confira se não é repetida.";
            }
        }

        $linhas = DB::table('transaction_sell_lines as l')->join('variations as v', 'v.id', '=', 'l.variation_id')->join('products as p', 'p.id', '=', 'l.product_id')
            ->where('l.transaction_id', $venda->id)->where('p.business_id', $biz)->whereNull('l.parent_sell_line_id')
            ->get(['p.name', 'l.unit_price', 'v.default_sell_price']);
        foreach ($linhas as $l) {
            [$preco, $cadastro] = [(float) $l->unit_price, (float) $l->default_sell_price];
            if ($preco > 0 && $cadastro > 0 && ($preco > $cadastro * self::VEZES || $preco * self::VEZES < $cadastro)) {
                $avisos[] = "{$l->name}: o preço está " . ($preco > $cadastro ? 'mais de ' . self::VEZES . ' vezes acima' : 'menos de um quinto') . ' do preço do cadastro.';
            }
        }

        if (($simples = SimplesNaReforma::aviso($biz, CarbonImmutable::now())) !== null) {
            $avisos[] = $simples;
        }

        $cliente = $modelo === '65' ? null : DB::table('contacts')->where('business_id', $biz)->where('id', $venda->contact_id)->first(['city', 'state', 'city_code', 'tax_number', 'cpf_cnpj', 'is_default']);
        if ($cliente !== null && ! $cliente->is_default && ! $cliente->tax_number && ! $cliente->cpf_cnpj) {
            $avisos[] = 'O cliente está sem CPF ou CNPJ, e a NF-e não sai sem ele. Complete o cadastro ou use a NFC-e.';
        }
        if ($cliente !== null && ($cliente->tax_number || $cliente->cpf_cnpj)) {
            $escrito = trim((string) $cliente->state);
            if ($escrito !== '' && ! preg_match('/^[A-Za-z]{2}$/', $escrito)) {
                $sigla = Uf::sigla($escrito);
                $avisos[] = "O estado do cliente está escrito como {$escrito}. A nota só lê a sigla e usaria o estado da sua empresa: troque" . ($sigla === null ? '' : " por {$sigla}") . ' no cadastro.';
            }
            $uf = (string) DB::table('business_locations')->where('business_id', $biz)->where('id', $venda->location_id)->value('state');
            if (($cidade = CidadesDaNota::aviso($cliente, strtoupper(trim($uf)))) !== null) {
                $avisos[] = $cidade;
            }
        }

        $servico = SeparacaoNotasDaVenda::servicoDaOs($venda);
        if ($servico > 0) {
            $avisos[] = 'Esta venda tem ' . number_format($servico, 2, ',', '.') . ' de serviço da OS. Para o serviço não sair como mercadoria, use Emitir NF-e + NFS-e.';
        }

        return $avisos;
    }
}
