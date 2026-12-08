<?php

namespace Modules\Psicologia\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use LogicException;
use Modules\Psicologia\Casts\CifradoPorEmpresa;

/**
 * Documento psicológico da Res. CFP 06/2019 (psi_documentos · US-PSI-005). Cada tipo tem o seu
 * modelo em `config('psicologia.tipos_documento')` — não reaproveita o atestado médico. A
 * declaração recusa sintoma, estado psicológico, diagnóstico e código CID ({@see self::citaClinica()}).
 * O conteúdo guarda `{"finalidade": ..., "texto": ...}` cifrado com a chave da empresa.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $plano_id
 * @property int                             $paciente_id
 * @property int                             $autor_id
 * @property string                          $tipo
 * @property string                          $crp
 * @property string                          $uf
 * @property \Illuminate\Support\Carbon      $emitido_em
 * @property string                          $conteudo
 * @property \Illuminate\Support\Carbon      $created_at
 */
class Documento extends Model
{
    use HasBusinessScope;

    public const UPDATED_AT = null;

    protected $table = 'psi_documentos';

    // business_id primeiro: o cast do conteúdo precisa da empresa para escolher a chave.
    protected $fillable = ['business_id', 'plano_id', 'paciente_id', 'autor_id', 'tipo', 'crp', 'uf', 'emitido_em', 'conteudo'];

    protected $hidden = ['conteudo'];

    protected $casts = [
        'plano_id' => 'integer',
        'paciente_id' => 'integer',
        'autor_id' => 'integer',
        'emitido_em' => 'date',
        'conteudo' => CifradoPorEmpresa::class,
    ];

    /**
     * A declaração da Res. CFP 06/2019 só informa comparecimento, horário e acompanhamento: não
     * cita sintoma, estado psicológico, diagnóstico nem CID. Devolve o termo que bateu, ou null.
     */
    public static function citaClinica(string $texto): ?string
    {
        if (preg_match('/\b(?:CID(?:-1[01])?|[A-TV-Z]\d{2}(?:\.\d{1,2})?)\b/u', $texto, $m)) {
            return $m[0];
        }
        foreach ((array) config('psicologia.declaracao_proibe') as $termo) {
            // Início de palavra: "depress" pega depressivo, "crise" não pega nada no meio de outra.
            if (preg_match('/(?<![\p{L}])'.preg_quote($termo, '/').'/iu', $texto)) {
                return $termo;
            }
        }

        return null;
    }

    /** @return array{finalidade: string, texto: string} */
    public function corpo(): array
    {
        $c = (array) json_decode((string) $this->conteudo, true);

        return ['finalidade' => (string) ($c['finalidade'] ?? ''), 'texto' => (string) ($c['texto'] ?? '')];
    }

    protected static function booted(): void
    {
        static::creating(static function (self $d) {
            if (! array_key_exists($d->tipo, (array) config('psicologia.tipos_documento'))) {
                throw new InvalidArgumentException("Documento desconhecido: {$d->tipo}.");
            }
            $c = $d->corpo();
            if ($d->tipo === 'declaracao' && self::citaClinica($c['finalidade'].' '.$c['texto']) !== null) {
                throw new InvalidArgumentException('A declaração não cita sintoma, diagnóstico nem CID (Res. CFP 06/2019).');
            }
        });
        static::updating(static fn () => throw new LogicException('Documento emitido não se altera: emita outro.'));
        static::deleting(static fn () => throw new LogicException('Documento emitido não se apaga.'));
    }
}
