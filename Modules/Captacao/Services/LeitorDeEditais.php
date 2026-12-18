<?php

declare(strict_types=1);

namespace Modules\Captacao\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;
use Modules\Captacao\Ai\Agents\ExtrairEditaisAgent;
use Modules\Captacao\Entities\EditalDoCatalogo;
use Modules\Captacao\Entities\PaginaDeEditais;
use Throwable;

/**
 * O robô de editais (ADR 0504 D4): lê cada página oficial ativa, e só quando o texto mudou pede à
 * Jana a lista de editais. Cada edital novo entra PENDENTE; o que já foi publicado ou recusado por
 * uma pessoa não é sobrescrito.
 */
class LeitorDeEditais
{
    /** Teto de texto enviado à IA por página (caracteres). */
    public const TETO_TEXTO = 40000;

    /** Textos que a IA às vezes devolve no lugar do null (mesma lista da transcrição do Fisio). */
    private const VAZIOS = ['null', 'none', 'nil', 'undefined', 'n/a', 'n.a.', 'na', '-', '--', '—', '–', '?'];

    /**
     * Lê todas as páginas ativas (ou só uma). Devolve o resumo por página.
     *
     * @return array<int, array{pagina: string, situacao: string, novos: int}>
     */
    public function lerTodas(?int $paginaId = null): array
    {
        $q = PaginaDeEditais::query()->where('ativa', true)->orderBy('id');
        if ($paginaId !== null) {
            $q->whereKey($paginaId);
        }

        return $q->get()->map(fn (PaginaDeEditais $p) => ['pagina' => $p->nome] + $this->ler($p))->all();
    }

    /** @return array{situacao: string, novos: int} */
    public function ler(PaginaDeEditais $pagina): array
    {
        try {
            $resposta = Http::timeout(30)->withHeaders(['User-Agent' => 'oimpresso-captacao/1.0'])->get($pagina->url);
            if (! $resposta->successful()) {
                return $this->erro($pagina, "HTTP {$resposta->status()}");
            }
            $texto = self::textoDaPagina($resposta->body(), $pagina->url);
        } catch (Throwable $e) {
            return $this->erro($pagina, $e->getMessage());
        }

        $hash = hash('sha256', $texto);
        if ($hash === $pagina->ultimo_hash) {
            $pagina->update(['lida_em' => now(), 'ultimo_erro' => null]);

            return ['situacao' => 'sem_mudanca', 'novos' => 0];
        }

        try {
            $resposta = (new ExtrairEditaisAgent)->prompt(ExtrairEditaisAgent::montarPrompt($pagina->nome, $pagina->url, $texto));
            $editais = $resposta['editais'] ?? [];
        } catch (Throwable $e) {
            return $this->erro($pagina, 'IA: '.$e->getMessage());
        }

        $novos = 0;
        foreach (is_array($editais) ? $editais : [] as $bruto) {
            if (is_array($bruto) && $this->gravar($pagina, $bruto)) {
                $novos++;
            }
        }
        $pagina->update(['ultimo_hash' => $hash, 'lida_em' => now(), 'ultimo_erro' => null]);

        return ['situacao' => 'lida', 'novos' => $novos];
    }

    /** Grava um edital extraído. true = entrou novo na fila. */
    private function gravar(PaginaDeEditais $pagina, array $bruto): bool
    {
        $c = [];
        foreach (ExtrairEditaisAgent::CAMPOS as $campo) {
            $c[$campo] = self::limpar($bruto[$campo] ?? null);
        }
        if (! is_string($c['titulo']) || $c['titulo'] === '') {
            return false;
        }
        $link = is_string($c['link']) ? self::absoluto($c['link'], $pagina->url) : null;
        $origemId = hash('sha256', $link ?? ($pagina->url.'|'.mb_strtolower($c['titulo'])));

        $dados = [
            'pagina_id' => $pagina->id,
            'titulo' => mb_substr($c['titulo'], 0, 255),
            'orgao' => is_string($c['orgao']) ? mb_substr($c['orgao'], 0, 191) : null,
            'numero_edital' => is_string($c['numero_edital']) ? mb_substr($c['numero_edital'], 0, 60) : null,
            'inscricao_de' => self::data($c['inscricao_de']),
            'inscricao_ate' => self::data($c['inscricao_ate']),
            'link' => $link !== null ? mb_substr($link, 0, 500) : null,
            'areas' => is_array($c['areas']) ? array_values(array_filter($c['areas'], 'is_string')) : [],
            'abrangencia' => is_string($c['abrangencia']) ? mb_substr($c['abrangencia'], 0, 120) : null,
            'valor_maximo' => is_numeric($c['valor_maximo']) && (float) $c['valor_maximo'] > 0 ? round((float) $c['valor_maximo'], 2) : null,
            'resumo' => is_string($c['resumo']) ? $c['resumo'] : null,
        ];

        $existente = EditalDoCatalogo::query()->where('origem', EditalDoCatalogo::ROBO)->where('origem_id', $origemId)->first();
        if ($existente !== null) {
            // Decisão humana (publicado/recusado) não é desfeita pela releitura.
            if ($existente->situacao === EditalDoCatalogo::PENDENTE) {
                $existente->update($dados);
            }

            return false;
        }
        EditalDoCatalogo::query()->create($dados + [
            'origem' => EditalDoCatalogo::ROBO, 'origem_id' => $origemId, 'situacao' => EditalDoCatalogo::PENDENTE, 'tipo' => 'edital',
        ]);

        return true;
    }

    /** @return array{situacao: string, novos: int} */
    private function erro(PaginaDeEditais $pagina, string $msg): array
    {
        $pagina->update(['lida_em' => now(), 'ultimo_erro' => mb_substr($msg, 0, 1000)]);

        return ['situacao' => 'erro', 'novos' => 0];
    }

    /** HTML → texto, mantendo o endereço de cada link entre parênteses. */
    public static function textoDaPagina(string $html, string $base): string
    {
        $html = (string) preg_replace('#<(script|style|noscript|svg)\b[^>]*>.*?</\1>#is', ' ', $html);
        $html = (string) preg_replace_callback('#<a\s[^>]*href=["\']([^"\'#]+)["\'][^>]*>(.*?)</a>#is', function (array $m) use ($base) {
            return ' '.strip_tags($m[2]).' ('.self::absoluto(html_entity_decode($m[1]), $base).') ';
        }, $html);
        $html = (string) preg_replace('#<(br|/p|/div|/li|/tr|/h[1-6])\b[^>]*>#i', "\n", $html);
        $texto = html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $texto = (string) preg_replace("/[ \t\x{00A0}]+/u", ' ', $texto);
        $texto = trim((string) preg_replace("/\s*\n\s*/", "\n", $texto));

        return mb_substr($texto, 0, self::TETO_TEXTO);
    }

    public static function absoluto(string $link, string $base): string
    {
        $link = trim($link);
        if (preg_match('#^https?://#i', $link)) {
            return $link;
        }
        $p = parse_url($base);
        $raiz = ($p['scheme'] ?? 'https').'://'.($p['host'] ?? '');
        if (str_starts_with($link, '//')) {
            return ($p['scheme'] ?? 'https').':'.$link;
        }
        if (str_starts_with($link, '/')) {
            return $raiz.$link;
        }
        $dir = isset($p['path']) ? rtrim(substr($p['path'], 0, (int) strrpos($p['path'], '/') + 1), '/') : '';

        return $raiz.$dir.'/'.$link;
    }

    private static function limpar(mixed $v): mixed
    {
        if (is_string($v)) {
            $v = trim($v);

            return ($v === '' || in_array(mb_strtolower($v), self::VAZIOS, true)) ? null : $v;
        }

        return $v;
    }

    private static function data(mixed $v): ?string
    {
        if (! is_string($v) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            return null;
        }
        try {
            return Carbon::createFromFormat('Y-m-d', $v)->format('Y-m-d');
        } catch (Throwable) {
            return null;
        }
    }
}
