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
 * linha por cliente: {"documento", "codigo", "valor", "dia", "confere"}. O valor é o da mensalidade
 * em vigor no Delphi, com ponto decimal e 2 casas; `confere` diz se ele bate com o FINANCEIRO do
 * Delphi (a dupla prova). Com --so-conferidos, quem não confere fica fora, na situação
 * `divergente_delphi`, para revisão. O arquivo pode chegar por stdin (`-`).
 *
 * Nasce PAUSADA por padrão ([W] 2026-12-21, "grava pausadas até a virada"): o rb:generate-invoices
 * e o Pix Automático só olham assinatura `active`, então nada é faturado até alguém despausar.
 * `--status=active` grava ativa. Despausar o lote, na virada: `--despausar=<lote>` mostra; com
 * --apply, passa as pausadas do lote para `active` (o mesmo que o botão Reativar da tela faz).
 * O caminho inverso, para um lote gravado ativo por engano: `--pausar=<lote>` mostra; com --apply,
 * passa para `paused` só as `active` do lote que ainda não têm fatura.
 *
 * Toda assinatura gravada leva `metadata.origem.lote` (--lote). Para desfazer um lote:
 * `--desfazer=<lote>` mostra o que sai; com --apply, apaga (soft delete) as assinaturas do lote que
 * ainda não têm fatura. Assinatura com fatura fica e aparece na lista.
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
                            {--so-conferidos : só lança quem tem "confere": true (valor igual nas duas fontes do Delphi)}
                            {--lote= : identificador do lote, gravado em metadata.origem.lote (obrigatório com --apply)}
                            {--desfazer= : lote a desfazer (soft delete das assinaturas do lote sem fatura)}
                            {--status=paused : status com que a assinatura nasce: paused (padrão) ou active}
                            {--despausar= : lote a despausar (paused → active), na virada}
                            {--pausar= : lote a pausar (active sem fatura → paused)}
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

        $despausar = trim((string) $this->option('despausar'));
        if ($despausar !== '') {
            return $this->despausarLote($biz, $despausar);
        }

        $pausar = trim((string) $this->option('pausar'));
        if ($pausar !== '') {
            return $this->pausarLote($biz, $pausar);
        }

        $status = (string) $this->option('status');
        if (! in_array($status, ['paused', 'active'], true)) {
            $this->error('--status aceita paused ou active.');

            return self::FAILURE;
        }

        $desfazer = trim((string) $this->option('desfazer'));
        if ($desfazer !== '') {
            return $this->desfazerLote($biz, $desfazer);
        }

        $lote = trim((string) $this->option('lote'));
        if ($this->option('apply') && ! preg_match('/^[A-Za-z0-9._-]{3,64}$/', $lote)) {
            $this->error('Com --apply, informe --lote=<id> (3 a 64 caracteres: letras, números, ponto, hífen).');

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
        $plano = $this->planejar($biz, $linhas, $inicio, $pular, (bool) $this->option('so-conferidos'));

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

        $criadas = DB::transaction(function () use ($biz, $criar, $servico, $lote, $status) {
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
                    'status'              => $status,
                    'paused_at'           => $status === 'paused' ? now() : null,
                    'start_date'          => $p['vencimento'],
                    'next_due_date'       => $p['vencimento'],
                    'billing_anchor_date' => $p['vencimento'],
                    'payment_method'      => 'boleto',
                    'metadata'            => NotaDaAssinatura::aplicar([
                        'valor'       => $p['valor'],
                        'ciclo'       => 'mensal',
                        'created_via' => 'rb:lancar-assinaturas-legado',
                        'origem'      => ['fonte' => self::ORIGEM, 'codigo' => $p['codigo'], 'lote' => $lote],
                    ], ['tipo' => 'nfse', 'servico' => $servico]),
                ]);
                $n++;
            }

            return $n;
        });

        $this->info(sprintf('%d assinatura(s) gravada(s) no lote %s, status %s.', $criadas, $lote, $status));

        return self::SUCCESS;
    }

    /**
     * @param  list<array<string, mixed>>  $linhas
     * @param  list<string>  $pular
     * @return list<array<string, mixed>>
     */
    private function planejar(int $biz, array $linhas, string $inicio, array $pular, bool $soConferidos): array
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
            if ($soConferidos && ($l['confere'] ?? null) !== true) {
                $plano[] = $p + ['situacao' => 'divergente_delphi'];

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

    private function desfazerLote(int $biz, string $lote): int
    {
        $subs = DB::table('rb_subscriptions')
            ->where('business_id', $biz)->whereNull('deleted_at')
            ->where('metadata->origem->fonte', self::ORIGEM)
            ->where('metadata->origem->lote', $lote)
            ->orderBy('id')->get(['id', 'contact_id']);
        $comFatura = DB::table('rb_invoices')->where('business_id', $biz)
            ->whereIn('subscription_id', $subs->pluck('id'))->distinct()->pluck('subscription_id')->all();
        $sair = $subs->reject(fn ($s) => in_array((int) $s->id, array_map('intval', $comFatura), true))->pluck('id')->all();

        $this->line(sprintf('  lote %s: %d assinatura(s); %d sem fatura (saem), %d com fatura (ficam)',
            $lote, $subs->count(), count($sair), count($comFatura)));
        if ($comFatura !== []) {
            $this->line('  com fatura: '.implode(', ', $comFatura));
        }
        if (! $this->option('apply')) {
            $this->info('Simulação: nada foi apagado. Rode de novo com --apply para desfazer.');

            return self::SUCCESS;
        }
        $n = DB::table('rb_subscriptions')->where('business_id', $biz)->whereIn('id', $sair)
            ->update(['deleted_at' => now(), 'updated_at' => now()]);
        $this->info(sprintf('%d assinatura(s) do lote %s apagada(s).', $n, $lote));

        return self::SUCCESS;
    }

    private function despausarLote(int $biz, string $lote): int
    {
        $q = fn () => DB::table('rb_subscriptions')
            ->where('business_id', $biz)->whereNull('deleted_at')->where('status', 'paused')
            ->where('metadata->origem->fonte', self::ORIGEM)
            ->where('metadata->origem->lote', $lote);
        $n = $q()->count();
        $vencido = $q()->whereDate('next_due_date', '<', now()->toDateString())->count();
        $this->line(sprintf('  lote %s: %d assinatura(s) pausada(s); %d com 1ª cobrança já vencida', $lote, $n, $vencido));
        if (! $this->option('apply')) {
            $this->info('Simulação: nada foi despausado. Rode de novo com --apply para despausar.');

            return self::SUCCESS;
        }
        $feitas = $q()->update(['status' => 'active', 'paused_at' => null, 'paused_until' => null, 'updated_at' => now()]);
        $this->info(sprintf('%d assinatura(s) do lote %s despausada(s).', $feitas, $lote));

        return self::SUCCESS;
    }

    private function pausarLote(int $biz, string $lote): int
    {
        $subs = DB::table('rb_subscriptions')
            ->where('business_id', $biz)->whereNull('deleted_at')->where('status', 'active')
            ->where('metadata->origem->fonte', self::ORIGEM)
            ->where('metadata->origem->lote', $lote)
            ->orderBy('id')->pluck('id')->map(fn ($id) => (int) $id)->all();
        $comFatura = DB::table('rb_invoices')->where('business_id', $biz)
            ->whereIn('subscription_id', $subs)->distinct()->pluck('subscription_id')
            ->map(fn ($id) => (int) $id)->all();
        $pausar = array_values(array_diff($subs, $comFatura));

        $this->line(sprintf('  lote %s: %d assinatura(s) ativa(s); %d sem fatura (pausam), %d com fatura (ficam)',
            $lote, count($subs), count($pausar), count($comFatura)));
        if ($comFatura !== []) {
            $this->line('  com fatura: '.implode(', ', $comFatura));
        }
        if (! $this->option('apply')) {
            $this->info('Simulação: nada foi pausado. Rode de novo com --apply para pausar.');

            return self::SUCCESS;
        }
        $feitas = DB::table('rb_subscriptions')->where('business_id', $biz)->where('status', 'active')
            ->whereIn('id', $pausar)
            ->update(['status' => 'paused', 'paused_at' => now(), 'updated_at' => now()]);
        $this->info(sprintf('%d assinatura(s) do lote %s pausada(s).', $feitas, $lote));

        return self::SUCCESS;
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
