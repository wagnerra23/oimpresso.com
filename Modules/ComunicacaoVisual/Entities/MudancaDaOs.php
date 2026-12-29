<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Entities;

use Illuminate\Database\Eloquent\Model;
use Modules\ComunicacaoVisual\Entities\Concerns\EscopoPorNegocioDaSessao;

/**
 * Mudança do combinado numa OS (US-COMVIS-024): quem mudou, por quê, de quem foi a causa e quanto cobrar.
 *
 * Multi-tenant Tier 0 (ADR 0093): trait do módulo; os serviços também filtram o business_id explicitamente.
 *
 * @property int $id
 * @property int $business_id
 * @property int $os_id
 * @property int|null $instalacao_id
 * @property int|null $orcamento_id
 * @property string $tipo
 * @property string|null $responsavel
 * @property string $motivo
 * @property string $valor_cobrar
 * @property string|null $custo
 * @property array<string, mixed>|null $dados_json
 */
class MudancaDaOs extends Model
{
    use EscopoPorNegocioDaSessao; // ADR 0093 — escopo automático por business (Tier 0)

    public const TIPOS = [
        'instalacao_remarcada' => 'Instalação remarcada',
        'instalacao_cancelada' => 'Instalação cancelada',
        'visita_improdutiva' => 'A equipe foi e não instalou',
        'instalacao_incompleta' => 'Instalação incompleta',
        'os_cancelada' => 'OS cancelada',
        'parada_do_cliente' => 'Parou esperando o cliente',
        'retomada' => 'Voltou a andar',
        'alteracao_arte' => 'Alteração de arte',
        'extra_no_local' => 'Serviço a mais aceito no local',
        'retalho_usado' => 'Usou um retalho',
        'retalho_devolvido' => 'Retalho voltou para a sobra',
        'reserva_passou' => 'Passou a vez do material',
        'metro_da_bobina' => 'Metro da bobina confirmado',
        'metro_desfeito' => 'Metro da bobina desfeito',
        'arte_aprovada' => 'Arte aprovada pelo cliente',
        'arte_reaberta' => 'Arte voltou para aprovação',
        'documento_alterado' => 'Documento com nova validade',
        'pendencia_apagada' => 'Saiu de "Antes de instalar"',
        'arquivo_mudou' => 'Arquivo da OS mudou',
        'seguiu_com_aviso' => 'Seguiu mesmo com aviso',
        'recebimento_desfeito' => 'Recebimento desfeito',
        'instalacao_marcada' => 'Instalação marcada',
        'peca_recebida' => 'Recebemos do cliente',
        'pedido_alterado' => 'Pedido alterado com novo aceite',
    ];

    public const RESPONSAVEIS = ['cliente', 'grafica', 'clima'];

    protected $table = 'comvis_os_mudancas';

    protected $fillable = ['business_id', 'os_id', 'instalacao_id', 'orcamento_id', 'tipo', 'responsavel', 'motivo', 'valor_cobrar', 'custo', 'dados_json', 'user_id'];

    protected $casts = ['business_id' => 'integer', 'os_id' => 'integer', 'instalacao_id' => 'integer', 'orcamento_id' => 'integer', 'valor_cobrar' => 'decimal:2', 'custo' => 'decimal:2', 'dados_json' => 'array'];

    protected static function booted(): void
    {
        static::creating(function (MudancaDaOs $row) {
            if ($row->business_id === null) {
                $row->business_id = session('user.business_id') ?? session('business.id')
                    ?? throw new \LogicException('Comunicação Visual: sem business_id para criar '.$row::class.' (sem sessão). Passe o business_id explícito.');
            }
        });
    }
}
