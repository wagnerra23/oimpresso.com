<?php

namespace Modules\TerapiaOcupacional\Entities;

use App\Casts\CifradoEmRepouso;
use App\Concerns\HasBusinessScope;
use App\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use InvalidArgumentException;
use LogicException;

/**
 * Registro do prontuário de TO (to_registros · Res. COFFITO 415/2012 · US-TO-001).
 * Só inclusão: corrigir é um registro novo com `retifica_id`; o banco também recusa UPDATE/DELETE.
 * Ao gravar, o conteúdo é assinado (SHA-256 com o CREFITO do autor) e a guarda de 5 anos fica datada.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $plano_id
 * @property int                             $paciente_id
 * @property string                          $tipo
 * @property string                          $texto
 * @property string                          $modalidade
 * @property int|null                        $termo_id
 * @property int|null                        $retifica_id
 * @property int                             $autor_id
 * @property string                          $crefito_registro
 * @property string                          $crefito_uf
 * @property string                          $assinatura_hash
 * @property \Illuminate\Support\Carbon      $guardar_ate
 * @property \Illuminate\Support\Carbon      $created_at
 * @property-read User|null                  $autor
 * @property-read Registro|null              $retificado
 */
class Registro extends Model
{
    use HasBusinessScope;

    public const UPDATED_AT = null;

    protected $table = 'to_registros';

    protected $fillable = ['business_id', 'plano_id', 'paciente_id', 'tipo', 'texto', 'modalidade', 'termo_id', 'retifica_id', 'autor_id', 'crefito_registro', 'crefito_uf'];

    protected $casts = [
        // Campo clínico cifrado em repouso (ADR 0473 · C1-09).
        'texto' => CifradoEmRepouso::class,
        'plano_id' => 'integer',
        'paciente_id' => 'integer',
        'retifica_id' => 'integer',
        'termo_id' => 'integer',
        'autor_id' => 'integer',
        'guardar_ate' => 'date',
    ];

    /** @return list<string> */
    public static function tipos(): array
    {
        return array_keys((array) config('terapiaocupacional.tipos_registro', []));
    }

    /** @return BelongsTo<User, $this> */
    public function autor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'autor_id');
    }

    /** @return BelongsTo<Registro, $this> */
    public function retificado(): BelongsTo
    {
        return $this->belongsTo(self::class, 'retifica_id');
    }

    /**
     * Conteúdo que a assinatura cobre, em forma canônica. Atendimento presencial mantém a forma original
     * (US-TO-001); o remoto inclui a modalidade e o termo vigente (US-TO-005).
     */
    public function conteudoAssinado(): string
    {
        $tele = (string) ($this->modalidade ?? 'presencial') !== 'presencial'
            ? ['modalidade' => (string) $this->modalidade, 'termo_id' => $this->termo_id !== null ? (int) $this->termo_id : null]
            : [];

        return (string) json_encode($tele + [
            'business_id' => (int) $this->business_id,
            'plano_id' => (int) $this->plano_id,
            'paciente_id' => (int) $this->paciente_id,
            'tipo' => (string) $this->tipo,
            'texto' => (string) $this->texto,
            'retifica_id' => $this->retifica_id !== null ? (int) $this->retifica_id : null,
            'autor_id' => (int) $this->autor_id,
            'crefito' => $this->crefito_registro.'/'.$this->crefito_uf,
            'em' => $this->created_at->format('Y-m-d H:i:s'),
        ], JSON_UNESCAPED_UNICODE);
    }

    /** A assinatura gravada confere com o conteúdo de agora. */
    public function assinaturaConfere(): bool
    {
        return hash_equals((string) $this->assinatura_hash, hash('sha256', $this->conteudoAssinado()));
    }

    protected static function booted(): void
    {
        static::creating(static function (self $r) {
            if (! in_array($r->tipo, self::tipos(), true)) {
                throw new InvalidArgumentException("Tipo de registro desconhecido: {$r->tipo}.");
            }
            $r->modalidade = (string) ($r->modalidade ?: 'presencial');
            if (! array_key_exists($r->modalidade, (array) config('terapiaocupacional.modalidades', []))) {
                throw new InvalidArgumentException("Modalidade desconhecida: {$r->modalidade}.");
            }
            if ($r->modalidade !== 'presencial' && $r->termo_id === null) {
                throw new InvalidArgumentException('Atendimento por telessaúde exige o termo aceito (Res. COFFITO 619/2025).');
            }
            if (trim((string) $r->crefito_registro) === '' || strlen(trim((string) $r->crefito_uf)) !== 2) {
                throw new InvalidArgumentException('Registro sem CREFITO do autor não se assina.');
            }
            $agora = Carbon::now()->startOfSecond();
            $r->created_at = $agora;
            $r->guardar_ate = $agora->copy()->addYears((int) config('terapiaocupacional.guarda_anos', 5));
            $r->assinatura_hash = hash('sha256', $r->conteudoAssinado());
        });
        static::updating(static fn () => throw new LogicException('Prontuário não se altera: grave uma retificação.'));
        static::deleting(static fn () => throw new LogicException('Prontuário não se apaga (Res. COFFITO 415/2012).'));
    }
}