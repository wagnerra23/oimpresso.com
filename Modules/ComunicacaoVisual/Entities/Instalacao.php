<?php

namespace Modules\ComunicacaoVisual\Entities;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Spatie\Activitylog\LogOptions;
use Modules\ComunicacaoVisual\Entities\Concerns\EscopoPorNegocioDaSessao;
use Spatie\Activitylog\Traits\LogsActivity;

/**
 * Instalacao — execução de instalação (fachada/equipe/comprovação) SPEC §12.1.
 *
 * Tabela execução com:
 * - equipe (JSON snapshot — promover quando ≥3 instalacoes/dia)
 * - foto pré/pós + assinatura cliente (LGPD opt-in obrigatório — anti-hook #7 charter)
 * - GPS coords (NR-35 comprovação trabalho em altura)
 * - nfse_emissao_id (trigger pós instalacao_aceita dispara NFSe US-COMVIS-008)
 * - comissao_calculada (Job CalcularComissaoOsJob lê snapshot)
 *
 * Multi-tenant Tier 0 ([ADR 0093](memory/decisions/0093-multi-tenant-isolation-tier-0.md)):
 * global scope obrigatório.
 *
 * @property int         $id
 * @property int         $business_id
 * @property int|null    $ordem_id
 * @property int|null    $os_id      FK comvis_os (agenda da instalação — UC-FLX-21)
 * @property int|null    $catalogo_id
 * @property array|null  $equipe_user_ids_json
 * @property \Carbon\Carbon|null $data_agendada
 * @property \Carbon\Carbon|null $data_fim     fim da janela agendada (início = data_agendada)
 * @property string|null $veiculo      placa/apelido (sem cadastro de frota)
 * @property \Carbon\Carbon|null $data_realizada
 * @property array|null  $endereco_json
 * @property string|null $foto_pre_url
 * @property string|null $foto_pos_url
 * @property string|null $assinatura_cliente_url
 * @property string|null $lat_lng_inicio
 * @property string|null $lat_lng_fim
 * @property int|null    $nfse_emissao_id
 * @property float|null  $comissao_calculada
 * @property \Illuminate\Support\Carbon|null $chegada_em
 * @property \Illuminate\Support\Carbon|null $saida_em
 * @property int|null    $minutos_no_local
 * @property list<string>|null $exige_json  altura, eletrica ou risco
 * @property array<int, array{em: string, por: int|null}>|null $conferencia_json  segurança e carga conferidas nesta ida, pelo id da pendência
 * @property string      $ida      instalacao, garantia, manutencao ou retirada
 * @property int|null    $parceiro_id     terceirizado que faz esta instalação
 * @property string|null $parceiro_valor
 * @property \Illuminate\Support\Carbon|null $parceiro_pago_em
 * @property int|null    $parceiro_transacao_id  despesa lançada no Financeiro
 * @property int|null    $responsavel_id
 * @property int|null    $filial_id
 * @property string      $status   agendada|em_execucao|concluida|cancelada|aguardando_reagendamento
 *
 * @see memory/requisitos/ComunicacaoVisual/SPEC.md §12.1 US-COMVIS-007
 */
class Instalacao extends Model
{
    use EscopoPorNegocioDaSessao; // ADR 0093 — escopo automático por business (Tier 0)
    use SoftDeletes;
    use LogsActivity;

    /**
     * Audit trail Spatie ActivityLog (Wave 26 D7 LGPD compliance).
     * Whitelist exclui equipe_user_ids_json (PII operadores), endereco_json (cliente),
     * assinatura_cliente_url e foto_*_url (mídia PII). Apenas status + datas + comissão.
     * AuditTrailIntegrityTest reforça whitelist.
     */
    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['status', 'data_agendada', 'data_fim', 'veiculo', 'equipe_user_ids_json', 'data_realizada', 'nfse_emissao_id', 'comissao_calculada', 'responsavel_id', 'filial_id'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('comvis.instalacao');
    }

    protected $table = 'cv_instalacoes';

    protected $fillable = [
        'business_id',
        'ordem_id',
        'os_id',
        'catalogo_id',
        'equipe_user_ids_json',
        'parceiro_id',
        'parceiro_valor',
        'responsavel_id',
        'filial_id',
        'veiculo',
        'data_agendada',
        'data_fim',
        'data_realizada',
        'endereco_json',
        'foto_pre_url',
        'foto_pos_url',
        'assinatura_cliente_url',
        'lat_lng_inicio',
        'lat_lng_fim',
        'nfse_emissao_id',
        'comissao_calculada',
        'status',
        'observacoes',
        'chegada_em', 'saida_em', 'minutos_no_local', 'exige_json', 'conferencia_json', 'ida', // US-COMVIS-064
    ];

    protected $casts = [
        'business_id'          => 'integer',
        'ordem_id'             => 'integer',
        'os_id'                => 'integer',
        'catalogo_id'          => 'integer',
        'nfse_emissao_id'      => 'integer',
        'equipe_user_ids_json' => 'array',
        'endereco_json'        => 'array',
        'data_agendada'        => 'datetime',
        'data_fim'             => 'datetime',
        'data_realizada'       => 'datetime',
        'comissao_calculada'   => 'decimal:2',
        'chegada_em'           => 'datetime',
        'saida_em'             => 'datetime',
        'minutos_no_local'     => 'integer',
        'parceiro_id'          => 'integer',
        'parceiro_valor'       => 'decimal:2',
        'parceiro_pago_em'     => 'datetime',
        'responsavel_id'       => 'integer',
        'filial_id'            => 'integer',
        'exige_json'           => 'array',
        'conferencia_json'     => 'array',
    ];

    /** Só a MudancaDaInstalacao grava este status; quem lê usa a constante. */
    public const A_REMARCAR = 'aguardando_reagendamento';

    public const STATUSES = [
        'agendada',
        'em_execucao',
        'concluida',
        'cancelada',
        self::A_REMARCAR,
    ];

    // ------------------------------------------------------------------
    // Global scope multi-tenant Tier 0 (ADR 0093)
    // ------------------------------------------------------------------

    protected static function booted(): void
    {
        // O filtro por empresa vem da trait EscopoPorNegocioDaSessao (mesmo comportamento do
        // escopo que vivia aqui: business_id da sessão, sem filtro quando não há sessão).
        static::creating(function (Instalacao $row) {
            if ($row->business_id === null) {
                $row->business_id = session('user.business_id') ?? session('business.id')
                    ?? throw new \LogicException('Comunicação Visual: sem business_id para criar '.$row::class.' (sem sessão). Passe o business_id explícito.');
            }
        });
    }

    // ------------------------------------------------------------------
    // Relations
    // ------------------------------------------------------------------

    public function ordem(): BelongsTo
    {
        return $this->belongsTo(OrdemProducao::class, 'ordem_id');
    }

    /** OS viva da CV (comvis_os) — a agenda da instalação nasce por ela (UC-FLX-21). */
    public function os(): BelongsTo
    {
        return $this->belongsTo(Os::class, 'os_id');
    }

    public function catalogo(): BelongsTo
    {
        return $this->belongsTo(InstalacaoCatalogo::class, 'catalogo_id');
    }

    // ------------------------------------------------------------------
    // Scopes
    // ------------------------------------------------------------------

    public function scopeAgendadas(Builder $query): Builder
    {
        return $query->where('cv_instalacoes.status', 'agendada');
    }

    public function scopePendentes(Builder $query): Builder
    {
        return $query->whereIn('cv_instalacoes.status', ['agendada', 'aguardando_reagendamento']);
    }
}
