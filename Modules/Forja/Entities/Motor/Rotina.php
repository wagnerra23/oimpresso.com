<?php

declare(strict_types=1);

namespace Modules\Forja\Entities\Motor;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;

/**
 * Lembrete, rotina ou vigia que o dono criou pela conversa (onda B do gerente de gabinete).
 *
 * - `lembrete`: uma vez, em `proximo_em` (UTC; o dono fala no fuso America/Sao_Paulo).
 * - `rotina`: recorrente (`agenda`: diária, semanal ou mensal, com a hora), com `descricao`
 *   legível ("toda segunda às 8h"). Mostra um texto ou a resposta do motor a `pergunta`.
 * - `vigia`: condição sobre uma fonte que o motor já conhece (`condicao`: estoque de um produto,
 *   vencido de um cliente, vencido total). Avisa só quando a condição passa a valer
 *   (`vigia_ativo` guarda o último estado).
 *
 * Estado: `ativa`, `pausada`, `confirmar` (nome com mais de um candidato: o dono escolhe no
 * cartão) e `concluida` (lembrete que já disparou).
 *
 * Tier 0 (ADR 0093): HasBusinessScope filtra pela empresa da sessão. Em CLI o escopo não
 * filtra: quem lê passa `business_id` explícito.
 *
 * @property int $id
 * @property int $business_id
 * @property int $user_id
 * @property string $tipo
 * @property string $estado
 * @property string $descricao
 * @property string $texto
 * @property string|null $pedido
 * @property string|null $pergunta
 * @property array<string, mixed>|null $agenda
 * @property array<string, mixed>|null $condicao
 * @property list<array{id: int, nome: string}>|null $candidatos
 * @property \Illuminate\Support\Carbon|null $proximo_em
 * @property \Illuminate\Support\Carbon|null $ultimo_disparo_em
 * @property bool|null $vigia_ativo
 * @property float|null $vigia_valor
 * @property \Illuminate\Support\Carbon|null $created_at
 * @property \Illuminate\Support\Carbon|null $updated_at
 */
class Rotina extends Model
{
    use HasBusinessScope;

    protected $table = 'forja_motor_rotinas';

    protected $fillable = ['business_id', 'user_id', 'tipo', 'estado', 'descricao', 'texto', 'pedido', 'pergunta', 'agenda', 'condicao', 'candidatos', 'proximo_em', 'ultimo_disparo_em', 'vigia_ativo', 'vigia_valor'];

    protected $casts = ['user_id' => 'integer', 'agenda' => 'array', 'condicao' => 'array', 'candidatos' => 'array', 'proximo_em' => 'datetime', 'ultimo_disparo_em' => 'datetime', 'vigia_ativo' => 'boolean', 'vigia_valor' => 'float'];

    public const LEMBRETE = 'lembrete';
    public const ROTINA = 'rotina';
    public const VIGIA = 'vigia';

    public const TIPOS = [self::LEMBRETE, self::ROTINA, self::VIGIA];

    public const ATIVA = 'ativa';
    public const PAUSADA = 'pausada';
    public const CONFIRMAR = 'confirmar';
    public const CONCLUIDA = 'concluida';
}
