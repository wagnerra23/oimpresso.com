<?php

declare(strict_types=1);

namespace Tests\Support;

use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;

/**
 * Lê o formulário do HTML e devolve o que o navegador mandaria com a pessoa clicando em Salvar sem tocar em nada:
 * campo desligado não vai, caixa desmarcada não vai, lista sem escolha manda a primeira opção, senha vai vazia.
 * O que um script da tela preenche ao abrir não aparece aqui: tela que depende disso vai pela TelaDeVerdade.
 */
final class FormularioBlade
{
    /** @return array{metodo: string, url: string, campos: array<mixed>, caixas: list<string>} */
    public static function ler(string $html, string $acaoContem): array
    {
        $doc = new DOMDocument;
        @$doc->loadHTML('<?xml encoding="utf-8"?><div>'.$html.'</div>', LIBXML_NOERROR | LIBXML_NOWARNING);
        $x = new DOMXPath($doc);
        $form = null;
        foreach ($x->query('//form') as $f) {
            if ($f instanceof DOMElement && str_contains($f->getAttribute('action'), $acaoContem)) {
                $form = $f;
                break;
            }
        }
        $form ?? throw new RuntimeException("Não há formulário para \"{$acaoContem}\" na tela. Há: ".implode(', ', array_map(fn ($f) => $f->getAttribute('action'), iterator_to_array($x->query('//form')))));
        $dentro = $x->query('.//input|.//select|.//textarea', $form);
        $fora = $form->getAttribute('id') === '' ? [] : iterator_to_array($x->query("//*[@form='{$form->getAttribute('id')}'][self::input or self::select or self::textarea]"));
        $pares = [];
        $caixas = [];
        foreach ([...iterator_to_array($dentro), ...$fora] as $c) {
            $nome = $c->getAttribute('name');
            if ($nome === '' || $c->hasAttribute('disabled') || $x->query('ancestor::fieldset[@disabled]', $c)->length > 0) {
                continue;
            }
            $tipo = strtolower($c->getAttribute('type'));
            if ($c->tagName === 'textarea') {
                $pares[] = [$nome, preg_replace('/^\n/', '', $c->textContent)];
            } elseif ($c->tagName === 'select') {
                $opcoes = iterator_to_array($x->query('.//option', $c));
                $escolhidas = array_filter($opcoes, fn ($o) => $o->hasAttribute('selected'));
                if (! $c->hasAttribute('multiple')) {
                    $escolhidas = array_slice($escolhidas === [] ? $opcoes : $escolhidas, $escolhidas === [] ? 0 : -1, 1);
                }
                foreach ($escolhidas as $o) {
                    $pares[] = [$nome, $o->hasAttribute('value') ? $o->getAttribute('value') : trim($o->textContent)];
                }
            } elseif (in_array($tipo, ['checkbox', 'radio'], true)) {
                $caixas[] = strtok($nome, '[');
                if ($c->hasAttribute('checked')) {
                    $pares[] = [$nome, $c->hasAttribute('value') ? $c->getAttribute('value') : 'on'];
                }
            } elseif (! in_array($tipo, ['submit', 'button', 'image', 'reset', 'file'], true)) {
                $pares[] = [$nome, $c->getAttribute('value')];
            }
        }
        parse_str(implode('&', array_map(fn (array $p): string => urlencode($p[0]).'='.urlencode($p[1]), $pares)), $campos);
        $metodo = strtoupper((string) ($campos['_method'] ?? ($form->getAttribute('method') ?: 'GET')));
        unset($campos['_token'], $campos['_method']);

        return ['metodo' => $metodo, 'url' => $form->getAttribute('action'), 'campos' => $campos, 'caixas' => array_values(array_unique($caixas))];
    }
}
