<?php

namespace Modules\LinhaCuidado\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Str;
use Modules\Direitos\Entities\Pedido;
use Modules\Direitos\Services\DireitosAcesso;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\Meta;
use Modules\LinhaCuidado\Entities\Plano;

/**
 * Monta o Dossiê do paciente (lote N3 · ADR 0466 D5 · ADR 0467 D1).
 *
 * Tudo o que se sabe do paciente num lugar só, com a ORIGEM de cada dado (ADR 0467 D1):
 *  - `medico_crm`   lançado e assinado no sistema por médico com CRM (ainda sem fonte: Medicina é lote seguinte);
 *  - `equipe`       conferido por profissional da equipe (remédio conferido com a receita);
 *  - `paciente_app` autorrelato no app (check-in de dor);
 *  - `manual`       documento externo anexado ou digitado e não conferido.
 *
 * O paciente vem só pela porta {@see PacientesDaLinha} (Models do Fisio). O Direitos é opcional:
 * lido só se a classe existir e o módulo estiver liberado para o usuário na empresa — sem
 * dependência dura (mesmo idioma do PacientesDaLinha com o Fisio). Registro de psicologia NUNCA
 * entra aqui (ADR 0461 D4): o dossiê só mostra que o psicólogo faz parte da equipe.
 *
 * Nada é inventado: o que não tem fonte volta vazio, e a tela diz o próximo passo.
 */
class DossieDoPaciente
{
    /** Categorias da linha do tempo de documentos → tipos do Fisio (DocumentoPaciente::TIPOS). */
    public const CATEGORIAS = [
        'imagem' => ['rotulo' => 'Exames de imagem', 'tipos' => ['exame_imagem']],
        'laboratorio' => ['rotulo' => 'Laboratório', 'tipos' => ['exame_laboratorial']],
        'laudos' => ['rotulo' => 'Laudos e atestados', 'tipos' => ['laudo_medico', 'atestado']],
        'receitas' => ['rotulo' => 'Receitas', 'tipos' => ['receita']],
        'outros' => ['rotulo' => 'Outros', 'tipos' => ['outro']],
    ];

    public const TIPOS_DOCUMENTO = [
        'exame_imagem' => 'Exame de imagem',
        'exame_laboratorial' => 'Exame laboratorial',
        'laudo_medico' => 'Laudo médico',
        'receita' => 'Receita',
        'atestado' => 'Atestado médico',
        'outro' => 'Outro documento',
    ];

    public const ENVIADO_PELO_APP = 'enviado pela paciente pelo app';

    public function __construct(
        private readonly LinhaCuidadoAcesso $acesso,
        private readonly PacientesDaLinha $pacientes,
    ) {}

    /** Plano deste paciente no alcance do usuário: o aberto mais recente, senão o último. */
    public function planoDoPaciente(int $pacienteId, Authenticatable $user): ?Plano
    {
        return $this->acesso->restringir(Plano::query(), $user)
            ->where('paciente_id', $pacienteId)
            ->orderByRaw("CASE WHEN situacao IN ('rascunho','ativo','pausado') THEN 0 ELSE 1 END")
            ->orderByDesc('id')
            ->first();
    }

    /**
     * Pode abrir o dossiê? Com a carteira, qualquer paciente da empresa; sem ela, só quem está na
     * equipe de um plano do paciente (a mesma regra de quem vê o plano).
     */
    public function podeVer(int $pacienteId, Authenticatable $user): bool
    {
        if ($this->acesso->veCarteira($user)) {
            return true;
        }

        return $this->acesso->restringir(Plano::query(), $user)->where('paciente_id', $pacienteId)->exists();
    }

    /**
     * @param  array<string, mixed>  $ficha  {@see PacientesDaLinha::ficha()}
     * @return array<string, mixed>
     */
    public function montar(array $ficha, ?Plano $plano, Authenticatable $user, int $biz): array
    {
        $id = (int) $ficha['id'];
        $documentos = $this->documentos($id);
        $remedios = $this->remedios($id);
        $direitos = $this->direitos($id, $user, $biz);
        $planoTela = $plano !== null ? $this->plano($plano) : null;

        return [
            'paciente' => [
                'id' => $id,
                'nome' => $ficha['nome'],
                'idade' => $ficha['idade'],
                'cidade' => $ficha['cidade'],
                'alertas' => $ficha['alertas'],
                'bloqueado' => $ficha['bloqueado'],
                'responsavel_fisio' => $ficha['responsavel'],
            ],
            'plano' => $planoTela,
            'pode_criar_plano' => $plano === null && $this->acesso->podeEditar($user),
            'agora' => $this->agora($ficha, $documentos, $remedios, $direitos, $planoTela),
            'todo' => $this->comoUmTodo($documentos, $remedios, $this->pacientes->dorNoApp($id)),
            'categorias' => $this->contagemPorCategoria($documentos),
            'documentos' => $documentos,
            'remedios' => $remedios,
            'direitos' => $direitos,
            'ia' => ['liberada' => false, 'motivo' => 'Disponível no modo pesquisa (ADR 0467)'],
        ];
    }

    /** Categoria do dossiê a partir do tipo do Fisio. */
    public static function categoriaDoTipo(string $tipo): string
    {
        foreach (self::CATEGORIAS as $chave => $c) {
            if (in_array($tipo, $c['tipos'], true)) {
                return $chave;
            }
        }

        return 'outros';
    }

    /** @return list<array<string, mixed>> */
    private function documentos(int $pacienteId): array
    {
        return array_map(static function (array $d) {
            $data = $d['data'] ?? $d['anexado_em'];
            $doApp = $d['origem'] === 'portal';

            return [
                'id' => $d['id'],
                'categoria' => self::categoriaDoTipo($d['tipo']),
                'tipo' => self::TIPOS_DOCUMENTO[$d['tipo']] ?? 'Documento',
                'data' => $data,
                'data_do_papel' => $d['data'] !== null,
                'mes' => $data !== null ? substr((string) $data, 0, 7) : 'sem-data',
                'observacao' => $d['observacao'],
                // Documento externo, anexado na clínica ou enviado pelo app: não conferido (ADR 0467 D2).
                'origem' => 'manual',
                'quem' => $doApp ? self::ENVIADO_PELO_APP : ($d['anexado_por'] !== null ? 'anexado por '.$d['anexado_por'] : 'anexado pela clínica'),
                'pendente' => $d['pendente'],
                'url' => "/fisio/documentos/{$d['id']}/arquivo",
            ];
        }, $this->pacientes->documentos($pacienteId));
    }

    /**
     * Em uso · Suspensos ou encerrados (fim no passado ou frequência com "SUSPENSO") · Histórico
     * (tirados da lista).
     *
     * @return array{em_uso: list<array<string, mixed>>, suspensos: list<array<string, mixed>>, historico: list<array<string, mixed>>}
     */
    private function remedios(int $pacienteId): array
    {
        $hoje = now()->toDateString();
        $grupos = ['em_uso' => [], 'suspensos' => [], 'historico' => []];
        foreach ($this->pacientes->medicamentos($pacienteId) as $m) {
            $conferido = $m['conferido_por'] !== null;
            $linha = [
                'id' => $m['id'],
                'nome' => $m['nome'],
                'dose' => $m['dose'],
                'frequencia' => $m['frequencia'],
                'desde' => $m['desde'],
                'ate' => $m['ate'],
                'origem' => $conferido ? 'equipe' : 'manual',
                'quem' => $conferido ? 'conferido por '.$m['conferido_por'] : ($m['origem'] === 'transcricao' ? 'lido pela IA, não conferido' : 'lançado, não conferido'),
                'removido_em' => $m['removido_em'],
                'motivo' => $m['motivo'],
            ];
            if ($m['removido_em'] !== null) {
                $grupos['historico'][] = $linha;
            } elseif (($m['ate'] !== null && $m['ate'] < $hoje) || Str::contains(Str::upper((string) $m['frequencia']), 'SUSPENSO')) {
                $grupos['suspensos'][] = $linha;
            } else {
                $grupos['em_uso'][] = $linha;
            }
        }

        return $grupos;
    }

    /**
     * Pedidos de direitos do paciente, se o Direitos estiver liberado. Null = módulo fora.
     *
     * @return array{pedidos: list<array<string, mixed>>}|null
     */
    private function direitos(int $pacienteId, Authenticatable $user, int $biz): ?array
    {
        if (! class_exists(DireitosAcesso::class) || ! class_exists(Pedido::class)) {
            return null;
        }
        $acesso = app(DireitosAcesso::class);
        if (! $acesso->liberado($user, $biz)) {
            return null;
        }
        $planos = $acesso->planos($user)->where('paciente_id', $pacienteId)->pluck('id')->map(static fn ($v) => (int) $v)->all();
        if ($planos === []) {
            return ['pedidos' => []];
        }

        $pedidos = Pedido::query()->where('business_id', $biz)->whereIn('plano_id', $planos)->latest('id')->limit(20)->get()
            ->map(static fn (Pedido $p) => [
                'id' => (int) $p->id,
                'tipo' => Pedido::rotuloDoTipo((string) $p->tipo),
                'orgao' => $p->orgao,
                'situacao' => (string) $p->situacao,
                'situacao_rotulo' => Pedido::rotuloDaSituacao((string) $p->situacao),
                'pericia_em' => $p->pericia_em?->toDateString(),
                'plano_id' => (int) $p->plano_id,
                'url' => "/meus-direitos/planos/{$p->plano_id}",
            ])->values()->all();

        return ['pedidos' => $pedidos];
    }

    /** @return array<string, mixed> */
    private function plano(Plano $plano): array
    {
        $plano->loadMissing('linha');
        // business_id explícito além do HasBusinessScope (Tier 0 · ADR 0093).
        $membros = Membro::query()->ativos()->with('usuario:id,first_name,last_name')
            ->where('business_id', $plano->business_id)->where('plano_id', $plano->id)->where('tipo', 'profissional')
            ->orderByDesc('coordenador')->orderBy('id')->get();
        $nomes = $membros->mapWithKeys(static fn (Membro $m) => [(int) $m->id => $m->usuario !== null ? trim($m->usuario->first_name.' '.$m->usuario->last_name) : 'Usuário #'.$m->user_id]);
        $coord = $membros->firstWhere('coordenador', true);

        return [
            'id' => (int) $plano->id,
            'titulo' => $plano->titulo,
            'linha' => $plano->linha?->nome,
            'situacao' => $plano->situacao,
            'inicio' => $plano->inicio->toDateString(),
            'coordenador' => $coord !== null ? ($nomes[(int) $coord->id] ?? null) : null,
            'equipe' => $membros->map(static fn (Membro $m) => [
                'id' => (int) $m->id,
                'nome' => $nomes[(int) $m->id] ?? '',
                'papel' => Membro::rotuloDoPapel($m->papel),
                'conselho' => $m->conselho,
                'registro' => $m->registro,
                'uf' => $m->uf,
                'coordenador' => (bool) $m->coordenador,
            ])->values()->all(),
            'metas' => Meta::query()->where('business_id', $plano->business_id)->where('plano_id', $plano->id)
                ->orderBy('prazo')->orderBy('id')->get()
                ->map(static fn (Meta $m) => [
                    'id' => (int) $m->id,
                    'descricao' => $m->descricao,
                    'prazo' => $m->prazo->toDateString(),
                    'situacao' => $m->situacao,
                    'responsavel' => $nomes[(int) $m->responsavel_id] ?? null,
                ])->values()->all(),
        ];
    }

    /**
     * "O que fazer agora" (padrão MyChart): o que a equipe precisa resolver primeiro. Cada item
     * leva aonde se resolve.
     *
     * @param  array<string, mixed>  $ficha
     * @param  list<array<string, mixed>>  $documentos
     * @param  array<string, list<array<string, mixed>>>  $remedios
     * @param  array{pedidos: list<array<string, mixed>>}|null  $direitos
     * @param  array<string, mixed>|null  $plano
     * @return list<array{chave: string, total: int, titulo: string, detalhe: string, href: string, acao: string, tom: string}>
     */
    private function agora(array $ficha, array $documentos, array $remedios, ?array $direitos, ?array $plano): array
    {
        $id = (int) $ficha['id'];
        $fisioDocs = "/fisio/pacientes/{$id}/documentos";
        $itens = [];

        $transcricoes = $this->pacientes->transcricoesPendentes($id);
        if ($transcricoes > 0) {
            $titulo = $transcricoes === 1 ? '1 receita para conferir' : "{$transcricoes} receitas para conferir";
            $itens[] = self::item('transcricoes', $transcricoes, 'warning', $titulo, 'A IA leu a foto. Nada entra no prontuário antes de alguém da equipe conferir.', $fisioDocs, 'Conferir');
        }

        $doApp = count(array_filter($documentos, static fn ($d) => $d['pendente']));
        if ($doApp > 0) {
            $titulo = $doApp === 1 ? '1 documento enviado pelo app para aceitar' : "{$doApp} documentos enviados pelo app para aceitar";
            $itens[] = self::item('documentos_app', $doApp, 'warning', $titulo, 'Só entra no prontuário depois que a clínica aceita.', $fisioDocs, 'Ver envios');
        }

        $naoConferidos = count(array_filter([...$remedios['em_uso'], ...$remedios['suspensos']], static fn ($m) => $m['origem'] === 'manual'));
        if ($naoConferidos > 0) {
            $titulo = $naoConferidos === 1 ? '1 remédio lançado e não conferido' : "{$naoConferidos} remédios lançados e não conferidos";
            $itens[] = self::item('remedios', $naoConferidos, 'warning', $titulo, 'Confira com a receita antes de usar na conduta.', $fisioDocs, 'Conferir');
        }

        if (! $ficha['tem_cpf']) {
            $itens[] = self::item('cpf', 1, 'danger', 'CPF do paciente não cadastrado', 'Precisa dele para o recibo de saúde e para os pedidos de direitos.', "/contacts/{$ficha['contact_id']}/edit", 'Completar cadastro');
        }

        if ($direitos !== null) {
            $preparando = array_values(array_filter($direitos['pedidos'], static fn ($p) => $p['situacao'] === 'preparando'));
            $n = count($preparando);
            if ($n > 0) {
                $titulo = $n === 1 ? '1 pedido de direitos em preparação' : "{$n} pedidos de direitos em preparação";
                $itens[] = self::item('direitos', $n, 'info', $titulo, 'Ainda não foi protocolado.', (string) $preparando[0]['url'], 'Abrir');
            }
        }

        if ($plano !== null && $plano['equipe'] === []) {
            $itens[] = self::item('equipe', 1, 'info', 'O plano ainda não tem profissional na equipe', 'Inclua o primeiro profissional da equipe.', "/linha-cuidado/planos/{$plano['id']}", 'Montar equipe');
        }

        return $itens;
    }

    /** @return array{chave: string, total: int, titulo: string, detalhe: string, href: string, acao: string, tom: string} */
    private static function item(string $chave, int $total, string $tom, string $titulo, string $detalhe, string $href, string $acao): array
    {
        return ['chave' => $chave, 'total' => $total, 'titulo' => $titulo, 'detalhe' => $detalhe, 'href' => $href, 'acao' => $acao, 'tom' => $tom];
    }

    /**
     * "O paciente como um todo": o que veio do app e o que a equipe tem, cada um com a origem.
     *
     * @param  list<array<string, mixed>>  $documentos
     * @param  array<string, list<array<string, mixed>>>  $remedios
     * @param  array{media: float, registros: int, ultimo: string}|null  $dor
     * @return array{paciente: list<array<string, string>>, equipe: list<array<string, string>>}
     */
    private function comoUmTodo(array $documentos, array $remedios, ?array $dor): array
    {
        $paciente = [];
        if ($dor !== null) {
            $paciente[] = ['titulo' => 'Dor diária', 'detalhe' => str_replace('.', ',', (string) $dor['media']).' de 10 · média de '.$dor['registros'].' check-ins em 30 dias', 'origem' => 'paciente_app'];
        }
        $doApp = count(array_filter($documentos, static fn ($d) => $d['quem'] === self::ENVIADO_PELO_APP));
        if ($doApp > 0) {
            $paciente[] = ['titulo' => 'Documentos enviados pelo app', 'detalhe' => $doApp.' · documento externo, não conferido', 'origem' => 'manual'];
        }

        $equipe = [];
        $clinicos = array_values(array_filter($documentos, static fn ($d) => in_array($d['categoria'], ['laudos', 'laboratorio', 'imagem'], true)));
        foreach (array_slice($clinicos, 0, 4) as $d) {
            $equipe[] = [
                'titulo' => $d['tipo'].($d['observacao'] ? ' · '.Str::limit((string) $d['observacao'], 60) : ''),
                'detalhe' => Str::ucfirst((string) $d['quem']).' · não conferido',
                'origem' => 'manual',
            ];
        }
        $conferidos = count(array_filter($remedios['em_uso'], static fn ($m) => $m['origem'] === 'equipe'));
        if ($conferidos > 0) {
            $equipe[] = ['titulo' => 'Remédios em uso conferidos', 'detalhe' => $conferidos.' conferidos pela equipe com a receita', 'origem' => 'equipe'];
        }

        return ['paciente' => $paciente, 'equipe' => $equipe];
    }

    /**
     * @param  list<array<string, mixed>>  $documentos
     * @return list<array{chave: string, rotulo: string, total: int}>
     */
    private function contagemPorCategoria(array $documentos): array
    {
        $out = [];
        foreach (self::CATEGORIAS as $chave => $c) {
            $out[] = ['chave' => $chave, 'rotulo' => $c['rotulo'], 'total' => count(array_filter($documentos, static fn ($d) => $d['categoria'] === $chave))];
        }

        return $out;
    }
}
