<?php

declare(strict_types=1);

namespace Modules\Clinica\Http\Controllers;

use App\Services\Acesso\ContasDaPessoa;
use App\Services\Funcoes\FuncoesDaEmpresa;
use App\Support\Telas\TelaDeGestao as T;
use App\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Inertia\Response;
use Modules\Clinica\Entities\Consulta;
use Modules\Clinica\Services\AgendaDaClinica;
use Modules\Clinica\Services\CentralDeMarcacao;
use Modules\Clinica\Services\ConveniosDaClinica;
use Modules\Clinica\Services\DesfechoDaConsulta;
use Modules\Clinica\Services\MateriaisDaClinica;
use Modules\Clinica\Services\PainelDaClinica;
use Modules\Clinica\Services\PedidosDoTitular;
use Modules\Clinica\Services\RepassesDaClinica;
use Modules\Clinica\Services\SatisfacaoDaClinica;

/**
 * Gestão da clínica: números, atendimentos do dia, dinheiro, convênios, fila, material, cadastros e
 * pedidos do titular. Nenhuma destas telas mostra texto de prontuário. Quem grava é o
 * {@see GestaoAcoesController}; aqui só se lê.
 */
class GestaoController extends Controller
{
    public const PERMISSAO = 'clinica.gestao';

    public function __construct(private readonly FuncoesDaEmpresa $funcoes) {}

    /** Gestão: o responsável técnico e o nível Gestor. */
    public static function gere(User $u): bool
    {
        return $u->can(self::PERMISSAO) || $u->can('clinica.equipe');
    }

    public function painel(Request $r, PainelDaClinica $painel, SatisfacaoDaClinica $sat): Response
    {
        [$biz] = $this->exigir($r, 'gestao');
        [$de, $ate] = $this->periodo($r);
        $n = $painel->resumo($biz, $de, $ate);
        $tela = $this->tela($r, 'Gestão da clínica', '/clinica/gestao', 'Só números e agenda. Nenhum texto de prontuário aparece aqui.')
            ->filtros([T::campo('de', 'De', 'data'), T::campo('ate', 'Até', 'data')], ['de' => $de->toDateString(), 'ate' => $ate->toDateString()])
            ->numeros([
                ['rotulo' => 'Atendimentos', 'valor' => $n['atendidas'], 'formato' => 'numero'],
                ['rotulo' => 'Faltas', 'valor' => $n['taxa_falta'], 'formato' => 'percentual', 'dica' => $n['faltas'].' no período'],
                ['rotulo' => 'Ocupação da agenda', 'valor' => $n['ocupacao'], 'formato' => 'percentual', 'dica' => $n['ocupacao'] === null ? 'Cadastre o horário da equipe para ver' : 'do horário de trabalho cadastrado'],
                ['rotulo' => 'Pacientes ativos', 'valor' => $n['ativos'], 'formato' => 'numero', 'dica' => 'atendidos nos últimos 60 dias'],
                ['rotulo' => 'Pacientes novos', 'valor' => $n['novos'], 'formato' => 'numero'],
                ['rotulo' => 'Pararam de vir', 'valor' => $n['abandono'], 'formato' => 'numero'],
            ]);
        if ($this->funcoes->ligada($biz, 'clinica', 'unidades')) {
            $tela->tabela('unidades', 'Por unidade', ['nome' => 'Unidade', 'atendidas' => ['Atendimentos', 'numero'], 'taxa_falta' => ['Faltas', 'percentual'], 'ocupacao' => ['Ocupação', 'percentual'],
                'ativos' => ['Ativos', 'numero'], 'novos' => ['Novos', 'numero'], 'abandono' => ['Pararam de vir', 'numero']], $painel->porUnidade($biz, $de, $ate), 'Nenhuma unidade cadastrada.');
        }
        if ($this->funcoes->ligada($biz, 'clinica', 'satisfacao')) {
            $s = $sat->resultado($biz, $de, $ate);
            $tela->numeros([['rotulo' => 'Respostas', 'valor' => $s['respostas'], 'formato' => 'numero'], ['rotulo' => 'Nota média', 'valor' => $s['media'], 'formato' => 'numero'],
                ['rotulo' => 'NPS', 'valor' => $s['nps'], 'formato' => 'numero', 'dica' => 'quem deu 9 ou 10, menos quem deu até 6']], 'Satisfação')
                ->tabela('comentarios', 'Comentários', ['nota' => ['Nota', 'numero'], 'texto' => 'Comentário', 'quando' => ['Dia', 'data']], array_map(fn ($c, $i) => ['id' => $i] + $c, $s['comentarios'], array_keys($s['comentarios'])), 'Nenhum comentário no período.');
        }

        return $tela->resposta();
    }

    /** Atendimentos do dia: encerrar, receber, guia, vídeo e pesquisa. */
    public function dia(Request $r, AgendaDaClinica $agenda, DesfechoDaConsulta $desfecho, PainelDaClinica $painel): Response
    {
        [$biz, $user] = $this->exigir($r, 'agenda');
        $dia = $this->data($r->query('dia'), now());
        $unidade = $this->numero($r->query('unidade'));
        $linhas = DB::table('clinica_consultas as c')->join('contacts as p', 'p.id', '=', 'c.contact_id')->leftJoin('users as u', 'u.id', '=', 'c.profissional_user_id')
            ->leftJoin('clinica_servicos as s', 's.id', '=', 'c.servico_id')->leftJoin('clinica_salas as l', 'l.id', '=', 'c.sala_id')->leftJoin('clinica_convenios as v', 'v.id', '=', 'c.convenio_id')
            ->leftJoin('clinica_guias as g', 'g.consulta_id', '=', 'c.id')
            ->where('c.business_id', $biz)->whereBetween('c.inicio', [$dia->copy()->startOfDay(), $dia->copy()->endOfDay()])->when($unidade, fn ($q) => $q->where('c.unidade_id', $unidade))
            ->orderBy('c.inicio')->get(['c.id', 'c.inicio', 'c.situacao', 'c.serie', 'c.contact_id', 'c.convenio_id', 'p.name', 'u.first_name', 'u.last_name', 's.nome as servico', 'l.nome as sala', 'v.nome as convenio', 'g.numero as guia', 'g.autorizacao', 'g.id as guia_id']);
        $cobrancas = $user->can('clinica.financeiro') && $this->funcoes->ligada($biz, 'clinica', 'financeiro') ? $desfecho->cobrancas($biz, $linhas->pluck('id')->map(fn ($i) => (int) $i)->all()) : [];
        $alertas = $painel->alertas($biz, $linhas->pluck('contact_id')->map(fn ($i) => (int) $i)->unique()->values()->all());
        $f = fn (string $x) => $this->funcoes->ligada($biz, 'clinica', $x);
        $on = array_combine($t = ['faltas', 'financeiro', 'convenios', 'teleconsulta', 'satisfacao', 'espera', 'series'], array_map($f, $t));
        // Vaga já aceita por alguém da lista de espera não se oferece de novo.
        $aceitas = $on['espera'] ? DB::table('clinica_ofertas')->where('business_id', $biz)->whereIn('consulta_id', $linhas->pluck('id'))->where('situacao', 'aceita')->pluck('consulta_id')->flip()->all() : [];
        $saida = $linhas->map(function ($c) use ($cobrancas, $alertas, $on, $user, $aceitas) {
            $a = [];
            $pagar = $cobrancas[$c->id] ?? null;
            if ($c->situacao === Consulta::MARCADA) {
                $a = array_merge(['atender', 'remarcar', 'cancelar'], $on['faltas'] ? ['faltar'] : [], $on['teleconsulta'] ? ['video'] : [], $on['series'] && $c->serie !== null ? ['cancelar-serie'] : [],
                    $on['convenios'] && $c->convenio_id !== null ? [$c->guia_id === null ? 'guia' : 'autorizar'] : []);
            } elseif (in_array($c->situacao, [Consulta::ATENDIDA, Consulta::FALTOU], true)) {
                $a = array_merge(['desfazer'], $on['satisfacao'] && $c->situacao === Consulta::ATENDIDA ? ['pesquisa'] : []);
            } elseif ($on['espera'] && ! isset($aceitas[$c->id]) && Carbon::parse($c->inicio)->isFuture()) {
                $a = ['oferecer'];
            }
            if ($pagar !== null && $pagar['aberto'] > 0 && $user->can('clinica.financeiro')) {
                $a[] = 'receber';
            }
            $al = $alertas[(int) $c->contact_id] ?? null;

            return ['id' => (int) $c->id, 'hora' => Carbon::parse($c->inicio)->format('H:i'), 'paciente' => ['texto' => $c->name, 'href' => null],
                'aviso' => $al === null ? null : T::selo(implode(' · ', array_filter([$al['faltas'] > 0 ? $al['faltas'].' faltas em 90 dias' : null, $al['deve'] > 0 ? 'tem conta vencida' : null])), 'warning'),
                'quem' => $c->first_name !== null ? trim($c->first_name.' '.$c->last_name) : 'A definir', 'servico' => trim(($c->servico ?? '—').($c->sala ? ' · '.$c->sala : '')),
                'pagamento' => $c->convenio !== null ? $c->convenio.($c->guia ? ' · guia '.$c->guia : ' · sem guia') : ($pagar === null ? '—' : ($pagar['aberto'] > 0 ? 'a receber' : 'pago')),
                'valor' => $pagar['aberto'] ?? null, 'situacao' => self::situacao((string) $c->situacao), '_acoes' => $a];
        })->all();
        $u = '/clinica/gestao/consultas/{id}/';

        $tela = $this->tela($r, 'Atendimentos do dia', '/clinica/gestao/dia')
            ->filtros(array_merge([T::campo('dia', 'Dia', 'data')], $this->funcoes->ligada($biz, 'clinica', 'unidades') ? [T::campo('unidade', 'Unidade', 'opcao', false, T::opcoes(['' => 'Todas'] + $this->lista($biz, 'clinica_unidades')))] : []),
                ['dia' => $dia->toDateString(), 'unidade' => (string) ($unidade ?? '')])
            ->tabela('dia', $dia->format('d/m/Y'), ['hora' => 'Hora', 'paciente' => 'Paciente', 'aviso' => ['Aviso', 'selo'], 'quem' => 'Quem atende', 'servico' => 'Serviço', 'pagamento' => 'Pagamento', 'valor' => ['Falta receber', 'moeda'], 'situacao' => ['Situação', 'selo']],
                $saida, 'Nenhuma consulta neste dia.', ['novo' => T::fazer('marcar', 'Marcar consulta', '/clinica/gestao/consultas', $this->camposDaConsulta($biz, $dia, $on['series'])), 'acoes' => [
                    T::fazer('atender', 'Atendida', $u.'atender', [], ['confirmar' => 'Marcar como atendida?']),
                    T::fazer('faltar', 'Faltou', $u.'faltar', [T::campo('avisou', 'O paciente avisou', 'sim_nao'), T::campo('horas_antes', 'Quantas horas antes', 'inteiro', false, ['ajuda' => 'Aviso com menos de '.$this->funcoes->ajuste($biz, 'clinica', 'faltas', 'horas_aviso').' horas conta como falta sem aviso.'])]),
                    T::fazer('remarcar', 'Remarcar', $u.'remarcar', [T::campo('dia', 'Novo dia', 'data', true, ['padrao' => $dia->toDateString()]), T::campo('hora', 'Nova hora', 'hora', true), T::campo('motivo', 'Motivo')]),
                    T::fazer('cancelar', 'Cancelar', $u.'cancelar', array_merge([T::campo('motivo', 'Motivo')], $on['faltas'] ? [T::campo('pediu', 'Quem cancelou', 'opcao', true, ['padrao' => 'clinica', 'ajuda' => 'Se foi o paciente, em cima da hora, vale a regra de falta.'] + T::opcoes(['clinica' => 'A clínica', 'paciente' => 'O paciente']))] : []), ['perigo' => true]),
                    T::fazer('receber', 'Receber', $u.'receber', [T::campo('valor', 'Valor recebido', 'moeda', true), T::campo('meio', 'Forma de pagamento', 'opcao', true, ['padrao' => 'pix'] + T::opcoes(self::MEIOS))]),
                    T::fazer('guia', 'Abrir guia', $u.'guia', [T::campo('carteira', 'Número da carteira', 'texto', true), T::campo('autorizacao', 'Número da autorização', 'texto', false, ['ajuda' => 'Se ainda não tem, deixe em branco e preencha depois.'])]),
                    T::fazer('autorizar', 'Autorização', $u.'autorizar', [T::campo('autorizacao', 'Número da autorização', 'texto', true)]),
                    T::fazer('video', 'Consulta por vídeo', $u.'video', [T::campo('sala_url', 'Endereço da sala de vídeo', 'texto', true, ['ajuda' => 'O link do serviço de vídeo que a clínica já usa. O paciente só chega nele depois de aceitar o termo.'])]),
                    T::fazer('pesquisa', 'Pesquisa', $u.'pesquisa', [], ['confirmar' => 'Preparar o link da pesquisa? Você envia ao paciente.']),
                    T::fazer('oferecer', 'Oferecer a vaga', $u.'oferecer', [T::campo('quantos', 'Quantas pessoas chamar', 'inteiro', true, ['padrao' => 1])]),
                    T::fazer('cancelar-serie', 'Cancelar daqui em diante', $u.'cancelar-serie', [T::campo('motivo', 'Motivo', 'texto', true)], ['perigo' => true]),
                    T::fazer('desfazer', 'Desfazer', $u.'desfazer', [], ['confirmar' => 'A consulta volta para "marcada" e a cobrança dela é cancelada.']),
                ]]);

        return $tela->resposta();
    }

    public function dinheiro(Request $r, RepassesDaClinica $rep): Response
    {
        [$biz, $user] = $this->exigir($r, 'financeiro');
        [$de, $ate] = $this->periodo($r);
        $gere = self::gere($user);
        $f = $rep->fechamentoDoDia($biz, $ate);
        $tela = $this->tela($r, 'Dinheiro da clínica', '/clinica/gestao/dinheiro')
            ->filtros([T::campo('de', 'De', 'data'), T::campo('ate', 'Até', 'data')], ['de' => $de->toDateString(), 'ate' => $ate->toDateString()])
            ->tabela('fechamento', 'Fechamento de '.$ate->format('d/m/Y'), ['profissional' => 'Profissional', 'meio' => 'Forma de pagamento', 'consultas' => ['Consultas', 'numero'], 'valor' => ['Recebido', 'moeda']],
                array_map(fn ($l, $i) => ['id' => $i, 'meio' => self::MEIOS[$l['meio']] ?? $l['meio']] + $l, $f['linhas'], array_keys($f['linhas'])), 'Nada recebido neste dia.', ['ajuda' => 'Lido das baixas do Financeiro.'])
            ->numeros([['rotulo' => 'Total do dia', 'valor' => $f['total'], 'formato' => 'moeda']]);
        if ($gere && $this->funcoes->ligada($biz, 'clinica', 'repasse')) {
            $linhas = $rep->doPeriodo($biz, $de, $ate);
            $equipe = $this->equipe($biz);
            $tela->tabela('repasses', 'Repasse ao profissional', ['profissional' => 'Profissional', 'paciente' => 'Paciente', 'inicio' => ['Consulta', 'data_hora'], 'base' => ['Recebido', 'moeda'], 'regra' => 'Regra', 'valor' => ['Repasse', 'moeda'], 'diferenca' => ['Acerto', 'moeda'], 'situacao' => 'Situação'],
                array_map(fn ($l) => $l + ['_acoes' => $l['situacao'] === 'a conferir' ? ['conferir'] : []], $linhas), 'Nenhum repasse no período.', [
                    'acoes' => [T::fazer('conferir', 'Conferi', '/clinica/gestao/repasses/{id}/conferir')],
                    'novo' => T::fazer('pagar', 'Marcar como pago', '/clinica/gestao/repasses/pagar', [T::campo('user_id', 'Profissional', 'opcao', true, T::opcoes($equipe)), T::campo('de', 'De', 'data', true, ['padrao' => $de->toDateString()]), T::campo('ate', 'Até', 'data', true, ['padrao' => $ate->toDateString()])],
                        ['confirmar' => 'Só entra o que já foi conferido. O sistema registra o pagamento; a transferência é sua.']),
                    'baixar' => ['rotulo' => 'Baixar planilha', 'href' => '/clinica/gestao/repasses.csv?de='.$de->toDateString().'&ate='.$ate->toDateString()]]
                    // Sem a conta a receber, a consulta particular não tem onde ser recebida, e o repasse dela nunca aparece.
                    + ($this->funcoes->ligada($biz, 'clinica', 'financeiro') ? [] : ['ajuda' => 'A consulta particular só entra aqui com a função "Consulta atendida vira conta a receber" ligada, em Funções.']))
                ->tabela('regras', 'Regras de repasse', ['quem' => 'Profissional', 'servico' => 'Serviço', 'regra' => 'Regra'], DB::table('clinica_repasse_regras as x')->join('users as u', 'u.id', '=', 'x.user_id')->leftJoin('clinica_servicos as s', 's.id', '=', 'x.servico_id')
                    ->where('x.business_id', $biz)->orderBy('u.first_name')->get(['x.id', 'u.first_name', 'u.last_name', 's.nome', 'x.tipo', 'x.valor'])
                    ->map(fn ($x) => ['id' => (int) $x->id, 'quem' => trim($x->first_name.' '.$x->last_name), 'servico' => $x->nome ?? 'Todos', 'regra' => $x->tipo === 'percentual' ? number_format((float) $x->valor, 2, ',', '.').'% do recebido' : number_format((float) $x->valor, 2, ',', '.').' por consulta'])->all(),
                    'Nenhuma regra. Sem regra não há repasse.', ['novo' => T::fazer('regra', 'Nova regra', '/clinica/gestao/repasses/regras', [T::campo('user_id', 'Profissional', 'opcao', true, T::opcoes($equipe)),
                        T::campo('servico_id', 'Serviço', 'opcao', false, T::opcoes(['' => 'Todos'] + $this->lista($biz, 'clinica_servicos'))), T::campo('tipo', 'Tipo', 'opcao', true, ['padrao' => 'percentual'] + T::opcoes(['percentual' => 'Porcentagem do recebido', 'valor' => 'Valor por consulta'])), T::campo('valor', 'Porcentagem ou valor', 'moeda', true)])]);
        }

        return $tela->resposta();
    }

    public function convenios(Request $r, ConveniosDaClinica $conv): Response
    {
        [$biz] = $this->exigir($r, 'financeiro', 'convenios');
        $lista = $this->lista($biz, 'clinica_convenios');
        $guias = DB::table('clinica_guias as g')->join('clinica_convenios as v', 'v.id', '=', 'g.convenio_id')->join('clinica_consultas as c', 'c.id', '=', 'g.consulta_id')->join('contacts as p', 'p.id', '=', 'c.contact_id')
            ->where('g.business_id', $biz)->when(is_string($s = $r->query('situacao')) && $s !== '', fn ($q) => $q->where('g.situacao', $s))->orderByDesc('g.id')
            ->paginate(50, ['g.id', 'g.numero', 'v.nome', 'p.name', 'c.inicio', 'g.valor', 'g.valor_pago', 'g.valor_glosado', 'g.glosa_motivo', 'g.situacao', 'g.lote_id'], 'guias');

        return $this->tela($r, 'Convênios', '/clinica/gestao/convenios', 'O envio do arquivo à operadora continua sendo seu.')
            ->tabela('lotes', 'Lotes', ['convenio' => 'Convênio', 'numero' => ['Lote', 'numero'], 'enviado_em' => ['Fechado em', 'data'], 'guias' => ['Guias', 'numero'], 'enviado' => ['Enviado', 'moeda'], 'liberado' => ['Liberado', 'moeda'], 'glosado' => ['Glosado', 'moeda'], 'recuperado' => ['Recuperado', 'moeda'], 'no_caixa' => ['Já no caixa', 'moeda'], 'situacao' => 'Situação'],
                array_map(fn ($l) => $l + ['_acoes' => array_merge(['xml'], match ($l['situacao']) {
                    'esperando retorno' => ['retorno'], 'liberado, falta cair' => ['receber-lote'], default => [],
                })], $conv->conciliacao($biz)), 'Nenhum lote fechado.', [
                    'novo' => T::fazer('lote', 'Fechar lote', '/clinica/gestao/convenios/lotes', [T::campo('convenio_id', 'Convênio', 'opcao', true, T::opcoes($lista))], ['confirmar' => 'Entram as guias atendidas que ainda não foram, até 100 por lote.']),
                    'acoes' => [
                        T::fazer('xml', 'Baixar arquivo', '/clinica/gestao/convenios/lotes/{id}/arquivo', [], ['metodo' => 'baixar']),
                        T::fazer('retorno', 'Lançar retorno', '/clinica/gestao/convenios/lotes/{id}/retorno', [T::campo('linhas', 'Uma guia por linha', 'texto_longo', true, ['ajuda' => 'Número da guia; valor pago; código da glosa; motivo. Exemplo: 12; 80,00; 1801; procedimento inválido'])]),
                        T::fazer('receber-lote', 'Caiu na conta', '/clinica/gestao/convenios/lotes/{id}/receber', [], ['confirmar' => 'Baixa a conta deste lote no Financeiro e calcula o repasse das guias pagas.']),
                    ]])
            ->filtros([T::campo('situacao', 'Guias', 'opcao', false, T::opcoes(['' => 'Todas', 'aberta' => 'Abertas', 'autorizada' => 'Autorizadas', 'enviada' => 'Enviadas', 'paga' => 'Pagas', 'glosada' => 'Glosadas', 'recurso' => 'Em recurso', 'perdida' => 'Perdidas']))], ['situacao' => (string) $r->query('situacao', '')])
            ->tabela('guias', 'Guias', ['numero' => ['Guia', 'numero'], 'convenio' => 'Convênio', 'paciente' => 'Paciente', 'dia' => ['Atendimento', 'data'], 'valor' => ['Valor', 'moeda'], 'pago' => ['Pago', 'moeda'], 'glosado' => ['Glosado', 'moeda'], 'motivo' => 'Motivo da glosa', 'situacao' => 'Situação'],
                collect($guias->items())->map(fn ($g) => ['id' => (int) $g->id, 'numero' => (int) $g->numero, 'convenio' => $g->nome, 'paciente' => $g->name, 'dia' => substr((string) $g->inicio, 0, 10), 'valor' => (float) $g->valor, 'pago' => $g->valor_pago === null ? null : (float) $g->valor_pago,
                    'glosado' => $g->valor_glosado === null ? null : (float) $g->valor_glosado, 'motivo' => $g->glosa_motivo, 'situacao' => $g->situacao, '_acoes' => ['glosada' => ['recorrer'], 'recurso' => ['resposta']][$g->situacao] ?? []])->all(), 'Nenhuma guia.', [
                        'paginacao' => T::paginacao($guias), 'acoes' => [
                            T::fazer('recorrer', 'Recorrer', '/clinica/gestao/convenios/guias/{id}/recurso', [T::campo('texto', 'Por que a glosa não procede', 'texto_longo', true)]),
                            T::fazer('resposta', 'Resposta do recurso', '/clinica/gestao/convenios/guias/{id}/resposta', [T::campo('aceito', 'Valor que o convênio aceitou', 'moeda', true, ['ajuda' => 'Zero encerra como perda.'])]),
                        ]])
            ->tabela('convenios', 'Convênios cadastrados', ['nome' => 'Convênio', 'registro_ans' => 'Registro ANS', 'codigo_prestador' => 'Código da clínica', 'prazo' => ['Prazo em dias', 'numero']],
                DB::table('clinica_convenios')->where('business_id', $biz)->orderBy('nome')->get()->map(fn ($c) => ['id' => (int) $c->id, 'nome' => $c->nome, 'registro_ans' => $c->registro_ans, 'codigo_prestador' => $c->codigo_prestador, 'prazo' => (int) $c->prazo_pagamento_dias, '_acoes' => ['preco']])->all(), 'Nenhum convênio.', [
                    'novo' => T::fazer('convenio', 'Novo convênio', '/clinica/gestao/convenios', [T::campo('nome', 'Nome', 'texto', true), T::campo('registro_ans', 'Registro na ANS', 'texto', true, ['ajuda' => '6 números, na carteirinha.']), T::campo('codigo_prestador', 'Código da clínica no convênio', 'texto', true),
                        T::campo('cnes', 'CNES', 'texto'), T::campo('prazo_pagamento_dias', 'Prazo para pagar, em dias', 'inteiro', true, ['padrao' => 30]), T::campo('exige_autorizacao', 'Pede autorização antes', 'sim_nao', false, ['padrao' => true])]),
                    'acoes' => [T::fazer('preco', 'Preço de um serviço', '/clinica/gestao/convenios/{id}/precos', [T::campo('servico_id', 'Serviço', 'opcao', true, T::opcoes($this->lista($biz, 'clinica_servicos'))), T::campo('codigo_tuss', 'Código TUSS', 'texto', true), T::campo('valor', 'Valor da tabela', 'moeda', true)])]])
            ->tabela('precos', 'Tabela de preços', ['convenio' => 'Convênio', 'servico' => 'Serviço', 'codigo' => 'TUSS', 'valor' => ['Valor', 'moeda']], DB::table('clinica_convenio_precos as x')->join('clinica_convenios as v', 'v.id', '=', 'x.convenio_id')->join('clinica_servicos as s', 's.id', '=', 'x.servico_id')
                ->where('x.business_id', $biz)->orderBy('v.nome')->orderBy('s.nome')->get(['x.id', 'v.nome as c', 's.nome as s', 'x.codigo_tuss', 'x.valor'])->map(fn ($x) => ['id' => (int) $x->id, 'convenio' => $x->c, 'servico' => $x->s, 'codigo' => $x->codigo_tuss, 'valor' => (float) $x->valor])->all(), 'Nenhum preço.')
            ->resposta();
    }

    /** Fila de marcação, lista de espera e quem parou de vir. */
    public function fila(Request $r, CentralDeMarcacao $central, PainelDaClinica $painel): Response
    {
        [$biz, $user] = $this->exigir($r, 'agenda');
        $tela = $this->tela($r, 'Fila e retorno', '/clinica/gestao/fila');
        $vazia = true;
        if ($this->funcoes->ligada($biz, 'clinica', 'marcacoes')) {
            $vazia = false;
            $t = $central->tempos($biz, now()->subDays(6), now());
            $abertos = DB::table('clinica_marcacoes as m')->leftJoin('users as u', 'u.id', '=', 'm.assumido_por')->where('m.business_id', $biz)->whereNull('m.resolvido_em')->orderByRaw('m.assumido_em is null')->orderBy('m.pedido_em')->limit(100)
                ->get(['m.id', 'm.nome', 'm.celular', 'm.canal', 'm.pedido_em', 'm.assumido_por', 'u.first_name']);
            $tela->numeros([['rotulo' => 'Na fila', 'valor' => $t['fila'], 'formato' => 'numero'], ['rotulo' => 'Quem espera há mais tempo', 'valor' => $t['espera_agora_min'].' min'],
                ['rotulo' => 'Resposta média em 7 dias', 'valor' => $t['resposta_media_min'] === null ? '—' : $t['resposta_media_min'].' min'], ['rotulo' => 'Viraram consulta', 'valor' => $t['conversao'], 'formato' => 'percentual']], 'Central de marcação')
                ->tabela('marcacoes', 'Pedidos de consulta', ['nome' => 'Nome', 'celular' => 'Celular', 'canal' => 'Por onde', 'pedido_em' => ['Pediu em', 'data_hora'], 'com' => 'Com quem está'],
                    $abertos->map(fn ($m) => ['id' => (int) $m->id, 'nome' => $m->nome, 'celular' => $m->celular, 'canal' => CentralDeMarcacao::CANAIS[$m->canal], 'pedido_em' => (string) $m->pedido_em, 'com' => $m->first_name ?? 'ninguém',
                        '_acoes' => (int) $m->assumido_por === (int) $user->id ? ['marcar-fila', 'encerrar'] : []])->all(), 'Ninguém esperando.', [
                            'novo' => T::fazer('entrar-fila', 'Novo pedido', '/clinica/gestao/marcacoes', [T::campo('nome', 'Nome', 'texto', true), T::campo('celular', 'Celular'), T::campo('canal', 'Por onde pediu', 'opcao', true, ['padrao' => 'telefone'] + T::opcoes(CentralDeMarcacao::CANAIS))]),
                            'acoes' => [T::fazer('marcar-fila', 'Marcar', '/clinica/gestao/marcacoes/{id}/marcar', $this->camposDaConsulta($biz, now(), false, false)), T::fazer('encerrar', 'Encerrar sem marcar', '/clinica/gestao/marcacoes/{id}/encerrar', [T::campo('resultado', 'Como terminou', 'opcao', true, T::opcoes(['desistiu' => 'Desistiu', 'sem_vaga' => 'Sem vaga']))])]])
                ->acao(T::fazer('proximo', 'Atender o próximo', '/clinica/gestao/marcacoes/proximo'));
        }
        if ($this->funcoes->ligada($biz, 'clinica', 'espera')) {
            $vazia = false;
            $tela->tabela('espera', 'Lista de espera', ['nome' => 'Paciente', 'quem' => 'Quem atende', 'turno' => 'Turno', 'desde' => ['Desde', 'data']], DB::table('clinica_espera as e')->join('contacts as c', 'c.id', '=', 'e.contact_id')->leftJoin('users as u', 'u.id', '=', 'e.user_id')
                ->where('e.business_id', $biz)->where('e.situacao', 'ativa')->orderBy('e.id')->limit(200)->get(['e.id', 'c.name', 'u.first_name', 'e.turno', 'e.created_at'])
                ->map(fn ($e) => ['id' => (int) $e->id, 'nome' => $e->name, 'quem' => $e->first_name ?? 'Qualquer um', 'turno' => self::TURNOS[$e->turno], 'desde' => substr((string) $e->created_at, 0, 10), '_acoes' => ['sair']])->all(), 'Ninguém na lista.', [
                    'ajuda' => 'Ao cancelar uma consulta, use "Oferecer a vaga" na tela do dia.',
                    'novo' => T::fazer('espera', 'Colocar na lista', '/clinica/gestao/espera', [T::campo('paciente_id', 'Paciente', 'busca', true, ['busca' => '/clinica/gestao/pacientes.json']), T::campo('user_id', 'Quem atende', 'opcao', false, T::opcoes(['' => 'Qualquer um'] + $this->equipe($biz))), T::campo('turno', 'Turno', 'opcao', true, ['padrao' => 'todos'] + T::opcoes(self::TURNOS))]),
                    'acoes' => [T::fazer('sair', 'Tirar da lista', '/clinica/gestao/espera/{id}/sair')]]);
        }
        if ($this->funcoes->ligada($biz, 'clinica', 'sumidos')) {
            $vazia = false;
            $clinica = (string) DB::table('business')->where('id', $biz)->value('name');
            $tela->tabela('sumidos', 'Pararam de vir', ['nome' => 'Paciente', 'ultima' => ['Última consulta', 'data'], 'vezes' => ['Atendimentos', 'numero'], 'mensagem' => 'Mensagem pronta'], $painel->sumidos($biz)->take(200)
                ->map(fn ($s) => ['id' => (int) $s->contact_id, 'nome' => $s->nome, 'ultima' => substr((string) $s->ultima, 0, 10), 'vezes' => (int) $s->vezes, 'mensagem' => $painel->mensagemParaSumido((string) $s->nome, $clinica)])->values()->all(),
                'Ninguém parou de vir.', ['ajuda' => 'O sistema não envia. Mande só a quem aceitou receber mensagem da clínica.']);
        }
        if ($vazia) {
            $tela->texto('Nada ligado aqui', 'Lista de espera, central de marcação e pacientes que sumiram se ligam em Funções.', false, self::gere($user) ? ['rotulo' => 'Abrir Funções', 'href' => '/clinica/gestao/funcoes'] : null);
        }

        return $tela->resposta();
    }

    public function materiais(Request $r, MateriaisDaClinica $mat): Response
    {
        [$biz] = $this->exigir($r, 'agenda', 'materiais');
        $lista = $this->lista($biz, 'clinica_materiais');

        return $this->tela($r, 'Material de atendimento', '/clinica/gestao/materiais', 'O uso baixa o lote que vence primeiro. Lote vencido ou bloqueado não é usado.')
            ->tabela('faltando', 'Abaixo do mínimo', ['material' => 'Material', 'saldo' => ['Tem', 'numero'], 'minimo' => ['Mínimo', 'numero']], array_map(fn ($m, $i) => ['id' => $i] + $m, $f = $mat->abaixoDoMinimo($biz), array_keys($f)), 'Nada abaixo do mínimo.')
            ->tabela('lotes', 'Lotes', ['material' => 'Material', 'lote' => 'Lote', 'validade' => ['Validade', 'data'], 'saldo' => ['Saldo', 'numero'], 'medida' => 'Medida', 'aviso' => ['Aviso', 'selo']],
                array_map(fn ($l) => ['aviso' => $l['aviso'] === null ? null : T::selo($l['aviso'], in_array($l['aviso'], MateriaisDaClinica::NAO_USA, true) ? 'danger' : 'warning'), '_acoes' => ['descartar']] + $l, $mat->lotes($biz)), 'Nenhum lote com saldo.', [
                    'novo' => T::fazer('entrada', 'Entrada', '/clinica/gestao/materiais/entrada', [T::campo('material_id', 'Material', 'opcao', true, T::opcoes($lista)), T::campo('lote', 'Lote', 'texto', true), T::campo('validade', 'Validade', 'data'), T::campo('quantidade', 'Quantidade', 'moeda', true)]),
                    'acoes' => [T::fazer('descartar', 'Descartar', '/clinica/gestao/materiais/lotes/{id}/descartar', [T::campo('quantidade', 'Quantidade', 'moeda', true), T::campo('motivo', 'Motivo', 'texto', true)], ['perigo' => true])]])
            ->tabela('receitas', 'O que cada serviço usa', ['servico' => 'Serviço', 'material' => 'Material', 'quantidade' => ['Quantidade', 'numero']], DB::table('clinica_servico_materiais as x')->join('clinica_servicos as s', 's.id', '=', 'x.servico_id')->join('clinica_materiais as m', 'm.id', '=', 'x.material_id')
                ->where('x.business_id', $biz)->orderBy('s.nome')->get(['x.id', 's.nome as s', 'm.nome as m', 'x.quantidade'])->map(fn ($x) => ['id' => (int) $x->id, 'servico' => $x->s, 'material' => $x->m, 'quantidade' => (float) $x->quantidade])->all(), 'Nenhum serviço com material.', [
                    'novo' => T::fazer('receita', 'Ligar material a serviço', '/clinica/gestao/materiais/receita', [T::campo('servico_id', 'Serviço', 'opcao', true, T::opcoes($this->lista($biz, 'clinica_servicos'))), T::campo('material_id', 'Material', 'opcao', true, T::opcoes($lista)), T::campo('quantidade', 'Quantidade por atendimento', 'moeda', true)])])
            ->acao(T::fazer('material', 'Novo material', '/clinica/gestao/materiais', [T::campo('nome', 'Nome', 'texto', true), T::campo('medida', 'Medida', 'texto', true, ['padrao' => 'un']), T::campo('minimo', 'Estoque mínimo', 'moeda')]))
            ->resposta();
    }

    public function cadastros(Request $r): Response
    {
        [$biz] = $this->exigir($r, 'gestao');
        $equipe = $this->equipe($biz);
        $unidades = $this->lista($biz, 'clinica_unidades');
        $uni = $this->funcoes->ligada($biz, 'clinica', 'unidades');
        $semana = ['Domingo', 'Segunda', 'Terça', 'Quarta', 'Quinta', 'Sexta', 'Sábado'];
        $tela = $this->tela($r, 'Cadastros da clínica', '/clinica/gestao/cadastros')
            ->tabela('servicos', 'Serviços', ['nome' => 'Serviço', 'duracao_min' => ['Minutos', 'numero'], 'valor' => ['Valor particular', 'moeda']],
                DB::table('clinica_servicos')->where('business_id', $biz)->orderBy('nome')->get()->map(fn ($s) => ['id' => (int) $s->id, 'nome' => $s->nome, 'duracao_min' => (int) $s->duracao_min, 'valor' => (float) $s->valor, '_acoes' => ['servico-editar']])->all(), 'Nenhum serviço.', [
                    'novo' => T::fazer('servico', 'Novo serviço', '/clinica/gestao/servicos', $c = [T::campo('nome', 'Nome', 'texto', true), T::campo('duracao_min', 'Duração em minutos', 'inteiro', true, ['padrao' => 50]), T::campo('valor', 'Valor particular', 'moeda')]),
                    'acoes' => [T::fazer('servico-editar', 'Editar', '/clinica/gestao/servicos/{id}', $c, ['confirmar' => 'O novo valor vale para as próximas consultas atendidas.'])]])
            ->tabela('horarios', 'Horário da equipe', ['quem' => 'Pessoa', 'dia' => 'Dia', 'de' => 'Das', 'ate' => 'Até'], DB::table('clinica_horarios as h')->join('users as u', 'u.id', '=', 'h.user_id')->where('h.business_id', $biz)->orderBy('u.first_name')->orderBy('h.dia_semana')->orderBy('h.inicio')
                ->get(['h.id', 'u.first_name', 'u.last_name', 'h.dia_semana', 'h.inicio', 'h.fim'])->map(fn ($h) => ['id' => (int) $h->id, 'quem' => trim($h->first_name.' '.$h->last_name), 'dia' => $semana[$h->dia_semana], 'de' => substr($h->inicio, 0, 5), 'ate' => substr($h->fim, 0, 5)])->all(), 'Ninguém com horário cadastrado.', [
                    'novo' => T::fazer('horario', 'Definir horário', '/clinica/gestao/horarios', [T::campo('user_id', 'Pessoa', 'opcao', true, self::semEquipe($equipe) + T::opcoes($equipe)), T::campo('dias', 'Dias', 'varios', true, T::opcoes($semana)), T::campo('manha_de', 'Manhã, das', 'hora'), T::campo('manha_ate', 'até', 'hora'), T::campo('tarde_de', 'Tarde, das', 'hora'), T::campo('tarde_ate', 'até', 'hora')],
                        ['confirmar' => 'Troca o horário desta pessoa nos dias marcados.'])])
            ->tabela('bloqueios', 'Feriado, férias e intervalo', ['quem' => 'Quem', 'tipo' => 'Tipo', 'inicio' => ['De', 'data_hora'], 'fim' => ['Até', 'data_hora'], 'motivo' => 'Motivo'], DB::table('clinica_bloqueios as b')->leftJoin('users as u', 'u.id', '=', 'b.user_id')->where('b.business_id', $biz)->where('b.fim', '>=', now())->orderBy('b.inicio')
                ->get(['b.id', 'u.first_name', 'b.tipo', 'b.inicio', 'b.fim', 'b.motivo'])->map(fn ($b) => ['id' => (int) $b->id, 'quem' => $b->first_name ?? 'A clínica toda', 'tipo' => ['ferias' => 'férias'][$b->tipo] ?? $b->tipo, 'inicio' => $b->inicio, 'fim' => $b->fim, 'motivo' => $b->motivo, '_acoes' => ['desbloquear']])->all(), 'Nenhum bloqueio à frente.', [
                    'novo' => T::fazer('bloqueio', 'Bloquear', '/clinica/gestao/bloqueios', [T::campo('user_id', 'Quem', 'opcao', false, T::opcoes(['' => 'A clínica toda'] + $equipe)), T::campo('tipo', 'Tipo', 'opcao', true, ['padrao' => 'feriado'] + T::opcoes(['feriado' => 'Feriado', 'ferias' => 'Férias', 'intervalo' => 'Intervalo', 'outro' => 'Outro'])),
                        T::campo('inicio', 'De', 'data_hora', true), T::campo('fim', 'Até', 'data_hora', true), T::campo('motivo', 'Motivo')]), 'acoes' => [T::fazer('desbloquear', 'Tirar', '/clinica/gestao/bloqueios/{id}/tirar', [], ['confirmar' => 'Este horário volta a aceitar consulta.'])]]);
        $tela->formulario('Trazer pacientes de outro sistema', T::fazer('importar', 'Enviar arquivo', '/clinica/gestao/pacientes/importar', [T::campo('arquivo', 'Planilha CSV', 'arquivo', true, ['aceita' => '.csv,.txt']), T::campo('confirmar', 'Gravar de verdade', 'sim_nao', false, ['ajuda' => 'Desligado, só mostra a prévia.'])]),
            'A primeira linha tem os nomes das colunas: nome, celular, nascimento, cpf, email. Para trazer o histórico, use também data do atendimento, evolução, profissional e conselho, uma linha por atendimento. O que já existe não entra de novo.');
        if ($uni) {
            $tela->tabela('unidades', 'Unidades', ['nome' => 'Unidade', 'endereco' => 'Endereço'], DB::table('clinica_unidades')->where('business_id', $biz)->orderBy('nome')->get(['id', 'nome', 'endereco'])->map(fn ($x) => (array) $x)->all(), 'Nenhuma unidade.', ['novo' => T::fazer('unidade', 'Nova unidade', '/clinica/gestao/unidades', [T::campo('nome', 'Nome', 'texto', true), T::campo('endereco', 'Endereço')])]);
        }
        if ($this->funcoes->ligada($biz, 'clinica', 'salas')) {
            $tela->tabela('salas', 'Salas e equipamentos', ['nome' => 'Sala', 'unidade' => 'Unidade'], DB::table('clinica_salas as s')->leftJoin('clinica_unidades as u', 'u.id', '=', 's.unidade_id')->where('s.business_id', $biz)->orderBy('s.nome')->get(['s.id', 's.nome', 'u.nome as unidade'])->map(fn ($x) => (array) $x)->all(), 'Nenhuma sala.', [
                'novo' => T::fazer('sala', 'Nova sala', '/clinica/gestao/salas', array_merge([T::campo('nome', 'Nome', 'texto', true)], $uni ? [T::campo('unidade_id', 'Unidade', 'opcao', false, T::opcoes(['' => 'Sem unidade'] + $unidades))] : []))]);
        }
        if ($this->funcoes->ligada($biz, 'clinica', 'responsavel')) {
            $tela->tabela('responsaveis', 'Responsáveis de menores e dependentes', ['paciente' => 'Paciente', 'nome' => 'Responsável', 'parentesco' => 'Parentesco', 'celular' => 'Celular'], DB::table('clinica_responsaveis as x')->join('contacts as c', 'c.id', '=', 'x.contact_id')->where('x.business_id', $biz)->whereNull('x.encerrado_em')->orderBy('c.name')->limit(300)
                ->get(['x.id', 'c.name as paciente', 'x.nome', 'x.parentesco', 'x.celular'])->map(fn ($x) => (array) $x + ['_acoes' => ['resp-encerrar']])->all(), 'Nenhum responsável.', ['novo' => T::fazer('responsavel', 'Novo responsável', '/clinica/gestao/responsaveis', [T::campo('paciente_id', 'Paciente', 'busca', true, ['busca' => '/clinica/gestao/pacientes.json']), T::campo('nome', 'Nome do responsável', 'texto', true), T::campo('parentesco', 'Parentesco', 'texto', true), T::campo('celular', 'Celular')]),
                    'acoes' => [T::fazer('resp-encerrar', 'Encerrar', '/clinica/gestao/responsaveis/{id}/encerrar', [], ['confirmar' => 'O histórico fica guardado.'])]]);
        }
        if ($this->funcoes->ligada($biz, 'clinica', 'modelos')) {
            $tela->tabela('modelos', 'Modelos de texto', ['titulo' => 'Modelo', 'tipo' => 'Tipo', 'versao' => ['Versão', 'numero']], DB::table('clinica_modelos')->where('business_id', $biz)->where('ativo', true)->orderBy('titulo')->get()->map(fn ($m) => ['id' => (int) $m->id, 'titulo' => $m->titulo, 'tipo' => $m->tipo === 'anamnese' ? 'anamnese' : 'evolução', 'corpo' => $m->corpo, 'versao' => (int) $m->versao, '_acoes' => ['modelo-editar', 'modelo-tirar']])->all(), 'Nenhum modelo.', [
                'novo' => T::fazer('modelo', 'Novo modelo', '/clinica/gestao/modelos', $m = [T::campo('titulo', 'Título', 'texto', true), T::campo('tipo', 'Tipo', 'opcao', true, ['padrao' => 'evolucao'] + T::opcoes(['anamnese' => 'Anamnese', 'evolucao' => 'Evolução'])), T::campo('corpo', 'Texto', 'texto_longo', true)]),
                'acoes' => [T::fazer('modelo-editar', 'Editar', '/clinica/gestao/modelos/{id}', [$m[0], $m[2]], ['confirmar' => 'O que já foi escrito com este modelo não muda.']), T::fazer('modelo-tirar', 'Tirar', '/clinica/gestao/modelos/{id}/tirar', [], ['confirmar' => 'O modelo some da lista. Os registros ficam.'])]]);
        }

        return $tela->resposta();
    }

    public function privacidade(Request $r, PedidosDoTitular $pedidos): Response
    {
        [$biz] = $this->exigir($r, 'gestao');
        [$de, $ate] = $this->periodo($r);
        $a = $pedidos->acessos($biz, $de, $ate, $this->numero($r->query('paciente')), $this->numero($r->query('pessoa')));

        return $this->tela($r, 'Privacidade', '/clinica/gestao/privacidade', 'Pedidos do paciente sobre os dados dele e quem abriu cada prontuário.')
            ->tabela('pedidos', 'Pedidos do titular', ['paciente' => 'Paciente', 'tipo' => 'Pedido', 'pedido_em' => ['Pediu em', 'data'], 'prazo_em' => ['Responder até', 'data'], 'situacao' => ['Situação', 'selo']],
                array_map(fn ($p) => ['situacao' => T::selo($p['situacao'], ['atrasado' => 'danger', 'aberto' => 'warning', 'respondido no prazo' => 'success'][$p['situacao']] ?? 'neutral'), '_acoes' => in_array($p['situacao'], ['atrasado', 'aberto'], true) ? ['responder'] : []] + $p, $pedidos->lista($biz)), 'Nenhum pedido.', [
                    'ajuda' => 'A lei dá '.PedidosDoTitular::PRAZO_DIAS.' dias para a declaração completa (LGPD, art. 19).',
                    'novo' => T::fazer('pedido', 'Registrar pedido', '/clinica/gestao/privacidade/pedidos', [T::campo('paciente_id', 'Paciente', 'busca', true, ['busca' => '/clinica/gestao/pacientes.json']), T::campo('tipo', 'O que pediu', 'opcao', true, T::opcoes(PedidosDoTitular::TIPOS)), T::campo('pedido_em', 'Quando pediu', 'data', true, ['padrao' => now()->toDateString()]), T::campo('texto', 'Detalhe', 'texto_longo')]),
                    'acoes' => [T::fazer('responder', 'Responder', '/clinica/gestao/privacidade/pedidos/{id}', [T::campo('resposta', 'O que foi feito', 'texto_longo', true)])]])
            ->filtros([T::campo('de', 'De', 'data'), T::campo('ate', 'Até', 'data'), T::campo('pessoa', 'Quem abriu', 'opcao', false, T::opcoes(['' => 'Todos'] + $this->equipe($biz)))], ['de' => $de->toDateString(), 'ate' => $ate->toDateString(), 'pessoa' => (string) $r->query('pessoa', '')])
            ->tabela('acessos', 'Quem abriu prontuário', ['quando' => ['Quando', 'data_hora'], 'quem' => 'Quem', 'paciente' => 'Paciente', 'area' => 'Área', 'acao' => 'O que fez'],
                array_map(fn ($x) => ['id' => $x->origem.$x->id, 'area' => self::AREAS[$x->origem] ?? $x->origem, 'quando' => (string) $x->created_at, 'quem' => trim($x->first_name.' '.$x->last_name) ?: 'paciente', 'paciente' => $x->paciente, 'acao' => $x->acao], $a->items()), 'Nenhuma abertura no período.', ['paginacao' => T::paginacao($a)])
            ->resposta();
    }

    public function funcoes(Request $r): Response
    {
        [$biz] = $this->exigir($r, 'gestao');

        return T::funcoes($this->funcoes, $biz, 'clinica', '/clinica/gestao/funcoes', true)->abas($this->abas($r), '/clinica/gestao/funcoes')->resposta();
    }

    /** Busca do campo Paciente. @return JsonResponse lista de {valor, rotulo} */
    public function pacientes(Request $r): JsonResponse
    {
        [$biz] = $this->exigir($r, 'agenda');
        $q = trim((string) $r->query('q', ''));
        if (mb_strlen($q) < 2) {
            return response()->json([]);
        }

        $num = (string) preg_replace('/\D/', '', $q);
        $limpo = fn (string $c) => DB::raw("REPLACE(REPLACE(REPLACE(REPLACE(REPLACE({$c}, '.', ''), '-', ''), ' ', ''), '(', ''), ')', '')");

        return response()->json(DB::table('contacts')->where('business_id', $biz)->whereNull('deleted_at')->where('type', '!=', 'supplier')
            ->where(fn ($w) => $w->where('name', 'like', '%'.addcslashes($q, '%_\\').'%')
                ->when(strlen($num) >= 4, fn ($x) => $x->orWhere($limpo('mobile'), 'like', '%'.$num.'%')->orWhere($limpo('cpf_cnpj'), 'like', $num.'%')->orWhere($limpo('tax_number'), 'like', $num.'%')))
            ->orderBy('name')->limit(12)->get(['id', 'name', 'mobile'])
            ->map(fn ($p) => ['valor' => (string) $p->id, 'rotulo' => $p->name.($p->mobile ? ' · final '.substr(preg_replace('/\D/', '', $p->mobile), -4) : '')]));
    }

    public const MEIOS = ['dinheiro' => 'Dinheiro', 'pix' => 'Pix', 'cartao_debito' => 'Cartão de débito', 'cartao_credito' => 'Cartão de crédito', 'transferencia' => 'Transferência'];

    private const AREAS = ['clinica' => 'Clínica', 'fisio' => 'Fisioterapia', 'recepcao' => 'Recepção', 'nutricao' => 'Nutrição', 'terapia_ocupacional' => 'Terapia ocupacional', 'educacao_fisica' => 'Educação física',
        'servico_social' => 'Serviço social', 'medicina' => 'Medicina', 'psicologia' => 'Psicologia', 'linha_cuidado' => 'Linha de cuidado'];

    private const TURNOS = ['todos' => 'Qualquer turno', 'manha' => 'Manhã', 'tarde' => 'Tarde', 'noite' => 'Noite'];

    /** @return array{texto: string, tom: string} */
    private static function situacao(string $s): array
    {
        return ['marcada' => T::selo('Marcada', 'info'), 'atendida' => T::selo('Atendida', 'success'), 'faltou' => T::selo('Faltou', 'warning'), 'cancelada' => T::selo('Cancelada')][$s] ?? T::selo($s);
    }

    /** @return list<array<string, mixed>> */
    private function camposDaConsulta(int $biz, Carbon $dia, bool $serie, bool $paciente = true): array
    {
        $f = fn (string $x) => $this->funcoes->ligada($biz, 'clinica', $x);

        return array_values(array_filter([
            $paciente ? T::campo('paciente_id', 'Paciente', 'busca', true, ['busca' => '/clinica/gestao/pacientes.json']) : null,
            T::campo('servico_id', 'Serviço', 'opcao', false, T::opcoes(['' => 'Sem serviço'] + $this->lista($biz, 'clinica_servicos'))),
            T::campo('profissional_user_id', 'Quem atende', 'opcao', false, self::semEquipe($e = $this->equipe($biz)) + T::opcoes(['' => 'A definir'] + $e)),
            T::campo('dia', 'Dia', 'data', true, ['padrao' => $dia->toDateString()]), T::campo('hora', 'Hora', 'hora', true),
            $f('unidades') ? T::campo('unidade_id', 'Unidade', 'opcao', false, T::opcoes(['' => 'Sem unidade'] + $this->lista($biz, 'clinica_unidades'))) : null,
            $f('salas') ? T::campo('sala_id', 'Sala', 'opcao', false, T::opcoes(['' => 'Sem sala'] + $this->lista($biz, 'clinica_salas'))) : null,
            $f('convenios') ? T::campo('convenio_id', 'Convênio', 'opcao', false, T::opcoes(['' => 'Particular'] + $this->lista($biz, 'clinica_convenios'))) : null,
            $serie ? T::campo('sessoes', 'Quantas sessões', 'inteiro', false, ['padrao' => 1, 'ajuda' => 'Mais de uma marca no mesmo dia da semana e hora.']) : null,
            $serie ? T::campo('semanas', 'A cada quantas semanas', 'inteiro', false, ['padrao' => 1]) : null,
        ]));
    }

    /** @return array<int, string> */
    private function lista(int $biz, string $tabela): array
    {
        return DB::table($tabela)->where('business_id', $biz)->where(in_array($tabela, ['clinica_unidades', 'clinica_salas'], true) ? 'ativa' : 'ativo', true)
            ->when($tabela === 'clinica_materiais', fn ($q) => $q->where('tipo', MateriaisDaClinica::COMUM))->orderBy('nome')->pluck('nome', 'id')->all();
    }

    /** @return array<int, string> */
    private function equipe(int $biz): array
    {
        return collect(app(AgendaDaClinica::class)->profissionais($biz))->pluck('nome', 'id')->all();
    }

    /**
     * A lista sai da Equipe: vazia, a tela diz onde pôr as pessoas.
     *
     * @param  array<int, string>  $equipe
     * @return array{ajuda?: string}
     */
    private static function semEquipe(array $equipe): array
    {
        return $equipe === [] ? ['ajuda' => 'Ninguém na equipe ainda. Ponha quem atende em Clínica › Equipe.'] : [];
    }

    private function tela(Request $r, string $titulo, string $aba, string $descricao = ''): T
    {
        $t = T::nova($titulo, $descricao)->abas($this->abas($r), $aba);
        foreach ((array) $r->session()->get('clinica_textos', []) as $x) {
            $t->texto($x['titulo'], $x['texto'], true);
        }

        return $t;
    }

    /** @return list<array{0: string, 1: string}> só o que a pessoa pode abrir e está ligado */
    public function abas(Request $r): array
    {
        $u = $r->user();
        $biz = (int) $r->session()->get('user.business_id');
        $g = self::gere($u);
        $on = fn (string $f) => $this->funcoes->ligada($biz, 'clinica', $f);

        return array_values(array_filter([
            $g ? ['Números', '/clinica/gestao'] : null,
            $u->can('clinica.agenda') ? ['Dia', '/clinica/gestao/dia'] : null,
            $u->can('clinica.agenda') ? ['Fila e retorno', '/clinica/gestao/fila'] : null,
            $u->can('clinica.financeiro') && ! ContasDaPessoa::limitada($biz) ? ['Dinheiro', '/clinica/gestao/dinheiro'] : null,
            $u->can('clinica.financeiro') && $on('convenios') ? ['Convênios', '/clinica/gestao/convenios'] : null,
            $u->can('clinica.agenda') && $on('materiais') ? ['Material', '/clinica/gestao/materiais'] : null,
            $on('lote_recolhido') && ($u->can('clinica.lote.bloquear') || EstoqueClinicoController::vePacientes($u, $biz)) ? ['Lote recolhido', '/clinica/gestao/lotes'] : null,
            $u->can('clinica.controlados') && $on('controlados') ? ['Controlados', '/clinica/gestao/controlados'] : null,
            $u->can('clinica.vacinas') && $on('vacinas') ? ['Vacinas', '/clinica/gestao/vacinas'] : null,
            $g ? ['Cadastros', '/clinica/gestao/cadastros'] : null,
            $g ? ['Privacidade', '/clinica/gestao/privacidade'] : null,
            $g ? ['Funções', '/clinica/gestao/funcoes'] : null,
        ]));
    }

    /** @return array{0: int, 1: User} */
    private function exigir(Request $r, string $o, ?string $funcao = null): array
    {
        /** @var User $u */
        $u = $r->user();
        abort_unless($o === 'gestao' ? self::gere($u) : $u->can('clinica.'.$o), 403);
        $biz = (int) $r->session()->get('user.business_id');
        abort_if($funcao !== null && ! $this->funcoes->ligada($biz, 'clinica', $funcao), 404);

        return [$biz, $u];
    }

    /** @return array{0: Carbon, 1: Carbon} */
    private function periodo(Request $r): array
    {
        $ate = $this->data($r->query('ate'), now());
        $de = $this->data($r->query('de'), $ate->copy()->startOfMonth());

        return $de->gt($ate) || $de->diffInDays($ate) > 366 ? [$ate->copy()->startOfMonth(), $ate] : [$de, $ate];
    }

    private function data(mixed $v, Carbon $padrao): Carbon
    {
        return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1 && Carbon::hasFormat($v, 'Y-m-d') ? Carbon::parse($v) : $padrao->copy()->startOfDay();
    }

    private function numero(mixed $v): ?int
    {
        return is_numeric($v) && (int) $v > 0 ? (int) $v : null;
    }
}
