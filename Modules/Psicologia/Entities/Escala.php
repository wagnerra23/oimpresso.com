<?php

namespace Modules\Psicologia\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use LogicException;
use Modules\Psicologia\Casts\CifradoPorEmpresa;

/**
 * Aplicação de escala (psi_escalas · US-PSI-004). O escore e o alerta são calculados AQUI a partir
 * dos pontos por item — nunca vêm do formulário. Alerta = item 9 do PHQ-9 acima de zero; quem o
 * vê é só o autor (o controller filtra pelo autor). Lida pelo mesmo caminho do registro privado:
 * {@see \Modules\Psicologia\Services\PsicologiaAcesso::escalasVisiveis()}.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int                             $plano_id
 * @property int                             $paciente_id
 * @property int                             $autor_id
 * @property string                          $escala
 * @property \Illuminate\Support\Carbon      $aplicada_em
 * @property string                          $respostas
 * @property int                             $escore
 * @property bool                            $alerta
 * @property \Illuminate\Support\Carbon      $created_at
 */
class Escala extends Model
{
    use HasBusinessScope;

    public const UPDATED_AT = null;

    /** PHQ-9: o item 9 (índice 8) pergunta sobre pensamentos de morte ou de se ferir. */
    public const ITEM_RISCO_PHQ9 = 8;

    protected $table = 'psi_escalas';

    // business_id primeiro: o cast das respostas precisa da empresa para escolher a chave.
    protected $fillable = ['business_id', 'plano_id', 'paciente_id', 'autor_id', 'escala', 'aplicada_em', 'respostas'];

    protected $hidden = ['respostas'];

    protected $casts = [
        'plano_id' => 'integer',
        'paciente_id' => 'integer',
        'autor_id' => 'integer',
        'escore' => 'integer',
        'alerta' => 'boolean',
        'aplicada_em' => 'date',
        'respostas' => CifradoPorEmpresa::class,
    ];

    /** Escalas que podem ser aplicadas agora (o HADS só com a licença confirmada). @return array<string, array{nome: string, itens: int, max_item: int}> */
    public static function disponiveis(): array
    {
        return array_filter((array) config('psicologia.escalas'), static fn (array $e) => (bool) ($e['ativa'] ?? false));
    }

    /** @return list<int> */
    public function pontos(): array
    {
        return array_map('intval', (array) json_decode((string) $this->respostas, true));
    }

    protected static function booted(): void
    {
        static::creating(static function (self $e) {
            $def = self::disponiveis()[$e->escala] ?? null;
            if ($def === null) {
                throw new InvalidArgumentException("Escala indisponível: {$e->escala}.");
            }
            $pontos = $e->pontos();
            if (count($pontos) !== $def['itens'] || min($pontos) < 0 || max($pontos) > $def['max_item']) {
                throw new InvalidArgumentException("A {$def['nome']} tem {$def['itens']} itens de 0 a {$def['max_item']}.");
            }
            $e->escore = array_sum($pontos);
            $e->alerta = $e->escala === 'phq9' && $pontos[self::ITEM_RISCO_PHQ9] > 0;
        });
        static::updating(static fn () => throw new LogicException('Escala aplicada não se altera: aplique de novo.'));
        static::deleting(static fn () => throw new LogicException('Escala aplicada não se apaga.'));
    }
}
