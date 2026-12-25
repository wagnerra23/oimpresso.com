<?php

declare(strict_types=1);

namespace Modules\Crm\Http\Controllers\Vendas;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Crm\Entities\FormularioCaptura;
use Modules\Crm\Jobs\ImportarListaJob;
use Modules\Crm\Services\Vendas\AjustesDeVendas;
use Modules\Crm\Services\Vendas\EmpresaOperadora;
use Modules\Crm\Services\Vendas\FunilDaEmpresa;
use Modules\Crm\Services\Vendas\ImportacaoDeLista;
use Modules\Crm\Services\Vendas\ModelosDeImplantacao;
use Modules\Crm\Services\Vendas\RecursosDeVendas;
use Modules\Crm\Services\Vendas\RegrasDeVendas;

/** Ajustes de venda e implantação (US-CRM-099). Só `crm.vendas.gerir`; abre com tudo desligado para poder ligar. */
class AjustesDeVendasController extends VendasController
{
    public function __construct(private readonly RecursosDeVendas $recursos, private readonly AjustesDeVendas $ajustes, private readonly FunilDaEmpresa $funil, private readonly ModelosDeImplantacao $modelos, private readonly ImportacaoDeLista $lista) {}

    public function index(): Response
    {
        $biz = $this->empresa('crm.vendas.gerir');

        return Inertia::render('Crm/VendasAjustes/Index', [
            'funcoes' => array_values(array_filter($this->recursos->paraTela($biz), fn ($r) => $r['recurso'] !== 'fila_de_migracao' || EmpresaOperadora::e($biz))),
            'funis' => $this->funil->funis($biz), 'campos' => FunilDaEmpresa::CAMPOS, 'usos' => FunilDaEmpresa::USOS,
            'ajustes' => array_map(fn ($c) => $this->ajustes->ler($biz, $c), array_combine(array_keys(AjustesDeVendas::PADRAO), array_keys(AjustesDeVendas::PADRAO))),
            'tabela' => $this->tabela($biz),
            'modelos' => $this->modelos->todos($biz), 'ramos' => ModelosDeImplantacao::RAMOS, 'equipe' => $this->equipe($biz), 'quando' => RegrasDeVendas::QUANDO, 'fazer' => RegrasDeVendas::FAZER,
            'formularios' => $this->formularios($biz),
            'lotes' => $this->lista->lotes($biz), 'colunas' => ImportacaoDeLista::COLUNAS, 'mes' => now()->format('Y-m'),
        ]);
    }

    public function funcao(Request $request): RedirectResponse|JsonResponse
    {
        $biz = $this->empresa('crm.vendas.gerir');
        $x = $request->validate(['recurso' => ['required', Rule::in(array_keys(RecursosDeVendas::CATALOGO))], 'ligado' => ['required', 'boolean']]);

        return $this->tentar(function () use ($biz, $x) {
            $this->recursos->definir($biz, $x['recurso'], (bool) $x['ligado'], (int) $this->pessoa()->id);
        }, RecursosDeVendas::CATALOGO[$x['recurso']][0].($x['ligado'] ? ': ligada.' : ': desligada.'));
    }

    public function ajuste(Request $request, string $chave): RedirectResponse|JsonResponse
    {
        $biz = $this->empresa('crm.vendas.gerir');
        abort_unless(isset(AjustesDeVendas::PADRAO[$chave]), 404);
        $x = $request->validate(['valor' => ['required', 'array']]);

        return $this->tentar(function () use ($biz, $chave, $x) {
            $this->ajustes->gravar($biz, $chave, $x['valor'], (int) $this->pessoa()->id);
        }, 'Ajuste salvo.');
    }

    public function funil(Request $request, ?int $id = null): RedirectResponse|JsonResponse
    {
        $biz = $this->empresa('crm.vendas.gerir', 'funis_proprios');
        $x = $request->validate(['nome' => ['required', 'string', 'max:80'], 'uso' => ['required', Rule::in(array_keys(FunilDaEmpresa::USOS))], 'etapas' => ['required', 'array', 'min:1', 'max:12'], 'etapas.*' => ['array']]);

        return $this->tentar(function () use ($biz, $id, $x) {
            $this->funil->salvar($biz, $id, $x['nome'], $x['uso'], $x['etapas']);
        }, 'Funil salvo.');
    }

    public function encerrarFunil(int $id): RedirectResponse|JsonResponse
    {
        $biz = $this->empresa('crm.vendas.gerir', 'funis_proprios');

        return $this->tentar(function () use ($biz, $id) {
            $this->funil->encerrar($biz, $id);
        }, 'Funil encerrado.');
    }

    /** Muda o preço para as propostas novas; proposta já feita guarda o preço dela. */
    public function preco(Request $request, ?int $id = null): RedirectResponse|JsonResponse
    {
        $biz = $this->empresa('crm.vendas.gerir', 'proposta_com_itens');
        $x = $request->validate(['nome' => ['required', 'string', 'max:120'], 'tipo' => ['required', Rule::in(['mensal', 'unico'])], 'preco' => ['required', 'numeric', 'min:0', 'max:99999999'], 'horas' => ['nullable', 'integer', 'min:0', 'max:9999'], 'ativo' => ['nullable', 'boolean']]);
        $campos = ['nome' => $x['nome'], 'tipo' => $x['tipo'], 'preco' => number_format((float) $x['preco'], 2, '.', ''), 'horas' => $x['horas'] ?? null, 'ativo' => $x['ativo'] ?? true, 'updated_at' => now()];
        if ($id === null) {
            DB::table('crm_tabela_precos')->insert($campos + ['business_id' => $biz, 'created_at' => now()]);
        } else {
            $antes = DB::table('crm_tabela_precos')->where('business_id', $biz)->where('id', $id)->first();
            abort_if($antes === null, 404);
            DB::table('crm_tabela_precos')->where('id', $id)->update($campos);
            activity('crm.tabela_precos')->causedBy($this->pessoa())->withProperties(['id' => $id, 'de' => (string) $antes->preco, 'para' => $campos['preco']])->log('preço alterado');
        }

        return $this->tentar(fn () => null, 'Tabela de preços salva.');
    }

    /** O formulário nasce com um endereço que ninguém adivinha. Desativado, o endereço deixa de responder. */
    public function formulario(Request $request, ?int $id = null): RedirectResponse|JsonResponse
    {
        $biz = $this->empresa('crm.vendas.gerir', 'formulario_do_site');
        $x = $request->validate(['nome' => ['required', 'string', 'max:80'], 'owner_user_id' => ['required', 'integer'], 'obrigado_url' => ['nullable', 'url:https', 'max:255'], 'ativo' => ['required', 'boolean']], ['obrigado_url.*' => 'O endereço da página de obrigado precisa começar com https://.']);

        return $this->tentar(function () use ($biz, $id, $x) {
            if (! in_array((string) $x['owner_user_id'], array_column($this->equipe($biz), 'value'), true)) {
                throw new \DomainException('Escolha um responsável desta empresa.');
            }
            if ($id === null) {
                FormularioCaptura::query()->create($x + ['business_id' => $biz, 'chave' => FormularioCaptura::novaChave()]);

                return;
            }
            // SUPERADMIN: empresa explícita na consulta; também roda na agenda ou pelo link do cliente, sem sessão.
            $f = FormularioCaptura::withoutGlobalScopes()->where('business_id', $biz)->where('id', $id)->first();
            abort_if($f === null, 404);
            $f->update($x);
        }, 'Formulário salvo.');
    }

    /** Tudo o que esta tela ajusta, por integração. */
    public function ler(): JsonResponse
    {
        $biz = $this->empresa('crm.vendas.gerir');

        return response()->json(['funcoes' => $this->recursos->daEmpresa($biz), 'ajustes' => array_map(fn ($c) => $this->ajustes->ler($biz, $c), array_combine(array_keys(AjustesDeVendas::PADRAO), array_keys(AjustesDeVendas::PADRAO))), 'funis' => $this->funil->funis($biz), 'modelos' => $this->modelos->todos($biz), 'formularios' => $this->formularios($biz)]);
    }

    public function modelo(Request $request, ?int $id = null): RedirectResponse|JsonResponse
    {
        $biz = $this->empresa('crm.vendas.gerir', 'implantacao');
        $x = $request->validate(['nome' => ['required', 'string', 'max:120'], 'ramo' => ['required', Rule::in(array_keys(ModelosDeImplantacao::RAMOS))], 'tarefas' => ['required', 'array', 'min:1', 'max:100'], 'tarefas.*' => ['array']]);

        return $this->tentar(function () use ($biz, $id, $x) {
            $this->modelos->salvar($biz, $id, $x['nome'], $x['ramo'], $x['tarefas']);
        }, 'Modelo salvo.');
    }

    public function importar(Request $request): RedirectResponse|JsonResponse
    {
        $biz = $this->empresa('crm.vendas.gerir', 'importar_contatos');
        $x = $request->validate(['tipo' => ['required', Rule::in(array_keys(ImportacaoDeLista::COLUNAS))], 'origem' => ['required', 'string', 'max:80'], 'arquivo' => ['required', 'file', 'max:20480', 'extensions:csv,txt']]);
        abort_if($x['tipo'] === 'titulos' && ! $this->pessoa()->can('financeiro.lancamentos.create') && ! $this->pessoa()->can('superadmin'), 403);

        return $this->tentar(function () use ($biz, $x, $request) {
            $lote = $this->lista->receber($biz, $x['tipo'], $x['origem'], (string) file_get_contents($request->file('arquivo')->getRealPath()), (int) $this->pessoa()->id);
            ImportarListaJob::dispatch($biz, $lote);
        }, 'Planilha recebida. O andamento aparece aqui embaixo.');
    }

    public function desfazerImportacao(int $lote): RedirectResponse|JsonResponse
    {
        $biz = $this->empresa('crm.vendas.gerir', 'importar_contatos');

        return $this->tentar(function () use ($biz, $lote) {
            $r = $this->lista->desfazer($biz, $lote, (int) $this->pessoa()->id);

            return "{$r['tirados']} saíram".($r['ficaram'] > 0 ? " e {$r['ficaram']} ficaram, porque já foram usados." : '.');
        }, '');
    }

    /** A tabela de preços para quem monta proposta por outro sistema: o número daqui vai em `tabela_id` do item. */
    public function precos(): JsonResponse
    {
        return response()->json(['data' => $this->tabela($this->empresa('crm.funil.editar', 'proposta_com_itens'))]);
    }

    public function importacoes(): JsonResponse
    {
        return response()->json(['data' => $this->lista->lotes($this->empresa('crm.vendas.gerir', 'importar_contatos')), 'colunas' => ImportacaoDeLista::COLUNAS]);
    }

    /** @return list<array{id: int, nome: string, tipo: string, preco: float, horas: int|null}> */
    private function tabela(int $biz): array
    {
        return DB::table('crm_tabela_precos')->where('business_id', $biz)->where('ativo', true)->orderBy('tipo')->orderBy('nome')->get(['id', 'nome', 'tipo', 'preco', 'horas'])->map(fn ($t) => ['id' => (int) $t->id, 'nome' => $t->nome, 'tipo' => $t->tipo, 'preco' => (float) $t->preco, 'horas' => $t->horas !== null ? (int) $t->horas : null])->all();
    }

    /** @return list<array<string, mixed>> com o endereço que recebe quem preenche */
    private function formularios(int $biz): array
    {
        // SUPERADMIN: empresa explícita na consulta; a integração chega sem sessão.
        return FormularioCaptura::withoutGlobalScopes()->where('business_id', $biz)->orderByDesc('ativo')->orderBy('nome')->get()->map(fn (FormularioCaptura $f) => ['id' => $f->id, 'nome' => $f->nome, 'owner_user_id' => $f->owner_user_id, 'obrigado_url' => $f->obrigado_url, 'ativo' => $f->ativo, 'endereco' => url('/api/crm/captura/'.$f->chave)])->all();
    }
}
