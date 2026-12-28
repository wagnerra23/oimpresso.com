<?php

declare(strict_types=1);

namespace App\Domain\Devolucao\Models;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Remessa em consignação ao revendedor (Devolução V3.2, onda 8): CS-0001…
 *
 * A mercadoria sai do estoque da loja (ajuste de estoque `stock_adjustment_id`, valor 0) e fica "em
 * poder" do revendedor até o acerto (ocorrência `area = consig`, AC-0001…). Aberta enquanto
 * algum item tem unidades em poder; encerrada quando tudo foi vendido ou voltou.
 *
 * A condicional da loja de roupa (o cliente leva peças para provar) é o `tipo` condicional da mesma remessa: CD-0001…,
 * com prazo (`devolver_ate`). O contador é um só na empresa; o prefixo diz qual das duas é.
 *
 * Multi-tenant Tier 0 (ADR 0093) via HasBusinessScope.
 *
 * @property int $id
 * @property int $business_id
 * @property string $tipo
 * @property int $sequencial
 * @property string $numero
 * @property int $contact_id
 * @property int|null $vendedora_id
 * @property int $location_id
 * @property string|null $rota
 * @property bool $com_nota
 * @property string $estado
 * @property \Illuminate\Support\Carbon $saida_em
 * @property \Illuminate\Support\Carbon|null $devolver_ate
 * @property string|null $observacao
 * @property int|null $stock_adjustment_id
 * @property \Illuminate\Support\Carbon|null $encerrada_em
 * @property \Illuminate\Support\Carbon|null $cancelada_em
 * @property int|null $created_by
 * @property string|null $chave_envio
 */
class ConsignacaoRemessa extends Model
{
    use HasBusinessScope;

    public const ESTADO_ABERTA = 'aberta';

    public const ESTADO_ENCERRADA = 'encerrada';

    public const ESTADO_CANCELADA = 'cancelada';

    public const PREFIXO = 'CS';

    public const TIPO_CONSIGNACAO = 'consignacao';

    public const TIPO_CONDICIONAL = 'condicional';

    /** Peça guardada na loja para o cliente (reserva com sinal e pedido de WhatsApp/Instagram, UC-VLOJ-350 a 357). */
    public const TIPO_RESERVA = 'reserva';

    /** Como cada tipo se chama nas mensagens: o documento, com quem ficam as peças e onde se desfaz. */
    public const PALAVRAS = [
        self::TIPO_CONSIGNACAO => ['prefixo' => 'CS', 'documento' => 'remessa', 'quem' => 'revendedor', 'saida' => 'Remessa em consignação',
            'nome' => 'consignação', 'ajuste' => 'da remessa em consignação', 'tela' => 'Vendas › Consignações'],
        self::TIPO_CONDICIONAL => ['prefixo' => 'CD', 'documento' => 'condicional', 'quem' => 'cliente', 'saida' => 'Condicional',
            'nome' => 'condicional', 'ajuste' => 'da condicional', 'tela' => 'Vendas › Condicionais'],
        self::TIPO_RESERVA => ['prefixo' => 'RS', 'documento' => 'reserva', 'quem' => 'cliente', 'saida' => 'Reserva',
            'nome' => 'reserva', 'ajuste' => 'da reserva', 'tela' => 'Vendas › Reservas e pedidos'],
    ];

    protected $table = 'consignacao_remessas';

    protected $guarded = ['id'];

    protected $casts = [
        'sequencial' => 'integer',
        'com_nota' => 'boolean',
        'saida_em' => 'date',
        'devolver_ate' => 'date',
        'encerrada_em' => 'datetime',
        'cancelada_em' => 'datetime',
    ];

    /**
     * @return HasMany<ConsignacaoRemessaItem, $this>
     */
    public function itens(): HasMany
    {
        return $this->hasMany(ConsignacaoRemessaItem::class, 'remessa_id');
    }

    public static function formatarNumero(int $sequencial, string $tipo = self::TIPO_CONSIGNACAO): string
    {
        return sprintf('%s-%04d', self::PALAVRAS[$tipo]['prefixo'], $sequencial);
    }

    /** @return array{prefixo:string, documento:string, quem:string, saida:string, nome:string, ajuste:string, tela:string} */
    public static function palavras(?string $tipo): array
    {
        return self::PALAVRAS[$tipo ?? self::TIPO_CONSIGNACAO] ?? self::PALAVRAS[self::TIPO_CONSIGNACAO];
    }
}
