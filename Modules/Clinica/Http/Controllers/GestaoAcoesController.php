<?php

declare(strict_types=1);

namespace Modules\Clinica\Http\Controllers;

use App\Services\Funcoes\FuncoesDaEmpresa;
use App\Support\Telas\TelaDeGestao as T;
use App\User;
use Closure;
use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Modules\Clinica\Entities\Consulta;
use Modules\Clinica\Services\AgendaDaClinica;
use Modules\Clinica\Services\CentralDeMarcacao;
use Modules\Clinica\Services\ConveniosDaClinica;
use Modules\Clinica\Services\DesfechoDaConsulta;
use Modules\Clinica\Services\EsperaDaClinica;
use Modules\Clinica\Services\HorariosDaClinica;
use Modules\Clinica\Services\ImportacaoDePacientes;
use Modules\Clinica\Services\LoteTiss;
use Modules\Clinica\Services\MateriaisDaClinica;
use Modules\Clinica\Services\PacientesDaClinica;
use Modules\Clinica\Services\PedidosDoTitular;
use Modules\Clinica\Services\RepassesDaClinica;
use Modules\Clinica\Services\SatisfacaoDaClinica;
use Modules\Clinica\Services\SeriesDaClinica;
use Modules\Clinica\Services\TeleconsultaDaClinica;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Gravações da gestão da clínica. Toda regra mora no serviço; aqui ficam a permissão, a forma dos
 * dados e a volta para a tela. Mensagem a paciente é preparada, nunca enviada.
 */
class GestaoAcoesController extends Controller
{
    public function __construct(private readonly FuncoesDaEmpresa $funcoes) {}

    public function funcao(Request $r, string $funcao): RedirectResponse
    {
        [$biz, $u] = $this->exigir($r, 'gestao');

        return $this->fazer(function () use ($r, $biz, $u, $funcao) {
            $this->funcoes->definir($biz, 'clinica', $funcao, $r->boolean('ligada'), $r->except(['ligada', '_chave', '_token']), (int) $u->id);

            return $r->boolean('ligada') ? 'Função ligada.' : 'Função desligada. O que foi gravado continua guardado.';
        });
    }

    public function marcar(Request $r, AgendaDaClinica $agenda, SeriesDaClinica $series): RedirectResponse
    {
        [$biz, $u] = $this->exigir($r, 'agenda');
        $d = $this->dadosDaConsulta($r) + $r->validate(['paciente_id' => ['required', 'integer']], ['paciente_id.required' => 'Escolha o paciente.']);
        $n = $r->validate(['sessoes' => ['nullable', 'integer', 'between:1,60'], 'semanas' => ['nullable', 'integer', 'between:1,8']]);

        return $this->fazer(function () use ($biz, $u, $d, $n, $agenda, $series, $r) {
            if ((int) ($n['sessoes'] ?? 1) < 2) {
                $c = $agenda->marcar($u, $biz, $d);

                return 'Consulta marcada.'.($this->semNascimento($biz, (int) $c->contact_id) ? ' O cadastro está sem data de nascimento: se for menor, informe a data e o responsável.' : '');
            }
            $s = $series->marcar($u, $biz, $d, (int) $n['sessoes'], (int) ($n['semanas'] ?? 1));
            if ($s['puladas'] !== []) {
                $this->texto($r, 'Dias pulados', implode("\n", array_map(fn ($p) => Carbon::parse($p['dia'])->format('d/m/Y').': '.$p['motivo'], $s['puladas'])));
            }

            return count($s['marcadas']).(count($s['marcadas']) === 1 ? ' sessão marcada' : ' sessões marcadas').($s['puladas'] !== [] ? ', pulando '.count($s['puladas']).(count($s['puladas']) === 1 ? ' dia.' : ' dias.') : '.');
        });
    }

    public function consulta(Request $r, int $id, string $acao): RedirectResponse
    {
        [$biz, $u] = $this->exigir($r, $acao === 'receber' ? 'financeiro' : 'agenda');

        return $this->fazer(fn () => match ($acao) {
            'atender' => $this->atender($u, $biz, $id),
            'faltar' => (function () use ($r, $u, $biz, $id) {
                $f = app(DesfechoDaConsulta::class)->faltar($u, $biz, $id, $r->boolean('avisou'), $r->filled('horas_antes') ? $r->integer('horas_antes') : null);

                return $f['valor'] > 0 ? 'Falta registrada e cobrada, pela regra da clínica.' : 'Falta registrada.';
            })(),
            'desfazer' => $this->com('A consulta voltou para marcada.', fn () => app(DesfechoDaConsulta::class)->desfazer($u, $biz, $id)),
            'receber' => $this->receber($r, $u, $biz, $id),
            'guia' => $this->com('Guia aberta.', fn () => app(ConveniosDaClinica::class)->abrirGuia($biz, $id, (string) $r->string('carteira')->trim(), $r->string('autorizacao')->trim()->toString() ?: null)),
            'autorizar' => $this->com('Autorização gravada.', fn () => app(ConveniosDaClinica::class)->autorizar($biz, (int) DB::table('clinica_guias')->where('business_id', $biz)->where('consulta_id', $id)->value('id'), (string) $r->string('autorizacao'))),
            'video' => $this->pronto($r, 'Link da consulta por vídeo', app(TeleconsultaDaClinica::class)->preparar($biz, (int) $u->id, $id, (string) $r->string('sala_url')->trim())['mensagem']),
            'pesquisa' => $this->pronto($r, 'Pesquisa de satisfação', app(SatisfacaoDaClinica::class)->preparar($biz, $id)['mensagem']),
            'oferecer' => (function () use ($r, $biz, $id) {
                foreach (app(EsperaDaClinica::class)->oferecer($biz, $id, max(1, $r->integer('quantos'))) as $o) {
                    $this->texto($r, 'Convite para '.$o['paciente'], $o['mensagem']);
                }

                return 'Convite pronto. Copie e envie; a vaga fica com quem aceitar primeiro.';
            })(),
            'cancelar-serie' => app(SeriesDaClinica::class)->cancelarRestante($u, $biz, $id, $this->motivo($r)).' consultas canceladas.',
            'remarcar' => $this->com('Consulta remarcada.', fn () => app(AgendaDaClinica::class)->remarcar($biz, $id, $r->validate(['dia' => ['required', 'date_format:Y-m-d'], 'hora' => ['required', 'date_format:H:i']],
                ['dia.*' => 'Escolha o novo dia.', 'hora.*' => 'Escolha a nova hora.']), $u, $this->motivo($r))),
            'cancelar' => (function () use ($r, $u, $biz, $id) {
                if ($r->input('pediu') !== 'paciente') {
                    app(AgendaDaClinica::class)->cancelar($biz, $id, $u, $this->motivo($r));

                    return 'Consulta cancelada.';
                }
                $x = app(DesfechoDaConsulta::class)->cancelarPeloPaciente($u, $biz, $id, $this->motivo($r));

                return $x['consulta']->situacao === Consulta::CANCELADA ? 'Consulta cancelada.' : 'Cancelou em cima da hora: ficou como falta'.($x['valor'] > 0 ? ', cobrada pela regra da clínica.' : '.');
            })(),
            default => abort(404),
        });
    }

    /** Sem a data de nascimento o sistema não sabe se é menor: avisa em vez de deixar passar calado. */
    private function semNascimento(int $biz, int $contactId): bool
    {
        return $this->funcoes->ligada($biz, 'clinica', 'responsavel')
            && DB::table('contacts')->where('business_id', $biz)->where('id', $contactId)->whereNull('dob')->exists()
            && ! DB::table('clinica_responsaveis')->where('business_id', $biz)->where('contact_id', $contactId)->whereNull('encerrado_em')->exists();
    }

    private function atender(User $u, int $biz, int $id): string
    {
        $a = app(DesfechoDaConsulta::class)->atender($u, $biz, $id);

        return trim('Atendida.'.($a['valor'] > 0 ? ' A cobrança entrou no Financeiro.' : '').' '.implode(' ', $a['avisos']));
    }

    private function receber(Request $r, User $u, int $biz, int $id): string
    {
        $d = $r->validate(['valor' => ['required', 'numeric', 'gt:0'], 'meio' => ['required', 'in:'.implode(',', array_keys(GestaoController::MEIOS))]], ['valor.*' => 'Informe quanto recebeu.', 'meio.*' => 'Escolha a forma de pagamento.']);
        $chave = $r->string('_chave')->toString();
        $x = app(DesfechoDaConsulta::class)->receber($u, $biz, $id, $d['meio'], (float) $d['valor'], $chave !== '' ? 'consulta:'.$id.':'.substr(sha1($chave), 0, 20) : null);

        return $x['aberto'] > 0 ? 'Recebido em parte. Falta '.number_format($x['aberto'], 2, ',', '.').'.' : 'Recebido.';
    }

    public function conferirRepasse(Request $r, int $id, RepassesDaClinica $rep): RedirectResponse
    {
        [$biz, $u] = $this->exigir($r, 'gestao');

        return $this->fazer(fn () => $rep->conferir($biz, (int) $u->id, [$id]) > 0 ? 'Repasse conferido.' : 'Este repasse já estava conferido.');
    }

    public function pagarRepasse(Request $r, RepassesDaClinica $rep): RedirectResponse
    {
        [$biz, $u] = $this->exigir($r, 'gestao');
        $d = $r->validate(['user_id' => ['required', 'integer'], 'de' => ['bail', 'required', 'string', 'date_format:Y-m-d'], 'ate' => ['bail', 'required', 'string', 'date_format:Y-m-d', 'after_or_equal:de']], ['ate.after_or_equal' => 'O fim vem depois do começo.']);

        return $this->fazer(function () use ($rep, $biz, $u, $d) {
            $p = $rep->pagar($biz, (int) $u->id, (int) $d['user_id'], Carbon::parse($d['de']), Carbon::parse($d['ate']));

            return $p['quantos'].' atendimentos marcados como pagos: '.number_format($p['valor'], 2, ',', '.').'.';
        });
    }

    public function regraDeRepasse(Request $r, RepassesDaClinica $rep): RedirectResponse
    {
        [$biz, $u] = $this->exigir($r, 'gestao');
        $d = $r->validate(['user_id' => ['required', 'integer'], 'servico_id' => ['nullable', 'integer'], 'tipo' => ['required', 'in:percentual,valor'], 'valor' => ['required', 'numeric', 'min:0']]);

        return $this->fazer(fn () => $this->com('Regra gravada. Vale para os próximos recebimentos.', fn () => $rep->definirRegra($biz, (int) $u->id, (int) $d['user_id'], isset($d['servico_id']) ? (int) $d['servico_id'] : null, $d['tipo'], (float) $d['valor'])));
    }

    public function repassesCsv(Request $r, RepassesDaClinica $rep): StreamedResponse
    {
        [$biz] = $this->exigir($r, 'gestao');
        $d = $r->validate(['de' => ['required', 'date_format:Y-m-d'], 'ate' => ['required', 'date_format:Y-m-d']]);
        $linhas = $rep->doPeriodo($biz, Carbon::parse($d['de']), Carbon::parse($d['ate']));

        return response()->streamDownload(function () use ($linhas) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF");
            fputcsv($f, ['Profissional', 'Paciente', 'Consulta', 'Recebido', 'Regra', 'Repasse', 'Situação'], ';', '"', '');
            foreach ($linhas as $l) {
                // Texto que começa com = + - @ viraria fórmula na planilha.
                $t = fn (string $s) => preg_match('/^[=+\-@\t\r]/', $s) ? "'".$s : $s;
                fputcsv($f, [$t($l['profissional']), $t($l['paciente']), $l['inicio'], number_format($l['base'], 2, ',', ''), $l['regra'], number_format($l['valor'], 2, ',', ''), $l['situacao']], ';', '"', '');
            }
            fclose($f);
        }, 'repasses-'.$d['de'].'-'.$d['ate'].'.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function convenio(Request $r, ConveniosDaClinica $conv): RedirectResponse
    {
        [$biz] = $this->exigir($r, 'gestao', 'convenios');
        $d = $r->validate(['nome' => ['required', 'string', 'max:120'], 'registro_ans' => ['required', 'string'], 'codigo_prestador' => ['required', 'string', 'max:14'], 'cnes' => ['nullable', 'string'], 'prazo_pagamento_dias' => ['required', 'integer', 'between:0,365']]);

        return $this->fazer(fn () => $this->com('Convênio cadastrado.', fn () => $conv->cadastrar($biz, $d + ['exige_autorizacao' => $r->boolean('exige_autorizacao')])));
    }

    public function preco(Request $r, int $id, ConveniosDaClinica $conv): RedirectResponse
    {
        [$biz] = $this->exigir($r, 'gestao', 'convenios');
        $d = $r->validate(['servico_id' => ['required', 'integer'], 'codigo_tuss' => ['required', 'string'], 'valor' => ['required', 'numeric']]);

        return $this->fazer(fn () => $this->com('Preço gravado.', fn () => $conv->definirPreco($biz, $id, (int) $d['servico_id'], $d['codigo_tuss'], (float) $d['valor'])));
    }

    public function fecharLote(Request $r, ConveniosDaClinica $conv, LoteTiss $tiss): RedirectResponse
    {
        [$biz, $u] = $this->exigir($r, 'financeiro', 'convenios');

        return $this->fazer(function () use ($r, $biz, $u, $conv, $tiss) {
            $l = $conv->fecharLote($biz, (int) $u->id, $r->integer('convenio_id'), $tiss);

            return "Lote {$l['numero']} fechado com {$l['guias']} guias. Baixe o arquivo e envie ao convênio.";
        });
    }

    public function arquivoDoLote(Request $r, int $id): StreamedResponse
    {
        [$biz] = $this->exigir($r, 'financeiro', 'convenios');
        $l = DB::table('clinica_lotes')->where('business_id', $biz)->where('id', $id)->first() ?? abort(404);
        $xml = Crypt::decryptString($l->xml);

        // Nome do arquivo no padrão: número do lote com 20 posições e o MD5 do conteúdo.
        return response()->streamDownload(fn () => print ($xml), str_pad((string) $l->numero, 20, '0', STR_PAD_LEFT).'_'.$l->hash.'.xml', ['Content-Type' => 'application/xml']);
    }

    public function retorno(Request $r, int $id, ConveniosDaClinica $conv): RedirectResponse
    {
        [$biz, $u] = $this->exigir($r, 'financeiro', 'convenios');

        return $this->fazer(function () use ($r, $id, $biz, $u, $conv) {
            $x = $conv->retorno($biz, (int) $u->id, $id, self::lerRetorno((string) $r->string('linhas')));
            if ($x['sem_resposta'] !== [] || $x['desconhecidas'] !== []) {
                throw new DomainException(trim(($x['sem_resposta'] !== [] ? 'Faltou a guia '.implode(', ', $x['sem_resposta']).'. ' : '').($x['desconhecidas'] !== [] ? 'Não é deste lote: '.implode(', ', $x['desconhecidas']).'.' : '')).' Nada foi gravado.');
            }

            return 'Retorno lançado. Liberado '.number_format($x['pago'], 2, ',', '.').', glosado '.number_format($x['glosado'], 2, ',', '.').'.';
        });
    }

    /** "12; 80,00; 1801; motivo" por linha. @return array<int, array{pago: float, codigo: ?string, motivo: ?string}> */
    public static function lerRetorno(string $texto): array
    {
        $out = [];
        foreach (preg_split('/\R/', trim($texto)) ?: [] as $i => $l) {
            if (trim($l) === '') {
                continue;
            }
            $p = array_map('trim', explode(';', $l, 4));
            $valor = str_replace(['.', ','], ['', '.'], $p[1] ?? '');
            if (! ctype_digit($p[0]) || ! is_numeric($valor)) {
                throw new DomainException('Linha '.($i + 1).': escreva o número da guia; o valor pago; o código e o motivo da glosa.');
            }
            if (isset($out[(int) $p[0]])) {
                throw new DomainException('A guia '.$p[0].' aparece duas vezes.');
            }
            $out[(int) $p[0]] = ['pago' => (float) $valor, 'codigo' => ($p[2] ?? '') ?: null, 'motivo' => ($p[3] ?? '') ?: null];
        }

        return $out;
    }

    public function receberLote(Request $r, int $id, ConveniosDaClinica $conv): RedirectResponse
    {
        [$biz, $u] = $this->exigir($r, 'financeiro', 'convenios');

        return $this->fazer(fn () => 'Recebido do convênio: '.number_format($conv->receberLote($biz, $u, $id), 2, ',', '.').'.');
    }

    public function glosa(Request $r, int $id, string $passo, ConveniosDaClinica $conv): RedirectResponse
    {
        [$biz, $u] = $this->exigir($r, 'financeiro', 'convenios');

        return $this->fazer(fn () => $passo === 'recurso'
            ? $this->com('Recurso registrado.', fn () => $conv->recorrer($biz, (int) $u->id, $id, (string) $r->string('texto')))
            : $this->com('Resposta registrada.', fn () => $conv->responderRecurso($biz, (int) $u->id, $id, (float) $r->validate(['aceito' => ['required', 'numeric', 'min:0']])['aceito'])));
    }

    public function entrarNaFila(Request $r, CentralDeMarcacao $c): RedirectResponse
    {
        [$biz, $u] = $this->exigir($r, 'agenda');
        $d = $r->validate(['nome' => ['required', 'string', 'max:120'], 'celular' => ['nullable', 'string', 'max:30'], 'canal' => ['required', 'string']], ['nome.*' => 'Informe o nome.']);

        return $this->fazer(fn () => $this->com('Pedido na fila.', fn () => $c->entrar($biz, (int) $u->id, $d)));
    }

    public function proximo(Request $r, CentralDeMarcacao $c): RedirectResponse
    {
        [$biz, $u] = $this->exigir($r, 'agenda', 'marcacoes');

        return $this->fazer(fn () => ($p = $c->proximo($biz, (int) $u->id)) === null ? 'Ninguém esperando.' : 'Atenda agora: '.$p->nome.'.');
    }

    public function marcarDaFila(Request $r, int $id, CentralDeMarcacao $c): RedirectResponse
    {
        [$biz, $u] = $this->exigir($r, 'agenda', 'marcacoes');
        $d = $this->dadosDaConsulta($r);

        return $this->fazer(fn () => $this->com('Consulta marcada.', fn () => $c->marcar($u, $biz, $id, $d)));
    }

    public function encerrarDaFila(Request $r, int $id, CentralDeMarcacao $c): RedirectResponse
    {
        [$biz, $u] = $this->exigir($r, 'agenda', 'marcacoes');

        return $this->fazer(fn () => $this->com('Pedido encerrado.', fn () => $c->encerrar($biz, (int) $u->id, $id, (string) $r->string('resultado'))));
    }

    public function entrarNaEspera(Request $r, EsperaDaClinica $e): RedirectResponse
    {
        [$biz, $u] = $this->exigir($r, 'agenda');
        $d = $r->validate(['paciente_id' => ['required', 'integer'], 'user_id' => ['nullable', 'integer'], 'turno' => ['required', 'string']], ['paciente_id.*' => 'Escolha o paciente.']);

        return $this->fazer(fn () => $this->com('Paciente na lista de espera.', fn () => $e->entrar($biz, (int) $u->id, (int) $d['paciente_id'], isset($d['user_id']) ? (int) $d['user_id'] : null, $d['turno'])));
    }

    public function sairDaEspera(Request $r, int $id, EsperaDaClinica $e): RedirectResponse
    {
        [$biz] = $this->exigir($r, 'agenda', 'espera');

        return $this->fazer(fn () => $this->com('Saiu da lista.', fn () => $e->sair($biz, $id)));
    }

    public function material(Request $r): RedirectResponse
    {
        [$biz] = $this->exigir($r, 'gestao', 'materiais');
        $d = $r->validate(['nome' => ['required', 'string', 'max:120'], 'medida' => ['required', 'string', 'max:12'], 'minimo' => ['nullable', 'numeric', 'min:0']]);

        return $this->fazer(fn () => $this->com('Material cadastrado.', fn () => $this->inserir('clinica_materiais', $biz, ['minimo' => $d['minimo'] ?? 0] + $d)));
    }

    public function entradaDeMaterial(Request $r, MateriaisDaClinica $m): RedirectResponse
    {
        [$biz, $u] = $this->exigir($r, 'agenda', 'materiais');
        $d = $r->validate(['material_id' => ['required', 'integer'], 'lote' => ['required', 'string', 'max:40'], 'validade' => ['nullable', 'date_format:Y-m-d'], 'quantidade' => ['required', 'numeric']]);

        return $this->fazer(fn () => $this->com('Entrada gravada.', fn () => $m->entrada($biz, (int) $u->id, (int) $d['material_id'], $d['lote'], $d['validade'] ?? null, (float) $d['quantidade'])));
    }

    public function receitaDeMaterial(Request $r): RedirectResponse
    {
        [$biz] = $this->exigir($r, 'gestao', 'materiais');
        $d = $r->validate(['servico_id' => ['required', 'integer'], 'material_id' => ['required', 'integer'], 'quantidade' => ['required', 'numeric', 'gt:0']]);
        // Controlado e vacina saem pela tela deles, com o paciente e a dose: nunca sozinhos ao atender.
        abort_unless(DB::table('clinica_materiais')->where('business_id', $biz)->where('id', (int) $d['material_id'])->where('tipo', MateriaisDaClinica::COMUM)->exists(), 404);
        $this->pertence('clinica_servicos', $biz, (int) $d['servico_id']);

        return $this->fazer(fn () => $this->com('Material ligado ao serviço.', fn () => DB::table('clinica_servico_materiais')->updateOrInsert(['business_id' => $biz, 'servico_id' => $d['servico_id'], 'material_id' => $d['material_id']], ['quantidade' => $d['quantidade'], 'created_at' => now(), 'updated_at' => now()])));
    }

    public function descartar(Request $r, int $id, MateriaisDaClinica $m): RedirectResponse
    {
        [$biz, $u] = $this->exigir($r, 'agenda', 'materiais');
        $d = $r->validate(['quantidade' => ['required', 'numeric', 'gt:0'], 'motivo' => ['required', 'string', 'max:100']]);

        return $this->fazer(fn () => $this->com('Descarte gravado.', fn () => $m->descartar($biz, (int) $u->id, $id, (float) $d['quantidade'], $d['motivo'])));
    }

    public function servico(Request $r, ?int $id = null): RedirectResponse
    {
        [$biz] = $this->exigir($r, 'gestao');
        $d = $r->validate(['nome' => ['required', 'string', 'max:120'], 'duracao_min' => ['required', 'integer', 'between:10,240'], 'valor' => ['nullable', 'numeric', 'min:0', 'max:999999']], ['nome.*' => 'Informe o nome do serviço.', 'duracao_min.*' => 'De 10 minutos a 4 horas.']);
        $d['valor'] = $d['valor'] ?? 0;

        return $this->fazer(function () use ($biz, $id, $d) {
            if ($id !== null) {
                $this->pertence('clinica_servicos', $biz, $id);
                DB::table('clinica_servicos')->where('business_id', $biz)->where('id', $id)->update($d + ['updated_at' => now()]);
            } else {
                $this->inserir('clinica_servicos', $biz, $d);
            }

            return 'Serviço gravado.';
        });
    }

    public function unidade(Request $r): RedirectResponse
    {
        [$biz] = $this->exigir($r, 'gestao', 'unidades');
        $d = $r->validate(['nome' => ['required', 'string', 'max:120'], 'endereco' => ['nullable', 'string', 'max:191']]);

        return $this->fazer(fn () => $this->com('Unidade cadastrada.', fn () => $this->inserir('clinica_unidades', $biz, $d)));
    }

    public function sala(Request $r): RedirectResponse
    {
        [$biz] = $this->exigir($r, 'gestao', 'salas');
        $d = $r->validate(['nome' => ['required', 'string', 'max:80'], 'unidade_id' => ['nullable', 'integer']]);
        if (! empty($d['unidade_id'])) {
            $this->pertence('clinica_unidades', $biz, (int) $d['unidade_id']);
        }

        return $this->fazer(fn () => $this->com('Sala cadastrada.', fn () => $this->inserir('clinica_salas', $biz, $d)));
    }

    public function horario(Request $r, HorariosDaClinica $h): RedirectResponse
    {
        [$biz] = $this->exigir($r, 'gestao');
        $hora = ['nullable', 'date_format:H:i'];
        $d = $r->validate(['user_id' => ['required', 'integer'], 'dias' => ['required', 'array', 'min:1'], 'dias.*' => ['integer', 'between:0,6'], 'manha_de' => $hora, 'manha_ate' => $hora, 'tarde_de' => $hora, 'tarde_ate' => $hora], ['dias.*' => 'Marque os dias da semana.']);
        $turnos = [];
        foreach (['manha', 'tarde'] as $t) {
            if (! empty($d[$t.'_de']) && ! empty($d[$t.'_ate'])) {
                $turnos[] = ['inicio' => $d[$t.'_de'], 'fim' => $d[$t.'_ate']];
            }
        }

        return $this->fazer(fn () => $this->com($turnos === [] ? 'Estes dias ficaram sem expediente.' : 'Horário gravado.', fn () => $h->definirDias($biz, (int) $d['user_id'], array_map('intval', $d['dias']), $turnos)));
    }

    public function bloquear(Request $r, HorariosDaClinica $h): RedirectResponse
    {
        [$biz, $u] = $this->exigir($r, 'gestao');
        $d = $r->validate(['user_id' => ['nullable', 'integer'], 'tipo' => ['required', 'string'], 'inicio' => ['required', 'date'], 'fim' => ['required', 'date'], 'motivo' => ['nullable', 'string', 'max:120']]);

        return $this->fazer(function () use ($r, $biz, $u, $d, $h) {
            $b = $h->bloquear($biz, (int) $u->id, ! empty($d['user_id']) ? (int) $d['user_id'] : null, Carbon::parse($d['inicio']), Carbon::parse($d['fim']), $d['tipo'], $d['motivo'] ?? null);
            if ($b['marcadas'] !== []) {
                $this->texto($r, 'Consultas para remarcar', DB::table('clinica_consultas as c')->join('contacts as p', 'p.id', '=', 'c.contact_id')->where('c.business_id', $biz)->whereIn('c.id', $b['marcadas'])->orderBy('c.inicio')->get(['c.inicio', 'p.name'])
                    ->map(fn ($c) => Carbon::parse($c->inicio)->format('d/m H:i').' '.$c->name)->implode("\n"));
            }

            return 'Período bloqueado.'.($b['marcadas'] !== [] ? ' Há '.count($b['marcadas']).' consultas para remarcar.' : '');
        });
    }

    public function desbloquear(Request $r, int $id, HorariosDaClinica $h): RedirectResponse
    {
        [$biz] = $this->exigir($r, 'gestao');

        return $this->fazer(fn () => $this->com('Bloqueio tirado.', fn () => $h->desbloquear($biz, $id)));
    }

    public function responsavel(Request $r, PacientesDaClinica $p): RedirectResponse
    {
        [$biz, $u] = $this->exigir($r, 'agenda', 'responsavel');
        $d = $r->validate(['paciente_id' => ['required', 'integer'], 'nome' => ['required', 'string', 'max:120'], 'parentesco' => ['required', 'string', 'max:40'], 'celular' => ['nullable', 'string', 'max:30']]);
        abort_unless($p->existe($biz, (int) $d['paciente_id']), 404);

        return $this->fazer(fn () => $this->com('Responsável gravado.', fn () => $this->inserir('clinica_responsaveis', $biz, ['contact_id' => (int) $d['paciente_id'], 'nome' => $d['nome'], 'parentesco' => $d['parentesco'], 'celular' => $d['celular'] ?? null, 'created_by' => (int) $u->id])));
    }

    public function encerrarResponsavel(Request $r, int $id): RedirectResponse
    {
        [$biz] = $this->exigir($r, 'agenda', 'responsavel');

        return $this->fazer(fn () => $this->com('Encerrado.', fn () => DB::table('clinica_responsaveis')->where('business_id', $biz)->where('id', $id)->whereNull('encerrado_em')->update(['encerrado_em' => now(), 'updated_at' => now()])));
    }

    public function modelo(Request $r, ?int $id = null): RedirectResponse
    {
        [$biz, $u] = $this->exigir($r, 'gestao', 'modelos');
        $d = $r->validate(['titulo' => ['required', 'string', 'max:120'], 'tipo' => [$id === null ? 'required' : 'nullable', 'in:anamnese,evolucao'], 'corpo' => ['required', 'string', 'max:8000']]);

        return $this->fazer(function () use ($biz, $u, $id, $d) {
            if ($id === null) {
                $this->inserir('clinica_modelos', $biz, $d + ['created_by' => (int) $u->id]);
            } else {
                $this->pertence('clinica_modelos', $biz, $id);
                DB::table('clinica_modelos')->where('business_id', $biz)->where('id', $id)->update(['titulo' => $d['titulo'], 'corpo' => $d['corpo'], 'versao' => DB::raw('versao + 1'), 'updated_at' => now()]);
            }

            return 'Modelo gravado.';
        });
    }

    public function tirarModelo(Request $r, int $id): RedirectResponse
    {
        [$biz] = $this->exigir($r, 'gestao', 'modelos');

        return $this->fazer(fn () => $this->com('Modelo tirado da lista.', fn () => DB::table('clinica_modelos')->where('business_id', $biz)->where('id', $id)->update(['ativo' => false, 'updated_at' => now()])));
    }

    public function pedido(Request $r, PedidosDoTitular $p): RedirectResponse
    {
        [$biz, $u] = $this->exigir($r, 'gestao');
        $d = $r->validate(['paciente_id' => ['required', 'integer'], 'tipo' => ['required', 'string'], 'pedido_em' => ['required', 'date_format:Y-m-d', 'before_or_equal:today'], 'texto' => ['nullable', 'string', 'max:4000']], ['pedido_em.*' => 'O pedido não pode ter data futura.']);

        return $this->fazer(fn () => $this->com('Pedido registrado.', fn () => $p->abrir($biz, (int) $u->id, (int) $d['paciente_id'], $d['tipo'], $d['texto'] ?? null, Carbon::parse($d['pedido_em']))));
    }

    public function responderPedido(Request $r, int $id, PedidosDoTitular $p): RedirectResponse
    {
        [$biz, $u] = $this->exigir($r, 'gestao');

        return $this->fazer(fn () => $this->com('Resposta registrada.', fn () => $p->responder($biz, (int) $u->id, $id, (string) $r->string('resposta'))));
    }

    /** Prévia primeiro; grava só com "confirmar". */
    public function importar(Request $r, ImportacaoDePacientes $imp): RedirectResponse
    {
        [$biz, $u] = $this->exigir($r, 'gestao');
        $r->validate(['arquivo' => ['required', 'file', 'max:4096', 'extensions:csv,txt']], ['arquivo.*' => 'Escolha um arquivo CSV de até 4 MB.']);

        return $this->fazer(function () use ($r, $biz, $u, $imp) {
            $x = $imp->processar($biz, (int) $u->id, (string) file_get_contents($r->file('arquivo')->getRealPath()), $r->boolean('confirmar'), $r->file('arquivo')->getClientOriginalName());
            if ($x['erros'] !== []) {
                $this->texto($r, 'Linhas com problema', implode("\n", array_slice($x['erros'], 0, 100)));
            }

            return ($r->boolean('confirmar') ? 'Importados ' : 'Prévia, nada gravado: ').$x['novos'].' pacientes novos, '.$x['repetidos'].' já existiam, '.($x['historicos'] + $x['historicos_repetidos'] > 0 ? $x['historicos'].' atendimentos antigos, '.$x['historicos_repetidos'].' repetidos, ' : '').count($x['erros']).' com problema.';
        });
    }

    // ------------------------------------------------------------------

    /** @return array<string, mixed> */
    private function dadosDaConsulta(Request $r): array
    {
        $d = $r->validate(['dia' => ['required', 'date_format:Y-m-d'], 'hora' => ['required', 'date_format:H:i'], 'profissional_user_id' => ['nullable', 'integer'], 'servico_id' => ['nullable', 'integer'], 'sala_id' => ['nullable', 'integer'],
            'unidade_id' => ['nullable', 'integer'], 'convenio_id' => ['nullable', 'integer']], ['dia.*' => 'Escolha o dia.', 'hora.*' => 'Escolha a hora.']);

        return array_map(fn ($v) => $v === '' ? null : $v, $d);
    }

    private function motivo(Request $r): ?string
    {
        return mb_substr(trim((string) $r->string('motivo')), 0, 200) ?: null;
    }

    /** @param  array<string, mixed>  $d */
    private function inserir(string $tabela, int $biz, array $d): int
    {
        return (int) DB::table($tabela)->insertGetId($d + ['business_id' => $biz, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function pertence(string $tabela, int $biz, int $id): void
    {
        abort_unless(DB::table($tabela)->where('business_id', $biz)->where('id', $id)->exists(), 404);
    }

    private function com(string $mensagem, Closure $fn): string
    {
        $fn();

        return $mensagem;
    }

    private function pronto(Request $r, string $titulo, string $texto): string
    {
        $this->texto($r, $titulo, $texto);

        return 'Mensagem pronta para copiar. O sistema não envia.';
    }

    private function texto(Request $r, string $titulo, string $texto): void
    {
        $r->session()->flash('clinica_textos', [...(array) $r->session()->get('clinica_textos', []), compact('titulo', 'texto')]);
    }

    private function fazer(Closure $fn): RedirectResponse
    {
        return back()->with('status', ['success' => 1, 'msg' => T::tentar($fn)]);
    }

    /** @return array{0: int, 1: User} */
    private function exigir(Request $r, string $o, ?string $funcao = null): array
    {
        /** @var User $u */
        $u = $r->user();
        abort_unless($o === 'gestao' ? GestaoController::gere($u) : $u->can('clinica.'.$o), 403);
        $biz = (int) $r->session()->get('user.business_id');
        abort_if($funcao !== null && ! $this->funcoes->ligada($biz, 'clinica', $funcao), 404);

        return [$biz, $u];
    }
}
