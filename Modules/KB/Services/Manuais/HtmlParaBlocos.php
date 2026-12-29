<?php

declare(strict_types=1);

namespace Modules\KB\Services\Manuais;

use DOMDocument;
use DOMElement;
use DOMNode;
use DOMText;

/**
 * Converte o HTML do editor antigo (`essentials_kb.content`) nos blocos que o leitor da `/kb` desenha.
 *
 * Só sai texto: nenhuma marcação do HTML chega ao bloco, e o React escapa o que sobrar.
 *
 * @phpstan-type Bloco array<string, mixed>
 */
final class HtmlParaBlocos
{
    private const FILHOS_DE_BLOCO = ['p', 'div', 'ul', 'ol', 'table', 'pre', 'h1', 'h2', 'h3', 'h4', 'h5', 'h6', 'section', 'article', 'blockquote', 'figure', 'img'];

    /** @return list<Bloco> */
    public function converter(string $html): array
    {
        if (trim($html) === '') {
            return [];
        }

        $doc = new DOMDocument;
        $antes = libxml_use_internal_errors(true);
        $doc->loadHTML('<?xml encoding="UTF-8"><html><body>'.$html.'</body></html>', LIBXML_NONET);
        libxml_clear_errors();
        libxml_use_internal_errors($antes);

        $body = $doc->getElementsByTagName('body')->item(0);

        return $body === null ? [] : $this->filhos($body);
    }

    /** Texto dos blocos sem espaço nenhum: serve para comparar com a origem e provar que nada se perdeu. */
    public static function letrasDosBlocos(array $blocos): string
    {
        $texto = '';
        array_walk_recursive($blocos, function ($valor, $chave) use (&$texto): void {
            if (is_string($valor) && ! in_array($chave, ['kind', 'src', 'alt'], true)) {
                $texto .= $valor;
            }
        });

        return self::semEspaco($texto);
    }

    public static function letrasDoHtml(string $html): string
    {
        return self::semEspaco(html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8'));
    }

    private static function semEspaco(string $texto): string
    {
        return (string) preg_replace('/[\s\x{00A0}]+/u', '', $texto);
    }

    /** @return list<Bloco> */
    private function filhos(DOMNode $pai): array
    {
        $blocos = [];
        $solto = '';
        $fechar = function () use (&$blocos, &$solto): void {
            $texto = $this->linhas($solto);
            if ($texto !== '') {
                $blocos[] = ['kind' => 'para', 't' => $texto];
            }
            $solto = '';
        };

        foreach ($pai->childNodes as $no) {
            if ($no instanceof DOMElement && $this->ehBloco($no)) {
                $fechar();
                array_push($blocos, ...$this->bloco($no));
            } else {
                $solto .= $this->texto($no);
            }
        }
        $fechar();

        return $blocos;
    }

    private function ehBloco(DOMElement $el): bool
    {
        return in_array($el->tagName, self::FILHOS_DE_BLOCO, true) || $this->temBloco($el);
    }

    private function temBloco(DOMElement $el): bool
    {
        foreach (self::FILHOS_DE_BLOCO as $tag) {
            if ($el->getElementsByTagName($tag)->length > 0) {
                return true;
            }
        }

        return false;
    }

    /** @return list<Bloco> */
    private function bloco(DOMElement $el): array
    {
        if (preg_match('/^h[1-6]$/', $el->tagName) === 1) {
            $t = str_replace("\n", ' ', $this->linhas($this->texto($el)));

            return $t === '' ? [] : [['kind' => 'h2', 't' => $t]];
        }

        return match ($el->tagName) {
            'ul', 'ol' => $this->lista($el),
            'table' => $this->tabela($el),
            'pre' => $this->codigo($el),
            'img' => $this->imagem($el),
            default => $this->filhos($el),
        };
    }

    /** @return list<Bloco> */
    private function lista(DOMElement $el): array
    {
        $itens = [];
        foreach ($el->getElementsByTagName('li') as $li) {
            // Item com lista dentro: aqui entra só o texto dele; os filhos já vêm no mesmo laço.
            $texto = '';
            foreach ($li->childNodes as $no) {
                if (! $no instanceof DOMElement || ! in_array($no->tagName, ['ul', 'ol'], true)) {
                    $texto .= $this->texto($no);
                }
            }
            $texto = $this->linhas($texto);
            if ($texto !== '') {
                $itens[] = $texto;
            }
        }

        return $itens === [] ? [] : [['kind' => 'list', 'items' => $itens]];
    }

    /** @return list<Bloco> */
    private function tabela(DOMElement $el): array
    {
        $linhas = [];
        foreach ($el->getElementsByTagName('tr') as $tr) {
            $celulas = [];
            foreach ($tr->childNodes as $td) {
                if ($td instanceof DOMElement && in_array($td->tagName, ['td', 'th'], true)) {
                    $celulas[] = $this->linhas($this->texto($td));
                }
            }
            if (implode('', $celulas) !== '') {
                $linhas[] = $celulas;
            }
        }

        return $linhas === [] ? [] : [['kind' => 'table', 'rows' => $linhas]];
    }

    /** @return list<Bloco> */
    private function codigo(DOMElement $el): array
    {
        $texto = str_replace(["\r\n", "\u{00A0}"], ["\n", ' '], $this->texto($el));
        $texto = rtrim((string) preg_replace('/^(?:[ \t]*\n)+/', '', $texto));

        return trim($texto) === '' ? [] : [['kind' => 'code', 't' => $texto]];
    }

    /** @return list<Bloco> */
    private function imagem(DOMElement $el): array
    {
        $src = trim($el->getAttribute('src'));

        return preg_match('#^(https?://|/)#i', $src) === 1
            ? [['kind' => 'image', 'src' => $src, 'alt' => $el->getAttribute('alt')]]
            : [];
    }

    private function texto(DOMNode $no): string
    {
        if ($no instanceof DOMText) {
            return $no->data;
        }
        if ($no instanceof DOMElement && $no->tagName === 'br') {
            return "\n";
        }
        $t = '';
        foreach ($no->childNodes as $filho) {
            $t .= $this->texto($filho);
        }

        return $t;
    }

    /** Linhas aparadas, sem linha vazia no começo e no fim e com no máximo uma vazia no meio. */
    private function linhas(string $texto): string
    {
        $linhas = array_map(
            fn (string $l) => trim((string) preg_replace('/[^\S\n]+|\x{00A0}+/u', ' ', $l)),
            preg_split('/\R/u', $texto) ?: [],
        );

        return trim((string) preg_replace('/\n{3,}/', "\n\n", implode("\n", $linhas)));
    }
}
