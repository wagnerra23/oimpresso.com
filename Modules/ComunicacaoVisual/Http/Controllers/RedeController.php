<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Http\Controllers;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\ComunicacaoVisual\Http\Controllers\Concerns\ExigeRecurso;
use Modules\ComunicacaoVisual\Http\Controllers\Concerns\ListasDaTela;
use Modules\ComunicacaoVisual\Services\CampanhaEmRede;
use Modules\ComunicacaoVisual\Services\FotosDeCampo;
use Modules\ComunicacaoVisual\Services\JornadaDeRua;
use Modules\ComunicacaoVisual\Services\LinksDoCliente;
use Modules\ComunicacaoVisual\Services\PlanilhaDaRede;
use Modules\ComunicacaoVisual\Services\Portfolio;
use Modules\ComunicacaoVisual\Services\RoteiroDaVisita;

/**
 * Rede de lojas (US-COMVIS-073 e 074). 404 com a função desligada. Ver pede OS; mudar pede `comvis.os.update_status`; o que
 * cria orçamento ou venda pede também `comvis.orcamento.create`. Tier 0 (ADR 0093): a empresa vem da sessão.
 */
class RedeController extends Controller
{
    use ExigeRecurso;
    use ListasDaTela;

    private const VER = ['comvis.os.view', 'comvis.os.update_status'];

    private const MUDAR = ['comvis.os.update_status'];

    private const VALOR = ['comvis.orcamento.create'];

    public function __construct(private readonly CampanhaEmRede $rede) {}

    public function index(): Response
    {
        $biz = $this->entrar('rede_de_lojas', self::VER);

        return Inertia::render('ComunicacaoVisual/Rede', ['campanhas' => $this->rede->listar($biz), 'podeMudar' => $this->pode(self::MUDAR), 'clientes' => $this->pode(self::MUDAR) ? $this->clientes($biz) : []]);
    }

    public function show(int $id): Response
    {
        $biz = $this->entrar('rede_de_lojas', self::VER);
        try {
            $campanha = $this->rede->andamento($biz, $id);
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            abort(404, 'Campanha não encontrada.');
        }

        return Inertia::render('ComunicacaoVisual/Campanha', ['campanha' => $campanha, 'podeMudar' => $this->pode(self::MUDAR), 'podeOrcar' => $this->pode(self::VALOR), 'cobraPorLoja' => app(\Modules\ComunicacaoVisual\Services\RecursosDaGrafica::class)->ligado($biz, 'faturar_por_loja'), 'campos' => array_map(fn ($c) => $c[0], PlanilhaDaRede::CAMPOS), 'tipos' => RoteiroDaVisita::TIPOS,
            'materiais' => DB::table('comvis_materiais')->where('business_id', $biz)->whereNull('deleted_at')->where('ativo', true)->orderBy('nome')->get(['id', 'nome'])->map(fn ($m) => ['id' => (int) $m->id, 'nome' => $m->nome])->all(),
            'equipe' => $this->pode(self::MUDAR) ? $this->pessoas($biz) : [], 'ia' => app(\Modules\ComunicacaoVisual\Services\RecursosDaGrafica::class)->ligado($biz, 'ia_da_rua'), 'padrao' => app(\Modules\ComunicacaoVisual\Services\FotosDeCampo::class)->listar($biz, 'campanha', [$id]),
            'arte' => (($f = app(FotosDeCampo::class)->listar($biz, 'arte', [$id])) === [] ? null : ['url' => end($f)['url'], 'nome' => end($f)['legenda'] ?? 'Arte'])]);
    }

    public function store(Request $request): JsonResponse
    {
        return $this->gravar($request, null);
    }

    public function update(Request $request, int $id): JsonResponse
    {
        return $this->gravar($request, $id);
    }

    /** Uma loja só, sem planilha: com os itens digitados, com os do modelo ou ainda sem item. */
    public function novaLoja(Request $request, int $id): JsonResponse
    {
        $biz = $this->entrar('rede_de_lojas', self::MUDAR);
        $d = $request->validate(['nome' => ['required', 'string', 'max:120'], 'codigo' => ['nullable', 'string', 'max:40'], 'endereco' => ['nullable', 'string', 'max:255'], 'cidade' => ['nullable', 'string', 'max:80'], 'uf' => ['nullable', 'string', 'size:2'], 'regiao' => ['nullable', 'string', 'max:60'],
            'responsavel' => ['nullable', 'string', 'max:120'], 'telefone' => ['nullable', 'string', 'max:30'], 'modelo' => ['nullable', 'string', 'max:40'], 'itens' => ['nullable', 'array', 'max:100'], 'itens.*' => ['array']], ['nome.required' => 'Diga o nome da loja.', 'uf.size' => 'A UF tem duas letras.']);

        return $this->tentar(fn () => $this->rede->novaLoja($biz, $id, $d, (int) auth()->id()), 201);
    }

    /** Planilha vazia com os títulos que o sistema entende, e um exemplo preenchido na segunda aba. */
    public function planilhaModelo(PlanilhaDaRede $planilha): HttpResponse
    {
        $this->entrar('rede_de_lojas', self::MUDAR);

        return response($planilha->modelo(), 200, ['Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'Content-Disposition' => 'attachment; filename="lojas-da-campanha.xlsx"']);
    }

    /** Lê a planilha e devolve o que entendeu; nada é gravado. */
    public function ler(Request $request, int $id, PlanilhaDaRede $planilha): JsonResponse
    {
        $biz = $this->entrar('rede_de_lojas', self::MUDAR);
        $arquivo = $request->validate(['arquivo' => ['required', 'file', 'max:5120', 'extensions:xlsx,xls,csv,ods']], ['arquivo.required' => 'Escolha a planilha.'])['arquivo'];

        return $this->tentar(function () use ($biz, $id, $arquivo, $planilha) {
            $this->rede->achar($biz, $id);

            return $planilha->ler($arquivo);
        });
    }

    /** Confere e, com `gravar`, inclui as lojas. Com erro em alguma linha nada é gravado, a não ser que a pessoa aceite pular. */
    public function importar(Request $request, int $id, PlanilhaDaRede $planilha): JsonResponse
    {
        $biz = $this->entrar('rede_de_lojas', self::MUDAR);
        $d = $request->validate(['linhas' => ['required', 'array', 'min:1', 'max:'.PlanilhaDaRede::LIMITE], 'linhas.*' => ['array', 'max:60'], 'mapa' => ['required', 'array'], 'mapa.*' => ['nullable', 'integer', 'min:0', 'max:59'],
            'gravar' => ['sometimes', 'boolean'], 'pular_erros' => ['sometimes', 'boolean']]);

        return $this->tentar(function () use ($biz, $id, $d, $planilha) {
            $c = $this->rede->achar($biz, $id);
            $r = $planilha->conferir($biz, $d['linhas'], array_intersect_key($d['mapa'], PlanilhaDaRede::CAMPOS), $c->modelos_json ?? []);
            if (! ($d['gravar'] ?? false)) {
                return $r;
            }
            if ($r['erros'] !== [] && ! ($d['pular_erros'] ?? false)) {
                throw new \DomainException('A planilha tem '.count($r['erros']).' linha(s) com erro: corrija ou escolha seguir sem elas.');
            }

            return $this->rede->incluirLojas($biz, $id, $r['lojas'], (int) auth()->id());
        });
    }

    public function modelo(Request $request, int $id): JsonResponse
    {
        $biz = $this->entrar('rede_de_lojas', self::MUDAR);
        $d = $request->validate(['nome' => ['required', 'string', 'max:40'], 'itens' => ['required', 'array', 'min:1', 'max:100']], ['nome.required' => 'Dê um nome ao modelo.']);

        return $this->tentar(fn () => ['modelos' => array_keys($this->rede->modelo($biz, $id, $d['nome'], $d['itens'])->modelos_json)]);
    }

    public function loja(Request $request, int $id): JsonResponse
    {
        $biz = $this->entrar('rede_de_lojas', self::MUDAR);
        $d = $request->validate(['itens' => ['sometimes', 'array', 'max:100'], 'problema' => ['sometimes', 'nullable', 'string', 'max:500'], 'loja_instala' => ['sometimes', 'boolean']]);

        return $this->tentar(fn () => ['id' => (int) $this->rede->mudarLoja($biz, $id, $d)->id]);
    }

    public function medidas(int $id): JsonResponse
    {
        $biz = $this->entrar('rede_de_lojas', self::MUDAR);

        return $this->tentar(fn () => ['itens' => $this->rede->trazerMedidas($biz, $id)->itens_json]);
    }

    public function piloto(Request $request, int $id): JsonResponse
    {
        $biz = $this->entrar('rede_de_lojas', self::MUDAR);
        $d = $request->validate(['loja_id' => ['required_without:aprovado_por', 'integer', 'min:1'], 'aprovado_por' => ['nullable', 'string', 'max:120']]);

        return $this->tentar(fn () => ['piloto_id' => (int) (isset($d['aprovado_por']) ? $this->rede->aprovarPiloto($biz, $id, $d['aprovado_por']) : $this->rede->piloto($biz, $id, (int) $d['loja_id']))->piloto_id]);
    }

    /** liberar, cancelar, arte, medir, onda, agendar ou faturar: cada loja responde por si. */
    public function acao(Request $request, int $id, string $acao): JsonResponse
    {
        $biz = $this->entrar('rede_de_lojas', in_array($acao, ['liberar', 'faturar'], true) ? self::VALOR : self::MUDAR);
        $acao === 'faturar' && $this->entrar('faturar_por_loja', self::VALOR);
        $regras = ['lojas' => [in_array($acao, ['arte', 'agendar'], true) ? 'nullable' : 'required', 'array', 'max:2000'], 'lojas.*' => ['integer', 'min:1'], 'motivo' => [$acao === 'cancelar' ? 'required' : 'nullable', 'string', 'max:500'],
            'inicio' => [in_array($acao, ['medir', 'agendar'], true) ? 'required' : 'nullable', 'date'], 'minutos' => ['nullable', 'integer', 'min:10', 'max:1440'], 'tipo' => [$acao === 'medir' ? 'required' : 'nullable', Rule::in(array_keys(RoteiroDaVisita::TIPOS))],
            'tecnico_id' => [$acao === 'medir' ? 'required' : 'nullable', 'integer', 'min:1'], 'onda' => [in_array($acao, ['onda', 'agendar'], true) ? 'required' : 'nullable', 'integer', 'min:1', 'max:999'], 'dia' => ['nullable', 'date'],
            'equipe' => [$acao === 'agendar' ? 'required' : 'nullable', 'array', 'min:1'], 'equipe.*' => ['integer', 'min:1'], 'veiculo' => ['nullable', 'string', 'max:60'],
            'das' => ['nullable', 'date_format:H:i'], 'ate' => ['nullable', 'date_format:H:i'], 'entre_lojas' => ['nullable', 'integer', 'min:0', 'max:720'], 'fim_de_semana' => ['sometimes', 'boolean'], 'retirar' => ['sometimes', 'boolean']];
        $d = $request->validate($regras, ['lojas.required' => 'Escolha as lojas.', 'motivo.required' => 'Conte o motivo.']);
        $lojas = array_map('intval', $d['lojas'] ?? []);
        $quem = (int) auth()->id();
        $jornada = fn () => JornadaDeRua::de(Carbon::parse($d['inicio']), $d['das'] ?? null, $d['ate'] ?? null, isset($d['entre_lojas']) ? (int) $d['entre_lojas'] : null, (bool) ($d['fim_de_semana'] ?? false));

        return $this->tentar(fn () => match ($acao) {
            'liberar' => $this->rede->liberar($biz, $id, $lojas, $quem), 'cancelar' => $this->rede->cancelar($biz, $id, $lojas, $d['motivo'], $quem), 'arte' => $this->rede->trocarArte($biz, $id),
            'medir' => $this->rede->medirLojas($biz, $id, $lojas, $d['tipo'], (int) $d['tecnico_id'], Carbon::parse($d['inicio']), (int) ($d['minutos'] ?? 60), $quem, $jornada()), 'onda' => ['mudadas' => $this->rede->onda($biz, $id, $lojas, (int) $d['onda'], $d['dia'] ?? null)],
            'agendar' => $this->rede->agendarOnda($biz, $id, (int) $d['onda'], Carbon::parse($d['inicio']), (int) ($d['minutos'] ?? 60), $d['equipe'], $d['veiculo'] ?? null, $jornada(), (bool) ($d['retirar'] ?? false)), 'faturar' => $this->rede->faturar($biz, $id, $lojas, $quem),
            default => throw new \LogicException('Ação sem rota.'),
        });
    }

    public function sugerirOndas(Request $request, int $id): JsonResponse
    {
        $biz = $this->entrar('rede_de_lojas', self::VER);
        $d = $request->validate(['inicio' => ['required', 'date'], 'por_dia' => ['required', 'integer', 'min:1', 'max:50']]);

        return $this->tentar(fn () => ['data' => $this->rede->sugerirOndas($biz, $id, Carbon::parse($d['inicio']), (int) $d['por_dia'])]);
    }

    public function link(Request $request, int $id, LinksDoCliente $links): JsonResponse
    {
        $biz = $this->entrar('rede_de_lojas', self::MUDAR);
        $lojaId = $request->validate(['loja_id' => ['nullable', 'integer', 'min:1']])['loja_id'] ?? null;

        return $this->tentar(function () use ($biz, $id, $lojaId, $links) {
            $c = $this->rede->achar($biz, $id);
            if ($lojaId !== null && (int) $this->rede->loja($biz, (int) $lojaId)->campanha_id !== (int) $c->id) {
                throw new \DomainException('Escolha uma loja desta campanha.');
            }

            return ['link' => $lojaId === null ? $links->gerar($biz, 'campanha', (int) $c->id, 90, (int) auth()->id()) : $links->gerar($biz, 'loja', (int) $lojaId, 30, (int) auth()->id())];
        });
    }

    public function etiquetas(Request $request, int $id): HttpResponse
    {
        $biz = $this->entrar('rede_de_lojas', self::VER);
        $lojas = array_filter(array_map('intval', explode(',', (string) $request->query('lojas', ''))));
        $a = $this->rede->andamento($biz, $id);
        $volumes = max(1, min(50, (int) $request->query('volumes', 1)));

        return Pdf::loadView('comunicacao-visual::pdf.etiquetas-loja', ['campanha' => $a['nome'], 'cliente' => $a['cliente'], 'volumes' => $volumes, 'lojas' => array_filter($a['lojas'], fn ($l) => $l['etapa'] !== 'cancelada' && ($lojas === [] || in_array($l['id'], $lojas, true)))])
            ->setPaper([0, 0, 283.46, 170.08])->stream("etiquetas-campanha-{$id}.pdf");
    }

    public function relatorio(int $id, FotosDeCampo $fotos, Portfolio $portfolio): HttpResponse
    {
        $biz = $this->entrar('rede_de_lojas', self::VER);
        $a = $this->rede->andamento($biz, $id);
        $imagem = function (array $f) use ($biz, $fotos, $portfolio) {
            $c = $f['origem'] === 'loja' ? $fotos->conteudo($biz, $f['id']) : $portfolio->conteudo($biz, $f['id']);

            return $c !== null && in_array($c['tipo'], ['image/jpeg', 'image/png'], true) ? 'data:'.$c['tipo'].';base64,'.base64_encode($c['corpo']) : null;
        };
        foreach ($a['lojas'] as $k => $l) {
            $a['lojas'][$k]['imagens'] = array_values(array_filter(array_map($imagem, array_slice($l['fotos'], 0, 4))));
        }

        return Pdf::loadView('comunicacao-visual::pdf.relatorio-campanha', ['a' => $a, 'empresa' => LinksDoCliente::empresa($biz)])->setPaper('a4')->stream("campanha-{$id}.pdf");
    }

    private function gravar(Request $request, ?int $id): JsonResponse
    {
        $biz = $this->entrar('rede_de_lojas', self::MUDAR);
        $d = $request->validate(['contato_id' => ['required', 'integer', 'min:1'], 'nome' => ['required', 'string', 'max:120'], 'prazo' => ['nullable', 'date'], 'modelos' => ['sometimes', 'array', 'max:20'], 'modelos.*' => ['array', 'max:100'], 'modelos.*.*' => ['array']],
            ['contato_id.required' => 'Escolha o cliente da rede.', 'nome.required' => 'Dê um nome à campanha.']);

        return $this->tentar(fn () => ['id' => (int) $this->rede->gravar($biz, $id, $d, (int) auth()->id())->id], $id === null ? 201 : 200);
    }
}
