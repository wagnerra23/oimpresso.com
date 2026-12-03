<?php

namespace Modules\ServicoSocial\Entities;

use App\Casts\CifradoEmRepouso;
use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

/**
 * Seção do laudo conjunto, uma por profissão (ss_laudo_secoes · US-SS-003). Só quem tem o papel
 * daquela profissão na equipe do plano escreve e assina; depois de assinada, ninguém muda.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $laudo_id
 * @property string                          $profissao
 * @property string|null                     $texto
 * @property array<string, mixed>|null       $dados_modulo
 * @property int|null                        $editado_por
 * @property \Illuminate\Support\Carbon|null $editado_em
 * @property int|null                        $assinatura_id
 * @property string|null                     $documento_hash
 * @property \Illuminate\Support\Carbon|null $assinada_em
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 * @property-read Laudo                      $laudo
 */
class Secao extends Model
{
    use HasBusinessScope;

    protected $table = 'ss_laudo_secoes';

    protected $fillable = ['business_id', 'laudo_id', 'profissao', 'texto', 'dados_modulo', 'editado_por', 'editado_em', 'assinatura_id', 'documento_hash', 'assinada_em'];

    protected $casts = [
        // Campo clínico cifrado em repouso (ADR 0473 · C1-09).
        'texto' => CifradoEmRepouso::class,
        'laudo_id' => 'integer',
        'dados_modulo' => 'array',
        'editado_por' => 'integer',
        'editado_em' => 'datetime',
        'assinatura_id' => 'integer',
        'assinada_em' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(static function (self $s) {
            if ($s->getOriginal('assinada_em') !== null) {
                throw new LogicException('Seção assinada não se altera.');
            }
        });
        static::deleting(static fn () => throw new LogicException('Seção do laudo não se apaga.'));
    }

    /** @return BelongsTo<Laudo, $this> */
    public function laudo(): BelongsTo
    {
        return $this->belongsTo(Laudo::class, 'laudo_id');
    }

    public function assinada(): bool
    {
        return $this->assinada_em !== null;
    }

    /** @return array<string, mixed> rotulo, papel, conselho, obrigatoria e fonte da config */
    public static function config(string $profissao): array
    {
        return (array) config("servicosocial.secoes.{$profissao}");
    }

    /** @return list<string> */
    public static function profissoes(): array
    {
        return array_keys((array) config('servicosocial.secoes', []));
    }
}
