<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Modules\NucleoPaciente\Entities\Paciente;

/**
 * Lote N2 (ADR 0466 item 3 · ADR 0485 D6): o paciente passa a ser do NucleoPaciente e
 * `fisio_patients` vira a ficha de fisioterapia dele.
 *
 * 1. Copia cada linha de `fisio_patients` para `np_pacientes` com o MESMO id. Assim
 *    `lc_planos.paciente_id`, `med_*.paciente_id`, `np_*.paciente_id` e os demais `paciente_id`
 *    continuam valendo sem tocar em nenhuma outra tabela. Grava pelo Model do núcleo (ADR 0461 D5).
 * 2. Acrescenta `fisio_patients.paciente_id` e o preenche com o próprio id.
 *
 * - Idempotente: só copia o id que ainda não existe no núcleo e só preenche `paciente_id` vazio.
 * - Não apaga nem altera nenhum dado clínico de `fisio_patients`.
 * - A origem já tem `unique(business_id, contact_id)`, então a cópia não encontra duplicado.
 * - Conferência: a contagem por empresa antes e depois sai no log da migration
 *   (`[N2] empresa X: fisio=N nucleo=M`) e o teste `PacienteComumN2ContratoTest` repete a conta.
 *
 * O banco põe o auto-incremento de `np_pacientes` depois do maior id copiado. Daqui em diante o
 * Fisio cria a ficha com o id do paciente do núcleo (Modules\Fisio\Entities\Patient::booted).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('fisio_patients') || ! Schema::hasTable('np_pacientes')) {
            return;
        }

        $temResponsavel = Schema::hasColumn('fisio_patients', 'responsible_user_id');

        DB::table('fisio_patients')->orderBy('id')->chunkById(500, function ($linhas) use ($temResponsavel) {
            $ids = $linhas->pluck('id')->map(static fn ($id) => (int) $id)->all();
            $jaCopiados = Paciente::withoutGlobalScopes() // SUPERADMIN: migração de todas as empresas, id a id.
                ->whereIn('id', $ids)->pluck('id')->map(static fn ($id) => (int) $id)->all();

            $novos = $linhas->reject(static fn ($l) => in_array((int) $l->id, $jaCopiados, true))
                ->map(static fn ($l) => [
                    'id' => (int) $l->id,
                    'business_id' => (int) $l->business_id,
                    'contact_id' => (int) $l->contact_id,
                    'situacao' => (string) ($l->status ?? 'ativo'),
                    'responsavel_user_id' => $temResponsavel && $l->responsible_user_id !== null ? (int) $l->responsible_user_id : null,
                    'blocked_at' => $l->blocked_at,
                    'created_at' => $l->created_at,
                    'updated_at' => $l->updated_at,
                ])->values()->all();

            if ($novos !== []) {
                Paciente::withoutGlobalScopes()->insert($novos); // SUPERADMIN: idem, cada linha com a empresa da origem.
            }
        });

        if (! Schema::hasColumn('fisio_patients', 'paciente_id')) {
            Schema::table('fisio_patients', function (Blueprint $t) {
                $t->unsignedBigInteger('paciente_id')->nullable()->after('contact_id')
                    ->comment('o paciente do NucleoPaciente (np_pacientes.id); igual ao id desta ficha');
                $t->index(['business_id', 'paciente_id'], 'fisio_patients_biz_paciente_idx');
            });
        }
        DB::table('fisio_patients')->whereNull('paciente_id')->update(['paciente_id' => DB::raw('id')]);

        $this->registrarContagem();
    }

    public function down(): void
    {
        // A cópia em np_pacientes sai com a tabela (migration do núcleo). Aqui só a coluna nova.
        if (Schema::hasTable('fisio_patients') && Schema::hasColumn('fisio_patients', 'paciente_id')) {
            Schema::table('fisio_patients', function (Blueprint $t) {
                $t->dropIndex('fisio_patients_biz_paciente_idx');
                $t->dropColumn('paciente_id');
            });
        }
    }

    /** Contagem por empresa, origem × núcleo, no log da migration. Só números, nenhum dado pessoal. */
    private function registrarContagem(): void
    {
        $fisio = DB::table('fisio_patients')->select('business_id', DB::raw('COUNT(*) AS n'))->groupBy('business_id')->pluck('n', 'business_id');
        $nucleo = Paciente::withoutGlobalScopes() // SUPERADMIN: conferência de todas as empresas.
            ->select('business_id', DB::raw('COUNT(*) AS n'))->groupBy('business_id')->pluck('n', 'business_id');
        foreach ($fisio as $biz => $n) {
            $m = (int) ($nucleo[$biz] ?? 0);
            logger()->info(sprintf('[N2] empresa %d: fisio=%d nucleo=%d%s', (int) $biz, (int) $n, $m, $m < (int) $n ? ' (FALTA)' : ''));
        }
    }
};
