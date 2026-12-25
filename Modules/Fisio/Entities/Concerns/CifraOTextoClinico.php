<?php

declare(strict_types=1);

namespace Modules\Fisio\Entities\Concerns;

use Modules\Fisio\Casts\CorpoClinico;
use Modules\Fisio\Casts\TextoClinico;

/**
 * Rede de segurança dos casts clínicos: se o texto entrou no Model antes da empresa (ordem do array, portal
 * sem sessão), o cast ainda não sabia se cifrava. Na hora de gravar, com a empresa já posta, confere de novo.
 *
 * @phpstan-require-extends \Illuminate\Database\Eloquent\Model
 */
trait CifraOTextoClinico
{
    protected static function bootCifraOTextoClinico(): void
    {
        static::saving(fn (self $m) => $m->conferirCifra());
    }

    public function conferirCifra(): void
    {
        foreach ($this->getCasts() as $campo => $cast) {
            if (in_array($cast, [TextoClinico::class, CorpoClinico::class], true) && $this->isDirty($campo) && $this->getAttribute($campo) !== null) {
                $this->setAttribute($campo, $this->getAttribute($campo));
            }
        }
    }
}
