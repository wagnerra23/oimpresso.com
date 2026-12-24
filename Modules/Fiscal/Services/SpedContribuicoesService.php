<?php

declare(strict_types=1);

namespace Modules\Fiscal\Services;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Modules\Fiscal\Services\Sped\NotaNoSped;
use Modules\NfeBrasil\Models\NfeEmissao;
use Modules\NfeBrasil\Services\Funcoes\FuncoesDoFiscal;
use Modules\NFSe\Models\NfseEmissao;
use Modules\NFSe\Models\NfseProviderConfig;
use RuntimeException;

/**
 * EFD-Contribuições do Lucro Presumido, regime cumulativo pelo detalhe dos documentos (0110: 2, 1 e 9). O PIS e a Cofins
 * de cada produto vêm do XML autorizado; o do serviço é a alíquota cumulativa sobre o valor da NFS-e, que não traz o
 * imposto do prestador. Desligado por empresa (função `sped_contribuicoes`).
 *
 * O Lucro Real fica de fora de propósito: ali o arquivo é, na maior parte, o crédito das compras, e o que dá crédito é
 * decisão do contador. O Simples não entrega este arquivo. Do Guia Prático da EFD-Contribuições, versão 006 do leiaute.
 */
class SpedContribuicoesService extends SpedDasNotasService
{
    /** Regime cumulativo (Lei 9.718/1998 e Lei 9.715/1998), em centésimos de ponto. */
    private const PIS = 65;

    private const COFINS = 300;

    /** Situações em que há receita sem contribuição a pagar: bloco M400 e M800. */
    private const SEM_CONTRIBUICAO = ['04', '05', '06', '07', '08', '09'];

    /** @var array<string,array{receita:int,bc:int}> por "tributo|cst|alíquota" */
    private array $receitas = [];

    /** @var array{receita:int,pis:int,cofins:int} em centavos */
    private array $resumo = ['receita' => 0, 'pis' => 0, 'cofins' => 0];

    /** O que o arquivo declara, em centavos. Vale depois de `gerar()`. @return array{receita:int,pis:int,cofins:int} */
    public function resumo(): array
    {
        return $this->resumo;
    }

    protected function gerarInterno(int $businessId, int $ano, int $mes): string
    {
        $this->validar($businessId, $ano, $mes);
        $ini = CarbonImmutable::create($ano, $mes, 1)->startOfMonth();
        $fim = $ini->endOfMonth();
        $this->conferirRegime($businessId, $ini);
        $this->pendencias = [];
        $this->receitas = [];
        $this->ajustes = array_intersect_key(FuncoesDoFiscal::ajustes($businessId), $this->ajustes);
        $business = $this->carregarBusiness($businessId) ?? throw new RuntimeException("Business {$businessId} não encontrado.");
        $cnpj = (string) preg_replace('/\D/', '', (string) $business->tax_number);

        $notas = $this->notasProprias($businessId, $ini, $fim);
        $servicos = $this->servicos($businessId, $ini, $fim);
        $business->cod_mun = $this->municipio($business, collect($notas)->pluck('nota')->filter()->first());
        $this->uf = (string) $business->state;
        $this->semNota($businessId, $ini, $fim);

        $this->contadores = [];
        $corpo = [...$this->blocoA($cnpj, $servicos), ...$this->blocoC($cnpj, $notas)];
        $linhas = $this->bloco0Contribuicoes($business, $cnpj, $ini, $fim, $notas, $servicos);
        array_push($linhas, ...$corpo);
        foreach (['D', 'F', 'I'] as $vazio) {
            array_push($linhas, $this->linha("{$vazio}001", ['1']), $this->linha("{$vazio}990", ['2']));
        }
        array_push($linhas, ...$this->blocoM());
        array_push($linhas, $this->linha('P001', ['1']), $this->linha('P990', ['2']), $this->linha('1001', ['1']), $this->linha('1990', ['2']));

        return implode('', $this->comBloco9($linhas));
    }

    private function conferirRegime(int $businessId, CarbonImmutable $ini): void
    {
        $regime = (string) DB::table('nfe_business_configs')->where('business_id', $businessId)->value('regime');
        if ($regime !== 'lucro_presumido') {
            throw new RuntimeException($regime === 'lucro_real'
                ? 'No Lucro Real este arquivo depende dos créditos das compras, que o contador define. Ele sai do sistema da contabilidade.'
                : 'Este arquivo é das empresas do Lucro Presumido. O Simples e o MEI não entregam.');
        }
        if ($ini->gt(CarbonImmutable::parse((string) config('nfebrasil.pis_cofins_ate')))) {
            throw new RuntimeException('Neste mês já não há PIS e Cofins: a CBS ficou no lugar, e a apuração dela é da Receita.');
        }
    }

    /** NFS-e de produção com competência no mês. @return list<NfseEmissao> */
    private function servicos(int $businessId, CarbonImmutable $ini, CarbonImmutable $fim): array
    {
        $notas = NfseEmissao::where('business_id', $businessId)->whereIn('status', ['emitida', 'cancelada'])
            ->whereBetween('competencia', [$ini->toDateString(), $fim->toDateTimeString()])->orderBy('id')->get()->all();
        if ($notas !== [] && NfseProviderConfig::where('business_id', $businessId)->value('ambiente') !== 'producao') {
            $this->pendencias[] = 'As NFS-e da empresa estão em ambiente de teste e ficaram fora do arquivo.';

            return [];
        }

        return $notas;
    }

    /** Venda finalizada sem nota é receita que o arquivo não vê. */
    private function semNota(int $businessId, CarbonImmutable $ini, CarbonImmutable $fim): void
    {
        $n = DB::table('transactions as t')->where('t.business_id', $businessId)->where('t.type', 'sell')->where('t.status', 'final')->whereBetween('t.transaction_date', [$ini, $fim])
            ->whereNotExists(fn ($q) => $q->from('nfe_emissoes as e')->whereColumn('e.transaction_id', 't.id')->whereColumn('e.business_id', 't.business_id')->where('e.status', 'autorizada'))
            ->whereNotExists(fn ($q) => $q->from('nfse_emissoes as s')->whereColumn('s.transaction_id', 't.id')->whereColumn('s.business_id', 't.business_id')->where('s.status', 'emitida'))
            ->count();
        if ($n > 0) {
            $this->pendencias[] = "{$n} " . ($n === 1 ? 'venda do mês está sem nota autorizada e ficou' : 'vendas do mês estão sem nota autorizada e ficaram') . ' fora do arquivo.';
        }
    }

    /** @param list<array{emissao:NfeEmissao,nota:?NotaNoSped}> $notas @param list<NfseEmissao> $servicos @return list<string> */
    private function bloco0Contribuicoes(object $business, string $cnpj, CarbonImmutable $ini, CarbonImmutable $fim, array $notas, array $servicos): array
    {
        $atividade = $this->ajustes['sped_atividade'] === 'industria' ? '0' : ($notas === [] && $servicos !== [] ? '1' : '2');
        $nome = self::texto((string) ($business->razao_social ?: $business->name), 100);
        $linhas = [
            $this->linha('0000', ['006', '0', '', '', $ini->format('dmY'), $fim->format('dmY'), $nome, $cnpj, $this->uf, $this->codigoIbgeMunicipio($business), '', '00', $atividade]),
            $this->linha('0001', ['0']),
            $this->contabilista((int) $business->id),
            $this->linha('0110', ['2', '', '1', '9']),
            $this->linha('0140', ['1', $nome, $cnpj, $this->uf, (string) $business->inscricao_estadual, $this->codigoIbgeMunicipio($business), '', '']),
        ];
        $participantes = $unidades = $itens = [];
        foreach ($notas as ['nota' => $n]) {
            if ($n === null || $n->modelo !== '55') {
                continue; // a NFC-e vai resumida por CFOP, sem cliente nem item
            }
            if ($n->participante['cod'] !== 'P-') {
                $participantes[$n->participante['cod']] ??= $n->participante;
            }
            foreach ($n->itens as $i) {
                $unidades[$i['unidade']] = true;
                $itens[self::codigo($i['codigo'])] ??= [$i['descricao'], $i['unidade'], $this->ajustes['sped_atividade'] === 'industria' ? '04' : '00', (string) preg_replace('/\D/', '', $i['ncm']), ''];
            }
        }
        foreach ($servicos as $s) {
            if (! $s->isEmitida()) {
                continue;
            }
            $participantes[self::tomador($s)] ??= ['cod' => self::tomador($s), 'nome' => (string) $s->tomador_nome, 'cnpj' => self::so($s->tomador_cnpj), 'cpf' => self::so($s->tomador_cpf), 'ie' => '',
                'cod_mun' => (string) $s->tomador_municipio_ibge, 'suframa' => '', 'end' => '', 'num' => '', 'compl' => '', 'bairro' => ''];
            $unidades['UN'] = true;
            $itens[self::servico($s)] ??= ['Serviço do item ' . $s->lc116_codigo, 'UN', '09', '', self::so($s->lc116_codigo)];
        }
        unset($participantes['P-']);
        foreach ($participantes as $p) {
            $linhas[] = $this->linha('0150', [$p['cod'], self::texto($p['nome'], 100), '01058', $p['cnpj'], $p['cpf'], $p['ie'], $p['cod_mun'], $p['suframa'],
                self::texto($p['end'], 60), self::texto($p['num'], 10), self::texto($p['compl'], 60), self::texto($p['bairro'], 60)]);
        }
        foreach (array_keys($unidades) as $u) {
            $linhas[] = $this->registro0190((string) $u, 'UNIDADE ' . $u);
        }
        foreach ($itens as $cod => [$descricao, $unidade, $tipo, $ncm, $lc116]) {
            $linhas[] = $this->linha('0200', [(string) $cod, self::texto($descricao, 100), '', '', $unidade, $tipo, $ncm, '', substr($ncm, 0, 2), $lc116, '']);
        }
        $linhas[] = $this->registro0990(count($linhas) + 1);

        return $linhas;
    }

    /** Serviços. @param list<NfseEmissao> $servicos @return list<string> */
    private function blocoA(string $cnpj, array $servicos): array
    {
        if ($servicos === []) {
            return [$this->linha('A001', ['1']), $this->linha('A990', ['2'])];
        }
        $linhas = [$this->linha('A001', ['0']), $this->linha('A010', [$cnpj])];
        $retido = 0;
        foreach ($servicos as $s) {
            $numero = (string) ($s->numero ?: $s->rps_numero);
            if (! $s->isEmitida()) {
                $linhas[] = $this->linha('A100', ['1', '0', '', '02', (string) $s->serie, '', $numero, ...array_fill(0, 13, '')]);
                continue;
            }
            $valor = (int) round((float) $s->valor_servicos * 100);
            [$pis, $cofins] = [self::imposto($valor, self::PIS), self::imposto($valor, self::COFINS)];
            [$retPis, $retCofins] = [(int) round((float) $s->valor_ret_pis * 100), (int) round((float) $s->valor_ret_cofins * 100)];
            $retido += $retPis + $retCofins;
            $feito = CarbonImmutable::parse((string) $s->competencia)->format('dmY');
            $linhas[] = $this->linha('A100', ['1', '0', self::tomador($s) === 'P-' ? '' : self::tomador($s), '00', (string) $s->serie, '', $numero, self::texto((string) $s->provider_codigo_verificacao, 60),
                CarbonImmutable::parse((string) $s->created_at)->format('dmY'), $feito, self::reais($valor), '1', '0,00', self::reais($valor), self::reais($pis), self::reais($valor), self::reais($cofins),
                self::reais($retPis), self::reais($retCofins), self::reais((int) round((float) $s->valor_iss * 100))]);
            $linhas[] = $this->linha('A170', ['1', self::servico($s), '', self::reais($valor), '0,00', '', '', '01', self::reais($valor), self::pct(self::PIS / 100), self::reais($pis),
                '01', self::reais($valor), self::pct(self::COFINS / 100), self::reais($cofins), '', '']);
            $this->soma('pis', '01', self::PIS / 100, $valor, $valor);
            $this->soma('cofins', '01', self::COFINS / 100, $valor, $valor);
        }
        if ($retido > 0) {
            $this->pendencias[] = 'Clientes retiveram ' . self::reais($retido) . ' de PIS e Cofins nas NFS-e do mês. O contador abate no mês em que o cliente pagou.';
        }
        $linhas[] = $this->linha('A990', [(string) (count($linhas) + 1)]);

        return $linhas;
    }

    /** Mercadorias. @param list<array{emissao:NfeEmissao,nota:?NotaNoSped}> $notas @return list<string> */
    private function blocoC(string $cnpj, array $notas): array
    {
        if ($notas === []) {
            return [$this->linha('C001', ['1']), $this->linha('C990', ['2'])];
        }
        // 2: a apuração sai das notas uma a uma (C100), e não do resumo por produto (C180).
        $linhas = [$this->linha('C001', ['0']), $this->linha('C010', [$cnpj, '2'])];
        foreach ($notas as ['emissao' => $e, 'nota' => $n]) {
            if ($n === null) {
                $linhas[] = $this->linha('C100', ['1', '0', '', (string) $e->modelo, '02', (string) $e->serie, (string) $e->numero, (string) $e->chave_44, ...array_fill(0, 20, '')]);
                continue;
            }
            $linhas[] = $this->c100($n, $n->entrada ? '0' : '1', '0', $n->data, $n->total['vBC'], $n->total['vICMS'], true);
            if ($n->entrada && $n->total['vPIS'] + $n->total['vCOFINS'] > 0) {
                $this->pendencias[] = "Devolução {$n->numero}: tem PIS e Cofins de uma venda desfeita. O contador lança a redução da base.";
            }
            if ($n->modelo === '65') {
                array_push($linhas, ...$this->c175($n));
            } else {
                foreach ($n->itens as $k => $i) {
                    $linhas[] = $this->c170($k + 1, self::codigo($i['codigo']), $i, [...self::campos($i['pis']), ...self::campos($i['cofins']), '']);
                }
            }
            foreach ($n->entrada ? [] : $n->itens as $i) {
                $receita = $i['operacao'] - $i['st'] - $i['ipi'];
                foreach (['pis' => self::PIS, 'cofins' => self::COFINS] as $t => $basica) {
                    $c = $i[$t];
                    if ($c['cst'] === '01' && abs($c['aliq'] * 100 - $basica) > 0.001) {
                        $this->pendencias[] = "Nota {$n->numero}: o " . ($t === 'pis' ? 'PIS' : 'Cofins') . ' saiu com ' . self::pct($c['aliq']) . '%, e o Presumido usa ' . self::pct($basica / 100) . '%. Confira a regra do produto.';
                    }
                    if ($t === 'pis' && preg_match('/^[567](1|4)0\d$/', $i['cfop']) === 1 && ! in_array($c['cst'], ['01', '02', ...self::SEM_CONTRIBUICAO], true)) {
                        $this->pendencias[] = "Nota {$n->numero}: a venda saiu com a situação {$c['cst']} de PIS e Cofins, que não conta como receita. O contador confirma a situação certa.";
                    }
                    $this->soma($t, $c['cst'], $c['aliq'], $receita, $c['bc']);
                }
            }
        }
        $linhas[] = $this->registroC990(count($linhas) + 1);

        return $linhas;
    }

    /** A NFC-e vai resumida: uma linha por CFOP, situação e alíquota. @return list<string> */
    private function c175(NotaNoSped $n): array
    {
        $soma = [];
        foreach ($n->itens as $i) {
            $k = implode('|', [$i['cfop'], $i['pis']['cst'], $i['pis']['aliq'], $i['cofins']['cst'], $i['cofins']['aliq']]);
            $s = $soma[$k] ?? ['i' => $i, 'valor' => 0, 'desconto' => 0, 'pis_bc' => 0, 'pis' => 0, 'cofins_bc' => 0, 'cofins' => 0];
            $s['valor'] += $i['valor'];
            $s['desconto'] += $i['desconto'];
            foreach (['pis', 'cofins'] as $t) {
                $s["{$t}_bc"] += $i[$t]['bc'];
                $s[$t] += $i[$t]['valor'];
            }
            $soma[$k] = $s;
        }

        return array_map(function (array $s): string {
            $g = fn (string $t): array => self::campos(['cst' => $s['i'][$t]['cst'], 'bc' => $s["{$t}_bc"], 'aliq' => $s['i'][$t]['aliq'], 'valor' => $s[$t]]);

            return $this->linha('C175', [$s['i']['cfop'], self::reais($s['valor']), self::reais($s['desconto']), ...$g('pis'), ...$g('cofins'), '', '']);
        }, array_values($soma));
    }

    /** A contribuição do mês, só cumulativa. @return list<string> */
    private function blocoM(): array
    {
        $linhas = [$this->linha('M001', [$this->receitas === [] ? '1' : '0'])];
        $this->resumo = ['receita' => 0, 'pis' => 0, 'cofins' => 0];
        foreach ($this->receitas === [] ? [] : ['pis' => ['M2', 'M4', '810902'], 'cofins' => ['M6', 'M8', '217201']] as $tributo => [$grupo, $semImposto, $codigo]) {
            $apurado = 0;
            $detalhe = $livres = [];
            ksort($this->receitas);
            foreach ($this->receitas as $k => $r) {
                [$t, $cst, $aliq] = explode('|', (string) $k);
                if ($t !== $tributo) {
                    continue;
                }
                $aliq = (float) $aliq;
                if (in_array($cst, ['01', '02'], true)) {
                    $valor = self::imposto($r['bc'], (int) round($aliq * 100));
                    $apurado += $valor;
                    // 51: alíquota básica do regime cumulativo. 52: alíquota diferenciada.
                    $detalhe[] = [$cst === '01' ? '51' : '52', self::reais($r['receita']), self::reais($r['bc']), '0,00', '0,00', self::reais($r['bc']), number_format($aliq, 4, ',', ''), '', '',
                        self::reais($valor), '0,00', '0,00', '0,00', '0,00', self::reais($valor)];
                } elseif (in_array($cst, self::SEM_CONTRIBUICAO, true)) {
                    $livres[$cst] = ($livres[$cst] ?? 0) + $r['receita'];
                }
                if ($tributo === 'pis' && ! in_array($cst, ['49', ''], true)) {
                    $this->resumo['receita'] += $r['receita'];
                }
            }
            $v = self::reais($apurado);
            $linhas[] = $this->linha("{$grupo}00", [...array_fill(0, 7, '0,00'), $v, '0,00', '0,00', $v, $v]);
            if ($apurado > 0) {
                $linhas[] = $this->linha("{$grupo}05", ['12', $codigo, $v]);
            }
            foreach ($detalhe as $d) {
                $linhas[] = $this->linha("{$grupo}10", $d);
            }
            foreach ($livres as $cst => $receita) {
                $linhas[] = $this->linha("{$semImposto}00", [(string) $cst, self::reais($receita), '', '']);
                $linhas[] = $this->linha("{$semImposto}10", ['', self::reais($receita), '', '']);
                $this->pendencias[] = "Receita sem PIS e Cofins na situação {$cst}: o contador informa o código da natureza e a conta contábil.";
            }
            $this->resumo[$tributo] = $apurado;
        }
        $linhas[] = $this->linha('M990', [(string) (count($linhas) + 1)]);

        return $linhas;
    }

    private function soma(string $tributo, string $cst, float $aliq, int $receita, int $bc): void
    {
        $k = $tributo . '|' . $cst . '|' . number_format($aliq, 4, '.', '');
        $r = $this->receitas[$k] ?? ['receita' => 0, 'bc' => 0];
        $this->receitas[$k] = ['receita' => $r['receita'] + $receita, 'bc' => $r['bc'] + $bc];
    }

    /** CST, base, alíquota, quantidade, alíquota em reais e valor. @param array{cst:string,bc:int,aliq:float,valor:int} $c @return list<string> */
    private static function campos(array $c): array
    {
        return [$c['cst'], self::reais($c['bc']), number_format($c['aliq'], 4, ',', ''), '', '', self::reais($c['valor'])];
    }

    /** `$taxa` em centésimos de ponto percentual: 65 é 0,65%. Metade do centavo para cima. */
    private static function imposto(int $centavos, int $taxa): int
    {
        return intdiv($centavos * $taxa + 5000, 10000);
    }

    private static function codigo(string $c): string
    {
        return self::texto($c, 60);
    }

    private static function servico(NfseEmissao $s): string
    {
        return 'SERV-' . self::so($s->lc116_codigo);
    }

    private static function tomador(NfseEmissao $s): string
    {
        return 'P-' . (self::so($s->tomador_cnpj) ?: self::so($s->tomador_cpf));
    }

    private static function so(?string $v): string
    {
        return (string) preg_replace('/\D/', '', (string) $v);
    }
}
