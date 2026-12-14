<?php

namespace Modules\Nutricao\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Aceite do termo de telenutrição (nut_termos_telenutricao · US-NUT-006 · Res. CFN 760/2023).
 * O texto vem de `config('nutricao.termo_telenutricao')`; o hash grava QUAL texto foi aceito.
 * Vigente = aceite da versão atual do texto ({@see self::vigente()}).
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $plano_id
 * @property int                             $paciente_id
 * @property string                          $versao
 * @property string                          $texto_hash
 * @property \Illuminate\Support\Carbon      $aceito_em
 * @property string                          $forma
 * @property int                             $autor_id
 * @property \Illuminate\Support\Carbon      $created_at
 */
class TermoTelenutricao extends Model
{
    use HasBusinessScope;

    public const UPDATED_AT = null;

    public const FORMAS = ['papel', 'eletronica'];

    protected $table = 'nut_termos_telenutricao';

    protected $fillable = ['business_id', 'plano_id', 'paciente_id', 'versao', 'texto_hash', 'aceito_em', 'forma', 'autor_id'];

    protected $casts = ['plano_id' => 'integer', 'paciente_id' => 'integer', 'autor_id' => 'integer', 'aceito_em' => 'date'];

    public static function hashAtual(): string
    {
        return hash('sha256', (string) config('nutricao.termo_telenutricao.texto'));
    }

    /** Aceite da versão ATUAL do texto para o plano; mudou o texto, precisa aceitar de novo. */
    public static function vigente(int $planoId): ?self
    {
        return static::query()->where('plano_id', $planoId)->where('texto_hash', self::hashAtual())->latest('id')->first();
    }

    protected static function booted(): void
    {
        static::updating(static fn () => throw new LogicException('Aceite do termo não se altera.'));
        static::deleting(static fn () => throw new LogicException('Aceite do termo não se apaga.'));
    }
}
