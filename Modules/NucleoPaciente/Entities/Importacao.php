<?php

namespace Modules\NucleoPaciente\Entities;

use App\Casts\CifradoEmRepouso;
use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Prontuário trazido de outro sistema (np_importacoes · E1-09 · ADR 0478). O arquivo é a prova e
 * não muda; a linha não se apaga.
 *
 * @property int                        $id
 * @property int                        $business_id
 * @property int                        $paciente_id
 * @property string                     $formato
 * @property string                     $nome_arquivo
 * @property string                     $sha256
 * @property string|null                $conteudo
 * @property string|null                $caminho
 * @property array<string, mixed>       $resumo
 * @property int                        $importado_por
 * @property \Illuminate\Support\Carbon $created_at
 */
class Importacao extends Model
{
    use HasBusinessScope;

    public const UPDATED_AT = null;

    protected $table = 'np_importacoes';

    protected $fillable = ['business_id', 'paciente_id', 'formato', 'nome_arquivo', 'sha256', 'conteudo', 'caminho', 'resumo', 'importado_por'];

    protected $casts = [
        // Prontuário importado cifrado em repouso (ADR 0473 · C1-09); o sha256 é do arquivo como chegou.
        'conteudo' => CifradoEmRepouso::class,
        'resumo' => 'array',
        'created_at' => 'datetime',
    ];

    protected $hidden = ['conteudo'];

    protected static function booted(): void
    {
        static::updating(static fn () => throw new LogicException('Importação não se altera: o arquivo é a prova.'));
        static::deleting(static fn () => throw new LogicException('Importação não se apaga.'));
    }
}
