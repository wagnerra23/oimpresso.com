<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Modules\ComunicacaoVisual\Http\Controllers\Concerns\ExigeRecurso;
use Modules\ComunicacaoVisual\Services\Envelopamento;

/**
 * Envelopamento de veículo (US-COMVIS-068), com a função "envelopamento" ligada; desligada, tudo responde 404.
 *
 *   PUT  …/api/veiculos/{id} { km, devolver_em } · POST …/{id}/vistoria { nome, png, aceite } · …/{id}/vaga { vaga, de, ate } · …/{id}/devolver
 *   GET  …/api/veiculos?placa=   histórico da placa; sem placa, os que estão na oficina
 *   GET  …/api/paineis?largura=&altura=&bobina=&sobreposicao=
 *
 * Permissão `comvis.os.update_status` para mudar. Outra empresa = 404. Tier 0 (ADR 0093): a empresa vem da sessão.
 */
class EnvelopamentoController extends Controller
{
    use ExigeRecurso;

    private const MUDA = ['comvis.os.update_status'];

    public function __construct(private readonly Envelopamento $veiculos) {}

    public function index(Request $request): JsonResponse
    {
        $biz = $this->entrar('envelopamento', ['comvis.os.view', ...self::MUDA]);
        $placa = trim((string) $request->query('placa', ''));

        return response()->json(['data' => $placa === '' ? $this->veiculos->naOficina($biz) : $this->veiculos->porPlaca($biz, $placa)]);
    }

    public function anotar(Request $request, int $id): JsonResponse
    {
        $biz = $this->entrar('envelopamento', self::MUDA);
        $d = $request->validate(['km' => ['sometimes', 'nullable', 'integer', 'min:0', 'max:9999999'], 'devolver_em' => ['nullable', 'date']]);

        return $this->tentar(fn () => ['id' => (int) $this->veiculos->anotar($biz, $id, $d)->id]);
    }

    public function vistoria(Request $request, int $id): JsonResponse
    {
        $biz = $this->entrar('envelopamento', self::MUDA);
        $d = $request->validate(['nome' => ['required', 'string', 'max:120'], 'png' => ['required', 'string'], 'aceite' => ['required', 'boolean']], ['nome.required' => 'Informe o nome de quem assinou.', 'png.required' => 'Falta a assinatura.']);

        return $this->tentar(fn () => ['id' => (int) $this->veiculos->assinarVistoria($biz, $id, $d['nome'], $d['png'], (bool) $d['aceite'], (int) auth()->id())->id], 201);
    }

    public function vaga(Request $request, int $id): JsonResponse
    {
        $biz = $this->entrar('envelopamento', self::MUDA);
        $d = $request->validate(['vaga' => ['required', 'string', 'max:40'], 'de' => ['required', 'date'], 'ate' => ['required', 'date']], ['vaga.required' => 'Diga a vaga.']);

        return $this->tentar(fn () => ['id' => (int) $this->veiculos->reservar($biz, $id, $d['vaga'], Carbon::parse($d['de']), Carbon::parse($d['ate']))->id]);
    }

    public function devolver(Request $request, int $id): JsonResponse
    {
        $biz = $this->entrar('envelopamento', self::MUDA);
        $d = $request->validate(['devolvida_a' => ['required', 'string', 'max:120'], 'conferido' => ['present', 'array'], 'conferido.*' => ['string'], 'cuidados' => ['nullable', 'string', 'max:1000'], 'sem_vistoria' => ['nullable', 'boolean']], ['devolvida_a.required' => 'Diga quem levou o veículo.']);

        return $this->tentar(fn () => ['id' => (int) $this->veiculos->devolver($biz, $id, $d['devolvida_a'], $d['conferido'], $d['cuidados'] ?? null, (bool) ($d['sem_vistoria'] ?? false))->id]);
    }

    public function paineis(Request $request): JsonResponse
    {
        $this->entrar('envelopamento', ['comvis.os.view', ...self::MUDA]);
        $d = $request->validate(['largura' => ['required', 'numeric', 'gt:0', 'max:999'], 'altura' => ['required', 'numeric', 'gt:0', 'max:999'], 'bobina' => ['required', 'numeric', 'gt:0', 'max:10'], 'sobreposicao' => ['nullable', 'numeric', 'min:0', 'max:1']]);

        return $this->tentar(fn () => ['paineis' => Envelopamento::paineis((float) $d['largura'], (float) $d['altura'], (float) $d['bobina'], (float) ($d['sobreposicao'] ?? 0.02))]);
    }
}
