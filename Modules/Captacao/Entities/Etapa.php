<?php

namespace Modules\Captacao\Entities;

use App\Concerns\HasBusinessScope;
use App\Contact;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Etapa do cronograma do projeto (captacao_projeto_etapas · ADR 0470). O responsável é um contato
 * do núcleo, como o líder do projeto: não precisa ser usuário do sistema. Concluir grava a data;
 * reabrir limpa. A ordem é por projeto. Escopo por empresa (ADR 0093).
 *
 * @property int $id
 * @property int $business_id
 * @property int $projeto_id
 * @property string $titulo
 * @property int|null $responsavel_contact_id
 * @property \Illuminate\Support\Carbon|null $prazo
 * @property \Illuminate\Support\Carbon|null $concluida_em
 * @property int $ordem
 * @property int|null $created_by
 * @property-read Projeto $projeto
 * @property-read \App\Contact|null $responsavel
 */
class Etapa extends Model
{
    use HasBusinessScope;

    protected $table = 'captacao_projeto_etapas';

    protected $fillable = ['business_id', 'projeto_id', 'titulo', 'responsavel_contact_id', 'prazo', 'concluida_em', 'ordem', 'created_by'];

    protected $casts = [
        'prazo' => 'date',
        'concluida_em' => 'date',
        'ordem' => 'integer',
    ];

    public function projeto(): BelongsTo
    {
        return $this->belongsTo(Projeto::class, 'projeto_id');
    }

    public function responsavel(): BelongsTo
    {
        return $this->belongsTo(Contact::class, 'responsavel_contact_id');
    }
}