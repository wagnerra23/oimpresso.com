<?php

declare(strict_types=1);

namespace Modules\Associacoes\Http\Controllers;

use App\Services\Acesso\ContasDaPessoa;
use App\Services\Funcoes\FuncoesDaEmpresa;
use App\Support\Telas\ComTelaDeGestao;
use App\Support\Telas\TelaDeGestao as T;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Inertia\Response;
use Modules\Associacoes\Entities\Associacao;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Services\AlimentosDoados;
use Modules\Associacoes\Services\AssociacoesAcesso;
use Modules\Associacoes\Services\CategoriasEValores;
use Modules\Associacoes\Services\ContasDaAssociacao;
use Modules\Associacoes\Services\DoacoesDaAssociacao;
use Modules\Associacoes\Services\PerfisDaAssociacao;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Gestão da associação: associados, dinheiro, assembleia, eventos, doações, voluntários, histórico e
 * funções. Aqui só se lê; quem grava é o {@see GestaoAssociativaAcoesController}. Nenhum dado de saúde.
 */
class GestaoAssociativaController extends Controller
{
    use ComTelaDeGestao { tela as private telaDeGestao; }

    public const MEIOS = ['pix' => 'Pix', 'dinheiro' => 'Dinheiro', 'transferencia' => 'Transferência', 'cartao_credito' => 'Cartão'];

    protected const U = '/associacoes/gestao';

    public function __construct(protected readonly AssociacoesAcesso $acesso) {}

    protected function area(): string
    {
        return 'associacoes';
    }

    public function painel(Request $r, ContasDaAssociacao $contas): Response
    {
        $biz = $this->empresa($r);
        $a = $this->ficha($r);
        $q = $this->associados($r);
        $n = (clone $q)->selectRaw("SUM(assoc_associadas.situacao = 'ativa') as ativos, SUM(assoc_associadas.situacao = 'aguardando') as aguardando, SUM(assoc_associadas.situacao = 'desligada' AND desligada_em >= ?) as sairam, SUM(assoc_associadas.situacao = 'ativa' AND entrou_em >= ?) as entraram", [now()->startOfMonth()->toDateString(), now()->startOfMonth()->toDateString()])->toBase()->first();
        $t = $this->tela($r, 'Gestão da associação', $this->abas($r), self::U)->numeros([
            ['rotulo' => 'Associados ativos', 'valor' => (int) $n->ativos, 'formato' => 'numero'], ['rotulo' => 'Entraram no mês', 'valor' => (int) $n->entraram, 'formato' => 'numero'],
            ['rotulo' => 'Saíram no mês', 'valor' => (int) $n->sairam, 'formato' => 'numero'], ['rotulo' => 'Aguardando aprovação', 'valor' => (int) $n->aguardando, 'formato' => 'numero', 'tom' => $n->aguardando > 0 ? 'warning' : 'neutral'],
        ]);
        if ($this->tudo($r) && $this->podeTesouraria($r) && ! ContasDaPessoa::limitada($biz)) {
            $p = $contas->previsao($biz);
            $t->numeros([['rotulo' => 'Previsto no mês', 'valor' => $p['previsto'], 'formato' => 'moeda'], ['rotulo' => 'Recebido', 'valor' => $p['recebido'], 'formato' => 'moeda'],
                ['rotulo' => 'Em aberto', 'valor' => $p['em_aberto'], 'formato' => 'moeda'], ['rotulo' => 'Inadimplência', 'valor' => $p['inadimplencia'], 'formato' => 'percentual', 'dica' => 'vencido e não pago, sobre o que já venceu no mês']], 'Mensalidade de '.now()->format('m/Y'))
                ->tabela('proximos', 'Próximos meses', ['mes' => 'Mês', 'previsto' => ['Previsto', 'moeda']], array_map(fn ($x, $i) => ['id' => $i, 'mes' => Carbon::parse($x['mes'].'-01')->format('m/Y'), 'previsto' => $x['previsto']], $p['proximos'], array_keys($p['proximos'])), 'Sem previsão.');
        }
        if ($a !== null && $this->ligada($r, 'mandato')) {
            $dias = $a->mandato_ate !== null ? (int) today()->diffInDays(Carbon::parse($a->mandato_ate), false) : null;
            $t->tabela('mandato', 'Mandato da diretoria', ['ate' => ['Vai até', 'data'], 'aviso' => ['Situação', 'selo']], [['id' => (int) $a->id, 'ate' => $a->mandato_ate !== null ? substr((string) $a->mandato_ate, 0, 10) : null,
                'aviso' => match (true) {
                    $dias === null => T::selo('Informe a data da ata', 'warning'), $dias < 0 => T::selo('Venceu há '.-$dias.' dias', 'danger'),
                    $dias <= (int) $this->ajuste($r, 'mandato', 'dias') => T::selo('Faltam '.$dias.' dias: convoque a eleição', 'warning'), default => T::selo('Em dia', 'success'),
                }, '_acoes' => $this->edita($r) ? ['mandato'] : []]], '', ['acoes' => [T::fazer('mandato', 'Informar a data', self::U.'/mandato', [T::campo('ate', 'Mandato vai até', 'data', true)])]]);
        }
        if ($a !== null && $this->tudo($r) && $this->edita($r) && (array) $a->diretoria !== [] && ($this->ligada($r, 'corta_acesso') || $this->ligada($r, 'mandato') || $this->ligada($r, 'perfis'))) {
            $us = app(PerfisDaAssociacao::class)->usuariosQueEntram($biz);
            $t->tabela('cargos', 'Diretoria e quem entra no sistema', ['cargo' => 'Cargo', 'nome' => 'Nome na ata', 'usuario' => ['Usuário', 'selo']], array_map(fn ($m, $i) => ['id' => $i + 1, 'user_id' => (string) (data_get($m, 'user_id') ?? ''), 'cargo' => (string) data_get($m, 'cargo', ''), 'nome' => (string) data_get($m, 'nome', ''),
                'usuario' => isset($us[(int) data_get($m, 'user_id', 0)]) ? T::selo($us[(int) data_get($m, 'user_id')], 'success') : T::selo('Não ligado', 'warning'), '_acoes' => ['cargo']], array_values((array) $a->diretoria), array_keys(array_values((array) $a->diretoria))), '',
                ['ajuda' => 'Ligue o cargo ao usuário. Quando a pessoa sair da diretoria, o sistema sabe de quem é a entrada, mesmo com o nome escrito diferente.',
                    'acoes' => [T::fazer('cargo', 'Ligar ao usuário', self::U.'/cargos/{id}', [T::campo('nome', 'Nome na ata, para conferir', 'texto', true), T::campo('user_id', 'Usuário', 'opcao', false, T::opcoes(['' => 'Nenhum'] + $us))])]]);
        }

        return $t->resposta();
    }

    public function associadosTela(Request $r): Response
    {
        $f = $r->validate(['q' => ['nullable', 'string', 'max:80'], 'situacao' => ['nullable', 'string', 'max:20'], 'cidade' => ['nullable', 'string', 'max:80'], 'interesse' => ['nullable', 'string', 'max:40'], 'categoria' => ['nullable', 'integer']]);
        $p = $this->filtrar($this->associados($r), $f)->orderBy('contacts.name')->paginate(50, ['assoc_associadas.id', 'assoc_associadas.business_id', 'assoc_associadas.contact_id', 'assoc_associadas.situacao', 'entrou_em', 'desligada_em', 'categoria_id', 'desconto_pct', 'desconto_ate', 'interesses', 'contacts.name as nome', 'contacts.city as cidade'], 'pagina')->withQueryString();
        $on = fn (string $x) => $this->ligada($r, $x);
        $cats = $this->categorias($r);
        $ed = $this->edita($r);
        $susp = app(\Modules\Associacoes\Services\MensalidadesDaAssociada::class)->suspensas($this->empresa($r), collect($p->items())->pluck('contact_id')->map(fn ($i) => (int) $i)->all());
        $cobra = collect($p->items())->filter(fn (Associada $a) => $a->situacao === 'desligada' && app(\Modules\Associacoes\Services\MensalidadesDaAssociada::class)->cobrando($a))->map(fn (Associada $a) => (int) $a->contact_id)->all();
        $linhas = collect($p->items())->map(fn (Associada $a) => ['id' => (int) $a->id, 'nome' => $a->situacao === 'ativa' ? ['texto' => (string) $a->getAttribute('nome'), 'href' => '/associacoes/associados/'.$a->id] : (string) $a->getAttribute('nome'), 'cidade' => $a->getAttribute('cidade') ?: '—',
            'categoria' => trim(($cats[(int) $a->categoria_id] ?? '—').($a->desconto_pct !== null ? ' · desconto de '.rtrim(rtrim(number_format((float) $a->desconto_pct, 2, ',', ''), '0'), ',').'%'.($a->desconto_ate !== null ? ' até '.Carbon::parse($a->desconto_ate)->format('d/m/Y') : '') : '')),
            'interesses' => implode(', ', (array) json_decode((string) ($a->getRawOriginal('interesses') ?? '[]'), true)) ?: '—', 'desde' => substr((string) $a->entrou_em, 0, 10),
            'situacao' => match ($a->situacao) { 'ativa' => in_array((int) $a->contact_id, $susp, true) ? T::selo('Mensalidade suspensa', 'warning') : T::selo('Ativa', 'success'), 'aguardando' => T::selo('Aguardando aprovação', 'warning'), default => in_array((int) $a->contact_id, $cobra, true) ? T::selo('Saiu, mensalidade ativa', 'warning') : T::selo('Saiu') },
            '_acoes' => ! $ed ? [] : match ($a->situacao) {
                'ativa' => array_merge(['interesses', 'dependente'], $on('categorias') ? ['categoria'] : [], $on('acordos') ? ['acordo'] : [], $on('exclusao') ? ['exclusao'] : [], $this->fichas($r)->count() > 1 ? ['transferir'] : []),
                'aguardando' => ['aprovar', 'recusar'], default => in_array((int) $a->contact_id, $cobra, true) ? ['voltar', 'parar_mensalidade'] : ['voltar'],
            }])->all();
        $u = self::U.'/associados/{id}/';
        $query = http_build_query(array_filter($f));
        $t = $this->tela($r, 'Associados', $this->abas($r), self::U.'/associados')
            ->filtros(array_merge([T::campo('q', 'Nome'), T::campo('situacao', 'Situação', 'opcao', false, T::opcoes(['' => 'Todas', 'ativa' => 'Ativos', 'aguardando' => 'Aguardando', 'desligada' => 'Saíram'])), T::campo('cidade', 'Cidade'), T::campo('interesse', 'Interesse')],
                $on('categorias') ? [T::campo('categoria', 'Categoria', 'opcao', false, T::opcoes(['' => 'Todas'] + $cats))] : []), $f)
            ->tabela('associados', $p->total() === 1 ? '1 associado' : number_format($p->total(), 0, ',', '.').' associados', ['nome' => 'Nome', 'cidade' => 'Cidade', 'categoria' => 'Categoria', 'interesses' => 'Interesses', 'desde' => ['Desde', 'data'], 'situacao' => ['Situação', 'selo']], $linhas, 'Ninguém com este filtro.', [
                'paginacao' => T::paginacao($p), 'baixar' => ['rotulo' => 'Baixar planilha', 'href' => self::U.'/associados.csv'.($query !== '' ? '?'.$query : '')], 'acoes' => [
                    T::fazer('aprovar', 'Aprovar', $u.'aprovar', [], ['confirmar' => 'A pessoa passa a ser associada a partir de hoje.']), T::fazer('recusar', 'Recusar', $u.'recusar', [T::campo('motivo', 'Motivo', 'texto', true)], ['perigo' => true]),
                    T::fazer('categoria', 'Categoria e desconto', $u.'categoria', [T::campo('categoria_id', 'Categoria', 'opcao', false, T::opcoes(['' => 'Sem categoria'] + $cats)), T::campo('desconto', 'Desconto social, em %', 'percentual'), T::campo('ate', 'Vale até', 'data', false, ['ajuda' => 'Em branco vale sem data para acabar.']), T::campo('motivo', 'Motivo do desconto', 'texto', false, ['ajuda' => 'Não escreva dado de saúde aqui.'])], ['confirmar' => 'Vale para a próxima mensalidade. O que já foi lançado não muda.']),
                    T::fazer('interesses', 'Interesses', $u.'interesses', [T::campo('interesses', 'Interesses, separados por vírgula')]), T::fazer('dependente', 'Dependente', $u.'dependente', [T::campo('nome', 'Nome', 'texto', true), T::campo('parentesco', 'Parentesco', 'texto', true), T::campo('nascimento', 'Nascimento', 'data')]),
                    $this->acaoAcordo(),
                    T::fazer('exclusao', 'Abrir exclusão', $u.'exclusao', [T::campo('motivo', 'Motivo, pelo estatuto', 'texto_longo', true)], ['perigo' => true, 'confirmar' => 'A pessoa continua associada até o fim da defesa e do recurso.']),
                    T::fazer('transferir', 'Transferir', $u.'transferir', [T::campo('associacao_id', 'Para', 'opcao', true, T::opcoes($this->fichas($r)->pluck('nome', 'id')->all()))]),
                    T::fazer('parar_mensalidade', 'Parar a mensalidade', $u.'parar_mensalidade', [], ['confirmar' => 'Os meses seguintes deixam de ser gerados. O que já está em aberto continua no Financeiro.']),
                    T::fazer('voltar', 'Reativar', $u.'voltar', [T::campo('em', 'Volta em', 'data', true, ['padrao' => today()->toDateString()])], ['confirmar' => 'O histórico volta junto e os meses fora não são cobrados.']),
                ]]);
        $ids = $this->associados($r)->where('assoc_associadas.situacao', 'ativa')->select('assoc_associadas.id');
        $t->tabela('dependentes', 'Dependentes', ['titular' => 'Titular', 'nome' => 'Nome', 'parentesco' => 'Parentesco', 'nascimento' => ['Nascimento', 'data']], DB::table('assoc_dependentes as d')->join('assoc_associadas as a', 'a.id', '=', 'd.associada_id')->join('contacts as c', 'c.id', '=', 'a.contact_id')
            ->where('d.business_id', $this->empresa($r))->whereIn('a.id', $ids)->whereNull('d.encerrado_em')->when(($f['q'] ?? '') !== '', fn ($q) => $q->where(fn ($w) => $w->where('c.name', 'like', '%'.addcslashes($f['q'], '%_\\').'%')->orWhere('d.nome', 'like', '%'.addcslashes($f['q'], '%_\\').'%')))->orderBy('c.name')->limit(200)
            ->get(['d.id', 'c.name as titular', 'd.nome', 'd.parentesco', 'd.nascimento'])->map(fn ($x) => (array) $x + ['_acoes' => $ed ? ['encerrar'] : []])->all(), 'Nenhum dependente.', ['acoes' => [T::fazer('encerrar', 'Encerrar', self::U.'/dependentes/{id}/encerrar', [], ['confirmar' => 'O registro fica guardado.'])]]);
        if ($on('exclusao')) {
            $t->tabela('exclusoes', 'Processos de exclusão', ['nome' => 'Associado', 'motivo' => 'Motivo', 'etapa' => ['Etapa', 'selo'], 'prazo' => ['Prazo', 'data']], $this->exclusoes($r, $ed), 'Nenhum processo aberto.', ['ajuda' => 'O Código Civil (art. 57) pede motivo, defesa e recurso, como diz o estatuto.', 'acoes' => [
                T::fazer('defesa', 'Registrar defesa', self::U.'/exclusoes/{id}/defesa', [T::campo('texto', 'O que a pessoa apresentou', 'texto_longo', true)]),
                T::fazer('decidir', 'Decidir', self::U.'/exclusoes/{id}/decidir', [T::campo('decisao', 'Decisão', 'opcao', true, T::opcoes(['arquivar' => 'Arquivar', 'excluir' => 'Excluir'])), T::campo('texto', 'Motivo da decisão', 'texto_longo', true)]),
                T::fazer('recurso', 'Registrar recurso', self::U.'/exclusoes/{id}/recurso', [T::campo('texto', 'O recurso', 'texto_longo', true)]),
                T::fazer('concluir', 'Concluir', self::U.'/exclusoes/{id}/concluir', [T::campo('recurso', 'Se houve recurso, o que a assembleia decidiu', 'opcao', false, T::opcoes(['' => 'Não houve recurso', 'manter' => 'Manteve a exclusão', 'reformar' => 'Reverteu a exclusão']))], ['perigo' => true]),
            ]]);
        }
        if ($on('categorias') && ($a = $this->ficha($r)) !== null) {
            $t->tabela('categorias', 'Categorias', ['nome' => 'Categoria', 'valor' => ['Mensalidade', 'moeda'], 'regra' => 'Regra'], DB::table('assoc_categorias')->where('business_id', $this->empresa($r))->where('associacao_id', $a->id)->where('ativa', true)->orderBy('nome')->get()
                ->map(fn ($c) => ['id' => $c->id, 'nome' => $c->nome, 'valor' => $c->isenta ? 0 : ($c->valor ?? $a->mensalidade_valor), 'regra' => ($c->isenta ? 'não paga' : ($c->valor === null ? 'valor da associação' : 'valor próprio')).' · '.($c->vota ? 'vota' : 'não vota'), '_acoes' => $ed ? ['categoria-mudar'] : []])->all(), 'Nenhuma categoria.',
                ['novo' => $ed ? T::fazer('categoria-nova', 'Nova categoria', self::U.'/categorias', $c = [T::campo('nome', 'Nome', 'texto', true), T::campo('valor', 'Mensalidade', 'moeda', false, ['ajuda' => 'Em branco usa o valor da associação.']), T::campo('isenta', 'Não paga mensalidade', 'sim_nao'), T::campo('vota', 'Pode votar', 'sim_nao', false, ['padrao' => true])]) : null,
                    'acoes' => [T::fazer('categoria-mudar', 'Mudar', self::U.'/categorias/{id}', $c ?? [])]]);
        }

        return $t->resposta();
    }

    /** Planilha com o mesmo filtro da tela, em lotes: não carrega 10 mil pessoas na memória. */
    public function associadosCsv(Request $r): StreamedResponse
    {
        abort_unless($this->edita($r), 403);
        $f = $r->validate(['q' => ['nullable', 'string', 'max:80'], 'situacao' => ['nullable', 'string', 'max:20'], 'cidade' => ['nullable', 'string', 'max:80'], 'interesse' => ['nullable', 'string', 'max:40'], 'categoria' => ['nullable', 'integer']]);
        $q = $this->filtrar($this->associados($r), $f);
        $cats = $this->categorias($r);
        \Modules\Associacoes\Services\Trilha::registrar($this->empresa($r), null, 'planilha', 0, 'baixou', null, ['filtro' => array_filter($f), 'linhas' => (clone $q)->count()]);

        return response()->streamDownload(function () use ($q, $cats) {
            $s = fopen('php://output', 'w');
            fwrite($s, "\xEF\xBB\xBF");
            fputcsv($s, ['Nome', 'Celular', 'Cidade', 'Categoria', 'Desde', 'Situação', 'Interesses'], ';', '"', '');
            // Célula que começa com = + - @ viraria fórmula na planilha de quem abre.
            $t = fn ($v) => preg_match('/^[=+\-@\t\r]/', (string) $v) === 1 ? "'".$v : (string) $v;
            $q->select(['assoc_associadas.id', 'contacts.name as nome', 'contacts.mobile', 'contacts.city as cidade', 'categoria_id', 'entrou_em', 'assoc_associadas.situacao', 'interesses'])->toBase()->chunkById(1000, function ($l) use ($s, $cats, $t) {
                foreach ($l as $a) {
                    fputcsv($s, [$t($a->nome), $t($a->mobile), $t($a->cidade), $t($cats[(int) $a->categoria_id] ?? ''), Carbon::parse($a->entrou_em)->format('d/m/Y'), $a->situacao, $t(implode(', ', (array) json_decode((string) ($a->interesses ?? '[]'), true)))], ';', '"', '');
                }
            }, 'assoc_associadas.id', 'id');
            fclose($s);
        }, 'associados.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function contas(Request $r, ContasDaAssociacao $contas): Response
    {
        abort_unless($this->tudo($r), 403);
        $biz = $this->empresa($r);
        [$de, $ate] = $this->periodo($r);
        $a = $this->ficha($r);
        abort_if($a === null, 404);
        $b = $contas->balancete($biz, $de, $ate);
        $ed = $this->edita($r);
        $on = fn (string $x) => $this->ligada($r, $x);
        $t = $this->tela($r, 'Contas da associação', $this->abas($r), self::U.'/contas', 'Conta o que entrou e saiu de verdade, pela data do pagamento. Estorno não conta.')
            ->filtros([T::campo('de', 'De', 'data'), T::campo('ate', 'Até', 'data')], ['de' => $de->toDateString(), 'ate' => $ate->toDateString()])
            ->numeros([['rotulo' => 'Saldo que veio de antes', 'valor' => $b['saldo_anterior'], 'formato' => 'moeda'], ['rotulo' => 'Entrou', 'valor' => $b['entradas'], 'formato' => 'moeda'], ['rotulo' => 'Saiu', 'valor' => $b['saidas'], 'formato' => 'moeda'], ['rotulo' => 'Saldo no fim', 'valor' => $b['saldo_final'], 'formato' => 'moeda', 'tom' => $b['saldo_final'] < 0 ? 'danger' : 'neutral']])
            ->tabela('origens', 'De onde veio e para onde foi', ['tipo' => 'Tipo', 'origem' => 'Origem', 'valor' => ['Valor', 'moeda']], array_map(fn ($x, $i) => ['id' => $i] + $x, $b['por_tipo'], array_keys($b['por_tipo'])), 'Nenhum pagamento no período.')
            ->numeros($b['projetos']['recebido'] > 0 || $b['projetos']['gasto'] > 0 ? [['rotulo' => 'Entrou de projetos', 'valor' => $b['projetos']['recebido'], 'formato' => 'moeda'], ['rotulo' => 'Gasto nos projetos', 'valor' => $b['projetos']['gasto'], 'formato' => 'moeda'], ['rotulo' => 'Resta nos projetos', 'valor' => $b['projetos']['saldo'], 'formato' => 'moeda', 'tom' => $b['projetos']['saldo'] < 0 ? 'danger' : 'neutral']] : [], 'Dinheiro de projetos, em conta à parte')
            ->texto('Texto para o grupo dos associados', $contas->textoParaAssociados($a->nome, $de, $ate, $b), true);
        $at = $contas->atrasados($biz, $a->nome);
        $t->tabela('atrasados', 'Mensalidades em atraso', ['nome' => 'Associado', 'meses' => ['Mensalidades', 'numero'], 'valor' => ['Valor', 'moeda'], 'mensagem' => 'Mensagem pronta'], array_map(fn ($x) => ['id' => $x['associada_id'], '_acoes' => $ed && $on('acordos') ? ['acordo'] : []] + $x, array_slice($at, 0, 200)), 'Ninguém em atraso.',
            ['acoes' => $ed && $on('acordos') ? [$this->acaoAcordo()] : [], 'ajuda' => count($at) > 200 ? 'Os 200 com mais meses em atraso, de '.count($at).'.' : null, 'novo' => $ed && $at !== [] ? T::fazer('mensagens', 'Copiar todas as mensagens', self::U.'/atrasados/mensagens') : null]);
        if ($on('acordos')) {
            $t->tabela('acordos', 'Acordos', ['nome' => 'Associado', 'total' => ['Total', 'moeda'], 'parcelas' => ['Parcelas', 'numero'], 'situacao' => 'Situação', 'dia' => ['Feito em', 'data']], DB::table('assoc_acordos as x')->join('assoc_associadas as s', 's.id', '=', 'x.associada_id')->join('contacts as c', 'c.id', '=', 's.contact_id')->where('x.business_id', $biz)->orderByDesc('x.id')->limit(100)
                ->get(['x.id', 'c.name as nome', 'x.total', 'x.parcelas', 'x.situacao', DB::raw('DATE(x.created_at) as dia')])->map(fn ($x) => ['total' => (float) $x->total, '_acoes' => $ed && $x->situacao === 'vigente' ? ['desfazer'] : []] + (array) $x)->all(), 'Nenhum acordo.',
                ['acoes' => [T::fazer('desfazer', 'Desfazer', self::U.'/acordos/{id}/desfazer', [], ['perigo' => true, 'confirmar' => 'As parcelas abertas saem e o que falta volta para as mensalidades antigas.'])]]);
        }
        if ($on('conselho')) {
            $t->tabela('pareceres', 'Parecer do conselho fiscal', ['periodo' => 'Período', 'conclusao' => 'Conclusão', 'quem' => 'Concordaram', 'situacao' => ['Situação', 'selo']], DB::table('assoc_pareceres')->where('business_id', $biz)->where('associacao_id', $a->id)->orderByDesc('id')->limit(50)->get()->map(function ($p) use ($ed) {
                $as = json_decode((string) $p->assinaturas, true);

                return ['id' => $p->id, 'periodo' => Carbon::parse($p->de)->format('d/m/Y').' a '.Carbon::parse($p->ate)->format('d/m/Y'), 'conclusao' => ['aprovar' => 'Aprovar', 'ressalvas' => 'Aprovar com ressalvas', 'reprovar' => 'Não aprovar'][$p->conclusao],
                    'quem' => implode(', ', array_map(fn ($x) => $x['nome'].' em '.Carbon::parse($x['quando'])->format('d/m/Y H:i'), $as)) ?: 'ninguém ainda', 'situacao' => $p->concluido_em !== null ? T::selo('Concluído', 'success') : T::selo(count($as).' de '.$p->assinaturas_minimas, 'warning'), '_acoes' => $ed && $p->concluido_em === null ? ['concordar'] : []];
            })->all(), 'Nenhum parecer.', ['novo' => $ed ? T::fazer('parecer', 'Abrir parecer', self::U.'/pareceres', [T::campo('de', 'De', 'data', true), T::campo('ate', 'Até', 'data', true), T::campo('conclusao', 'Conclusão', 'opcao', true, T::opcoes(['aprovar' => 'Aprovar', 'ressalvas' => 'Aprovar com ressalvas', 'reprovar' => 'Não aprovar'])), T::campo('texto', 'Ressalvas ou observação', 'texto_longo')]) : null,
                'acoes' => [T::fazer('concordar', 'Concordo', self::U.'/pareceres/{id}/concordar', [], ['confirmar' => 'O seu nome e a hora ficam registrados. Só conselheiro deve concordar, com a própria conta.'])]]);
        }
        if ($on('contribuicao')) {
            $t->tabela('contribuicoes', 'Contribuição das filiadas', ['nome' => 'Associação', 'mes' => 'Mês', 'associados' => ['Associados', 'numero'], 'valor' => ['Valor', 'moeda'], 'vence' => ['Vence', 'data']], DB::table('assoc_contribuicoes as x')->join('assoc_associacoes as s', 's.id', '=', 'x.associacao_id')->where('x.business_id', $biz)->orderByDesc('x.id')->limit(200)
                ->get(['x.id', 's.nome', 'x.competencia as mes', 'x.associados', 'x.valor', 'x.vence_em as vence'])->map(fn ($x) => ['valor' => (float) $x->valor] + (array) $x)->all(), 'Nenhuma contribuição lançada.', ['novo' => $ed ? T::fazer('contribuicao', 'Lançar o mês', self::U.'/contribuicoes', [T::campo('mes', 'Qualquer dia do mês', 'data', true, ['padrao' => today()->toDateString()])], ['confirmar' => 'Lança uma por associação filiada no Financeiro. Repetir não duplica.']) : null]);
        }
        $c = $a->transparencia_codigo;
        if (! $on('transparencia') && $c !== null) {
            $t->texto('Página de transparência', 'Fora do ar, porque a função está desligada. Se ligar de novo, ela volta no mesmo endereço, a não ser que você feche aqui.');
            $ed && $t->formulario('Fechar a página', T::fazer('transparencia', 'Fechar', self::U.'/transparencia', [], ['confirmar' => 'O endereço deixa de valer de vez.']));
        }
        if ($on('transparencia')) {
            $t->texto('Página de transparência', $c !== null ? route('associacoes.transparencia', $c) : 'Fechada. Mostra diretoria, parcerias com o poder público e contas aprovadas pelo conselho.', $c !== null);
            $ps = $contas->parcerias($biz);
            $ps !== [] && $t->tabela('parcerias', 'Parcerias que aparecem na página', ['titulo' => 'Parceria', 'instrumento' => 'Instrumento', 'falta' => ['O que falta', 'selo']], array_map(fn ($x) => ['falta' => $x['faltam'] === [] ? T::selo('Completa', 'success') : T::selo('Falta '.implode(', ', $x['faltam']), 'warning'), '_acoes' => $ed ? ['parceria'] : []] + $x['form'] + $x, $ps), '', [
                'ajuda' => 'A Lei 13.019/2014, art. 11, pede cada um destes itens.', 'acoes' => [T::fazer('parceria', 'Completar', self::U.'/parcerias/{id}', [T::campo('assinado_em', 'Assinada em', 'data'),
                    T::campo('prestacao_analise_ate', 'Prazo do órgão para analisar a prestação', 'data'), T::campo('prestacao_resultado', 'Resultado da análise', 'opcao', false, T::opcoes(['' => 'Ainda sem resultado'] + \Modules\Captacao\Services\ExecucaoDoProjeto::RESULTADOS)), T::campo('prestacao_analisada_em', 'Resultado em', 'data'),
                    T::campo('equipe_total', 'Total pago à equipe com o dinheiro da parceria', 'moeda', false, ['ajuda' => 'Escreva 0 se ninguém da equipe é pago pela parceria.']), T::campo('equipe', 'Funções e quanto cada uma recebe', 'texto_longo', false, ['ajuda' => 'Uma por linha, assim: Coordenação; 2500,00. Sem nome de pessoa.'])])]]);
            $ed && $t->formulario($c !== null ? 'Fechar a página' : 'Publicar a página', T::fazer('transparencia', $c !== null ? 'Fechar' : 'Publicar', self::U.'/transparencia', [], ['confirmar' => $c !== null ? 'O endereço deixa de funcionar.' : 'Qualquer pessoa com o endereço vai ver.']));
        }

        return $t->resposta();
    }

    public function assembleias(Request $r): Response
    {
        $biz = $this->empresa($r);
        $ed = $this->edita($r);
        $ids = $this->fichas($r)->pluck('id');
        $on = fn (string $x) => $this->ligada($r, $x);
        $lista = DB::table('assoc_assembleias')->where('business_id', $biz)->whereIn('associacao_id', $ids)->orderByDesc('data')->limit(50)->get();
        $t = $this->tela($r, 'Assembleia e votação', $this->abas($r), self::U.'/assembleias')
            ->tabela('assembleias', 'Assembleias', ['data' => ['Quando', 'data_hora'], 'segunda' => 'Segunda convocação', 'aptos' => ['Podem votar', 'numero'], 'presentes' => ['Presentes', 'numero'], 'situacao' => ['Situação', 'selo']], $lista->map(fn ($x) => ['id' => $x->id, 'data' => $x->data, 'segunda' => $x->segunda_em !== null ? Carbon::parse($x->segunda_em)->format('H:i') : '—',
                'aptos' => $x->aptos_congelados ?? CategoriasEValores::aptos($biz, (int) $x->associacao_id, Carbon::parse($x->data))->count(), 'presentes' => DB::table('assoc_assembleia_presencas')->where('assembleia_id', $x->id)->count(),
                'situacao' => $x->situacao === 'convocada' && $x->convocacao !== null ? T::selo('Aberta na '.$x->convocacao.'ª convocação', 'info') : T::selo(ucfirst((string) $x->situacao), $x->situacao === 'realizada' ? 'success' : 'neutral'),
                '_acoes' => array_merge(['lista'], $ed && $on('convocacao') && $x->situacao === 'convocada' && $x->convocacao === null ? ['instalar'] : [])])->all(), 'Nenhuma assembleia.', ['ajuda' => 'Convocar, marcar presença e fazer a ata continua em Assembleias.', 'acoes' => [
                    T::fazer('lista', 'Lista de quem pode votar', self::U.'/assembleias/{id}/aptos.csv', [], ['metodo' => 'baixar']), T::fazer('instalar', 'Abrir a assembleia', self::U.'/assembleias/{id}/instalar', [], ['confirmar' => 'O sistema confere o quórum da primeira ou da segunda convocação.'])]]);
        if ($on('votacao')) {
            $t->tabela('votacoes', 'Votações', ['titulo' => 'Votação', 'tipo' => 'Tipo', 'abre' => ['Abre', 'data_hora'], 'fecha' => ['Fecha', 'data_hora'], 'votaram' => 'Votaram', 'resultado' => 'Resultado'], DB::table('assoc_votacoes')->where('business_id', $biz)->whereIn('associacao_id', $ids)->orderByDesc('id')->limit(50)->get()->map(function ($v) use ($ed) {
                $n = DB::table('assoc_votacao_eleitores')->where('votacao_id', $v->id)->selectRaw('COUNT(*) as t, SUM(votou) as v')->first();
                $op = json_decode((string) $v->opcoes, true);
                $res = $v->resultado !== null ? json_decode((string) $v->resultado, true) : null;

                return ['id' => $v->id, 'titulo' => $v->titulo, 'tipo' => ($v->tipo === 'eleicao' ? 'Eleição' : 'Item de pauta').($v->secreta ? ', voto secreto' : ', voto aberto'), 'abre' => $v->abre_em, 'fecha' => $v->fecha_em, 'votaram' => (int) $n->v.' de '.$n->t,
                    'resultado' => $res === null ? '—' : implode(' · ', array_map(fn ($o, $q) => ($op[$o]['nome'] ?? 'Em branco').': '.$q, array_keys($res['votos']), $res['votos'])).($res['empate'] ? ' · empate' : ''), '_acoes' => ! $ed ? [] : ($res === null ? ['links', 'apurar'] : ['recibos'])];
            })->all(), 'Nenhuma votação.', ['novo' => $ed ? T::fazer('votacao', 'Abrir votação', self::U.'/votacoes', array_merge($this->campoFicha($r), [T::campo('titulo', 'O que se vota', 'texto', true), T::campo('tipo', 'Tipo', 'opcao', true, T::opcoes(['item' => 'Item de pauta', 'eleicao' => 'Eleição de chapa'])),
                T::campo('opcoes', 'Opções, uma por linha', 'texto_longo', true, ['ajuda' => 'Na eleição, escreva o nome da chapa, dois-pontos e os integrantes.']), T::campo('secreta', 'Voto secreto', 'sim_nao'), T::campo('abre_em', 'Abre em', 'data_hora', true), T::campo('fecha_em', 'Fecha em', 'data_hora', true),
                T::campo('assembleia_id', 'Assembleia', 'opcao', false, T::opcoes(['' => 'Nenhuma'] + $lista->where('situacao', 'convocada')->mapWithKeys(fn ($x) => [$x->id => Carbon::parse($x->data)->format('d/m/Y H:i')])->all()) + ['ajuda' => 'O resultado vai para a ata.'])])) : null,
                'acoes' => [T::fazer('links', 'Links de voto', self::U.'/votacoes/{id}/links', [], ['confirmar' => 'Um link por pessoa que ainda não votou. Gerar de novo troca os links antigos.']), T::fazer('apurar', 'Apurar', self::U.'/votacoes/{id}/apurar', [], ['confirmar' => 'O resultado não muda depois.']), T::fazer('recibos', 'Lista de recibos', self::U.'/votacoes/{id}/recibos')]]);
        }

        return $t->resposta();
    }

    public function aptosCsv(Request $r, int $id): StreamedResponse
    {
        $biz = $this->empresa($r);
        $x = DB::table('assoc_assembleias')->where('business_id', $biz)->whereIn('associacao_id', $this->fichas($r)->pluck('id'))->where('id', $id)->first();
        abort_if($x === null, 404);
        $nomes = CategoriasEValores::aptos($biz, (int) $x->associacao_id, Carbon::parse($x->data))->join('contacts', 'contacts.id', '=', 'assoc_associadas.contact_id')->orderBy('contacts.name')->toBase()->pluck('contacts.name');

        return response()->streamDownload(function () use ($nomes) {
            $s = fopen('php://output', 'w');
            fwrite($s, "\xEF\xBB\xBF");
            fputcsv($s, ['Nome', 'Assinatura'], ';', '"', '');
            foreach ($nomes as $n) {
                fputcsv($s, [preg_match('/^[=+\-@]/', (string) $n) === 1 ? "'".$n : $n, ''], ';', '"', '');
            }
            fclose($s);
        }, 'quem-pode-votar.csv', ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    public function eventos(Request $r): Response
    {
        $this->exigirLigada($r, 'eventos');
        $biz = $this->empresa($r);
        $ed = $this->edita($r);
        $l = DB::table('assoc_eventos')->where('business_id', $biz)->whereIn('associacao_id', $this->fichas($r)->pluck('id'))->orderByDesc('inicio')->limit(50)->get();
        $ev = $this->numero($r->query('evento')) ?? (int) ($l->first()->id ?? 0);
        $t = $this->tela($r, 'Eventos', $this->abas($r), self::U.'/eventos')->tabela('eventos', 'Eventos', ['titulo' => 'Evento', 'inicio' => ['Quando', 'data_hora'], 'vagas' => 'Vagas', 'link' => 'Link de inscrição', 'situacao' => ['Situação', 'selo']], $l->map(function ($e) use ($ed) {
            $n = DB::table('assoc_evento_inscricoes')->where('evento_id', $e->id)->selectRaw("SUM(situacao IN ('inscrita', 'presente')) as i, SUM(situacao = 'espera') as f")->first();
            $aberto = $e->cancelado_em === null && Carbon::parse($e->inicio)->isFuture();

            return ['id' => $e->id, 'titulo' => ['texto' => $e->titulo, 'href' => self::U.'/eventos?evento='.$e->id], 'inicio' => $e->inicio, 'vagas' => (int) $n->i.($e->vagas !== null ? ' de '.$e->vagas : '').((int) $n->f > 0 ? ' · '.$n->f.' na espera' : ''), 'link' => $aberto ? route('associacoes.evento', $e->codigo) : '—',
                'situacao' => $e->cancelado_em !== null ? T::selo('Cancelado', 'danger') : ($aberto ? T::selo('Aberto', 'success') : T::selo('Encerrado')), '_acoes' => $ed && $aberto ? ['cancelar'] : []];
        })->all(), 'Nenhum evento.', ['novo' => $ed ? T::fazer('evento', 'Novo evento', self::U.'/eventos', array_merge($this->campoFicha($r), [T::campo('titulo', 'Nome', 'texto', true), T::campo('inicio', 'Quando', 'data_hora', true), T::campo('local', 'Local'), T::campo('vagas', 'Vagas', 'inteiro', false, ['ajuda' => 'Em branco não tem limite.']), T::campo('so_associados', 'Só para associados', 'sim_nao', false, ['padrao' => true])])) : null,
            'acoes' => [T::fazer('cancelar', 'Cancelar', self::U.'/eventos/{id}/cancelar', [], ['perigo' => true, 'confirmar' => 'O link para de funcionar. Avise os inscritos.'])]]);
        if ($l->contains('id', $ev)) {
            $t->tabela('inscritos', 'Inscritos em '.$l->firstWhere('id', $ev)->titulo, ['nome' => 'Nome', 'final' => 'Celular', 'situacao' => 'Situação'], DB::table('assoc_evento_inscricoes')->where('business_id', $biz)->where('evento_id', $ev)->orderByRaw("FIELD(situacao, 'presente', 'inscrita', 'espera', 'cancelada')")->orderBy('id')->get()->map(fn ($i) => ['id' => $i->id, 'nome' => $i->nome,
                'final' => $i->celular !== null ? 'final '.substr(Crypt::decryptString($i->celular), -4) : '—', 'situacao' => ['inscrita' => 'Inscrita', 'espera' => 'Na espera', 'cancelada' => 'Cancelou', 'presente' => 'Veio'][$i->situacao] ?? $i->situacao, '_acoes' => ! $ed ? [] : match ($i->situacao) { 'inscrita' => ['presente', 'tirar'], 'espera' => ['tirar'], default => [] }])->all(), 'Ninguém inscrito.',
                ['acoes' => [T::fazer('presente', 'Veio', self::U.'/inscricoes/{id}/presenca'), T::fazer('tirar', 'Cancelar inscrição', self::U.'/inscricoes/{id}/cancelar', [], ['confirmar' => 'O primeiro da espera entra no lugar.'])]]);
        }

        return $t->resposta();
    }

    public function doacoes(Request $r, DoacoesDaAssociacao $s): Response
    {
        $this->exigirLigada($r, 'doacoes');
        abort_unless($this->tudo($r), 403);
        $biz = $this->empresa($r);
        $ed = $this->edita($r);
        $fal = array_column($s->falhas($biz), null, 'id');

        return $this->tela($r, 'Doações', $this->abas($r), self::U.'/doacoes', 'Doação não é dívida: a que não chegou não vira cobrança.')
            ->tabela('previstas', 'Para chegar', ['nome' => 'Doador', 'valor' => ['Valor', 'moeda'], 'dia' => ['Prevista para', 'data'], 'aviso' => ['Aviso', 'selo']], DB::table('assoc_doacoes as x')->join('assoc_doadores as d', 'd.id', '=', 'x.doador_id')->join('contacts as c', 'c.id', '=', 'd.contact_id')->where('x.business_id', $biz)->whereNull('x.recebida_em')->orderBy('x.prevista_para')->limit(200)
                ->get(['x.id', 'c.name as nome', 'x.valor', 'x.prevista_para as dia'])->map(fn ($x) => ['valor' => (float) $x->valor, 'aviso' => isset($fal[$x->id]) ? T::selo('Não chegou', 'warning') : null, '_acoes' => $ed ? ['receber'] : []] + (array) $x)->all(), 'Nada previsto.', ['novo' => $ed ? T::fazer('doador', 'Nova doação', self::U.'/doadores', array_merge($this->campoFicha($r), [T::campo('contact_id', 'Doador', 'busca', true, ['busca' => self::U.'/contatos.json']), T::campo('valor', 'Valor', 'moeda', true), T::campo('mensal', 'Doa todo mês', 'sim_nao'), T::campo('dia', 'Dia do mês', 'inteiro', false, ['ajuda' => 'De 1 a 28, na doação mensal.'])])) : null,
                'acoes' => [T::fazer('receber', 'Chegou', self::U.'/doacoes/{id}/receber', [T::campo('valor', 'Valor que chegou', 'moeda', false, ['ajuda' => 'Em branco usa o previsto.']), T::campo('meio', 'Como', 'opcao', true, ['padrao' => 'pix'] + T::opcoes(self::MEIOS))])]])
            ->tabela('doadores', 'Doadores', ['nome' => 'Doador', 'valor' => ['Valor', 'moeda'], 'tipo' => 'Tipo', 'desde' => ['Desde', 'data'], 'total' => ['Já doou', 'moeda']], DB::table('assoc_doadores as d')->join('contacts as c', 'c.id', '=', 'd.contact_id')->where('d.business_id', $biz)->orderBy('c.name')->limit(500)
                ->get(['d.id', 'c.name as nome', 'd.valor', 'd.mensal', 'd.dia', 'd.desde', 'd.parou_em', DB::raw('(SELECT COALESCE(SUM(valor), 0) FROM assoc_doacoes z WHERE z.doador_id = d.id AND z.recebida_em IS NOT NULL) as total')])->map(fn ($x) => ['valor' => (float) $x->valor, 'total' => (float) $x->total, 'tipo' => $x->parou_em !== null ? 'Parou em '.Carbon::parse($x->parou_em)->format('d/m/Y') : ($x->mensal ? 'Todo mês, dia '.$x->dia : 'Avulsa'),
                    '_acoes' => array_merge($x->total > 0 ? ['anual'] : [], $ed && $x->mensal && $x->parou_em === null ? ['parar'] : [])] + (array) $x)->all(), 'Nenhum doador.', ['acoes' => [T::fazer('anual', 'Recibo do ano', self::U.'/doadores/{id}/recibo', [T::campo('ano', 'Ano', 'inteiro', true, ['padrao' => (int) now()->year])]), T::fazer('parar', 'Parou de doar', self::U.'/doadores/{id}/parar', [], ['confirmar' => 'As próximas previstas saem da lista.'])]])
            ->resposta();
    }

    public function voluntarios(Request $r): Response
    {
        $this->exigirLigada($r, 'voluntarios');
        $ed = $this->edita($r);

        return $this->tela($r, 'Voluntários', $this->abas($r), self::U.'/voluntarios')->tabela('voluntarios', 'Voluntários', ['nome' => 'Nome', 'atividade' => 'O que faz', 'termo' => ['Termo', 'selo'], 'horas' => ['Horas', 'numero']], DB::table('assoc_voluntarios as v')->where('business_id', $this->empresa($r))->whereIn('associacao_id', $this->fichas($r)->pluck('id'))->orderBy('nome')->limit(500)
            ->get(['id', 'nome', 'atividade', 'termo_aceito_em', DB::raw('(SELECT COALESCE(SUM(horas), 0) FROM assoc_voluntario_horas h WHERE h.voluntario_id = v.id) as horas')])->map(fn ($v) => ['id' => $v->id, 'nome' => $v->nome, 'atividade' => $v->atividade, 'horas' => (float) $v->horas, 'termo' => $v->termo_aceito_em !== null ? T::selo('Aceito em '.Carbon::parse($v->termo_aceito_em)->format('d/m/Y'), 'success') : T::selo('Falta aceitar', 'warning'),
                '_acoes' => $ed && $v->termo_aceito_em !== null ? ['horas', 'certificado'] : []])->all(), 'Nenhum voluntário.', ['ajuda' => 'A Lei 9.608/1998 pede o termo antes de começar.', 'novo' => $ed ? T::fazer('voluntario', 'Novo voluntário', self::U.'/voluntarios', array_merge($this->campoFicha($r), [T::campo('nome', 'Nome', 'texto', true), T::campo('atividade', 'O que vai fazer', 'texto', true)])) : null,
                    'acoes' => [T::fazer('horas', 'Lançar horas', self::U.'/voluntarios/{id}/horas', [T::campo('dia', 'Dia', 'data', true, ['padrao' => today()->toDateString()]), T::campo('horas', 'Horas', 'moeda', true), T::campo('o_que', 'O que fez', 'texto', true)]), T::fazer('certificado', 'Certificado', self::U.'/voluntarios/{id}/certificado', [T::campo('de', 'De', 'data', true), T::campo('ate', 'Até', 'data', true)])]])->resposta();
    }

    public function historico(Request $r): Response
    {
        abort_unless($this->edita($r) && $this->tudo($r), 403);
        [$de, $ate] = $this->periodo($r);
        $o = (string) $r->query('o', '');
        $p = DB::table('assoc_trilha as t')->leftJoin('users as u', 'u.id', '=', 't.user_id')->where('t.business_id', $this->empresa($r))->whereBetween('t.created_at', [$de->copy()->startOfDay(), $ate->copy()->endOfDay()])->when($o !== '', fn ($q) => $q->where('t.sujeito', $o))
            ->orderByDesc('t.id')->paginate(50, ['t.*', 'u.first_name', 'u.last_name'], 'pagina');
        $m = fn ($j) => $j === null ? '—' : mb_strimwidth(implode(' · ', array_map(fn ($k, $v) => $k.': '.(is_array($v) ? json_encode($v, JSON_UNESCAPED_UNICODE) : ($v ?? 'vazio')), array_keys($d = (array) json_decode((string) $j, true)), $d)), 0, 300, '…');

        return $this->tela($r, 'Histórico', $this->abas($r), self::U.'/historico', 'Quem mudou associado, valor ou documento, com o antes e o depois. Não dá para apagar nem editar.')
            ->filtros([T::campo('de', 'De', 'data'), T::campo('ate', 'Até', 'data'), T::campo('o', 'O quê', 'opcao', false, T::opcoes(['' => 'Tudo', 'associado' => 'Associado', 'associacao' => 'Associação', 'documento' => 'Documento', 'categoria' => 'Categoria', 'acordo' => 'Acordo', 'votacao' => 'Votação', 'parecer' => 'Parecer']))], ['de' => $de->toDateString(), 'ate' => $ate->toDateString(), 'o' => $o])
            ->tabela('trilha', 'Mudanças', ['quando' => ['Quando', 'data_hora'], 'quem' => 'Quem', 'o_que' => 'O quê', 'antes' => 'Antes', 'depois' => 'Depois'], collect($p->items())->map(fn ($x) => ['id' => $x->id, 'quando' => $x->created_at, 'quem' => $x->user_id !== null ? trim($x->first_name.' '.$x->last_name) : 'Sistema ou a própria pessoa', 'o_que' => $x->sujeito.' '.$x->sujeito_id.': '.str_replace('_', ' ', $x->acao), 'antes' => $m($x->antes), 'depois' => $m($x->depois)])->all(), 'Nenhuma mudança no período.', ['paginacao' => T::paginacao($p)])->resposta();
    }

    public function funcoes(Request $r, FuncoesDaEmpresa $f): Response
    {
        abort_unless($this->edita($r) && $this->tudo($r), 403);
        $t = T::funcoes($f, $this->empresa($r), 'associacoes', self::U.'/funcoes', true)->abas($this->abas($r), self::U.'/funcoes');
        if ($this->ligada($r, 'perfis')) {
            $t->formulario('Perfis prontos', T::fazer('papeis', 'Criar os perfis', self::U.'/perfis', [], ['confirmar' => 'Cria '.implode(', ', array_column(PerfisDaAssociacao::PERFIS, 'rotulo')).'. Depois escolha o perfil de cada pessoa em Usuários.']));
        }

        return $t->resposta();
    }

    public function contatosJson(Request $r): JsonResponse
    {
        abort_unless($this->edita($r), 403);

        return $this->contatos($this->empresa($r), (string) $r->query('q', ''));
    }

    // ------------------------------------------------------------------

    /** @return list<array<string, mixed>> */
    private function exclusoes(Request $r, bool $ed): array
    {
        return DB::table('assoc_exclusoes as x')->join('assoc_associadas as a', 'a.id', '=', 'x.associada_id')->join('contacts as c', 'c.id', '=', 'a.contact_id')->where('x.business_id', $this->empresa($r))->whereIn('a.associacao_id', $this->fichas($r)->pluck('id'))->whereNull('x.encerrada_em')->orderBy('x.id')->get(['x.*', 'c.name'])
            ->map(fn ($x) => ['id' => $x->id, 'nome' => $x->name, 'motivo' => $ed ? Crypt::decryptString($x->motivo) : 'só para a diretoria', 'prazo' => $x->decisao === null ? $x->defesa_ate : $x->recurso_ate,
                'etapa' => T::selo($x->decisao === null ? ($x->defesa === null ? 'Prazo de defesa' : 'Defesa entregue') : ($x->recurso === null ? 'Prazo de recurso' : 'Recurso entregue'), 'warning'),
                '_acoes' => ! $ed ? [] : ($x->decisao === null ? ['defesa', 'decidir'] : ($x->recurso === null ? ['recurso', 'concluir'] : ['concluir']))])->all();
    }

    /** @return Builder<Associada> */
    private function associados(Request $r): Builder
    {
        $q = Associada::query()->join('contacts', 'contacts.id', '=', 'assoc_associadas.contact_id')->where('assoc_associadas.business_id', $this->empresa($r));

        return $this->acesso->restringir($q, $this->pessoa($r));
    }

    /**
     * @param  Builder<Associada>  $q
     * @param  array<string, mixed>  $f
     * @return Builder<Associada>
     */
    private function filtrar(Builder $q, array $f): Builder
    {
        $like = fn ($v) => '%'.addcslashes((string) $v, '%_\\').'%';

        return $q->when($f['q'] ?? null, fn ($x, $v) => $x->where('contacts.name', 'like', $like($v)))->when($f['situacao'] ?? null, fn ($x, $v) => $x->where('assoc_associadas.situacao', $v))
            ->when($f['cidade'] ?? null, fn ($x, $v) => $x->where('contacts.city', 'like', $like($v)))->when($f['interesse'] ?? null, fn ($x, $v) => $x->whereJsonContains('interesses', mb_strtolower(trim((string) $v))))->when($f['categoria'] ?? null, fn ($x, $v) => $x->where('categoria_id', (int) $v));
    }

    /** @return array<int, string> */
    private function categorias(Request $r): array
    {
        return DB::table('assoc_categorias')->where('business_id', $this->empresa($r))->whereIn('associacao_id', $this->fichas($r)->pluck('id'))->where('ativa', true)->orderBy('nome')->pluck('nome', 'id')->all();
    }

    /** @var \Illuminate\Support\Collection<int, Associacao>|null */
    private $fichas = null;

    /** @return \Illuminate\Support\Collection<int, Associacao> */
    private function fichas(Request $r)
    {
        return $this->fichas ??= $this->acesso->restringir(Associacao::query(), $this->pessoa($r), 'id')->where('business_id', $this->empresa($r))->where('situacao', '!=', 'desligada')->orderBy('id')->get();
    }

    private function ficha(Request $r): ?Associacao
    {
        return $this->fichas($r)->first();
    }

    /** @return list<array<string, mixed>> escolher a associação só quando há mais de uma */
    private function campoFicha(Request $r): array
    {
        $f = $this->fichas($r);

        return $f->count() > 1 ? [T::campo('associacao_id', 'Associação', 'opcao', true, T::opcoes($f->pluck('nome', 'id')->all()))] : [];
    }

    protected function edita(Request $r): bool
    {
        return $this->pessoa($r)->can(AssociacoesAcesso::PERMISSAO_EDITAR);
    }

    /** Dinheiro e histórico são da empresa inteira: quem alcança só uma ficha não vê o total. */
    protected function tudo(Request $r): bool
    {
        return $this->acesso->associacoesVisiveis($this->pessoa($r)) === null;
    }

    /** @return array<string, mixed> */
    private function acaoAcordo(): array
    {
        return T::fazer('acordo', 'Acordo de atrasados', self::U.'/associados/{id}/acordo', [T::campo('parcelas', 'Em quantas parcelas', 'inteiro', true, ['padrao' => 3]), T::campo('primeira', 'Primeira parcela', 'data', true)], ['confirmar' => 'As mensalidades vencidas saem e entram as parcelas, com o mesmo total.']);
    }

    /** O perfil da pessoa decide também cada botão: o que aparece na tela, funciona. */
    protected function tela(Request $r, string $titulo, array $abas, string $ativa, string $descricao = ''): T
    {
        $p = app(PerfisDaAssociacao::class);

        return $this->telaDeGestao($r, $titulo, $abas, $ativa, $descricao)->so(fn (string $url) => ! $p->barra($this->pessoa($r), $this->como($r, $url)));
    }

    private function podeTesouraria(Request $r): bool
    {
        return ! app(PerfisDaAssociacao::class)->barra($this->pessoa($r), $this->como($r, self::U.'/contas'));
    }

    /** @return list<array{0: string, 1: string}> */
    protected function abas(Request $r): array
    {
        $on = fn (string $f) => $this->ligada($r, $f);
        $tudo = $this->tudo($r);
        $l = array_filter([['Números', self::U], ['Associados', self::U.'/associados'], $tudo && ! ContasDaPessoa::limitada($this->empresa($r)) ? ['Contas', self::U.'/contas'] : null, ['Assembleia', self::U.'/assembleias'], $on('eventos') ? ['Eventos', self::U.'/eventos'] : null,
            $tudo && $on('doacoes') ? ['Doações', self::U.'/doacoes'] : null, $on('voluntarios') ? ['Voluntários', self::U.'/voluntarios'] : null,
            $tudo && $on('alimentos') && ($this->pessoa($r)->can(AlimentosDoados::PERMISSAO) || $this->pessoa($r)->can(AlimentosDoados::PERMISSAO_FAMILIAS)) ? ['Alimentos', self::U.'/alimentos'] : null,
            $tudo && $on('emprestimos') && $this->edita($r) ? ['Empréstimos', self::U.'/emprestimos'] : null, $tudo && $this->edita($r) ? ['Histórico', self::U.'/historico'] : null, $tudo && $this->edita($r) ? ['Funções', self::U.'/funcoes'] : null]);
        $p = app(PerfisDaAssociacao::class);

        return array_values(array_filter($l, fn ($a) => ! $p->barra($this->pessoa($r), $this->como($r, $a[1]))));
    }

    /** O mesmo pedido em outro endereço, para perguntar ao perfil se a pessoa abriria. */
    private function como(Request $r, string $caminho): Request
    {
        $x = Request::create($caminho);
        $x->setLaravelSession($r->session());

        return $x;
    }
}
