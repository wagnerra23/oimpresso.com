<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/**
 * As duas provas de tests/Feature/SalvarSemMexer:
 *  1. abrir a edição e salvar igual não muda nada, no banco inteiro;
 *  2. a mesma gravação sem um campo de cada vez: o campo que não veio fica como estava, ou o sistema recusa.
 *
 * O que já se sabe que falha está em tests/Feature/SalvarSemMexer/conhecidos.php. O teste fica vermelho nos dois
 * sentidos: apareceu mudança fora da lista, ou uma da lista deixou de acontecer (aí a linha sai).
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
        $podeMudar = $c['podeMudar'] ?? [];
        $antes = FotoDoBanco::tirar();
        $g = isset($c['roteiro']) ? $this->salvarNaTela($c) : $this->salvarNaBlade($c);
        $mudou = $antes->mudancas(FotoDoBanco::tirar(), $podeMudar);

        $conhecidos = (require base_path('tests/Feature/SalvarSemMexer/conhecidos.php'))[$caso] ?? [];
        $this->conferir($caso, 'salvar sem mexer mudou', $mudou, $conhecidos['salvar'] ?? [], $g['envio']);
        isset($c['depois']) && $c['depois']();
        $this->conferir($caso, 'o campo que não veio foi apagado', $this->semUmCampo($g, $c['url'], [...$podeMudar, ...$conhecidos['salvar'] ?? []]), $conhecidos['sem_o_campo'] ?? [], $g['envio']);
    }

    /** @return array{metodo: string, envio: array<string, mixed>, caixas: list<string>, cabecalhos: array<string, string>} */
    private function salvarNaTela(array $c): array
    {
        $tela = TelaDeVerdade::percorrer($this, $c['tela'], $c['roteiro'], $c['dados'] ?? []);
        $desta = array_values(array_filter($tela->gravacoes, fn (array $g): bool => $g['rota'] === $c['rota']));
        expect($desta)->not->toBe([], "A tela não chamou {$c['rota']}.".$tela->relato());
        $g = end($desta);
        expect($g['situacao'] < 400 && $g['erro'] === '')->toBeTrue('Salvar sem mexer foi recusado.'.$tela->relato());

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

    /**
     * @param  array{metodo: string, envio: array<string, mixed>, caixas: list<string>, cabecalhos: array<string, string>}  $g
     * @param  list<string>  $podeMudar
     * @return array<string, string> campo que faltou => a primeira mudança que isso causou
     */
    private function semUmCampo(array $g, string $url, array $podeMudar): array
    {
        $antes = FotoDoBanco::tirar();
        $perdas = [];
        // Na Blade, caixa desmarcada não vai no envio: para ela, ausente quer dizer "não".
        foreach (array_diff(array_keys($g['envio']), $g['caixas']) as $campo) {
            $nivel = DB::transactionLevel();
            DB::beginTransaction();
            $gravadas = FotoDoBanco::gravadas(fn () => $this->call($g['metodo'], $url, [], [], [], $g['cabecalhos'] + ['CONTENT_TYPE' => 'application/json'], json_encode(array_diff_key($g['envio'], [$campo => 1]))));
            $mudou = $antes->mudancas(FotoDoBanco::tirar($gravadas), $podeMudar);
            // Há controller que desfaz a transação ao dar erro sem ter aberto uma: aí a nossa já foi desfeita.
            expect(DB::transactionLevel())->toBeGreaterThanOrEqual($nivel, "sem {$campo}, o sistema desfez também o que já existia");
            DB::rollBack($nivel);
            if ($mudou !== []) {
                $perdas[(string) $campo] = (string) reset($mudou);
            }
        }

        return $perdas;
    }

    /**
     * @param  array<string, string>  $achados
     * @param  list<string>  $conhecidos
     */
    private function conferir(string $caso, string $oque, array $achados, array $conhecidos, array $envio): void
    {
        $novos = array_diff_key($achados, array_flip($conhecidos));
        $sumiram = array_diff($conhecidos, array_keys($achados));
        expect($novos === [])->toBeTrue("{$caso}: {$oque}:\n  - ".implode("\n  - ", array_map(fn ($k, $v) => "[{$k}] {$v}", array_keys($novos), $novos))
            ."\nEnvio: ".json_encode($envio, JSON_UNESCAPED_UNICODE | JSON_PARTIAL_OUTPUT_ON_ERROR));
        expect($sumiram === [])->toBeTrue("{$caso}: já não acontece, tire de conhecidos.php ({$oque}): ".implode(', ', $sumiram));
    }
}
