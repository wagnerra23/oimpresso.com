<?php

declare(strict_types=1);

namespace Modules\Connector\Services;

use Illuminate\Routing\Route;
use Illuminate\Support\Str;
use ReflectionMethod;

/**
 * A documentação da API para quem integra outro sistema (UC-CONN-51). A lista vem das rotas registradas e os campos, das anotações
 * de cada chamada; o português vem de `Config/documentacao.php`. Assim ela não envelhece longe do código.
 */
final class DocumentacaoDaApi
{
    private const PREFIXO = 'connector/api/';

    private const TIPOS = ['int' => 'inteiro', 'integer' => 'inteiro', 'float' => 'número', 'decimal' => 'número', 'string' => 'texto', 'text' => 'texto', 'boolean' => '0 ou 1', 'array' => 'lista', 'object' => 'lista', 'datetime' => 'data e hora'];

    /** @var array{internas: list<string>, chamadas: array<string, array{0: string, 1: string}>, campos_da_chamada: array<string, list<array{0: string, 1: string, 2: string, 3: bool}>>, respostas: array<string, array<mixed>>, campos: array<string, string>} */
    private array $textos;

    public function __construct()
    {
        $this->textos = require __DIR__.'/../Config/documentacao.php';
    }

    /** @return list<array{assunto: string, chave: string, metodo: string, caminho: string, faz: string, campos: list<array{onde: string, nome: string, tipo: string, obrigatorio: bool, significa: string, exemplo: ?string}>, resposta: ?string}> */
    public function chamadas(): array
    {
        $ordem = array_flip(array_keys($this->textos['chamadas']));

        return collect(app('router')->getRoutes()->getRoutes())
            ->filter(fn (Route $r) => str_starts_with($r->uri(), self::PREFIXO) && ! Str::is($this->textos['internas'], substr($r->uri(), strlen(self::PREFIXO))))
            ->map($this->chamada(...))->sortBy(fn (array $c) => $ordem[$c['chave']] ?? PHP_INT_MAX)->values()->all();
    }

    /** O mesmo conteúdo no formato OpenAPI, que o Postman e as ferramentas de integração abrem. @return array<string, mixed> */
    public function openApi(string $endereco): array
    {
        $caminhos = [];
        foreach ($this->chamadas() as $c) {
            $caminho = '/'.self::PREFIXO.str_replace('?}', '}', $c['caminho']);
            $doCaminho = fn (string $nome): bool => str_contains($caminho, '{'.$nome.'}');
            $corpo = array_values(array_filter($c['campos'], fn (array $f) => $f['onde'] === 'corpo'));
            $caminhos[$caminho][strtolower($c['metodo'])] = array_filter([
                'tags' => [$c['assunto']],
                'summary' => $c['faz'],
                'operationId' => Str::camel(strtolower($c['metodo']).' '.preg_replace('/[^a-z0-9]+/i', ' ', $c['caminho'])),
                'parameters' => array_map(fn (array $f) => ['name' => $f['nome'], 'in' => $doCaminho($f['nome']) ? 'path' : 'query', 'required' => $doCaminho($f['nome']) || $f['obrigatorio'], 'description' => $f['significa'], 'schema' => $this->esquema($f)],
                    array_values(array_filter($c['campos'], fn (array $f) => $f['onde'] === 'endereço'))),
                'requestBody' => $corpo === [] ? null : ['content' => ['application/json' => ['schema' => $this->corpo($corpo)]]],
                'responses' => ['200' => ['description' => 'Certo.'] + ($c['resposta'] === null ? [] : ['content' => ['application/json' => ['example' => json_decode($c['resposta'])]]]),
                    '401' => ['description' => 'Token ausente, vencido ou cancelado.'], '403' => ['description' => 'A pessoa do token não tem essa permissão, ou o plano não inclui.'], '429' => ['description' => 'Chamadas demais em um minuto.']],
            ], fn ($v) => $v !== null && $v !== []);
        }

        return ['openapi' => '3.0.3', 'info' => ['title' => 'API do oimpresso', 'version' => (string) config('connector.module_version', '2.0')], 'servers' => [['url' => $endereco]],
            'security' => [['token' => []]], 'components' => ['securitySchemes' => ['token' => ['type' => 'http', 'scheme' => 'bearer']]], 'paths' => $caminhos];
    }

    /** @return array{assunto: string, chave: string, metodo: string, caminho: string, faz: string, campos: list<array{onde: string, nome: string, tipo: string, obrigatorio: bool, significa: string, exemplo: ?string}>, resposta: ?string} */
    private function chamada(Route $r): array
    {
        $metodo = (string) (array_values(array_diff($r->methods(), ['HEAD']))[0] ?? 'GET');
        $caminho = substr($r->uri(), strlen(self::PREFIXO));
        $chave = $metodo.' '.$caminho;
        [$classe, $acao] = array_pad(explode('@', $r->getActionName(), 2), 2, '__invoke');
        $anotacao = method_exists($classe, $acao) ? (string) (new ReflectionMethod($classe, $acao))->getDocComment() : '';
        $campos = array_map(fn (array $f) => $this->campo($f[0], $f[1], $f[2], $f[3], null), $this->textos['campos_da_chamada'][$chave] ?? []) ?: $this->campos($anotacao);
        // O que está entre chaves no caminho é sempre um campo dele, com o nome do caminho.
        preg_match_all('/\{(\w+)\??\}/', $caminho, $noCaminho);
        $campos = array_values(array_filter($campos, fn (array $f) => $f['do_caminho'] === false));
        foreach (array_reverse($noCaminho[1]) as $nome) {
            array_unshift($campos, ['obrigatorio' => ! str_contains($caminho, $nome.'?}')] + $this->campo('endereço', $nome, 'texto', true, null));
        }
        [$assunto, $faz] = $this->textos['chamadas'][$chave] ?? ['Outras', ''];

        return ['assunto' => $assunto, 'chave' => $chave, 'metodo' => $metodo, 'caminho' => $caminho, 'faz' => $faz,
            'campos' => array_map(fn (array $f) => array_diff_key($f, ['do_caminho' => 1]), $campos), 'resposta' => $this->resposta($chave, $anotacao)];
    }

    /** @return list<array{do_caminho: bool, onde: string, nome: string, tipo: string, obrigatorio: bool, significa: string, exemplo: ?string}> */
    private function campos(string $anotacao): array
    {
        preg_match_all('/@(queryParam|bodyParam|urlParam)[ \t]+(\S+)[ \t]*([^\r\n]*)/', $anotacao, $achados, PREG_SET_ORDER);
        $campos = [];
        foreach ($achados as [, $onde, $nome, $resto]) {
            $palavras = preg_split('/\s+/', trim($resto)) ?: [];
            $tipo = self::TIPOS[strtolower($palavras[0])] ?? 'texto';
            preg_match('/\bExample:\s*(.+)$/i', $resto, $exemplo);
            // Exemplo com "=>" é lista escrita em PHP: não serve para quem manda JSON.
            $valor = isset($exemplo[1]) && ! str_contains($exemplo[1], '=>') && $exemplo[1] !== 'null' ? trim($exemplo[1], " '") : null;
            $campos[] = ['do_caminho' => $onde === 'urlParam'] + $this->campo($onde === 'bodyParam' ? 'corpo' : 'endereço', $nome, $tipo, in_array('required', array_slice($palavras, 0, 2), true), $valor);
        }

        return $campos;
    }

    /** @return array{do_caminho: bool, onde: string, nome: string, tipo: string, obrigatorio: bool, significa: string, exemplo: ?string} */
    private function campo(string $onde, string $nome, string $tipo, bool $obrigatorio, ?string $exemplo): array
    {
        return ['do_caminho' => false, 'onde' => $onde, 'nome' => $nome, 'tipo' => $tipo, 'obrigatorio' => $obrigatorio, 'significa' => $this->textos['campos'][Str::afterLast($nome, '.')] ?? '', 'exemplo' => $exemplo];
    }

    /** A resposta anotada na chamada, em JSON arrumado; anotação que não é JSON válido vai como está escrita. */
    private function resposta(string $chave, string $anotacao): ?string
    {
        $arrumar = fn (mixed $v): string => (string) json_encode($v, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        if (array_key_exists($chave, $this->textos['respostas'])) {
            return $arrumar($this->textos['respostas'][$chave]);
        }
        if (! preg_match('/@response\s*(?:\d{3}\s*)?([\[{].*)$/s', $anotacao, $m)) {
            return null;
        }
        $texto = (string) preg_replace(['/^[ \t]*\*(?!\/)[ \t]?/m', '/\*\/\s*$/'], '', $m[1]);
        $texto = trim((string) preg_replace('/^\s*@\w+.*$/ms', '', $texto));
        $lido = json_decode($texto);

        return $lido === null ? null : $arrumar($lido);
    }

    /**
     * Os campos do corpo como o OpenAPI pede: `sells.*.products.*.quantity` vira lista dentro de lista.
     *
     * @param  list<array{nome: string, tipo: string, obrigatorio: bool, significa: string, exemplo: ?string}>  $campos
     * @return array<string, mixed>
     */
    private function corpo(array $campos): array
    {
        [$raiz, $dentro] = [[], []];
        foreach ($campos as $f) {
            [$antes, $resto] = array_pad(explode('.*.', $f['nome'], 2), 2, null);
            if ($resto === null) {
                $raiz[$f['nome']] = $f;
            } else {
                $dentro[$antes][] = ['nome' => $resto] + $f;
            }
        }
        $propriedades = array_map(fn (array $f) => $this->esquema($f) + ['description' => $f['significa']], $raiz);
        foreach ($dentro as $nome => $itens) {
            $propriedades[$nome] = ['type' => 'array', 'items' => $this->corpo($itens)] + ($propriedades[$nome] ?? []);
        }

        return array_filter(['type' => 'object', 'required' => array_values(array_column(array_filter($raiz, fn (array $f) => $f['obrigatorio']), 'nome')), 'properties' => $propriedades]);
    }

    /** @param array{tipo: string, exemplo: ?string} $campo @return array<string, mixed> */
    private function esquema(array $campo): array
    {
        $tipo = ['inteiro' => 'integer', 'número' => 'number', '0 ou 1' => 'integer', 'lista' => 'array'][$campo['tipo']] ?? 'string';

        return ['type' => $tipo] + ($tipo === 'array' ? ['items' => (object) []] : []) + ($campo['exemplo'] === null || $tipo === 'array' ? [] : ['example' => is_numeric($campo['exemplo']) && $tipo !== 'string' ? $campo['exemplo'] + 0 : $campo['exemplo']]);
    }
}
