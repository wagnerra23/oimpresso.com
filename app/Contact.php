<?php

namespace App;

use DB;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class Contact extends Authenticatable
{
    use Notifiable;
    use SoftDeletes;
    use LogsActivity;

    /**
     * Activity log config — auditoria de cliente/fornecedor com cuidado especial PII LGPD.
     *
     * CRITICO: tax_number (CPF/CNPJ) NAO entra no logOnly. PII LGPD nao deve
     * aparecer em activity_log.properties por design (ADR 0127 §F1, regras-time.md).
     *
     * Pest test PII redact em tests/Feature/Auditoria/ContactPiiLogsActivityTest
     * faz assert regex de CPF/CNPJ contra dump JSON pra garantir.
     *
     * Refs: ADR 0127 (Modules/Auditoria UI + undo) US-AUDIT-003
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([
                'name',
                'email',
                'mobile',
                'contact_type',
                'customer_group_id',
                // Condição comercial e situação: mudam quanto e como o cliente compra.
                'type',
                'credit_limit',
                'pay_term_number',
                'pay_term_type',
                'contact_status',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('crm.contact');
    }

    /**
     * The attributes that aren't mass assignable.
     *
     * @var array
     */
    protected $guarded = ['id'];

    /** Papéis de cliente e fornecedor que cada `type` do UPOS representa (ADR 0188). */
    private const PAPEIS_DO_TIPO = [
        'customer' => ['is_customer' => 1, 'is_supplier' => 0],
        'supplier' => ['is_customer' => 0, 'is_supplier' => 1],
        'both' => ['is_customer' => 1, 'is_supplier' => 1],
    ];

    private const FLAGS_DE_PAPEL = ['is_customer', 'is_supplier', 'is_employee', 'is_representative', 'is_other'];

    private static ?bool $temFlagsDePapel = null;

    /**
     * UC-CIDX-44 — `type` e os papéis andam juntos em qualquer caminho de cadastro.
     *
     * A busca da compra e da venda lê `type` (scopeOnlySuppliers / scopeOnlyCustomers); as abas
     * da tela de Clientes leem `is_customer` / `is_supplier` (PessoaEscopo::papel). Só o rascunho
     * da tela nova e o app gravavam os dois. O cadastro rápido da compra e da venda
     * (ContactController::store), a edição antiga (ContactController::update), a API do
     * Connector, o WooCommerce e a importação de vendas gravavam só `type`: o fornecedor
     * aparecia na compra e sumia da aba Fornecedores, e trocar o tipo na edição antiga deixava a
     * aba no papel velho.
     *
     * Ao criar sem nenhum papel marcado, os papéis saem do `type`. Ao trocar o `type` sem mexer
     * nos papéis de cliente/fornecedor no mesmo salvamento, eles acompanham. Quem grava os
     * papéis de propósito (rascunho, Papéis, app) não é tocado. `lead` e outros tipos ficam
     * como estão; funcionário, representante e outros nunca são alterados aqui.
     */
    protected static function booted(): void
    {
        static::creating(function (Contact $contact): void {
            $papeis = self::PAPEIS_DO_TIPO[(string) $contact->type] ?? null;
            if ($papeis === null || ! self::temFlagsDePapel()) {
                return;
            }
            foreach (self::FLAGS_DE_PAPEL as $flag) {
                if (! empty($contact->getAttribute($flag))) {
                    return;
                }
            }
            foreach ($papeis as $flag => $valor) {
                $contact->setAttribute($flag, $valor);
            }
        });

        static::updating(function (Contact $contact): void {
            if (! $contact->isDirty('type') || $contact->isDirty(['is_customer', 'is_supplier'])) {
                return;
            }
            $papeis = self::PAPEIS_DO_TIPO[(string) $contact->type] ?? null;
            if ($papeis === null || ! self::temFlagsDePapel()) {
                return;
            }
            foreach ($papeis as $flag => $valor) {
                $contact->setAttribute($flag, $valor);
            }
        });
    }

    private static function temFlagsDePapel(): bool
    {
        return self::$temFlagsDePapel ??= \Illuminate\Support\Facades\Schema::hasColumn('contacts', 'is_customer');
    }

    /**
     * The attributes that should be cast to native types.
     *
     * @var array
     */
    protected $casts = [
        'shipping_custom_field_details' => 'array',
        // LGPD consent (US-LGPD — migration 2026_05_12_060001)
        'whatsapp_consent' => 'bool',
        'email_consent' => 'bool',
        'consent_updated_at' => 'datetime',
        // Campos BR restaurados — migration 2026_05_21_140000 (regressão UPOS 6.7).
        // Em v3.7 eram integer default 1; modernizamos pra boolean.
        // Cast cobre legado: int 1/0 → bool true/false transparente.
        'consumidor_final' => 'bool',
        'contribuinte' => 'bool',
        'indicador_ie' => 'integer',
        // ADR 0179 Wave B/C — Cliente drawer 760px. Campos JSON + bool + date
        // adicionados pela migration 2026_05_22_000000_extend_contacts_for_cliente_drawer.
        'tags' => 'array',
        'favorito_users' => 'array',
        'vip' => 'bool',
        'nascimento' => 'date',
        // ADR 0197 Bucket A — extend contacts pra absorver PESSOAS legacy.
        // Migration 2026_05_27_120000_extend_contacts_bucket_a_legacy_absorption.
        'bloqueado' => 'bool',
        'cobrar_custo_boleto' => 'bool',
        'limite_desconto_percentual' => 'decimal:2',
        'boleto_desconto_pontualidade_pct' => 'decimal:2',
        'fatura_previsao' => 'date',
        'prioridade_producao' => 'integer',
        'iss_retido' => 'integer',
        // ADR 0199 Bucket B (Opção B JSON catch-all) — pivot tabela satélite
        // para col JSON em contacts. Migration 2026_05_27_140000_contacts_bucket_b_legacy_raw_json.
        // Importer canônico persiste PII-redacted dump Delphi como JSON aqui.
        // Chaves canônicas esperadas: codigo_raw, data_cadastro, dt_alteracao,
        // usuario_cadastro, usuario_alteracao, emails_extras, observacoes,
        // campos_custom_cliente, raw_dump_pessoas_row.
        'legacy_raw' => 'array',
        // ADR 0200 — canon sync bidirecional Delphi ↔ oimpresso (Wagner 2024-11).
        // Pareada com 11 outras tabelas (brands/products/users/etc).
        // BaseApiController::syncData usa officeimpresso_dt_alteracao em conflict
        // detection (linha 67-73). Migration 2026_05_27_160000_contacts_consolidate_officeimpresso_sync_canon.
        'officeimpresso_dt_alteracao' => 'datetime',
    ];

    /**
     * ADR 0199 — Storytelling accessor "cliente desde 2003".
     *
     * Lê data de cadastro original Delphi do JSON catch-all em legacy_raw.
     * Retorna null se contact não foi migrado de legacy (legacy_raw IS NULL)
     * ou se a chave data_cadastro não está presente.
     *
     * Use em UI: {{ $contact->cliente_desde ?? 'data não disponível' }}
     */
    public function getClienteDesdeAttribute(): ?string
    {
        return data_get($this->legacy_raw, 'data_cadastro');
    }

    /**
     * ADR 0197 Bucket A — Pai da rede (matriz/filial). Self-FK.
     *
     * 1 contact pode ter N filhos (parent_contact_id apontando pra ele).
     * Importer Vargas 2-pass resolve via legacy_id; orfaos viram NULL.
     */
    public function parentContact()
    {
        return $this->belongsTo(self::class, 'parent_contact_id');
    }

    public function childContacts()
    {
        return $this->hasMany(self::class, 'parent_contact_id');
    }

    /**
     * ADR 0197 Bucket A — Representante responsavel pelo cliente (comissao Sells).
     *
     * Aponta pra OUTRO contacts row com is_representative=1. Type-check
     * em app layer (nao via DB constraint).
     */
    public function salesRep()
    {
        return $this->belongsTo(self::class, 'sales_rep_contact_id');
    }

    public function customersAsRep()
    {
        return $this->hasMany(self::class, 'sales_rep_contact_id');
    }

    /**
     * US-CRM-078 — múltiplos endereços do contato (matriz/filial/casa/obra).
     *
     * O endereço inline de `contacts` (zip_code/address_line_1/...) permanece
     * como o "principal" (compat UPOS/NFe/Sells) e é espelhado no endereço
     * `is_default = true`. `addresses` é o catálogo completo; o seletor de
     * entrega na venda (Sells) escolhe dele ou digita um avulso ("Outro").
     *
     * @see app/ContactAddress.php
     * @see memory/requisitos/Cliente/SPEC.md §US-CRM-078
     */
    public function addresses()
    {
        return $this->hasMany(ContactAddress::class, 'contact_id');
    }

    /** Endereço marcado como principal/cobrança (espelha os campos inline). */
    public function defaultAddress()
    {
        return $this->hasOne(ContactAddress::class, 'contact_id')->where('is_default', true);
    }

    /** Endereço default de entrega (pré-seleção do shipping_address na venda). */
    public function shippingAddress()
    {
        return $this->hasOne(ContactAddress::class, 'contact_id')->where('is_shipping', true);
    }

    /**
     * LGPD — Pode receber notificação WhatsApp?
     *
     * Semântica conservadora (back-compat ROTA LIVRE biz=4):
     *   - NULL  = consent não definido (legacy pre-coluna) → PERMITE
     *   - TRUE  = cliente autorizou explicitamente         → PERMITE
     *   - FALSE = cliente recusou explicitamente           → BLOQUEIA
     *
     * Opt-in gradual via UI admin de privacidade (US futura). Clientes
     * existentes não param de receber notificação ao subir a migration.
     */
    public function canReceiveWhatsappNotification(): bool
    {
        return $this->whatsapp_consent !== false;
    }

    /**
     * LGPD — Pode receber notificação por email?
     *
     * Mesma semântica de `canReceiveWhatsappNotification()`: NULL ou TRUE
     * permitem; apenas FALSE explícito bloqueia.
     */
    public function canReceiveEmailNotification(): bool
    {
        return $this->email_consent !== false;
    }

    /** O que o cliente aceita receber, para a aba Contato da ficha: tudo, sem_whatsapp, sem_email ou nada. */
    public function oQueRecebe(): string
    {
        return match ([$this->canReceiveWhatsappNotification(), $this->canReceiveEmailNotification()]) {
            [true, true] => 'tudo',
            [false, true] => 'sem_whatsapp',
            [true, false] => 'sem_email',
            [false, false] => 'nada',
        };
    }

    /** O cadastro padrão nasce em inglês ("Walk-In Customer"); quem não o renomeou lê em português (UC-V478). O cadastro não muda. */
    public static function nomeNaTela(?string $nome): ?string
    {
        return $nome !== null && strcasecmp(trim($nome), 'Walk-In Customer') === 0 ? 'Consumidor final' : $nome;
    }

    /**
     * Get the business that owns the user.
     */
    public function business()
    {
        return $this->belongsTo(\App\Business::class);
    }

    public function scopeActive($query)
    {
        return $query->where('contacts.contact_status', 'active');
    }

    /**
     * Filters only own created suppliers or has access to the supplier
     */
    public function scopeOnlySuppliers($query)
    {
        if (auth()->check() && ! auth()->user()->can('supplier.view') && ! auth()->user()->can('supplier.view_own')) {
            abort(403, 'Unauthorized action.');
        }

        $query->whereIn('contacts.type', ['supplier', 'both']);

        if (auth()->check() && ! auth()->user()->can('supplier.view') && auth()->user()->can('supplier.view_own')) {
            $query->leftjoin('user_contact_access AS ucas', 'contacts.id', 'ucas.contact_id');
            $query->where(function ($q) {
                $user_id = auth()->user()->id;
                $q->where('contacts.created_by', $user_id)
                    ->orWhere('ucas.user_id', $user_id);
            });
        }

        return $query;
    }

    /**
     * Filters only own created customers or has access to the customer
     */
    public function scopeOnlyCustomers($query)
    {
        //Commented because of issue in woocommerce sync
        // if (auth()->check() && !auth()->user()->can('customer.view') && !auth()->user()->can('customer.view_own')) {
        //     abort(403, 'Unauthorized action.');
        // }

        $query->whereIn('contacts.type', ['customer', 'both']);

        if (auth()->check() && ! auth()->user()->can('customer.view') && auth()->user()->can('customer.view_own')) {
            $query->leftjoin('user_contact_access AS ucas', 'contacts.id', 'ucas.contact_id');
            $query->where(function ($q) {
                $user_id = auth()->user()->id;
                $q->where('contacts.created_by', $user_id)
                    ->orWhere('ucas.user_id', $user_id);
            });
        }

        return $query;
    }

    /**
     * Filters only own created contact or has access to the contact
     */
    public function scopeOnlyOwnContact($query)
    {
        $query->leftjoin('user_contact_access AS ucas', 'contacts.id', 'ucas.contact_id');
        $query->where(function ($q) {
            $user_id = auth()->user()->id;
            $q->where('contacts.created_by', $user_id)
                ->orWhere('ucas.user_id', $user_id);
        });

        return $query;
    }

    /**
     * Get all of the contacts's notes & documents.
     */
    public function documentsAndnote()
    {
        return $this->morphMany(\App\DocumentAndNote::class, 'notable');
    }

    /**
     * Return list of contact dropdown for a business
     *
     * @param $business_id int
     * @param $exclude_default = false (boolean)
     * @param $prepend_none = true (boolean)
     * @return array users
     */
    public static function contactDropdown($business_id, $exclude_default = false, $prepend_none = true, $append_id = true)
    {
        $query = Contact::where('business_id', $business_id)
                    ->where('type', '!=', 'lead')
                    ->active();

        if ($exclude_default) {
            $query->where('is_default', 0);
        }

        if ($append_id) {
            $query->select(
                DB::raw("IF(contacts.contact_id IS NULL OR contacts.contact_id='', name, CONCAT(name, ' - ', COALESCE(supplier_business_name, ''), '(', contacts.contact_id, ')')) AS supplier"),
                'contacts.id'
                    );
        } else {
            $query->select(
                'contacts.id',
                DB::raw("IF (supplier_business_name IS not null, CONCAT(name, ' (', supplier_business_name, ')'), name) as supplier")
            );
        }

        if (auth()->check() && ! auth()->user()->can('supplier.view') && auth()->user()->can('supplier.view_own')) {
            $query->leftjoin('user_contact_access AS ucas', 'contacts.id', 'ucas.contact_id');
            $query->where(function ($q) {
                $user_id = auth()->user()->id;
                $q->where('contacts.created_by', $user_id)
                    ->orWhere('ucas.user_id', $user_id);
            });
        }

        $contacts = $query->pluck('supplier', 'contacts.id');

        //Prepend none
        if ($prepend_none) {
            $contacts = $contacts->prepend(__('lang_v1.none'), '');
        }

        return $contacts;
    }

    /**
     * Return list of suppliers dropdown for a business
     *
     * @param $business_id int
     * @param $prepend_none = true (boolean)
     * @return array users
     */
    public static function suppliersDropdown($business_id, $prepend_none = true, $append_id = true)
    {
        $all_contacts = Contact::where('contacts.business_id', $business_id)
                        ->whereIn('contacts.type', ['supplier', 'both'])
                        ->active();

        if ($append_id) {
            $all_contacts->select(
                DB::raw("IF(contacts.contact_id IS NULL OR contacts.contact_id='', name, CONCAT(contacts.name, ' - ', COALESCE(contacts.supplier_business_name, ''), '(', contacts.contact_id, ')')) AS supplier"),
                'contacts.id'
                    );
        } else {
            $all_contacts->select(
                'contacts.id',
                DB::raw("CONCAT(contacts.name, ' (', contacts.supplier_business_name, ')') as supplier")
                );
        }

        if (auth()->check() && ! auth()->user()->can('supplier.view') && auth()->user()->can('supplier.view_own')) {
            $all_contacts->onlyOwnContact();
        }

        $suppliers = $all_contacts->pluck('supplier', 'id');

        //Prepend none
        if ($prepend_none) {
            $suppliers = $suppliers->prepend(__('lang_v1.none'), '');
        }

        return $suppliers;
    }

    /**
     * Return list of customers dropdown for a business
     *
     * @param $business_id int
     * @param $prepend_none = true (boolean)
     * @return array users
     */
    public static function customersDropdown($business_id, $prepend_none = true, $append_id = true)
    {
        $all_contacts = Contact::where('contacts.business_id', $business_id)
                        ->whereIn('contacts.type', ['customer', 'both'])
                        ->active();

        if ($append_id) {
            $all_contacts->select(
                DB::raw("IF(contacts.contact_id IS NULL OR contacts.contact_id='', CONCAT( COALESCE(contacts.supplier_business_name, ''), ' - ', contacts.name), CONCAT(COALESCE(contacts.supplier_business_name, ''), ' - ', name, ' (', contacts.contact_id, ')')) AS customer"),
                'contacts.id'
                );
        } else {
            $all_contacts->select('contacts.id', DB::raw('contacts.name as customer'));
        }

        if (auth()->check() && ! auth()->user()->can('customer.view') && auth()->user()->can('customer.view_own')) {
            $all_contacts->onlyOwnContact();
        }

        $customers = $all_contacts->pluck('customer', 'id');

        //Prepend none
        if ($prepend_none) {
            $customers = $customers->prepend(__('lang_v1.none'), '');
        }

        return $customers;
    }

    /**
     * Return list of contact type.
     *
     * @param $prepend_all = false (boolean)
     * @return array
     */
    public static function typeDropdown($prepend_all = false)
    {
        $types = [];

        if ($prepend_all) {
            $types[''] = __('lang_v1.all');
        }

        $types['customer'] = __('report.customer');
        $types['supplier'] = __('report.supplier');
        $types['both'] = __('lang_v1.both_supplier_customer');

        return $types;
    }

    /**
     * Return list of contact type by permissions.
     *
     * @return array
     */
    public static function getContactTypes()
    {
        $types = [];
        if (auth()->check() && auth()->user()->can('supplier.create')) {
            $types['supplier'] = __('report.supplier');
        }
        if (auth()->check() && auth()->user()->can('customer.create')) {
            $types['customer'] = __('report.customer');
        }
        if (auth()->check() && auth()->user()->can('supplier.create') && auth()->user()->can('customer.create')) {
            $types['both'] = __('lang_v1.both_supplier_customer');
        }

        return $types;
    }

    /**
     * Endereço formatado em HTML (partes separadas por <br>), exibido com {!! !!} nas views.
     * Cada parte é dado digitado, então sai escapada; só o <br> é marcação.
     */
    public function getContactAddressAttribute()
    {
        $address_array = [];
        if (! empty($this->supplier_business_name)) {
            $address_array[] = e($this->supplier_business_name);
        }
        if (! empty($this->name)) {
            $address_array[] = ! empty($this->supplier_business_name) ? '<br>'.e($this->name) : e($this->name);
        }
        if (! empty($this->address_line_1)) {
            $address_array[] = '<br>'.e($this->address_line_1);
        }
        if (! empty($this->address_line_2)) {
            $address_array[] = '<br>'.e($this->address_line_2);
        }
        if (! empty($this->city)) {
            $address_array[] = '<br>'.e($this->city);
        }
        if (! empty($this->state)) {
            $address_array[] = e($this->state);
        }
        if (! empty($this->country)) {
            $address_array[] = e($this->country);
        }

        $address = '';
        if (! empty($address_array)) {
            $address = implode(', ', $address_array);
        }
        if (! empty($this->zip_code)) {
            $address .= ',<br>'.e($this->zip_code);
        }

        return $address;
    }

    public function getFullNameAttribute()
    {
        $name_array = [];
        if (! empty($this->prefix)) {
            $name_array[] = $this->prefix;
        }
        if (! empty($this->first_name)) {
            $name_array[] = $this->first_name;
        }
        if (! empty($this->middle_name)) {
            $name_array[] = $this->middle_name;
        }
        if (! empty($this->last_name)) {
            $name_array[] = $this->last_name;
        }

        return implode(' ', $name_array);
    }

    public function getFullNameWithBusinessAttribute()
    {
        $name_array = [];
        if (! empty($this->prefix)) {
            $name_array[] = $this->prefix;
        }
        if (! empty($this->first_name)) {
            $name_array[] = $this->first_name;
        }
        if (! empty($this->middle_name)) {
            $name_array[] = $this->middle_name;
        }
        if (! empty($this->last_name)) {
            $name_array[] = $this->last_name;
        }

        $full_name = implode(' ', $name_array);

        // Wagner 2026-05-27: Larissa @ Rota Livre cadastrou cliente "CLAUDIO MENDES"
        // com `first_name="CLAUDIO MENDES"` E `supplier_business_name="CLAUDIO MENDES"`
        // (mesmo valor). Recibo mostrava "CLAUDIO MENDES, CLAUDIO MENDES". Dedup:
        // se supplier_business_name === full_name (case-insensitive + trim),
        // retorna só 1. Comportamento normal preservado quando diferentes.
        if (! empty($this->supplier_business_name)) {
            $sb_norm = mb_strtolower(trim($this->supplier_business_name));
            $fn_norm = mb_strtolower(trim($full_name));
            if ($sb_norm === $fn_norm) {
                return $full_name;
            }
            return $this->supplier_business_name.', '.$full_name;
        }

        return $full_name;
    }

    public function getContactAddressArrayAttribute()
    {
        $address_array = [];
        if (! empty($this->address_line_1)) {
            $address_array[] = $this->address_line_1;
        }
        if (! empty($this->address_line_2)) {
            $address_array[] = $this->address_line_2;
        }
        if (! empty($this->city)) {
            $address_array[] = $this->city;
        }
        if (! empty($this->state)) {
            $address_array[] = $this->state;
        }
        if (! empty($this->country)) {
            $address_array[] = $this->country;
        }
        if (! empty($this->zip_code)) {
            $address_array[] = $this->zip_code;
        }

        return $address_array;
    }

    /**
     * All user who have access to this contact
     * Applied only when selected_contacts is true for a user in
     * users table
     */
    public function userHavingAccess()
    {
        return $this->belongsToMany(\App\User::class, 'user_contact_access');
    }
}
