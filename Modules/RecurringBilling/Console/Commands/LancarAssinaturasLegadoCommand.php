<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Services\EmpresaDeCobranca;
use Modules\RecurringBilling\Services\NotaDaAssinatura;

/**
 * Lança uma assinatura mensal por cliente a partir das mensalidades do Delphi
 * ([W] 2026-12-21: "lance as assinaturas da 247 com simulação").
 *
 * A entrada é o JSON que `scripts/legacy-migration/extrair-mensalidades-delphi.py` gera, uma
 * linha por cliente: {"documento", "codigo", "valor", "dia"}. O valor é o da mensalidade em
 * vigor no Delphi, com ponto decimal e 2 casas. O arquivo pode chegar por stdin (`-`).
 *
 * Sem --apply só mostra o que gravaria (regra mestre de valor: antes→depois e "sim" do [W]
 * antes de gravar). Só age em empresa que assina o pacote "Cobrança recorrente com NFS-e".
 * Idempotente: cliente que já tem assinatura não cancelada fica como está.
 *
 * A assinatura nasce como a tela grava (RecurringBillingController@store): valor e ciclo em
 * metadata, sem plano, nota NFS-e com o serviço informado. A emissão automática da nota segue a
 * flag fiscal.nfse_fatura_recorrente_business_ids; este comando não mexe nela.
 *
 *   php artisan rb:lancar-assinaturas-legado 247 - --inicio=2027-01 --pular=60-4,64-4 < mensalidades.json
 */
class LancarAssinaturasLegadoCommand extends Command
{
    protected $signature = 'rb:lancar-assinaturas-legado
                            {business : business_id da empresa de cobrança}
                            {arquivo : JSON gerado pelo extrair-mensalidades-delphi.py ("-" = stdin)}
                            {--inicio= : mês da 1ª cobrança, AAAA-MM}
                            {--servico=1.05 : item da LC 116 da NFS-e da assinatura}
                            {--pular= : códigos do Delphi que ficam fora, separados por vírgula}
                            {--apply : grava; sem esta flag só mostra o que gravaria}';

    protected $description = 'Lança as assinaturas mensais dos clientes importados do Delphi (simulação por padrão).';

    public const ORIGEM = 'delphi:mensalidade';

    public function handle(): int
    {
        $biz = (int) $this->argument('business');
        if (! $this->assinaPacoteDeCobranca($biz)) {
            $this->error('A empresa não assina o pacote "'.EmpresaDeCobranca::PACOTE_NOME.'". Nada foi feito.');

            return self::FAILURE;
        }

        $inicio = (string) $this->option('inicio');
        if (! preg_match('/^\d{4}-(0[1-9]|1[0-2])$/', $inicio)) {
            $this->error('Informe --inicio=AAAA-MM (mês da 1ª cobrança).');

            return self::FAILURE;
        }
        $servico = trim((string) $this->option('servico'));
        if (! preg_match('/^\d{1,2}\.\d{2}$/', $servico)) {
            $this->error('--servico no formato da LC 116, ex.: 1.05.');

            return self::FAILURE;
        }

        $linhas = $this->lerArquivo((string) $this->argument('arquivo'));
        if ($linhas === null) {
            return self::FAILURE;
        }

        $pular = array_filter(array_map('trim', explode(',', (string) $this->option('pular'))));
        $plano = $this->planejar($biz, $linhas, $inicio, $pular);

        $this->table(
            ['Linha', 'Código Delphi', 'Cliente (id)', 'Valor', 'Dia', '1ª cobrança', 'Situação'],
            array_map(fn (array $p) => [$p['linha'], $p['codigo'], $p['contact_id'] ?? '-', $p['valor'] ?? '-',
                $p['dia'] ?? '-', $p['vencimento'] ?? '-', $p['situacao']], $plano),
        );

        $criar = array_values(array_filter($plano, fn (array $p) => $p['situacao'] === 'criar'));
        $total = array_reduce($criar, fn (int $s, array $p) => $s + self::centavos((string) $p['valor']), 0);
        $porSituacao = array_count_values(array_column($plano, 'situacao'));
        ksort($porSituacao);
        foreach ($porSituacao as $situacao => $n) {
            $this->line(sprintf('  %s: %d', $situacao, $n));
        }
        $this->line(sprintf('  total mensal das que serão criadas: %s', number_format($total / 100, 2, '.', '')));

        if (! $this->option('apply')) {
            $this->info('Simulação: nada foi gravado. Rode de novo com --apply para gravar.');

            return self::SUCCESS;
        }

        $criadas = DB::transaction(function () use ($biz, $criar, $servico) {
            $n = 0;
            foreach ($criar as $p) {
                // Revalida dentro da transação: outra execução pode ter criado nesse meio-tempo.
                if ($this->temAssinaturaViva($biz, (int) $p['contact_id'])) {
                    continue;
                }
                Subscription::create([
                    'business_id'         => $biz,
                    'plan_id'             => null,
                    'contact_id'          => (int) $p['contact_id'],
                    'status'              => 'active',
                    'start_date'          => $p['vencimento'],
                    'next_due_date'       => $p['vencimento'],
                    'billing_anchor_date' => $p['vencimento'],
                    'payment_method'      => 'boleto',
                    'metadata'            => NotaDaAssinatura::aplicar([
                        'valor'       => $p['valor'],
                        'ciclo'       => 'mensal',
                        'created_via' => 'rb:lancar-assinaturas-legado',
                        'origem'      => ['fonte' => self::ORIGEM, 'codigo' => $p['codigo']],
                    ], ['tipo' => 'nfse', 'servico' => $servico]),
                ]);
                $n++;
            }

            return $n;
        });

        $this->info(sprintf('%d assinatura(s) gravada(s).', $criadas));

        return self::SUCCESS;
    }

    /**
     * @param  list<array<string, mixed>>  $linhas
     * @param  list<string>  $pular
     * @return list<array<string, mixed>>
     */
    private function planejar(int $biz, array $linhas, string $inicio, array $pular): array
    {
        $mes = Carbon::createFromFormat('Y-m-d', $inicio.'-01')->startOfDay();
        $vistos = [];
        $plano = [];
        foreach ($linhas as $i => $l) {
            $codigo = trim((string) ($l['codigo'] ?? ''));
            $doc = preg_replace('/\D/', '', (string) ($l['documento'] ?? ''));
            $valor = trim((string) ($l['valor'] ?? ''));
            $dia = $l['dia'] ?? null;
            $p = ['linha' => $i + 1, 'codigo' => $codigo, 'valor' => $valor, 'dia' => $dia];

            if (in_array($codigo, $pular, true)) {
                $plano[] = $p + ['situacao' => 'pulado'];

                continue;
            }
            if (! preg_match('/^\d{1,7}(\.\d{1,2})?$/', $valor) || self::centavos($valor) <= 0
                || ! is_int($dia) || $dia < 1 || $dia > 31 || ! in_array(strlen($doc), [11, 14], true)) {
                $plano[] = $p + ['situacao' => 'linha_invalida'];

                continue;
            }
            if (isset($vistos[$doc])) {
                $plano[] = $p + ['situacao' => 'cliente_repetido_no_arquivo'];

                continue;
            }
            $vistos[$doc] = true;

            $contato = DB::table('contacts')
                ->where('business_id', $biz)->whereNull('deleted_at')->where('legacy_id', $doc)
                ->first(['id', 'contact_status']);
            if (! $contato) {
                $plano[] = $p + ['situacao' => 'cliente_nao_encontrado'];

                continue;
            }
            $p['contact_id'] = (int) $contato->id;
            if ($contato->contact_status !== 'active') {
                $plano[] = $p + ['situacao' => 'cliente_inativo'];

                continue;
            }
            if ($this->temAssinaturaViva($biz, (int) $contato->id)) {
                $plano[] = $p + ['situacao' => 'ja_tem_assinatura'];

                continue;
            }
            $p['valor'] = number_format(self::centavos($valor) / 100, 2, '.', '');
            $p['vencimento'] = $mes->copy()->day(min($dia, $mes->daysInMonth))->toDateString();
            $plano[] = $p + ['situacao' => 'criar'];
        }

        return $plano;
    }

    private function temAssinaturaViva(int $biz, int $contactId): bool
    {
        return DB::table('rb_subscriptions')
            ->where('business_id', $biz)->where('contact_id', $contactId)
            ->whereNull('deleted_at')->where('status', '!=', 'canceled')
            ->exists();
    }

    /** @return list<array<string, mixed>>|null */
    private function lerArquivo(string $arquivo): ?array
    {
        $bruto = $arquivo === '-' ? stream_get_contents(STDIN) : (is_file($arquivo) ? file_get_contents($arquivo) : false);
        if ($bruto === false) {
            $this->error('Arquivo não encontrado.');

            return null;
        }
        $dados = json_decode((string) $bruto, true);
        if (! is_array($dados) || ! array_is_list($dados)) {
            $this->error('O arquivo precisa ser uma lista JSON de {documento, codigo, valor, dia}.');

            return null;
        }

        return $dados;
    }

    private function assinaPacoteDeCobranca(int $biz): bool
    {
        return $biz > 0 && DB::table('subscriptions as s')
            ->join('packages as p', 'p.id', '=', 's.package_id')
            ->where('s.business_id', $biz)->where('s.status', 'approved')->whereNull('s.deleted_at')
            ->where('p.name', EmpresaDeCobranca::PACOTE_NOME)->exists();
    }

    /** "123.4" → 12340, sem passar por float. */
    private static function centavos(string $valor): int
    {
        [$int, $dec] = array_pad(explode('.', $valor, 2), 2, '');

        return (int) $int * 100 + (int) str_pad(substr($dec, 0, 2), 2, '0');
    }
}
