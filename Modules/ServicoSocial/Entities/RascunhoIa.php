<?php

namespace Modules\ServicoSocial\Entities;

use App\Casts\CifradoEmRepouso;
use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Rascunho da Jana para uma seção do laudo conjunto (ss_rascunhos_ia · E1-04 · ADR 0478).
 *
 * `pendente` (a IA escreveu; ninguém usou) → `em_revisao` (o profissional levou o texto para a
 * seção) → `revisado` (o profissional disse que leu e concorda; agora pode assinar). `descartado`
 * a qualquer momento antes de revisado; descartar um `em_revisao` tira o texto da IA da seção e
 * devolve `texto_anterior` (o do profissional, ou vazio). O texto da IA não muda e a linha não se apaga.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $laudo_id
 * @property int                             $secao_id
 * @property string                          $texto
 * @property string|null                     $texto_anterior
 * @property list<string>                    $fontes
 * @property string|null                     $modelo
 * @property string                          $situacao
 * @property int                             $gerado_por
 * @property int|null                        $revisado_por
 * @property \Illuminate\Support\Carbon|null $revisado_em
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class RascunhoIa extends Model
{
    use HasBusinessScope;

    public const SITUACOES = ['pendente', 'em_revisao', 'revisado', 'descartado'];

    protected $table = 'ss_rascunhos_ia';

    protected $fillable = ['business_id', 'laudo_id', 'secao_id', 'texto', 'texto_anterior', 'fontes', 'modelo', 'situacao', 'gerado_por', 'revisado_por', 'revisado_em'];

    protected $casts = [
        // Texto clínico cifrado em repouso (ADR 0473 · C1-09): o rascunho e o texto do profissional guardado.
        'texto' => CifradoEmRepouso::class,
        'texto_anterior' => CifradoEmRepouso::class,
        'fontes' => 'array',
        'revisado_em' => 'datetime',
    ];

    protected static function booted(): void
    {
        static::updating(static function (self $r) {
            if ($r->isDirty(['texto', 'secao_id', 'laudo_id', 'business_id', 'gerado_por'])) {
                throw new LogicException('O texto da IA não muda: reescreva na seção.');
            }
        });
        static::deleting(static fn () => throw new LogicException('Rascunho da IA não se apaga: descarte.'));
    }
}
