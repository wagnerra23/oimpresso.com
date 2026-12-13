<?php

declare(strict_types=1);

namespace Modules\Forja\Services\Motor\Gerente\TrabalhoLongo;

use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Entities\Motor\Trabalho;
use Modules\Forja\Services\Motor\Gerente\Agenda;
use Modules\Forja\Services\Motor\Gerente\Passos;
use Modules\Forja\Services\Motor\Gerente\TrabalhosDoGerente;

/**
 * Quem faz o trabalho longo (US-FORJA-017), dentro do job da fila ({@see \Modules\Forja\Jobs\Motor\TrabalhoLongoJob}).
 *
 * Passos (todos do gerente, menos o último, que é do dono quando há cartões):
 * 1. planejar — o plano da regra para os assuntos conhecidos; senão a IA escolhe as ferramentas de
 *    leitura ({@see IaDoTrabalhador::planejar}). Mais leituras que `trabalho_longo_max_passos` →
 *    roda as primeiras e para no passo "limite", com o que já conseguiu.
 * 2. ler:N — uma ferramenta de leitura por passo ({@see CaixaDeFerramentas}), só a empresa do trabalho.
 * 3. escrever — a frase pela IA (números conferidos contra o que as ferramentas leram) ou pela regra.
 * 4. propor — se o dono pediu (cobrar, lembrar, reativar, avisar), as linhas da ferramenta viram
 *    cartões de proposta normais do motor; NADA é executado aqui.
 * 5. decidir (dono) — só existe quando há cartão esperando: a tarefa fica "precisa de você".
 *
 * Limites: tempo (`trabalho_longo_max_minutos`, contado do primeiro passo), passos e teto de custo de
 * IA por empresa por dia ({@see GastoDeIa}). Bateu no limite → o passo fica parado com o motivo e o
 * resultado parcial (pela regra) fica no cartão. O dono pode parar ou cancelar a qualquer hora: o
 * trabalhador confere entre um passo e outro e não grava por cima.
 */
class TrabalhadorLongo
{
    public function __construct(
        private readonly CaixaDeFerramentas $caixa,
        private readonly IaDoTrabalhador $ia,
        private readonly GastoDeIa $gasto,
        private readonly TrabalhosDoGerente $trabalhos,
    ) {}

    /** Toca o trabalho até parar no dono, num limite ou no fim. */
    public function executar(int $businessId, int $trabalhoId, ?CarbonImmutable $agora = null): void
    {
        if ($businessId <= 0) {
            return;
        }
        $lock = Cache::lock('forja-motor:trabalho-longo:'.$trabalhoId, self::maxMinutos() * 60 + 60);
        if (! $lock->get()) {
            return; // outro trabalhador já está nele
        }
        try {
            for ($volta = 0; $volta < 50; $volta++) {
                $t = self::doTrabalho($businessId, $trabalhoId);
                if ($t === null || ! $this->umPasso($t, $agora ?? CarbonImmutable::now())) {
                    break;
                }
            }
        } finally {
            $t = self::doTrabalho($businessId, $trabalhoId);
            if ($t !== null) {
                $dados = (array) ($t->dados ?? []);
                unset($dados['na_fila_em']);
                $t->dados = $dados;
                $t->save();
            }
            $lock->release();
        }
    }

    public static function maxMinutos(): int
    {
        return max(1, (int) config('projectmgmt.motor.trabalho_longo_max_minutos', 10));
    }

    public static function maxPassos(): int
    {
        return max(1, (int) config('projectmgmt.motor.trabalho_longo_max_passos', 6));
    }

    /** Passou do tempo máximo, contado do primeiro passo? */
    public static function passouDoTempo(Trabalho $t, CarbonImmutable $agora): bool
    {
        $inicio = ((array) ($t->dados ?? []))['iniciado_em'] ?? null;

        return is_string($inicio) && CarbonImmutable::parse($inicio)->addMinutes(self::maxMinutos())->lessThan($agora);
    }

    /**
     * Para o trabalho num limite: o passo atual fica parado com o motivo, e o que já foi lido vira
     * o resultado parcial (pela regra).
     *
     * @param  list<array<string, mixed>>  $passos
     * @return list<array<string, mixed>>
     */
    public static function pararNoLimite(Trabalho $t, array $passos, int $i, string $motivo): array
    {
        $dados = (array) ($t->dados ?? []);
        $coletas = (array) ($dados['coletas'] ?? []);
        if (! isset($dados['relatorio'])) {
            Log::warning('[forja-motor] trabalho longo parou num limite antes do relatório; resultado parcial com o que foi lido', ['business_id' => (int) $t->business_id, 'trabalho_id' => (int) $t->id, 'motivo' => $motivo, 'coletas' => count($coletas)]);
            $dados['relatorio'] = RelatorioDoTrabalho::montar($coletas, $coletas === [] ? 'Não cheguei a ler nenhum dado.' : RelatorioDoTrabalho::fraseDaRegra($coletas), ['parcial' => true]);
        } else {
            $dados['relatorio']['parcial'] = true;
        }
        $t->dados = $dados;

        return Passos::parado($passos, $i, $motivo);
    }

    /** @return bool true = andou e pode seguir */
    private function umPasso(Trabalho $t, CarbonImmutable $agora): bool
    {
        if ($t->estado === Trabalho::FEITO || TrabalhosDoGerente::paradoPeloDono($t) || TrabalhosLongos::cancelado($t)) {
            return false;
        }
        $passos = (array) $t->passos;
        $i = Passos::atual($passos);
        if ($i === null || ($passos[$i]['estado'] ?? null) === Passos::PARADO || ($passos[$i]['quem'] ?? null) !== Passos::GERENTE) {
            return false;
        }
        $dados = (array) ($t->dados ?? []);
        // Marca o começo do relógio do trabalho no 1º passo do gerente (não é valor padrão de entrada).
        $dados['iniciado_em'] ??= $agora->toIso8601String();
        $t->dados = $dados;

        if (self::passouDoTempo($t, $agora)) {
            $passos = self::pararNoLimite($t, $passos, $i, 'Passei do tempo máximo de '.self::maxMinutos().' minutos por trabalho. O que consegui até aqui está no resultado.');

            $this->gravar($t, $passos, $agora);

            return false;
        }

        $chave = (string) ($passos[$i]['chave'] ?? '');
        try {
            $passos = match (true) {
                $chave === 'planejar'          => $this->planejar($t, $passos, $i, $agora),
                str_starts_with($chave, 'ler:') => $this->ler($t, $passos, $i, $agora),
                $chave === 'limite'            => self::pararNoLimite($t, $passos, $i, 'Bati no limite de '.Formato::plural(self::maxPassos(), 'leitura', 'leituras').' por trabalho. O que consegui até aqui está no resultado; peça de novo com um pedido mais estreito para eu terminar.'),
                $chave === 'escrever'          => $this->escrever($t, $passos, $i, $agora),
                $chave === 'propor'            => $this->propor($t, $passos, $i, $agora),
                default                        => Passos::parado($passos, $i, 'Não sei fazer este passo.'),
            };
        } catch (\Throwable $e) {
            Log::warning('[forja-motor] trabalho longo falhou num passo', ['business_id' => (int) $t->business_id, 'trabalho_id' => (int) $t->id, 'passo' => $chave, 'erro' => $e->getMessage()]);
            $passos = self::pararNoLimite($t, $passos, $i, 'Não consegui terminar este passo (erro interno). O que consegui até aqui está no resultado.');
        }

        return $this->gravar($t, $passos, $agora);
    }

    /**
     * @param  list<array<string, mixed>>  $passos
     * @return list<array<string, mixed>>
     */
    private function planejar(Trabalho $t, array $passos, int $i, CarbonImmutable $agora): array
    {
        $businessId = (int) $t->business_id;
        $dados = (array) ($t->dados ?? []);
        $leitura = (array) ($dados['leitura'] ?? []);
        $plano = (array) ($leitura['plano'] ?? []);
        $por = 'pela regra';

        if ($plano === []) {
            if (! $this->ia->disponivel()) {
                return Passos::parado($passos, $i, 'Sem a IA ligada eu não sei planejar este levantamento. Sei levantar sozinho: clientes que pararam de comprar, compras por fornecedor, o que cobrar e as OS atrasadas.');
            }
            if (! $this->gasto->cabe($businessId, $agora)) {
                return self::pararNoLimite($t, $passos, $i, self::motivoDoTeto());
            }
            $r = $this->ia->planejar($businessId, (string) $t->pedido, $this->caixa->catalogo(), self::maxPassos());
            if ($r !== null) {
                $this->somarCusto($t, (float) $r['custo'], $agora);
                $plano = $r['passos'];
            }
            $por = 'pela IA';
        }

        $conferido = [];
        $vistos = [];
        foreach ($plano as $p) {
            $nome = (string) ($p['ferramenta'] ?? '');
            if (! $this->caixa->tem($nome)) {
                continue; // ferramenta que não existe: a IA não inventa leitura
            }
            $args = $this->caixa->argumentos($nome, (array) ($p['argumentos'] ?? []));
            $assinatura = $nome.'|'.json_encode($args);
            if (isset($vistos[$assinatura])) {
                continue;
            }
            $vistos[$assinatura] = true;
            $conferido[] = ['ferramenta' => $nome, 'argumentos' => $args];
        }
        if ($conferido === []) {
            return Passos::encerrar($passos, $i, 'Não tenho dados da empresa que respondam este pedido. Sei levantar: clientes que pararam de comprar, compras por fornecedor, o que cobrar e as OS atrasadas.', $agora);
        }

        $max = self::maxPassos();
        $excedeu = count($conferido) > $max;
        $usado = array_slice($conferido, 0, $max);
        $dados = (array) ($t->dados ?? []);
        $dados['plano'] = $usado;
        $dados['plano_pedido'] = count($conferido);
        $t->dados = $dados;

        $novos = [];
        foreach ($usado as $k => $p) {
            $novos[] = Passos::novo('ler:'.$k, $this->caixa->ferramenta($p['ferramenta'])->passo($p['argumentos']), Passos::GERENTE);
        }
        if ($excedeu) {
            $novos[] = Passos::novo('limite', 'Fazer as outras '.(count($conferido) - $max).' leituras do plano', Passos::GERENTE);
        }
        $novos[] = Passos::novo('escrever', 'Escrever o resultado, com a origem de cada número', Passos::GERENTE);
        if ($this->proporiaAlgo($t, $usado)) {
            $novos[] = Passos::novo('propor', 'Montar os cartões de proposta para você decidir', Passos::GERENTE);
        }

        $passos = Passos::feito($passos, $i, 'Plano '.$por.': '.Formato::plural(count($usado), 'leitura', 'leituras').' de dados da empresa.', null, $agora);
        array_splice($passos, $i + 1, 0, $novos);

        return $passos;
    }

    /**
     * @param  list<array<string, mixed>>  $passos
     * @return list<array<string, mixed>>
     */
    private function ler(Trabalho $t, array $passos, int $i, CarbonImmutable $agora): array
    {
        $k = (int) substr((string) $passos[$i]['chave'], 4);
        $dados = (array) ($t->dados ?? []);
        $p = (array) (((array) ($dados['plano'] ?? []))[$k] ?? []);
        $nome = (string) ($p['ferramenta'] ?? '');
        if (! $this->caixa->tem($nome)) {
            return Passos::parado($passos, $i, 'Não achei a leitura deste passo no plano.');
        }
        $args = $this->caixa->argumentos($nome, (array) ($p['argumentos'] ?? []));
        $hoje = $agora->setTimezone(Agenda::FUSO);
        $lido = $this->caixa->ler((int) $t->business_id, $nome, $args, $hoje);

        $dados['coletas'] = array_values(array_merge((array) ($dados['coletas'] ?? []), [[
            'ferramenta' => $nome,
            'argumentos' => $args,
            'passo'      => (string) ($passos[$i]['texto'] ?? ''),
            'resumo'     => $lido['resumo'],
            'colunas'    => $lido['colunas'],
            'linhas'     => $lido['linhas'],
            'chaves'     => $lido['chaves'],
            'de_onde'    => $lido['de_onde'],
        ]]));
        $t->dados = $dados;

        return Passos::feito($passos, $i, $lido['resumo'], null, $agora);
    }

    /**
     * @param  list<array<string, mixed>>  $passos
     * @return list<array<string, mixed>>
     */
    private function escrever(Trabalho $t, array $passos, int $i, CarbonImmutable $agora): array
    {
        $businessId = (int) $t->business_id;
        $dados = (array) ($t->dados ?? []);
        $coletas = (array) ($dados['coletas'] ?? []);
        $frase = RelatorioDoTrabalho::fraseDaRegra($coletas);
        $extra = ['redigido_por' => 'regra', 'barrado' => false];

        if ($this->ia->disponivel()) {
            if (! $this->gasto->cabe($businessId, $agora)) {
                return self::pararNoLimite($t, $passos, $i, self::motivoDoTeto());
            }
            $paraIa = array_map(static fn (array $c): array => [
                'ferramenta' => (string) $c['ferramenta'],
                'passo'      => (string) $c['passo'],
                'resumo'     => (string) $c['resumo'],
                'colunas'    => (array) $c['colunas'],
                'linhas'     => (array) $c['linhas'],
            ], $coletas);
            $r = $this->ia->escrever($businessId, (string) $t->pedido, $paraIa);
            if ($r !== null) {
                $this->somarCusto($t, (float) $r['custo'], $agora);
                $daIa = mb_substr(trim($r['frase']), 0, RelatorioDoTrabalho::MAX_FRASE);
                if ($daIa !== '' && RelatorioDoTrabalho::numerosConferem($daIa, $coletas)) {
                    $frase = $daIa;
                    $extra['redigido_por'] = 'ia';
                } elseif ($daIa !== '') {
                    $extra['barrado'] = true; // número que não veio de ferramenta nenhuma: fica a regra
                    Log::info('[forja-motor] trabalho longo: frase da IA barrada na conferência de números', ['business_id' => $businessId, 'trabalho_id' => (int) $t->id]);
                }
                $extra['tabela_de'] = $r['tabela_de'];
            }
        }

        $dados = (array) ($t->dados ?? []);
        $dados['relatorio'] = RelatorioDoTrabalho::montar($coletas, $frase, $extra);
        $t->dados = $dados;

        return Passos::feito($passos, $i, $dados['relatorio']['frase'], null, $agora);
    }

    /**
     * Cartões de proposta pela regra: as linhas das ferramentas cuja ação o dono pediu, até
     * `trabalho_longo_max_cartoes`, pelo caminho normal do motor (mesmas travas). Nada executa.
     *
     * @param  list<array<string, mixed>>  $passos
     * @return list<array<string, mixed>>
     */
    private function propor(Trabalho $t, array $passos, int $i, CarbonImmutable $agora): array
    {
        $businessId = (int) $t->business_id;
        $dados = (array) ($t->dados ?? []);
        $pedidas = array_flip((array) (((array) ($dados['leitura'] ?? []))['acoes_pedidas'] ?? []));
        $max = max(0, (int) config('projectmgmt.motor.trabalho_longo_max_cartoes', 10));
        $hoje = $agora->setTimezone(Agenda::FUSO)->startOfDay();

        $cartoes = [];
        $conta = [];
        foreach ((array) ($dados['coletas'] ?? []) as $c) {
            $f = $this->caixa->tem((string) $c['ferramenta']) ? $this->caixa->ferramenta((string) $c['ferramenta']) : null;
            if (! $f instanceof ProponeCartoes || ! isset($pedidas[$f->acao()])) {
                continue;
            }
            foreach ((array) ($c['chaves'] ?? []) as $chave) {
                if (! is_string($chave) || $chave === '') {
                    continue;
                }
                if (count($cartoes) >= $max) {
                    $conta['acima_do_limite'] = ($conta['acima_do_limite'] ?? 0) + 1;

                    continue;
                }
                $r = $f->propor($businessId, (array) $c['argumentos'], $chave, $hoje, ['trabalho_id' => (int) $t->id]);
                $tarefa = $r['tarefa'];
                $status = (string) $r['status'];
                if ($tarefa instanceof Tarefa && $tarefa->status === Tarefa::PROPOSTA) {
                    $cartoes[] = (int) $tarefa->id;
                    $status = $status === 'criada' ? 'criada' : 'ja_proposta';
                }
                $conta[$status] = ($conta[$status] ?? 0) + 1;
            }
        }
        $cartoes = array_values(array_unique($cartoes));

        $dados = (array) ($t->dados ?? []);
        $relatorio = (array) ($dados['relatorio'] ?? RelatorioDoTrabalho::montar((array) ($dados['coletas'] ?? []), RelatorioDoTrabalho::fraseDaRegra((array) ($dados['coletas'] ?? []))));
        $relatorio['propostas'] = ['cartoes' => $cartoes, 'conta' => $conta];
        $dados['relatorio'] = $relatorio;
        $t->dados = $dados;
        $frase = (string) ($relatorio['frase'] ?? '');

        if ($cartoes === []) {
            return Passos::feito($passos, $i, trim($frase.' Nenhum cartão novo para você decidir.'), [], $agora);
        }
        $passos = Passos::feito($passos, $i, trim($frase.' '.Formato::plural(count($cartoes), 'cartão de proposta', 'cartões de proposta').' para você decidir; nada sai sem o seu sim.'), $cartoes, $agora);
        $decidir = Passos::novo('decidir', 'Aprovar ou recusar os cartões de proposta', Passos::DONO);
        $decidir['cartoes'] = $cartoes;
        $passos[] = $decidir;

        return $passos;
    }

    /**
     * Haverá cartão a propor? Só se o dono pediu a ação e alguma leitura do plano a propõe.
     *
     * @param  list<array{ferramenta: string, argumentos: array<string, int|string>}>  $plano
     */
    private function proporiaAlgo(Trabalho $t, array $plano): bool
    {
        $pedidas = array_flip((array) (((array) (($t->dados ?? [])['leitura'] ?? []))['acoes_pedidas'] ?? []));
        foreach ($plano as $p) {
            $f = $this->caixa->ferramenta($p['ferramenta']);
            if ($f instanceof ProponeCartoes && isset($pedidas[$f->acao()])) {
                return true;
            }
        }

        return false;
    }

    private function somarCusto(Trabalho $t, float $custo, CarbonImmutable $agora): void
    {
        $this->gasto->registrar((int) $t->business_id, $agora, $custo);
        $dados = (array) ($t->dados ?? []);
        $dados['custo_usd'] = round((float) ($dados['custo_usd'] ?? 0) + $custo, 6);
        $t->dados = $dados;
    }

    private static function motivoDoTeto(): string
    {
        return 'Bati no teto de gasto com IA desta empresa hoje (US$ '.number_format(GastoDeIa::teto(), 2, ',', '.').' por dia). O que consegui até aqui está no resultado; amanhã dá para pedir de novo.';
    }

    /**
     * Grava os passos sem passar por cima do dono: se ele parou ou cancelou enquanto o passo rodava,
     * o passo é descartado (os dados lidos ficam).
     *
     * @param  list<array<string, mixed>>  $passos
     */
    private function gravar(Trabalho $t, array $passos, CarbonImmutable $agora): bool
    {
        $meus = (array) ($t->dados ?? []);
        $fresco = self::doTrabalho((int) $t->business_id, (int) $t->id);
        if ($fresco === null) {
            return false;
        }
        $dados = array_merge($meus, array_intersect_key((array) ($fresco->dados ?? []), array_flip(['parado_pelo_dono', 'cancelado_por', 'na_fila_em'])));
        if (! isset(((array) ($fresco->dados ?? []))['parado_pelo_dono'])) {
            unset($dados['parado_pelo_dono']);
        }
        $fresco->dados = $dados;
        if (TrabalhosDoGerente::paradoPeloDono($fresco) || TrabalhosLongos::cancelado($fresco)) {
            $fresco->save();

            return false;
        }
        $this->trabalhos->salvar($fresco, $passos, $agora);
        $a = Passos::andamento($passos);

        return $a['estado'] === Trabalho::TRABALHANDO;
    }

    private static function doTrabalho(int $businessId, int $id): ?Trabalho
    {
        return Trabalho::query()->where('business_id', $businessId)->where('tipo', TrabalhoLongoReceita::TIPO)->whereKey($id)->first();
    }
}
