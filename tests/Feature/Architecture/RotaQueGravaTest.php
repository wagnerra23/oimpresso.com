<?php

declare(strict_types=1);

use Illuminate\Routing\Route;
use Symfony\Component\Process\Process;
use Tests\Support\OQueMudou;

/**
 * Cada rota que grava, com o pedido que grava de verdade: quem não tem a permissão é recusado, e o registro da empresa 99
 * também, sem mudar nada no banco. RotasSemPermissaoTest e RotasPorEmpresaTest chamam todas as rotas com um corpo de mentira
 * e avisam o limite: "rota que recusa o pedido na validação não chega à consulta". Aqui o pedido vem de um teste que já existe
 * e é aceito: Tests\Support\OutraPessoaAntes o repete como outras pessoas antes de deixá-lo passar.
 *
 * rotas-que-gravam.json diz que teste prova cada rota; escreve-se com scripts/tests/rotas-que-gravam.php.
 *
 * O log do GitHub é público: daqui sai só a contagem. O endereço da rota aberta fica no arquivo que RELATORIO_DAS_ROTAS
 * indicar, para rodar na sua máquina, e é defeito reservado.
 */
const ROTAS_ABERTAS_CONHECIDAS = 0;

/** @return array<string, array{arquivo: string, teste: string}> */
function rgProvas(): array
{
    return json_decode((string) file_get_contents(__DIR__.'/rotas-que-gravam.json'), true, 512, JSON_THROW_ON_ERROR);
}

/** @return array<string, string> "POST endereço" => classe, das rotas com login que gravam */
function rgRotas(): array
{
    $rotas = [];
    foreach (app('router')->getRoutes()->getRoutes() as $r) {
        /** @var Route $r */
        if (in_array('GET', $r->methods(), true) || preg_grep('/^auth(:|$)/', array_filter($r->gatherMiddleware(), is_string(...))) === []) {
            continue;
        }
        foreach ($r->methods() as $metodo) {
            $rotas["{$metodo} {$r->uri()}"] = explode('@', $r->getActionName())[0];
        }
    }

    return $rotas;
}

beforeEach(function () {
    if (! getenv('TESTES_QUE_AVISAM')) {
        $this->markTestSkipped('Roda na fila testes-que-avisam (abre outro Pest).');
    }
});

it('quem não tem a permissão, ou aponta registro de outra empresa, é recusado', function () {
    $provas = array_filter(rgProvas(), fn (string $rota): bool => OQueMudou::tocou(rgRotas()[$rota] ?? ''), ARRAY_FILTER_USE_KEY);
    $novos = OQueMudou::tudo() ? [] : OQueMudou::testes();
    if ($provas === [] && $novos === []) {
        fwrite(STDOUT, "\nRotas que gravam: o PR não toca nenhuma das que têm prova.\n");
        expect(rgProvas())->not->toBe([]);

        return;
    }

    $arquivos = array_values(array_unique([...array_column($provas, 'arquivo'), ...$novos]));
    $relatorio = (string) (getenv('RELATORIO_DAS_ROTAS') ?: tempnam(sys_get_temp_dir(), 'rotas'));
    @unlink($relatorio);
    // Do arquivo de prova, só os testes que provam; do arquivo que o PR mudou, todos.
    $filtros = array_map(fn (array $p): string => preg_quote((string) preg_replace('/ with (data ?set )?["(].*$/us', '', $p['teste']), '/'), array_values($provas));
    $lotes = $filtros === [] ? [] : [[...array_values(array_unique(array_column($provas, 'arquivo'))), '--filter', '/('.implode('|', array_unique($filtros)).')/u']];
    $novos !== [] && $lotes[] = $novos;
    foreach ($lotes as $lote) {
        $p = new Process([PHP_BINARY, '-d', 'memory_limit=2G', base_path('vendor/bin/pest'), '--no-coverage', '--colors=never', ...$lote], base_path(),
            ['GRAVACOES_DE_OUTRA_PESSOA' => $relatorio, 'TESTES_QUE_AVISAM' => false], null, 3600);
        $p->run(); // o vermelho destes testes é da fila deles
    }

    $achados = [];
    $provadas = [];
    foreach (is_file($relatorio) ? file($relatorio) : [] as $linha) {
        $l = json_decode($linha, true);
        if (isset($l['gravou'])) {
            $provadas[$l['rota']] = true;
            $l['sem_permissao']['mudou'] !== [] && $achados[$l['rota'].' sem permissão'] = true;
            foreach ($l['de_outra_empresa'] as $campo => $volta) {
                $volta['mudou'] !== [] && $achados["{$l['rota']} {$campo}"] = true;
            }
        }
    }
    getenv('RELATORIO_DAS_ROTAS') || @unlink($relatorio);
    $faltou = array_diff(array_keys($provas), array_keys($provadas));
    fwrite(STDOUT, sprintf("\nRotas que gravam: %d provadas em %d arquivos de teste, %d abertas, %d sem prova desta vez.\n", count($provadas), count($arquivos), count($achados), count($faltou)));

    $como = 'Rode na sua máquina com RELATORIO_DAS_ROTAS=/tmp/rotas.jsonl para ver quais. É defeito reservado: não escreva o endereço aqui.';
    expect(count($achados))->toBeLessThanOrEqual(ROTAS_ABERTAS_CONHECIDAS, count($achados).' rota(s) aberta(s). '.$como)
        ->and(count($faltou))->toBe(0, 'Há rota que o teste dela já não prova: refaça rotas-que-gravam.json. '.$como);
    OQueMudou::tudo() && expect(count($achados))->toBe(ROTAS_ABERTAS_CONHECIDAS, 'Consertou uma aberta? Baixe ROTAS_ABERTAS_CONHECIDAS.');
});

it('rota nova que grava em dinheiro, estoque ou nota tem um teste que grava por ela', function () {
    $semProva = array_filter(array_map('trim', file(__DIR__.'/rotas-sem-prova.txt')), fn (string $l): bool => $l !== '' && $l[0] !== '#');
    $daqui = array_filter(rgRotas(), fn (string $classe): bool => preg_match('#^(App\\\\Http\\\\Controllers\\\\(Sell|Purchase|Stock|Transaction|Expense|Account|CashRegister|Product|OpeningStock|Contagem|Devolucao|Contact|Loja|Compras|Estoque)|Modules\\\\(Financeiro|Compras|NfeBrasil|NFSe|Fiscal|RecurringBilling|PaymentGateway|OficinaAuto|Repair)\\\\)#', $classe) === 1);
    $novas = array_diff(array_keys($daqui), array_keys(rgProvas()), $semProva);
    // No PR, só a rota do controller que ele tocou: a que outro PR deixou sem prova não é assunto deste.
    $novas = array_filter($novas, fn (string $rota): bool => OQueMudou::tocou($daqui[$rota]));

    expect(count($daqui))->toBeGreaterThan(300)
        ->and(count($novas))->toBe(0, count($novas).' rota(s) nova(s) que gravam sem teste que grave por elas. Escreva o teste e rode scripts/tests/rotas-que-gravam.php.');
});
