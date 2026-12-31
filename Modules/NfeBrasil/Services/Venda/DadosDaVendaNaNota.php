<?php

declare(strict_types=1);

namespace Modules\NfeBrasil\Services\Venda;

use App\Contracts\Financeiro\RecebimentoDeFora;
use App\Services\Sells\PagamentoDaVendaPeloFinanceiro;
use App\Support\BR\Cnpj;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\Financeiro\Services\CobrancaNoFinanceiro;

/**
 * O que a venda já sabe e a nota precisa dizer: como foi paga, o CPF do consumidor, o transporte e o canal.
 *
 * Antes a nota saía sempre com "dinheiro", sem CPF na NFC-e e "sem frete", mesmo com tudo isso gravado
 * na venda. Leiaute 4.00: grupos YA (pagamento, NT 2023.004), X (transporte), E (destinatário) e
 * YB (intermediador). Só leitura, sempre no tenant da venda (ADR 0093).
 */
final class DadosDaVendaNaNota
{
    /** Formas nativas do sistema. O cartão depende do tipo e o Pix, de ter passado pelo gateway. */
    private const FORMAS = [
        'cash' => '01', 'cheque' => '02', 'card' => '03', 'bank_transfer' => '18', 'advance' => '21',
    ];

    /** Nomes que a empresa dá às formas livres (custom_pay_N), na ordem em que são procurados. */
    private const PELO_NOME = [
        '/pix/' => '20', '/boleto/' => '15', '/d[eé]bito/' => '04', '/cr[eé]dito (d[ae] )?loja|vale|troca|cr[eé]dito do cliente/' => '21',
        '/credi[aá]rio|fiado|prazo/' => '05', '/cr[eé]dito|cart[aã]o/' => '03', '/cheque/' => '02', '/dinheiro/' => '01',
        '/transfer|ted|dep[oó]sito/' => '18',
    ];

    /** Nome padrão das formas livres, o mesmo que a tela da venda mostra quando a empresa não deu nome. */
    private const NOME_PADRAO = ['custom_pay_1' => 'Pix', 'custom_pay_2' => 'Boleto', 'custom_pay_3' => 'Crediário'];

    /** Meio gravado na baixa do Financeiro (`fin_titulo_baixas.meio_pagamento`). O Pix de cobrança emitida é o 17. */
    private const DO_FINANCEIRO = [
        'dinheiro' => '01', 'cheque' => '02', 'cartao_credito' => '03', 'cartao_debito' => '04', 'boleto' => '15',
        'transferencia' => '18', 'pix' => '20', 'vale' => '21',
    ];

    /** O que o Financeiro grava e a SEFAZ não tem código: sai no 99, com o nome. */
    private const NOME_NO_FINANCEIRO = ['retencao' => 'Imposto retido', 'desconto' => 'Desconto concedido', 'compensacao' => 'Compensação'];

    /** Formas em que a SEFAZ exige o grupo do cartão (rejeição 391); 2 = maquininha não integrada. */
    private const COM_GRUPO_CARTAO = ['03', '04', '17'];

    /**
     * Pagamentos da nota. A soma fecha com o total da nota mais o troco; o que ainda não foi pago sai a
     * prazo. Venda separada (mercadoria e serviço) leva a parte proporcional de cada forma.
     *
     * O recebido tem dois livros: o caixa da venda (`transaction_payments`) e a baixa feita no Financeiro, que não
     * vira pagamento da venda. A nota lia só o primeiro, e a venda quitada no Financeiro saía "A prazo", com
     * duplicata (UC-FNFE-149). O que está nos dois conta uma vez só (`comoFoiQuitada`).
     *
     * @return array{pag:list<array<string,mixed>>,troco:float}
     */
    public static function pagamentos(object $venda, float $totalDaNota, bool $separada = false): array
    {
        $linhas = DB::table('transaction_payments')
            ->where('business_id', (int) $venda->business_id)
            ->where('transaction_id', (int) $venda->id)
            ->orderBy('id')
            ->get(['method', 'amount', 'is_return', 'card_type', 'gateway', 'transaction_no']);
        $nomes = (array) (json_decode((string) DB::table('business')->where('id', (int) $venda->business_id)
            ->value('custom_labels'), true)['payments'] ?? []);

        $fora = app(PagamentoDaVendaPeloFinanceiro::class)->comoFoiQuitada((int) $venda->business_id, (int) $venda->id);
        $todas = self::comOMeioDaCobranca((int) $venda->business_id, $linhas->all());
        foreach ($fora['recebido'] as $r) {
            $todas[] = (object) ['meio' => $r['meio'], 'amount' => $r['valor'] / 100, 'is_return' => 0, 'pelo_banco' => $r['pelo_banco']];
        }

        return self::montar($todas, $nomes, $totalDaNota, $separada ? (float) $venda->final_total : null, $fora['sem_dinheiro']);
    }

    /**
     * O retorno do banco lança todo recebimento na venda como transferência. O que o cliente usou (boleto, Pix ou
     * cartão) está na cobrança, e é isso que a nota diz.
     *
     * @param list<object> $linhas
     * @return list<object>
     */
    private static function comOMeioDaCobranca(int $businessId, array $linhas): array
    {
        $marca = '/^(?:' . RecebimentoDeFora::MARCA_DA_COBRANCA . '|' . RecebimentoDeFora::MARCA_DA_PARCELA . ')(\d+)$/';
        $cobrancaDe = [];
        foreach ($linhas as $i => $l) {
            if (preg_match($marca, (string) ($l->transaction_no ?? ''), $m)) {
                $cobrancaDe[$i] = (int) $m[1];
            }
        }
        if ($cobrancaDe === [] || ! Schema::hasTable('cobrancas')) {
            return $linhas;
        }
        $cobrancas = DB::table('cobrancas')->where('business_id', $businessId)->whereIn('id', $cobrancaDe)
            ->get(['id', 'tipo', 'forma_pagamento'])->keyBy('id');
        foreach ($cobrancaDe as $i => $id) {
            $c = $cobrancas[$id] ?? null;
            $meio = $c === null ? 'outro' : app(CobrancaNoFinanceiro::class)->meioPagamento($c->tipo, $c->forma_pagamento);
            if ($meio !== 'outro') {
                $linhas[$i]->meio = $meio;
                $linhas[$i]->pelo_banco = true;
            }
        }

        return $linhas;
    }

    /**
     * A conta dos pagamentos, sem banco.
     *
     * @param list<object> $linhas
     * @param array<string,string> $nomes
     * @param float|null $totalDaVenda informado só na venda separada, para o rateio
     * @param array<string,int> $semDinheiro centavos que deixaram de ser devidos sem pagamento; cobrem só o que falta
     * @return array{pag:list<array<string,mixed>>,troco:float}
     */
    public static function montar(array $linhas, array $nomes, float $totalDaNota, ?float $totalDaVenda = null, array $semDinheiro = []): array
    {
        $alvo = (int) round($totalDaNota * 100);
        $porForma = [];
        $troco = 0;
        foreach ($linhas as $l) {
            $cent = (int) round(abs((float) $l->amount) * 100);
            if ((bool) $l->is_return) {
                $troco += $cent;
                continue;
            }
            [$tpag, $nome] = self::forma($l, $nomes);
            $porForma[$tpag . '|' . $nome] = ($porForma[$tpag . '|' . $nome] ?? 0) + $cent;
        }
        $porForma = array_filter($porForma);

        // O troco sai do dinheiro. Sem dinheiro suficiente ele não existe na nota: abate da última forma.
        $dinheiro = '01|';
        $comTroco = $totalDaVenda === null && ($porForma[$dinheiro] ?? 0) >= $troco && array_sum($porForma) - $troco === $alvo;
        if (! $comTroco) {
            foreach (array_unique(array_merge([$dinheiro], array_reverse(array_keys($porForma)))) as $k) {
                $tira = min($troco, $porForma[$k] ?? 0);
                if ($tira > 0) {
                    $porForma[$k] -= $tira;
                    $troco -= $tira;
                }
            }
            $troco = 0;
            $porForma = array_filter($porForma);
            $recebido = array_sum($porForma);
            if ($totalDaVenda !== null && $totalDaVenda > 0) {
                $porForma = self::repartir($porForma, (int) round($recebido * min(1, $alvo / round($totalDaVenda * 100))));
            }
            if (array_sum($porForma) > $alvo) {
                $porForma = self::repartir($porForma, $alvo);
            }
        }

        $pag = [];
        foreach ($porForma as $k => $cent) {
            [$tpag, $nome] = explode('|', (string) $k, 2);
            $pag[] = array_filter([
                'indpag' => 0, 'tpag' => $tpag, 'xpag' => $nome,
                'card' => in_array($tpag, self::COM_GRUPO_CARTAO, true) ? ['tpintegra' => 2] : null,
                'vpag' => $cent / 100.0,
            ], fn ($v) => $v !== null && $v !== '');
        }
        $falta = $alvo - array_sum($porForma) + $troco;
        // Desconto dado na baixa, devolução e encontro de contas: ninguém pagou, mas também não é dívida nem duplicata.
        foreach ($semDinheiro as $motivo => $cent) {
            if ($totalDaVenda !== null && $totalDaVenda > 0) {
                $cent = (int) round($cent * min(1, $alvo / round($totalDaVenda * 100)));
            }
            $cent = min($cent, $falta);
            if ($cent > 0) {
                $pag[] = ['indpag' => 0, 'tpag' => '99', 'xpag' => self::NOME_NO_FINANCEIRO[$motivo], 'vpag' => $cent / 100.0];
                $falta -= $cent;
            }
        }
        if ($falta > 0) {
            $pag[] = ['indpag' => 1, 'tpag' => '99', 'xpag' => 'A prazo', 'vpag' => $falta / 100.0];
        }

        return ['pag' => $pag, 'troco' => $troco / 100.0];
    }

    /**
     * Código da SEFAZ e, só no 99, o nome da forma (obrigatório nele, rejeição 441).
     *
     * @param array<string,string> $nomes
     * @return array{0:string,1:string}
     */
    private static function forma(object $linha, array $nomes): array
    {
        if (($meio = (string) ($linha->meio ?? '')) !== '') {
            $codigo = $meio === 'pix' && $linha->pelo_banco ? '17' : (self::DO_FINANCEIRO[$meio] ?? null);

            return $codigo === null ? ['99', self::NOME_NO_FINANCEIRO[$meio] ?? 'Outros'] : [$codigo, ''];
        }
        $metodo = (string) $linha->method;
        $nome = trim((string) ($nomes[$metodo] ?? '')) ?: (self::NOME_PADRAO[$metodo] ?? '');
        $codigo = self::FORMAS[$metodo] ?? null;
        if ($metodo === 'card' && preg_match('/deb/i', (string) ($linha->card_type ?? ''))) {
            $codigo = '04';
        }
        if ($codigo === null) {
            foreach (self::PELO_NOME as $padrao => $c) {
                if (preg_match($padrao . 'iu', $nome)) {
                    $codigo = $c;
                    break;
                }
            }
        }
        // Pix cobrado por gateway tem QR próprio da cobrança (dinâmico); o de chave é estático.
        if ($codigo === '20' && trim((string) ($linha->gateway ?? '')) !== '') {
            $codigo = '17';
        }

        return $codigo === null ? ['99', mb_substr($nome ?: 'Outros', 0, 60)] : [$codigo, ''];
    }

    /**
     * Reparte um total em centavos na proporção das formas; a sobra do arredondamento vai na maior.
     *
     * @param array<string,int> $partes
     * @return array<string,int>
     */
    private static function repartir(array $partes, int $total): array
    {
        $soma = array_sum($partes);
        if ($soma <= 0) {
            return [];
        }
        $novas = array_map(fn (int $p) => intdiv($p * $total, $soma), $partes);
        $maior = array_search(max($partes), $partes, true);
        $novas[$maior] += $total - array_sum($novas);

        return array_filter($novas);
    }

    /**
     * Consumidor da NFC-e: o CPF informado na venda ou o do cadastro do cliente. CPF que não confere não
     * vai, porque a SEFAZ rejeitaria a nota (237). CNPJ também não: venda a empresa sai em NF-e.
     *
     * @return array{cpf:string,nome?:string}|null
     */
    public static function consumidor(object $venda): ?array
    {
        $cliente = empty($venda->contact_id) ? null : DB::table('contacts')
            ->where('business_id', (int) $venda->business_id)->where('id', (int) $venda->contact_id)->first();
        $doCadastro = Cnpj::documentoFiscal((string) (($cliente->tax_number ?? '') ?: ($cliente->cpf_cnpj ?? '')));
        $naVenda = (string) preg_replace('/\D/', '', (string) ($venda->cpf_nota ?? ''));
        $cpf = self::cpfConfere($naVenda) ? $naVenda : (self::cpfConfere($doCadastro) ? $doCadastro : null);
        if ($cpf === null) {
            return null;
        }
        $nome = $cpf === $doCadastro ? trim((string) (($cliente->supplier_business_name ?? '') ?: ($cliente->name ?? ''))) : '';

        return ['cpf' => $cpf] + ($nome !== '' ? ['nome' => mb_substr($nome, 0, 60)] : []);
    }

    /** Dígitos verificadores do CPF. */
    public static function cpfConfere(string $cpf): bool
    {
        if (! preg_match('/^\d{11}$/', $cpf) || preg_match('/^(\d)\1{10}$/', $cpf)) {
            return false;
        }
        foreach ([9, 10] as $n) {
            $soma = 0;
            for ($i = 0; $i < $n; $i++) {
                $soma += (int) $cpf[$i] * ($n + 1 - $i);
            }
            if ((int) $cpf[$n] !== ($soma * 10 % 11) % 10) {
                return false;
            }
        }

        return true;
    }

    /**
     * Transporte da NF-e: quem paga o frete, transportadora, veículo e volumes gravados na venda. Venda
     * com frete cobrado e sem modalidade escolhida sai por conta do remetente (0). O veículo só vai em
     * operação dentro do estado (a SEFAZ recusa nas outras).
     *
     * @return array<string,mixed>
     */
    public static function transporte(object $venda, bool $dentroDoEstado): array
    {
        $modo = isset($venda->mod_frete) && $venda->mod_frete !== '' ? (int) $venda->mod_frete : null;
        $modo ??= (float) ($venda->shipping_charges ?? 0) > 0 ? 0 : 9;
        if (! in_array($modo, [0, 1, 2, 3, 4], true)) {
            return ['mod_frete' => 9];
        }
        $out = ['mod_frete' => $modo];

        $t = empty($venda->transportadora_id) ? null : DB::table('transportadoras')
            ->leftJoin('cities', 'cities.id', '=', 'transportadoras.cidade_id')
            ->where('transportadoras.business_id', (int) $venda->business_id)
            ->where('transportadoras.id', (int) $venda->transportadora_id)
            ->first(['transportadoras.razao_social', 'transportadoras.cnpj_cpf', 'transportadoras.logradouro', 'cities.nome as cidade', 'cities.uf']);
        if ($t !== null) {
            $doc = Cnpj::documentoFiscal((string) $t->cnpj_cpf);
            $out['transportadora'] = array_filter([
                'cnpj' => strlen($doc) === 14 && ! preg_match('/^0+$/', $doc) ? $doc : null,
                'cpf' => self::cpfConfere($doc) ? $doc : null,
                'nome' => mb_substr(trim((string) $t->razao_social), 0, 60),
                'endereco' => mb_substr(trim((string) $t->logradouro), 0, 60),
                'municipio' => mb_substr(trim((string) $t->cidade), 0, 60),
                'uf' => strtoupper(trim((string) $t->uf)),
            ]);
        }

        $placa = strtoupper((string) preg_replace('/[^A-Za-z0-9]/', '', (string) ($venda->placa ?? '')));
        if ($dentroDoEstado && preg_match('/^([A-Z]{2,3}[0-9]{4}|[A-Z]{3}[0-9][A-Z][0-9]{2}|[A-Z]{4}[0-9]{3})$/', $placa)) {
            $out['veiculo'] = array_filter([
                'placa' => $placa,
                'uf' => preg_match('/^[A-Z]{2}$/', $uf = strtoupper(trim((string) ($venda->uf ?? '')))) ? $uf : null,
                'rntc' => preg_replace('/[^A-Za-z0-9]/', '', (string) ($venda->rntc ?? '')) ?: null,
            ]);
        }

        $volumes = array_filter([
            'quantidade' => (int) ($venda->qtd_volumes ?? 0),
            'especie' => trim((string) ($venda->especie ?? '')),
            'marca' => trim((string) ($venda->marca_volumes ?? '')),
            'numeracao' => trim((string) ($venda->numeracao_volumes ?? '')),
            'peso_liquido' => (float) ($venda->peso_liquido ?? 0),
            'peso_bruto' => (float) ($venda->peso_bruto ?? 0),
        ]);

        return $volumes === [] ? $out : $out + ['volumes' => $volumes];
    }

    /**
     * Canal da venda (indPres): pedido de marketplace e da loja virtual saem como internet; o de
     * marketplace leva também quem intermediou (rejeições 434 a 436).
     *
     * @param array<string,mixed>|null $destinatarioExterno
     * @return array{ind_pres:int,ind_intermed?:int,intermediador?:array{cnpj:string,id:string}}
     */
    public static function canal(object $venda, ?array $destinatarioExterno): array
    {
        $cnpj = (string) preg_replace('/\D/', '', (string) ($destinatarioExterno['intermediador']['cnpj'] ?? ''));
        $id = trim((string) ($destinatarioExterno['intermediador']['id'] ?? ''));
        if (strlen($cnpj) === 14 && strlen($id) >= 2) {
            return ['ind_pres' => 2, 'ind_intermed' => 1, 'intermediador' => ['cnpj' => $cnpj, 'id' => mb_substr($id, 0, 60)]];
        }

        $naInternet = $destinatarioExterno !== null || ! empty($venda->woocommerce_order_id);

        return $naInternet ? ['ind_pres' => 2, 'ind_intermed' => 0] : ['ind_pres' => 1];
    }
}
