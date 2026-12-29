<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Console\Commands;

use Illuminate\Console\Command;
use Modules\RecurringBilling\Services\EmpresaDeCobranca;

/**
 * Cria a empresa que cobra as mensalidades de outra empresa do grupo, com o mesmo CNPJ.
 *
 * Sem --confirm só mostra o plano (sim/não e ids, nunca dado fiscal). Idempotente: rodar de novo
 * devolve a empresa que já existe. Criar empresa em produção exige o sim do [W].
 *
 *   php artisan rb:criar-empresa-cobranca 1 --nome="WR2 Cobrança" --cidade="Tubarão" --uf=SC
 *   php artisan rb:criar-empresa-cobranca 1 --nome="WR2 Cobrança" --cidade="Tubarão" --uf=SC --confirm
 */
class CriarEmpresaDeCobrancaCommand extends Command
{
    protected $signature = 'rb:criar-empresa-cobranca
                            {origem : business_id da empresa cujo CNPJ, dados fiscais e certificado são copiados}
                            {--nome= : nome da empresa nova}
                            {--cidade= : cidade da empresa nova}
                            {--uf=SC : UF da empresa nova}
                            {--usuario=cobranca.recorrente : usuário do dono (sem e-mail, senha aleatória)}
                            {--email= : e-mail do dono (opcional)}
                            {--criado-por=1 : user_id do superadmin que cria}
                            {--confirm : cria de fato; sem esta flag só mostra o plano}';

    protected $description = 'Cria a empresa de cobrança recorrente com o mesmo CNPJ, dados fiscais e certificado da origem (idempotente; sem --confirm só mostra o plano).';

    public function handle(EmpresaDeCobranca $empresas): int
    {
        $origem = (int) $this->argument('origem');
        $nome = trim((string) $this->option('nome'));
        $cidade = trim((string) $this->option('cidade'));
        if ($origem <= 0 || $nome === '' || $cidade === '') {
            $this->error('Informe a origem, --nome e --cidade.');

            return self::FAILURE;
        }

        $plano = $empresas->plano($origem);
        $this->table(['item', 'valor'], [
            ['origem', $plano['origem']],
            ['origem tem CNPJ', $plano['origem_tem_cnpj'] ? 'sim' : 'não'],
            ['empresa de cobrança já existe', $plano['existente'] ?? 'não'],
            ['pacote "'.EmpresaDeCobranca::PACOTE_NOME.'"', $plano['pacote'] ?? 'será criado'],
            ['certificado ativo na origem', $plano['certificado_ativo'] ? 'sim' : 'não'],
            ['arquivo do certificado no disco', $plano['arquivo_do_certificado'] ? 'sim' : 'não'],
        ]);

        if (! $this->option('confirm')) {
            $this->info('Plano apenas. Nada foi gravado. Use --confirm para criar.');

            return self::SUCCESS;
        }

        $email = trim((string) $this->option('email'));
        $r = $empresas->criar($origem, [
            'nome' => $nome,
            'cidade' => $cidade,
            'uf' => strtoupper((string) $this->option('uf')),
            'usuario' => (string) $this->option('usuario'),
            'email' => $email === '' ? null : $email,
        ], (int) $this->option('criado-por'));

        $this->info(sprintf(
            'Empresa %d %s · pacote %s · certificado %s.',
            $r['business_id'],
            $r['criada'] ? 'criada' : 'já existia (nada alterado)',
            $r['pacote_criado'] ? 'criado' : 'existente',
            $r['certificado_copiado'] ? 'copiado' : 'não copiado',
        ));

        return self::SUCCESS;
    }
}
