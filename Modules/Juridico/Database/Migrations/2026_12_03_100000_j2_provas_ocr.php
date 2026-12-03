<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Leitura da prova por OCR (US-JURIDICO-016 · ADR 0468 D5).
 *
 *  - sugestao: o que a IA sugeriu ao ler o documento (tipo, data, especialidade, CID e os trechos citados). É dado de
 *              saúde: vai CIFRADO (o serviço `LeituraDaProva` cifra antes de gravar). Fica como rascunho até o advogado
 *              conferir, e é preservada depois da conferência para mostrar o que a IA disse e o que foi corrigido;
 *  - lida_em:  quando a leitura automática terminou (ou falhou).
 *
 * O texto lido continua em `texto_lido` (cast `encrypted` do model). Nada aqui vai para o dossiê: o PDF só usa texto
 * de prova com `leitura = conferida`.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('jr_provas') && ! Schema::hasColumn('jr_provas', 'sugestao')) {
            Schema::table('jr_provas', function (Blueprint $t) {
                $t->longText('sugestao')->nullable()->after('texto_lido')->comment('cifrado: rascunho da leitura por OCR');
                $t->timestamp('lida_em')->nullable()->after('leitura');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasTable('jr_provas') && Schema::hasColumn('jr_provas', 'sugestao')) {
            Schema::table('jr_provas', function (Blueprint $t) {
                $t->dropColumn(['sugestao', 'lida_em']);
            });
        }
    }
};
