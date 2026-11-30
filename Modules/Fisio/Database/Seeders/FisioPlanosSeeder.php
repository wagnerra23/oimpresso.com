<?php

declare(strict_types=1);

namespace Modules\Fisio\Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Schema;
use Modules\Fisio\Services\FisioAcesso;
use Modules\Superadmin\Entities\Package;

/**
 * Planos do Fisio no Superadmin (US-FISIO-025), com nomes e preços do protótipo
 * `prototipo-ui/cowork/Wagner/prototipos/fisio/Planos.dc.html` ("preços de lançamento, a validar
 * no piloto"). Nascem INATIVOS: [W] confere preço e texto e liga em Superadmin › Pacotes.
 *
 * Grava pelo Model do dono (`Modules\Superadmin\Entities\Package`), nunca por `DB::table`
 * (catraca de acoplamento por tabela do catalog-graph): mantém o cast de `custom_permissions`,
 * o SoftDeletes e o log de atividade do Superadmin.
 *
 * Idempotente pelo nome; não mexe em pacote que já existe (o que [W] editou na tela fica).
 * Rodar: php artisan db:seed --class="Modules\Fisio\Database\Seeders\FisioPlanosSeeder"
 */
class FisioPlanosSeeder extends Seeder
{
    public function run(): void
    {
        if (! Schema::hasTable('packages')) {
            return;
        }

        $gratis = [FisioAcesso::PACOTE => '1', FisioAcesso::PLANO_GRATIS => '1'];
        $pago = [FisioAcesso::PACOTE => '1'];
        $comNfse = [FisioAcesso::PACOTE => '1', 'nfse_module' => '1'];

        // [nome, descrição, preço, intervalo, permissões, ordem] — o preço fica só no campo `price`.
        $planos = [
            ['Fisio Grátis', 'Até 5 pacientes, com o link enviado pelo seu WhatsApp. Biblioteca, protocolos-modelo, portal do paciente, check-in de dor, jogo de constância e painel com a fila de atenção.', 0, 'months', $gratis, 10],
            ['Fisio Profissional', 'Tudo do Grátis, mais de 5 pacientes, lembrete diário automático no WhatsApp, agenda com confirmação e lista de espera, laudo de evolução em PDF.', 59, 'months', $pago, 20],
            ['Fisio Profissional anual', 'O plano Profissional cobrado por ano, com desconto sobre o mensal.', 588, 'years', $pago, 21],
            ['Fisio Profissional + NFS-e', 'O plano Profissional com a NFS-e de fisioterapia já classificada (IBS/CBS, NBS 1.2301.92.00).', 88, 'months', $comNfse, 22],
            ['Fisio Estudante e recém-formado', 'O plano Profissional pela metade, com comprovante de matrícula ou de registro recente.', 29.50, 'months', $pago, 30],
            ['Fisio Estudante e recém-formado anual', 'O plano de estudante cobrado por ano, com desconto sobre o mensal.', 294, 'years', $pago, 31],
        ];

        foreach ($planos as [$nome, $descricao, $preco, $intervalo, $permissoes, $ordem]) {
            if (Package::query()->where('name', $nome)->exists()) {
                continue;
            }
            Package::query()->create([
                'name' => $nome,
                'description' => $descricao,
                'location_count' => 1,
                'user_count' => 0,
                'product_count' => 0,
                'invoice_count' => 0,
                'interval' => $intervalo,
                'interval_count' => 1,
                'trial_days' => $preco > 0 ? 14 : 0,
                'price' => $preco,
                'custom_permissions' => $permissoes,
                'created_by' => 1,
                'sort_order' => $ordem,
                'is_active' => 0,
                'is_private' => 0,
                'is_one_time' => 0,
                'enable_custom_link' => 0,
            ]);
        }
    }
}
