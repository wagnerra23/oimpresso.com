<?php

namespace Modules\Captacao\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Fonte de recurso da empresa (captacao_fontes): edital, lei de incentivo, emenda parlamentar, convênio SUS, fundo, doação,
 * parceria ou voluntariado (ADR 0452 D4). Escopo por empresa (ADR 0093).
 *
 * @property int $id
 * @property int $business_id
 * @property string $tipo
 * @property string $nome
 * @property string|null $orgao
 * @property string|null $numero_edital
 * @property \Illuminate\Support\Carbon|null $inscricao_ate
 * @property string|null $observacao
 * @property bool $ativa
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Projeto> $projetos
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Aporte> $aportes
 * @property-read \Illuminate\Database\Eloquent\Collection<int, Emenda> $emendas
 */
class Fonte extends Model
{
    use HasBusinessScope;

    public const TIPOS = ['edital', 'lei_incentivo', 'emenda_parlamentar', 'convenio_sus', 'fundo', 'doacao_pj', 'doacao_pf', 'parceria', 'voluntariado', 'chamamento_mrosc', 'outro'];

    protected $table = 'captacao_fontes';

    protected $fillable = ['business_id', 'tipo', 'nome', 'orgao', 'numero_edital', 'inscricao_ate', 'observacao', 'ativa'];

    protected $casts = ['inscricao_ate' => 'date', 'ativa' => 'boolean'];

    /** Projetos que concorrem a esta fonte (US-CAPT-008). */
    public function projetos(): HasMany
    {
        return $this->hasMany(Projeto::class, 'fonte_id');
    }

    /** Recursos que entraram por esta fonte (US-CAPT-003). */
    public function aportes(): HasMany
    {
        return $this->hasMany(Aporte::class, 'fonte_id');
    }

    /** Emendas parlamentares ligadas a esta fonte (US-CAPT-006). */
    public function emendas(): HasMany
    {
        return $this->hasMany(Emenda::class, 'fonte_id');
    }
}