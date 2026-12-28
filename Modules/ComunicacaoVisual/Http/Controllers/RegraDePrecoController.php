<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\ComunicacaoVisual\Entities\RegraDePreco;
use Modules\ComunicacaoVisual\Http\Controllers\Concerns\ExigeRecurso;
use Modules\ComunicacaoVisual\Http\Support\DepoisDe;
use Modules\ComunicacaoVisual\Services\MontagemPorModelo;

/**
 * Cadastro das regras de preço e dos modelos de produto (US-COMVIS-032 e 033), com a função "regras_preco" ligada:
 *   POST /comunicacao-visual/api/regras-de-preco · PUT …/{id} (muda ou desativa; não apaga)
 *   POST /comunicacao-visual/api/modelos · PUT …/{id} · POST …/{id}/montar { largura, altura, quantidade }
 * Cadastrar exige `comvis.material.manage`; montar, a permissão de criar orçamento. Outra empresa = 404.
 */
class RegraDePrecoController extends Controller
{
    use ExigeRecurso;

    private const POR_PECA = ['letra', 'veiculo'];

    public function store(Request $request): JsonResponse
    {
        $biz = $this->entrar('regras_preco', ['comvis.material.manage']);

        return response()->json(['regra' => self::formato(RegraDePreco::create($this->validar($request, $biz) + ['business_id' => $biz]))], 201);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        $biz = $this->entrar('regras_preco', ['comvis.material.manage']);
        $regra = RegraDePreco::query()->where('comvis_regras_preco.business_id', $biz)->whereKey($id)->first() ?? abort(404, 'Regra não encontrada.');
        $regra->fill($this->validar($request, $biz))->save();

        return response()->json(['regra' => self::formato($regra)]);
    }

    public function modeloStore(Request $request, MontagemPorModelo $modelos): JsonResponse
    {
        return $this->salvarModelo($request, $modelos, null);
    }

    public function modeloUpdate(Request $request, int $id, MontagemPorModelo $modelos): JsonResponse
    {
        return $this->salvarModelo($request, $modelos, $id);
    }

    public function montar(Request $request, int $id, MontagemPorModelo $modelos): JsonResponse
    {
        $biz = $this->entrar('regras_preco', ['comvis.orcamento.create']);
        $d = $request->validate(['largura' => ['required', 'numeric', 'gt:0', 'max:9999'], 'altura' => ['required', 'numeric', 'gt:0', 'max:9999'], 'quantidade' => ['nullable', 'integer', 'min:1', 'max:99999']]);

        return $this->tentar(fn () => ['itens' => $modelos->montar($biz, $id, (float) $d['largura'], (float) $d['altura'], (int) ($d['quantidade'] ?? 1))]);
    }

    /** O que a calculadora e a tela Materiais recebem. Null com a função desligada. @return array<string, mixed>|null */
    public static function paraTela(int $biz, bool $soAtivas): ?array
    {
        if (! app(\Modules\ComunicacaoVisual\Services\RecursosDaGrafica::class)->ligado($biz, 'regras_preco')) {
            return null;
        }

        return [
            'tipos' => array_map(fn (array $t) => ['nome' => $t[0], 'modos' => $t[1]], RegraDePreco::TIPOS),
            'regras' => RegraDePreco::query()->where('comvis_regras_preco.business_id', $biz)->when($soAtivas, fn ($q) => $q->where('ativo', true))
                ->orderBy('tipo')->orderBy('a_partir_de')->orderBy('id')->get()->map(fn (RegraDePreco $r) => self::formato($r))->all(),
            'modelos' => DB::table('comvis_modelos')->where('business_id', $biz)->when($soAtivas, fn ($q) => $q->where('ativo', true))->orderBy('nome')->get(['id', 'nome', 'pecas_json', 'ativo'])
                ->map(fn ($m) => ['id' => (int) $m->id, 'nome' => (string) $m->nome, 'pecas' => json_decode((string) $m->pecas_json, true) ?: [], 'ativo' => (bool) $m->ativo])->all(),
        ];
    }

    private function salvarModelo(Request $request, MontagemPorModelo $modelos, ?int $id): JsonResponse
    {
        $biz = $this->entrar('regras_preco', ['comvis.material.manage']);
        $d = $request->validate(['nome' => ['required', 'string', 'max:80'], 'ativo' => ['sometimes', 'boolean'], 'pecas' => ['required', 'array', 'min:1', 'max:20'],
            'pecas.*.descricao' => ['required', 'string', 'max:200'], 'pecas.*.material_id' => ['required', 'integer', 'min:1'], 'pecas.*.forma' => ['required', Rule::in(MontagemPorModelo::FORMAS)],
            'pecas.*.medida_m' => ['nullable', 'numeric', 'gt:0', 'max:9999'], 'pecas.*.quantidade' => ['nullable', 'integer', 'min:1', 'max:9999']]);

        return $this->tentar(fn () => ['id' => $modelos->salvar($biz, $id, $d['nome'], $d['pecas'], (bool) ($d['ativo'] ?? true))->id], $id === null ? 201 : 200);
    }

    /** @return array<string, mixed> */
    private function validar(Request $request, int $biz): array
    {
        $d = $request->validate([
            'tipo' => ['required', Rule::in(array_keys(RegraDePreco::TIPOS))], 'nome' => ['required', 'string', 'max:80'], 'modo' => ['required', 'string'],
            'valor' => ['required', 'numeric', 'min:0', 'max:9999999'], 'a_partir_de' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'fator' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'material_id' => ['nullable', 'integer', Rule::exists('comvis_materiais', 'id')->where('business_id', $biz)->whereNull('deleted_at')],
            'contato_id' => ['nullable', 'integer', Rule::exists('contacts', 'id')->where('business_id', $biz)->whereNull('deleted_at')],
            'vale_de' => ['nullable', 'date'], 'vale_ate' => ['nullable', 'date', DepoisDe::regra($request, 'vale_de')], 'ativo' => ['sometimes', 'boolean'],
        ], ['nome.required' => 'Dê um nome à regra.', 'valor.required' => 'Informe o valor.', 'vale_ate.after_or_equal' => 'A validade termina antes de começar.']);
        $erros = [];
        if (! in_array($d['modo'], RegraDePreco::TIPOS[$d['tipo']][1], true)) {
            $erros['modo'] = 'Esta regra não aceita essa forma de cobrar.';
        }
        if (in_array($d['tipo'], ['faixa_m2', 'faixa_unidade', 'contrato'], true) && empty($d['material_id'])) {
            $erros['material_id'] = 'Escolha o material.';
        }
        if (in_array($d['tipo'], ['contrato', 'multa_atraso'], true) && empty($d['contato_id'])) {
            $erros['contato_id'] = 'Escolha o cliente do contrato.';
        }
        if ($d['modo'] === 'percentual' && (float) $d['valor'] > ($d['tipo'] === 'faixa_m2' ? 99 : 1000)) {
            $erros['valor'] = 'A porcentagem está alta demais.';
        }
        if ($d['tipo'] === 'led' && ((float) ($d['a_partir_de'] ?? 0) <= 0 || (float) ($d['fator'] ?? 0) <= 0)) {
            $erros['a_partir_de'] = 'Informe quantos módulos vão em cada m² e os watts de cada um.';
        }
        if ($d['tipo'] === 'fonte' && (float) ($d['a_partir_de'] ?? 0) <= 0) {
            $erros['a_partir_de'] = 'Informe os watts da fonte.';
        }
        if ($d['tipo'] === 'estrutura' && $d['modo'] === 'barra' && (float) ($d['a_partir_de'] ?? 0) <= 0) {
            $erros['a_partir_de'] = 'Informe o comprimento da barra.';
        }
        // Garantia em meses e prazo em horas não são dinheiro: a tela pede e mostra o número inteiro.
        if (in_array($d['tipo'], ['garantia_parte', 'prazo_chamado'], true) && ((float) $d['valor'] < 1 || floor((float) $d['valor']) !== (float) $d['valor'])) {
            $erros['valor'] = $d['tipo'] === 'garantia_parte' ? 'Informe a garantia em meses inteiros, como 12.' : 'Informe o prazo em horas inteiras, como 24.';
        }
        if ($erros !== []) {
            throw ValidationException::withMessages($erros);
        }

        return ['a_partir_de' => $d['a_partir_de'] ?? 0, 'fator' => in_array($d['tipo'], ['led', 'estrutura', ...self::POR_PECA], true) ? ($d['fator'] ?? null) : null, 'material_id' => $d['material_id'] ?? null, 'contato_id' => in_array($d['tipo'], ['contrato', 'multa_atraso'], true) ? $d['contato_id'] : null,
            'vale_de' => $d['vale_de'] ?? null, 'vale_ate' => $d['vale_ate'] ?? null] + $d;
    }

    /** @return array<string, mixed> */
    private static function formato(RegraDePreco $r): array
    {
        // Nas regras por peça o fator é o custo de cada uma: só para quem vê custo.
        $fator = $r->fator === null || (in_array($r->tipo, self::POR_PECA, true) && ! OrcamentoController::podeVerCusto()) ? null : (float) $r->fator;

        return ['id' => (int) $r->id, 'tipo' => $r->tipo, 'nome' => $r->nome, 'modo' => $r->modo, 'valor' => (float) $r->valor, 'a_partir_de' => (float) $r->a_partir_de, 'fator' => $fator,
            'material_id' => $r->material_id, 'contato_id' => $r->contato_id,
            'cliente' => $r->contato_id === null ? null : DB::table('contacts')->where('business_id', $r->business_id)->where('id', $r->contato_id)->value('name'),
            'vale_de' => $r->vale_de?->toDateString(), 'vale_ate' => $r->vale_ate?->toDateString(), 'ativo' => (bool) ($r->ativo ?? true)];
    }
}
