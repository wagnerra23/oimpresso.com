<?php

declare(strict_types=1);

namespace App\Services\Suprimentos\Painel;

use App\BusinessLocation;
use App\Contact;
use DateTimeImmutable;
use DomainException;
use Illuminate\Support\Facades\DB;

/**
 * Lê e confere os campos dos controles de /suprimentos. Produto, fornecedor, cliente e filial só passam se forem desta empresa, e a
 * filial, se a pessoa puder usar: cada assunto recebe o dado já limpo e não repete a conferência.
 *
 * Um campo é ['rotulo' => …, 'tipo' => …, 'livre' => true (pode ficar vazio), 'opcoes' => [valor => texto], 'inicial' => …,
 * 'ajuda' => …, 'qualquer_filial' => true (o outro lado de uma transferência), 'campos' => […] (tipo itens)].
 */
final class Formulario
{
    /** @param array<string, array<string, mixed>> $campos */
    public function paraTela(Contexto $c, array $campos): array
    {
        $filiais = null;
        $saida = [];
        foreach ($campos as $chave => $f) {
            if ($f['tipo'] === 'local') {
                $filiais ??= $this->filiais($c);
                $f['opcoes'] = ($f['qualquer_filial'] ?? false) ? $filiais['todas'] : $filiais['minhas'];
            }
            if (isset($f['opcoes'])) {
                $f['opcoes'] = array_map(fn ($v, $t) => ['valor' => (string) $v, 'texto' => (string) $t], array_keys($f['opcoes']), array_values($f['opcoes']));
            }
            if (isset($f['campos'])) {
                $f['campos'] = $this->paraTela($c, $f['campos']);
            }
            unset($f['qualquer_filial']);
            $saida[] = ['chave' => $chave] + $f;
        }

        return $saida;
    }

    /** @param array<string, array<string, mixed>> $campos @param array<string, mixed> $entrada @return array<string, mixed> */
    public function ler(Contexto $c, array $campos, array $entrada): array
    {
        $saida = [];
        foreach ($campos as $chave => $f) {
            $v = $entrada[$chave] ?? null;
            if ($v === null || $v === '' || $v === []) {
                if ($f['tipo'] === 'sim') {
                    $saida[$chave] = false;
                    continue;
                }
                if (! ($f['livre'] ?? false)) {
                    throw new DomainException("Preencha {$this->nome($f)}.");
                }
                $saida[$chave] = null;
                continue;
            }
            $saida[$chave] = $this->valor($c, $f, $v);
        }

        return $saida;
    }

    private function valor(Contexto $c, array $f, mixed $v): mixed
    {
        $erro = fn (string $m = 'não é válido') => throw new DomainException(ucfirst($this->nome($f)).' '.$m.'.');
        if ($f['tipo'] === 'itens') {
            is_array($v) && count($v) <= 500 || $erro('tem itens demais');

            return array_map(fn ($i) => $this->ler($c, $f['campos'], is_array($i) ? $i : []), array_values($v));
        }
        is_scalar($v) || $erro();

        return match ($f['tipo']) {
            'texto', 'area' => mb_strlen($t = trim((string) $v)) <= ($f['tipo'] === 'texto' ? 191 : 5000) ? $t : $erro('é longo demais'),
            // A tela manda número puro (21.375); vírgula aqui seria outro formato, e adivinhar grava o valor errado.
            'numero', 'dinheiro' => is_numeric($v) && is_finite((float) $v) && (float) $v >= ($f['minimo'] ?? 0) && (float) $v < 1e12
                ? round((float) $v, 4) : $erro('precisa ser um número a partir de '.Listas::br($f['minimo'] ?? 0)),
            'data' => ($d = DateTimeImmutable::createFromFormat('!Y-m-d', (string) $v)) && $d->format('Y-m-d') === (string) $v ? (string) $v : $erro(),
            'hora' => preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', (string) $v) === 1 ? (string) $v : $erro(),
            'sim' => filter_var($v, FILTER_VALIDATE_BOOLEAN),
            'escolha' => array_key_exists((string) $v, $f['opcoes']) ? (string) $v : $erro(),
            'produto' => DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $c->empresa)
                ->whereNull('v.deleted_at')->where('v.id', (int) $v)->exists() ? (int) $v : $erro('não é desta empresa'),
            'fornecedor' => Contact::where('business_id', $c->empresa)->whereIn('type', ['supplier', 'both'])->where('id', (int) $v)->exists()
                ? (int) $v : $erro('não é desta empresa'),
            'cliente' => Contact::where('business_id', $c->empresa)->whereIn('type', ['customer', 'both'])->where('id', (int) $v)->exists()
                ? (int) $v : $erro('não é desta empresa'),
            'local' => $this->filial($c, (int) $v, (bool) ($f['qualquer_filial'] ?? false)) ? (int) $v : $erro('não é uma filial que você pode usar'),
            default => $erro(),
        };
    }

    private function filial(Contexto $c, int $id, bool $qualquer): bool
    {
        return ($qualquer || $c->podeFilial($id)) && BusinessLocation::where('business_id', $c->empresa)->where('id', $id)->exists();
    }

    private function filiais(Contexto $c): array
    {
        $todas = BusinessLocation::where('business_id', $c->empresa)->where('is_active', 1)->orderBy('name')->pluck('name', 'id')->all();

        return ['todas' => $todas, 'minhas' => array_filter($todas, fn ($id) => $c->podeFilial((int) $id), ARRAY_FILTER_USE_KEY)];
    }

    private function nome(array $f): string
    {
        return mb_strtolower($f['rotulo']);
    }
}
