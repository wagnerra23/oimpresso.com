<?php

declare(strict_types=1);

namespace Modules\RecurringBilling\Services;

use DomainException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\RecurringBilling\Models\Invoice;
use Modules\RecurringBilling\Models\Plan;
use Modules\RecurringBilling\Models\Subscription;
use Modules\RecurringBilling\Support\CicloDaAssinatura;
use Modules\RecurringBilling\Support\DocumentoDoCliente;
use Ramsey\Uuid\Uuid;

/**
 * US-RB-072 — contratos por planilha (CSV com ponto e vírgula). Entrar: confere linha a linha e só grava depois do
 * aceite; a mesma linha importada de novo não cria outro contrato. Sair: contratos ou faturas, com proteção contra
 * fórmula em célula.
 */
final class PlanilhaDeContratos
{
    public const COLUNAS = ['cliente', 'plano', 'valor', 'ciclo', 'vencimento', 'forma', 'licencas'];

    private const FORMAS = ['boleto' => 'boleto', 'pix' => 'pix', 'cartao' => 'card', 'cartão' => 'card'];

    public function __construct(private readonly ContratoDaMensalidade $contratos) {}

    /**
     * `cliente` é o CPF ou CNPJ, ou o nome igual ao do cadastro.
     *
     * @return array{linhas: list<array<string, mixed>>, validas: int, com_erro: int, repetidas: int, criadas: int, problema: ?string}
     */
    public function importar(int $businessId, string $csv, bool $gravar): array
    {
        $r = ['linhas' => [], 'validas' => 0, 'com_erro' => 0, 'repetidas' => 0, 'criadas' => 0, 'problema' => null];
        $csv = mb_check_encoding($csv, 'UTF-8') ? $csv : mb_convert_encoding($csv, 'UTF-8', 'Windows-1252');
        $linhas = array_values(array_filter(preg_split('/\R/', ltrim($csv, "\xEF\xBB\xBF")) ?: [], fn ($l) => trim($l, " ;\t") !== ''));
        $cab = array_map(fn ($c) => mb_strtolower(trim((string) $c)), str_getcsv((string) ($linhas[0] ?? ''), ';', '"', ''));
        if (array_diff(['cliente', 'valor', 'ciclo', 'vencimento'], $cab) !== []) {
            return ['problema' => 'A primeira linha precisa ter: '.implode('; ', self::COLUNAS).'.'] + $r;
        }
        if (count($linhas) > 5001) {
            return ['problema' => 'Até 5.000 contratos por planilha.'] + $r;
        }
        $vistas = [];
        foreach (array_slice($linhas, 1) as $i => $texto) {
            $c = array_combine($cab, array_slice(array_pad(array_map('trim', str_getcsv($texto, ';', '"', '')), count($cab), ''), 0, count($cab)));
            [$dados, $erro, $plano] = $this->conferir($businessId, $c);
            $chave = Uuid::uuid5(Uuid::NAMESPACE_OID, $businessId.'|'.json_encode($dados))->toString();
            $repetida = $erro === null && (isset($vistas[$chave]) || Subscription::query()->withTrashed()->where('business_id', $businessId)->where('envio_chave', $chave)->exists());
            $conferido = [];
            if ($erro === null && ! $repetida) {
                // Abaixo do preço do plano, a planilha passa pelo mesmo limite da tela "Nova assinatura".
                try {
                    $conferido = $this->contratos->conferirCriacao($businessId, $plano, (int) round((float) $dados['valor'] * 100), (string) $dados['ciclo']);
                } catch (DomainException $e) {
                    $erro = $e->getMessage();
                }
            }
            if ($erro === null) {
                $vistas[$chave] = true;
            }
            $situacao = $erro !== null ? 'erro' : ($repetida ? 'repetida' : 'ok');
            $r[['erro' => 'com_erro', 'repetida' => 'repetidas', 'ok' => 'validas'][$situacao]]++;
            if ($situacao === 'ok' && $gravar) {
                $this->criar($businessId, $dados, $chave, $conferido);
                $r['criadas']++;
            }
            $r['linhas'][] = ['linha' => $i + 2, 'cliente' => $c['cliente'], 'valor' => $c['valor'], 'vencimento' => $c['vencimento'], 'situacao' => $situacao,
                'motivo' => $erro ?? ($repetida ? 'Já importada.' : null)];
        }

        return $r;
    }

    /** @return array{0: array<string, mixed>, 1: ?string, 2: ?Plan} */
    private function conferir(int $businessId, array $c): array
    {
        $digitos = preg_replace('/\D+/', '', $c['cliente']) ?? '';
        $q = DB::table('contacts')->where('business_id', $businessId)->whereIn('type', ['customer', 'both'])->whereNull('deleted_at');
        $ids = (in_array(strlen($digitos), [11, 14], true)
            ? $q->whereRaw(DocumentoDoCliente::digitos().' = ?', [$digitos])
            : $q->where(fn ($w) => $w->where('name', $c['cliente'])->orWhere('supplier_business_name', $c['cliente'])))->limit(2)->pluck('id');
        if ($ids->count() !== 1) {
            return [[], $ids->isEmpty() ? 'Cliente não encontrado.' : 'Mais de um cliente com esse nome ou documento.', null];
        }
        // "1.234,56" ou "1234.56": a vírgula, quando existe, é a decimal.
        $v = str_contains($c['valor'], ',') ? str_replace(['.', ','], ['', '.'], $c['valor']) : $c['valor'];
        $v = trim(str_replace('R$', '', $v));
        if (! preg_match('/^\d{1,9}(\.\d{1,2})?$/', $v) || (float) $v <= 0) {
            return [[], 'Valor inválido.', null];
        }
        $ciclo = CicloDaAssinatura::daTela(mb_strtolower($c['ciclo']));
        if (CicloDaAssinatura::doPlano($ciclo) === null) {
            return [[], 'Ciclo: mensal, trimestral, semestral ou anual.', null];
        }
        $data = preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', $c['vencimento'], $m) ? "{$m[3]}-{$m[2]}-{$m[1]}" : $c['vencimento'];
        $p = preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $data, $m) === 1 && checkdate((int) $m[2], (int) $m[3], (int) $m[1]);
        if (! $p || $data < Carbon::today()->toDateString()) {
            return [[], $p ? 'O vencimento já passou.' : 'Vencimento inválido.', null];
        }
        $plano = null;
        if (($c['plano'] ?? '') !== '') {
            $plano = Plan::query()->where('business_id', $businessId)->where('ativo', true)->where(fn ($q) => $q->where('name', $c['plano'])->orWhere('slug', $c['plano']))->first();
            if ($plano === null) {
                return [[], 'Plano não encontrado ou desativado.', null];
            }
        }
        $forma = mb_strtolower($c['forma'] ?? '') ?: 'boleto';
        if (! isset(self::FORMAS[$forma])) {
            return [[], 'Forma: boleto, pix ou cartão.', null];
        }
        $licencas = $c['licencas'] ?? '';
        if ($licencas !== '' && (! ctype_digit($licencas) || (int) $licencas < 1 || (int) $licencas > 999)) {
            return [[], 'Licenças: de 1 a 999.', null];
        }

        return [['contact_id' => (int) $ids[0], 'plan_id' => $plano?->id, 'valor' => number_format((float) $v, 2, '.', ''), 'ciclo' => $ciclo, 'vencimento' => $data,
            'forma' => self::FORMAS[$forma], 'licencas' => $licencas === '' ? null : (int) $licencas], null, $plano];
    }

    /** @param  array<string, mixed>  $conferido */
    private function criar(int $businessId, array $d, string $chave, array $conferido): void
    {
        Subscription::create(['business_id' => $businessId, 'plan_id' => $d['plan_id'], 'contact_id' => $d['contact_id'], 'status' => 'active',
            'start_date' => Carbon::today()->toDateString(), 'next_due_date' => $d['vencimento'], 'billing_anchor_date' => $d['vencimento'], 'payment_method' => $d['forma'],
            'licencas_contratadas' => $d['licencas'], 'envio_chave' => $chave, 'metadata' => ['valor' => $d['valor'], 'ciclo' => $d['ciclo'], 'created_via' => 'planilha'] + $conferido]);
    }

    /** @return \Generator<int, list<string|int|null>> cabeçalho e linhas */
    public function exportar(int $businessId, string $o): \Generator
    {
        if ($o === 'contratos') {
            yield ['contrato', 'cliente', 'documento', 'plano', 'situacao', 'valor', 'ciclo', 'inicio', 'proxima_cobranca', 'fim', 'licencas', 'forma'];
            foreach (Subscription::query()->where('business_id', $businessId)->with(['plan', 'contact'])->orderBy('id')->lazyById(500) as $s) {
                yield array_map(self::celula(...), [$s->id, $s->contact?->name, $s->contact?->tax_number ?: $s->contact?->cpf_cnpj, $s->plan?->name, $s->status, self::numero($this->contratos->mensalidade($s)),
                    CicloDaAssinatura::de($s), $s->start_date?->format('d/m/Y'), $s->next_due_date?->format('d/m/Y'), $s->vigencia_fim?->format('d/m/Y'), $s->licencas_contratadas, $s->payment_method]);
            }

            return;
        }
        yield ['fatura', 'contrato', 'cliente', 'documento', 'vencimento', 'valor', 'situacao', 'pago_em'];
        foreach (Invoice::query()->where('business_id', $businessId)->with('contact')->orderBy('id')->lazyById(500) as $f) {
            yield array_map(self::celula(...), [$f->numero_documento, $f->subscription_id, $f->contact?->name, $f->contact?->tax_number ?: $f->contact?->cpf_cnpj, $f->vencimento?->format('d/m/Y'),
                self::numero((int) round((float) $f->valor * 100)), $f->status, $f->pago_em?->format('d/m/Y')]);
        }
    }

    private static function numero(int $centavos): string
    {
        return number_format($centavos / 100, 2, ',', '');
    }

    /** Texto que o Excel leria como fórmula ganha um apóstrofo. */
    private static function celula(mixed $v): string
    {
        $t = (string) $v;

        return $t !== '' && in_array($t[0], ['=', '+', '-', '@', "\t", "\r"], true) && ! is_numeric(str_replace(',', '.', $t)) ? "'".$t : $t;
    }
}
