<?php

namespace Modules\Captacao\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Despesa executada no projeto (captacao_comprovantes), base da prestação de contas. O arquivo
 * mora no Modules/Arquivos. Não se apaga: sai da lista com `removido_em` + motivo (ADR 0452 D4).
 *
 * MROSC (US-CAPT-004): a despesa aponta o item do plano de trabalho que executa, o número da nota
 * e o fornecedor em texto (CNPJ opcional, sem CPF — D8). As colunas são anuláveis no banco para
 * não invalidar linha antiga; quem exige é o lançamento ({@see \Modules\Captacao\Services\DespesasDoProjeto}).
 *
 * @property int $id
 * @property int $business_id
 * @property int $projeto_id
 * @property int|null $aporte_id
 * @property int|null $plano_item_id
 * @property string $descricao
 * @property string|null $rubrica
 * @property string|null $numero_nota
 * @property string|null $fornecedor
 * @property string|null $fornecedor_cnpj
 * @property string $valor
 * @property \Illuminate\Support\Carbon $pago_em
 * @property int|null $arquivo_id
 * @property \Illuminate\Support\Carbon|null $removido_em
 * @property string|null $removido_motivo
 * @property int|null $removido_por
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read Projeto $projeto
 * @property-read PlanoItem|null $planoItem
 * @property-read Aporte|null $aporte
 */
class Comprovante extends Model
{
    use HasBusinessScope;

    protected $table = 'captacao_comprovantes';

    protected $fillable = [
        'business_id', 'projeto_id', 'aporte_id', 'plano_item_id', 'descricao', 'rubrica', 'numero_nota', 'fornecedor', 'fornecedor_cnpj',
        'valor', 'pago_em', 'arquivo_id', 'removido_em', 'removido_motivo', 'removido_por',
    ];

    protected $casts = [
        'valor' => 'decimal:4',
        'pago_em' => 'date',
        'removido_em' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::deleting(static fn () => throw new LogicException('Comprovante não se apaga: preencha removido_em e removido_motivo.'));
    }

    public function projeto(): BelongsTo
    {
        return $this->belongsTo(Projeto::class, 'projeto_id');
    }

    public function planoItem(): BelongsTo
    {
        return $this->belongsTo(PlanoItem::class, 'plano_item_id');
    }

    /** Recurso que pagou a despesa, quando se sabe. */
    public function aporte(): BelongsTo
    {
        return $this->belongsTo(Aporte::class, 'aporte_id');
    }
}