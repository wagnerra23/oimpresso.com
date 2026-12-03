<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * E1 · ADR 0478 — laudo que se monta sozinho.
 *
 *  - `ss_rascunhos_ia` (E1-04): o rascunho que a Jana escreveu para UMA seção do laudo conjunto, com
 *    as fontes usadas e o ciclo `pendente → em_revisao → revisado` (ou `descartado`). Enquanto não
 *    está `revisado`, a seção que usou o rascunho não pode ser assinada. O texto da IA nunca muda:
 *    o que o profissional reescreve fica na seção. Sem DELETE (trigger). `texto_anterior` guarda o
 *    texto do profissional que a seção tinha ao usar o rascunho: descartar um rascunho `em_revisao`
 *    devolve esse texto à seção (o texto da IA sai dela).
 *  - `ss_avisos_laudo` (E1-05): o "seu laudo ficou pronto" mandado ao paciente — um por laudo
 *    (UNIQUE), para nunca avisar duas vezes. Guarda só o resultado do envio.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('ss_rascunhos_ia')) {
            Schema::create('ss_rascunhos_ia', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->unsignedBigInteger('laudo_id');
                $t->unsignedBigInteger('secao_id');
                $t->text('texto')->comment('como a IA escreveu; não muda');
                $t->longText('texto_anterior')->nullable()->comment('o texto do profissional na seção antes de usar o rascunho; volta se descartar');
                $t->json('fontes')->comment('o que foi lido para escrever (rótulos, sem o dado)');
                $t->string('modelo', 80)->nullable();
                $t->string('situacao', 12)->default('pendente')->comment('pendente | em_revisao | revisado | descartado');
                $t->unsignedInteger('gerado_por');
                $t->unsignedInteger('revisado_por')->nullable();
                $t->timestamp('revisado_em')->nullable();
                $t->timestamps();
                $t->index(['business_id', 'secao_id', 'situacao'], 'ss_rasc_biz_secao_idx');
                $t->foreign('business_id')->references('id')->on('business');
            });
        }
        if (! Schema::hasTable('ss_avisos_laudo')) {
            Schema::create('ss_avisos_laudo', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->unsignedBigInteger('laudo_id')->unique();
                $t->string('resultado', 40)->comment('enviado | sem_canal | sem_consentimento | sem_contato | ...');
                $t->timestamp('created_at')->useCurrent();
                $t->foreign('business_id')->references('id')->on('business');
            });
        }
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_ss_rascunhos_ia_no_DELETE');
            DB::unprepared("CREATE TRIGGER trg_ss_rascunhos_ia_no_DELETE BEFORE DELETE ON ss_rascunhos_ia FOR EACH ROW
                SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'ss_rascunhos_ia nao se apaga (ADR 0478).'");
            DB::unprepared('DROP TRIGGER IF EXISTS trg_ss_rascunhos_ia_texto_UPDATE');
            DB::unprepared("CREATE TRIGGER trg_ss_rascunhos_ia_texto_UPDATE BEFORE UPDATE ON ss_rascunhos_ia FOR EACH ROW
                BEGIN
                    IF NOT (NEW.texto <=> OLD.texto) OR NOT (NEW.secao_id <=> OLD.secao_id) OR NOT (NEW.business_id <=> OLD.business_id) THEN
                        SIGNAL SQLSTATE '45000' SET MESSAGE_TEXT = 'o texto da IA nao muda: reescreva na secao (ADR 0478).';
                    END IF;
                END");
        }
    }

    public function down(): void
    {
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::unprepared('DROP TRIGGER IF EXISTS trg_ss_rascunhos_ia_no_DELETE');
            DB::unprepared('DROP TRIGGER IF EXISTS trg_ss_rascunhos_ia_texto_UPDATE');
        }
        Schema::dropIfExists('ss_avisos_laudo');
        Schema::dropIfExists('ss_rascunhos_ia');
    }
};
