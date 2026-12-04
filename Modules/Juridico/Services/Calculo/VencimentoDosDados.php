<?php

namespace Modules\Juridico\Services\Calculo;

use DateTimeImmutable;

/**
 * Diz até quando os dados oficiais do cálculo (US-JURIDICO-009) cobrem um benefício que começa hoje, e o que vence.
 *
 * Por que existe: os dados mudam por calendário e ninguém é avisado.
 *  - índice de correção: o MPS publica a tabela do mês por volta do dia 15 (INPC do mês anterior); sem ela o cálculo
 *    da DIB do mês para dizendo o que falta — o advogado fica sem cálculo;
 *  - teto e salário mínimo: reajuste em janeiro. ⚠ Aqui o erro é SILENCIOSO: Tabelas::vigente() segue usando o
 *    valor do ano anterior. É o item mais perigoso, por isso vence já no fim de janeiro;
 *  - tábua do IBGE: a do ano A vale para DIB de 01/12/(A+1) a 30/11/(A+2); a nova sai no fim de novembro.
 *
 * Puro: recebe a data de hoje e as Tabelas, não lê banco. Situações: ok · aviso (vence em até $diasAviso) · vencido.
 */
final class VencimentoDosDados
{
    public const OK = 'ok';

    public const AVISO = 'aviso';

    public const VENCIDO = 'vencido';

    /** Dia do mês a partir do qual a tabela do MPS do mês já devia estar transcrita (sai por volta do dia 15). */
    public const DIA_LIMITE_INDICE = 20;

    /** Dia de janeiro a partir do qual o teto e o mínimo do ano já deviam estar transcritos (portaria sai até ~dia 12). */
    public const DIA_LIMITE_REAJUSTE = 20;

    public function __construct(private readonly Tabelas $tabelas, private readonly int $diasAviso = 30) {}

    /**
     * @return list<array{dado: string, coberto_ate: string, situacao: string, como_resolver: string}>
     */
    public function verificar(DateTimeImmutable $hoje): array
    {
        return [$this->indices($hoje), $this->reajuste($hoje, 'teto', 'teto do RGPS'), $this->reajuste($hoje, 'salario_minimo', 'salário mínimo'), $this->tabua($hoje)];
    }

    /** @param list<array{situacao: string}> $itens */
    public static function pior(array $itens): string
    {
        $s = array_column($itens, 'situacao');

        return in_array(self::VENCIDO, $s, true) ? self::VENCIDO : (in_array(self::AVISO, $s, true) ? self::AVISO : self::OK);
    }

    /** Última DIB (mês) que o cálculo consegue corrigir: a maior entre a tabela oficial mais recente e o último índice + 1. */
    public function ultimaDibCoberta(): string
    {
        $oficial = array_keys((array) ($this->tabelas->arquivo('correcao_oficial')['tabelas'] ?? []));
        $mensal = array_keys((array) $this->tabelas->arquivo('indices_correcao')['mensal']);
        sort($oficial);
        sort($mensal);
        $porIndice = $mensal === [] ? '0000-00' : Tempo::proximaCompetencia((string) end($mensal));
        $porTabela = $oficial === [] ? '0000-00' : (string) end($oficial);

        return max($porIndice, $porTabela);
    }

    private function indices(DateTimeImmutable $hoje): array
    {
        $coberta = $this->ultimaDibCoberta();
        $mes = $hoje->format('Y-m');
        $proximo = Tempo::proximaCompetencia($mes);
        if ($coberta >= $proximo) {
            $situacao = self::OK;
        } elseif ($coberta >= $mes) {
            // O mês de hoje está coberto; o seguinte só existe depois do dia ~15 dele — avisa quando a virada se aproxima.
            $situacao = (int) $hoje->format('t') - (int) $hoje->format('j') < 5 ? self::AVISO : self::OK;
        } elseif ($coberta >= $hoje->modify('first day of last month')->format('Y-m')) {
            // Falta só o mês corrente: a tabela dele sai por volta do dia 15 — aviso até o dia 20, depois vencido.
            $situacao = (int) $hoje->format('j') >= self::DIA_LIMITE_INDICE ? self::VENCIDO : self::AVISO;
        } else {
            $situacao = self::VENCIDO; // dois meses ou mais para trás
        }

        return [
            'dado' => 'índice de correção (tabela mensal do MPS)',
            'coberto_ate' => "benefícios com início até {$coberta}",
            'situacao' => $situacao,
            'como_resolver' => 'transcrever a tabela do mês do MPS em correcao_oficial.php e o INPC do mês anterior em indices_correcao.php (tarefa mensal do dia 16)',
        ];
    }

    private function reajuste(DateTimeImmutable $hoje, string $chave, string $nome): array
    {
        $serie = array_keys((array) $this->tabelas->arquivo('teto_e_minimo')[$chave]);
        sort($serie);
        $ultima = (string) end($serie);
        $ano = (int) $hoje->format('Y');
        $temDoAno = substr($ultima, 0, 4) >= (string) $ano;
        if ($temDoAno) {
            $situacao = self::OK;
        } elseif ((int) $hoje->format('n') === 1 && (int) $hoje->format('j') < self::DIA_LIMITE_REAJUSTE) {
            $situacao = self::AVISO;
        } else {
            $situacao = self::VENCIDO;
        }

        return [
            'dado' => $nome,
            'coberto_ate' => "último reajuste transcrito: {$ultima}",
            'situacao' => $situacao,
            'como_resolver' => "transcrever o reajuste de {$ano} (portaria interministerial MPS/MF de janeiro) em teto_e_minimo.php — sem isso o cálculo usa o valor do ano anterior sem avisar",
        ];
    }

    private function tabua(DateTimeImmutable $hoje): array
    {
        $anos = array_map('intval', array_keys((array) $this->tabelas->arquivo('tabuas_mortalidade')['tabuas']));
        $ultima = $anos === [] ? 0 : max($anos);
        $fim = new DateTimeImmutable(($ultima + 2) . '-11-30');
        if ($hoje > $fim) {
            $situacao = self::VENCIDO;
        } else {
            $situacao = (int) $hoje->diff($fim)->days <= $this->diasAviso ? self::AVISO : self::OK;
        }

        return [
            'dado' => 'tábua de mortalidade do IBGE',
            'coberto_ate' => "tábua {$ultima}: benefícios com início até {$fim->format('Y-m-d')}",
            'situacao' => $situacao,
            'como_resolver' => 'transcrever a tábua nova do IBGE (sai no fim de novembro) em tabuas_mortalidade.php, idades 40 a 80',
        ];
    }
}
