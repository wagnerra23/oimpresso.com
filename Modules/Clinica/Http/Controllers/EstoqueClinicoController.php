<?php

declare(strict_types=1);

namespace Modules\Clinica\Http\Controllers;

use App\Support\Telas\TelaDeGestao as T;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Inertia\Response;
use Modules\Clinica\Services\BloqueioDeLote;
use Modules\Clinica\Services\LancamentosPorLote;
use Modules\Clinica\Services\LivroDeControlados;
use Modules\Clinica\Services\MateriaisDaClinica;
use Modules\Clinica\Services\PedidosDoTitular;
use Modules\Clinica\Services\VacinasDaClinica;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Lote recolhido, livro de controlados, vacinas e temperatura: só leitura. Quem grava é o
 * {@see EstoqueClinicoAcoesController}. Toda lista com nome de paciente deixa registro de quem abriu.
 */
class EstoqueClinicoController extends Controller
{
    use AcessoAoEstoqueClinico;

    private const U = '/clinica/gestao/';

    private const BUSCA = ['busca' => '/clinica/gestao/pacientes.json'];

    public function lotes(Request $r, BloqueioDeLote $lotes): Response
    {
        $u = $this->pessoa($r);
        $biz = $this->empresa($r);
        $bloqueia = $u->can('clinica.lote.bloquear');
        $ve = self::vePacientes($u, $biz);
        abort_unless($bloqueia || $ve, 403);
        $this->exigirLigada($r, 'lote_recolhido');
        $termo = mb_substr(trim((string) (is_string($r->query('lote')) ? $r->query('lote') : '')), 0, 40);
        $linhas = array_map(fn (array $l) => [
            'id' => $l['id'], 'material' => $l['material'], 'lote' => $l['lote'], 'fabricante' => $l['fabricante'], 'validade' => $l['validade'], 'saldo' => $l['saldo'], 'medida' => $l['medida'], 'pacientes' => $l['pacientes'],
            'situacao' => $l['recolhido'] ? T::selo('recolhido', 'danger') : ($l['isolado'] ? T::selo('isolado', 'warning') : T::selo('liberado', 'success')),
            '_acoes' => array_values(array_filter([$ve ? 'pacientes' : null, $bloqueia ? ($l['recolhido'] ? 'liberar' : 'recolher') : null])),
        ], $lotes->buscar($biz, $termo));

        return $this->telaDaClinica($r, 'Lote recolhido', 'lotes', 'Digite o lote do aviso de recolhimento. O sistema bloqueia o saldo e mostra quem usou.')
            ->filtros([T::campo('lote', 'Lote')], ['lote' => $termo])
            ->tabela('lotes', $termo === '' ? 'Lotes recolhidos' : 'Lotes encontrados', ['material' => 'Material', 'lote' => 'Lote', 'fabricante' => 'Fabricante', 'validade' => ['Validade', 'data'], 'saldo' => ['Saldo', 'numero'], 'medida' => 'Medida', 'pacientes' => ['Pacientes', 'numero'], 'situacao' => ['Situação', 'selo']],
                $linhas, $termo === '' ? 'Nenhum lote recolhido.' : 'Nenhum lote com este número. Confira a embalagem e a nota: o lote pode ter sido digitado errado na entrada.', [
                    'ajuda' => 'Se o lote foi digitado errado na entrada, o paciente não aparece aqui. Confira a embalagem.',
                    'acoes' => [
                        T::fazer('pacientes', 'Ver pacientes', self::U.'lotes/{id}/pacientes', [], ['metodo' => 'abrir']),
                        T::fazer('recolher', 'Bloquear lote', self::U.'lotes/{id}/recolher', [T::campo('motivo', 'Motivo', 'texto', true, ['ajuda' => 'Exemplo: aviso do fabricante. Não escreva nome de paciente.'])], ['perigo' => true, 'confirmar' => 'O saldo fica bloqueado para novos usos.']),
                        T::fazer('liberar', 'Liberar lote', self::U.'lotes/{id}/liberar', [T::campo('motivo', 'Motivo', 'texto', true, ['ajuda' => 'Não escreva nome de paciente.'])], ['confirmar' => 'O lote volta a poder ser usado.']),
                    ]])
            ->resposta();
    }

    public function pacientesDoLote(Request $r, int $id, BloqueioDeLote $lotes): Response
    {
        [$biz, $u] = $this->entrarNosPacientes($r);
        $l = $this->lote($biz, $id);
        $pacientes = $lotes->pacientes($biz, $id);
        PedidosDoTitular::registrarLista($biz, array_column($pacientes, 'id'), (int) $u->id, 'abriu a lista de pacientes do lote '.$id);
        $c = $lotes->conta($biz, $id);
        $faltam = count(array_filter($pacientes, fn (array $p) => $p['avisado_em'] === null));

        return $this->telaDaClinica($r, 'Pacientes do lote '.$l->lote, 'lotes', $l->nome.'. Esta abertura fica registrada.')->voltar('Lotes', self::U.'lotes')
            ->numeros([['rotulo' => 'Entraram', 'valor' => $c['entrou'], 'formato' => 'numero'], ['rotulo' => 'Usados em pacientes', 'valor' => $c['usado'], 'formato' => 'numero'], ['rotulo' => 'Outras saídas', 'valor' => $c['outras'], 'formato' => 'numero'],
                ['rotulo' => $l->recolhido_em !== null || $l->isolado_em !== null ? 'Bloqueados' : 'No lote', 'valor' => $c['saldo'], 'formato' => 'numero'], ['rotulo' => 'Pacientes a avisar', 'valor' => $faltam, 'formato' => 'numero']])
            ->tabela('pacientes', 'Pacientes', ['nome' => 'Paciente', 'celular' => 'Celular', 'vezes' => ['Vezes', 'numero'], 'quantidade' => ['Usou', 'numero'], 'ultima' => ['Último uso', 'data'], 'aviso' => ['Aviso', 'selo']],
                array_map(fn (array $p) => ['aviso' => $p['avisado_em'] === null ? T::selo('falta avisar', 'warning') : T::selo('avisado', 'success'), '_acoes' => $p['avisado_em'] === null ? ['avisado'] : []] + $p, $pacientes), 'Nenhum paciente usou este lote.', [
                    'baixar' => ['rotulo' => 'Baixar lista', 'href' => self::U.'lotes/'.$id.'/pacientes.csv'],
                    'acoes' => [T::fazer('avisado', 'Já avisei', self::U.'lotes/'.$id.'/pacientes/{id}/avisado')]])
            ->texto('Mensagem para copiar', 'Olá. Precisamos falar com você sobre um atendimento feito aqui na clínica. Por favor, ligue ou responda esta mensagem para combinarmos.', true)
            ->resposta();
    }

    public function pacientesDoLoteCsv(Request $r, int $id, BloqueioDeLote $lotes): StreamedResponse
    {
        [$biz, $u] = $this->entrarNosPacientes($r);
        $this->lote($biz, $id);
        $pacientes = $lotes->pacientes($biz, $id);
        PedidosDoTitular::registrarLista($biz, array_column($pacientes, 'id'), (int) $u->id, 'baixou a lista de pacientes do lote '.$id);

        return $this->csv('lote-'.$id.'-pacientes.csv', ['Paciente', 'Celular', 'Vezes', 'Usou', 'Último uso', 'Avisado em'],
            array_map(fn (array $p) => [$p['nome'], (string) $p['celular'], (string) $p['vezes'], LivroDeControlados::numero($p['quantidade']), $p['ultima'], (string) $p['avisado_em']], $pacientes));
    }

    public function controlados(Request $r, LivroDeControlados $livro, MateriaisDaClinica $mat, LancamentosPorLote $lanc): Response
    {
        [$biz, $u] = $this->entrar($r, 'controlados', 'controlados');
        $confere = $u->can('clinica.controlados.conferir');
        $lotes = $mat->lotes($biz, LivroDeControlados::TIPO);
        $saldos = [];
        foreach ($lotes as $l) {
            $saldos[$l['material_id']] = round(($saldos[$l['material_id']] ?? 0) + $l['saldo'], 3);
        }
        $materiais = DB::table('clinica_materiais')->where('business_id', $biz)->where('tipo', LivroDeControlados::TIPO)->where('ativo', true)->orderBy('nome')->get(['id', 'nome', 'medida', 'lista']);
        $equipe = $lanc->testemunhas($biz, (int) $u->id);
        $segunda = fn (string $ato) => $this->segundaPessoa($equipe, $livro->pedeSegunda($biz, $ato));
        $livres = [];
        foreach ($lotes as $l) {
            if (! in_array($l['aviso'], MateriaisDaClinica::NAO_USA, true)) {
                $livres[$l['id']] = $l['material'].' · lote '.$l['lote'].' · '.LivroDeControlados::numero($l['saldo']).' '.$l['medida'];
            }
        }
        $tela = $this->telaDaClinica($r, 'Medicamentos controlados', 'controlados', 'Controle interno. Não envia ao SNGPC e não substitui o livro oficial nem o responsável técnico.');
        if (($o = $livro->ocorrencias($biz)) !== []) {
            $tela->tabela('ocorrencias', 'Diferenças sem explicação', ['em' => ['Contado em', 'data_hora'], 'material' => 'Medicamento', 'lote' => 'Lote', 'livro' => ['No livro', 'numero'], 'contado' => ['Contado', 'numero'], 'falta' => ['Diferença', 'numero'], 'quem' => 'Quem contou'],
                array_map(fn (array $x) => $x + ['_acoes' => $confere ? ['explicar'] : []], $o), '', ['ajuda' => 'A diferença não se apaga. Ela fica aqui até o responsável explicar.', 'acoes' => $confere ? [
                    T::fazer('explicar', 'Explicar', self::U.'controlados/contagens/{id}/explicar', array_merge([T::campo('explicacao', 'O que aconteceu', 'texto_longo', true), T::campo('acertar', 'Acertar o saldo pelo que foi contado', 'sim_nao')], $segunda('perda')))] : []]);
        }
        if (($e = $livro->esperandoPor($biz, (int) $u->id)) !== []) {
            $tela->tabela('confirmar', 'Esperando a sua confirmação', ['em' => ['Quando', 'data_hora'], 'material' => 'Medicamento', 'tipo' => 'O que foi', 'quem' => 'Quem lançou'], array_map(fn (array $x) => $x + ['_acoes' => ['confirmar']], $e), '', [
                'ajuda' => 'Você foi indicado como segunda pessoa. Confirme só o que acompanhou.', 'acoes' => [T::fazer('confirmar', 'Confirmar', self::U.'controlados/lancamentos/{id}/confirmar')]]);
        }
        $tela->tabela('lotes', 'No armário', ['material' => 'Medicamento', 'lote' => 'Lote', 'validade' => ['Validade', 'data'], 'saldo' => ['Saldo', 'numero'], 'medida' => 'Medida', 'aviso' => ['Aviso', 'selo']],
            array_map(fn (array $l) => ['aviso' => $this->aviso($l['aviso']), '_acoes' => $confere ? ['perda', 'contagem'] : ['perda']] + $l, $lotes), 'Nenhum lote com saldo.', [
                'novo' => $livres === [] ? null : T::fazer('uso', 'Registrar uso', self::U.'controlados/uso', array_merge([T::campo('lote_id', 'Lote', 'opcao', true, T::opcoes($livres)), T::campo('paciente_id', 'Paciente', 'busca', true, self::BUSCA),
                    T::campo('quantidade', 'Quantidade que saiu', 'moeda', true), T::campo('dose', 'Dose dada', 'texto', true, ['ajuda' => 'Exemplo: 5 mg por via oral.'])], $segunda('uso'))),
                'acoes' => array_values(array_filter([
                    T::fazer('perda', 'Registrar perda', self::U.'controlados/lotes/{id}/perda', array_merge([T::campo('quantidade', 'Quantidade', 'moeda', true), T::campo('motivo', 'Motivo', 'texto', true)], $segunda('perda')), ['perigo' => true]),
                    $confere ? T::fazer('contagem', 'Contar', self::U.'controlados/lotes/{id}/contagem', [T::campo('contado', 'Quanto há no armário', 'moeda', true)]) : null,
                ]))])
            ->tabela('livro', 'Livro por medicamento', ['nome' => 'Medicamento', 'lista' => 'Lista', 'saldo' => ['Saldo', 'numero'], 'medida' => 'Medida'],
                $materiais->map(fn ($m) => ['id' => (int) $m->id, 'nome' => $m->nome, 'lista' => $m->lista, 'saldo' => $saldos[(int) $m->id] ?? 0.0, 'medida' => $m->medida, '_acoes' => $confere ? ['abrir'] : []])->all(), 'Nenhum medicamento controlado cadastrado.', ['acoes' => $confere ? [T::fazer('abrir', 'Abrir livro', self::U.'controlados/{id}/livro', [], ['metodo' => 'abrir'])] : []]);
        if ($confere) {
            $tela->acao(T::fazer('entrada', 'Entrada', self::U.'controlados/entrada', [T::campo('material_id', 'Medicamento', 'opcao', true, T::opcoes($materiais->pluck('nome', 'id')->all())), T::campo('lote', 'Lote', 'texto', true, ['ajuda' => 'Confira com a embalagem.']),
                T::campo('validade', 'Validade', 'data', true), T::campo('quantidade', 'Quantidade', 'moeda', true), T::campo('documento', 'Número da nota', 'texto', true)]))
                ->acao(T::fazer('medicamento', 'Novo medicamento', self::U.'controlados', [T::campo('nome', 'Nome e concentração', 'texto', true), T::campo('medida', 'Medida', 'texto', true, ['padrao' => 'un']),
                    T::campo('lista', 'Lista', 'opcao', true, T::opcoes(array_combine(LivroDeControlados::LISTAS, LivroDeControlados::LISTAS)))]));
        }

        return $tela->resposta();
    }

    public function livro(Request $r, int $id, LivroDeControlados $livro, LancamentosPorLote $lanc): Response
    {
        [$biz, $u] = $this->entrar($r, 'controlados.conferir', 'controlados');
        $m = $this->material($biz, $id, LivroDeControlados::TIPO);
        [$de, $ate] = $this->periodo($r);
        $l = $livro->livro($biz, $id, $de, $ate);
        PedidosDoTitular::registrarLista($biz, array_values(array_filter(array_column($l['linhas'], 'contact_id'))), (int) $u->id, 'abriu o livro de controlados '.$id);

        return $this->telaDaClinica($r, 'Livro: '.$m->nome, 'controlados', 'Lista '.$m->lista.'. Nada se apaga: erro se corrige com estorno.')->voltar('Controlados', self::U.'controlados')
            ->filtros([T::campo('de', 'De', 'data'), T::campo('ate', 'Até', 'data')], ['de' => $de->toDateString(), 'ate' => $ate->toDateString()])
            ->numeros([['rotulo' => 'Estoque no começo', 'valor' => $l['inicial'], 'formato' => 'numero'], ['rotulo' => 'Estoque no fim', 'valor' => $l['final'], 'formato' => 'numero']])
            ->tabela('livro', 'Lançamentos', ['id' => ['Nº', 'numero'], 'em' => ['Data', 'data_hora'], 'historico' => 'Histórico', 'lote' => 'Lote', 'entrada' => ['Entrada', 'numero'], 'saida' => ['Saída', 'numero'], 'perda' => ['Perda', 'numero'], 'estoque' => ['Estoque', 'numero'], 'quem' => 'Quem lançou', 'obs' => 'Observações'],
                array_map(fn (array $x) => $x + ['_acoes' => $x['estornavel'] ? ['estornar'] : []], $l['linhas']), 'Nenhum lançamento no período.', [
                    'baixar' => ['rotulo' => 'Baixar', 'href' => self::U.'controlados/'.$id.'/livro.csv?de='.$de->toDateString().'&ate='.$ate->toDateString()],
                    'acoes' => [T::fazer('estornar', 'Estornar', self::U.'controlados/lancamentos/{id}/estornar', array_merge([T::campo('motivo', 'Motivo', 'texto', true)], $this->segundaPessoa($lanc->testemunhas($biz, (int) $u->id), $livro->pedeSegunda($biz, 'perda'))), ['perigo' => true, 'confirmar' => 'O lançamento continua no livro e entra outro, contrário.'])]])
            ->resposta();
    }

    public function livroCsv(Request $r, int $id, LivroDeControlados $livro): StreamedResponse
    {
        [$biz, $u] = $this->entrar($r, 'controlados.conferir', 'controlados');
        $this->material($biz, $id, LivroDeControlados::TIPO);
        [$de, $ate] = $this->periodo($r);
        $l = $livro->livro($biz, $id, $de, $ate);
        PedidosDoTitular::registrarLista($biz, array_values(array_filter(array_column($l['linhas'], 'contact_id'))), (int) $u->id, 'baixou o livro de controlados '.$id);
        $n = fn (?float $v) => $v === null ? '' : LivroDeControlados::numero($v);

        return $this->csv('controlado-'.$id.'-'.$de->toDateString().'-'.$ate->toDateString().'.csv', ['Nº', 'Data', 'Histórico', 'Lote', 'Entrada', 'Saída', 'Perda', 'Estoque', 'Quem lançou', 'Observações'],
            array_map(fn (array $x) => [(string) $x['id'], $x['em'], $x['historico'], $x['lote'], $n($x['entrada']), $n($x['saida']), $n($x['perda']), $n($x['estoque']), $x['quem'], $x['obs']], $l['linhas']));
    }

    public function vacinas(Request $r, VacinasDaClinica $vac, MateriaisDaClinica $mat): Response
    {
        [$biz, $u] = $this->entrar($r, 'vacinas', 'vacinas');
        $cuida = $u->can('clinica.vacinas.cuidar');
        $libera = $u->can('clinica.lote.bloquear');
        [$de, $ate] = $this->periodo($r);
        $lotes = $mat->lotes($biz, VacinasDaClinica::TIPO);
        $geladeiras = $vac->geladeiras($biz);
        $nomes = array_column($geladeiras, 'nome', 'id');
        $doses = $vac->doses($biz, null, $de, $ate);
        PedidosDoTitular::registrarLista($biz, array_column($doses, 'contact_id'), (int) $u->id, 'abriu as doses de vacina');
        $livres = [];
        foreach ($lotes as $l) {
            if (! in_array($l['aviso'], MateriaisDaClinica::NAO_USA, true)) {
                $livres[$l['id']] = $l['material'].' · lote '.$l['lote'].' · '.LivroDeControlados::numero($l['saldo']).' doses';
            }
        }
        $isoladas = array_sum(array_column(array_filter($lotes, fn (array $l) => $l['isolado']), 'saldo'));
        $faltam = $vac->pendencias($biz);
        $tela = $this->telaDaClinica($r, 'Vacinas', 'vacinas', 'Controle interno. Não envia ao sistema oficial de vacinação, não emite o cartão e não substitui o responsável técnico.')
            ->filtros([T::campo('de', 'Doses de', 'data'), T::campo('ate', 'Até', 'data')], ['de' => $de->toDateString(), 'ate' => $ate->toDateString()])
            ->numeros([['rotulo' => 'Doses isoladas', 'valor' => $isoladas, 'formato' => 'numero'], ['rotulo' => 'Dias sem leitura', 'valor' => count($faltam), 'formato' => 'numero']]);
        if ($faltam !== []) {
            $tela->tabela('pendencias', 'Temperatura sem leitura', ['dia' => ['Dia', 'data'], 'geladeira' => 'Geladeira'], array_map(fn (array $p, int $i) => ['id' => $i + 1] + $p, $faltam, array_keys($faltam)), '');
        }
        $tela->tabela('lotes', 'Doses na geladeira', ['material' => 'Vacina', 'lote' => 'Lote', 'fabricante' => 'Fabricante', 'validade' => ['Validade', 'data'], 'geladeira' => 'Geladeira', 'saldo' => ['Doses', 'numero'], 'aviso' => ['Aviso', 'selo']],
            array_map(fn (array $l) => ['aviso' => $this->aviso($l['aviso'] === 'recolhido' && $l['isolado'] ? 'recolhido e isolado' : $l['aviso']), 'geladeira' => $nomes[$l['geladeira_id']] ?? '', '_acoes' => array_values(array_filter(['descartar', $libera && $l['isolado'] ? 'liberar' : null]))] + $l, $lotes), 'Nenhuma dose com saldo.', [
                'novo' => $livres === [] ? null : T::fazer('aplicar', 'Aplicar vacina', self::U.'vacinas/aplicar', [T::campo('paciente_id', 'Paciente', 'busca', true, self::BUSCA), T::campo('lote_id', 'Vacina e lote', 'opcao', true, T::opcoes($livres) + ['ajuda' => 'Confira o lote no frasco.']),
                    T::campo('dose', 'Qual dose', 'texto', true, ['ajuda' => 'Exemplo: 1ª dose, reforço, única.']), T::campo('quando', 'Dia', 'data', true, ['padrao' => now()->toDateString()]), T::campo('proxima', 'Próxima dose', 'data')]),
                'acoes' => array_values(array_filter([T::fazer('descartar', 'Descartar', self::U.'vacinas/lotes/{id}/descartar', [T::campo('quantidade', 'Doses', 'inteiro', true), T::campo('motivo', 'Motivo', 'texto', true)], ['perigo' => true]),
                    $libera ? T::fazer('liberar', 'Liberar para uso', self::U.'vacinas/lotes/{id}/liberar', [T::campo('motivo', 'Por que pode usar', 'texto', true, ['ajuda' => 'Exemplo: resposta do fabricante. Não escreva nome de paciente.'])], ['confirmar' => 'A decisão é do responsável técnico e fica registrada.']) : null]))])
            ->tabela('geladeiras', 'Geladeiras', ['nome' => 'Geladeira', 'faixa' => 'Faixa', 'ultima' => 'Última leitura', 'situacao' => ['Situação', 'selo'], 'doses' => ['Doses', 'numero']],
                array_map(fn (array $g) => ['situacao' => $g['ultima'] === null ? T::selo('sem leitura', 'warning') : ($g['fora'] ? T::selo('fora da faixa', 'danger') : T::selo('na faixa', 'success')), '_acoes' => $cuida ? ['desativar'] : []] + $g, $geladeiras), 'Nenhuma geladeira cadastrada.', [
                    'novo' => $geladeiras === [] ? null : T::fazer('leitura', 'Anotar temperatura', self::U.'vacinas/leituras', [T::campo('geladeira_id', 'Geladeira', 'opcao', true, T::opcoes($nomes)), T::campo('dia', 'Dia', 'data', true, ['padrao' => now()->toDateString()]),
                        T::campo('minima', 'Mínima do dia', 'texto', true, ['ajuda' => 'Em graus. Exemplo: 2,5 ou -1.']), T::campo('maxima', 'Máxima do dia', 'texto', true)]),
                    'acoes' => $cuida ? [T::fazer('desativar', 'Tirar da lista', self::U.'vacinas/geladeiras/{id}/desativar', [], ['confirmar' => 'As leituras continuam guardadas.'])] : []])
            ->tabela('leituras', 'Últimas leituras', ['dia' => ['Dia', 'data'], 'geladeira' => 'Geladeira', 'minima' => 'Mínima', 'maxima' => 'Máxima', 'situacao' => ['Situação', 'selo'], 'quem' => 'Quem anotou', 'obs' => 'Observação'],
                array_map(fn (array $x) => $x + ['situacao' => $x['fora'] ? T::selo('fora da faixa', 'danger') : T::selo('na faixa', 'success'), 'obs' => $x['depois'] ? 'anotada depois do dia' : ''], $vac->leituras($biz)), 'Nenhuma leitura.')
            ->tabela('doses', 'Doses aplicadas', $this->colunasDeDose(true), $this->linhasDeDose($doses, $cuida), 'Nenhuma dose no período.', ['ajuda' => 'Mostra até 200 doses do período.', 'acoes' => $this->acoesDeDose($cuida)]);
        if ($cuida) {
            $vacinas = DB::table('clinica_materiais')->where('business_id', $biz)->where('tipo', VacinasDaClinica::TIPO)->where('ativo', true)->orderBy('nome')->pluck('nome', 'id')->all();
            if ($vacinas !== [] && $geladeiras !== []) {
                $tela->acao(T::fazer('entrada', 'Entrada', self::U.'vacinas/entrada', [T::campo('material_id', 'Vacina', 'opcao', true, T::opcoes($vacinas)), T::campo('lote', 'Lote', 'texto', true, ['ajuda' => 'Confira com a embalagem.']), T::campo('fabricante', 'Fabricante', 'texto', true),
                    T::campo('validade', 'Validade', 'data', true), T::campo('quantidade', 'Doses', 'inteiro', true), T::campo('geladeira_id', 'Geladeira', 'opcao', true, T::opcoes($nomes)), T::campo('documento', 'Número da nota', 'texto', true)]));
            }
            $tela->acao(T::fazer('vacina', 'Nova vacina', self::U.'vacinas', [T::campo('nome', 'Nome', 'texto', true)]))
                ->acao(T::fazer('geladeira', 'Nova geladeira', self::U.'vacinas/geladeiras', [T::campo('nome', 'Nome', 'texto', true), T::campo('temp_min', 'Mínima aceita', 'texto', true, ['padrao' => '2']), T::campo('temp_max', 'Máxima aceita', 'texto', true, ['padrao' => '8', 'ajuda' => 'Confira a faixa na bula de cada vacina.'])]));
        }

        return $tela->resposta();
    }

    public function dosesDoPaciente(Request $r, int $contactId, VacinasDaClinica $vac): Response
    {
        [$biz, $u] = $this->entrar($r, 'vacinas', 'vacinas');
        $nome = DB::table('contacts')->where('business_id', $biz)->whereNull('deleted_at')->where('id', $contactId)->value('name') ?? abort(404);
        PedidosDoTitular::registrarLista($biz, [$contactId], (int) $u->id, 'abriu as vacinas do paciente');

        return $this->telaDaClinica($r, 'Vacinas de '.$nome, 'vacinas', 'Doses aplicadas nesta clínica. Não é o cartão de vacinação.')->voltar('Vacinas', self::U.'vacinas')
            ->tabela('doses', 'Doses', $this->colunasDeDose(false), $this->linhasDeDose($vac->doses($biz, $contactId), $u->can('clinica.vacinas.cuidar')), 'Nenhuma dose.', ['acoes' => $this->acoesDeDose($u->can('clinica.vacinas.cuidar'))])
            ->resposta();
    }

    /** @return array<string, string|array{0: string, 1: string}> */
    private function colunasDeDose(bool $comPaciente): array
    {
        return ($comPaciente ? ['paciente' => 'Paciente'] : []) + ['vacina' => 'Vacina', 'dose' => 'Dose', 'quando' => ['Dia', 'data'], 'lote' => 'Lote', 'fabricante' => 'Fabricante', 'quem' => 'Quem aplicou', 'proxima' => ['Próxima', 'data'], 'situacao' => ['Situação', 'selo']];
    }

    /**
     * @param  list<array<string, mixed>>  $doses
     * @return list<array<string, mixed>>
     */
    private function linhasDeDose(array $doses, bool $cuida): array
    {
        return array_map(fn (array $d) => ['paciente' => ['texto' => $d['paciente'], 'href' => self::U.'vacinas/pacientes/'.$d['contact_id']]] + $d + ['situacao' => $d['estornada'] ? T::selo('estornada') : T::selo('aplicada', 'success'), '_acoes' => $cuida && ! $d['estornada'] ? ['estornar'] : []], $doses);
    }

    /** @return list<array<string, mixed>> */
    private function acoesDeDose(bool $cuida): array
    {
        return $cuida ? [T::fazer('estornar', 'Estornar', self::U.'vacinas/lancamentos/{id}/estornar', [T::campo('motivo', 'Motivo', 'texto', true)], ['perigo' => true, 'confirmar' => 'A dose volta para o lote. Use só quando ela não foi aplicada.'])] : [];
    }

    private function telaDaClinica(Request $r, string $titulo, string $aba, string $descricao): T
    {
        return $this->tela($r, $titulo, app(GestaoController::class)->abas($r), self::U.$aba, $descricao);
    }

    private function lote(int $biz, int $id): object
    {
        return DB::table('clinica_material_lotes as l')->join('clinica_materiais as m', 'm.id', '=', 'l.material_id')->where('l.business_id', $biz)->where('l.id', $id)->first(['l.lote', 'l.recolhido_em', 'l.isolado_em', 'm.nome']) ?? abort(404);
    }

    private function material(int $biz, int $id, string $tipo): object
    {
        return DB::table('clinica_materiais')->where('business_id', $biz)->where('id', $id)->where('tipo', $tipo)->first() ?? abort(404);
    }

    /** @return array{texto: string, tom: string}|null */
    private function aviso(?string $aviso): ?array
    {
        return $aviso === null ? null : T::selo($aviso, $aviso === 'vence logo' ? 'warning' : 'danger');
    }

    /**
     * @param  array<int, string>  $equipe
     * @return list<array<string, mixed>>
     */
    private function segundaPessoa(array $equipe, bool $exige): array
    {
        if ($exige) {
            return [T::campo('segunda_pessoa_id', 'Segunda pessoa', 'opcao', true, T::opcoes($equipe) + ['ajuda' => $equipe === [] ? 'Ninguém mais da equipe tem acesso aos controlados.' : 'Ela confirma depois, com o próprio login.'])];
        }

        return $equipe === [] ? [] : [T::campo('segunda_pessoa_id', 'Segunda pessoa', 'opcao', false, T::opcoes(['' => 'Ninguém'] + $equipe))];
    }

    /**
     * @param  list<string>  $titulos
     * @param  list<list<string>>  $linhas
     */
    private function csv(string $nome, array $titulos, array $linhas): StreamedResponse
    {
        return response()->streamDownload(function () use ($titulos, $linhas) {
            $f = fopen('php://output', 'w');
            fwrite($f, "\xEF\xBB\xBF");
            fputcsv($f, $titulos, ';', '"', '');
            foreach ($linhas as $l) {
                // Texto que começa com = + - @ viraria fórmula na planilha.
                fputcsv($f, array_map(fn (string $s) => preg_match('/^[=+\-@\t\r]/', $s) ? "'".$s : $s, $l), ';', '"', '');
            }
            fclose($f);
        }, $nome, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }
}
