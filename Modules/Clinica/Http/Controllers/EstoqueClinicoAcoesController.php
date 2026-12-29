<?php

declare(strict_types=1);

namespace Modules\Clinica\Http\Controllers;

use App\Support\Telas\EnvioRepetido;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Modules\Clinica\Services\BloqueioDeLote;
use Modules\Clinica\Services\LancamentosPorLote;
use Modules\Clinica\Services\LivroDeControlados;
use Modules\Clinica\Services\VacinasDaClinica;

/** Gravações de lote recolhido, controlado, vacina e temperatura. A regra mora no serviço. */
class EstoqueClinicoAcoesController extends Controller
{
    use AcessoAoEstoqueClinico;

    private const TEXTOS = ['required' => 'Preencha este campo.', 'numeric' => 'Informe um número.', 'integer' => 'Informe um número inteiro.', 'gt' => 'Informe mais que zero.', 'max' => 'Valor ou texto grande demais.', 'date_format' => 'Informe a data.', 'after_or_equal' => 'Este lote já está vencido.'];

    public function recolher(Request $r, int $id, BloqueioDeLote $lotes): RedirectResponse
    {
        [$biz, $u] = $this->entrar($r, 'lote.bloquear', 'lote_recolhido');
        $this->pertence('clinica_material_lotes', $biz, $id);
        $motivo = $this->motivo($r, 200);

        return $this->fazer(function () use ($biz, $u, $id, $motivo, $lotes) {
            $x = $lotes->recolher($biz, (int) $u->id, $id, $motivo);

            return $x['novo'] ? 'Lote bloqueado. Ficaram '.LivroDeControlados::numero($x['saldo']).' separados. Agora avise os pacientes.' : 'Este lote já estava bloqueado.';
        });
    }

    public function liberar(Request $r, int $id, BloqueioDeLote $lotes): RedirectResponse
    {
        [$biz, $u] = $this->entrar($r, 'lote.bloquear', 'lote_recolhido');
        $this->pertence('clinica_material_lotes', $biz, $id);
        $motivo = $this->motivo($r, 200);

        return $this->fazer(fn () => $lotes->encerrarRecolhimento($biz, (int) $u->id, $id, $motivo)['novo'] ? 'Lote liberado.' : 'Este lote não estava bloqueado.');
    }

    public function avisado(Request $r, int $id, int $contactId, BloqueioDeLote $lotes): RedirectResponse
    {
        [$biz, $u] = $this->entrarNosPacientes($r);
        $this->pertence('clinica_material_lotes', $biz, $id);

        return $this->fazer(fn () => $this->com('Aviso anotado.', fn () => $lotes->avisado($biz, (int) $u->id, $id, $contactId)));
    }

    public function medicamento(Request $r): RedirectResponse
    {
        [$biz] = $this->entrar($r, 'controlados.conferir', 'controlados');
        $d = $r->validate(['nome' => ['required', 'string', 'max:120'], 'medida' => ['required', 'string', 'max:12'], 'lista' => ['required', Rule::in(LivroDeControlados::LISTAS)]], self::TEXTOS + ['in' => 'Escolha a lista.']);

        return $this->fazer(fn () => $this->com('Medicamento cadastrado.', fn () => $this->inserir('clinica_materiais', $biz, $d + ['minimo' => 0, 'tipo' => LivroDeControlados::TIPO])), true);
    }

    public function entradaDeControlado(Request $r, LivroDeControlados $livro): RedirectResponse
    {
        [$biz, $u] = $this->entrar($r, 'controlados.conferir', 'controlados');
        $d = $r->validate($this->regrasDeEntrada() + ['quantidade' => ['required', 'numeric', 'gt:0', 'max:999999']], self::TEXTOS);

        return $this->gravar('Entrada gravada.', fn () => $livro->entrada($biz, (int) $u->id, (int) $d['material_id'], $d['lote'], $d['validade'], (float) $d['quantidade'], $d['documento'], $this->chave($r)));
    }

    public function usar(Request $r, LivroDeControlados $livro): RedirectResponse
    {
        [$biz, $u] = $this->entrar($r, 'controlados', 'controlados');
        $d = $r->validate(['lote_id' => ['required', 'integer'], 'paciente_id' => ['required', 'integer'], 'quantidade' => ['required', 'numeric', 'gt:0', 'max:999999'], 'dose' => ['required', 'string', 'max:120'], 'segunda_pessoa_id' => ['nullable', 'integer']], self::TEXTOS);
        $this->pertence('clinica_material_lotes', $biz, (int) $d['lote_id']);
        $this->pertence('contacts', $biz, (int) $d['paciente_id']);

        return $this->gravar('Uso gravado.', fn () => $livro->usar($biz, (int) $u->id, (int) $d['lote_id'], (int) $d['paciente_id'], (float) $d['quantidade'], $d['dose'], $this->numero($d['segunda_pessoa_id'] ?? null), $this->chave($r)));
    }

    public function perda(Request $r, int $id, LivroDeControlados $livro): RedirectResponse
    {
        [$biz, $u] = $this->entrar($r, 'controlados', 'controlados');
        $this->pertence('clinica_material_lotes', $biz, $id);
        $d = $r->validate(['quantidade' => ['required', 'numeric', 'gt:0', 'max:999999'], 'segunda_pessoa_id' => ['nullable', 'integer']], self::TEXTOS);
        $motivo = $this->motivo($r);

        return $this->gravar('Perda gravada.', fn () => $livro->perder($biz, (int) $u->id, $id, (float) $d['quantidade'], $motivo, $this->numero($d['segunda_pessoa_id'] ?? null), $this->chave($r)));
    }

    public function contagem(Request $r, int $id, LivroDeControlados $livro): RedirectResponse
    {
        [$biz, $u] = $this->entrar($r, 'controlados.conferir', 'controlados');
        $this->pertence('clinica_material_lotes', $biz, $id);
        $d = $r->validate(['contado' => ['required', 'numeric', 'min:0', 'max:999999']], self::TEXTOS + ['min' => 'Informe zero ou mais.']);

        return $this->fazer(function () use ($r, $biz, $u, $id, $d, $livro) {
            $c = $livro->contar($biz, (int) $u->id, $id, (float) $d['contado'], $this->chave($r));

            return match (true) {
                $c === null => EnvioRepetido::AVISO,
                abs($c['diferenca']) < 0.0005 => 'A contagem bateu com o livro.',
                default => $this->atencao($r, 'Diferença na contagem', ($c['diferenca'] < 0 ? 'Faltam ' : 'Sobram ').LivroDeControlados::numero(abs($c['diferenca'])).'. A diferença ficou aberta até o responsável explicar.'),
            };
        }, true);
    }

    public function explicar(Request $r, int $id, LivroDeControlados $livro): RedirectResponse
    {
        [$biz, $u] = $this->entrar($r, 'controlados.conferir', 'controlados');
        $this->pertence('clinica_contagens', $biz, $id);
        $d = $r->validate(['explicacao' => ['required', 'string', 'max:1000'], 'segunda_pessoa_id' => ['nullable', 'integer']], self::TEXTOS);

        return $this->fazer(fn () => $this->com('Explicação gravada.', fn () => $livro->explicar($biz, (int) $u->id, $id, $d['explicacao'], $r->boolean('acertar'), $this->numero($d['segunda_pessoa_id'] ?? null))));
    }

    public function estornarControlado(Request $r, int $id, LivroDeControlados $livro): RedirectResponse
    {
        [$biz, $u] = $this->entrar($r, 'controlados.conferir', 'controlados');
        $this->pertence('clinica_lancamentos', $biz, $id);
        $d = $r->validate(['segunda_pessoa_id' => ['nullable', 'integer']], self::TEXTOS);
        $motivo = $this->motivo($r);

        return $this->gravar('Estorno gravado.', fn () => $livro->estornar($biz, (int) $u->id, $id, $motivo, $this->numero($d['segunda_pessoa_id'] ?? null), $this->chave($r)));
    }

    public function confirmar(Request $r, int $id, LancamentosPorLote $lanc): RedirectResponse
    {
        [$biz, $u] = $this->entrar($r, 'controlados', 'controlados');
        $this->pertence('clinica_lancamentos', $biz, $id);

        return $this->fazer(fn () => $this->com('Confirmado.', fn () => $lanc->confirmar($biz, (int) $u->id, $id)));
    }

    public function vacina(Request $r): RedirectResponse
    {
        [$biz] = $this->entrar($r, 'vacinas.cuidar', 'vacinas');
        $d = $r->validate(['nome' => ['required', 'string', 'max:120']], self::TEXTOS);

        return $this->fazer(fn () => $this->com('Vacina cadastrada.', fn () => $this->inserir('clinica_materiais', $biz, $d + ['medida' => 'dose', 'minimo' => 0, 'tipo' => VacinasDaClinica::TIPO])), true);
    }

    public function geladeira(Request $r, VacinasDaClinica $vac): RedirectResponse
    {
        [$biz] = $this->entrar($r, 'vacinas.cuidar', 'vacinas');
        $d = $r->validate(['nome' => ['required', 'string', 'max:80']], self::TEXTOS);
        $min = $this->graus($r, 'temp_min');
        $max = $this->graus($r, 'temp_max');

        return $this->fazer(fn () => $this->com('Geladeira cadastrada.', fn () => $vac->geladeira($biz, $d['nome'], $min, $max)), true);
    }

    public function desativarGeladeira(Request $r, int $id, VacinasDaClinica $vac): RedirectResponse
    {
        [$biz] = $this->entrar($r, 'vacinas.cuidar', 'vacinas');
        $this->pertence('clinica_geladeiras', $biz, $id);

        return $this->fazer(fn () => $this->com('Geladeira fora da lista.', fn () => $vac->desativar($biz, $id)));
    }

    public function entradaDeVacina(Request $r, VacinasDaClinica $vac): RedirectResponse
    {
        [$biz, $u] = $this->entrar($r, 'vacinas.cuidar', 'vacinas');
        $d = $r->validate($this->regrasDeEntrada() + ['fabricante' => ['required', 'string', 'max:80'], 'geladeira_id' => ['required', 'integer'], 'quantidade' => ['required', 'integer', 'gt:0', 'max:999999']], self::TEXTOS);

        return $this->gravar('Entrada gravada.', fn () => $vac->entrada($biz, (int) $u->id, (int) $d['material_id'], (int) $d['geladeira_id'], $d['lote'], $d['fabricante'], $d['validade'], (float) $d['quantidade'], $d['documento'], $this->chave($r)));
    }

    public function aplicar(Request $r, VacinasDaClinica $vac): RedirectResponse
    {
        [$biz, $u] = $this->entrar($r, 'vacinas', 'vacinas');
        $d = $r->validate(['paciente_id' => ['required', 'integer'], 'lote_id' => ['required', 'integer'], 'dose' => ['required', 'string', 'max:60'], 'quando' => ['required', 'date_format:Y-m-d'], 'proxima' => ['nullable', 'date_format:Y-m-d']], self::TEXTOS);
        $this->pertence('clinica_material_lotes', $biz, (int) $d['lote_id']);
        $this->pertence('contacts', $biz, (int) $d['paciente_id']);

        return $this->gravar('Dose gravada.', fn () => $vac->aplicar($biz, (int) $u->id, (int) $d['lote_id'], (int) $d['paciente_id'], $d['dose'], Carbon::parse($d['quando']), isset($d['proxima']) ? Carbon::parse($d['proxima']) : null, $this->chave($r)));
    }

    public function descartarVacina(Request $r, int $id, VacinasDaClinica $vac): RedirectResponse
    {
        [$biz, $u] = $this->entrar($r, 'vacinas', 'vacinas');
        $this->pertence('clinica_material_lotes', $biz, $id);
        $d = $r->validate(['quantidade' => ['required', 'integer', 'gt:0', 'max:999999']], self::TEXTOS);
        $motivo = $this->motivo($r);

        return $this->gravar('Descarte gravado.', fn () => $vac->descartar($biz, (int) $u->id, $id, (float) $d['quantidade'], $motivo, $this->chave($r)));
    }

    /** Dose isolada por temperatura: quem decide é o responsável técnico. */
    public function liberarVacina(Request $r, int $id, BloqueioDeLote $lotes): RedirectResponse
    {
        [$biz, $u] = $this->entrar($r, 'lote.bloquear', 'vacinas');
        abort_unless(DB::table('clinica_material_lotes as l')->join('clinica_materiais as m', 'm.id', '=', 'l.material_id')->where('l.business_id', $biz)->where('l.id', $id)->where('m.tipo', VacinasDaClinica::TIPO)->exists(), 404);
        $motivo = $this->motivo($r, 200);

        return $this->fazer(fn () => $lotes->liberarTemperatura($biz, (int) $u->id, $id, $motivo)['novo'] ? 'Doses liberadas.' : 'Estas doses não estavam isoladas.');
    }

    public function estornarVacina(Request $r, int $id, LancamentosPorLote $lanc): RedirectResponse
    {
        [$biz, $u] = $this->entrar($r, 'vacinas.cuidar', 'vacinas');
        $this->pertence('clinica_lancamentos', $biz, $id);
        $motivo = $this->motivo($r);

        return $this->gravar('Estorno gravado.', fn () => $lanc->estornar($biz, (int) $u->id, $id, VacinasDaClinica::TIPO, $motivo, null, $this->chave($r)));
    }

    public function leitura(Request $r, VacinasDaClinica $vac): RedirectResponse
    {
        [$biz, $u] = $this->entrar($r, 'vacinas', 'vacinas');
        $d = $r->validate(['geladeira_id' => ['required', 'integer'], 'dia' => ['required', 'date_format:Y-m-d']], self::TEXTOS);
        $this->pertence('clinica_geladeiras', $biz, (int) $d['geladeira_id']);
        $min = $this->graus($r, 'minima');
        $max = $this->graus($r, 'maxima');

        return $this->fazer(function () use ($r, $biz, $u, $d, $min, $max, $vac) {
            $x = $vac->anotar($biz, (int) $u->id, (int) $d['geladeira_id'], Carbon::parse($d['dia']), $min, $max, $this->chave($r));

            return match (true) {
                $x === null => EnvioRepetido::AVISO,
                $x['fora'] => $this->atencao($r, 'Temperatura fora da faixa', 'Doses isoladas nesta geladeira: '.LivroDeControlados::numero($x['doses']).'. Não use até o responsável técnico decidir.'),
                default => 'Temperatura anotada, dentro da faixa.',
            };
        }, true);
    }

    /** @param  \Closure(): ?int  $fn  null quando o mesmo envio já tinha gravado */
    private function gravar(string $mensagem, \Closure $fn): RedirectResponse
    {
        return $this->fazer(fn () => $fn() === null ? EnvioRepetido::AVISO : $mensagem, true);
    }

    /** O mesmo formulário aberto manda sempre a mesma chave; ela vira única no banco, por pessoa e endereço. */
    private function chave(Request $r): ?string
    {
        $k = $this->escrito($r, '_chave');

        return $k === '' ? null : sha1(((int) $this->pessoa($r)->id).'|'.$r->path().'|'.$k);
    }

    private function motivo(Request $r, int $max = 300): string
    {
        return trim((string) $r->validate(['motivo' => ['required', 'string', 'min:3', 'max:'.$max]], ['motivo.max' => 'Texto grande demais.', 'motivo.*' => 'Escreva o motivo.'])['motivo']);
    }

    /** Temperatura escrita com vírgula ou ponto, com sinal de menos se for o caso. */
    private function graus(Request $r, string $campo): float
    {
        $v = str_replace(['°', 'C', 'c', ' ', '−', ','], ['', '', '', '', '-', '.'], $this->escrito($r, $campo));

        return preg_match('/^[+-]?\d{1,2}(\.\d)?$/', $v) === 1 ? (float) $v : throw ValidationException::withMessages([$campo => 'Informe a temperatura em graus. Exemplo: 5,5.']);
    }

    /** @return array<string, list<string>> */
    private function regrasDeEntrada(): array
    {
        return ['material_id' => ['required', 'integer'], 'lote' => ['required', 'string', 'max:40'], 'validade' => ['required', 'date_format:Y-m-d', 'after_or_equal:today'], 'documento' => ['required', 'string', 'max:60']];
    }
}
