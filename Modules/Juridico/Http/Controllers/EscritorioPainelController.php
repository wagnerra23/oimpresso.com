<?php

declare(strict_types=1);

namespace Modules\Juridico\Http\Controllers;

use App\Services\Acesso\ContasDaPessoa;
use App\Services\Funcoes\FuncoesDaEmpresa;
use App\Support\Telas\ComTelaDeGestao;
use App\Support\Telas\TelaDeGestao as T;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Inertia\Response;
use Modules\Juridico\Entities\Caso;
use Modules\Juridico\Entities\Prazo;
use Modules\Juridico\Services\Escritorio\EquipeDoEscritorio;
use Modules\Juridico\Services\Escritorio\HonorariosDoCaso;
use Modules\Juridico\Services\Escritorio\NumeroCnj;
use Modules\Juridico\Services\Escritorio\PainelDoEscritorio;
use Modules\Juridico\Services\Escritorio\ProcessosDoCaso;
use Modules\Juridico\Services\Escritorio\PublicacoesDoDiario;
use Modules\Juridico\Services\JuridicoAcesso;
use Modules\Juridico\Services\RegistroDeAcesso;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Gestão do escritório (US-JURIDICO-030): painel, quadro por etapa, publicações, prazos, dinheiro, equipe,
 * cadastros e a gestão de cada caso. Aqui só se lê; grava o {@see EscritorioAcoesController}. Toda lista
 * passa pelo alcance da pessoa: caso sigiloso, atrás de barreira ou de outra unidade não aparece.
 */
class EscritorioPainelController extends Controller
{
    use ComTelaDeGestao;

    public const U = '/juridico/escritorio/gestao';

    public const MEIOS = ['pix' => 'Pix', 'dinheiro' => 'Dinheiro', 'transferencia' => 'Transferência', 'cartao_debito' => 'Cartão de débito', 'cartao_credito' => 'Cartão de crédito'];

    public const RISCOS = ['' => 'Sem classificação', 'provavel' => 'Provável', 'possivel' => 'Possível', 'remoto' => 'Remoto'];

    public function __construct(private readonly JuridicoAcesso $acesso, private readonly EquipeDoEscritorio $equipe, private readonly PainelDoEscritorio $painel) {}

    protected function area(): string
    {
        return 'juridico';
    }

    public function painel(Request $r): Response
    {
        $biz = $this->empresa($r);
        $dias = (int) $this->ajuste($r, 'parado', 'dias');
        $n = $this->painel->resumo($biz, $dias);
        $t = $this->tela($r, 'Gestão do escritório', $this->abas($r), self::U)->numeros([
            ['rotulo' => 'Casos abertos', 'valor' => $n['abertos'], 'formato' => 'numero'], ['rotulo' => 'Prazos vencidos', 'valor' => $n['vencidos'], 'formato' => 'numero', 'tom' => $n['vencidos'] > 0 ? 'danger' : 'neutral'], ['rotulo' => 'Vencem hoje', 'valor' => $n['hoje'], 'formato' => 'numero', 'tom' => $n['hoje'] > 0 ? 'warning' : 'neutral'],
            ['rotulo' => 'Vencem em 7 dias', 'valor' => $n['semana'], 'formato' => 'numero'], ['rotulo' => 'Publicações a tratar', 'valor' => $n['tratar'], 'formato' => 'numero', 'tom' => $n['tratar'] > 0 ? 'warning' : 'neutral'],
            ...($this->ligada($r, 'dupla_conferencia') ? [['rotulo' => 'Prazos sem segunda conferência', 'valor' => $n['sem_conferir'], 'formato' => 'numero']] : []),
        ])->tabela('carteira', 'Carteira por área', ['area' => 'Área', 'casos' => ['Casos', 'numero'], 'valor' => ['Valor das causas', 'moeda']], $this->painel->carteira(), 'Nenhum caso aberto.');
        $partes = [T::campo('contraria', 'Parte contrária'), T::campo('documento_contraria', 'CPF ou CNPJ dela')];
        $this->equipe->estagiario($this->pessoa($r)) || $t->acao(T::fazer('caso', 'Novo caso', self::U.'/casos', array_merge([T::campo('contact_id', 'Cliente', 'busca', true, ['busca' => self::U.'/clientes.json']), T::campo('titulo', 'Nome do caso', 'texto', true), T::campo('area', 'Área', 'opcao', true, T::opcoes((array) config('juridico.areas'))), T::campo('numero', 'Número do processo, se já houver'), T::campo('vara', 'Vara')], $partes,
            [T::campo('valor_causa', 'Valor da causa', 'moeda'), T::campo('ciente', 'Conferi o possível conflito de interesse', 'sim_nao', false, ['ajuda' => 'Marque só se o sistema avisar e você já tiver conferido.'])],
            $this->ligada($r, 'unidades') ? [T::campo('unidade_id', 'Unidade', 'opcao', false, T::opcoes(['' => 'A de quem abre'] + DB::table('jr_unidades')->where('business_id', $biz)->where('ativa', true)->pluck('nome', 'id')->all()))] : [])));
        $t->acao(T::fazer('conflito', 'Conferir conflito', self::U.'/conflito', array_merge([T::campo('cliente', 'Quem quer contratar', 'texto', true), T::campo('documento', 'CPF ou CNPJ')], $partes), ['confirmar' => 'Nome escrito de outro jeito não aparece: confira também pelo CPF ou CNPJ.']));
        if ($this->ligada($r, 'parado')) {
            $l = $this->painel->parados($dias)->orderByRaw('COALESCE(jr_casos.etapa_em, jr_casos.created_at)')->limit(100)->get();
            $nomes = $this->clientes($biz, $l);
            $t->tabela('parados', $n['parados'].' casos parados há mais de '.$dias.' dias', ['caso' => 'Caso', 'etapa' => 'Etapa', 'desde' => ['Desde', 'data']], $l->map(fn ($c) => ['id' => $c->id, 'caso' => $this->link($c, $nomes), 'etapa' => $this->etapa($c), 'desde' => substr((string) ($c->etapa_em ?? $c->created_at), 0, 10)])->all(), 'Nenhum caso parado.');
        }
        if ($this->equipe->gestor($this->pessoa($r))) {
            $x = $this->painel->risco();
            $t->tabela('risco', 'Risco e provisão', ['risco' => 'Chance de perda', 'casos' => ['Casos', 'numero'], 'valor' => ['Valor', 'moeda']], $x['por_risco'], '', ['ajuda' => 'Provisão: '.number_format($x['provisao'], 2, ',', '.').' (só o provável). A divulgar: '.number_format($x['divulgar'], 2, ',', '.').' (o possível).']);
            $t->formulario('Relatório para um cliente', T::fazer('relatorio', 'Montar', self::U.'/relatorio', [T::campo('contact_id', 'Cliente', 'busca', true, ['busca' => self::U.'/clientes.json']), T::campo('de', 'De', 'data', true, ['padrao' => now()->subMonth()->startOfMonth()->toDateString()]), T::campo('ate', 'Até', 'data', true, ['padrao' => today()->toDateString()])]), 'Traz a etapa de cada caso e o que você escreveu para o cliente no período.');
        }

        return $t->resposta();
    }

    public static function urlDaGestao(int $caso): string
    {
        return '/juridico/escritorio/casos/'.$caso.'/gestao';
    }

    /** Casos por etapa, em colunas. */
    public function quadro(Request $r): Response
    {
        $biz = $this->empresa($r);
        $de = $this->numero($r->query('quem'));
        $col = [];
        $etapas = (array) config('juridico.etapas');
        foreach ($etapas as $k => $e) {
            $q = $this->painel->abertos()->where(fn ($w) => $w->where('etapa', $k)->when($k === array_key_first($etapas), fn ($x) => $x->orWhereNull('etapa')))
                ->when($de, fn ($w) => $w->where(fn ($x) => $x->whereIn('jr_casos.id', DB::table('jr_equipes')->where('user_id', $de)->select('caso_id'))->orWhereIn('advogado_id', DB::table('jr_advogados')->where('user_id', $de)->select('id'))));
            $total = (clone $q)->count();
            $l = $q->orderBy('etapa_em')->limit(30)->get();
            $nomes = $this->clientes($biz, $l);
            $pz = Prazo::query()->where('business_id', $biz)->whereIn('caso_id', $l->pluck('id'))->whereNull('cumprido_em')->groupBy('caso_id')->pluck(DB::raw('MIN(vence_em)'), 'caso_id');
            $col[] = ['titulo' => $e['rotulo'], 'total' => $total, 'cartoes' => $l->map(fn ($c) => ['id' => $c->id, 'titulo' => $nomes[$c->contact_id] ?? '—', 'texto' => $c->titulo ?? (string) config('juridico.beneficios_alvo.'.$c->beneficio_alvo), 'href' => $this->urlDo($c),
                'selo' => isset($pz[$c->id]) ? T::selo('Prazo '.Carbon::parse($pz[$c->id])->format('d/m'), Carbon::parse($pz[$c->id])->isBefore(today()) ? 'danger' : 'neutral') : null])->all()];
        }

        return $this->tela($r, 'Quadro por etapa', $this->abas($r), self::U.'/quadro')->filtros([T::campo('quem', 'Quem cuida', 'opcao', false, T::opcoes(['' => 'Todos'] + $this->equipe->pessoas($biz)))], ['quem' => (string) ($de ?? '')])
            ->quadro('quadro', $col, T::fazer('mover', 'Mover', '/juridico/escritorio/casos/{id}/gestao/mover', [T::campo('etapa', 'Para', 'opcao', true, T::opcoes(array_map(fn ($e) => $e['rotulo'], $etapas)))]))->resposta();
    }

    public function publicacoes(Request $r, PublicacoesDoDiario $s): Response
    {
        $biz = $this->empresa($r);
        $sit = in_array($r->query('situacao'), ['tratar', 'tratada', 'descartada'], true) ? (string) $r->query('situacao') : 'tratar';
        $q = trim((string) $r->query('q', ''));
        $casos = $this->acesso->casosDoEscritorio()->select('jr_casos.id');
        $p = DB::table('jr_publicacoes')->where('business_id', $biz)->where('situacao', $sit)->where(fn ($w) => $w->whereNull('caso_id')->orWhereIn('caso_id', $casos))
            ->when($q !== '', fn ($w) => $w->where(fn ($x) => $x->where('texto', 'like', '%'.addcslashes($q, '%_\\').'%')->orWhere('numero', 'like', preg_replace('/\D/', '', $q).'_%')))->orderBy('publicada_em')->orderBy('id')->paginate(50, ['*'], 'pagina');
        $f = $this->ligada($r, 'diario');
        $semCaso = $s->processosSemCaso($biz);
        $campos = [T::campo('tipo', 'Contagem', 'opcao', true, ['padrao' => 'processual'] + T::opcoes(array_map(fn ($x) => $x['rotulo'], (array) config('juridico.tipos_prazo')))), T::campo('dias', 'Quantos dias', 'inteiro', true, ['padrao' => 15]), T::campo('descricao', 'O que fazer', 'texto', true)];
        $t = $this->tela($r, 'Publicações', $this->abas($r), self::U.'/publicacoes', 'Vale como publicada no primeiro dia útil depois da disponibilização, e o prazo começa no dia útil seguinte (CPC, art. 224).')
            ->filtros([T::campo('situacao', 'Situação', 'opcao', false, T::opcoes(['tratar' => 'A tratar', 'tratada' => 'Tratadas', 'descartada' => 'Descartadas'])), T::campo('q', 'Texto ou número')], ['situacao' => $sit, 'q' => $q])
            ->tabela('publicacoes', number_format($p->total(), 0, ',', '.').' publicações', ['publicada' => ['Publicada', 'data'], 'numero' => 'Processo', 'orgao' => 'Onde', 'texto' => 'Texto', 'como' => 'Tratamento'], collect($p->items())->map(fn ($x) => ['id' => $x->id, 'publicada' => $x->publicada_em, 'numero' => $x->caso_id !== null ? ['texto' => NumeroCnj::formatar($x->numero), 'href' => '/juridico/escritorio/casos/'.$x->caso_id.'/gestao'] : (NumeroCnj::formatar($x->numero) ?: '—'),
                'orgao' => trim($x->tribunal.' '.$x->orgao), 'texto' => mb_strimwidth($x->texto, 0, 400, '…'), 'como' => $x->como ?? '—', '_acoes' => $x->situacao !== 'tratar' ? [] : array_merge($x->caso_id !== null ? ['prazo'] : [], ['ciencia', 'descartar'])])->all(), $sit === 'tratar' ? 'Nada a tratar.' : 'Nenhuma.', ['paginacao' => T::paginacao($p), 'acoes' => [
                    T::fazer('prazo', 'Criar prazo', self::U.'/publicacoes/{id}/prazo', $campos), T::fazer('ciencia', 'Só ciência', self::U.'/publicacoes/{id}/ciencia'), T::fazer('descartar', 'Não é nosso', self::U.'/publicacoes/{id}/descartar', [T::campo('motivo', 'Por quê', 'texto', true)], ['perigo' => true])]]);
        if ($sit === 'tratar' && $p->total() > 1) {
            $t->formulario('Tratar todas deste filtro', T::fazer('lote', 'Tratar em lote', self::U.'/publicacoes/lote', array_merge([T::campo('q', 'Texto ou número que elas têm', 'texto', false, ['padrao' => $q]), T::campo('acao', 'O que fazer', 'opcao', true, T::opcoes(['prazo' => 'Criar prazo', 'ciencia' => 'Só ciência', 'descartar' => 'Não é nosso'])), T::campo('motivo', 'Motivo, se não é nosso')], array_map(fn ($c) => ['obrigatorio' => false] + $c, $campos)), ['confirmar' => 'Vale para até 1.000 publicações com este texto. A que não tem caso continua na lista.']));
        }
        if ($f) {
            $ult = DB::table('jr_advogados')->where('business_id', $biz)->where('situacao', 'ativo')->min('diario_ate');
            $t->formulario('Diário Eletrônico', T::fazer('buscar', 'Buscar agora', self::U.'/publicacoes/buscar'), $ult !== null ? 'Buscado com sucesso até '.Carbon::parse($ult)->format('d/m/Y').'.' : 'Ainda não buscado.');
        }
        $semCaso !== [] && $t->tabela('sem-caso', 'Processos no Diário que ainda não são casos', ['numero' => 'Processo', 'tribunal' => 'Tribunal'], array_map(fn ($n) => ['id' => $n, 'numero' => NumeroCnj::formatar($n), 'tribunal' => NumeroCnj::tribunal($n) ?? '—'], array_slice($semCaso, 0, 100)), '', ['ajuda' => count($semCaso).' ao todo. Abra o caso com o número e as publicações entram nele.']);

        return $t->resposta();
    }

    public function prazos(Request $r): Response
    {
        $biz = $this->empresa($r);
        $quem = $this->numero($r->query('quem'));
        $casos = $this->painel->abertos()->select('jr_casos.id');
        $p = Prazo::query()->where('business_id', $biz)->whereIn('caso_id', $casos)->whereNull('cumprido_em')->when($quem, fn ($q) => $q->where('responsavel_id', $quem))->orderBy('vence_em')->paginate(50, ['*'], 'pagina');
        $cs = Caso::query()->whereIn('id', collect($p->items())->pluck('caso_id'))->get()->keyBy('id');
        $nomes = $this->clientes($biz, $cs->values());
        $gente = $this->equipe->pessoas($biz);
        $est = $this->equipe->estagiario($this->pessoa($r));
        $eu = (int) $this->pessoa($r)->id;
        $k = DB::table('jr_compromissos')->where('business_id', $biz)->where(fn ($w) => $w->whereNull('caso_id')->orWhereIn('caso_id', $casos))->whereNull('feito_em')->whereNull('cancelado_em')->when($quem, fn ($q) => $q->where('responsavel_id', $quem))->where('inicio', '>=', now()->subDays(30))->orderBy('inicio')->limit(200)->get();

        return $this->tela($r, 'Prazos e compromissos', $this->abas($r), '/juridico/escritorio/prazos')->filtros([T::campo('quem', 'Quem cuida', 'opcao', false, T::opcoes(['' => 'Todos'] + $gente))], ['quem' => (string) ($quem ?? '')])
            ->tabela('prazos', $p->total() === 1 ? '1 prazo aberto' : $p->total().' prazos abertos', ['vence' => ['Vence', 'data'], 'aviso' => ['Aviso', 'selo'], 'caso' => 'Caso', 'descricao' => 'O que fazer', 'quem' => 'Quem cuida', 'conferido' => 'Conferência'], collect($p->items())->map(fn ($x) => ['id' => $x->id, 'vence' => $x->vence_em->toDateString(), 'aviso' => self::aviso($x->vence_em), 'caso' => $this->link($cs[$x->caso_id], $nomes), 'descricao' => $x->descricao,
                'quem' => $gente[$x->responsavel_id] ?? 'A definir', 'conferido' => $x->conferido_em !== null ? 'Conferido' : 'Falta', '_acoes' => $est ? [] : array_merge($x->conferido_em === null && (int) $x->created_by !== $eu ? ['conferir'] : [], ['cumprir', 'passar', 'cancelar'])])->all(), 'Nenhum prazo aberto.', ['paginacao' => T::paginacao($p), 'acoes' => self::acoesDoPrazo($gente)])
            ->tabela('compromissos', 'Compromissos', ['quando' => ['Quando', 'data_hora'], 'tipo' => 'Tipo', 'titulo' => 'O quê', 'onde' => 'Onde', 'quem' => 'Quem'], $k->map(fn ($x) => ['id' => $x->id, 'quando' => $x->inicio, 'tipo' => (string) config('juridico.compromissos.'.$x->tipo), 'titulo' => $x->titulo, 'onde' => $x->local ?? ($x->link !== null ? 'Por vídeo' : '—'), 'quem' => $gente[$x->responsavel_id] ?? 'A definir',
                '_acoes' => array_merge(['feito', 'desmarcar'], $x->caso_id !== null && in_array($x->tipo, ['audiencia', 'pericia', 'reuniao'], true) ? ['lembrete'] : [])])->all(), 'Nenhum compromisso.', ['novo' => T::fazer('compromisso', 'Novo compromisso', self::U.'/compromissos', self::camposDoCompromisso($gente)), 'acoes' => self::acoesDoCompromisso()])->resposta();
    }

    public function dinheiro(Request $r, HonorariosDoCaso $s): Response
    {
        $this->exigirGestor($r);
        $this->exigirLigada($r, 'honorarios');
        $biz = $this->empresa($r);
        $casos = $this->acesso->casosDoEscritorio()->whereIn('jr_casos.id', DB::table('jr_cobrancas')->where('business_id', $biz)->select('caso_id')->union(DB::table('jr_despesas')->where('business_id', $biz)->select('caso_id')))->orderByDesc('jr_casos.id')->paginate(50, ['jr_casos.*'], 'pagina');
        $l = collect($casos->items());
        $nomes = $this->clientes($biz, $l);
        $res = $s->resultados($biz, $l->pluck('id')->map(fn ($i) => (int) $i)->all());
        $linhas = $l->map(fn ($c) => ['id' => $c->id, 'caso' => $this->link($c, $nomes)] + $res[(int) $c->id])->all();
        $porCli = $l->groupBy('contact_id')->map(fn ($g, $id) => ['id' => $id, 'cliente' => $nomes[$id] ?? '—', 'casos' => $g->count()] + collect(['recebido', 'a_receber', 'despesas', 'resultado'])->mapWithKeys(fn ($k) => [$k => round($g->sum(fn ($c) => $res[(int) $c->id][$k]), 2)])->all())->sortByDesc('resultado')->values()->all();
        $v = $s->vencidas($biz, $this->acesso->casosDoEscritorio()->pluck('jr_casos.id')->all());
        $cols = ['recebido' => ['Recebido', 'moeda'], 'a_receber' => ['A receber', 'moeda'], 'despesas' => ['Despesas do escritório', 'moeda'], 'resultado' => ['Resultado', 'moeda']];

        return $this->tela($r, 'Honorários e resultado', $this->abas($r), self::U.'/dinheiro', 'Os contratos ficam em cada caso.')
            ->tabela('vencidas', 'Vencidas', ['nome' => 'Cliente', 'valor' => ['Valor', 'moeda'], 'vencimento' => ['Venceu', 'data'], 'dias' => ['Dias', 'numero'], 'mensagem' => 'Mensagem pronta'], $v, 'Nada vencido.', ['ajuda' => 'Honorário de advogado não vai a protesto (Código de Ética da OAB, art. 52).'])
            ->tabela('casos', 'Resultado por caso', ['caso' => 'Caso'] + $cols + ['horas' => ['Horas', 'numero']], $linhas, 'Nenhum caso com dinheiro.', ['paginacao' => T::paginacao($casos)])
            ->tabela('clientes', 'Resultado por cliente, nesta página', ['cliente' => 'Cliente', 'casos' => ['Casos', 'numero']] + $cols, $porCli, 'Nenhum.')
            ->formulario('Honorário do mês', T::fazer('mes', 'Lançar', self::U.'/dinheiro/mes', [T::campo('mes', 'Qualquer dia do mês', 'data', true, ['padrao' => today()->toDateString()])], ['confirmar' => 'Lança uma conta a receber por contrato mensal. Repetir não duplica.']))->resposta();
    }

    public function equipe(Request $r): Response
    {
        $this->exigirGestor($r);
        $biz = $this->empresa($r);
        $g = $this->equipe->pessoas($biz);
        $op = T::opcoes($g);
        $nome = fn ($id) => $g[$id] ?? 'Pessoa '.$id;
        $t = $this->tela($r, 'Equipe', $this->abas($r), self::U.'/equipe')
            ->tabela('ausencias', 'Ausências e substitutos', ['quem' => 'Quem', 'sub' => 'Substituto', 'de' => ['De', 'data'], 'ate' => ['Até', 'data']], DB::table('jr_ausencias')->where('business_id', $biz)->where('ate', '>=', today()->subMonths(3)->toDateString())->orderByDesc('de')->get()->map(fn ($x) => ['id' => $x->id, 'quem' => $nome($x->user_id), 'sub' => $nome($x->substituto_id), 'de' => $x->de, 'ate' => $x->ate, '_acoes' => $x->ate >= today()->toDateString() ? ['voltou'] : []])->all(), 'Ninguém fora.', [
                'ajuda' => 'No período, prazo novo e aviso vão para o substituto.', 'novo' => T::fazer('ausencia', 'Registrar ausência', self::U.'/equipe/ausencias', [T::campo('user_id', 'Quem', 'opcao', true, $op), T::campo('substituto_id', 'Substituto', 'opcao', true, $op), T::campo('de', 'De', 'data', true), T::campo('ate', 'Até', 'data', true)]), 'acoes' => [T::fazer('voltou', 'Já voltou', self::U.'/equipe/ausencias/{id}/encerrar')]])
            ->tabela('barreiras', 'Barreira entre pessoas e clientes', ['quem' => 'Quem não vê', 'cliente' => 'Cliente', 'motivo' => 'Motivo'], DB::table('jr_barreiras as b')->join('contacts as c', 'c.id', '=', 'b.contact_id')->where('b.business_id', $biz)->whereNull('b.encerrada_em')->get(['b.id', 'b.user_id', 'c.name', 'b.motivo'])->map(fn ($x) => ['id' => $x->id, 'quem' => $nome($x->user_id), 'cliente' => $x->name, 'motivo' => $x->motivo, '_acoes' => ['tirar']])->all(), 'Nenhuma barreira.', [
                'ajuda' => 'Quem está na barreira não abre nem encontra os casos do cliente, mesmo sendo gestor.', 'novo' => T::fazer('barreira', 'Nova barreira', self::U.'/equipe/barreiras', [T::campo('contact_id', 'Cliente', 'busca', true, ['busca' => self::U.'/clientes.json']), T::campo('pessoas', 'Quem não pode ver', 'varios', true, $op), T::campo('motivo', 'Motivo', 'texto', true)]), 'acoes' => [T::fazer('tirar', 'Encerrar', self::U.'/equipe/barreiras/{id}/encerrar', [], ['perigo' => true])]]);
        if ($this->ligada($r, 'unidades')) {
            $t->tabela('unidades', 'Unidades', ['nome' => 'Unidade', 'pessoas' => 'Pessoas'], DB::table('jr_unidades')->where('business_id', $biz)->where('ativa', true)->orderBy('nome')->get()->map(fn ($u) => ['id' => $u->id, 'nome' => $u->nome, 'pessoas' => implode(', ', DB::table('jr_unidade_pessoas')->where('unidade_id', $u->id)->pluck('user_id')->map($nome)->all()) ?: '—', '_acoes' => ['pessoas']])->all(), 'Nenhuma unidade.', [
                'novo' => T::fazer('unidade', 'Nova unidade', self::U.'/equipe/unidades', [T::campo('nome', 'Nome', 'texto', true)]), 'acoes' => [T::fazer('pessoas', 'Quem trabalha nela', self::U.'/equipe/unidades/{id}/pessoas', [T::campo('pessoas', 'Pessoas', 'varios', false, $op)])]]);
        }

        return $t->formulario('Advogado que sai', T::fazer('saida', 'Passar tudo e cortar o acesso', self::U.'/equipe/saida', [T::campo('sai', 'Quem sai', 'opcao', true, $op), T::campo('entra', 'Quem recebe', 'opcao', true, $op)], ['perigo' => true, 'confirmar' => 'Casos, prazos e compromissos abertos vão para quem recebe. Quem sai deixa de entrar no sistema.']), 'O histórico continua com o nome de quem fez.')->resposta();
    }

    public function cadastros(Request $r): Response
    {
        $this->exigirGestor($r);
        $biz = $this->empresa($r);
        $et = array_map(fn ($e) => $e['rotulo'], (array) config('juridico.etapas'));
        $ar = (array) config('juridico.areas');
        $t = $this->tela($r, 'Cadastros', $this->abas($r), self::U.'/cadastros')
            ->tabela('feriados', 'Feriados e suspensões', ['dia' => ['Dia', 'data'], 'nome' => 'Nome', 'tribunal' => 'Vale para'], DB::table('jr_feriados')->where('business_id', $biz)->where('dia', '>=', today()->subYear()->toDateString())->orderBy('dia')->get()->map(fn ($x) => ['id' => $x->id, 'dia' => $x->dia, 'nome' => $x->nome, 'tribunal' => $x->tribunal ?: 'Todos', '_acoes' => ['tirar']])->all(), 'Só os nacionais. Cadastre os do estado e da cidade.', [
                'ajuda' => 'Contam nos prazos lançados a partir de agora. Os já lançados não mudam.', 'novo' => T::fazer('feriado', 'Novo feriado', self::U.'/cadastros/feriados', [T::campo('dia', 'Dia', 'data', true), T::campo('ate', 'Até, se for mais de um dia', 'data'), T::campo('nome', 'Nome', 'texto', true), T::campo('tribunal', 'Só para o tribunal', 'texto', false, ['ajuda' => 'Sigla, como TJSC ou TRF4. Em branco vale para todos.'])]), 'acoes' => [T::fazer('tirar', 'Tirar', self::U.'/cadastros/feriados/{id}/tirar', [], ['perigo' => true])]]);
        if ($this->ligada($r, 'proximo_passo')) {
            $t->tabela('passos', 'Próximos passos por etapa', ['etapa' => 'Ao entrar em', 'area' => 'Área', 'titulo' => 'Cria a tarefa', 'dias' => ['Dias úteis', 'numero']], DB::table('jr_passos')->where('business_id', $biz)->orderBy('etapa')->get()->map(fn ($x) => ['id' => $x->id, 'etapa' => $et[$x->etapa] ?? $x->etapa, 'area' => $ar[$x->area] ?? 'Todas', 'titulo' => $x->titulo, 'dias' => $x->dias, '_acoes' => ['tirar']])->all(), 'Nenhum passo.', [
                'novo' => T::fazer('passo', 'Novo passo', self::U.'/cadastros/passos', [T::campo('etapa', 'Ao entrar em', 'opcao', true, T::opcoes($et)), T::campo('area', 'Área', 'opcao', false, T::opcoes(['' => 'Todas'] + $ar)), T::campo('titulo', 'Tarefa', 'texto', true), T::campo('dias', 'Em quantos dias úteis', 'inteiro', true, ['padrao' => 2])]), 'acoes' => [T::fazer('tirar', 'Tirar', self::U.'/cadastros/passos/{id}/tirar')]]);
        }

        return $t->formulario('Importar a carteira', T::fazer('importar', 'Conferir a planilha', self::U.'/cadastros/importar', [T::campo('arquivo', 'Planilha CSV', 'arquivo', true, ['aceita' => '.csv,.txt']), T::campo('confirmar', 'Gravar de verdade', 'sim_nao', false, ['ajuda' => 'Desligado, só mostra a prévia.'])]), 'Colunas: cliente; documento; numero; titulo; area; contraria; valor; risco. Processo que já existe é pulado.')->resposta();
    }

    public function precadastros(Request $r): Response
    {
        $this->exigirLigada($r, 'pre_cadastro');
        $biz = $this->empresa($r);
        $baixar = array_map(fn ($i) => T::fazer('arquivo'.$i, 'Documento '.($i + 1), self::U.'/pre-cadastros/{id}/arquivo/'.$i, [], ['metodo' => 'baixar']), range(0, 5));

        return $this->tela($r, 'Pré-cadastros', $this->abas($r), self::U.'/pre-cadastros')->tabela('novos', 'Para decidir', ['quando' => ['Chegou', 'data_hora'], 'nome' => 'Nome', 'celular' => 'Celular', 'relato' => 'O que contou', 'arquivos' => 'Documentos'], DB::table('jr_cadastros')->where('business_id', $biz)->where('situacao', 'novo')->orderBy('id')->limit(100)->get()->map(function ($x) {
            $d = json_decode(Crypt::decryptString($x->dados), true);
            $a = (array) json_decode((string) $x->arquivos, true);

            return ['id' => $x->id, 'quando' => $x->created_at, 'nome' => $d['nome'], 'celular' => $d['celular'], 'relato' => mb_strimwidth($d['relato'], 0, 600, '…'), 'arquivos' => count($a), '_acoes' => array_merge(['aceitar', 'recusar'], array_map(fn ($i) => 'arquivo'.$i, array_keys($a)))];
        })->all(), 'Nenhum pré-cadastro.', ['novo' => T::fazer('link', 'Gerar link', self::U.'/pre-cadastros/link', [], ['confirmar' => 'Um link por pessoa, vale 15 dias e uma vez só.']), 'acoes' => array_merge([T::fazer('aceitar', 'Aceitar', self::U.'/pre-cadastros/{id}/aceitar', [], ['confirmar' => 'Vira cliente. Depois abra o caso.']), T::fazer('recusar', 'Recusar', self::U.'/pre-cadastros/{id}/recusar', [], ['perigo' => true, 'confirmar' => 'Os dados e os arquivos da pessoa são apagados.'])],
            $baixar)])
            // Aceito vira cliente, mas o que a pessoa anexou continua aqui, para levar ao caso.
            ->tabela('aceitos', 'Aceitos com documentos', ['quando' => ['Chegou', 'data_hora'], 'nome' => 'Cliente', 'arquivos' => 'Documentos'], DB::table('jr_cadastros as x')->join('contacts as c', 'c.id', '=', 'x.contact_id')->where('x.business_id', $biz)->where('x.situacao', 'aceito')->orderByDesc('x.id')->limit(100)->get(['x.id', 'x.created_at', 'x.arquivos', 'c.name'])
                ->map(fn ($x) => ['id' => $x->id, 'quando' => $x->created_at, 'nome' => $x->name, 'n' => count((array) json_decode((string) $x->arquivos, true))])->where('n', '>', 0)
                ->map(fn ($x) => ['id' => $x['id'], 'quando' => $x['quando'], 'nome' => $x['nome'], 'arquivos' => $x['n'], '_acoes' => array_map(fn ($i) => 'arquivo'.$i, range(0, $x['n'] - 1))])->values()->all(), 'Nenhum documento de pré-cadastro aceito.', ['acoes' => $baixar])->resposta();
    }

    /** O texto da última versão, para a próxima começar dele. */
    public function textoDaPeca(int $id, int $x, \Modules\Juridico\Services\Escritorio\PecasDoEscritorio $s): \Illuminate\Http\JsonResponse
    {
        $c = $this->acesso->casoDoEscritorioOuFalha($id);
        abort_unless(DB::table('jr_pecas')->where('caso_id', $c->id)->where('id', $x)->exists(), 404);

        return response()->json(['valor' => $s->texto($c, $x)])->header('Cache-Control', 'no-store, private');
    }

    public function arquivoDoCadastro(Request $r, int $id, int $n): StreamedResponse
    {
        $this->exigirLigada($r, 'pre_cadastro');
        $a = ((array) json_decode((string) DB::table('jr_cadastros')->where('business_id', $this->empresa($r))->where('id', $id)->value('arquivos'), true))[$n] ?? null;

        return $this->baixar($a['caminho'] ?? null, $a['nome'] ?? 'documento');
    }

    public function funcoes(Request $r, FuncoesDaEmpresa $f): Response
    {
        $this->exigirGestor($r);

        return T::funcoes($f, $this->empresa($r), 'juridico', self::U.'/funcoes', true)->abas($this->abas($r), self::U.'/funcoes')->resposta();
    }

    public function clientesJson(Request $r): JsonResponse
    {
        return $this->contatos($this->empresa($r), (string) $r->query('q', ''));
    }

    /** Gestão de um caso, em cinco partes. */
    public function caso(Request $r, int $id, RegistroDeAcesso $registro, HonorariosDoCaso $h): Response
    {
        $c = $this->acesso->casoDoEscritorioOuFalha($id);
        $biz = $this->empresa($r);
        $parte = in_array($r->query('parte'), ['prazos', 'dinheiro', 'pecas', 'equipe'], true) ? (string) $r->query('parte') : 'andamento';
        $registro->doCaso($c, $this->pessoa($r), 'caso_visto');
        $u = "/juridico/escritorio/casos/{$id}/gestao";
        $g = $this->equipe->pessoas($biz);
        $nome = $this->clientes($biz, collect([$c]))[$c->contact_id] ?? '—';
        $est = $this->equipe->estagiario($this->pessoa($r), $id);
        $abas = [['Andamento', $u], ['Prazos', $u.'?parte=prazos'], ['Dinheiro', $u.'?parte=dinheiro'], ['Peças', $u.'?parte=pecas'], ['Equipe', $u.'?parte=equipe']];
        if (! $this->ligada($r, 'honorarios') && ! $this->ligada($r, 'dinheiro_do_cliente') || $est) {
            unset($abas[2]);
        }
        $t = $this->tela($r, $nome, array_values($abas), $parte === 'andamento' ? $u : $u.'?parte='.$parte, trim(($c->titulo ?? (string) config('juridico.beneficios_alvo.'.$c->beneficio_alvo)).' · '.$this->etapa($c).($c->sigiloso ? ' · sigiloso' : ''), ' ·'))->voltar('Caso', '/juridico/escritorio/casos/'.$id);
        match ($parte) {
            'prazos' => $this->partePrazos($t, $c, $u, $g, $est, (int) $this->pessoa($r)->id),
            'dinheiro' => $est ? abort(403) : $this->parteDinheiro($r, $t, $c, $u, $h),
            'pecas' => $this->partePecas($r, $t, $c, $u, $est),
            'equipe' => $this->parteEquipe($r, $t, $c, $u, $g, $h),
            default => $this->parteAndamento($r, $t, $c, $u),
        };

        return $t->resposta();
    }

    public function comprovante(Request $r, int $id, int $prazo): StreamedResponse
    {
        $c = $this->acesso->casoDoEscritorioOuFalha($id);

        return $this->baixar(Prazo::query()->where('business_id', $c->business_id)->where('caso_id', $c->id)->findOrFail($prazo)->comprovante, 'comprovante-'.$prazo);
    }

    public function arquivoDaDiligencia(Request $r, int $id, int $d): StreamedResponse
    {
        $c = $this->acesso->casoDoEscritorioOuFalha($id);

        return $this->baixar(DB::table('jr_diligencias')->where('caso_id', $c->id)->where('id', $d)->value('arquivo'), 'diligencia-'.$d);
    }

    // ------------------------------------------------------------------

    private function parteAndamento(Request $r, T $t, Caso $c, string $u): void
    {
        $et = array_map(fn ($e) => $e['rotulo'], (array) config('juridico.etapas'));
        $pr = DB::table('jr_processos')->where('caso_id', $c->id)->orderByRaw("tipo = 'principal' DESC")->orderBy('id')->get();
        $trib = $this->ligada($r, 'tribunal');
        $a = DB::table('jr_andamentos')->where('caso_id', $c->id)->orderByDesc('quando')->orderByDesc('id')->paginate(50, ['*'], 'pagina');
        $orig = ['manual' => 'Escritório', 'diario' => 'Diário', 'tribunal' => 'Tribunal', 'sistema' => 'Sistema'];
        if ($c->situacao !== 'encerrado') {
            $t->acao(T::fazer('mover', 'Mudar etapa', $u.'/mover', [T::campo('etapa', 'Para', 'opcao', true, ['padrao' => (string) $c->etapa] + T::opcoes($et))]));
        }
        $this->ligada($r, 'portal_cliente') && $t->acao(T::fazer('portal', 'Link do cliente', $u.'/portal', [T::campo('acao', 'O que fazer', 'opcao', true, ['padrao' => 'gerar'] + T::opcoes(['gerar' => 'Gerar um link novo', 'fechar' => 'Fechar o link']))], ['confirmar' => 'O link novo derruba o anterior. Vale 180 dias.']));
        $t->tabela('processos', 'Processos', ['numero' => 'Número', 'tipo' => 'Tipo', 'tribunal' => 'Tribunal', 'vara' => 'Vara'], $pr->map(fn ($p) => ['id' => $p->id, 'numero' => NumeroCnj::formatar($p->numero), 'tipo' => ProcessosDoCaso::TIPOS[$p->tipo], 'tribunal' => $p->tribunal ?? '—', 'vara' => $p->vara ?? '—', '_acoes' => $trib ? ['tribunal'] : []])->all(), 'Nenhum processo. O caso pode ser só administrativo.', [
            'novo' => T::fazer('processo', 'Novo processo', $u.'/processo', [T::campo('numero', 'Número do CNJ', 'texto', true), T::campo('tipo', 'Tipo', 'opcao', true, ['padrao' => $pr->isEmpty() ? 'principal' : 'recurso'] + T::opcoes(ProcessosDoCaso::TIPOS)), T::campo('vara', 'Vara ou câmara'), T::campo('classe', 'Classe')]), 'acoes' => [T::fazer('tribunal', 'Buscar andamento', $u.'/tribunal/{id}')]])
            ->tabela('partes', 'Partes', ['nome' => 'Nome', 'lado' => 'Lado'], DB::table('jr_partes')->where('caso_id', $c->id)->orderBy('id')->get()->map(fn ($p) => ['id' => $p->id, 'nome' => $p->nome, 'lado' => ['cliente' => 'Nosso cliente', 'contraria' => 'Parte contrária', 'terceiro' => 'Outro interessado'][$p->lado]])->all(), 'Nenhuma parte.', ['novo' => T::fazer('parte', 'Nova parte', $u.'/parte', [T::campo('nome', 'Nome', 'texto', true), T::campo('lado', 'Lado', 'opcao', true, ['padrao' => 'contraria'] + T::opcoes(['contraria' => 'Parte contrária', 'cliente' => 'Nosso cliente', 'terceiro' => 'Outro interessado'])), T::campo('documento', 'CPF ou CNPJ')])])
            ->tabela('andamentos', 'Andamentos', ['quando' => ['Quando', 'data_hora'], 'texto' => 'O que aconteceu', 'origem' => 'De onde veio', 'cliente' => 'Para o cliente'], collect($a->items())->map(fn ($x) => ['id' => $x->id, 'quando' => $x->quando, 'texto' => $x->texto, 'origem' => $orig[$x->origem] ?? $x->origem, 'cliente' => $x->para_cliente ?? '—', '_acoes' => ['explicar']])->all(), 'Nenhum andamento.', ['paginacao' => T::paginacao($a),
                'novo' => T::fazer('andamento', 'Lançar andamento', $u.'/andamento', [T::campo('quando', 'Quando', 'data_hora', true, ['padrao' => now()->format('Y-m-d\TH:i')]), T::campo('texto', 'O que aconteceu', 'texto_longo', true), T::campo('para_cliente', 'Em palavras simples, para o cliente', 'texto_longo')]), 'acoes' => [T::fazer('explicar', 'Explicar ao cliente', $u.'/explicar/{id}', [T::campo('simples', 'Em palavras simples', 'texto_longo', true)])]]);
        if ($this->ligada($r, 'correspondente')) {
            $t->tabela('diligencias', 'Diligências', ['quem' => 'Correspondente', 'pedido' => 'Pedido', 'ate' => ['Até', 'data'], 'relato' => 'Relato', 'total' => ['Combinado e despesas', 'moeda'], 'situacao' => ['Situação', 'selo']], DB::table('jr_diligencias')->where('caso_id', $c->id)->orderByDesc('id')->get()->map(fn ($x) => ['id' => $x->id, 'quem' => $x->correspondente, 'pedido' => $x->pedido, 'ate' => $x->ate, 'relato' => $x->relato ?? '—', 'total' => round((float) $x->valor + (float) $x->despesas, 2), 'situacao' => ['pedida' => T::selo('Pedida', 'warning'), 'entregue' => T::selo('Entregue', 'info'), 'aceita' => T::selo('Aceita', 'success')][$x->situacao],
                '_acoes' => array_merge($x->situacao === 'entregue' ? ['aceitar'] : [], $x->arquivo !== null ? ['arquivo'] : [])])->all(), 'Nenhuma diligência.', ['novo' => T::fazer('diligencia', 'Pedir diligência', $u.'/diligencia', [T::campo('correspondente', 'Quem vai', 'texto', true), T::campo('pedido', 'O que fazer', 'texto_longo', true, ['ajuda' => 'A pessoa lê este texto pelo link. Escreva só o necessário.']), T::campo('ate', 'Até', 'data', true), T::campo('valor', 'Valor combinado', 'moeda')]),
                    'acoes' => [T::fazer('aceitar', 'Aceitar as contas', $u.'/diligencia-aceitar/{id}', [T::campo('reembolsavel', 'Cobrar do cliente', 'sim_nao', false, ['padrao' => true])]), T::fazer('arquivo', 'Ver comprovante', $u.'/diligencia/{id}/arquivo', [], ['metodo' => 'baixar'])]]);
        }
    }

    /** @param  array<int, string>  $g */
    private function partePrazos(T $t, Caso $c, string $u, array $g, bool $est, int $eu): void
    {
        $l = Prazo::query()->withoutGlobalScope(Prazo::VIGENTES)->where('caso_id', $c->id)->orderByRaw('cumprido_em IS NOT NULL OR cancelado_em IS NOT NULL')->orderBy('vence_em')->get();
        $k = DB::table('jr_compromissos')->where('caso_id', $c->id)->orderByRaw('feito_em IS NOT NULL OR cancelado_em IS NOT NULL')->orderBy('inicio')->get();
        $t->tabela('prazos', 'Prazos', ['vence' => ['Vence', 'data'], 'aviso' => ['Situação', 'selo'], 'descricao' => 'O que fazer', 'quem' => 'Quem cuida', 'detalhe' => 'Detalhe'], $l->map(fn ($x) => ['id' => $x->id, 'vence' => $x->vence_em->toDateString(), 'descricao' => $x->descricao, 'quem' => $g[$x->responsavel_id] ?? 'A definir',
            'aviso' => $x->cancelado_em !== null ? T::selo('Cancelado') : ($x->cumprido_em !== null ? T::selo('Cumprido', 'success') : self::aviso($x->vence_em)), 'detalhe' => $x->cancelado_em !== null ? 'Cancelado: '.$x->motivo_cancelamento : ($x->cumprido_em !== null ? 'Em '.$x->cumprido_em->format('d/m/Y H:i').' por '.($g[$x->cumprido_por] ?? 'pessoa '.$x->cumprido_por).($x->protocolo ? ' · protocolo '.$x->protocolo : '') : $x->dias.' dias '.($x->contagem === 'uteis' ? 'úteis' : 'corridos').' desde '.$x->inicio->format('d/m/Y').($x->conferido_em !== null ? ' · conferido' : ' · falta conferir')),
            '_acoes' => $x->cancelado_em !== null ? [] : ($x->cumprido_em !== null ? ($x->comprovante !== null ? ['comprovante'] : []) : ($est ? [] : array_merge($x->conferido_em === null && (int) $x->created_by !== $eu ? ['conferir'] : [], ['cumprir', 'passar', 'cancelar'])))])->all(), 'Nenhum prazo.', ['novo' => T::fazer('prazo', 'Novo prazo', $u.'/prazo', [T::campo('tipo', 'Contagem', 'opcao', true, ['padrao' => 'processual'] + T::opcoes(array_map(fn ($x) => $x['rotulo'], (array) config('juridico.tipos_prazo')))),
                T::campo('descricao', 'O que fazer', 'texto', true), T::campo('inicio', 'Publicado em', 'data', true), T::campo('dias', 'Quantos dias', 'inteiro', true), T::campo('em_dobro', 'Prazo em dobro', 'sim_nao', false, ['ajuda' => 'Fazenda, Ministério Público e Defensoria (CPC, arts. 180, 183 e 186). Escreva os dias simples: o sistema dobra.']), T::campo('responsavel_id', 'Quem cuida', 'opcao', false, T::opcoes(['' => 'Quem cuida do caso'] + $g))]), 'acoes' => array_merge(self::acoesDoPrazo($g), [T::fazer('comprovante', 'Ver comprovante', $u.'/prazo/{id}/comprovante', [], ['metodo' => 'baixar'])])])
            ->tabela('compromissos', 'Audiências, perícias e tarefas', ['quando' => ['Quando', 'data_hora'], 'tipo' => 'Tipo', 'titulo' => 'O quê', 'local' => 'Local', 'link' => 'Link', 'quem' => 'Quem', 'situacao' => 'Situação'], $k->map(fn ($x) => ['id' => $x->id, 'quando' => $x->inicio, 'tipo' => (string) config('juridico.compromissos.'.$x->tipo), 'titulo' => $x->titulo, 'local' => $x->local ?? '—', 'link' => $x->link ?? '—', 'quem' => $g[$x->responsavel_id] ?? 'A definir', 'situacao' => $x->cancelado_em !== null ? 'Desmarcado' : ($x->feito_em !== null ? 'Feito' : 'Aberto'),
                '_acoes' => $x->cancelado_em !== null || $x->feito_em !== null ? [] : array_merge(['feito', 'desmarcar'], in_array($x->tipo, ['audiencia', 'pericia', 'reuniao'], true) ? ['lembrete'] : [])])->all(), 'Nenhum compromisso.', ['novo' => T::fazer('compromisso', 'Novo compromisso', self::U.'/compromissos', array_merge(self::camposDoCompromisso($g), [T::campo('caso_id', 'Caso', 'opcao', true, ['padrao' => (string) $c->id] + T::opcoes([$c->id => 'Este caso']))])), 'acoes' => self::acoesDoCompromisso()]);
    }

    private function parteDinheiro(Request $r, T $t, Caso $c, string $u, HonorariosDoCaso $h): void
    {
        $cob = DB::table('jr_cobrancas')->where('caso_id', $c->id)->orderBy('vence_em')->get();
        $parte = ContasDaPessoa::limitada((int) $c->business_id);
        // Quem só vê parte das contas não acha esta no Financeiro: recebe aqui, com a mesma permissão de lá. Os totais ficam fora (US-FIN-102).
        $recebe = $parte && $r->user()?->can('financeiro.contas_receber.baixar');
        if ($this->ligada($r, 'honorarios')) {
            $res = $h->resultados((int) $c->business_id, [(int) $c->id])[(int) $c->id];
            $tit = fn ($k) => DB::table('fin_titulos')->where('business_id', $c->business_id)->whereNull('deleted_at')->where('origem_chave', 'like', HonorariosDoCaso::ORIGEM.':'.$k.'%')->orderBy('id')->first(['status', 'valor_aberto']);
            $t->numeros($parte ? [] : [['rotulo' => 'Honorário recebido', 'valor' => $res['recebido'], 'formato' => 'moeda'], ['rotulo' => 'A receber', 'valor' => $res['a_receber'], 'formato' => 'moeda'], ['rotulo' => 'Despesas do escritório', 'valor' => $res['despesas'], 'formato' => 'moeda'], ['rotulo' => 'Resultado', 'valor' => $res['resultado'], 'formato' => 'moeda', 'tom' => $res['resultado'] < 0 ? 'danger' : 'neutral']])
                ->tabela('contratos', 'Contratos de honorário', ['tipo' => 'Tipo', 'valor' => ['Valor', 'moeda'], 'regra' => 'Regra', 'inicio' => ['Desde', 'data']], DB::table('jr_contratos')->where('caso_id', $c->id)->orderBy('id')->get()->map(fn ($k) => ['id' => $k->id, 'tipo' => HonorariosDoCaso::TIPOS[$k->tipo], 'valor' => $k->valor !== null ? (float) $k->valor : null, 'inicio' => $k->inicio, 'regra' => (match ($k->tipo) {
                    'fixo' => $k->parcelas.' parcelas', 'mensal' => 'todo dia '.$k->dia, 'exito' => rtrim(rtrim(number_format((float) $k->percentual, 2, ',', ''), '0'), ',').'% do que o cliente receber'.($k->teto !== null ? ', até '.number_format((float) $k->teto, 2, ',', '.') : ''), default => 'por hora trabalhada',
                }).($k->fim !== null ? ' · até '.Carbon::parse($k->fim)->format('d/m/Y') : ''), '_acoes' => $k->fim === null ? array_merge(['encerrar'], ['exito' => ['exito'], 'hora' => ['horas']][$k->tipo] ?? []) : []])->all(), 'Nenhum contrato.', ['novo' => T::fazer('contrato', 'Novo contrato', $u.'/contrato', [T::campo('tipo', 'Como cobra', 'opcao', true, T::opcoes(HonorariosDoCaso::TIPOS)), T::campo('valor', 'Valor total, do mês ou da hora', 'moeda'), T::campo('parcelas', 'Parcelas, no fixo', 'inteiro'), T::campo('dia', 'Dia do vencimento, no mensal', 'inteiro'), T::campo('percentual', 'Porcentagem, no êxito', 'percentual'), T::campo('teto', 'Limite em dinheiro, no êxito', 'moeda'), T::campo('inicio', 'Primeiro vencimento ou início', 'data', true)]),
                    'acoes' => [T::fazer('exito', 'Cliente recebeu', $u.'/exito', [T::campo('recebido', 'Quanto o cliente recebeu', 'moeda', true), T::campo('sucumbencia', 'Sucumbência recebida', 'moeda'), T::campo('dia', 'Dia', 'data', true, ['padrao' => today()->toDateString()])]), T::fazer('horas', 'Cobrar as horas', $u.'/fechar-horas', [T::campo('ate', 'Horas até', 'data', true, ['padrao' => today()->toDateString()]), T::campo('vence', 'Vencimento', 'data', true)]), T::fazer('encerrar', 'Encerrar contrato', $u.'/contrato-encerrar/{id}', [T::campo('fim', 'Último dia', 'data', true, ['padrao' => today()->toDateString()])], ['confirmar' => 'As contas já lançadas continuam a receber.'])]])
                ->tabela('cobrancas', 'Contas a receber', ['descricao' => 'O quê', 'valor' => ['Valor', 'moeda'], 'vence_em' => ['Vence', 'data'], 'situacao' => 'Situação'], $cob->map(fn ($x) => ['valor' => (float) $x->valor, 'situacao' => ['aberto' => 'Em aberto', 'parcial' => 'Paga em parte', 'quitado' => 'Paga', 'cancelado' => 'Cancelada'][$st = $tit($x->id)?->status ?? ''] ?? '—', '_acoes' => $recebe && in_array($st, ['aberto', 'parcial'], true) ? ['cobranca-receber'] : []] + (array) $x)->all(), 'Nenhuma conta.', $recebe
                    ? ['acoes' => [T::fazer('cobranca-receber', 'Receber', $u.'/cobranca-receber/{id}', [T::campo('valor', 'Quanto entrou', 'moeda', true), T::campo('meio', 'Forma de pagamento', 'opcao', true, ['padrao' => 'pix'] + T::opcoes(self::MEIOS))])]] : ['ajuda' => 'O recebimento é marcado no Financeiro.'])
                ->tabela('horas', 'Horas', ['dia' => ['Dia', 'data'], 'tempo' => 'Tempo', 'o_que' => 'O que foi feito', 'situacao' => 'Cobrança'], DB::table('jr_horas')->where('caso_id', $c->id)->orderByDesc('dia')->limit(200)->get()->map(fn ($x) => ['id' => $x->id, 'dia' => $x->dia, 'tempo' => intdiv($x->minutos, 60).'h'.str_pad((string) ($x->minutos % 60), 2, '0', STR_PAD_LEFT), 'o_que' => $x->o_que, 'situacao' => $x->tirada_em !== null ? 'Tirada: '.$x->tirada_motivo : (! $x->cobravel ? 'Não cobra' : ($x->cobranca_id !== null ? 'Cobrada' : 'A cobrar')), '_acoes' => $x->tirada_em === null && $x->cobranca_id === null ? ['hora-tirar'] : []])->all(), 'Nenhuma hora.', ['acoes' => [T::fazer('hora-tirar', 'Tirar', $u.'/hora-tirar/{id}', [T::campo('motivo', 'Por quê', 'texto', true)], ['perigo' => true, 'confirmar' => 'Sai das contas e fica na lista, com o motivo.'])], 'novo' => T::fazer('hora', 'Lançar horas', $u.'/hora', [T::campo('dia', 'Dia', 'data', true, ['padrao' => today()->toDateString()]), T::campo('minutos', 'Minutos', 'inteiro', true), T::campo('o_que', 'O que foi feito', 'texto', true), T::campo('cobravel', 'Cobrar do cliente', 'sim_nao', false, ['padrao' => true])])])
                ->tabela('despesas', 'Despesas do caso', ['dia' => ['Dia', 'data'], 'descricao' => 'O quê', 'valor' => ['Valor', 'moeda'], 'situacao' => 'Quem paga'], DB::table('jr_despesas')->where('caso_id', $c->id)->orderByDesc('dia')->get()->map(fn ($x) => ['valor' => (float) $x->valor, 'situacao' => $x->tirada_em !== null ? 'Tirada: '.$x->tirada_motivo : (! $x->reembolsavel ? 'Escritório' : ($x->cobranca_id !== null ? 'Cliente, já cobrada' : 'Cliente, a cobrar')), '_acoes' => $x->tirada_em === null && $x->cobranca_id === null ? ['despesa-tirar'] : []] + (array) $x)->all(), 'Nenhuma despesa.', ['acoes' => [T::fazer('despesa-tirar', 'Tirar', $u.'/despesa-tirar/{id}', [T::campo('motivo', 'Por quê', 'texto', true)], ['perigo' => true, 'confirmar' => 'Sai das contas e fica na lista, com o motivo.'])], 'novo' => T::fazer('despesa', 'Nova despesa', $u.'/despesa', [T::campo('descricao', 'O quê', 'texto', true), T::campo('valor', 'Valor', 'moeda', true), T::campo('dia', 'Dia', 'data', true, ['padrao' => today()->toDateString()]), T::campo('reembolsavel', 'O cliente reembolsa', 'sim_nao', false, ['padrao' => true])])])
                ->formulario('Cobrar as despesas', T::fazer('cobrar-despesas', 'Cobrar', $u.'/cobrar-despesas', [T::campo('vence', 'Vencimento', 'data', true)], ['confirmar' => 'Junta as despesas a reembolsar em uma conta só.']));
        }
        if ($this->ligada($r, 'dinheiro_do_cliente')) {
            $estornados = DB::table('jr_custodia')->where('caso_id', $c->id)->whereNotNull('estorno_de_id')->pluck('estorno_de_id')->map(fn ($i) => (int) $i)->all();
            $rot = ['entrada' => 'Entrou para o cliente', 'repasse' => 'Repasse ao cliente', 'honorario' => 'Honorário pago com este dinheiro', 'despesa' => 'Despesa do caso'];
            $t->numeros([['rotulo' => 'Guardado do cliente', 'valor' => $h->saldoDoCliente((int) $c->id), 'formato' => 'moeda', 'dica' => 'não é dinheiro do escritório']], 'Dinheiro do cliente')
                ->tabela('custodia', 'Movimento', ['dia' => ['Dia', 'data'], 'tipo' => 'O que foi', 'descricao' => 'Detalhe', 'valor' => ['Valor', 'moeda']], DB::table('jr_custodia')->where('caso_id', $c->id)->orderBy('dia')->orderBy('id')->get()->map(fn ($x) => ['id' => $x->id, 'dia' => $x->dia, 'tipo' => $rot[$x->tipo], 'descricao' => $x->descricao, 'valor' => ($x->tipo === 'entrada' ? 1 : -1) * (float) $x->valor, '_acoes' => $x->estorno_de_id === null && ! in_array($x->id, $estornados, true) ? ['custodia-estornar'] : []])->all(), 'Nenhum movimento.', ['ajuda' => 'Lançamento não se apaga. Errou, use Estornar e lance de novo.', 'acoes' => [T::fazer('custodia-estornar', 'Estornar', $u.'/custodia-estornar/{id}', [T::campo('motivo', 'Por quê', 'texto', true)], ['perigo' => true, 'confirmar' => 'Entra uma linha contrária, com o motivo. As duas ficam na prestação de contas.'])], 'novo' => T::fazer('custodia', 'Lançar', $u.'/custodia', [T::campo('tipo', 'O que foi', 'opcao', true, T::opcoes($rot)), T::campo('valor', 'Valor', 'moeda', true), T::campo('dia', 'Dia', 'data', true, ['padrao' => today()->toDateString()]), T::campo('descricao', 'Detalhe', 'texto', true),
                    T::campo('cobranca_id', 'Conta paga, se for honorário', 'opcao', false, T::opcoes(['' => 'Nenhuma'] + $cob->mapWithKeys(fn ($x) => [$x->id => $x->descricao.' · '.number_format((float) $x->valor, 2, ',', '.')])->all()))])])
                ->formulario('Prestação de contas', T::fazer('prestacao', 'Montar o texto', $u.'/prestacao'));
        }
    }

    private function partePecas(Request $r, T $t, Caso $c, string $u, bool $est): void
    {
        $ia = $this->ligada($r, 'ia_peca');
        $t->tabela('pecas', 'Peças', ['titulo' => 'Peça', 'versoes' => ['Versões', 'numero'], 'situacao' => ['Situação', 'selo'], 'obs' => 'Observação'], DB::table('jr_pecas')->where('caso_id', $c->id)->orderByDesc('id')->get()->map(function ($p) use ($ia, $est) {
            $v = DB::table('jr_peca_versoes')->where('peca_id', $p->id)->orderByDesc('versao')->first();

            return ['id' => $p->id, 'titulo' => $p->titulo, 'versoes' => (int) ($v->versao ?? 0), 'obs' => $p->protocolada_em !== null ? 'Protocolo '.$p->protocolo.', versão '.$p->versao_protocolada : ($v->observacao ?? '—'),
                'situacao' => $p->protocolada_em !== null ? T::selo('Protocolada', 'success') : ['rascunho' => T::selo($v?->origem === 'ia' ? 'Rascunho da IA: falta aceitar' : 'Rascunho', $v?->origem === 'ia' ? 'warning' : 'neutral'), 'pedida' => T::selo('Falta aprovar', 'warning'), 'aprovada' => T::selo('Aprovada', 'success'), 'devolvida' => T::selo('Devolvida', 'danger')][$v->situacao ?? 'rascunho'],
                '_acoes' => array_merge(['ver'], $p->protocolada_em !== null ? [] : array_merge(['versao'], $ia ? ['ia'] : [], ($v->situacao ?? '') !== 'aprovada' ? ['pedir'] : [], $est ? [] : array_merge(($v->situacao ?? '') !== 'aprovada' ? ['aprovar', 'devolver'] : [], ['protocolar'])))];
        })->all(), 'Nenhuma peça.', ['novo' => T::fazer('peca', 'Nova peça', $u.'/peca', [T::campo('titulo', 'Nome', 'texto', true), T::campo('texto', 'Texto', 'texto_longo', true)]), 'acoes' => [
            T::fazer('ver', 'Ver o texto', $u.'/peca-ver/{id}', [T::campo('versao', 'Versão', 'inteiro', false, ['ajuda' => 'Em branco mostra a última.'])]), T::fazer('versao', 'Nova versão', $u.'/peca-versao/{id}', [T::campo('texto', 'Texto', 'texto_longo', true, ['carrega' => $u.'/peca-texto/{id}'])], ['confirmar' => 'A versão anterior fica guardada.']),
            T::fazer('ia', 'Rascunho por IA', $u.'/peca-ia/{id}', [T::campo('pedido', 'O que a peça precisa defender', 'texto_longo', true), T::campo('colado', 'Fatos e fundamentos que ela pode usar', 'texto_longo')], ['confirmar' => 'Sai como rascunho, com a fonte de cada fato. Só vale depois que um advogado aceitar.']),
            T::fazer('pedir', 'Pedir aprovação', $u.'/peca-pedir/{id}'), T::fazer('aprovar', 'Aceitar o texto', $u.'/peca-aprovar/{id}', [], ['confirmar' => 'Você leu e responde por este texto.']), T::fazer('devolver', 'Devolver', $u.'/peca-devolver/{id}', [T::campo('obs', 'O que mudar', 'texto_longo', true)]), T::fazer('protocolar', 'Protocolada', $u.'/peca-protocolar/{id}', [T::campo('protocolo', 'Número do protocolo', 'texto', true)])]]);
    }

    /** @param  array<int, string>  $g */
    private function parteEquipe(Request $r, T $t, Caso $c, string $u, array $g, HonorariosDoCaso $h): void
    {
        $div = $this->ligada($r, 'honorarios') && ! ContasDaPessoa::limitada((int) $c->business_id) ? $h->divisao($c) : null;
        $v = $div !== null ? array_column($div['partes'], 'valor', 'user_id') : [];
        $t->tabela('equipe', 'Quem trabalha no caso', ['nome' => 'Nome', 'papel' => 'Papel', 'percentual' => ['Parte do honorário', 'percentual'], 'valor' => ['Já recebido', 'moeda']], DB::table('jr_equipes')->where('caso_id', $c->id)->orderBy('id')->get()->map(fn ($x) => ['id' => $x->id, 'nome' => $g[$x->user_id] ?? 'Pessoa '.$x->user_id, 'papel' => ['responsavel' => 'Responsável', 'advogado' => 'Advogado', 'estagiario' => 'Estagiário'][$x->papel], 'percentual' => $x->percentual !== null ? (float) $x->percentual : null, 'valor' => $v[(int) $x->user_id] ?? null])->all(), 'Só quem abriu o caso.', [
            'novo' => T::fazer('pessoa', 'Incluir ou mudar', $u.'/equipe', [T::campo('user_id', 'Pessoa', 'opcao', true, T::opcoes($g)), T::campo('papel', 'Papel', 'opcao', true, ['padrao' => 'advogado'] + T::opcoes(['responsavel' => 'Responsável', 'advogado' => 'Advogado', 'estagiario' => 'Estagiário'])), T::campo('percentual', 'Parte do honorário, em %', 'percentual')])])
            ->formulario('Dados do caso', T::fazer('dados', 'Gravar', $u.'/dados', array_merge([T::campo('titulo', 'Nome do caso', 'texto', false, ['padrao' => $c->titulo]), T::campo('area', 'Área', 'opcao', false, ['padrao' => (string) $c->area] + T::opcoes(['' => 'Previdenciário (perícia)'] + (array) config('juridico.areas'))), T::campo('valor_causa', 'Valor da causa', 'moeda', false, ['padrao' => $c->valor_causa]), T::campo('risco', 'Chance de perda', 'opcao', false, ['padrao' => (string) $c->risco] + T::opcoes(self::RISCOS)), T::campo('valor_risco', 'Valor em risco', 'moeda', false, ['padrao' => $c->valor_risco])],
                $this->ligada($r, 'unidades') ? [T::campo('unidade_id', 'Unidade', 'opcao', false, ['padrao' => (string) $c->unidade_id] + T::opcoes(['' => 'Nenhuma'] + DB::table('jr_unidades')->where('business_id', $c->business_id)->where('ativa', true)->pluck('nome', 'id')->all()))] : [])))
            ->formulario($c->sigiloso ? 'Tirar o sigilo' : 'Marcar como sigiloso', T::fazer('sigilo', $c->sigiloso ? 'Tirar' : 'Marcar', $u.'/sigilo', [], ['confirmar' => $c->sigiloso ? 'O caso volta a aparecer para o escritório.' : 'Só quem está na lista acima vê o caso, na busca também. Nem o gestor.']));
    }

    /** @param  array<int, string>  $g @return list<array<string, mixed>> */
    private static function acoesDoPrazo(array $g): array
    {
        $u = self::U.'/prazos/{id}/';

        return [T::fazer('conferir', 'Conferir a data', $u.'conferir', [], ['confirmar' => 'Você refez a conta e ela está certa?']), T::fazer('cumprir', 'Cumprido', $u.'cumprir', [T::campo('protocolo', 'Número do protocolo'), T::campo('arquivo', 'Comprovante', 'arquivo', false, ['aceita' => '.pdf,.jpg,.jpeg,.png'])]),
            T::fazer('passar', 'Passar para', $u.'passar', [T::campo('user_id', 'Quem', 'opcao', true, T::opcoes($g))]), T::fazer('cancelar', 'Cancelar', $u.'cancelar', [T::campo('motivo', 'Motivo', 'texto', true)], ['perigo' => true])];
    }

    /** @param  array<int, string>  $g @return list<array<string, mixed>> */
    private static function camposDoCompromisso(array $g): array
    {
        return [T::campo('tipo', 'Tipo', 'opcao', true, T::opcoes((array) config('juridico.compromissos'))), T::campo('titulo', 'O quê', 'texto', true), T::campo('inicio', 'Quando', 'data_hora', true), T::campo('local', 'Local'), T::campo('link', 'Link da sala de vídeo'), T::campo('levar', 'O que levar'), T::campo('responsavel_id', 'Quem vai', 'opcao', false, T::opcoes(['' => 'Quem cuida do caso'] + $g))];
    }

    /** @return list<array<string, mixed>> */
    private static function acoesDoCompromisso(): array
    {
        $u = self::U.'/compromissos/{id}/';

        return [T::fazer('feito', 'Feito', $u.'feito'), T::fazer('lembrete', 'Lembrete ao cliente', $u.'lembrete'), T::fazer('desmarcar', 'Desmarcar', $u.'desmarcar', [], ['perigo' => true])];
    }

    /** @return array{texto: string, tom: string} */
    private static function aviso(\Carbon\CarbonInterface $v): array
    {
        $d = (int) today()->diffInDays($v, false);

        return $d < 0 ? T::selo('Venceu há '.-$d.' dias', 'danger') : ($d === 0 ? T::selo('Vence hoje', 'danger') : ($d <= (int) config('juridico.dias_alerta', 5) ? T::selo('Faltam '.$d.' dias', 'warning') : T::selo('Faltam '.$d.' dias')));
    }

    /** @return array<int, string> */
    private function clientes(int $biz, \Illuminate\Support\Collection $casos): array
    {
        return DB::table('contacts')->where('business_id', $biz)->whereIn('id', $casos->pluck('contact_id')->filter()->unique())->pluck('name', 'id')->all();
    }

    /** @param  array<int, string>  $nomes  @return array{texto: string, href: string} */
    private function link(Caso $c, array $nomes): array
    {
        return ['texto' => ($nomes[$c->contact_id] ?? '—').($c->titulo ? ' · '.$c->titulo : ''), 'href' => $this->urlDo($c)];
    }

    private function urlDo(Caso $c): string
    {
        return self::urlDaGestao((int) $c->id);
    }

    private function etapa(Caso $c): string
    {
        return $c->situacao === 'encerrado' ? 'Encerrado' : (string) config('juridico.etapas.'.($c->etapa ?? 'analise').'.rotulo');
    }

    private function baixar(?string $caminho, string $nome): StreamedResponse
    {
        $d = Storage::disk((string) config('juridico.disco'));
        abort_if($caminho === null || ! $d->exists($caminho), 404);
        $ext = pathinfo($caminho, PATHINFO_EXTENSION);

        return $d->download($caminho, str_ends_with(mb_strtolower($nome), '.'.$ext) ? $nome : $nome.'.'.$ext, ['Cache-Control' => 'no-store, private', 'X-Content-Type-Options' => 'nosniff']);
    }

    private function exigirGestor(Request $r): void
    {
        abort_unless($this->equipe->gestor($this->pessoa($r)), 403);
    }

    /** @return list<array{0: string, 1: string}> */
    private function abas(Request $r): array
    {
        $g = $this->equipe->gestor($this->pessoa($r));

        return array_values(array_filter([['Painel', self::U], ['Quadro', self::U.'/quadro'], ['Publicações', self::U.'/publicacoes'], ['Prazos', '/juridico/escritorio/prazos'], $this->ligada($r, 'pre_cadastro') ? ['Pré-cadastros', self::U.'/pre-cadastros'] : null,
            $g && $this->ligada($r, 'honorarios') && ! ContasDaPessoa::limitada($this->empresa($r)) ? ['Dinheiro', self::U.'/dinheiro'] : null, $g ? ['Equipe', self::U.'/equipe'] : null, $g ? ['Cadastros', self::U.'/cadastros'] : null, $g ? ['Funções', self::U.'/funcoes'] : null]));
    }
}
