<?php

declare(strict_types=1);

namespace App\Services\Loja;

use App\Contact;
use App\Contracts\Privacidade\ApagaDadosDaPessoa;
use App\Domain\Devolucao\Models\ConsignacaoRemessa;
use App\DocumentAndNote;
use App\Media;
use App\Services\Acesso\SeloDaAuditoria;
use App\Transaction;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Consentimento do cliente e pedido de apagar os dados (chave `dados_do_cliente`, UC-VLOJ-379 a 382).
 *
 * APAGAR não apaga a venda: o cadastro fica com um nome neutro, sem contato, documento, endereço, tamanhos nem anotação, e as
 * vendas, valores, peças e pagamentos continuam iguais. Nota fiscal já emitida não muda (guarda obrigatória). Com conta em
 * aberto, peça fora, crédito ou mensalidade o pedido espera: sem saber quem é, ninguém cobra nem devolve. NÃO TEM VOLTA.
 *
 * Cada módulo limpa o que é dele por `ApagaDadosDaPessoa`. Tier 0: a empresa é sempre explícita.
 */
final class DadosDoCliente
{
    public const REGRA = 'dados_do_cliente';

    public const PEDIDO_POR = ['loja' => 'Na loja', 'whatsapp' => 'Pelo WhatsApp', 'email' => 'Por e-mail', 'telefone' => 'Por telefone'];

    /** O que identifica a pessoa no cadastro. Fica o que é da loja: grupo, limite, saldo, pontos, código. */
    private const DO_CADASTRO = ['cpf_cnpj', 'ie_rg', 'rg', 'tax_number', 'dob', 'nascimento', 'aniversario_mmdd', 'rua', 'numero', 'bairro', 'cep', 'complemento', 'neighborhood', 'land_mark', 'street_name',
        'building_number', 'additional_number', 'address', 'address_line_1', 'address_line_2', 'zip_code', 'city', 'state', 'city_code', 'shipping_address', 'shipping_custom_field_details',
        'supplier_business_name', 'nome_fantasia', 'fantasia', 'inscricao_estadual', 'inscricao_municipal', 'ie', 'suframa', 'email', 'email_billing', 'email_nfe', 'landline', 'alternate_number', 'tel2', 'contato',
        'cargo', 'position', 'site_url', 'obs_comercial', 'mensagem_venda', 'tags', 'custom_field1', 'custom_field2', 'custom_field3', 'custom_field4', 'custom_field5', 'custom_field6', 'custom_field7',
        'custom_field8', 'custom_field9', 'custom_field10', 'export_custom_field_1', 'export_custom_field_2', 'export_custom_field_3', 'export_custom_field_4', 'export_custom_field_5', 'export_custom_field_6',
        'tamanho_blusa', 'tamanho_calca', 'tamanho_calcado', 'legacy_raw', 'whatsapp_opt_in_at'];

    /** Endereço e nome soltos em outros registros dela. [tabela, colunas que somem] */
    private const SOLTOS = [
        'transactions' => ['shipping_details', 'shipping_address', 'delivered_to', 'order_addresses', 'shipping_custom_field_1', 'shipping_custom_field_2', 'shipping_custom_field_3', 'shipping_custom_field_4', 'shipping_custom_field_5'],
        'loja_separacoes' => ['endereco', 'recebido_por'], 'repair_job_sheets' => ['pick_up_on_site_addr', 'security_pwd', 'security_pattern'], 'service_orders' => ['delivery_address'],
        'bookings' => ['booking_note'], 'vales_presente' => ['para'], 'rb_subscriptions' => ['contact_phone_cached'],
    ];

    /** Texto livre: só somem o nome, o documento, o telefone e o e-mail dela; o resto do recado é da venda. */
    private const TEXTOS = ['transactions' => ['additional_notes', 'staff_note'], 'consignacao_remessas' => ['observacao'], 'repair_job_sheets' => ['defects', 'comment_by_ss'], 'service_orders' => ['notes'],
        'cobrancas' => ['descricao', 'payload_gateway']];

    public function __construct(private readonly DividaDoCliente $divida) {}

    /** @return array<string, mixed> */
    public function situacao(Contact $c): array
    {
        $biz = (int) $c->business_id;
        $ultimo = fn (string $tipo) => $this->registros($biz, (int) $c->id)->where('tipo', $tipo)->orderByDesc('id')->first(['pedido_por', 'resumo', 'created_at']);
        $consentiu = $ultimo('consentimento');
        $apagado = $this->estaApagado($c) ? $ultimo('apagar') : null;

        return [
            'whatsapp' => $c->whatsapp_consent === null ? null : (bool) $c->whatsapp_consent,
            'email' => $c->email_consent === null ? null : (bool) $c->email_consent,
            'respondido_em' => $c->consent_updated_at === null ? null : (string) $c->consent_updated_at,
            'respondido_por' => $consentiu === null ? null : self::PEDIDO_POR[$consentiu->pedido_por] ?? null,
            'apagado_em' => $apagado?->created_at,
            'impedimentos' => $apagado === null ? $this->impedimentos($c) : [],
            'avisos' => array_values(array_filter([
                $apagado === null && ! self::temCpf($c) ? 'Sem CPF no cadastro, as conversas com a Jana não são verificadas. Se souber o CPF, preencha antes de apagar.' : null,
                $apagado !== null && str_contains(implode(' ', array_keys((array) json_decode((string) $apagado->resumo, true))), ApagaDadosDaPessoa::SEM_CPF)
                    ? 'As conversas com a Jana não foram verificadas, porque faltava o CPF.' : null,
            ])),
            'formas' => self::PEDIDO_POR,
        ];
    }

    public function consentir(Contact $c, bool $whatsapp, bool $email, string $pedidoPor, int $userId): void
    {
        DB::transaction(function () use ($c, $whatsapp, $email, $pedidoPor, $userId) {
            $this->travar($c);
            // Quem envia em massa olha `whatsapp_opt_in_at`; as outras saídas olham `whatsapp_consent`. Os dois andam juntos.
            DB::table('contacts')->where('business_id', $c->business_id)->where('id', $c->id)->update(['whatsapp_consent' => $whatsapp, 'email_consent' => $email,
                'whatsapp_opt_in_at' => $whatsapp ? ($c->whatsapp_opt_in_at ?? now()) : null, 'consent_updated_at' => now(), 'updated_at' => now()]);
            $this->registrar($c, 'consentimento', $pedidoPor, $userId, ['whatsapp' => $whatsapp, 'email' => $email]);
        });
    }

    /**
     * Com o contrato da empresa encerrado e o prazo de guarda vencido, conta aberta e peça fora não seguram mais o pedido.
     *
     * @return array<string, int> quantos registros foram limpos, por assunto
     */
    public function apagar(Contact $c, string $pedidoPor, int $userId, bool $contratoEncerrado = false): array
    {
        $biz = (int) $c->business_id;
        $id = (int) $c->id;
        $arquivos = [];
        $resumo = DB::transaction(function () use ($c, $biz, $id, $pedidoPor, $userId, $contratoEncerrado, &$arquivos) {
            $this->travar($c);
            if (! $contratoEncerrado && ($porque = $this->impedimentos($c)) !== []) {
                throw new LojaException('Ainda não dá para apagar: '.implode(' ', $porque));
            }
            $nome = self::nomeApagado($id);
            $documento = self::documento($c) ?: null;
            $pistas = $this->pistas($c);

            $resumo = [];
            foreach (app()->tagged(ApagaDadosDaPessoa::ETIQUETA) as $modulo) {
                $resumo += $modulo->apagar($biz, $id, $documento);
            }
            $resumo['Registros dos módulos'] = app(PessoasNosModulos::class)->daPessoa($biz, $id);
            $this->textos($biz, $id, $pistas, $nome);
            foreach (self::SOLTOS as $tabela => $colunas) {
                $this->limpar($tabela, $colunas, fn ($q) => $q->where('business_id', $biz)->where('contact_id', $id));
            }
            $vendas = DB::table('transactions')->where('business_id', $biz)->where('contact_id', $id)->pluck('id');
            $comNota = Schema::hasTable('nfe_emissoes') ? DB::table('nfe_emissoes')->where('business_id', $biz)->whereIn('transaction_id', $vendas)->pluck('transaction_id') : collect();
            $this->limpar('transactions', ['cpf_nota'], fn ($q) => $q->where('business_id', $biz)->whereIn('id', $vendas->diff($comNota)));
            if (Schema::hasTable('loja_pedidos')) {
                $this->limpar('loja_pedidos', ['endereco'], fn ($q) => $q->where('business_id', $biz)->whereIn('remessa_id', DB::table('consignacao_remessas')->where('business_id', $biz)->where('contact_id', $id)->pluck('id')));
            }
            // A venda apagada guarda nome e endereço de entrega para poder voltar: sai junto.
            DB::table('acesso_apagados')->where('business_id', $biz)->where('contact_id', $id)->delete();
            $resumo['Ligações do CRM'] = $this->ligacoes($c);
            $this->pessoasDela($biz, $id, $vendas->all(), $resumo);
            $arquivos = $this->anexos($biz, $id, $resumo);
            $this->financeiro($biz, $id, $nome);
            $this->pagamentos($biz, fn ($q) => $q->where(fn ($w) => $w->where('payment_for', $id)->orWhereIn('transaction_id', DB::table('transactions')->where('business_id', $biz)->where('contact_id', $id)->select('id'))), $pistas, $nome);
            // O histórico de alterações guarda nome, telefone e e-mail antigos: fica a data e quem mexeu, sai o conteúdo.
            $resumo['Histórico de alterações'] = app(SeloDaAuditoria::class)->apagarConteudo(fn ($q) => $q->where('subject_type', Contact::class)->where('subject_id', $id));
            $resumo['Histórico das vendas'] = $this->historicoDasVendas($vendas->all(), $pistas, $nome);
            DB::table('users')->where('business_id', $biz)->where('crm_contact_id', $id)->get(['id'])->each(fn ($u) => DB::table('users')->where('id', $u->id)->update($this->existentes('users', [
                'allow_login' => 0, 'first_name' => 'Contato', 'last_name' => null, 'username' => "apagado-{$u->id}", 'email' => null, 'contact_no' => null, 'address' => null, 'contact_number' => null, 'alt_number' => null, 'family_number' => null])));

            DB::table('contacts')->where('business_id', $biz)->where('id', $id)->update($this->existentes('contacts', array_fill_keys(self::DO_CADASTRO, null))
                + ['name' => $nome, 'mobile' => '', 'whatsapp_consent' => false, 'email_consent' => false, 'consent_updated_at' => now(), 'contact_status' => 'inactive', 'updated_at' => now()]);
            $resumo['Vendas guardadas'] = $vendas->count();
            $this->registrar($c, 'apagar', $pedidoPor, $userId, ['resumo' => json_encode($resumo, JSON_UNESCAPED_UNICODE)]);

            return $resumo;
        });
        // Só depois de gravado: arquivo apagado não volta com o banco.
        foreach ($arquivos as $arquivo) {
            $caminho = public_path('uploads/media/'.basename($arquivo));
            if (is_file($caminho)) {
                @unlink($caminho);
            }
        }

        return $resumo;
    }

    /**
     * Fim da guarda depois do contrato: endereço, entrega e recado soltos em qualquer registro da empresa, também na venda sem
     * cadastro. O CPF da venda com nota fica com a nota.
     */
    public function soltosDaEmpresa(int $biz): void
    {
        $daEmpresa = fn ($q) => $q->where('business_id', $biz);
        foreach (self::SOLTOS as $tabela => $colunas) {
            $this->limpar($tabela, $colunas, $daEmpresa);
        }
        foreach (array_diff_key(self::TEXTOS, ['cobrancas' => 0]) as $tabela => $colunas) {
            $this->limpar($tabela, $colunas, $daEmpresa);
        }
        $this->limpar('cobrancas', ['payer_name', 'payer_cpf_cnpj', 'payer_email', 'payload_gateway'], $daEmpresa);
        $this->limpar('fin_titulos', ['observacoes'], $daEmpresa);
        $this->limpar('fin_titulo_baixas', ['observacoes'], $daEmpresa);
        $this->limpar('loja_pedidos', ['endereco'], $daEmpresa);
        $this->pagamentos($biz, fn ($q) => $q, null);
        $this->limpar('transactions', ['cpf_nota'], fn ($q) => $q->where('business_id', $biz)->when(Schema::hasTable('nfe_emissoes'),
            fn ($w) => $w->whereNotIn('id', DB::table('nfe_emissoes')->where('business_id', $biz)->whereNotNull('transaction_id')->select('transaction_id'))));
        if (Schema::hasTable('crm_call_logs')) {
            DB::table('crm_call_logs')->where('business_id', $biz)->update(['mobile_number' => '', 'mobile_name' => null]);
        }
    }

    /** No histórico da venda, o que ele diz da venda. Aqui não se procura a pessoa: valor, situação e data ficam sempre. */
    private const DA_VENDA = '/(^|_)(status|type|total|amount|tax|id|date|agent|split|automatic|motivo)$|^(total|final|rp)_|^(invoice|ref)_no$|^paid_on$/';

    /**
     * O histórico da venda repete o nome, o telefone, o e-mail ou o documento em alguns valores (o e-mail do lembrete, o recado da
     * entrega): sai só isso, e o que mudou na venda continua lá. Procura nos valores, nunca no nome dos campos.
     *
     * @param  array<int|string, mixed>  $vendas
     * @param  list<string>  $pistas
     */
    private function historicoDasVendas(array $vendas, array $pistas, string $nome): int
    {
        $novos = [];
        foreach ($pistas === [] ? [] : array_chunk($vendas, 500) as $lote) {
            foreach (DB::table('activity_log')->where('subject_type', Transaction::class)->whereIn('subject_id', $lote)->whereNotNull('properties')->select(['id', 'properties'])->lazyById(1000) as $l) {
                $antes = json_decode((string) $l->properties, true);
                if (! is_array($antes)) {
                    continue;
                }
                $depois = $antes;
                array_walk_recursive($depois, function (mixed &$valor, int|string $campo) use ($pistas, $nome): void {
                    if ((is_string($valor) || is_int($valor)) && ! preg_match(self::DA_VENDA, (string) $campo)) {
                        $limpo = preg_replace($pistas, $nome, (string) $valor);
                        $valor = $limpo === null || $limpo === (string) $valor ? $valor : $limpo;
                    }
                });
                if ($depois !== $antes) {
                    $novos[(int) $l->id] = (string) json_encode($depois, JSON_UNESCAPED_UNICODE);
                }
            }
        }

        return $novos === [] ? 0 : app(SeloDaAuditoria::class)->apagarConteudo(fn ($q) => $q->whereIn('id', array_keys($novos)), $novos);
    }

    /** @return list<string> */
    private function impedimentos(Contact $c): array
    {
        $biz = (int) $c->business_id;
        $id = (int) $c->id;
        $tem = fn (string $tabela, callable $q) => Schema::hasTable($tabela) && $q(DB::table($tabela)->where('business_id', $biz)->where('contact_id', $id))->exists();
        $deve = $this->divida->vendasEmAberto($biz, $id) !== [] || $this->divida->total($biz, $id) > 0
            || DB::table('fin_titulos')->where('business_id', $biz)->where('cliente_id', $id)->whereIn('status', ['aberto', 'parcial'])->whereNull('deleted_at')->exists();

        return array_values(array_filter([
            $c->is_default ? 'É o cliente padrão das vendas sem cadastro.' : null,
            $c->is_supplier || $c->is_employee || $c->is_representative || $tem('loja_funcionarias', fn ($q) => $q) ? 'Também é fornecedor, funcionário ou representante.' : null,
            $c->tipo === 'PJ' ? 'É empresa, e não pessoa.' : null,
            $deve ? 'Tem conta em aberto.' : null,
            $tem('cobrancas', fn ($q) => $q->whereIn('status', ['pending', 'emitida', 'vencida'])) ? 'Tem cobrança esperando pagamento.' : null,
            round((float) $c->balance, 2) > 0 || $tem('vestuario_creditos_cliente', fn ($q) => $q->whereNull('deleted_at')->where('saldo_credito', '>', 0)) ? 'Tem crédito a favor: use ou devolva antes.' : null,
            $tem('consignacao_remessas', fn ($q) => $q->where('estado', ConsignacaoRemessa::ESTADO_ABERTA)) ? 'Tem peça reservada, em condicional ou consignada.' : null,
            $tem('repair_job_sheets', fn ($q) => $q->whereNotNull('loja_linha_id')->whereNull('loja_entregue_em')) ? 'Tem peça no ajuste.' : null,
            // UC-VLOJ-530: sem nome e telefone ninguém entrega, avisa nem devolve o que ainda está em andamento.
            $tem('loja_separacoes', fn ($q) => $q->whereIn('situacao', ['separar', 'pronta'])) ? 'Tem peça separada para retirar ou entregar.' : null,
            Schema::hasTable('loja_pedidos') && DB::table('loja_pedidos as p')->join('consignacao_remessas as r', 'r.id', '=', 'p.remessa_id')->where('p.business_id', $biz)->where('r.business_id', $biz)
                ->where('r.contact_id', $id)->where('p.etapa', 'saiu')->exists() ? 'Tem pedido que saiu para entrega.' : null,
            $tem('repair_job_sheets', fn ($q) => $q->whereNull('loja_linha_id')->whereNotIn('status_id', DB::table('repair_statuses')->where('business_id', $biz)->where('is_completed_status', 1)->select('id')))
                || $tem('service_orders', fn ($q) => $this->osAberta($q)) ? 'Tem ordem de serviço aberta.' : null,
            Schema::hasTable('loja_devolucoes_correio') && DB::table('loja_devolucoes_correio as d')->join('transactions as t', 't.id', '=', 'd.transaction_id')->where('d.business_id', $biz)->where('t.business_id', $biz)
                ->where('t.contact_id', $id)->where(fn ($q) => $q->whereIn('d.situacao', ['autorizada', 'postada'])->orWhere('d.reembolso_pendente', 1))->exists() ? 'Tem devolução pelo correio em aberto.' : null,
            $tem('rb_subscriptions', fn ($q) => $q->whereIn('status', ['trialing', 'active', 'paused', 'past_due'])) ? 'Tem mensalidade ativa.' : null,
        ]));
    }

    /** A mesma regra da lista da oficina: quem manda é a etapa; fora do fluxo, o status. */
    private function osAberta(\Illuminate\Database\Query\Builder $q): \Illuminate\Database\Query\Builder
    {
        return $q->whereNull('deleted_at')->where(fn ($w) => $w->whereIn('current_stage_id', DB::table('sale_process_stages')->where('is_terminal', false)->select('id'))
            ->orWhere(fn ($s) => $s->whereNull('current_stage_id')->whereNotIn('status', ['concluida', 'cancelada', 'entregue'])));
    }

    private static function documento(Contact $c): string
    {
        return (string) preg_replace('/\D+/', '', (string) ($c->cpf_cnpj ?: $c->tax_number));
    }

    private static function temCpf(Contact $c): bool
    {
        return in_array(strlen(self::documento($c)), [11, 14], true);
    }

    /** Registro de ligação do CRM ligado à ficha, ou solto com um telefone dela (`mobile_number` não aceita nulo). */
    private function ligacoes(Contact $c): int
    {
        if (! Schema::hasTable('crm_call_logs')) {
            return 0;
        }
        $fones = array_values(array_filter(array_map(fn ($n) => substr((string) preg_replace('/\D+/', '', (string) $n), -10), [$c->mobile, $c->landline, $c->alternate_number, $c->tel2]), fn (string $n) => strlen($n) === 10));

        return DB::table('crm_call_logs')->where('business_id', $c->business_id)->where(fn ($q) => $q->where('contact_id', $c->id)
            ->when($fones !== [], fn ($w) => $w->orWhere(fn ($s) => $s->whereNull('contact_id')->whereIn(DB::raw("RIGHT(REGEXP_REPLACE(mobile_number, '[^0-9]', ''), 10)"), $fones))))
            ->update(['mobile_number' => '', 'mobile_name' => null, 'updated_at' => now()]);
    }

    /** Autorizados na ficha e quem retirou peça são outras pessoas, cadastradas por causa dela. @param array<string, int> $resumo */
    private function pessoasDela(int $biz, int $id, array $vendas, array &$resumo): void
    {
        if (Schema::hasTable('contact_autorizados')) {
            $resumo['Pessoas autorizadas'] = DB::table('contact_autorizados')->where('business_id', $biz)->where('contact_id', $id)
                ->update(['nome' => 'Pessoa autorizada', 'parentesco' => null, 'doc_final' => null, 'deleted_at' => now(), 'updated_at' => now()]);
            DB::table('venda_retiradas')->where('business_id', $biz)->whereIn('transaction_id', $vendas)->update(['nome' => 'Pessoa autorizada', 'parentesco' => null, 'doc_final' => null, 'updated_at' => now()]);
        }
        if (Schema::hasTable('contact_addresses')) {
            $resumo['Endereços'] = DB::table('contact_addresses')->where('business_id', $biz)->where('contact_id', $id)->update($this->existentes('contact_addresses', array_fill_keys(
                ['label', 'zip_code', 'address_line_1', 'numero', 'address_line_2', 'neighborhood', 'city', 'state', 'city_code'], null)) + ['deleted_at' => now(), 'updated_at' => now()]);
        }
    }

    /** @param array<string, int> $resumo @return list<string> arquivos do disco para apagar depois de gravar */
    private function anexos(int $biz, int $id, array &$resumo): array
    {
        $notas = DB::table('document_and_notes')->where('business_id', $biz)->where('notable_type', Contact::class)->where('notable_id', $id)->pluck('id');
        $midia = Media::where('business_id', $biz)->where(fn ($q) => $q->where(fn ($w) => $w->where('model_type', Contact::class)->where('model_id', $id))
            ->orWhere(fn ($w) => $w->where('model_type', DocumentAndNote::class)->whereIn('model_id', $notas)));
        $nomes = $midia->pluck('file_name')->filter()->values()->all();
        $midia->delete();
        app(SeloDaAuditoria::class)->apagarConteudo(fn ($q) => $q->where('subject_type', DocumentAndNote::class)->whereIn('subject_id', $notas));
        $resumo['Anotações e documentos'] = DB::table('document_and_notes')->whereIn('id', $notas)->delete();

        return array_map('strval', $nomes);
    }

    private function financeiro(int $biz, int $id, string $nome): void
    {
        DB::table('fin_titulos')->where('business_id', $biz)->where('cliente_id', $id)->whereNotNull('cliente_descricao')->update(['cliente_descricao' => $nome]);
        if (Schema::hasTable('cobrancas')) {
            DB::table('cobrancas')->where('business_id', $biz)->where('contact_id', $id)->update(['payer_name' => $nome, 'payer_cpf_cnpj' => null, 'payer_email' => null]);
        }
        if (Schema::hasTable('rb_cartoes_salvos')) {
            DB::table('rb_cartoes_salvos')->where('business_id', $biz)->where('contact_id', $id)->delete();
        }
    }

    /**
     * O titular, o número e a validade do cartão, o cheque e a conta saem do pagamento; valor, forma, data e autorização ficam. Na
     * observação só some o que é dela; no fim do contrato, a observação inteira.
     *
     * @param  list<string>|null  $pistas
     */
    private function pagamentos(int $biz, callable $onde, ?array $pistas, string $nome = ''): void
    {
        $da = function () use ($biz, $onde) {
            $q = DB::table('transaction_payments')->where(fn ($w) => $w->where('business_id', $biz)->orWhere(fn ($s) => $s->whereNull('business_id')->whereIn('transaction_id', DB::table('transactions')->where('business_id', $biz)->select('id'))));
            $onde($q);

            return $q;
        };
        foreach ($pistas === null || $pistas === [] ? [] : $da()->whereNotNull('note')->select(['id', 'note'])->lazyById(500) as $p) {
            $novo = preg_replace($pistas, $nome, (string) $p->note);
            if ($novo !== null && $novo !== (string) $p->note) {
                DB::table('transaction_payments')->where('id', $p->id)->update(['note' => $novo]);
            }
        }
        $da()->update($this->existentes('transaction_payments', array_fill_keys(['card_holder_name', 'card_number', 'card_month', 'card_year', 'card_security', 'cheque_number', 'bank_account_number',
            ...($pistas === null ? ['note'] : [])], null)));
    }

    /** @param list<string> $pistas */
    private function textos(int $biz, int $id, array $pistas, string $nome): void
    {
        if ($pistas === []) {
            return;
        }
        foreach (self::TEXTOS as $tabela => $colunas) {
            foreach (Schema::hasTable($tabela) ? $colunas : [] as $coluna) {
                if (! Schema::hasColumn($tabela, $coluna)) {
                    continue;
                }
                $this->trocar($tabela, $coluna, fn ($q) => $q->where('business_id', $biz)->where('contact_id', $id), $pistas, $nome);
            }
        }
        // No financeiro a conta é dela, e o recado também fica na baixa e no caixa.
        $contas = fn () => DB::table('fin_titulos')->where('business_id', $biz)->where('cliente_id', $id)->select('id');
        $baixas = fn () => DB::table('fin_titulo_baixas')->where('business_id', $biz)->whereIn('titulo_id', $contas())->select('id');
        foreach (['observacoes', 'metadata'] as $coluna) {
            $this->trocar('fin_titulos', $coluna, fn ($q) => $q->where('business_id', $biz)->where('cliente_id', $id), $pistas, $nome);
        }
        $this->trocar('fin_titulo_baixas', 'observacoes', fn ($q) => $q->where('business_id', $biz)->whereIn('titulo_id', $contas()), $pistas, $nome);
        foreach (['descricao', 'metadata'] as $coluna) {
            $this->trocar('fin_caixa_movimentos', $coluna, fn ($q) => $q->where('business_id', $biz)->where('origem_tipo', 'titulo_baixa')->whereIn('origem_id', $baixas()), $pistas, $nome, $coluna === 'descricao' ? 255 : null);
        }
    }

    /**
     * @param  list<string>  $pistas
     * @param  int|null  $cabe  o tamanho da coluna, quando o texto sem os dados dela pode ficar maior que ela
     */
    private function trocar(string $tabela, string $coluna, callable $onde, array $pistas, string $nome, ?int $cabe = null): void
    {
        $q = DB::table($tabela)->whereNotNull($coluna);
        $onde($q);
        foreach ($q->select(['id', $coluna])->lazyById(200) as $l) {
            $novo = $this->semOsDados((string) $l->{$coluna}, $pistas, $nome);
            if ($novo !== null && $novo !== (string) $l->{$coluna}) {
                DB::table($tabela)->where('id', $l->id)->update([$coluna => $cabe === null ? $novo : mb_substr($novo, 0, $cabe)]);
            }
        }
    }

    /**
     * Texto solto troca direto. JSON troca só nos valores: mexer no texto dele quebraria um número ou trocaria o nome de um campo.
     *
     * @param  list<string>  $pistas
     */
    private function semOsDados(string $texto, array $pistas, string $nome): ?string
    {
        $dados = json_decode($texto, true);
        if (! is_array($dados)) {
            return preg_replace($pistas, $nome, $texto);
        }
        $depois = $dados;
        array_walk_recursive($depois, function (mixed &$valor) use ($pistas, $nome): void {
            if (is_string($valor) || is_int($valor) || is_float($valor)) {
                $novo = (string) preg_replace($pistas, $nome, (string) $valor);
                $valor = $novo === (string) $valor ? $valor : $novo;
            }
        });

        return $depois === $dados ? $texto : (string) json_encode($depois, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }

    /** O nome inteiro, o documento, os telefones e os e-mails dela, como aparecem escritos (inclusive dentro de JSON). @return list<string> */
    private function pistas(Contact $c): array
    {
        $achar = [];
        foreach (array_filter([$c->name, $c->supplier_business_name, $c->email, $c->email_billing, $c->email_nfe]) as $texto) {
            $texto = trim((string) $texto);
            if (mb_strlen($texto) >= 5) {
                foreach (array_unique([$texto, trim((string) json_encode($texto), '"')]) as $forma) {
                    $achar[] = '/(?<![\p{L}\d])'.preg_quote($forma, '/').'(?![\p{L}\d])/iu';
                }
            }
        }
        foreach (array_filter([$c->cpf_cnpj, $c->tax_number, $c->mobile, $c->landline, $c->alternate_number, $c->tel2]) as $numero) {
            $digitos = (string) preg_replace('/\D+/', '', (string) $numero);
            if (strlen($digitos) >= 8) {
                $achar[] = '/(?<!\d)'.implode('[\s.\-()\/]*', str_split($digitos)).'(?!\d)/u';
            }
        }

        return $achar;
    }

    /** @param list<string> $colunas */
    private function limpar(string $tabela, array $colunas, callable $onde): void
    {
        if (! Schema::hasTable($tabela)) {
            return;
        }
        $novo = $this->existentes($tabela, array_fill_keys($colunas, null));
        if ($novo !== []) {
            $q = DB::table($tabela);
            $onde($q);
            $q->update($novo);
        }
    }

    /** @param array<string, mixed> $valores @return array<string, mixed> só as colunas que esta base tem */
    private function existentes(string $tabela, array $valores): array
    {
        return array_intersect_key($valores, array_flip(Schema::getColumnListing($tabela)));
    }

    private function travar(Contact $c): void
    {
        DB::table('contacts')->where('business_id', $c->business_id)->where('id', $c->id)->lockForUpdate()->first(['id']);
        $c->refresh();
        if ($this->estaApagado($c)) {
            throw new LojaException('Os dados deste cliente já foram apagados.');
        }
    }

    /** Pediu para apagar e a ficha segue vazia. Quem voltou e se cadastrou de novo na mesma ficha pode pedir outra vez. */
    private function estaApagado(Contact $c): bool
    {
        return (string) $c->name === self::nomeApagado((int) $c->id) && ! filled($c->mobile) && ! filled($c->email) && self::documento($c) === ''
            && $this->registros((int) $c->business_id, (int) $c->id)->where('tipo', 'apagar')->exists();
    }

    public static function nomeApagado(int $id): string
    {
        return "Cliente {$id} (dados apagados)";
    }

    /** @param array<string, mixed> $mais */
    private function registrar(Contact $c, string $tipo, string $pedidoPor, int $userId, array $mais): void
    {
        DB::table('loja_pedidos_de_dados')->insert(['business_id' => $c->business_id, 'contact_id' => $c->id, 'tipo' => $tipo, 'pedido_por' => $pedidoPor, 'user_id' => $userId, 'created_at' => now()] + $mais);
        activity('crm.contact')->performedOn($c)->withProperties($tipo === 'apagar' ? ['dados_apagados' => true] : ['whatsapp' => $mais['whatsapp'], 'email' => $mais['email']])
            ->log($tipo === 'apagar' ? 'Dados pessoais apagados a pedido' : 'Consentimento registrado');
    }

    private function registros(int $biz, int $id): \Illuminate\Database\Query\Builder
    {
        return DB::table('loja_pedidos_de_dados')->where('business_id', $biz)->where('contact_id', $id);
    }
}
