<?php

declare(strict_types=1);

namespace Modules\Fisio\Http\Controllers;

use App\Services\Funcoes\FuncoesDaEmpresa;
use App\Support\Telas\TelaDeGestao as T;
use App\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Response;
use Modules\Fisio\Entities\Pacote;
use Modules\Fisio\Services\Agenda\TrocaDeProfissional;
use Modules\Fisio\Services\Pacotes\PacoteDaConsulta;
use Modules\Fisio\Services\Pacotes\SaldoDoPacote;
use Modules\Fisio\Services\ResponsavelPaciente;

/** Gestão da fisioterapia: funções, pacotes que pedem atenção e troca de quem atende. */
class GestaoFisioController extends Controller
{
    public function __construct(private readonly FuncoesDaEmpresa $funcoes) {}

    public function index(Request $r, PacoteDaConsulta $pacotes, ResponsavelPaciente $equipe): Response
    {
        [$biz, $u] = $this->exigir($r);
        $tela = T::funcoes($this->funcoes, $biz, 'fisio', '/fisio/gestao/funcoes', $u->can('fisio.editar'));
        if ($this->funcoes->ligada($biz, 'fisio', 'aviso_pacote')) {
            $tela->tabela('pacotes', 'Pacotes que pedem atenção', ['paciente' => 'Paciente', 'titulo' => 'Pacote', 'saldo' => ['Saldo', 'numero'], 'validade' => ['Validade', 'data'], 'motivo' => 'Por quê'],
                array_map(fn ($p) => ['paciente' => ['texto' => $p['paciente'], 'href' => '/fisio/pacientes/'.$p['paciente_id'].'/pacote'], '_acoes' => ['cancelar-pacote']] + $p, $pacotes->avisos($biz)), 'Nenhum pacote vencendo ou acabando.', ['acoes' => [
                    T::fazer('cancelar-pacote', 'Encerrar pacote', '/fisio/gestao/pacotes/{id}/encerrar', [T::campo('motivo', 'Motivo', 'texto', true)], ['perigo' => true, 'confirmar' => 'As sessões que sobram saem do saldo. O valor a devolver é acertado na venda, pelo Financeiro.'])]]);
        }
        $lista = collect(DB::table('users')->where('business_id', $biz)->whereNull('deleted_at')->orderBy('first_name')->get(['id', 'first_name', 'last_name']))->filter(fn ($x) => $equipe->podeReceber((int) $x->id, $biz))
            ->mapWithKeys(fn ($x) => [(int) $x->id => trim($x->first_name.' '.$x->last_name)])->all();
        if (count($lista) > 1 && $u->can('fisio.editar')) {
            $tela->formulario('Passar consultas para outra pessoa', T::fazer('passar', 'Passar consultas', '/fisio/gestao/passar-consultas', [T::campo('de', 'De quem', 'opcao', true, T::opcoes($lista)), T::campo('para', 'Para quem', 'opcao', true, T::opcoes($lista)),
                T::campo('inicio', 'Do dia', 'data', true, ['padrao' => now()->toDateString()]), T::campo('fim', 'Até o dia', 'data', true, ['padrao' => now()->toDateString()]), T::campo('motivo', 'Motivo', 'texto', true)]), 'Para falta ou férias. O que não couber na agenda de quem recebe volta numa lista.');
        }
        foreach ((array) $r->session()->get('fisio_textos', []) as $x) {
            $tela->texto($x['titulo'], $x['texto'], true);
        }

        return $tela->voltar('Fisioterapia', '/fisio')->resposta();
    }

    public function funcao(Request $r, string $funcao): RedirectResponse
    {
        [$biz, $u] = $this->exigir($r, true);
        T::tentar(fn () => $this->funcoes->definir($biz, 'fisio', $funcao, $r->boolean('ligada'), $r->except(['ligada', '_chave', '_token']), (int) $u->id));

        return back()->with('status', ['success' => 1, 'msg' => $r->boolean('ligada') ? 'Função ligada.' : 'Função desligada.']);
    }

    public function passarConsultas(Request $r, TrocaDeProfissional $troca): RedirectResponse
    {
        [$biz, $u] = $this->exigir($r, true);
        $d = $r->validate(['de' => ['required', 'integer'], 'para' => ['required', 'integer'], 'inicio' => ['required', 'date_format:Y-m-d'], 'fim' => ['required', 'date_format:Y-m-d'], 'motivo' => ['required', 'string', 'max:200']]);
        $x = T::tentar(fn () => $troca->passar($biz, $u, (int) $d['de'], (int) $d['para'], Carbon::parse($d['inicio']), Carbon::parse($d['fim']), $d['motivo']));
        if ($x['ficaram'] !== []) {
            $r->session()->flash('fisio_textos', [['titulo' => 'Consultas para remarcar', 'texto' => implode("\n", array_map(fn ($f) => Carbon::parse($f['quando'])->format('d/m H:i').' '.$f['paciente'], $x['ficaram']))]]);
        }

        return back()->with('status', ['success' => 1, 'msg' => $x['passadas'].' consultas passadas.'.($x['ficaram'] !== [] ? ' '.count($x['ficaram']).' não couberam.' : '')]);
    }

    public function encerrarPacote(Request $r, int $id, SaldoDoPacote $saldo): RedirectResponse
    {
        [$biz, $u] = $this->exigir($r, true);
        $motivo = $r->validate(['motivo' => ['required', 'string', 'max:150']])['motivo'];
        $sobra = $saldo->encerrarPelaClinica(Pacote::query()->where('business_id', $biz)->findOrFail($id), (int) $u->id, $motivo);

        return back()->with('status', ['success' => 1, 'msg' => 'Pacote encerrado com '.$sobra.' sessões não usadas.']);
    }

    /** @return array{0: int, 1: User} */
    private function exigir(Request $r, bool $editar = false): array
    {
        /** @var User $u */
        $u = $r->user();
        abort_unless($u->can('fisio.access') && (! $editar || $u->can('fisio.editar')), 403);

        return [(int) $r->session()->get('user.business_id'), $u];
    }
}
