<?php

namespace Modules\Financeiro\Models;

use App\Account;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Financeiro\Models\Concerns\BusinessScope;
use Modules\PaymentGateway\Models\PaymentGatewayCredential;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Complemento 1-1 da `App\Account` (core UltimatePOS).
 *
 * Larissa cadastra a conta no admin POS; quando precisa emitir boleto, vem
 * aqui preencher carteira/convênio/cedente/beneficiário. Sem duplicar dados
 * já em `accounts` (nome via $this->account->name; saldo via account_transactions).
 *
 * Decisão: ADR ARQ-0001 + ADR TECH-0003 (complemento 1-1, fork eduardokum).
 */
class ContaBancaria extends Model
{
    use HasFactory, SoftDeletes, BusinessScope, LogsActivity;

    protected $table = 'fin_contas_bancarias';

    /** Conta sem dados de boleto (ou caixa): existe para receber e pagar, não emite cobrança. */
    public const BANCO_NAO_INFORMADO = '000';

    protected $fillable = [
        'business_id', 'account_id', 'banco_codigo',
        'agencia', 'agencia_dv', 'conta_dv',
        'carteira', 'convenio', 'codigo_cedente', 'variacao_carteira',
        'beneficiario_documento', 'beneficiario_razao_social',
        'beneficiario_logradouro', 'beneficiario_bairro',
        'beneficiario_cidade', 'beneficiario_uf', 'beneficiario_cep',
        'certificado_path', 'certificado_password_encrypted',
        'ativo_para_boleto', 'metadata',
        'saldo_cached', 'saldo_atualizado_em', 'tipo_conta',
        // Legacy migration (ADR 0118) — preenchidos pelo importer Python /
        // Modules/MigrationFactory futuro. Null em contas cadastradas nativas.
        'legacy_source', 'legacy_id', 'legacy_imported_at',
    ];

    protected $casts = [
        'ativo_para_boleto'   => 'boolean',
        'metadata'            => 'array',
        'saldo_cached'        => 'float',
        'saldo_atualizado_em' => 'datetime',
        'legacy_imported_at'  => 'datetime',
    ];

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly([
                'banco_codigo', 'agencia', 'carteira', 'convenio',
                'codigo_cedente', 'beneficiario_documento', 'ativo_para_boleto',
            ])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('financeiro.conta_bancaria');
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'account_id');
    }

    public function baixas(): HasMany
    {
        return $this->hasMany(TituloBaixa::class, 'conta_bancaria_id');
    }

    /**
     * A baixa, o extrato e a conciliação listam `fin_contas_bancarias`, não `accounts`. Sem esta linha a conta
     * recém-criada não aparece em "Conta que recebeu". Não mexe em conta que já tem a linha (ativa ou excluída).
     */
    public static function garantirDaConta(Account $conta): void
    {
        if (static::withTrashed()->where('account_id', $conta->id)->exists()) {
            return;
        }

        static::create([
            'business_id' => $conta->business_id,
            'account_id' => $conta->id,
            'banco_codigo' => self::BANCO_NAO_INFORMADO,
            'agencia' => '0000',
            'carteira' => '00',
            'beneficiario_documento' => 'Não informado',
            'beneficiario_razao_social' => mb_substr((string) $conta->name, 0, 150),
            'ativo_para_boleto' => false,
        ]);
    }

    /** Alguém preencheu os dados do boleto? A linha criada só para receber não conta. A do caixa segue como está. */
    public function temDadosDeBoleto(): bool
    {
        return $this->banco_codigo !== self::BANCO_NAO_INFORMADO || $this->tipo_conta === 'caixa';
    }

    /**
     * Conta "padrão" para emitir cobrança: a primeira conta do business (menor id) que tem
     * credencial de gateway ligada. Não existe coluna de padrão — esta é a regra que a emissão
     * pela venda (SellController::emitirCobranca) já usava e que o app (tela 15) reusa.
     * business_id explícito: a API do app não tem sessão, e o BusinessScope depende dela.
     */
    public static function padraoParaCobranca(int $businessId): ?self
    {
        return static::query()
            ->where('business_id', $businessId)
            ->whereNull('deleted_at')
            ->whereNotNull('payment_gateway_credential_id')
            ->orderBy('id')
            ->first();
    }

    /**
     * Conta que emite o boleto de um título, em qualquer banco (2026-12-09).
     *
     * Antes o "Gerar boleto" e a reemissão buscavam só conta do Banco Inter (`banco_codigo = 077`),
     * e uma empresa com Banco do Brasil (driver `bb_api`/`bb_cnab`) recebia "sem conta Inter". Agora:
     *   1. a primeira conta ativa para boleto (menor id) que tem credencial de gateway ligada;
     *   2. sem nenhuma ligada, a primeira conta ativa para boleto — o `PaymentGatewayService::for()`
     *      devolve a mensagem de credencial ausente, como antes.
     * O banco e o driver saem da credencial da conta, nunca de um código fixo.
     * business_id explícito: roda também sem sessão (serviço de reemissão).
     */
    public static function paraBoleto(int $businessId): ?self
    {
        $contas = static::query()
            // SUPERADMIN: só o escopo de sessão sai; o business_id explícito filtra (Tier 0).
            ->withoutGlobalScope(\Modules\Financeiro\Models\Concerns\BusinessScopeImpl::class)
            ->where('business_id', $businessId)
            ->where('ativo_para_boleto', true)
            ->orderBy('id')
            ->get();

        return $contas->first(fn (self $c) => $c->credencialGateway() !== null) ?? $contas->first();
    }

    /**
     * Credencial do PaymentGateway ligada a esta conta (onda 4 da saída de
     * `rb_boleto_credentials`, 2026-11-24). Mesma regra do `OnCobrancaPagaCreateFinanceiroTitulo`:
     *   1. `payment_gateway_credentials.conta_bancaria_id` = `account_id` (wizard do PG);
     *   2. `fin_contas_bancarias.payment_gateway_credential_id` (vínculo antigo, no sentido inverso).
     * Só credencial ativa e sempre no business_id da conta. O `config_json` sai decifrado pelo cast.
     *
     * @param  string|list<string>|null  $gatewayKeys
     */
    public function credencialGateway(string|array|null $gatewayKeys = null): ?PaymentGatewayCredential
    {
        $keys = $gatewayKeys === null ? null : (array) $gatewayKeys;
        // SUPERADMIN: roda em job sem sessão; o business_id da própria conta filtra a busca.
        $base = fn () => PaymentGatewayCredential::query()
            ->withoutGlobalScopes()
            ->where('business_id', $this->business_id)
            ->where('ativo', true)
            ->when($keys !== null, fn ($q) => $q->whereIn('gateway_key', $keys));

        if ($this->account_id) {
            $credencial = $base()
                ->where('conta_bancaria_id', $this->account_id)
                ->orderByRaw("CASE WHEN ambiente = 'production' THEN 0 ELSE 1 END")
                ->orderByDesc('id')
                ->first();
            if ($credencial !== null) {
                return $credencial;
            }
        }

        $legado = $this->getAttribute('payment_gateway_credential_id');

        return $legado ? $base()->where('id', $legado)->first() : null;
    }

    /**
     * Contas com credencial ativa do PaymentGateway, pela mesma regra de `credencialGateway()`.
     *
     * @param  list<string>  $gatewayKeys
     */
    public function scopeComCredencialGateway(Builder $query, array $gatewayKeys): Builder
    {
        $credencial = fn (string $ligacao) => function ($sub) use ($gatewayKeys, $ligacao) {
            $sub->selectRaw('1')
                ->from('payment_gateway_credentials as pgc')
                ->whereColumn('pgc.business_id', 'fin_contas_bancarias.business_id')
                ->whereColumn(...($ligacao === 'conta'
                    ? ['pgc.conta_bancaria_id', 'fin_contas_bancarias.account_id']
                    : ['pgc.id', 'fin_contas_bancarias.payment_gateway_credential_id']))
                ->whereIn('pgc.gateway_key', $gatewayKeys)
                ->where('pgc.ativo', true);
        };

        return $query->where(fn ($w) => $w->whereExists($credencial('conta'))->orWhereExists($credencial('legado')));
    }

    public function getBancoNomeAttribute(): string
    {
        return match ($this->banco_codigo) {
            '077'  => 'Banco Inter',
            '336'  => 'C6 Bank',
            '274'  => 'Asaas',
            '001'  => 'Banco do Brasil',
            '033'  => 'Santander',
            '104'  => 'Caixa Econômica',
            '341'  => 'Itaú',
            '237'  => 'Bradesco',
            default => 'Banco ' . $this->banco_codigo,
        };
    }

    public function getSaldoFormatadoAttribute(): ?string
    {
        if ($this->saldo_cached === null) {
            return null;
        }
        return 'R$ ' . number_format($this->saldo_cached, 2, ',', '.');
    }

    /**
     * Atalhos pra evitar acessar account em todo getter.
     */
    public function getNomeAttribute(): string
    {
        return $this->account?->name ?? '(conta sem account vinculada)';
    }

    public function getNumeroContaAttribute(): ?string
    {
        return $this->account?->account_number;
    }
}
