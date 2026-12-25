<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\ComunicacaoVisual\Entities\Instalacao;
use Modules\ComunicacaoVisual\Http\Controllers\Concerns\ExigeRecurso;
use Modules\ComunicacaoVisual\Http\Support\DepoisDe;
use Modules\ComunicacaoVisual\Services\CustoDeCampo;
use Modules\ComunicacaoVisual\Services\EquipeDeRua;
use Modules\ComunicacaoVisual\Services\ExtrasNoLocal;
use Modules\ComunicacaoVisual\Services\FotosDeCampo;
use Modules\ComunicacaoVisual\Services\MaterialDeCampo;
use Modules\ComunicacaoVisual\Services\PendenciasDaOs;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;
use Modules\ComunicacaoVisual\Services\RoteiroDaVisita;
use Modules\ComunicacaoVisual\Services\TreinamentosDaEquipe;

/**
 * Equipe de rua (US-COMVIS-064 e 065). Cada rota responde 404 com a função dela desligada.
 *
 *   GET  /comunicacao-visual/dia?dia=AAAA-MM-DD         o dia da pessoa; quem coordena vê o de todos
 *   POST …/api/instalacoes/{id}/chegar|sair|ocorrencias|material|extras
 *   PUT  …/api/instalacoes/{id}/pendencias/{pendencia}  segurança e carga conferidas no local
 *   POST …/api/extras/{id}/link|cancelar                outro link para o mesmo pedido, ou desistir dele
 *   POST …/api/ocorrencias/{id}/acerto · POST …/api/fotos · GET …/api/fotos/{id}
 *   PUT  …/api/treinamentos · GET …/api/equipe-de-rua/desempenho?de=&ate=
 *
 * Quem só tem `comvis.campo` entra nas instalações da equipe dele. Tier 0 (ADR 0093): a empresa vem da sessão.
 */
class EquipeDeRuaController extends Controller
{
    use ExigeRecurso;

    private const VE_TUDO = ['comvis.os.view', 'comvis.os.update_status'];

    public function __construct(private readonly EquipeDeRua $equipe) {}

    public function dia(Request $request, RecursosDaGrafica $recursos, TreinamentosDaEquipe $treinamentos): Response
    {
        $biz = $this->entrar('equipe_de_rua', [...self::VE_TUDO, 'comvis.campo']);
        $dia = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('dia', '')) ? Carbon::parse((string) $request->query('dia')) : Carbon::today();
        $coordena = $this->pode(self::VE_TUDO);
        $pessoa = $coordena && ! $request->boolean('meu') ? null : (int) auth()->id();
        $treina = $coordena && $recursos->ligado($biz, 'treinamentos');

        return Inertia::render('ComunicacaoVisual/Dia', $this->equipe->dia($biz, $pessoa, $dia) + [
            'coordena' => $coordena, 'soMeu' => $pessoa !== null, 'treinamentos' => $treina ? $treinamentos->listar($biz) : null,
            'pessoas' => $treina ? DB::table('users')->where('business_id', $biz)->where('user_type', 'user')->whereNull('deleted_at')->orderBy('first_name')->get(['id', 'first_name', 'last_name'])
                ->map(fn ($u) => ['id' => (int) $u->id, 'nome' => trim($u->first_name.' '.$u->last_name)])->all() : [],
        ]);
    }

    public function chegar(int $id): JsonResponse
    {
        $biz = $this->naInstalacao('equipe_de_rua', $id);

        return $this->tentar(fn () => $this->formato($this->equipe->chegar($biz, $id)));
    }

    public function sair(Request $request, int $id): JsonResponse
    {
        $biz = $this->naInstalacao('equipe_de_rua', $id);
        $quando = $request->validate(['quando' => ['nullable', 'date']], ['quando.date' => 'Confira o dia e a hora da saída.'])['quando'] ?? null;

        return $this->tentar(fn () => $this->formato($this->equipe->sair($biz, $id, $quando === null ? null : Carbon::parse($quando))));
    }

    public function ocorrencia(Request $request, int $id): JsonResponse
    {
        $biz = $this->naInstalacao('equipe_de_rua', $id);
        $d = $request->validate(['tipo' => ['required', Rule::in(EquipeDeRua::TIPOS_DE_OCORRENCIA)], 'descricao' => ['required', 'string', 'max:500'], 'responsavel' => ['nullable', 'string', 'max:20'],
            'custo' => ['nullable', 'numeric', 'min:0', 'max:9999999'], 'acerto' => ['nullable', 'string', 'max:500'], 'dados' => ['nullable', 'array']], ['descricao.required' => 'Conte o que aconteceu.']);

        return $this->tentar(fn () => ['id' => (int) $this->equipe->registrar($biz, $id, $d, (int) auth()->id())->id], 201);
    }

    public function acertar(Request $request, int $id): JsonResponse
    {
        $biz = $this->entrar('equipe_de_rua', ['comvis.os.update_status']);
        $d = $request->validate(['acerto' => ['required', 'string', 'max:500'], 'custo' => ['nullable', 'numeric', 'min:0', 'max:9999999']], ['acerto.required' => 'Conte o que foi combinado.']);

        return $this->tentar(fn () => ['id' => (int) $this->equipe->acertar($biz, $id, $d['acerto'], $d['custo'] ?? null)->id]);
    }

    public function material(Request $request, int $id, MaterialDeCampo $material): JsonResponse
    {
        $biz = $this->naInstalacao('equipe_de_rua', $id);
        $d = $request->validate(['variation_id' => ['required', 'integer', 'min:1'], 'quantidade' => ['required', 'numeric', 'gt:0'], 'location_id' => ['nullable', 'integer', 'min:1']],
            ['variation_id.required' => 'Escolha o material.', 'quantidade.required' => 'Informe quanto foi gasto.']);

        return $this->tentar(fn () => ['id' => (int) $material->gastar($biz, $id, (int) $d['variation_id'], $d['quantidade'], isset($d['location_id']) ? (int) $d['location_id'] : null, (int) auth()->id())->id], 201);
    }

    /** A baixa foi engano: o material volta para o lote de onde saiu. */
    public function desfazerMaterial(int $id, int $ocorrencia, MaterialDeCampo $material): JsonResponse
    {
        $biz = $this->naInstalacao('equipe_de_rua', $id);

        return $this->tentar(fn () => ['id' => (int) $material->desfazer($biz, $id, $ocorrencia, (int) auth()->id())->id]);
    }

    public function extra(Request $request, int $id, ExtrasNoLocal $extras): JsonResponse
    {
        $biz = $this->naInstalacao('extras_no_local', $id);
        $d = $request->validate(['descricao' => ['required', 'string', 'max:255'], 'valor' => ['required', 'numeric', 'gt:0', 'max:9999999']], ['descricao.required' => 'Diga qual é o serviço.', 'valor.required' => 'Informe o valor.']);

        return $this->tentar(fn () => $extras->pedir($biz, (int) $this->equipe->achar($biz, $id)->os_id, $id, $d['descricao'], $d['valor'], (int) auth()->id()), 201);
    }

    /** O link anterior deixa de abrir. */
    public function novoLinkDoExtra(int $id, ExtrasNoLocal $extras): JsonResponse
    {
        $biz = $this->noExtra($id, $extras);

        return $this->tentar(fn () => $extras->novoLink($biz, $id));
    }

    public function cancelarExtra(int $id, ExtrasNoLocal $extras): JsonResponse
    {
        $biz = $this->noExtra($id, $extras);

        return $this->tentar(fn () => ['situacao' => $extras->cancelar($biz, $id, (int) auth()->id())->situacao]);
    }

    /** Segurança e carga, marcadas por quem está no local; fica quem e quando. */
    public function conferir(Request $request, int $id, int $pendencia, PendenciasDaOs $pendencias): JsonResponse
    {
        $biz = $this->naInstalacao('pendencias', $id);
        $ok = (bool) $request->validate(['resolvida' => ['required', 'boolean']])['resolvida'];

        return $this->tentar(fn () => ['id' => $pendencia, 'resolvida' => $pendencias->conferirNaInstalacao($biz, $id, $pendencia, $ok, (int) auth()->id())->resolvida_em !== null]);
    }

    /** Produtos com estoque, para escolher o material gasto. */
    public function materiais(Request $request): JsonResponse
    {
        $biz = $this->entrar('equipe_de_rua', ['comvis.os.update_status', 'comvis.campo']);
        $busca = is_string($q = $request->query('q')) ? trim($q) : '';

        return response()->json(['data' => DB::table('variations as v')->join('products as p', 'p.id', '=', 'v.product_id')->where('p.business_id', $biz)->where('p.enable_stock', 1)->where('p.is_inactive', 0)->whereNull('v.deleted_at')
            ->when($busca !== '', fn ($q) => $q->where('p.name', 'like', '%'.addcslashes($busca, '%_\\').'%'))->orderBy('p.name')->limit(30)->get(['v.id', 'p.name', 'v.name as variacao'])
            ->map(fn ($v) => ['id' => (int) $v->id, 'nome' => $v->name.($v->variacao && $v->variacao !== 'DUMMY' ? " · {$v->variacao}" : '')])->all()]);
    }

    public function foto(Request $request, FotosDeCampo $fotos): JsonResponse
    {
        $d = $request->validate(['dono' => ['required', Rule::in(array_keys(FotosDeCampo::DONOS))], 'dono_id' => ['required', 'integer', 'min:1'], 'momento' => ['nullable', 'string', 'max:20'], 'legenda' => ['nullable', 'string', 'max:255'],
            'marcacoes' => ['nullable', 'json'], 'arquivo' => ['required', 'file', 'max:'.(int) floor(((int) config('constants.document_size_limit', 5000000)) / 1024)]],
            ['arquivo.required' => 'Tire ou escolha a foto.', 'arquivo.max' => 'A foto passou do tamanho máximo.']);
        $biz = $this->naFoto($d['dono'], (int) $d['dono_id']);

        return $this->tentar(fn () => ['id' => (int) $fotos->anexar($biz, $d['dono'], (int) $d['dono_id'], $request->file('arquivo'), $d['momento'] ?? null, $d['legenda'] ?? null,
            isset($d['marcacoes']) ? json_decode($d['marcacoes'], true) : null, (int) auth()->id())->id], 201);
    }

    public function marcar(Request $request, int $id, FotosDeCampo $fotos): JsonResponse
    {
        $biz = $this->daFoto($id);
        $m = $request->validate(['marcacoes' => ['present', 'array', 'max:40']])['marcacoes'];

        return $this->tentar(fn () => ['marcacoes' => $fotos->marcar($biz, $id, $m)->marcacoes_json]);
    }

    public function verFoto(int $id, FotosDeCampo $fotos): HttpResponse
    {
        $biz = $this->daFoto($id);
        $c = $fotos->conteudo($biz, $id) ?? abort(404, 'Foto não encontrada.');

        return response($c['corpo'], 200, ['Content-Type' => str_starts_with($c['tipo'], 'image/') && $c['tipo'] !== 'image/svg+xml' ? $c['tipo'] : 'application/octet-stream', 'Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff']);
    }

    public function treinamento(Request $request, TreinamentosDaEquipe $treinamentos): JsonResponse
    {
        $biz = $this->entrar('treinamentos', ['comvis.os.update_status']);
        $d = $request->validate(['user_id' => ['required', 'integer', 'min:1'], 'tipo' => ['required', Rule::in(array_keys(TreinamentosDaEquipe::TIPOS))], 'validade' => ['required', 'date']], ['validade.required' => 'Informe até quando vale.']);

        return $this->tentar(fn () => ['id' => (int) $treinamentos->gravar($biz, (int) $d['user_id'], $d['tipo'], $d['validade'])->id]);
    }

    public function desempenho(Request $request, CustoDeCampo $custo): JsonResponse
    {
        $biz = $this->entrar('equipe_de_rua', ['comvis.os.update_status']);
        $d = $request->validate(['de' => ['required', 'date'], 'ate' => ['required', 'date', DepoisDe::regra($request, 'de')]]);

        return response()->json(['data' => $custo->porInstalador($biz, Carbon::parse($d['de']), Carbon::parse($d['ate']))]);
    }

    /** O pedido segue a instalação em que foi feito; sem instalação, só quem cuida da OS. */
    private function noExtra(int $id, ExtrasNoLocal $extras): int
    {
        $instalacao = $extras->instalacaoDoPedido($this->biz(), $id);

        return $instalacao === null ? $this->entrar('extras_no_local', ['comvis.os.update_status']) : $this->naInstalacao('extras_no_local', $instalacao);
    }

    private function naInstalacao(string $recurso, int $id): int
    {
        $biz = $this->entrar($recurso, ['comvis.os.update_status', 'comvis.campo']);
        $this->exigirCampo($id);

        return $biz;
    }

    /** A foto segue a regra do dono dela: visita ou ocorrência de uma instalação. */
    private function naFoto(string $dono, int $donoId, bool $soVer = false): int
    {
        $ver = $dono === 'parceiro' ? ['comvis.os.update_status'] : ($soVer ? ['comvis.os.view', 'comvis.orcamento.create', 'comvis.os.update_status', 'comvis.campo'] : ['comvis.orcamento.create', 'comvis.os.update_status', 'comvis.campo']);
        $daVisita = $dono === 'visita' && DB::table('comvis_visitas')->where('business_id', $this->biz())->where('id', $donoId)->value('tipo') === RoteiroDaVisita::MANUTENCAO ? 'manutencao' : 'visitas';
        $biz = $this->entrar(['visita' => $daVisita, 'documento' => 'pendencias', 'peca' => 'envelopamento', 'ponto' => 'pontos_instalados', 'local' => 'pontos_instalados', 'loja' => 'rede_de_lojas', 'campanha' => 'rede_de_lojas', 'arte' => 'rede_de_lojas', 'parceiro' => 'terceirizados', 'chamado' => 'manutencao'][$dono] ?? 'equipe_de_rua', $ver);
        if ($this->pode(array_diff($ver, ['comvis.campo']))) {
            return $biz;
        }
        if (! in_array($dono, ['visita', 'ocorrencia'], true)) { // veículo, placa e loja não são da equipe de rua
            abort(404, 'Não encontrado.');
        }
        $minha = $dono === 'visita'
            ? DB::table('comvis_visitas')->where('business_id', $biz)->where('id', $donoId)->where('tecnico_id', auth()->id())->exists()
            : $this->equipe->daEquipe($biz, (int) DB::table('comvis_ocorrencias')->where('business_id', $biz)->where('id', $donoId)->value('instalacao_id'), (int) auth()->id());

        return $minha ? $biz : abort(404, 'Não encontrado.');
    }

    private function daFoto(int $id): int
    {
        $f = DB::table('comvis_fotos')->where('business_id', $this->biz())->where('id', $id)->first(['dono', 'dono_id']) ?? abort(404, 'Foto não encontrada.');

        return $this->naFoto((string) $f->dono, (int) $f->dono_id, true);
    }

    /** @return array<string, mixed> */
    private function formato(Instalacao $i): array
    {
        return ['id' => (int) $i->id, 'status' => $i->status, 'chegada_em' => $i->chegada_em?->toIso8601String(), 'saida_em' => $i->saida_em?->toIso8601String(), 'minutos_no_local' => (int) $i->minutos_no_local];
    }
}
