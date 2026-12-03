<?php

namespace Modules\Captacao\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Documento que o edital exige do projeto (captacao_projeto_exigencias · ADR 0470): a linha do
 * checklist. O arquivo, quando enviado, mora no Modules/Arquivos (`arquivo_id`), como o
 * comprovante da prestação de contas. Atendida = tem data em `atendida_em`. Escopo por empresa.
 *
 * @property int $id
 * @property int $business_id
 * @property int $projeto_id
 * @property string $descricao
 * @property bool $obrigatoria
 * @property int|null $arquivo_id
 * @property \Illuminate\Support\Carbon|null $atendida_em
 * @property int|null $created_by
 * @property-read Projeto $projeto
 */
class Exigencia extends Model
{
    use HasBusinessScope;

    protected $table = 'captacao_projeto_exigencias';

    protected $fillable = ['business_id', 'projeto_id', 'descricao', 'obrigatoria', 'arquivo_id', 'atendida_em', 'created_by'];

    protected $casts = [
        'obrigatoria' => 'boolean',
        'atendida_em' => 'datetime',
    ];

    public function projeto(): BelongsTo
    {
        return $this->belongsTo(Projeto::class, 'projeto_id');
    }
}