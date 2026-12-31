<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/**
 * As duas provas de tests/Feature/SalvarSemMexer:
 *  1. abrir a edição e salvar igual não muda nada, no banco inteiro;
 *  2. a mesma gravação sem um campo de cada vez, sempre a partir do registro original: o campo que não veio fica como
 *     estava, ou o sistema recusa.
 *
 * O que já se sabe que falha está em tests/Feature/SalvarSemMexer/conhecidos.php, com a mudança exata. O teste fica
 * vermelho nos dois sentidos: apareceu mudança diferente da anotada, ou a anotada deixou de acontecer (aí a linha sai).
 */
trait SalvaSemMexer
{
    /**
     * @param  array{rota: string, url: string, tela: string, roteiro?: string, acao?: string, dados?: array<string, mixed>, podeMudar?: list<string>, depois?: \Closure}  $c
     *                                                                                                                                                       rota: a do sistema, com {}; url: a deste registro; tela: onde se abre a edição;
     *                                                                                                                                                       roteiro: o que se clica na tela React; sem roteiro, é Blade; podeMudar: mudança que é assim mesmo; depois: conferência do que o podeMudar deixou passar.
     */
    public function provar(string $caso, array $c): void
    {
        $podeMudar = array_flip($c['podeMudar'] ?? []);
        $conhecidos = (require base_path('tests/Feature/SalvarSemMexer/conhecidos.php'))[$caso] ?? [];
        $antes = FotoDoBanco::tirar();
        $nivel = DB::transactionLevel();
        DB::beginTransaction();
        $g = isset($c['roteiro']) ? $this->salvarNaTela($c) : $this->salvarNaBlade($c);
        $mudou = array_diff_key($antes->diferencas(FotoDoBanco::tirar()), $podeMudar);
        isset($c['depois']) && $c['depois']();
        DB::rollBack($nivel);

        if (getenv('SSM_ANOTAR')) { // para escrever conhecidos.php: o que muda hoje, sem conferir
            file_put_contents((string) getenv('SSM_ANOTAR'), json_encode([$caso => ['salvar' => array_map(fn (array $ds): array => array_map(FotoDoBanco::emTexto(...), $ds), $mudou), 'sem_o_campo' => $this->semUmCampo($g, $c['url'], $podeMudar, $antes)]], JSON_UNESCAPED_UNICODE).PHP_EOL, FILE_APPEND);

            return;
        }

        // Mudança conhecida só passa se for exatamente a anotada: a regra diz se é ela.
        $novas = $mudou;
        foreach ($conhecidos['salvar'] ?? [] as $onde => $eEssa) {
            expect(isset($mudou[$onde]))->toBeTrue("{$caso}: já não acontece, tire de conhecidos.php: {$onde}");
            if ($eEssa($mudou[$onde])) {
                unset($novas[$onde]);
            }
        }
        expect($novas === [])->toBeTrue("{$caso}: salvar sem mexer mudou:\n  - ".implode("\n  - ", array_map(fn (array $ds): string => implode('; ', array_map(FotoDoBanco::emTexto(...), array_slice($ds, 0, 3))), $novas))
            ."\nEnvio: ".json_encode($g['envio'], JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR));

        $perdas = $this->semUmCampo($g, $c['url'], $podeMudar, $antes);
        $anotadas = $conhecidos['sem_o_campo'] ?? [];
        ksort($perdas);
        ksort($anotadas);
        $linhas = fn (array $p): array => array_map(fn ($campo, $o) => "[{$campo}] ".json_encode($o, JSON_UNESCAPED_UNICODE), array_keys($p), $p);
        expect(array_values(array_diff($linhas($perdas), $linhas($anotadas))))->toBe([], "{$caso}: o campo que não veio foi apagado, e isso não está em conhecidos.php")
            ->and(array_values(array_diff($linhas($anotadas), $linhas($perdas))))->toBe([], "{$caso}: já não acontece assim, tire ou corrija em conhecidos.php");
    }

    /** @return array{metodo: string, envio: array<string, mixed>, caixas: list<string>, cabecalhos: array<string, string>} */
    private function salvarNaTela(array $c): array
    {
        $tela = TelaDeVerdade::percorrer($this, $c['tela'], $c['roteiro'], $c['dados'] ?? []);
        $desta = array_values(array_filter($tela->gravacoes, fn (array $g): bool => $g['rota'] === $c['rota']));
        expect($desta)->not->toBe([], "A tela não chamou {$c['rota']}.".$tela->relato());
        $g = end($desta);
        expect($g['situacao'] < 400 && $g['erro'] === '' && $this->deuCerto((string) ($g['corpo'] ?? '')))->toBeTrue('Salvar sem mexer foi recusado.'.$tela->relato());

        return ['caixas' => []] + $g;
    }

    /** @return array{metodo: string, envio: array<string, mixed>, caixas: list<string>, cabecalhos: array<string, string>} */
    private function salvarNaBlade(array $c): array
    {
        $aberta = $this->get($c['tela'], ['X-Requested-With' => 'XMLHttpRequest']);
        expect($aberta->getStatusCode())->toBe(200, "Abrir {$c['tela']} deu {$aberta->getStatusCode()}: ".$aberta->exception?->getMessage());
        $f = FormularioBlade::ler((string) $aberta->getContent(), $c['acao'] ?? $c['url']);
        $r = $this->call($f['metodo'], $f['url'], $f['campos'], [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'application/json, text/html']);
        $volta = json_decode((string) $r->getContent(), true);
        $volta = is_array($volta) ? $volta : (array) session('status', []);
        expect(app('request')->route()?->uri())->toBe($c['rota']);
        expect($r->getStatusCode() < 400 && (bool) ($volta['success'] ?? true))->toBeTrue('Salvar sem mexer foi recusado: '.$r->getStatusCode().' '
            .$r->exception?->getMessage().' '.($volta['msg'] ?? '').' Envio: '.json_encode($f['campos'], JSON_UNESCAPED_UNICODE));

        return ['metodo' => $f['metodo'], 'envio' => $f['campos'], 'caixas' => $f['caixas'], 'cabecalhos' => ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest', 'HTTP_ACCEPT' => 'application/json, text/html']];
    }

    /** Recusa que vem com 200: {"success": false}. */
    private function deuCerto(string $corpo): bool
    {
        $volta = json_decode($corpo, true);

        return (bool) ((is_array($volta) && array_key_exists('success', $volta) ? $volta : (array) session('status', []))['success'] ?? true);
    }

    /**
     * Cada pedido parte do registro como ele era antes do primeiro salvar: depois dele a versão já é outra, e o sistema
     * recusaria tudo por isso. O envio inteiro vai primeiro: se nem ele for aceito, os outros não provam nada.
     *
     * @param  array{metodo: string, envio: array<string, mixed>, caixas: list<string>, cabecalhos: array<string, string>}  $g
     * @param  array<string, int>  $podeMudar
     * @return array<string, array<string, string>> campo que faltou => o que isso mudou, além do que o envio inteiro muda: lugar => como ficou
     */
    private function semUmCampo(array $g, string $url, array $podeMudar, FotoDoBanco $antes): array
    {
        $mandar = function (array $envio) use ($g, $url, $antes, $podeMudar): array {
            $nivel = DB::transactionLevel();
            DB::beginTransaction();
            cache()->getStore() instanceof \Illuminate\Cache\ArrayStore && cache()->flush(); // sem a lembrança do envio anterior
            session()->forget('status');
            $gravadas = FotoDoBanco::gravadas(function () use ($g, $url, $envio, &$r): void {
                $r = $this->call($g['metodo'], $url, [], [], [], $g['cabecalhos'] + ['CONTENT_TYPE' => 'application/json'], json_encode($envio));
            });
            $mudou = array_diff_key($antes->diferencas(FotoDoBanco::tirar($gravadas)), $podeMudar);
            // 409 com este cabeçalho é o Inertia mandando o navegador para uma tela Blade: salvou.
            $aceito = ($r->getStatusCode() < 400 || $r->headers->has('X-Inertia-Location')) && $this->deuCerto((string) $r->baseResponse->getContent()) && ! session()->has('errors');
            session()->forget('errors');
            // Há controller que desfaz a transação ao dar erro sem ter aberto uma: aí a nossa já foi desfeita.
            expect(DB::transactionLevel())->toBeGreaterThanOrEqual($nivel, 'o sistema desfez também o que já existia');
            DB::rollBack($nivel);

            return [$aceito, $mudou, $r];
        };
        [$aceito, $inteiro, $r] = $mandar($g['envio']);
        expect($aceito)->toBeTrue("O mesmo envio, repetido do começo, foi recusado: {$r->getStatusCode()} ".mb_strimwidth((string) $r->baseResponse->getContent(), 0, 400));

        $perdas = [];
        // Na Blade, caixa desmarcada não vai no envio: para ela, ausente quer dizer "não".
        foreach (array_diff(array_keys($g['envio']), $g['caixas']) as $campo) {
            [, $mudou] = $mandar(array_diff_key($g['envio'], [$campo => 1]));
            foreach ($mudou as $onde => $ds) {
                if (($como = $this->resumo($ds)) !== $this->resumo($inteiro[$onde] ?? [])) {
                    $perdas[(string) $campo][$onde] = $como;
                }
            }
        }
        return $perdas;
    }

    /** @param  list<array{tipo: string, de: mixed, para: mixed}>  $ds */
    private function resumo(array $ds): string
    {
        $um = fn (array $d): string => match ($d['tipo']) {
            'nova' => 'linha nova',
            'apagada' => 'linha apagada',
            default => $d['para'] === null || $d['para'] === '' ? 'vazio' : (str_starts_with((string) $d['para'], '{') ? 'outro json' : mb_strimwidth((string) preg_replace('/\d{4}-\d\d-\d\d/', 'data', (string) $d['para']), 0, 60, '…')),
        };

        return implode(', ', array_map(fn ($como, $vezes) => $vezes > 1 ? "{$vezes}x {$como}" : (string) $como, array_keys($c = array_count_values(array_map($um, $ds))), $c));
    }
}
