<?php

namespace Modules\Juridico\Entities;

use App\Concerns\HasBusinessScope;
use Illuminate\Database\Eloquent\Model;
use InvalidArgumentException;
use Modules\Juridico\Entities\Concerns\SoInclusao;

/**
 * Registro de acesso do Juridico (jr_acessos · US-JURIDICO-002 · LGPD art. 37). Toda visita ao caso, toda
 * exportação e toda autorização ou revogação. Só ids e campos — nunca conteúdo do dossiê. Só inclusão.
 *
 * @property int                             $id
 * @property int                             $business_id
 * @property int|null                        $autorizacao_id
 * @property int|null                        $caso_id
 * @property int|null                        $user_id
 * @property string                          $acao
 * @property array<string, mixed>|null       $detalhes
 * @property \Illuminate\Support\Carbon|null $created_at
 */
class Acesso extends Model
{
    use HasBusinessScope, SoInclusao;

    public const ACOES = [
        'autorizacao_concedida', 'autorizacao_revogada',
        'caso_visto', 'caso_alterado', 'dossie_visto',
        'cnis_importado', 'exportado',
        'documento_gerado', 'documento_baixado', 'documento_assinado',
        'prazo_criado', 'prazo_cumprido',
        // Modo escritório (lote J2 · ADR 0468).
        'caso_aberto', 'matriz_ligada', 'prova_enviada', 'prova_baixada', 'provas_vistas',
        // Lote J2 · ondas 3-4 (US-JURIDICO-016/017/018).
        'prova_aberta', 'prova_lida_ocr', 'prova_leitura_pedida', 'prova_leitura_falhou', 'prova_conferida',
        'matriz_sugestoes_geradas', 'matriz_sugestao_aceita', 'matriz_sugestao_descartada', 'lacuna_pedido_registrado',
        // Cálculo previdenciário próprio (US-JURIDICO-009).
        'calculo_feito',
        // Fim do lote J1 (US-JURIDICO-007): o associado pede ou cancela o aviso das datas; o aviso sai.
        'aviso_pedido', 'aviso_cancelado', 'aviso_prazo',
        // Encerramento do caso do escritório (US-JURIDICO-021). Exportar o caso completo usa `exportado`.
        'caso_encerrado',
        // Gestão do escritório (US-JURIDICO-030).
        'andamento_explicado', 'caso_transferido', 'contrato_criado', 'diligencia_pedida', 'dinheiro_do_cliente', 'equipe_mudou', 'etapa_mudou', 'exito_cobrado', 'hora_tirada', 'despesa_tirada', 'peca_aprovada', 'peca_devolvida', 'peca_para_aprovar', 'peca_protocolada', 'peca_versao', 'prazo_cancelado', 'prazo_conferido', 'sigilo_desligado', 'sigilo_ligado',
    ];

    public const UPDATED_AT = null;

    protected $table = 'jr_acessos';

    protected $fillable = ['business_id', 'autorizacao_id', 'caso_id', 'user_id', 'acao', 'detalhes'];

    protected $casts = ['autorizacao_id' => 'integer', 'caso_id' => 'integer', 'user_id' => 'integer', 'detalhes' => 'array'];

    protected static function booted(): void
    {
        static::creating(static function (self $a) {
            if (! in_array($a->acao, self::ACOES, true)) {
                throw new InvalidArgumentException("Ação de registro desconhecida: {$a->acao}.");
            }
        });
    }
}
