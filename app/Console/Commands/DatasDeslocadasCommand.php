<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Transaction;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * UC-SUPRI-69 · conta, por empresa, as vendas e compras editadas que ficaram com a data adiantada pelo campo do formulário
 * (US-ESTOQUE-016): ele abria com a diferença do fuso somada (3 horas em Brasília, 4 em Manaus) e cada salvamento a gravava.
 *
 * A prova é o registro de atividade, que guarda a data de antes e a de depois de cada edição: a de depois é a de antes, no
 * mesmo minuto, mais a diferença do fuso. Edições seguidas assim se somam. Data trocada à mão depois encerra a conta: vale o
 * que a pessoa escolheu. Quem adiantou a data de propósito exatamente nessa diferença entra junto, porque o registro é igual.
 *
 * Compra ou venda editada sem nenhum registro de mudança de data, e que está à frente do próprio lançamento em um múltiplo da
 * diferença (até uma hora a menos, o tempo de preencher), sai à parte como suspeita: o formulário antigo de compra já nascia adiantado.
 *
 * Só lê e não tem modo de correção. Saem a empresa e contagens: nenhuma venda, compra, nome ou valor.
 *
 *   php artisan documentos:datas-deslocadas
 *   php artisan documentos:datas-deslocadas --business=98 --json
 */
final class DatasDeslocadasCommand extends Command
{
    protected $signature = 'documentos:datas-deslocadas
        {--business=* : Limita a estes business_id (padrão: todas as empresas)}
        {--json : Saída em JSON}';

    protected $description = 'Conta, por empresa, vendas e compras editadas cuja data foi adiantada pelo formulário (só leitura).';

    private const TIPOS = ['sell' => 'Vendas', 'purchase' => 'Compras'];

    /** @var array<int, string> */
    private array $fusos = [];

    public function handle(): int
    {
        $empresas = array_values(array_filter(array_map('intval', (array) $this->option('business'))));
        // SUPERADMIN: medida da plataforma, de todas as empresas; cada linha sai com a empresa.
        $this->fusos = DB::table('business')->pluck('time_zone', 'id')->map(fn ($f) => in_array($f, timezone_identifiers_list(\DateTimeZone::ALL_WITH_BC), true) ? (string) $f : (string) config('app.timezone'))->all();
        $documentos = fn () => DB::table('transactions as t')->whereIn('t.type', array_keys(self::TIPOS))
            ->when($empresas !== [], fn ($q) => $q->whereIn('t.business_id', $empresas));
        $contagem = [];
        $desde = null;

        $documentos()->whereExists(fn ($q) => $q->from('activity_log as a')->whereColumn('a.subject_id', 't.id')
            ->where('a.subject_type', (new Transaction)->getMorphClass())->whereIn('a.description', ['edited', 'updated']))
            ->select(['t.id', 't.business_id', 't.type', 't.transaction_date', 't.created_at'])
            ->chunkById(500, function ($lote) use (&$contagem, &$desde): void {
                $registros = DB::table('activity_log')->where('subject_type', (new Transaction)->getMorphClass())->whereIn('subject_id', $lote->pluck('id'))
                    ->whereIn('description', ['edited', 'updated'])->orderBy('id')->get(['subject_id', 'description', 'created_at', 'properties'])->groupBy('subject_id');
                foreach ($lote as $doc) {
                    $dele = $registros->get($doc->id, collect());
                    $mudancas = $dele->map(fn (object $r): ?array => $this->mudancaDeData($r, (int) $doc->business_id))->filter()->values()->all();
                    // Baixa de pagamento e etapa também atualizam o documento: só conta quem foi editado ou teve a data mudada.
                    if ($mudancas === [] && ! $dele->contains('description', 'edited')) {
                        continue;
                    }
                    $desde = min(array_filter([$desde, ...array_column($mudancas, 'em')]) ?: [null]);
                    $linha = &$contagem[(int) $doc->business_id][$doc->type];
                    $linha ??= ['editadas' => 0, 'deslocadas' => 0, 'mais_de_uma_vez' => 0, 'mudaram_de_dia' => 0, 'mudaram_de_mes' => 0, 'maior_em_horas' => 0, 'suspeitas_sem_registro' => 0];
                    $linha['editadas']++;
                    $this->contar($linha, $doc, $mudancas);
                    unset($linha);
                }
            }, 't.id', 'id');

        return $this->mostrar($contagem, $desde);
    }

    /** @return array{de: string, para: string, em: string}|null a data de antes e a de depois, quando esta edição a mudou */
    private function mudancaDeData(object $registro, int $empresa): ?array
    {
        $p = json_decode((string) $registro->properties, true);
        $de = $p['old']['transaction_date'] ?? null;
        $para = $p['attributes']['transaction_date'] ?? null;

        if (! is_string($de) || ! is_string($para) || strtotime($de) === false || strtotime($para) === false) {
            return null;
        }
        $mudanca = ['de' => $this->naEmpresa($de, $empresa), 'para' => $this->naEmpresa($para, $empresa), 'em' => (string) $registro->created_at];

        return $mudanca['de'] === $mudanca['para'] ? null : $mudanca;
    }

    /**
     * @param  array<string, int>  $linha
     * @param  list<array{de: string, para: string, em: string}>  $mudancas
     */
    private function contar(array &$linha, object $doc, array $mudancas): void
    {
        $empresa = (int) $doc->business_id;
        $vezes = 0;
        $original = null;
        foreach ($mudancas as $m) {
            $esperada = $this->minuto($m['de'])->addMinutes($this->diferenca($empresa, $m['de']));
            if ($esperada->equalTo($this->minuto($m['para'])) && $esperada->notEqualTo($this->minuto($m['de']))) {
                $original = $vezes === 0 ? $m['de'] : $original;
                $vezes++;
            } else {
                $vezes = 0;
            }
        }
        $atual = (string) $doc->transaction_date;
        if ($vezes === 0) {
            $linha['suspeitas_sem_registro'] += $mudancas === [] && $this->adianteDoLancamento($empresa, $atual, (string) $doc->created_at) ? 1 : 0;

            return;
        }
        // A data de hoje não é a da última edição registrada: alguém a acertou por fora do registro.
        if (! $this->minuto($atual)->equalTo($this->minuto(end($mudancas)['para']))) {
            return;
        }
        $linha['deslocadas']++;
        $linha['mais_de_uma_vez'] += $vezes > 1 ? 1 : 0;
        $linha['mudaram_de_dia'] += substr((string) $original, 0, 10) !== substr($atual, 0, 10) ? 1 : 0;
        $linha['mudaram_de_mes'] += substr((string) $original, 0, 7) !== substr($atual, 0, 7) ? 1 : 0;
        $linha['maior_em_horas'] = max($linha['maior_em_horas'], (int) round($this->minuto((string) $original)->diffInMinutes($this->minuto($atual)) / 60));
    }

    private function adianteDoLancamento(int $empresa, string $data, string $lancada): bool
    {
        $passo = $this->diferenca($empresa, $data);
        if ($lancada === '' || $passo <= 0) {
            return false;
        }
        $minutos = (int) round($this->minuto($lancada)->diffInMinutes($this->minuto($data), false));
        $falta = (int) (ceil($minutos / $passo) * $passo) - $minutos;

        return $minutos > 0 && $falta <= 60;
    }

    private function fuso(int $empresa): string
    {
        return $this->fusos[$empresa] ?? (string) config('app.timezone');
    }

    /** Quanto o formulário somava nesta empresa, em minutos: a distância do fuso dela até o UTC naquele dia. */
    private function diferenca(int $empresa, string $data): int
    {
        return -1 * CarbonImmutable::parse($data, $this->fuso($empresa))->utcOffset();
    }

    /**
     * A data como o banco a guarda. Um registro com a hora em UTC (`...Z`), lido cru, pareceria
     * adiantado na mesma diferença que se procura.
     */
    private function naEmpresa(string $data, int $empresa): string
    {
        return CarbonImmutable::parse($data, $this->fuso($empresa))->setTimezone($this->fuso($empresa))->format('Y-m-d H:i:s');
    }

    /** Só para comparar números: as duas pontas vêm no fuso da empresa. */
    private function minuto(string $data): CarbonImmutable
    {
        return CarbonImmutable::parse($data, 'UTC')->startOfMinute();
    }

    /** @param  array<int, array<string, array<string, int>>>  $contagem */
    private function mostrar(array $contagem, ?string $desde): int
    {
        ksort($contagem);
        if ($this->option('json')) {
            $this->line((string) json_encode(['registro_desde' => $desde, 'empresas' => (object) $contagem], JSON_UNESCAPED_UNICODE));

            return self::SUCCESS;
        }
        if ($contagem === []) {
            $this->info('Nenhuma venda ou compra editada.');

            return self::SUCCESS;
        }
        $linhas = [];
        foreach ($contagem as $empresa => $porTipo) {
            foreach (array_intersect_key(self::TIPOS, $porTipo) as $tipo => $nome) {
                $linhas[] = [$empresa, $nome, ...array_values($porTipo[$tipo])];
            }
        }
        $this->table(['Empresa', 'Documento', 'Editadas', 'Data adiantada', 'Mais de uma vez', 'Mudaram de dia', 'Mudaram de mês', 'Maior, em horas', 'Suspeitas sem registro'], $linhas);
        $this->line('O registro de mudança de data começa em '.($desde === null ? 'nenhum dia: não há mudança registrada' : substr($desde, 0, 10)).'. O que é anterior só aparece como suspeita.');
        $this->warn('Só conta: nada foi alterado.');

        return self::SUCCESS;
    }
}
