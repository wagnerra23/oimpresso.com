<?php

declare(strict_types=1);

namespace Modules\Nutricao\Http\Controllers;

use App\Support\Telas\TelaDeGestao as T;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Inertia\Response;
use Modules\Nutricao\Entities\PlanoAlimentar;
use Modules\Nutricao\Services\CalculoDoPlano;
use Modules\Nutricao\Services\NutricaoAcesso;

/** Tabela de alimentos da clínica e o cálculo do plano alimentar do paciente. */
class AlimentosController extends Controller
{
    public function __construct(private readonly CalculoDoPlano $calculo, private readonly NutricaoAcesso $acesso) {}

    public function index(Request $r): Response
    {
        $biz = (int) $r->session()->get('user.business_id');
        $q = trim((string) $r->query('q', ''));
        $p = DB::table('nut_alimentos')->where('business_id', $biz)->when($q !== '', fn ($w) => $w->where('nome', 'like', '%'.addcslashes($q, '%_\\').'%'))->orderBy('nome')->paginate(50);

        return T::nova('Tabela de alimentos', 'A tabela é a que a clínica tem direito de usar. O sistema não traz nenhuma pronta.')->voltar('Nutrição', '/nutricao')
            ->formulario('Trazer a tabela', T::fazer('importar', 'Enviar arquivo', '/nutricao/alimentos', [T::campo('fonte', 'De onde é a tabela', 'texto', true), T::campo('arquivo', 'Planilha CSV', 'arquivo', true, ['aceita' => '.csv,.txt'])]),
                'Valores por 100 g. Colunas: nome, kcal, carboidrato, proteina, gordura, fibra. Repetir o arquivo atualiza os valores.')
            ->filtros([T::campo('q', 'Procurar alimento')], ['q' => $q])
            ->tabela('alimentos', 'Alimentos', ['nome' => 'Alimento', 'fonte' => 'Tabela'] + array_map(fn ($x) => [$x, 'numero'], CalculoDoPlano::NUTRIENTES), collect($p->items())->map(fn ($a) => array_map(fn ($v) => is_numeric($v) ? (float) $v : $v, (array) $a))->all(), 'Nenhum alimento. Envie a tabela da clínica.', ['paginacao' => T::paginacao($p)])
            ->resposta();
    }

    public function importar(Request $r): RedirectResponse
    {
        $d = $r->validate(['fonte' => ['required', 'string', 'max:60'], 'arquivo' => ['required', 'file', 'max:4096', 'extensions:csv,txt']], ['fonte.*' => 'Informe de onde é a tabela.', 'arquivo.*' => 'Escolha um arquivo CSV de até 4 MB.']);
        $n = T::tentar(fn () => $this->calculo->importar((int) $r->session()->get('user.business_id'), $d['fonte'], (string) file_get_contents($r->file('arquivo')->getRealPath())));

        return back()->with('status', ['success' => 1, 'msg' => $n.' alimentos na tabela.']);
    }

    /** Só o nutricionista da equipe do plano vê (fora: 404), como no prontuário. */
    public function doPlano(Request $r, int $id): Response
    {
        $cuidado = $this->acesso->planoOuFalha($id, $r->user());
        $plano = PlanoAlimentar::vigenteDoPlano((int) $cuidado->id);
        $fontes = DB::table('nut_alimentos')->where('business_id', (int) $cuidado->business_id)->distinct()->orderBy('fonte')->pluck('fonte')->all();
        $tela = T::nova('Cálculo do plano alimentar', 'Conta de apoio ao nutricionista.')->voltar('Prontuário', '/nutricao/planos/'.$id);
        if ($plano === null || $fontes === []) {
            return $tela->texto('Ainda não dá para calcular', $plano === null ? 'Este paciente não tem plano alimentar vigente.' : 'A clínica ainda não trouxe a tabela de alimentos.', false, ['rotulo' => 'Tabela de alimentos', 'href' => '/nutricao/alimentos'])->resposta();
        }
        $fonte = in_array($r->query('fonte'), $fontes, true) ? (string) $r->query('fonte') : $fontes[0];
        $c = $this->calculo->doPlano($plano, $fonte);
        $tela->filtros([T::campo('fonte', 'Tabela', 'opcao', false, T::opcoes(array_combine($fontes, $fontes)))], ['fonte' => $fonte])
            ->numeros(array_map(fn ($n, $rot) => ['rotulo' => $rot, 'valor' => $c['total'][$n], 'formato' => 'numero', 'dica' => $c['sem_calculo'] === [] ? null : 'parcial'], array_keys(CalculoDoPlano::NUTRIENTES), CalculoDoPlano::NUTRIENTES), 'Total do dia, por '.$fonte)
            ->tabela('itens', 'Item por item', ['refeicao' => 'Refeição', 'alimento' => 'Alimento', 'gramas' => ['Gramas', 'numero']] + array_map(fn ($x) => [$x, 'numero'], CalculoDoPlano::NUTRIENTES), array_map(fn ($l, $i) => ['id' => $i] + $l, $c['linhas'], array_keys($c['linhas'])), 'Nenhum item com cálculo.');
        if ($c['sem_calculo'] !== []) {
            $tela->texto('Ficou fora da conta', implode("\n", $c['sem_calculo']));
        }

        return $tela->resposta();
    }
}
