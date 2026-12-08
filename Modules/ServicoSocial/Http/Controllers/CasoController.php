<?php

namespace Modules\ServicoSocial\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\PacientesDaLinha;
use Modules\ServicoSocial\Entities\Documento;
use Modules\ServicoSocial\Entities\Encaminhamento;
use Modules\ServicoSocial\Entities\Sigiloso;
use Modules\ServicoSocial\Services\CompartimentoSigiloso;
use Modules\ServicoSocial\Services\DocumentosSociais;
use Modules\ServicoSocial\Services\Encaminhamentos;
use Modules\ServicoSocial\Services\FichasSocioeconomicas;
use Modules\ServicoSocial\Services\ServicoSocialAcesso;

/**
 * Caso do assistente social (US-SS-001/002/004/005): compartimento sigiloso, estudo social, parecer social,
 * encaminhamentos à rede a partir do checklist de direitos do Modules/Direitos e a ficha socioeconômica
 * compatível com o CadÚnico.
 * Só assistente social com perfil CRESS ativo abre; nem superadmin nem o gestor (Res. CFESS 556/2009).
 * Plano fora do alcance → 404; sem perfil ou fora do caso → 403 com a tentativa na auditoria.
 */
class CasoController extends Controller
{
    public function __construct(
        private readonly ServicoSocialAcesso $acesso,
        private readonly CompartimentoSigiloso $sigiloso,
        private readonly DocumentosSociais $documentos,
        private readonly PacientesDaLinha $pacientes,
        private readonly Encaminhamentos $encaminhamentos,
        private readonly FichasSocioeconomicas $fichas,
    ) {}

    public function show(Request $request, int $plano): Response
    {
        $user = $request->user();
        $p = $this->acesso->planoOuFalha($plano, $user);
        $registros = $this->sigiloso->abrir($p, $user);
        $ehAs = $this->acesso->ehAssistenteSocialDoCaso($p, $user);
        $perfil = $this->acesso->perfilAtivo($user, (int) $p->business_id);
        $docs = $ehAs ? Documento::query()->where('business_id', $p->business_id)->where('plano_id', $p->id)->latest('id')->get() : collect();
        $encs = $ehAs ? Encaminhamento::query()->where('business_id', $p->business_id)->where('plano_id', $p->id)->latest('id')->get() : collect();
        $titulos = collect(\Modules\Direitos\Services\ChecklistDireitos::direitos())->pluck('titulo', 'chave');

        return Inertia::render('ServicoSocial/Caso', [
            'plano' => ['id' => $p->id, 'titulo' => $p->titulo, 'paciente' => $this->pacientes->nome((int) $p->paciente_id) ?? 'Paciente #'.$p->paciente_id],
            'perfil' => $perfil === null ? null : ['cress' => "CRESS {$perfil->cress_numero} · {$perfil->cress_regiao}/{$perfil->uf}"],
            'pode_escrever' => $this->acesso->podeEscreverNoCaso($p, $user),
            'tipos' => Sigiloso::TIPOS,
            'sigilosos' => $registros->map(fn (Sigiloso $s) => [
                'id' => $s->id,
                'tipo' => $s->tipo,
                'texto' => $s->texto,
                'autor' => $this->sigiloso->nomeDoUsuario($s->autor_user_id),
                'custodiante' => $this->sigiloso->nomeDoUsuario($s->custodiante_user_id),
                'em' => $s->created_at?->toIso8601String(),
            ])->values()->all(),
            'modelos' => collect((array) config('servicosocial.documentos'))->map(fn ($m, $k) => [
                'tipo' => $k, 'rotulo' => $m['rotulo'], 'campos' => collect($m['campos'])->map(fn ($r, $c) => ['campo' => $c, 'rotulo' => $r])->values()->all(),
            ])->values()->all(),
            'documentos' => $docs->map(fn (Documento $d) => [
                'id' => $d->id,
                'tipo' => $d->tipo,
                'rotulo' => (string) config("servicosocial.documentos.{$d->tipo}.rotulo", $d->tipo),
                'campos' => $d->campos,
                'assinado_em' => $d->assinado_em?->toIso8601String(),
                'hash' => $d->documento_hash,
                'documento' => ! $d->assinado() && $perfil !== null ? $this->documentos->documento($d, $perfil->cress_numero, $perfil->cress_regiao, $perfil->uf) : null,
            ])->values()->all(),
            // US-SS-005: ficha vigente e as listas fechadas; só o assistente social do caso vê.
            'ficha' => $ehAs ? $this->fichas->paraTela($p) : null,
            'cadunico' => $ehAs ? [
                'faixas' => (array) config('servicosocial.cadunico.faixas'),
                'beneficios' => (array) config('servicosocial.cadunico.beneficios'),
                'moradias' => (array) config('servicosocial.cadunico.moradias'),
            ] : null,
            // US-SS-004: só o assistente social do caso vê e encaminha.
            'checklist' => $ehAs ? $this->encaminhamentos->catalogo() : null,
            'encaminhamentos' => $encs->map(fn (Encaminhamento $e) => [
                'id' => $e->id,
                'direito' => $e->direito,
                'titulo' => (string) ($titulos[$e->direito] ?? $e->direito),
                'regra_versao' => $e->regra_versao,
                'destino' => $e->destino,
                'situacao' => $e->situacao,
                'situacao_rotulo' => Encaminhamento::ROTULOS[$e->situacao] ?? $e->situacao,
                'seguintes' => array_map(static fn (string $s) => ['situacao' => $s, 'rotulo' => Encaminhamento::ROTULOS[$s]], Encaminhamento::SITUACOES[$e->situacao] ?? []),
                'retorno' => $e->retorno,
                'retorno_em' => $e->retorno_em?->toDateString(),
                'em' => $e->created_at?->toIso8601String(),
            ])->values()->all(),
        ]);
    }

    public function sigiloso(Request $request, int $plano): RedirectResponse
    {
        $dados = $request->validate([
            'tipo' => ['required', Rule::in(array_keys(Sigiloso::TIPOS))],
            'texto' => ['required', 'string', 'max:20000'],
        ]);
        $p = $this->acesso->planoOuFalha($plano, $request->user());
        $this->sigiloso->registrar($p, $request->user(), (string) $dados['tipo'], (string) $dados['texto']);

        return back()->with('success', 'Registro sigiloso gravado. Só assistentes sociais o abrem.');
    }

    public function criarDocumento(Request $request, int $plano): RedirectResponse
    {
        $dados = $request->validate([
            'tipo' => ['required', Rule::in(array_keys((array) config('servicosocial.documentos')))],
            'campos' => ['required', 'array'],
            'campos.*' => ['nullable', 'string', 'max:20000'],
        ]);
        $p = $this->acesso->planoOuFalha($plano, $request->user());
        $this->documentos->criar($p, $request->user(), (string) $dados['tipo'], (array) $dados['campos']);

        return back()->with('success', 'Documento salvo. Assine quando estiver pronto.');
    }

    public function atualizarDocumento(Request $request, int $id): RedirectResponse
    {
        $dados = $request->validate(['campos' => ['required', 'array'], 'campos.*' => ['nullable', 'string', 'max:20000']]);
        [$doc, $p] = $this->documentoEPlano($request, $id);
        $this->documentos->atualizar($p, $doc, $request->user(), (array) $dados['campos']);

        return back()->with('success', 'Documento salvo.');
    }

    public function assinarDocumento(Request $request, int $id): RedirectResponse
    {
        $dados = $request->validate(['assinatura' => ['required', 'string', 'max:100000']]);
        [$doc, $p] = $this->documentoEPlano($request, $id);
        $this->documentos->assinar($p, $doc, $request->user(), (string) $dados['assinatura']);

        return back()->with('success', 'Documento assinado com ICP-Brasil.');
    }

    public function encaminhar(Request $request, int $plano): RedirectResponse
    {
        $dados = $request->validate([
            'direito' => ['required', 'string', 'max:40'],
            'respostas' => ['required', 'array'],
            'respostas.*' => ['boolean'],
            'destino' => ['nullable', 'string', 'max:80'],
        ]);
        $p = $this->acesso->planoOuFalha($plano, $request->user());
        $this->encaminhamentos->encaminhar($p, $request->user(), (string) $dados['direito'], (array) $dados['respostas'], $dados['destino'] ?? null);

        return back()->with('success', 'Encaminhamento registrado. Atualize a situação quando a rede responder.');
    }

    public function registrarFicha(Request $request, int $plano): RedirectResponse
    {
        $dados = $request->validate([
            'codigo_familiar' => ['nullable', 'string', 'max:20'],
            'cadunico_atualizado_em' => ['required', 'date', 'before_or_equal:today'],
            'pessoas' => ['required', 'integer', 'min:1', 'max:30'],
            'renda_per_capita' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'faixa' => ['nullable', Rule::in(array_keys((array) config('servicosocial.cadunico.faixas')))],
            'beneficios' => ['nullable', 'array'],
            'beneficios.*' => [Rule::in(array_keys((array) config('servicosocial.cadunico.beneficios')))],
            'moradia' => ['nullable', Rule::in(array_keys((array) config('servicosocial.cadunico.moradias')))],
            'observacao' => ['nullable', 'string', 'max:5000'],
        ]);
        $p = $this->acesso->planoOuFalha($plano, $request->user());
        $this->fichas->registrar($p, $request->user(), $dados);

        return back()->with('success', 'Ficha socioeconômica registrada.');
    }

    public function atualizarEncaminhamento(Request $request, int $id): RedirectResponse
    {
        $dados = $request->validate([
            'situacao' => ['required', Rule::in(array_keys(Encaminhamento::SITUACOES))],
            'retorno' => ['nullable', 'string', 'max:5000'],
            'retorno_em' => ['nullable', 'date'],
        ]);
        // business_id explícito além do HasBusinessScope (Tier 0 · ADR 0093).
        $e = Encaminhamento::query()->where('business_id', (int) $request->session()->get('user.business_id'))->whereKey($id)->firstOrFail();
        $p = $this->acesso->planoOuFalha((int) $e->plano_id, $request->user());
        $this->encaminhamentos->atualizar($p, $e, $request->user(), (string) $dados['situacao'], $dados['retorno'] ?? null, $dados['retorno_em'] ?? null);

        return back()->with('success', 'Encaminhamento atualizado.');
    }

    /** @return array{0: Documento, 1: Plano} */
    private function documentoEPlano(Request $request, int $id): array
    {
        // business_id explícito além do HasBusinessScope (Tier 0 · ADR 0093).
        $doc = Documento::query()->where('business_id', (int) $request->session()->get('user.business_id'))->whereKey($id)->firstOrFail();

        return [$doc, $this->acesso->planoOuFalha((int) $doc->plano_id, $request->user())];
    }
}
