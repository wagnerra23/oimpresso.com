<?php

declare(strict_types=1);

namespace App\Services\Sells;

use App\Contracts\Fiscal\NaturezaDoProduto;
use App\Contracts\Fiscal\RecusasDoEmitir;
use App\Contracts\Producao\ProducaoDaVenda;
use App\Support\BR\Cnpj;
use App\Support\BR\EnderecoDoContato;
use App\Support\BR\Uf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * O que falta para faturar ESTA venda (US-SELL-084 · UC-SH-10..14) — o bloco "Pronto para faturar"
 * da gaveta da venda.
 *
 * Porte do `ProntidaoDoFaturamento` da Comunicação Visual (que olhava a OS) para a venda: na V3 a venda
 * já existe, então saem o interruptor por empresa e a criação da venda a partir da OS. Uma linha em
 * português por requisito, dizendo onde se arruma. A linha `emissao_manual` é só aviso (`informativo`):
 * a nota continua emitida à mão e nada aqui liga emissão.
 *
 * Só "falta" o que o Emitir da mesma aba recusaria (UC-SH-35): quem responde é o módulo fiscal, com o código do botão
 * (`RecusasDoEmitir`). O resto que não está em ordem (entrega, produção, série, natureza não dita) é aviso e não conta.
 *
 * Só LÊ (venda, cliente, local, OS do PCP, natureza fiscal, certificado). Produção e NfeBrasil são
 * consultados pelos contratos do núcleo (`ProducaoDaVenda`, `NaturezaDoProduto`), que os módulos
 * implementam: o núcleo não importa de módulo (DependencyDirectionTest). Sem o módulo, a linha diz isso.
 * Tier 0: toda leitura pelo `$businessId` recebido; venda de outra empresa devolve null.
 */
final class ProntidaoDaVendaParaFaturar
{
    /** A mesma chave de etapa que o `OsDaVenda` (Produção) usa para "Entregue". */
    private const ETAPA_ENTREGUE = 'entregue';

    /** O nome da nota de cada botão da gaveta. */
    private const NOTA = ['55' => 'NF-e', '65' => 'NFC-e', 'nfse' => 'NFS-e'];

    /** Recusa do Emitir → a linha da lista que já fala daquilo. A que não está aqui entra como linha própria. */
    private const LINHA = [
        'venda_nao_fechada' => 'venda_final',
        'cliente_sem_documento' => 'cliente_fiscal', 'cliente_incompleto' => 'cliente_fiscal', 'venda_sem_cliente' => 'cliente_fiscal', 'cidade_do_cliente' => 'cliente_fiscal',
        'natureza_pendente' => 'natureza',
        'certificado_indisponivel' => 'certificado', 'loja_sem_certificado' => 'certificado',
    ];

    /** Recusas que mandam usar outro botão: nada falta à venda. */
    private const OUTRO_BOTAO = ['tem_servico', 'venda_bonificacao', 'sem_mercadoria'];

    public function __construct(private readonly ProducaoDaVenda $producao, private readonly ServicoNaVenda $servico) {}

    /**
     * @return array{pronto: bool, faltam: int, resumo: string, itens: list<array{chave: string, ok: bool, informativo: bool, texto: string, onde: string|null, link: string|null, acao?: array<string, mixed>|null}>}|null
     */
    public function daVenda(int $businessId, int $transactionId): ?array
    {
        $venda = DB::table('transactions')->where('business_id', $businessId)->where('id', $transactionId)
            ->where('type', 'sell')->first(['id', 'status', 'is_quotation', 'contact_id', 'location_id', 'shipping_status', 'current_stage_id']);
        if ($venda === null) {
            return null;
        }

        // O store grava o orçamento como `draft` com `is_quotation = 1` (o status `quotation` só existe no payload).
        $orcamento = $venda->status === 'quotation' || (int) ($venda->is_quotation ?? 0) === 1;
        $itens = [];
        $itens[] = $venda->status === 'final'
            ? $this->item('venda_final', true, 'Venda finalizada.')
            : $this->item('venda_final', false, 'Isto ainda é '.($orcamento ? 'um orçamento' : 'um rascunho').': só venda finalizada vai para a nota.',
                'Finalize a venda (converter o orçamento em venda) antes de faturar.');

        $os = $this->osDaProducao($businessId, $transactionId);
        if ($os !== null) {
            $itens[] = $os;
        }
        $itens[] = $this->entregue($businessId, $venda);
        $itens[] = $this->cliente($businessId, $venda->contact_id !== null ? (int) $venda->contact_id : null);
        $itens[] = $this->natureza($businessId, $transactionId);
        $itens[] = $this->localComSerie($businessId, $venda->location_id !== null ? (int) $venda->location_id : null);
        $itens[] = $this->certificado($businessId);
        $itens[] = $this->emissaoManual($businessId);

        $recusas = $this->recusas($businessId, $transactionId);
        $itens = $this->comAsRecusas($itens, $recusas);
        $faltam = count(array_filter($itens, fn (array $i) => ! $i['ok'] && ! $i['informativo']));

        return ['pronto' => $faltam === 0, 'faltam' => $faltam, 'resumo' => $this->resumo($itens, $recusas, $faltam), 'itens' => $itens];
    }

    /**
     * O que cada botão de emitir desta venda recusaria agora. Venda só de serviço tem o Emitir NFS-e; as outras, NF-e e NFC-e.
     *
     * @return array<int|string, list<array{error: string, message: string, acao?: array<string, mixed>|null}>> vazio = sem módulo fiscal
     */
    private function recusas(int $businessId, int $transactionId): array
    {
        $botoes = $this->servico->soServico($businessId, $transactionId) ? ['nfse'] : ['55', '65'];
        $recusas = [];
        foreach (app()->tagged(RecusasDoEmitir::TAG) as $fonte) {
            if ($fonte instanceof RecusasDoEmitir) {
                $recusas += $fonte->daVenda($businessId, $transactionId, $botoes);
            }
        }

        return $recusas;
    }

    /**
     * Acerta cada linha pela resposta dos botões: a recusa vira falta, e o que não impede vira aviso.
     *
     * @param  list<array<string, mixed>>  $itens
     * @param  array<int|string, list<array{error: string, message: string, acao?: array<string, mixed>|null}>>  $recusas
     * @return list<array<string, mixed>>
     */
    private function comAsRecusas(array $itens, array $recusas): array
    {
        $porLinha = [];
        foreach ($recusas as $doBotao) {
            foreach ($doBotao as $r) {
                $porLinha[self::LINHA[$r['error']] ?? 'nota_'.$r['error']][$r['error']] ??= $r;
            }
        }
        // O Emitir NFS-e não pergunta pelo cliente. A NF-e pergunta: se ela só para no certificado, o cliente passou.
        $daNfe = $recusas['55'] ?? null;
        $clientePassou = isset($recusas['nfse']) || ($daNfe !== null && array_filter($daNfe, fn (array $r) => (self::LINHA[$r['error']] ?? '') !== 'certificado') === []);

        $certas = [];
        foreach ($itens as $i) {
            $aviso = $i['aviso'];
            unset($i['aviso']);
            $recusa = array_values($porLinha[$i['chave']] ?? [])[0] ?? null;
            unset($porLinha[$i['chave']]);
            if ($recusa !== null) {
                // A linha que já dizia o que falta diz mais que a recusa, que só conta a primeira falta.
                $i = $i['ok'] ? ['ok' => false, 'informativo' => false, 'texto' => $recusa['message']] + $this->saida($recusa) + $i : ['informativo' => false] + $i;
            } elseif (! $i['ok'] && $recusas !== [] && $i['chave'] === 'certificado') {
                $i = ['ok' => true, 'texto' => 'Certificado A1 da loja emissora no prazo.', 'onde' => null, 'link' => null] + $i;
            } elseif (! $i['ok'] && $aviso !== null && ($i['chave'] !== 'cliente_fiscal' || $clientePassou)) {
                $i = ['informativo' => true, 'texto' => $aviso] + $i;
            }
            $certas[] = $i;
        }
        foreach ($porLinha as $chave => $doErro) {
            foreach ($doErro as $erro => $r) {
                $certas[] = ['chave' => $chave, 'ok' => false, 'informativo' => in_array($erro, self::OUTRO_BOTAO, true), 'texto' => $r['message']] + $this->saida($r);
            }
        }

        return $certas;
    }

    /**
     * Onde se resolve: o botão da própria recusa.
     *
     * @param  array{error: string, message: string, acao?: array<string, mixed>|null}  $recusa
     * @return array{onde: string|null, link: string|null, acao: array<string, mixed>|null}
     */
    private function saida(array $recusa): array
    {
        $acao = $recusa['acao'] ?? null;

        return ['onde' => isset($acao['label']) ? (string) $acao['label'] : null, 'link' => isset($acao['url']) ? (string) $acao['url'] : null, 'acao' => $acao];
    }

    /**
     * @param  list<array<string, mixed>>  $itens
     * @param  array<int|string, list<array{error: string, message: string, acao?: array<string, mixed>|null}>>  $recusas
     */
    private function resumo(array $itens, array $recusas, int $faltam): string
    {
        $falta = $faltam === 1 ? 'falta 1 item' : "faltam {$faltam} itens";
        $nomes = fn (array $botoes): string => implode(' e a ', array_map(fn ($b) => self::NOTA[$b], $botoes));
        $saem = array_keys(array_filter($recusas, fn (array $r) => $r === []));
        $param = array_values(array_diff(array_keys($recusas), $saem));
        $texto = match (true) {
            $faltam > 0 && $saem !== [] => 'Tudo certo para a '.$nomes($saem).'. Para a '.$nomes($param).", {$falta}.",
            $faltam > 0 => ucfirst($falta).' para emitir a nota.',
            in_array('tem_servico', array_column($recusas['55'] ?? [], 'error'), true) => 'Esta venda sai em duas notas: use Emitir NF-e + NFS-e.',
            $param !== [] && $saem !== [] => 'Tudo certo para a '.$nomes($saem).'.',
            default => 'Tudo certo para emitir a nota.',
        };

        return array_filter($itens, fn (array $i) => ! $i['ok'] && $i['informativo']) === [] ? $texto : $texto.' O que está como aviso não impede a nota.';
    }

    /**
     * Só aparece quando a venda tem OS do PCP; a regra de "pronta" é a do `OsDaVenda` (cancelada não conta),
     * pelo contrato `ProducaoDaVenda`. Sem a Produção vale o contrato nulo, que não tem OS.
     */
    private function osDaProducao(int $businessId, int $transactionId): ?array
    {
        if (! Schema::hasTable('pcp_ordens')) {
            return null;
        }
        ['total' => $total, 'prontas' => $prontas] = $this->producao->placar($businessId, $transactionId);
        if ($total === 0) {
            return null;
        }

        return $prontas === $total
            ? $this->item('os_producao', true, $total === 1 ? 'OS de produção pronta.' : "OS de produção prontas ({$prontas} de {$total}).")
            : $this->item('os_producao', false, "Produção por terminar: {$prontas} de {$total} OS prontas.",
                'Acompanhe no painel da produção; a linha fica pronta quando todas as OS da venda forem concluídas.', '/producao/painel', true);
    }

    /** Entregue = entrega marcada como "Entregue" ou a venda na etapa `entregue` do processo. */
    private function entregue(int $businessId, object $venda): array
    {
        $etapa = $venda->current_stage_id === null ? null : DB::table('sale_process_stages as s')
            ->join('sale_processes as p', 'p.id', '=', 's.process_id')
            ->where('p.business_id', $businessId)->where('s.id', $venda->current_stage_id)->value('s.key');
        if ($venda->shipping_status === 'delivered' || $etapa === self::ETAPA_ENTREGUE) {
            return $this->item('entregue', true, 'Venda entregue.');
        }

        return $this->item('entregue', false, 'A venda ainda não foi entregue ao cliente.',
            'Marque a entrega como Entregue (Vendas › Remessas) ou avance o processo da venda até Entregue, aqui na gaveta.',
            '/shipments', true);
    }

    /** Os dados que a NF-e lê do cadastro do cliente (`NfeService::destinatarioDoContato`). */
    private function cliente(int $businessId, ?int $contatoId): array
    {
        $c = $contatoId === null ? null : DB::table('contacts')->where('business_id', $businessId)->where('id', $contatoId)->first();
        if ($c === null) {
            return $this->item('cliente_fiscal', false, 'A venda não tem cliente desta empresa.',
                'Escolha o cliente da venda antes de faturar.', aviso: 'A venda está sem cliente: a nota sai sem CPF/CNPJ.');
        }
        $nome = (string) (($c->supplier_business_name ?? '') ?: ($c->name ?? ''));
        $onde = "Em Contatos › Clientes, edite o cadastro de {$nome}.";
        $link = "/contacts/{$c->id}/edit";
        if ((int) $c->is_default === 1) {
            return $this->item('cliente_fiscal', false, 'A venda está no consumidor final, sem CPF/CNPJ e endereço para a nota.',
                'Troque o cliente da venda por um cliente cadastrado.', aviso: 'A venda está no consumidor final: a nota sai sem CPF/CNPJ.');
        }

        $doc = Cnpj::documentoFiscal((string) (($c->tax_number ?? '') ?: ($c->cpf_cnpj ?? '')));
        $ie = preg_replace('/\D/', '', (string) (($c->inscricao_estadual ?? '') ?: ($c->ie ?? '')));
        $contribuinte = (string) ($c->ind_ie_dest ?? $c->indicador_ie ?? '') === '1';
        $faltam = array_keys(array_filter([
            'CPF/CNPJ' => ! in_array(strlen($doc), [11, 14], true),
            'rua' => EnderecoDoContato::rua($c) === '',
            'número' => EnderecoDoContato::numeroDeOutraRua($c),
            'bairro' => EnderecoDoContato::bairro($c) === '',
            'cidade' => trim((string) ($c->city ?? '')) === '',
            'UF' => Uf::sigla((string) ($c->state ?? '')) === null && strtoupper(trim((string) ($c->state ?? ''))) !== 'EX',
            'CEP' => strlen(EnderecoDoContato::cep($c)) !== 8,
            'inscrição estadual (cliente contribuinte)' => $contribuinte && $ie === '',
        ]));

        return $faltam === []
            ? $this->item('cliente_fiscal', true, "Dados fiscais do cliente completos ({$nome}).")
            : $this->item('cliente_fiscal', false, 'Faltam dados fiscais do cliente: '.implode(', ', $faltam).'.', $onde, $link,
                aviso: 'O cadastro do cliente está sem '.implode(', ', $faltam).'. A nota sai assim mesmo.');
    }

    /** Natureza fiscal (mercadoria × serviço) de cada produto da venda. Quem decide é a empresa (UC-NFTR-32). */
    private function natureza(int $businessId, int $transactionId): array
    {
        $onde = 'Quem decide é a empresa: diga no cadastro do produto, em Natureza fiscal.';
        // O contrato só está ligado com o NfeBrasil carregado; a tabela é a mesma que ele lê.
        if (! app()->bound(NaturezaDoProduto::class) || ! Schema::hasTable('nfe_naturezas_produto')) {
            return $this->item('natureza', false, 'O módulo fiscal não está instalado: a natureza fiscal dos produtos não tem onde ser registrada.', $onde, null, true);
        }
        // A linha da venda é filha da venda, que já foi achada nesta empresa; o produto confere de novo.
        $produtos = DB::table('transaction_sell_lines as l')->join('products as p', 'p.id', '=', 'l.product_id')
            ->where('l.transaction_id', $transactionId)->where('p.business_id', $businessId)
            ->distinct()->orderBy('p.id')->get(['p.id', 'p.name']);
        if ($produtos->isEmpty()) {
            return $this->item('natureza', false, 'A venda não tem produto: não há natureza fiscal a conferir.', 'Inclua os itens da venda.', null, true);
        }

        // Sem linha registrada ninguém disse ainda o que o produto é: a nota o trata como mercadoria, e a lista avisa.
        $naturezas = app(NaturezaDoProduto::class)->dosProdutos($businessId, $produtos->pluck('id')->map(fn ($v) => (int) $v)->values()->all());
        $pendentes = $produtos->filter(fn (object $p) => ! in_array($naturezas[(int) $p->id]['natureza'] ?? null, ['mercadoria', 'servico'], true));
        if ($pendentes->isEmpty()) {
            return $this->item('natureza', true, 'A empresa já disse o que é mercadoria e o que é serviço.');
        }
        $primeiro = $pendentes->first();

        $quais = $pendentes->pluck('name')->take(3)->implode(', ').($pendentes->count() > 3 ? ' e mais '.($pendentes->count() - 3) : '');

        return $this->item('natureza', false, "Falta dizer se é mercadoria ou serviço: {$quais}.", $onde, '/products/'.(int) $primeiro->id.'/edit',
            aviso: "Ninguém disse ainda se é mercadoria ou serviço: {$quais}. Na nota, vai como mercadoria.");
    }

    /** O local da venda, ativo e com série (a própria ou a série padrão da empresa) — mesma regra do `OsViraVenda`. */
    private function localComSerie(int $businessId, ?int $locationId): array
    {
        $onde = 'Em Configurações › Lojas, escolha a série da loja; ou marque uma série padrão em Configurações › Séries de numeração.';
        $local = $locationId === null ? null : DB::table('business_locations')->where('business_id', $businessId)
            ->where('id', $locationId)->first(['name', 'is_active', 'invoice_scheme_id']);
        if ($local === null) {
            return $this->item('local_serie', false, 'A venda não tem loja desta empresa.', $onde, '/business-location', true);
        }
        if ((int) $local->is_active !== 1) {
            return $this->item('local_serie', false, "A loja da venda ({$local->name}) está desativada.", 'Em Configurações › Lojas, reative a loja.', '/business-location', true);
        }
        $serieDoLocal = (int) $local->invoice_scheme_id > 0
            && DB::table('invoice_schemes')->where('business_id', $businessId)->where('id', $local->invoice_scheme_id)->exists();
        $temPadrao = DB::table('invoice_schemes')->where('business_id', $businessId)->where('is_default', 1)->exists();

        return ($serieDoLocal || $temPadrao)
            ? $this->item('local_serie', true, "Loja da venda ({$local->name}) com série de numeração.")
            : $this->item('local_serie', false, "A loja da venda ({$local->name}) não tem série de numeração.", $onde, '/invoice-schemes', true);
    }

    private function certificado(int $businessId): array
    {
        $onde = 'Em Fiscal › Configuração, envie o certificado A1 (.pfx) da empresa.';
        if (! Schema::hasTable('nfe_certificados')) {
            return $this->item('certificado', false, 'O módulo fiscal não está instalado: não há onde guardar o certificado A1.', $onde);
        }
        $validoAte = DB::table('nfe_certificados')->where('business_id', $businessId)->where('ativo', 1)
            ->whereNull('deleted_at')->max('valido_ate');
        if ($validoAte === null) {
            return $this->item('certificado', false, 'A empresa não tem certificado A1 ativo.', $onde, '/fiscal/config');
        }
        $data = Carbon::parse((string) $validoAte);
        if ($data->lt(now()->startOfDay())) {
            return $this->item('certificado', false, 'O certificado A1 venceu em '.$data->format('d/m/Y').'.', $onde, '/fiscal/config');
        }

        return $this->item('certificado', true, 'Certificado A1 válido até '.$data->format('d/m/Y').'.');
    }

    /** Aviso fixo: diz se a nota desta empresa sai sozinha ou é emitida à mão. Nasce desligada. */
    private function emissaoManual(int $businessId): array
    {
        return RecebimentoDaVenda::emissaoLigada($businessId)
            ? $this->item('emissao_manual', true, 'Emissão automática da nota ligada nesta empresa.', null, null, true)
            : $this->item('emissao_manual', true, 'Nota fiscal emitida manualmente: emissão automática desligada.', null, null, true);
    }

    /**
     * `$informativo` nunca conta como falta. `$aviso` é a frase da linha quando o Emitir deixa a nota sair sem aquilo.
     *
     * @return array{chave: string, ok: bool, informativo: bool, texto: string, onde: string|null, link: string|null, aviso: string|null}
     */
    private function item(string $chave, bool $ok, string $texto, ?string $onde = null, ?string $link = null, bool $informativo = false, ?string $aviso = null): array
    {
        return ['chave' => $chave, 'ok' => $ok, 'informativo' => $informativo, 'texto' => $texto,
            'onde' => $ok ? null : $onde, 'link' => $ok ? null : $link, 'aviso' => $aviso];
    }
}
