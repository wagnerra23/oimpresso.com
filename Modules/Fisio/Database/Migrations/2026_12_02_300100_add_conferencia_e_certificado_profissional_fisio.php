<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Documentos da clínica, segunda leva (US-FISIO-090):
 *
 *  - índice no `hash` de `fisio_issued_documents`: a página pública de conferência (QR no PDF)
 *    acha a emissão pelo código SHA-256 impresso;
 *  - `fisio_professional_certificates`: o A1 PESSOAL (e-CPF) do fisioterapeuta, para o documento
 *    sair assinado por quem emitiu. Uma linha por empresa e usuário. PFX e senha ficam cifrados
 *    com a chave da aplicação (cast `encrypted`) e nunca vão para log; sem linha, vale o A1 da
 *    empresa (Modules/NfeBrasil).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('fisio_issued_documents') && ! Schema::hasIndex('fisio_issued_documents', 'fisio_issued_docs_hash_idx')) {
            Schema::table('fisio_issued_documents', function (Blueprint $t) {
                $t->index('hash', 'fisio_issued_docs_hash_idx');
            });
        }

        if (! Schema::hasTable('fisio_professional_certificates')) {
            Schema::create('fisio_professional_certificates', function (Blueprint $t) {
                $t->id();
                $t->unsignedInteger('business_id')->index();
                $t->unsignedInteger('user_id');
                $t->longText('pfx')->comment('PFX em base64, cifrado (cast encrypted)');
                $t->text('senha')->comment('cifrada (cast encrypted)');
                $t->string('titular', 200);
                $t->timestamp('valid_until')->nullable();
                $t->timestamps();
                $t->unique(['business_id', 'user_id'], 'fisio_prof_cert_biz_user_uq');
                $t->foreign('business_id')->references('id')->on('business');
                $t->foreign('user_id')->references('id')->on('users');
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('fisio_professional_certificates');
        if (Schema::hasTable('fisio_issued_documents') && Schema::hasIndex('fisio_issued_documents', 'fisio_issued_docs_hash_idx')) {
            Schema::table('fisio_issued_documents', function (Blueprint $t) {
                $t->dropIndex('fisio_issued_docs_hash_idx');
            });
        }
    }
};
