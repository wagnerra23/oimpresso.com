<?php

namespace Modules\Financeiro\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Modules\Financeiro\Models\Concerns\BusinessScope;
use Spatie\Activitylog\LogOptions;
use Spatie\Activitylog\Traits\LogsActivity;

class PlanoConta extends Model
{
    use HasFactory, SoftDeletes, BusinessScope, LogsActivity;

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->logOnly(['nome', 'codigo', 'tipo', 'aceita_lancamento'])
            ->logOnlyDirty()
            ->dontSubmitEmptyLogs()
            ->useLogName('financeiro.plano_conta');
    }

    protected $table = 'fin_planos_conta';

    protected $fillable = [
        'business_id', 'codigo', 'nome', 'tipo', 'nivel',
        'parent_id', 'natureza', 'dre_linha', 'classe_custo', 'aceita_lancamento', 'protegido', 'ativo',
    ];

    /** `classe_custo` do custeio RKW (US-FIN-070). NULL = fora do custeio até alguém classificar. */
    public const CLASSES_CUSTO = ['fixa', 'variavel'];

    /**
     * Linhas da DRE aceitas em `dre_linha` (de-para explícito; NULL = segue o prefixo
     * do código). `fora` = a conta não entra na DRE. Consumido por DreService.
     */
    public const DRE_LINHAS = ['receita_bruta', 'deducoes', 'custos', 'despesas', 'fora'];

    /** Tipos de conta que servem a cada lado do título. Patrimônio fica de fora: é encerramento, não título corrente. */
    public const TIPOS_POR_LADO = ['receber' => ['receita', 'ativo'], 'pagar' => ['despesa', 'custo', 'passivo']];

    public function serveParaTitulo(string $lado): bool
    {
        return in_array($this->tipo, self::TIPOS_POR_LADO[$lado] ?? [], true);
    }

    /**
     * Por que esta conta não pode entrar no título; null = pode. A conta que o título já tem passa: a devolução a pagar
     * nasce numa conta de dedução, que é de receita, e continua podendo ser paga.
     */
    public function recusaPara(Titulo $titulo): ?string
    {
        if ((int) $titulo->plano_conta_id === (int) $this->id) {
            return null;
        }
        if (! $this->ativo || ! $this->aceita_lancamento) {
            return "A conta \"{$this->codigo} {$this->nome}\" está inativa ou é um grupo, e não recebe lançamento.";
        }

        return $this->serveParaTitulo((string) $titulo->tipo) ? null
            : "A conta \"{$this->codigo} {$this->nome}\" é de {$this->tipo} e não serve para lançamento a {$titulo->tipo}.";
    }

    protected $casts = [
        'aceita_lancamento' => 'boolean',
        'protegido' => 'boolean',
        'ativo' => 'boolean',
    ];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(PlanoConta::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(PlanoConta::class, 'parent_id');
    }

    public function titulos(): HasMany
    {
        return $this->hasMany(Titulo::class, 'plano_conta_id');
    }

    /**
     * Bloqueia delete em conta protegida (TECH-0002).
     */
    public function delete()
    {
        if ($this->protegido) {
            throw new \DomainException(
                "Conta '{$this->codigo} {$this->nome}' é protegida e não pode ser removida. Inative em vez disso."
            );
        }

        if ($this->titulos()->exists()) {
            throw new \DomainException(
                "Conta '{$this->codigo}' tem títulos vinculados. Inative em vez disso."
            );
        }

        return parent::delete();
    }
}
