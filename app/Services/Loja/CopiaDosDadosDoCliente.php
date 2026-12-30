<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Contact;
use App\Contracts\Privacidade\MostraDadosDaPessoa;
use App\Services\Acesso\ContasDaPessoa;
use App\Services\Acesso\LojasPermitidas;
use App\Services\Pessoas\LojasDaPessoa;
use App\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A cópia que a pessoa pede dos próprios dados (UC-DPESL-03): um zip com uma planilha por assunto. Só lê, e registra quem
 * gerou. Quem gera leva só os assuntos que abre no sistema; o resto vai dito no LEIA-ME. Cada módulo entrega o que é dele por `MostraDadosDaPessoa`. Tier 0: a empresa é sempre explícita.
 */
final class CopiaDosDadosDoCliente
{
    private const CADASTRO = ['name' => 'Nome', 'supplier_business_name' => 'Razão social', 'nome_fantasia' => 'Nome fantasia', 'cpf_cnpj' => 'CPF ou CNPJ', 'tax_number' => 'Documento', 'rg' => 'RG', 'ie_rg' => 'RG ou IE',
        'inscricao_estadual' => 'Inscrição estadual', 'dob' => 'Nascimento', 'nascimento' => 'Nascimento (cadastro antigo)', 'mobile' => 'Celular', 'landline' => 'Telefone', 'alternate_number' => 'Outro telefone', 'tel2' => 'Segundo telefone',
        'email' => 'E-mail', 'email_billing' => 'E-mail de cobrança', 'email_nfe' => 'E-mail da nota', 'cep' => 'CEP', 'zip_code' => 'CEP (cadastro antigo)', 'rua' => 'Rua', 'address_line_1' => 'Endereço', 'numero' => 'Número',
        'complemento' => 'Complemento', 'address_line_2' => 'Endereço, linha 2', 'bairro' => 'Bairro', 'neighborhood' => 'Bairro (cadastro antigo)', 'city' => 'Cidade', 'state' => 'Estado', 'shipping_address' => 'Endereço de entrega',
        'tamanho_blusa' => 'Tamanho de blusa', 'tamanho_calca' => 'Tamanho de calça', 'tamanho_calcado' => 'Tamanho de calçado', 'obs_comercial' => 'Observação', 'mensagem_venda' => 'Mensagem na venda',
        'whatsapp_consent' => 'Aceita WhatsApp', 'email_consent' => 'Aceita e-mail', 'consent_updated_at' => 'Resposta registrada em', 'created_at' => 'Cadastrado em'];

    private const QUEM = ['Vendas' => CopiaDosModulos::VENDAS, 'Itens das vendas' => CopiaDosModulos::VENDAS, 'Pagamentos' => CopiaDosModulos::VENDAS, 'Contas' => CopiaDosModulos::CONTAS];

    /** @return string caminho do zip temporário; quem chama apaga depois de enviar */
    public function gerar(Contact $c, string $pedidoPor, User $quem): string
    {
        $caminho = (string) tempnam(sys_get_temp_dir(), 'titular');
        $zip = new \ZipArchive();
        if ($zip->open($caminho, \ZipArchive::CREATE | \ZipArchive::OVERWRITE) !== true) {
            throw new LojaException('Não deu para montar o arquivo. Tente de novo.');
        }
        $contagem = [];
        foreach ($this->assuntos($c, $quem) as $nome => ['colunas' => $colunas, 'linhas' => $linhas]) {
            [$csv, $quantas] = $this->planilha($colunas, $linhas);
            if ($quantas > 0) {
                $zip->addFromString("{$nome}.csv", $csv);
                $contagem[$nome] = $quantas;
            }
        }
        $zip->addFromString('LEIA-ME.txt', $this->leiaMe($c, $quem));
        $zip->close();

        DB::table('loja_pedidos_de_dados')->insert(['business_id' => $c->business_id, 'contact_id' => $c->id, 'tipo' => 'copia', 'pedido_por' => $pedidoPor, 'user_id' => $quem->id, 'created_at' => now(),
            'resumo' => json_encode($contagem, JSON_UNESCAPED_UNICODE)]);
        activity('crm.contact')->performedOn($c)->withProperties(['copia_dos_dados' => array_keys($contagem)])->log('Cópia dos dados pessoais gerada a pedido');

        return $caminho;
    }

    /** @return array<string, array{colunas: list<string>, linhas: iterable<int, list<mixed>>}> */
    private function assuntos(Contact $c, User $quem): array
    {
        $biz = (int) $c->business_id;
        $id = (int) $c->id;
        $extras = (array) json_decode((string) DB::table('business')->where('id', $biz)->value('custom_labels'), true);
        $cadastro = [];
        foreach (self::CADASTRO as $coluna => $rotulo) {
            $valor = $c->getAttribute($coluna);
            if (! in_array($valor, [null, ''], true)) {
                $cadastro[] = [$rotulo, is_bool($valor) || str_ends_with($coluna, '_consent') ? ($valor ? 'Sim' : 'Não') : (string) $valor];
            }
        }
        foreach (range(1, 10) as $n) {
            if (! in_array($c->getAttribute("custom_field{$n}"), [null, ''], true)) {
                $cadastro[] = [(string) ($extras['contact']["custom_field_{$n}"] ?? "Campo extra {$n}"), (string) $c->getAttribute("custom_field{$n}")];
            }
        }
        $tabela = fn (string $t, array $colunas, callable $q) => ['colunas' => array_values($colunas), 'linhas' => Schema::hasTable($t)
            ? $q(DB::table($t)->where($t.'.business_id', $biz))->select(array_keys($colunas))->cursor()->map(fn ($l) => array_values((array) $l)) : []];
        $vendas = fn ($q) => $q->where('transactions.contact_id', $id)->whereIn('transactions.type', ['sell', 'sell_return'])->tap(LojasPermitidas::limite('transactions.location_id'))->whereRaw(LojasDaPessoa::sql());

        $saida = [
            'Cadastro' => ['colunas' => ['Dado', 'Valor'], 'linhas' => $cadastro],
            'Endereços' => $tabela('contact_addresses', ['label' => 'Nome', 'zip_code' => 'CEP', 'address_line_1' => 'Endereço', 'numero' => 'Número', 'address_line_2' => 'Complemento', 'neighborhood' => 'Bairro', 'city' => 'Cidade', 'state' => 'Estado'],
                fn ($q) => $q->where('contact_id', $id)->whereNull('deleted_at')->orderBy('id')),
            'Vendas' => $tabela('transactions', ['transaction_date' => 'Data', 'invoice_no' => 'Número', 'type' => 'Tipo', 'status' => 'Situação', 'payment_status' => 'Pagamento', 'final_total' => 'Total', 'shipping_address' => 'Entrega em'],
                fn ($q) => $vendas($q)->orderBy('transactions.id')),
            'Itens das vendas' => $tabela('transactions', ['transactions.invoice_no' => 'Venda', 'p.name' => 'Item', 'l.quantity' => 'Quantidade', 'l.unit_price_inc_tax' => 'Preço'],
                fn ($q) => $vendas($q)->join('transaction_sell_lines as l', 'l.transaction_id', '=', 'transactions.id')->join('products as p', 'p.id', '=', 'l.product_id')->orderBy('l.id')),
            'Pagamentos' => $tabela('transactions', ['tp.paid_on' => 'Data', 'transactions.invoice_no' => 'Venda', 'tp.method' => 'Forma', 'tp.amount' => 'Valor'],
                fn ($q) => $vendas($q)->join('transaction_payments as tp', 'tp.transaction_id', '=', 'transactions.id')->orderBy('tp.id')),
            'Contas' => $tabela('fin_titulos', ['numero' => 'Número', 'tipo' => 'Tipo', 'emissao' => 'Emissão', 'vencimento' => 'Vencimento', 'valor_total' => 'Valor', 'valor_aberto' => 'Em aberto', 'status' => 'Situação'],
                fn ($q) => ContasDaPessoa::limitar($q->where('cliente_id', $id)->whereNull('deleted_at')->orderBy('id'), $biz)),
            'Anotações' => $tabela('document_and_notes', ['created_at' => 'Quando', 'heading' => 'Título', 'description' => 'Texto'],
                fn ($q) => $q->where('notable_type', Contact::class)->where('notable_id', $id)->where('is_private', 0)->orderBy('id')),
            'Pedidos e autorizações' => $tabela('loja_pedidos_de_dados', ['created_at' => 'Quando', 'tipo' => 'O quê', 'pedido_por' => 'Por onde', 'whatsapp' => 'Aceitou WhatsApp', 'email' => 'Aceitou e-mail'],
                fn ($q) => $q->where('contact_id', $id)->orderBy('id')),
        ];
        foreach (self::QUEM as $assunto => $permissoes) {
            if (! CopiaDosModulos::pode($quem, $permissoes)) {
                unset($saida[$assunto]);
            }
        }
        $saida += app(CopiaDosModulos::class)->assuntos($biz, $id, $quem);
        foreach (app()->tagged(MostraDadosDaPessoa::ETIQUETA) as $modulo) {
            $saida += CopiaDosModulos::pode($quem, $modulo->quemVe()) ? $modulo->mostrar($biz, $id) : [];
        }

        return $saida;
    }

    /**
     * @param  list<string>  $colunas
     * @param  iterable<int, list<mixed>>  $linhas
     * @return array{0: string, 1: int}
     */
    private function planilha(array $colunas, iterable $linhas): array
    {
        $f = fopen('php://temp', 'w+');
        fwrite($f, "\xEF\xBB\xBF");
        fputcsv($f, $colunas, ';', '"', '');
        $n = 0;
        foreach ($linhas as $linha) {
            // Texto que começa como fórmula vira texto: a planilha vai para fora da empresa.
            fputcsv($f, array_map(fn ($v) => preg_match('/^[=+\-@\t]/', (string) $v) && ! is_numeric($v) ? "'".$v : (string) $v, $linha), ';', '"', '');
            $n++;
        }
        rewind($f);
        $csv = (string) stream_get_contents($f);
        fclose($f);

        return [$csv, $n];
    }

    private function leiaMe(Contact $c, User $quem): string
    {
        $empresa = (string) DB::table('business')->where('id', $c->business_id)->value('name');
        [$biz, $id] = [(int) $c->business_id, (int) $c->id];
        $faltam = app(CopiaDosModulos::class)->faltam($biz, $id, $quem);
        $vendas = fn () => DB::table('transactions')->where('business_id', $biz)->where('contact_id', $id)->whereIn('type', ['sell', 'sell_return']);
        if (! CopiaDosModulos::pode($quem, CopiaDosModulos::VENDAS) && $vendas()->exists()) {
            $faltam[] = 'vendas e pagamentos';
        } elseif (LojasDaPessoa::limitada() && $vendas()->whereRaw(LojasDaPessoa::sql())->count() < $vendas()->count()) {
            $faltam[] = 'outras vendas e pagamentos';
        }
        $contas = fn () => DB::table('fin_titulos')->where('business_id', $biz)->where('cliente_id', $id)->whereNull('deleted_at');
        if (! CopiaDosModulos::pode($quem, CopiaDosModulos::CONTAS) && $contas()->exists()) {
            $faltam[] = 'contas';
        } elseif (ContasDaPessoa::limitada($biz) && ContasDaPessoa::limitar($contas(), $biz)->count() < $contas()->count()) {
            $faltam[] = 'outras contas';
        }
        foreach (app()->tagged(MostraDadosDaPessoa::ETIQUETA) as $modulo) {
            foreach (CopiaDosModulos::pode($quem, $modulo->quemVe()) ? [] : $modulo->mostrar($biz, $id) as $assunto => ['linhas' => $linhas]) {
                foreach ($linhas as $_) {
                    $faltam[] = mb_strtolower($assunto);
                    break;
                }
            }
        }

        return "Cópia dos dados pessoais que {$empresa} guarda.\r\nGerada em ".now()->format('d/m/Y H:i').", a pedido da pessoa.\r\n\r\n"
            ."Cada planilha é um assunto. Assunto sem registro não aparece.\r\nAnotações internas da equipe e prontuário de saúde não estão aqui: o prontuário é pedido ao profissional.\r\n"
            .($faltam === [] ? '' : "\r\nA empresa também guarda, e a pessoa pode pedir à parte: ".implode(', ', $faltam).".\r\n");
    }
}
