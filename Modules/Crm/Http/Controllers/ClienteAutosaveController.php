<?php

declare(strict_types=1);

namespace Modules\Crm\Http\Controllers;

use App\Contact;
use App\Http\Controllers\Controller;
use App\Services\Loja\RegrasDaLoja;
use App\Support\BR\EnderecoDoContato;
use App\Support\BR\Uf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * ClienteAutosaveController -- 5 endpoints PATCH cadastrais inline Wave C
 * (ADR 0179 Q2 -- autosave on blur, debounce 800ms client-side).
 *
 * Endpoints:
 *   PATCH /cliente/{id}/identificacao  -> Tab Identificacao
 *   PATCH /cliente/{id}/contato         -> Tab Contato
 *   PATCH /cliente/{id}/endereco        -> Tab Endereco
 *   PATCH /cliente/{id}/comercial       -> Tab Comercial
 *   PATCH /cliente/{id}/classificacao   -> Tab Classificacao
 *
 * Body: JSON parcial -- pode ter 1 ou N campos. Apenas campos no $rules da
 * Tab sao validados/persistidos (whitelisting -- nunca mass assignment).
 *
 * Response shape:
 *   200 {success:true, contact:{id,name,...,tax_number_masked,...}}
 *   422 {errors:{campo:[mensagens PT-BR]}}
 *   403 {message:"Sem permissao"} (sem customer.update/supplier.update)
 *   404 (cross-tenant ou contact inexistente -- nao 403 pra nao vazar existencia)
 *
 * Multi-tenant Tier 0 (ADR 0093 IRREVOGAVEL):
 *   Contact::where('business_id', $bizId)->where('id', $id)->firstOrFail()
 *   (firstOrFail() retorna 404 automatico -- semantica nao vaza existencia).
 *
 * Permission gate:
 *   Cada method checa can('customer.update') OU can('supplier.update') --
 *   matricial baseado em $contact->type (customer/supplier/both). Padrao
 *   UPOS canon copiado de ContactController::show linhas 1012, 1025-1034.
 *
 * PII:
 *   Response NUNCA inclui tax_number plain -- sempre via maskTaxNumber(),
 *   mesma logica de ContactController::show linha 1071. tags JSON e
 *   favorito_users JSON sao operacionais, nao PII.
 *
 * Pre-flight LICOES F3:
 *   - T-AP-2: tenant scope explicito (where business_id)
 *   - T-AP-8: session('user.business_id') canon, NAO auth()->user()->business_id
 *   - T-AP-9: permission gate matricial
 *   - T-AP-11: whereNull('deleted_at') herdado de SoftDeletes trait em Contact
 *   - T-AP-13: mutate real (Contact::update), NAO return back() vazio
 *
 * @see app/Http/Controllers/ContactController.php::show (padrao multi-tenant + mask)
 * @see memory/decisions/0179-cliente-drawer-760px-substitui-show-fullpage.md §Q2
 * @see memory/decisions/0093-multi-tenant-isolation-tier-0.md
 */
class ClienteAutosaveController extends Controller
{
    /** 27 UFs brasileiras pra validacao endereco. */
    private const UFS = [
        'AC', 'AL', 'AP', 'AM', 'BA', 'CE', 'DF', 'ES', 'GO', 'MA', 'MT', 'MS',
        'MG', 'PA', 'PB', 'PR', 'PE', 'PI', 'RJ', 'RN', 'RS', 'RO', 'RR', 'SC',
        'SP', 'SE', 'TO',
    ];

    /** 9 valores semanticos de tags (Cowork blueprint). */
    private const TAGS_WHITELIST = [
        'vip', 'atencao', 'churn_risk', 'promotor', 'novo', 'fiel',
        'problematico', 'potencial', 'perdido',
    ];

    /** 6 valores enum segmento. */
    private const SEGMENTOS = [
        'varejo', 'atacado', 'agencia', 'corporativo', 'evento', 'governo',
    ];

    /** Enum tabela_preco_padrao. */
    private const TABELAS_PRECO = ['padrao', 'varejo', 'atacado', 'parceiro'];

    /** Enum pgto_padrao. */
    private const PGTOS = ['pix', 'boleto', 'cartao', 'dinheiro', 'transferencia'];

    /** Enum canal_preferido. */
    private const CANAIS = ['whatsapp', 'email', 'telefone', 'presencial'];

    /**
     * Por onde a cobrança (boleto, Pix, lembretes) chega ao cliente — US-RB-059. Separado do
     * `canal_preferido`, que é o contato em geral. NULL = os dois. Quem lê: `CanaisDeCobranca` (Financeiro).
     */
    private const CANAIS_COBRANCA = ['whatsapp', 'email', 'ambos'];

    /** O que o cliente aceita receber de campanha, lembrete e aviso => [WhatsApp e SMS, e-mail]. Sem resposta gravada vale "tudo", como em `Contact::canReceive*`. */
    private const RECEBE = ['tudo' => [true, true], 'sem_whatsapp' => [false, true], 'sem_email' => [true, false], 'nada' => [false, false]];

    /** Enum contact_status. */
    private const CONTACT_STATUSES = ['active', 'inactive', 'blocked'];

    /**
     * POST /cliente/draft
     *
     * Cria um Contact placeholder vazio multi-tenant + retorna o `id` pro
     * frontend abrir o drawer 760 em modo 'novo cliente'. Pattern Linear/Notion:
     * usuário NÃO preenche form antes de salvar — drawer abre direto com row
     * pré-criada, autosave on blur preenche conforme ele digita.
     *
     * Substitui o fluxo legacy Blade /contacts/create que tem 2 problemas:
     *   1. Render de erros Inertia em Blade legacy falha (bug fix #1517 sintoma)
     *   2. UX descontinua entre criar (form full-page) e editar (drawer 760)
     *
     * Body: opcional. Aceita `type` ('customer'|'supplier'|'both') pra
     * pré-classificar; default 'customer'. `nome` (UC-VLOJ-805): a tela só chama
     * com o nome digitado, e o cadastro nasce com ele; sem `nome`, como antes
     * (tela aberta desde antes da publicação).
     *
     * Response: 201 + {id, success:true}
     *
     * Multi-tenant Tier 0 (ADR 0093): business_id forçado session('user.business_id').
     * Permission: customer.create OR supplier.create OR ambos (depende do type).
     * Created_by: session('user.id').
     *
     * NÃO chama event `ContactCreatedOrModified` aqui — disparado quando autosave
     * preenche os primeiros campos significativos (name não vazio).
     *
     * @see Modules\Crm\Http\Controllers\ClienteAutosaveController::identificacao
     * @see resources/js/Pages/Cliente/Index.tsx — botão 'Novo cliente' chama esta rota
     */
    public function draft(Request $request): JsonResponse
    {
        $type = (string) $request->input('type', 'customer');
        if (! in_array($type, ['customer', 'supplier', 'both'], true)) {
            $type = 'customer';
        }

        // Permission gate matricial — coerente com locateContact().
        $user = auth()->user();
        $canCustomer = $user->can('customer.create');
        $canSupplier = $user->can('supplier.create');

        $allowed = match ($type) {
            'supplier' => $canSupplier,
            'customer' => $canCustomer,
            'both' => ($canCustomer && $canSupplier),
            default => false,
        };

        if (! $allowed) {
            return response()->json(['message' => 'Sem permissao pra criar contato deste tipo'], 403);
        }

        $businessId = (int) $request->session()->get('user.business_id');
        if ($businessId <= 0) {
            return response()->json(['message' => 'Sessao sem business_id'], 403);
        }

        $userId = (int) $request->session()->get('user.id');

        $nome = trim((string) $request->input('nome', ''));
        if ($request->has('nome') && ($nome === '' || mb_strlen($nome) > 255)) {
            return response()->json(['errors' => ['nome' => ['Preencha o nome, com até 255 letras.']]], 422);
        }

        // Cria placeholder vazio — `name` vazio sinaliza modo 'novo' pro frontend.
        // contact_status='active' pra aparecer na listagem default + index.
        $dados = [
            'business_id' => $businessId,
            'created_by' => $userId,
            'type' => $type,
            'name' => $nome,
            'contact_status' => 'active',
        ];

        // UC-CIDX-36 — o rascunho nasce com o papel do tipo (ADR 0188 Onda 4). Sem isso a aba
        // Clientes, que filtra por `is_customer` (PessoaEscopo::papel), não mostrava o cadastro
        // novo — só "Todos". Mesma regra do cadastro pelo app (Api/App/PessoasController):
        // customer|both → is_customer, supplier|both → is_supplier.
        if (Schema::hasColumn('contacts', 'is_customer')) {
            $dados['is_customer'] = in_array($type, ['customer', 'both'], true) ? 1 : 0;
            $dados['is_supplier'] = in_array($type, ['supplier', 'both'], true) ? 1 : 0;

            // UC-CIDX-45 — "Novo funcionário", "Novo representante" e "Novo cadastro" (Outros)
            // mandam `papel`: o rascunho nasce com esse papel, não como cliente. Antes nascia
            // `is_customer=1` e caía na aba Clientes, fora da aba onde foi criado. O `type` segue
            // `customer` (o UPOS não tem tipo para esses papéis; permissão customer.*, ADR 0188).
            $flagDoPapel = match ((string) $request->input('papel', '')) {
                'employee' => 'is_employee',
                'representative' => 'is_representative',
                'other' => 'is_other',
                default => null,
            };
            if ($type === 'customer' && $flagDoPapel !== null && Schema::hasColumn('contacts', $flagDoPapel)) {
                $dados['is_customer'] = 0;
                $dados[$flagDoPapel] = 1;
            }
        }

        $contact = Contact::create($dados);

        return response()->json([
            'success' => true,
            'id' => (int) $contact->id,
        ], 201);
    }

    /**
     * PATCH /cliente/{id}/identificacao
     *
     * Campos permitidos: tipo, name, fantasia, tax_number, ie, rg, nascimento, cargo.
     * Validacao especial: tax_number com mod 11 (CPF 11 digitos / CNPJ 14 digitos).
     */
    public function identificacao(Request $request, int $id): JsonResponse
    {
        $contact = $this->locateContact($id);
        if (! $contact instanceof Contact) {
            return $contact; // ja e JsonResponse 404/403
        }

        // Fix Daniela 2026-05-27 (cliente Heinig nao salvou razao social + CNPJ):
        // Frontend IdentificacaoTab.tsx envia chaves PT-BR (`nome`, `doc`, `contato`).
        // Backend validator espera canon EN (`name`, `tax_number`, `contato` ja
        // canon). Normaliza aliases ANTES de validar -- silent no-op vira save real.
        $input = $request->all();
        if (array_key_exists('nome', $input) && ! array_key_exists('name', $input)) {
            $input['name'] = $input['nome'];
        }
        if (array_key_exists('doc', $input) && ! array_key_exists('tax_number', $input)) {
            $input['tax_number'] = $input['doc'];
        }

        $validator = Validator::make($input, [
            'tipo' => ['nullable', 'string', 'in:PF,PJ'],
            'name' => ['nullable', 'string', 'max:255'],
            'fantasia' => ['nullable', 'string', 'max:255'],
            'tax_number' => ['nullable', 'string', 'max:20'],
            'ie' => ['nullable', 'string', 'max:20'],
            // G-09 (2026-12-02) — Inscrição municipal (PJ). Coluna `contacts.inscricao_municipal`
            // (varchar 30, migration 2026_05_21_140000) já existia; faltava o drawer gravar.
            'inscricao_municipal' => ['nullable', 'string', 'max:30'],
            'rg' => ['nullable', 'string', 'max:20'],
            'nascimento' => ['nullable', 'date', 'before:today'],
            'cargo' => ['nullable', 'string', 'max:80'],
            // UC-VLOJ-238 — tamanhos que a cliente veste. Texto livre: "M", "40", "38/39".
            'tamanho_blusa' => ['nullable', 'string', 'max:10'],
            'tamanho_calca' => ['nullable', 'string', 'max:10'],
            'tamanho_calcado' => ['nullable', 'string', 'max:10'],
            // Daniela 2026-05-27 -- nome do responsavel principal (PJ). Coluna
            // criada nesta sessao via migration 2026_05_27_180000.
            'contato' => ['nullable', 'string', 'max:100'],
            // ADR 0186 Técnica C — campos derivados da SEFAZ ConsultaCadastro.
            'ind_ie_dest' => ['nullable', 'integer', 'in:1,2,9'],
            'sefaz_cad_sit' => ['nullable', 'string', 'in:habilitado,nao_habilitado,suspenso,cancelado,paralisado,baixado'],
            'sefaz_cad_ind_cred_nfe' => ['nullable', 'integer', 'between:0,4'],
            'sefaz_cad_consultado_em' => ['nullable', 'date'],
        ], $this->messages());

        // Validacao customizada mod 11 quando tax_number presente.
        $validator->after(function ($v) use ($request) {
            $tax = $request->input('tax_number');
            if ($tax !== null && $tax !== '' && ! $this->isValidTaxNumber($tax)) {
                $v->errors()->add('tax_number', 'CPF/CNPJ invalido (mod 11 falhou).');
            }
        });

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $validated = $validator->validated();

        // Unicidade CPF/CNPJ por business (unique key `uk_contacts_biz_tax` =
        // business_id + tax_number). Sem este pre-check o save estoura
        // `1062 Duplicate entry` -> 500 cru. Avisar claramente que ja existe
        // cadastro (Wagner 2026-06-08). Escopo Tier 0: so olha o mesmo business.
        //
        // withTrashed(): a unique key cobre linhas SOFT-DELETED, entao um contato
        // excluido continua "segurando" o CNPJ. O caso real do Wagner foi
        // exatamente esse (holder arquivado as 15:59) -- precisamos enxergar o
        // trashed pra explicar, senao o pre-check passa e o save 500a mesmo assim.
        if (! empty($validated['tax_number'])) {
            $existing = Contact::withTrashed()
                ->where('business_id', $contact->business_id)
                ->where('tax_number', $validated['tax_number'])
                ->where('id', '!=', $contact->id)
                ->first();

            if ($existing !== null) {
                $nome = trim((string) ($existing->name ?? ''));
                $ref = $nome !== '' ? $nome : ('cadastro #' . $existing->id);
                $msg = $existing->trashed()
                    ? 'Já existe um cadastro arquivado/excluído com este CPF/CNPJ (' . $ref . '). Restaure o cadastro existente em vez de criar outro.'
                    : 'Já existe um cadastro com este CPF/CNPJ: ' . $ref . '.';

                // Chave `doc` = alias PT-BR que o IdentificacaoTab usa pra exibir
                // o erro sob o campo; `tax_number` = canon pra outros callers.
                return response()->json([
                    'errors' => ['doc' => [$msg], 'tax_number' => [$msg]],
                ], 422);
            }
        }

        return $this->updateAndRespond($contact, $validated);
    }

    /**
     * PATCH /cliente/{id}/contato
     *
     * Campos: mobile, tel2, alternate_number, email, email_billing, email_nfe,
     * site_url, canal_preferido.
     *
     * Onda 1 PR B' 2026-05-26 (Daniela @ Martinho):
     *   - alternate_number EXPOSTO (campo UPOS legacy = 3º telefone)
     *   - email_billing + email_nfe novos (migration 2026_05_26_140000)
     */
    public function contato(Request $request, int $id): JsonResponse
    {
        $contact = $this->locateContact($id);
        if (! $contact instanceof Contact) {
            return $contact;
        }

        // Fix Daniela 2026-05-27 (telefone principal nao salvou em cadastro Heinig):
        // Frontend ContatoTab.tsx envia chaves PT-BR (`tel`, `site`, `canal`).
        // Backend validator espera canon EN (`mobile`, `site_url`, `canal_preferido`).
        // Normaliza aliases ANTES de validar.
        $input = $request->all();
        if (array_key_exists('tel', $input) && ! array_key_exists('mobile', $input)) {
            $input['mobile'] = $input['tel'];
        }
        if (array_key_exists('site', $input) && ! array_key_exists('site_url', $input)) {
            $input['site_url'] = $input['site'];
        }
        if (array_key_exists('canal', $input) && ! array_key_exists('canal_preferido', $input)) {
            $input['canal_preferido'] = $input['canal'];
        }

        $validator = Validator::make($input, [
            'mobile' => ['nullable', 'string', 'max:25'],
            'tel2' => ['nullable', 'string', 'max:20'],
            // Onda 1 PR B' — 3º telefone via coluna UPOS legacy `alternate_number`.
            'alternate_number' => ['nullable', 'string', 'max:25'],
            'email' => ['nullable', 'email', 'max:255'],
            // Onda 1 PR B' — emails diferenciados (comercial / NF-e).
            'email_billing' => ['nullable', 'email', 'max:320'],
            'email_nfe' => ['nullable', 'email', 'max:320'],
            // site_url aceita URL com ou sem scheme. Larissa biz=4 digita
            // "exemplo.com.br" sem https:// -- aceitamos.
            'site_url' => ['nullable', 'string', 'max:120', 'regex:/^(https?:\/\/)?[a-zA-Z0-9][a-zA-Z0-9-]{0,61}(\.[a-zA-Z0-9][a-zA-Z0-9-]{0,61})+\/?.*$/'],
            'canal_preferido' => ['nullable', 'string', 'in:' . implode(',', self::CANAIS)],
            'canal_cobranca' => ['nullable', 'string', 'in:' . implode(',', self::CANAIS_COBRANCA)],
            'recebe' => ['nullable', 'string', 'in:' . implode(',', array_keys(self::RECEBE))],
        ], $this->messages());

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $dados = $validator->validated();
        // A coluna nasce na migration do Financeiro (2026_12_11_120000); sem ela, ignora o campo.
        if (array_key_exists('canal_cobranca', $dados) && ! Schema::hasColumn('contacts', 'canal_cobranca')) {
            unset($dados['canal_cobranca']);
        }
        // UC-CRMCAM-12 — quem pediu para não receber. Campanha, lembrete e aviso leem estas duas colunas (LGPD).
        if (array_key_exists('recebe', $dados)) {
            [$dados['whatsapp_consent'], $dados['email_consent']] = self::RECEBE[$dados['recebe'] ?? 'tudo'];
            $dados['consent_updated_at'] = now();
            unset($dados['recebe']);
        }

        return $this->updateAndRespond($contact, $dados);
    }

    /**
     * PATCH /cliente/{id}/endereco
     *
     * Campos: zip_code, address_line_1, address_line_2, numero, neighborhood, city, state, city_code.
     * Validacao especial: state em enum 27 UFs; zip_code 8 digitos; city_code 7 digitos IBGE.
     *
     * `numero` (BR canon) restaurado em 2026-05-22 via migration
     * 2026_05_22_120000_add_numero_to_contacts (regressao UPOS 6.7, mesma situacao
     * de ADR 0178 mas pro endereco). PR #1422.
     *
     * `city_code` (IBGE municipio 7 digitos) adicionado 2026-05-22 (PR #1419) --
     * preenchido pelo lookup CNPJ (BrasilAPI `codigo_municipio`). Obrigatorio
     * pra emissao NFe/NFSe (enderEmit/cMun, enderDest/cMun do XML).
     */
    public function endereco(Request $request, int $id): JsonResponse
    {
        $contact = $this->locateContact($id);
        if (! $contact instanceof Contact) {
            return $contact;
        }

        $entrada = $request->all();
        $estado = is_string($entrada['state'] ?? null) ? Uf::doCadastro($entrada['state'], (string) $contact->country, (string) $contact->state) : null;
        if ($estado !== null) {
            $entrada['state'] = $estado;
        }
        $validator = Validator::make($entrada, [
            'zip_code' => ['nullable', 'string', 'max:10'],
            'address_line_1' => ['nullable', 'string', 'max:255'],
            'address_line_2' => ['nullable', 'string', 'max:255'],
            // `numero` (BR canon) — string porque enderecos BR aceitam "1578-A",
            // "s/n", "km 8", "Lt 12" etc. Migration 2026_05_22_120000.
            'numero' => ['nullable', 'string', 'max:20'],
            // `neighborhood` mapeia pra `colony` em alguns plugins UPOS;
            // mantemos nome canonico do request.
            'neighborhood' => ['nullable', 'string', 'max:120'],
            'city' => ['nullable', 'string', 'max:120'],
            // Estado lido por Uf::doCadastro passa, também o de cliente de fora do Brasil; o que ele recusou cai na lista.
            'state' => ['nullable', 'string', $estado !== null ? 'max:191' : 'in:EX,' . implode(',', self::UFS)],
            // city_code IBGE (7 digitos numericos) -- Wagner 2026-05-22.
            'city_code' => ['nullable', 'string', 'max:7'],
            // Endereco de entrega (shipping_address) -- texto livre opcional.
            // Wagner 2026-06-02: cliente cadastra endereco de entrega distinto do
            // principal; a venda puxa daqui (fase 2). Coluna existe desde 2020
            // (migration add_shipping_address_to_contacts). Mesma regra de
            // StoreContactRequest/UpdateContactRequest (nullable string).
            'shipping_address' => ['nullable', 'string'],
        ], $this->messages());

        // Validacao customizada CEP 8 digitos quando preenchido.
        $validator->after(function ($v) use ($request) {
            $zip = $request->input('zip_code');
            if ($zip !== null && $zip !== '') {
                $digits = preg_replace('/\D/', '', (string) $zip);
                if (strlen((string) $digits) !== 8) {
                    $v->errors()->add('zip_code', 'CEP deve ter 8 digitos.');
                }
            }
            // city_code IBGE: exatamente 7 digitos quando preenchido.
            $cityCode = $request->input('city_code');
            if ($cityCode !== null && $cityCode !== '') {
                $digits = preg_replace('/\D/', '', (string) $cityCode);
                if (strlen((string) $digits) !== 7) {
                    $v->errors()->add('city_code', 'Codigo IBGE deve ter 7 digitos.');
                }
            }
        });

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        // Salvar sem mexer não grava; o que a pessoa apagou ou trocou apaga também o valor da carga do Delphi.
        return $this->updateAndRespond($contact, EnderecoDoContato::gravar($contact, $validator->validated(), true));
    }

    /**
     * PATCH /cliente/{id}/comercial
     *
     * Campos: credit_limit (ou limite_credito), pay_term_number (ou prazo_padrao_dias), customer_group_id, selling_price_group_id (P-087),
     *         tabela_preco_padrao,
     *         pgto_padrao, mensagem_venda, obs_comercial.
     *
     * `customer_group_id` é a tabela de preço REAL (UPOS canon — FK pra
     * `customer_groups`, que aponta pra `selling_price_groups`). Substitui o
     * antigo dropdown `tabela_preco_padrao` (enum hardcoded fake) no drawer.
     * Validado contra `customer_groups` do MESMO business (multi-tenant Tier 0
     * ADR 0093 — NUNCA aceitar id de outro tenant → 422).
     *
     * `mensagem_venda` (TEXT) é exibido como alerta ao vendedor no POS quando o
     * cliente é selecionado (migrado de PESSOAS.MENSAGEM_PARA_VENDA Delphi).
     *
     * `tabela_preco_padrao` permanece aceito por compat (cadastros pré-wire),
     * mas o drawer agora grava `customer_group_id`.
     */
    public function comercial(Request $request, int $id): JsonResponse
    {
        $contact = $this->locateContact($id);
        if (! $contact instanceof Contact) {
            return $contact;
        }

        // Multi-tenant Tier 0 (ADR 0093): customer_group_id DEVE existir em
        // customer_groups WHERE business_id = sessão. NUNCA cross-tenant.
        $businessId = (int) $request->session()->get('user.business_id');

        // A tela (ComercialTab.tsx) manda `limite_credito` e `prazo_padrao_dias`; a coluna é `credit_limit` e
        // `pay_term_number`. Sem traduzir, a resposta era 200 e nada ficava gravado (UC-VLOJ-01).
        // Só com a chave `limite_de_credito`: ligada, o limite digitado passa a recusar venda a prazo. Desligada, como era.
        $input = $request->all();
        $daTela = app(RegrasDaLoja::class)->ligada($businessId, 'limite_de_credito')
            ? ['credit_limit' => 'limite_credito', 'pay_term_number' => 'prazo_padrao_dias'] : [];
        foreach ($daTela as $coluna => $campo) {
            if (array_key_exists($campo, $input) && ! array_key_exists($coluna, $input)) {
                $input[$coluna] = $input[$campo];
            }
        }
        if ($daTela !== [] && is_string($input['credit_limit'] ?? null)) {
            $input['credit_limit'] = $this->reais($input['credit_limit']);
        }

        $validator = Validator::make($input, [
            'credit_limit' => ['nullable', 'numeric', 'min:0', 'max:999999999.99'],
            'pay_term_number' => ['nullable', 'integer', 'min:0', 'max:9999'],
            // Tabela de preço REAL — FK customer_groups (scoped ao business da sessão).
            'customer_group_id' => [
                'nullable', 'integer',
                Rule::exists('customer_groups', 'id')->where(
                    fn ($q) => $q->where('business_id', $businessId)
                ),
            ],
            // P-087 — tabela própria do cliente (vale no lugar da do grupo). FK selling_price_groups
            // da MESMA empresa da sessão (Tier 0: id de outro tenant → 422).
            'selling_price_group_id' => [
                'nullable', 'integer',
                Rule::exists('selling_price_groups', 'id')->where(
                    fn ($q) => $q->where('business_id', $businessId)->whereNull('deleted_at')
                ),
            ],
            'tabela_preco_padrao' => ['nullable', 'string', 'in:' . implode(',', self::TABELAS_PRECO)],
            'pgto_padrao' => ['nullable', 'string', 'in:' . implode(',', self::PGTOS)],
            // Mensagem exibida como alerta ao vendedor no POS.
            'mensagem_venda' => ['nullable', 'string', 'max:5000'],
            'obs_comercial' => ['nullable', 'string', 'max:5000'],
            // P-086 — % de desconto no boleto pago até o vencimento (Delphi BOLETO_PERC_DESCONTO_PADRAO).
            'boleto_desconto_pontualidade_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
            // P-025 — sinal mínimo do cliente; vazio = segue a empresa, 0 = sem sinal para ele.
            'sinal_minimo_pct' => ['nullable', 'numeric', 'min:0', 'max:100'],
        ], $this->messages());

        if ($validator->fails()) {
            $erros = $validator->errors()->toArray();
            foreach ($daTela as $coluna => $campo) {
                if (isset($erros[$coluna]) && $request->has($campo)) {
                    $erros[$campo] = $erros[$coluna]; // a tela procura o erro pelo nome que ela mandou
                }
            }

            return response()->json(['errors' => $erros], 422);
        }

        $dados = $validator->validated();
        // O campo da tela é em dias, e o vencimento da venda só usa o prazo que tem tipo. Prazo antigo em
        // meses só vira dias se o número mudou (sair do campo sem mexer também salva).
        if ($daTela !== [] && $request->has('prazo_padrao_dias') && array_key_exists('pay_term_number', $dados)) {
            $prazo = $dados['pay_term_number'];
            if ($prazo === null) {
                $dados['pay_term_type'] = null;
            } elseif (empty($contact->pay_term_type) || (int) $prazo !== (int) $contact->pay_term_number) {
                $dados['pay_term_type'] = 'days';
            }
        }

        return $this->updateAndRespond($contact, $dados);
    }

    /**
     * "1.500,50", "1500,5" e "R$ 1.500" em número. Sem vírgula, o ponto é milhar com 3 casas ("1.500") e
     * decimal com 1 ou 2 ("1500.50"). Fora desses formatos ("1,500.50") volta como veio, e a validação
     * recusa: melhor perguntar de novo do que gravar um limite errado.
     */
    private function reais(string $digitado): ?string
    {
        $v = trim(str_replace(['R$', "\u{A0}", ' '], '', $digitado));

        return match (true) {
            $v === '' => null,
            preg_match('/^(\d{1,3}(\.\d{3})+|\d+),\d{1,2}$/', $v) === 1 => str_replace(['.', ','], ['', '.'], $v),
            preg_match('/^\d{1,3}(\.\d{3})+$/', $v) === 1 => str_replace('.', '', $v),
            default => $v,
        };
    }

    /**
     * PATCH /cliente/{id}/classificacao
     *
     * Campos: segmento, tags (array de 9 valores whitelist), contact_status, vip.
     *
     * `tags` e persistido como JSON string (Contact ainda nao tem cast 'array'
     * pra essa coluna -- TODO Agent B add cast). Aceita array no input e
     * grava como json_encode(array).
     */
    public function classificacao(Request $request, int $id): JsonResponse
    {
        $contact = $this->locateContact($id);
        if (! $contact instanceof Contact) {
            return $contact;
        }

        $validator = Validator::make($request->all(), [
            'segmento' => ['nullable', 'string', 'in:' . implode(',', self::SEGMENTOS)],
            'tags' => ['nullable', 'array', 'max:9'],
            'tags.*' => ['string', 'in:' . implode(',', self::TAGS_WHITELIST)],
            'contact_status' => ['nullable', 'string', 'in:' . implode(',', self::CONTACT_STATUSES)],
            'vip' => ['nullable', 'boolean'],
            // ADR 0195 Bucket A — `bloqueado` (bool) absorve flag `BLOQUEADO` Delphi
            // PESSOAS. Sells + Financeiro consultam pra impedir checkout/cobranca.
            // Migration 2026_05_27_120000_extend_contacts_bucket_a_legacy_absorption.
            'bloqueado' => ['nullable', 'boolean'],
        ], $this->messages());

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $data = $validator->validated();

        // Cast manual JSON ate Agent B add 'tags' => 'array' no Contact::$casts.
        if (array_key_exists('tags', $data) && is_array($data['tags'])) {
            $data['tags'] = json_encode(array_values(array_unique($data['tags'])));
        }

        return $this->updateAndRespond($contact, $data);
    }

    /**
     * Onda 4 (ADR 0188 §Plano-8) + ADR 0246 (2026-06-03) -- Drawer 760 secao
     * "Papeis" com 5 checkboxes is_customer / is_supplier / is_employee /
     * is_representative / is_other.
     *
     * Permite que 1 contato tenha N papeis simultaneos (Wagner Rocha pode ser
     * cliente E representante = mesma row · sem duplicacao). Tipo "other"
     * permite cadastro sem CPF/CNPJ obrigatorio (prospects, leads, contatos
     * avulsos, migracao legacy WR Comercial PESSOAS TIPO='O').
     *
     * Body: JSON com 1+ flags bool (atomic update per-checkbox · sem debounce
     * porque toggle e discreto, nao digitacao).
     *
     * Invariante (ADR 0188 §Invariantes #4-5 + ADR 0246):
     *  - Flags aditivas, NUNCA exclusivas (pode setar varios true)
     *  - >=1 papel ativo final (anti soft-delete acidental · 5 papeis agora)
     *  - `type` enum permanece authoritative pra UPOS Sells/Compras/Folha legacy
     *
     * @see memory/decisions/0188-contacts-multi-type-flag-aditiva.md
     * @see memory/decisions/0246-tipo-outros-default-migracoes-legacy.md
     */
    public function papeis(Request $request, int $id): JsonResponse
    {
        $contact = $this->locateContact($id);
        if (! $contact instanceof Contact) {
            return $contact;
        }

        $validator = Validator::make($request->all(), [
            'is_customer' => ['nullable', 'boolean'],
            'is_supplier' => ['nullable', 'boolean'],
            'is_employee' => ['nullable', 'boolean'],
            'is_representative' => ['nullable', 'boolean'],
            // ADR 0246 — 5ª flag "Outros" (categoria default pra cadastros sem papel comercial).
            'is_other' => ['nullable', 'boolean'],
        ], $this->messages());

        if ($validator->fails()) {
            return response()->json(['errors' => $validator->errors()], 422);
        }

        $data = $validator->validated();

        // Cast bool consistente (front pode mandar 0/1/true/false · normalize).
        foreach (['is_customer', 'is_supplier', 'is_employee', 'is_representative', 'is_other'] as $f) {
            if (array_key_exists($f, $data)) {
                $data[$f] = (int) (bool) $data[$f];
            }
        }

        // Invariante: contato precisa ter pelo menos 1 papel ativo (5 papeis agora · ADR 0246).
        // Calcula estado FINAL (merge entre $data parcial + $contact atual)
        // antes de validar -- se update remover ultimo flag, bloqueia.
        $finalFlags = [
            'is_customer' => $data['is_customer'] ?? (int) ($contact->is_customer ?? 0),
            'is_supplier' => $data['is_supplier'] ?? (int) ($contact->is_supplier ?? 0),
            'is_employee' => $data['is_employee'] ?? (int) ($contact->is_employee ?? 0),
            'is_representative' => $data['is_representative'] ?? (int) ($contact->is_representative ?? 0),
            'is_other' => $data['is_other'] ?? (int) ($contact->is_other ?? 0),
        ];

        if (array_sum($finalFlags) === 0) {
            return response()->json([
                'errors' => [
                    'is_customer' => ['Contato precisa ter pelo menos 1 papel ativo (Cliente, Fornecedor, Funcionario, Representante ou Outros).'],
                ],
            ], 422);
        }

        // UC-CIDX-43 — o `type` acompanha os papéis de cliente e fornecedor. A aba Fornecedores lê
        // `is_supplier`, mas a busca de fornecedor da compra (`Contact::scopeOnlySuppliers`) e o
        // resto do UPOS leem `type` (supplier|both) — "type permanece authoritative" (ADR 0188).
        // Marcar "Fornecedor" aqui mudava só a flag, e o fornecedor seguia fora da compra (ROTA
        // LIVRE, 2026-12-08). Sem papel de cliente nem de fornecedor, o `type` fica como está.
        $tipoPelosPapeis = match (true) {
            $finalFlags['is_customer'] === 1 && $finalFlags['is_supplier'] === 1 => 'both',
            $finalFlags['is_supplier'] === 1 => 'supplier',
            $finalFlags['is_customer'] === 1 => 'customer',
            default => null,
        };
        if ($tipoPelosPapeis !== null && $tipoPelosPapeis !== (string) $contact->type) {
            $data['type'] = $tipoPelosPapeis;
        }

        return $this->updateAndRespond($contact, $data);
    }

    /**
     * Localiza o contato com escopo multi-tenant Tier 0 (ADR 0093) + checagem
     * de permission gate matricial customer/supplier.
     *
     * Retorna Contact em sucesso OU JsonResponse 404/403 em falha.
     */
    private function locateContact(int $id): Contact|JsonResponse
    {
        $businessId = (int) request()->session()->get('user.business_id');

        // Filtro business_id explicito (multi-tenant Tier 0 IRREVOGAVEL).
        // firstOrFail() lanca ModelNotFoundException -> 404 automatico.
        // Capturamos pra retornar JSON estruturado (cross-tenant nao vaza
        // existencia: mesma resposta de "id realmente nao existe").
        try {
            $contact = Contact::where('business_id', $businessId)
                ->where('id', $id)
                ->firstOrFail();
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException $e) {
            return response()->json(['message' => 'Cliente nao encontrado'], 404);
        }

        // Permission gate matricial -- pattern UPOS canon (ContactController::show
        // linhas 1012-1034). type=customer requer customer.update; type=supplier
        // requer supplier.update; type=both aceita qualquer um dos dois.
        $user = auth()->user();
        $type = (string) ($contact->type ?? 'customer');
        $canCustomer = $user->can('customer.update');
        $canSupplier = $user->can('supplier.update');

        $allowed = match ($type) {
            'supplier' => $canSupplier,
            'customer' => $canCustomer,
            'both' => ($canCustomer || $canSupplier),
            default => false,
        };

        if (! $allowed) {
            return response()->json(['message' => 'Sem permissao'], 403);
        }

        // Quem só vê os próprios contatos (X.view_own sem X.view) não abre o de outro pelo
        // número: a mesma regra da lista (PessoaEscopo::viewOwn).
        if (! \App\Services\Pessoas\PessoaEscopo::podeVerContato($contact, $user)) {
            return response()->json(['message' => 'Sem permissao'], 403);
        }

        return $contact;
    }

    /**
     * Persiste $data no $contact e retorna response 200 com snapshot fresh.
     * Centralizada pra garantir mascaramento PII consistente nos 5 endpoints.
     */
    private function updateAndRespond(Contact $contact, array $data): JsonResponse
    {
        // Backstop pra qualquer unique key (ex: uk_contacts_biz_tax = CPF/CNPJ
        // duplicado, ou race entre o pre-check e o save). Nunca devolver 500 cru
        // num autosave -- traduzir pra mensagem clara que o drawer ja sabe exibir.
        try {
            $contact->update($data);
        } catch (\Illuminate\Database\UniqueConstraintViolationException $e) {
            if (array_key_exists('tax_number', $data)) {
                $msg = 'Já existe um cadastro com este CPF/CNPJ neste negócio.';

                // `doc` pro IdentificacaoTab exibir sob o campo; `tax_number` canon.
                return response()->json([
                    'errors' => ['doc' => [$msg], 'tax_number' => [$msg]],
                ], 422);
            }

            return response()->json([
                'errors' => ['_' => ['Já existe um cadastro com estes dados.']],
            ], 422);
        }

        return response()->json([
            'success' => true,
            'contact' => $this->shapeContactResponse($contact->fresh()),
        ], 200);
    }

    /**
     * Shape do contact pra response -- PII LGPD (ADR 0093 §LGPD Art.7).
     * tax_number NUNCA plain. Snapshot minimal sufficient pra optimistic UI
     * client recover state apos rollback 4xx.
     */
    private function shapeContactResponse(Contact $contact): array
    {
        return [
            'id' => (int) $contact->id,
            'name' => (string) ($contact->name ?? ''),
            'tipo' => $contact->tipo ?? null,
            'fantasia' => $contact->fantasia ?? null,
            'tax_number_masked' => $this->maskTaxNumber($contact->tax_number ?? null),
            'ie' => $contact->ie ?? null,
            // ADR 0186 Técnica C — campos derivados da SEFAZ.
            'ind_ie_dest' => $contact->ind_ie_dest !== null ? (int) $contact->ind_ie_dest : null,
            'sefaz_cad_sit' => $contact->sefaz_cad_sit ?? null,
            'sefaz_cad_ind_cred_nfe' => $contact->sefaz_cad_ind_cred_nfe !== null
                ? (int) $contact->sefaz_cad_ind_cred_nfe : null,
            'sefaz_cad_consultado_em' => $contact->sefaz_cad_consultado_em ?? null,
            'inscricao_municipal' => $contact->inscricao_municipal ?? null,
            'rg' => $contact->rg ?? null,
            'nascimento' => $contact->nascimento ?? null,
            'cargo' => $contact->cargo ?? null,
            'tamanho_blusa' => $contact->tamanho_blusa ?? null,
            'tamanho_calca' => $contact->tamanho_calca ?? null,
            'tamanho_calcado' => $contact->tamanho_calcado ?? null,
            // Daniela 2026-05-27 — Nome do responsavel principal. Coluna
            // criada via migration 2026_05_27_180000_add_contato_to_contacts.
            'contato' => $contact->contato ?? null,
            'mobile' => $contact->mobile ?? null,
            'tel2' => $contact->tel2 ?? null,
            // Onda 1 PR B' (Daniela) — 3º telefone via coluna UPOS legacy.
            'alternate_number' => $contact->alternate_number ?? null,
            'email' => $contact->email ?? null,
            // Onda 1 PR B' — emails diferenciados (comercial / NF-e). Migration
            // 2026_05_26_140000_add_emails_extras_to_contacts.
            'email_billing' => $contact->email_billing ?? null,
            'email_nfe' => $contact->email_nfe ?? null,
            'site_url' => $contact->site_url ?? null,
            'canal_preferido' => $contact->canal_preferido ?? null,
            'canal_cobranca' => $contact->canal_cobranca ?? null,
            'recebe' => $contact->oQueRecebe(),
            // O endereço que vale, o mesmo da nota (EnderecoDoContato).
            'zip_code' => EnderecoDoContato::ler($contact, 'zip_code') ?: null,
            'address_line_1' => EnderecoDoContato::rua($contact) ?: null,
            'address_line_2' => $contact->address_line_2 ?? null,
            'numero' => EnderecoDoContato::numero($contact) ?: null,
            'neighborhood' => EnderecoDoContato::bairro($contact) ?: null,
            'city' => $contact->city ?? null,
            'state' => $contact->state ?? null,
            // Endereço de entrega (shipping_address) — devolvido na response do
            // autosave pro EnderecoTab confirmar o valor canônico. Wagner 2026-06-02.
            'shipping_address' => $contact->shipping_address ?? null,
            'credit_limit' => $contact->credit_limit !== null ? (float) $contact->credit_limit : null,
            'pay_term_number' => $contact->pay_term_number !== null ? (int) $contact->pay_term_number : null,
            // Tabela de preço REAL (FK customer_groups) — fonte de verdade do drawer.
            'customer_group_id' => $contact->customer_group_id !== null ? (int) $contact->customer_group_id : null,
            // P-087 — tabela própria do cliente; null = vale a do grupo.
            'selling_price_group_id' => $contact->selling_price_group_id !== null ? (int) $contact->selling_price_group_id : null,
            // P-025 — sinal mínimo do cliente; null = segue a empresa.
            'sinal_minimo_pct' => $contact->sinal_minimo_pct !== null ? (float) $contact->sinal_minimo_pct : null,
            'tabela_preco_padrao' => $contact->tabela_preco_padrao ?? null,
            'pgto_padrao' => $contact->pgto_padrao ?? null,
            'mensagem_venda' => $contact->mensagem_venda ?? null,
            'obs_comercial' => $contact->obs_comercial ?? null,
            'boleto_desconto_pontualidade_pct' => $contact->boleto_desconto_pontualidade_pct !== null
                ? (float) $contact->boleto_desconto_pontualidade_pct : null,
            'segmento' => $contact->segmento ?? null,
            'tags' => $this->decodeTags($contact->tags ?? null),
            'contact_status' => $contact->contact_status ?? null,
            'vip' => (bool) ($contact->vip ?? false),
            // ADR 0195 Bucket A — flag `bloqueado` (separada de contact_status
            // enum). Sells/Financeiro consultam para impedir checkout/cobranca
            // mesmo quando contact_status='active'.
            'bloqueado' => (bool) ($contact->bloqueado ?? false),
        ];
    }

    /**
     * Decodifica `tags` JSON string -> array PHP. Ate Agent B add cast 'array'
     * em Contact::$casts, fazemos decode manual aqui. Graceful: input
     * malformado -> array vazio.
     */
    private function decodeTags(mixed $raw): array
    {
        if (is_array($raw)) {
            return $raw;
        }
        if (! is_string($raw) || $raw === '') {
            return [];
        }
        $decoded = json_decode($raw, true);
        return is_array($decoded) ? array_values($decoded) : [];
    }

    /**
     * Mask CPF/CNPJ -- formata visualmente mas mantem digitos visiveis
     * porque a logica canon UPOS (ContactController::maskTaxNumber linha 148)
     * faz so formatacao, nao redact. Comportamento consistente com o resto
     * do sistema; futura ADR pode endurecer pra realmente censurar.
     */
    private function maskTaxNumber(?string $taxNumber): ?string
    {
        if (empty($taxNumber)) {
            return null;
        }
        $digits = preg_replace('/\D/', '', $taxNumber) ?? '';
        if (strlen($digits) === 11) {
            return preg_replace('/(\d{3})(\d{3})(\d{3})(\d{2})/', '$1.$2.$3-$4', $digits);
        }
        if (strlen($digits) === 14) {
            return preg_replace('/(\d{2})(\d{3})(\d{3})(\d{4})(\d{2})/', '$1.$2.$3/$4-$5', $digits);
        }
        return $taxNumber;
    }

    /**
     * Mensagens de erro PT-BR pros validators dos 5 endpoints. Mantidas
     * curtas pra toast UI no autosave on blur (debounce 800ms).
     */
    private function messages(): array
    {
        return [
            'required' => 'O campo :attribute e obrigatorio.',
            'string' => 'O campo :attribute deve ser texto.',
            'max' => 'O campo :attribute excede o tamanho maximo.',
            'in' => 'O valor do campo :attribute nao e valido.',
            'email' => 'Email invalido.',
            'date' => 'Data invalida.',
            'before' => 'Data deve ser anterior a hoje.',
            'numeric' => 'Deve ser um numero.',
            'integer' => 'Deve ser um numero inteiro.',
            'min' => 'Valor minimo nao atingido.',
            'array' => 'Deve ser uma lista.',
            'boolean' => 'Deve ser verdadeiro ou falso.',
            'regex' => 'Formato invalido.',
        ];
    }

    /**
     * Validacao mod 11 -- CPF (11 digitos) ou CNPJ (14 digitos). Implementacao
     * standalone pra nao depender de helper externo no Wave C (autossuficiente).
     *
     * Algoritmo padrao Receita Federal. Rejeita sequencias triviais (111...111)
     * que matematicamente passariam mod 11.
     */
    private function isValidTaxNumber(string $raw): bool
    {
        $d = preg_replace('/\D/', '', $raw) ?? '';

        if (strlen($d) === 11) {
            return $this->isValidCpf($d);
        }
        if (strlen($d) === 14) {
            return $this->isValidCnpj($d);
        }
        return false;
    }

    private function isValidCpf(string $d): bool
    {
        // Rejeita "00000000000", "11111111111" etc. (passariam mod 11).
        if (preg_match('/^(\d)\1{10}$/', $d) === 1) {
            return false;
        }
        for ($t = 9; $t < 11; $t++) {
            $sum = 0;
            for ($i = 0; $i < $t; $i++) {
                $sum += (int) $d[$i] * (($t + 1) - $i);
            }
            $rem = ($sum * 10) % 11;
            $expected = $rem === 10 ? 0 : $rem;
            if ((int) $d[$t] !== $expected) {
                return false;
            }
        }
        return true;
    }

    private function isValidCnpj(string $d): bool
    {
        if (preg_match('/^(\d)\1{13}$/', $d) === 1) {
            return false;
        }
        $weights1 = [5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];
        $weights2 = [6, 5, 4, 3, 2, 9, 8, 7, 6, 5, 4, 3, 2];

        $sum = 0;
        for ($i = 0; $i < 12; $i++) {
            $sum += (int) $d[$i] * $weights1[$i];
        }
        $rem = $sum % 11;
        $dv1 = $rem < 2 ? 0 : 11 - $rem;
        if ((int) $d[12] !== $dv1) {
            return false;
        }

        $sum = 0;
        for ($i = 0; $i < 13; $i++) {
            $sum += (int) $d[$i] * $weights2[$i];
        }
        $rem = $sum % 11;
        $dv2 = $rem < 2 ? 0 : 11 - $rem;
        return (int) $d[13] === $dv2;
    }
}
