<?php

namespace Modules\EducacaoFisica\Entities;

use App\Casts\CifradoEmRepouso;
use App\Concerns\HasBusinessScope;
use App\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use InvalidArgumentException;
use LogicException;

/**
 * Plano individual de exercício assinado (ef_planos_individuais · US-EF-001 · Res. CONFEF 542/2024).
 * Grava o conselho do autor na hora (CREF, ou CREFITO no pilates), o termo de consentimento aceito e
 * o hash do conteúdo assinado. Só inclusão: mudar o plano é assinar um novo com `substitui_id`.
 * A dose em vigor sai do último ajuste aprovado ({@see AjusteDose}), não de edição do plano.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $plano_id
 * @property int                             $paciente_id
 * @property int                             $passagem_id
 * @property int|null                        $substitui_id
 * @property string                          $modalidade
 * @property string                          $objetivo
 * @property int                             $frequencia_semanal
 * @property int                             $volume_min
 * @property int                             $nivel
 * @property int                             $borg_alvo_min
 * @property int                             $borg_alvo_max
 * @property int                             $dor_base
 * @property bool                            $a_distancia
 * @property \Illuminate\Support\Carbon|null $valido_ate
 * @property string                          $termo_versao
 * @property string                          $termo_canal
 * @property \Illuminate\Support\Carbon      $termo_aceito_em
 * @property int                             $assinado_por
 * @property string                          $conselho
 * @property string                          $registro
 * @property string                          $uf
 * @property string                          $assinatura_sha256
 * @property \Illuminate\Support\Carbon      $assinado_em
 * @property \Illuminate\Support\Carbon      $created_at
 * @property-read User|null                  $assinante
 * @property-read Passagem|null              $passagem
 */
class PlanoIndividual extends Model
{
    use HasBusinessScope;

    public const UPDATED_AT = null;

    public const CANAIS = ['presencial', 'app'];

    protected $table = 'ef_planos_individuais';

    protected $fillable = [
        'business_id', 'plano_id', 'paciente_id', 'passagem_id', 'substitui_id', 'modalidade', 'objetivo',
        'frequencia_semanal', 'volume_min', 'nivel', 'borg_alvo_min', 'borg_alvo_max', 'dor_base', 'a_distancia',
        'valido_ate', 'termo_versao', 'termo_canal', 'termo_aceito_em', 'assinado_por', 'conselho', 'registro', 'uf',
        'assinatura_sha256', 'assinado_em',
    ];

    protected $casts = [
        // Campo clínico cifrado em repouso (ADR 0472 · C1-09).
        'objetivo' => CifradoEmRepouso::class,
        'plano_id' => 'integer',
        'paciente_id' => 'integer',
        'passagem_id' => 'integer',
        'substitui_id' => 'integer',
        'frequencia_semanal' => 'integer',
        'volume_min' => 'integer',
        'nivel' => 'integer',
        'borg_alvo_min' => 'integer',
        'borg_alvo_max' => 'integer',
        'dor_base' => 'integer',
        'a_distancia' => 'boolean',
        'valido_ate' => 'date',
        'termo_aceito_em' => 'datetime',
        'assinado_por' => 'integer',
        'assinado_em' => 'datetime',
    ];

    /** @return list<string> */
    public static function modalidades(): array
    {
        return array_keys((array) config('educacaofisica.modalidades', []));
    }

    /** Conselhos que podem prescrever a modalidade (pilates: CREF e CREFITO). @return list<string> */
    public static function conselhosDa(string $modalidade): array
    {
        return array_values((array) config("educacaofisica.modalidades.{$modalidade}.conselhos", []));
    }

    /** Hash do conteúdo assinado: o que o profissional prescreveu e quem assinou. */
    public static function hashDoConteudo(array $c): string
    {
        $campos = ['plano_id', 'paciente_id', 'passagem_id', 'modalidade', 'objetivo', 'frequencia_semanal', 'volume_min', 'nivel',
            'borg_alvo_min', 'borg_alvo_max', 'dor_base', 'a_distancia', 'valido_ate', 'termo_versao', 'conselho', 'registro', 'uf', 'assinado_em'];
        $canon = [];
        foreach ($campos as $k) {
            $v = $c[$k] ?? null;
            $canon[$k] = is_bool($v) ? ($v ? 1 : 0) : ($v === null ? null : (string) $v);
        }

        return hash('sha256', (string) json_encode($canon, JSON_UNESCAPED_UNICODE));
    }

    /** O hash gravado bate com o conteúdo? (plano não adulterado) */
    public function assinaturaConfere(): bool
    {
        return hash_equals($this->assinatura_sha256, self::hashDoConteudo([
            ...$this->only(['plano_id', 'paciente_id', 'passagem_id', 'modalidade', 'objetivo', 'frequencia_semanal', 'volume_min', 'nivel',
                'borg_alvo_min', 'borg_alvo_max', 'dor_base', 'a_distancia', 'termo_versao', 'conselho', 'registro', 'uf']),
            'valido_ate' => $this->valido_ate?->toDateString(),
            'assinado_em' => $this->assinado_em->format('Y-m-d H:i:s'),
        ]));
    }

    /** A distância e vencido (passou de `valido_ate`): precisa de plano novo. */
    public function vencido(?string $hoje = null): bool
    {
        return $this->valido_ate !== null && $this->valido_ate->toDateString() < ($hoje ?? now()->toDateString());
    }

    /** @return BelongsTo<User, $this> */
    public function assinante(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assinado_por');
    }

    /** @return BelongsTo<Passagem, $this> */
    public function passagem(): BelongsTo
    {
        return $this->belongsTo(Passagem::class, 'passagem_id');
    }

    protected static function booted(): void
    {
        static::creating(static function (self $p) {
            if (! in_array($p->modalidade, self::modalidades(), true)) {
                throw new InvalidArgumentException("Modalidade desconhecida: {$p->modalidade}.");
            }
            if (! in_array($p->conselho, self::conselhosDa($p->modalidade), true)) {
                throw new InvalidArgumentException("{$p->conselho} não prescreve {$p->modalidade}.");
            }
        });
        static::updating(static fn () => throw new LogicException('Plano assinado não se altera: assine um plano novo.'));
        static::deleting(static fn () => throw new LogicException('Plano assinado não se apaga.'));
    }
}
