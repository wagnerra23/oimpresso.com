<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Http\Controllers;

use App\Contracts\Atendimento\AssistenteNoWhatsapp;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\ComunicacaoVisual\Http\Controllers\Concerns\ExigeRecurso;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;
use Modules\ComunicacaoVisual\Services\Robo\AtendenteDaGrafica;

/**
 * Ajuste do assistente virtual do WhatsApp (US-COMVIS-080): em que canal fala, de que material passa preço, e uma conversa
 * de teste que não manda nada. Só quem cuida do cadastro. Tier 0 (ADR 0093): a empresa vem da sessão.
 */
class RoboController extends Controller
{
    use ExigeRecurso;

    private const CUIDA = ['comvis.material.manage'];

    public function index(RecursosDaGrafica $recursos, AtendenteDaGrafica $robo): Response
    {
        $biz = $this->entrar(AtendenteDaGrafica::RECURSO, self::CUIDA);
        $whats = app()->bound(AssistenteNoWhatsapp::class) ? app(AssistenteNoWhatsapp::class) : null;
        $c = $recursos->config($biz, AtendenteDaGrafica::RECURSO);

        return Inertia::render('ComunicacaoVisual/Robo', [
            'ligadoNoSistema' => $whats?->ligadoNoSistema() ?? false,
            'canais' => $whats?->canais($biz) ?? [],
            'materiais' => DB::table('comvis_materiais')->where('business_id', $biz)->whereNull('deleted_at')->where('ativo', true)->where('preco_venda_m2', '>', 0)->orderBy('nome')->get(['id', 'nome'])->map(fn ($m) => ['id' => (int) $m->id, 'nome' => (string) $m->nome])->all(),
            'ajuste' => ['canais' => array_map('intval', $c['canais'] ?? []), 'materiais' => array_map('intval', $c['materiais'] ?? [])],
            'apresentacao' => $robo->apresentacao($biz),
            'ultimas' => $whats?->ultimas($biz) ?? [],
        ]);
    }

    public function ajustar(Request $request, RecursosDaGrafica $recursos): JsonResponse
    {
        $biz = $this->entrar(AtendenteDaGrafica::RECURSO, self::CUIDA);
        $canais = app()->bound(AssistenteNoWhatsapp::class) ? array_column(app(AssistenteNoWhatsapp::class)->canais($biz), 'id') : [];
        $d = $request->validate(['canais' => ['present', 'array', 'max:20'], 'canais.*' => ['integer', Rule::in($canais)], 'materiais' => ['present', 'array', 'max:200'],
            'materiais.*' => ['integer', Rule::exists('comvis_materiais', 'id')->where('business_id', $biz)->whereNull('deleted_at')]], ['canais.*.in' => 'Escolha um canal da sua empresa.', 'materiais.*.exists' => 'Escolha materiais da sua empresa.']);

        return $this->tentar(function () use ($biz, $recursos, $d) {
            $ajuste = ['canais' => array_values(array_unique(array_map('intval', $d['canais']))), 'materiais' => array_values(array_unique(array_map('intval', $d['materiais'])))];
            $recursos->ajustar($biz, AtendenteDaGrafica::RECURSO, $ajuste);

            return $ajuste;
        });
    }

    /** Conversa de teste: a mesma resposta que o cliente receberia, sem mandar nada. Usa o limite de IA. */
    public function testar(Request $request, AtendenteDaGrafica $robo): JsonResponse
    {
        $biz = $this->entrar(AtendenteDaGrafica::RECURSO, self::CUIDA);
        $d = $request->validate(['telefone' => ['nullable', 'string', 'max:30'], 'conversa' => ['required', 'array', 'min:1', 'max:20'], 'conversa.*.de' => ['required', Rule::in(['cliente', 'robo'])], 'conversa.*.texto' => ['required', 'string', 'max:1000']]);

        return $this->tentar(fn () => $robo->responder($biz, $d['telefone'] ?? null, array_values(array_map(fn (array $m) => ['de' => $m['de'], 'texto' => $m['texto']], array_slice($d['conversa'], -10)))));
    }
}
