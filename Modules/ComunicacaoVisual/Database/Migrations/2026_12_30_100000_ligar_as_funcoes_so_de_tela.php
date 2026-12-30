<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\ComunicacaoVisual\Http\Middleware\ComunicacaoVisualLiberado;

/**
 * Liga as funções da gráfica que só acrescentam tela, botão ou aviso interno (US-COMVIS-089; pedido [W] de 2026-12-30:
 * "pode ligar tudo que foi feito para comunicação visual"). A lista é a de `RecursosDaGrafica::SO_TELAS` neste dia,
 * copiada aqui para a migration não mudar quando o código mudar.
 *
 * Só nas empresas com o pacote da Comunicação Visual, e só a função que a empresa nunca escolheu: quem já ligou ou
 * desligou fica como está, e cada uma troca quando quiser na tela Materiais. As que mexem em preço, custo, estoque,
 * etapa ou venda, ou falam com o cliente, são ligadas pela migration seguinte (`…110000_ligar_as_funcoes_que_agem_sozinhas`).
 */
return new class extends Migration
{
    private const FUNCOES = [
        'mudar_instalacao', 'cancelar_os', 'mudar_aceito', 'repetir_orcamento', 'perder_orcamento', 'terceiros', 'entregas', 'espera_cliente',
        'alteracao_arte', 'retalhos', 'pecas_do_cliente', 'conferir_arquivo', 'garantia', 'painel_producao', 'compra_das_os', 'rota_do_dia',
        'andamento_link', 'combinado_cliente', 'aprovacao_dupla', 'laudo', 'dado_variavel', 'manutencao_maquina', 'faturar_partes', 'meta_equipe',
        'empenho', 'outra_unidade', 'pedido_internet', 'automacao', 'ia_arte', 'ia_pedido', 'proposta_com_opcoes', 'envelopamento', 'visitas',
        'extras_no_local', 'manutencao', 'rede_de_lojas', 'pontos_instalados', 'terceirizados', 'portfolio', 'atencao_do_dia', 'simular_arte',
        'ia_da_rua', 'robo_whatsapp',
    ];

    private const ORIGEM = ['ligada_por' => 'US-COMVIS-089'];

    public function up(): void
    {
        if (! Schema::hasTable('comvis_recursos') || ! Schema::hasColumn('comvis_recursos', 'config_json')) {
            return;
        }
        foreach (DB::table('business')->orderBy('id')->pluck('id') as $empresa) {
            if (! ComunicacaoVisualLiberado::pacoteAtivo((int) $empresa)) {
                continue;
            }
            $agora = now();
            DB::table('comvis_recursos')->insertOrIgnore(array_map(fn (string $funcao) => ['business_id' => (int) $empresa, 'recurso' => $funcao,
                'ligado' => true, 'config_json' => json_encode(self::ORIGEM), 'created_at' => $agora, 'updated_at' => $agora], self::FUNCOES));
        }
    }

    /** Tira só o que esta migration ligou e ninguém mexeu depois. */
    public function down(): void
    {
        if (Schema::hasTable('comvis_recursos') && Schema::hasColumn('comvis_recursos', 'config_json')) {
            DB::table('comvis_recursos')->whereIn('recurso', self::FUNCOES)->where('config_json->ligada_por', self::ORIGEM['ligada_por'])
                ->where('ligado', true)->whereNull('user_id')->delete();
        }
    }
};
