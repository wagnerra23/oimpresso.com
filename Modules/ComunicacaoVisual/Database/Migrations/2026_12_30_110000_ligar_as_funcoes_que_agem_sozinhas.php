<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\ComunicacaoVisual\Http\Middleware\ComunicacaoVisualLiberado;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;

/**
 * Liga as funções da gráfica que agem sozinhas (US-COMVIS-088; pedido [W] de 2026-12-30: "pode ligar as 17 também"). A
 * lista é a de `RecursosDaGrafica::AGEM_SOZINHAS` neste dia, copiada aqui para a migration não mudar quando o código mudar.
 *
 * Só nas empresas com o pacote da Comunicação Visual, e só a função que a empresa nunca escolheu: quem já ligou ou
 * desligou fica como está. Nada do que já está gravado é recalculado; o que muda é o que acontece daqui em diante, função
 * por função, em `AGEM_SOZINHAS`. Os dois produtos da venda da OS nascem na primeira venda de cada empresa.
 */
return new class extends Migration
{
    private const FUNCOES = [
        'aceite_parcial', 'pendencias', 'regras_preco', 'custo_com_perda', 'limite_cliente', 'liberar_producao', 'comecar_avanca',
        'ilhos_automatico', 'baixa_estoque', 'reserva_material', 'metro_da_bobina', 'faturar_os', 'faturar_por_loja', 'aviso_pronto',
        'equipe_de_rua', 'saldo_da_os', 'treinamentos',
    ];

    private const ORIGEM = ['ligada_por' => 'US-COMVIS-088:agem-sozinhas'];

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

    /**
     * Tira só o que esta migration ligou e ninguém mexeu depois. Desliga pelo caminho da tela antes de tirar a linha: é ele
     * que solta o material guardado e devolve ao trabalho a OS que ficou esperando arte ou sinal (o prazo dela anda os dias
     * parados). Venda já criada, material que já saiu e aviso já enviado ficam como estão.
     */
    public function down(): void
    {
        if (! Schema::hasTable('comvis_recursos') || ! Schema::hasColumn('comvis_recursos', 'config_json')) {
            return;
        }
        $ligadas = DB::table('comvis_recursos')->whereIn('recurso', self::FUNCOES)->where('config_json->ligada_por', self::ORIGEM['ligada_por'])
            ->where('ligado', true)->whereNull('user_id')->orderBy('id')->get(['id', 'business_id', 'recurso']);
        foreach ($ligadas as $linha) {
            app(RecursosDaGrafica::class)->definir((int) $linha->business_id, (string) $linha->recurso, false, null);
            DB::table('comvis_recursos')->where('id', $linha->id)->delete();
        }
    }
};
