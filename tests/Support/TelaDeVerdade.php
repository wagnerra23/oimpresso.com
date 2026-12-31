<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\UploadedFile;
use RuntimeException;

/**
 * Abre a tela React de produção num navegador de mentira (jsdom, pelo Vitest) e atende os pedidos dela com o Laravel
 * deste processo, dentro da transação do teste. Existe porque o defeito de 28/12/2026 estava entre a tela e a rota: a
 * gaveta mostrava um texto limpo e mandava esse texto de volta. O teste da rota montava o envio à mão, o da tela usava
 * formulário de mentira, e os dois passavam.
 *
 * Um só Vitest atende o arquivo de teste inteiro: abrir custa uns segundos, cada tela depois custa bem menos.
 */
final class TelaDeVerdade
{
    /** @var resource|null */
    private static $processo = null;

    /** @var resource|null */
    private static $conexao = null;

    private static string $diario = '';

    /** @var list<array{cabecalhos: array<string, string>, metodo: string, rota: string, envio: array<string, mixed>, situacao: int, erro: string}> */
    public array $gravacoes = [];

    /** @var array<string, string> os cookies que o sistema devolveu, como o navegador guarda */
    private array $cookies = [];

    private function __construct(private readonly TestCase $teste) {}

    /** @param  array<string, mixed>  $dados  o que o roteiro precisa saber, como o número da venda */
    public static function percorrer(TestCase $teste, string $url, string $roteiro, array $dados = []): self
    {
        self::ligar();
        $tela = new self($teste);
        self::mandar(['ordem' => 'abrir', 'url' => $url, 'roteiro' => $roteiro, 'dados' => (object) $dados,
            'versao' => (string) app(\App\Http\Middleware\HandleInertiaRequests::class)->version(request())]);
        for (;;) {
            $m = self::ler(90);
            if (isset($m['fim'])) {
                if (isset($m['erro'])) {
                    throw new RuntimeException("Na tela, \"{$roteiro}\": {$m['erro']}".$tela->relato());
                }

                return $tela;
            }
            self::mandar(['n' => $m['n'], 'resposta' => $tela->atender($m)]);
        }
    }

    public static function desligar(): void
    {
        if (self::$conexao !== null) {
            self::mandar(['ordem' => 'sair']);
            fclose(self::$conexao);
        }
        if (self::$processo !== null) {
            proc_close(self::$processo);
            @unlink(self::$diario);
        }
        self::$conexao = self::$processo = null;
    }

    /** Os pedidos que gravam, para a mensagem de quem falhou. */
    public function relato(): string
    {
        return $this->gravacoes === [] ? "\nA tela não mandou nenhuma gravação." : "\nGravações: ".implode('; ', array_map(
            fn (array $g): string => "{$g['metodo']} {$g['rota']} -> {$g['situacao']} {$g['erro']}", $this->gravacoes));
    }

    /**
     * @param  array{metodo: string, url: string, cabecalhos: array<string, string>, texto: ?string, campos: ?list<array{0: string, 1: mixed}>}  $m
     * @return array{status: int, url: string, cabecalhos: array<string, string>, corpo: string}
     */
    private function atender(array $m): array
    {
        [$metodo, $url] = [$m['metodo'], $m['url']];
        [$campos, $arquivos] = self::campos($m['campos'] ?? null);
        $servidor = [];
        foreach ($m['cabecalhos'] as $nome => $valor) {
            $nome = strtoupper(str_replace('-', '_', $nome));
            $servidor[in_array($nome, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true) ? $nome : "HTTP_{$nome}"] = $valor;
        }
        if ($m['texto'] !== null && str_contains($servidor['CONTENT_TYPE'] ?? '', 'urlencoded')) {
            parse_str($m['texto'], $campos);
        }
        for ($voltas = 0; ; $voltas++) {
            $r = $this->teste->call($metodo, $url, $campos, $this->cookies, $arquivos, $servidor, $m['texto']);
            foreach ($r->headers->getCookies() as $c) {
                $this->cookies[$c->getName()] = (string) $c->getValue();
            }
            $pedido = app('request');
            if (! in_array($metodo, ['GET', 'HEAD'], true)) {
                $this->gravacoes[] = [
                    'cabecalhos' => array_diff_key($servidor, ['CONTENT_TYPE' => 1]), 'metodo' => $pedido->method(), 'rota' => (string) $pedido->route()?->uri(), 'envio' => $pedido->except(['_token', '_method']),
                    // 409 com este cabeçalho é o Inertia mandando o navegador para uma tela Blade: salvou.
                    'corpo' => $r->isRedirect() ? '' : (string) $r->baseResponse->getContent(),
                    'situacao' => $r->headers->has('X-Inertia-Location') ? 302 : $r->getStatusCode(), 'erro' => mb_strimwidth(trim(($r->exception?->getMessage() ?? '').' '.
                        (session('errors') ? json_encode(session('errors')->all(), JSON_UNESCAPED_UNICODE) : '').' '.
                        (((array) session('status', []))['success'] ?? 1 ? '' : (string) (session('status.msg')))), 0, 600, '…'),
                ];
            }
            if (! $r->isRedirect() || $voltas > 5) {
                break;
            }
            [$metodo, $url, $campos, $arquivos, $m['texto']] = ['GET', (string) $r->headers->get('Location'), [], [], null];
        }
        $corpo = $r->baseResponse instanceof \Symfony\Component\HttpFoundation\StreamedResponse ? $r->streamedContent() : (string) $r->getContent();

        return ['status' => $r->getStatusCode(), 'url' => $url, 'corpo' => $corpo,
            'cabecalhos' => array_map(fn (array $v): string => implode(', ', $v), $r->headers->allPreserveCaseWithoutCookies() ? array_change_key_case($r->headers->allPreserveCaseWithoutCookies()) : [])];
    }

    /** @return array{0: array<mixed>, 1: array<mixed>} campos e arquivos, como o PHP os receberia do navegador */
    private static function campos(?array $pares): array
    {
        $texto = [];
        $arquivos = [];
        foreach ($pares ?? [] as [$nome, $valor]) {
            if (is_array($valor)) {
                $arquivos[$nome] = UploadedFile::fake()->createWithContent($valor['nome'], (string) base64_decode($valor['base64']));
            } else {
                $texto[] = urlencode($nome).'='.urlencode($valor);
            }
        }
        parse_str(implode('&', $texto), $campos);

        return [$campos, $arquivos];
    }

    private static function ligar(): void
    {
        if (self::$conexao !== null) {
            return;
        }
        // A rodada da noite no CT 100 não tem Node. Na fila testes-que-avisam tem de ter: lá, faltar é erro, não pulo.
        if (! getenv('TESTES_QUE_AVISAM') && (new \Symfony\Component\Process\ExecutableFinder)->find('node') === null) {
            \PHPUnit\Framework\Assert::markTestSkipped('Precisa do Node: roda na fila testes-que-avisam.');
        }
        $porta = stream_socket_server('tcp://127.0.0.1:0', $n, $erro) ?: throw new RuntimeException("Sem soquete: {$erro}");
        $numero = (int) substr(strrchr((string) stream_socket_get_name($porta, false), ':'), 1);
        self::$diario = (string) tempnam(sys_get_temp_dir(), 'tela');
        self::$processo = proc_open(['node', 'node_modules/vitest/vitest.mjs', 'run', '--config', 'tests/Feature/SalvarSemMexer/tela/vitest.config.ts', 'tests/Feature/SalvarSemMexer/tela/salvar.tela.tsx'],
            [['file', '/dev/null', 'r'], ['file', self::$diario, 'w'], ['file', self::$diario, 'a']], $canos, base_path(),
            ['TELA_DE_VERDADE_PORTA' => (string) $numero, 'TZ' => 'America/Sao_Paulo', 'PATH' => (string) getenv('PATH'), 'HOME' => (string) getenv('HOME')]) ?: null;
        self::$conexao = @stream_socket_accept($porta, 90) ?: throw new RuntimeException('O Vitest não abriu: '.self::fimDoDiario());
        fclose($porta);
        register_shutdown_function([self::class, 'desligar']);
        isset(self::ler(60)['pronta']) || throw new RuntimeException('O Vitest não ficou pronto.');
    }

    private static function mandar(array $m): void
    {
        $linha = json_encode($m, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE)."\n";
        for ($feito = 0; $feito < strlen($linha); $feito += $n) {
            $n = fwrite(self::$conexao, substr($linha, $feito)) ?: throw new RuntimeException('A tela caiu: '.self::fimDoDiario());
        }
    }

    /** @return array<string, mixed> */
    private static function ler(int $segundos): array
    {
        stream_set_timeout(self::$conexao, $segundos);
        $linha = fgets(self::$conexao);
        if ($linha === false) {
            throw new RuntimeException("A tela não respondeu em {$segundos}s: ".self::fimDoDiario());
        }

        return json_decode($linha, true, 512, JSON_THROW_ON_ERROR);
    }

    private static function fimDoDiario(): string
    {
        return mb_substr((string) @file_get_contents(self::$diario), -3000);
    }
}
