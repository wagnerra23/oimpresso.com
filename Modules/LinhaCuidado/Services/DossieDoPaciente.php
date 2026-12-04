<?php

namespace Modules\LinhaCuidado\Services;

use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Str;
use Modules\LinhaCuidado\Entities\Membro;
use Modules\LinhaCuidado\Entities\Meta;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\Dossie\SecoesDoDossie;
use Throwable;

/**
 * Monta o Dossiê do paciente (lote N3 · ADR 0466 D5 · ADR 0467 D1).
 *
 * Tudo o que se sabe do paciente num lugar só, com a ORIGEM de cada dado (ADR 0467 D1):
 *  - `medico_crm`   lançado e assinado no sistema por médico com CRM (ainda sem fonte: Medicina é lote seguinte);
 *  - `equipe`       conferido por profissional da equipe (remédio conferido com a receita);
 *  - `paciente_app` autorrelato no app (check-in de dor);
 *  - `manual`       documento externo anexado ou digitado e não conferido.
 *
 * O paciente vem só pela porta {@see PacientesDaLinha} (Models do Fisio). Os pedidos e prazos do
 * Direitos entram como SEÇÃO pelo contrato {@see \Modules\LinhaCuidado\Contracts\SecaoDoDossie}
 * (ADR 0485 D2): o LinhaCuidado não importa o Direitos; sem a seção registrada ou liberada, ela
 * volta null. Registro de psicologia NUNCA entra aqui (ADR 0461 D4): o dossiê só mostra que o
 * psicólogo faz parte da equipe.
 *
 * Duas camadas do MESMO dossiê (ADR 0485 D2):
 *  - completa ({@see montar}): a equipe do plano, na tela `LinhaCuidado/Dossie`;
 *  - da associação ({@see camadaDaAssociacao}, {@see saudeDaAssociacao}): a ficha do associado no
 *    Associacoes. Sem o aceite `dossie_saude` do próprio associado, CID, dor e laudo não saem do
 *    servidor (ADR 0463 D6); a seção de Direitos continua, com a regra de acesso do Direitos.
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

    /** Motivos de uma aba da camada da associação fechada (a tela explica cada um). */
    public const SEM_MODULO = 'sem_modulo';

    public const SEM_PERMISSAO = 'sem_permissao';

    public const SEM_PACIENTE = 'sem_paciente';

    public const SEM_AUTORIZACAO = 'sem_autorizacao';

    public function __construct(
        private readonly LinhaCuidadoAcesso $acesso,
        private readonly PacientesDaLinha $pacientes,
        private readonly SecoesDoDossie $secoes,
        private readonly RegistroDeAcesso $registro,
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
     * Seção de Direitos na camada completa: pedidos do paciente, se a seção estiver registrada e
     * liberada. Null = módulo fora.
     *
     * @return array{pedidos: list<array<string, mixed>>}|null
     */
    private function direitos(int $pacienteId, Authenticatable $user, int $biz): ?array
    {
        $secao = $this->secaoDoPaciente('direitos', $pacienteId, $user, $biz);
        if ($secao === null) {
            return null;
        }

        return ['pedidos' => array_map(static fn (array $p) => [
            'id' => $p['id'],
            'tipo' => $p['tipo'],
            'orgao' => $p['orgao'],
            'situacao' => $p['situacao'],
            'situacao_rotulo' => $p['situacao_rotulo'],
            'pericia_em' => $p['pericia_em'],
            'plano_id' => $p['plano_id'],
            'url' => $p['url'],
        ], $secao['itens'])];
    }

    /**
     * Seção de outro módulo para o paciente. Null = seção não registrada ou não liberada.
     *
     * @return array{planos: list<int>, itens: list<array<string, mixed>>}|null
     */
    private function secaoDoPaciente(string $chave, int $pacienteId, Authenticatable $user, int $biz): ?array
    {
        $secao = $this->secoes->secao($chave);
        if ($secao === null || ! $secao->liberada($user, $biz)) {
            return null;
        }

        return $secao->doPaciente($pacienteId, $user, $biz);
    }

    /**
     * Camada da associação (ADR 0485 D2 · ADR 0463 D6): as abas Saúde, Documentos e Direitos da
     * ficha do associado. Saúde e Documentos só com o LinhaCuidado liberado para o usuário, o
     * paciente no alcance dele E o aceite `dossie_saude` do próprio associado; sem um dos três, a aba
     * diz qual falta e nada clínico sai do servidor. Direitos segue a regra do Direitos, sem depender
     * do aceite de saúde (pedido de direito não é dado clínico).
     *
     * @return array{saude: array<string, mixed>, documentos: array<string, mixed>, direitos: array<string, mixed>}
     */
    public function camadaDaAssociacao(?int $pacienteId, Authenticatable $user, int $biz, bool $aceiteDossieSaude): array
    {
        $dossie = $this->dossieDaAssociacao($pacienteId, $user, $biz, $aceiteDossieSaude);

        return [
            'saude' => $dossie['motivo'] === null
                ? ['liberado' => true, 'motivo' => null, 'plano' => $dossie['dados']['plano'] ?? null, 'agora' => $dossie['dados']['agora'] ?? [], 'href' => "/linha-cuidado/pacientes/{$pacienteId}"]
                : ['liberado' => false, 'motivo' => $dossie['motivo'], 'plano' => null, 'agora' => [], 'href' => null],
            'documentos' => $dossie['motivo'] === null
                ? ['liberado' => true, 'motivo' => null, 'itens' => array_slice((array) ($dossie['dados']['documentos'] ?? []), 0, 30), 'href' => "/fisio/pacientes/{$pacienteId}/documentos"]
                : ['liberado' => false, 'motivo' => $dossie['motivo'], 'itens' => [], 'href' => null],
            'direitos' => $this->direitosDaAssociacao($pacienteId, $user, $biz),
        ];
    }

    /**
     * Bloco de saúde da camada da associação. `null` sem o aceite `dossie_saude`: nenhuma chave
     * clínica (CID, dor, laudo) vai para a tela nem para a API (ADR 0463 D6). Com o aceite, a
     * estrutura existe e os valores chegam com os atendimentos (US-ASSOC-021) e o laudo (US-ASSOC-010).
     *
     * @return array{desde: string|null, cid: string|null, dor: list<array{data: string, nota: int}>, laudo: string|null}|null
     */
    public static function saudeDaAssociacao(bool $aceiteDossieSaude, ?string $desde): ?array
    {
        if (! $aceiteDossieSaude) {
            return null;
        }

        return ['desde' => $desde, 'cid' => null, 'dor' => [], 'laudo' => null];
    }

    /** @return array{motivo: string|null, dados: array<string, mixed>} */
    private function dossieDaAssociacao(?int $pacienteId, Authenticatable $user, int $biz, bool $aceite): array
    {
        if (! $this->acesso->liberado($user, $biz)) {
            return ['motivo' => self::SEM_PERMISSAO, 'dados' => []];
        }
        if ($pacienteId === null) {
            return ['motivo' => self::SEM_PACIENTE, 'dados' => []];
        }
        if (! $aceite) {
            return ['motivo' => self::SEM_AUTORIZACAO, 'dados' => []];
        }
        if (! $this->podeVer($pacienteId, $user)) {
            return ['motivo' => self::SEM_PERMISSAO, 'dados' => []];
        }
        try {
            $ficha = $this->pacientes->ficha($pacienteId);
            if ($ficha === null) {
                return ['motivo' => self::SEM_PACIENTE, 'dados' => []];
            }
            $plano = $this->planoDoPaciente($pacienteId, $user);
            // Mesmo registro de acesso da camada completa: abrir a ficha com saúde fica no log do plano.
            if ($plano !== null) {
                $this->registro->registrar($plano, $user, 'dossie_visto', ['origem' => 'ficha_do_associado']);
            }

            return ['motivo' => null, 'dados' => $this->montar($ficha, $plano, $user, $biz)];
        } catch (Throwable $e) {
            report($e);

            return ['motivo' => self::SEM_MODULO, 'dados' => []];
        }
    }

    /** @return array<string, mixed> */
    private function direitosDaAssociacao(?int $pacienteId, Authenticatable $user, int $biz): array
    {
        $secao = $this->secoes->secao('direitos');
        if ($secao === null) {
            return ['liberado' => false, 'motivo' => self::SEM_MODULO, 'pedidos' => []];
        }
        if (! $secao->liberada($user, $biz)) {
            return ['liberado' => false, 'motivo' => self::SEM_PERMISSAO, 'pedidos' => []];
        }
        if ($pacienteId === null) {
            return ['liberado' => true, 'motivo' => self::SEM_PACIENTE, 'pedidos' => []];
        }
        $dados = $secao->doPaciente($pacienteId, $user, $biz);
        $planos = $dados['planos'];

        return [
            'liberado' => true,
            'motivo' => null,
            'pedidos' => array_map(static fn (array $p) => [
                'id' => $p['id'],
                'tipo' => $p['tipo'],
                'situacao' => $p['situacao'],
                'situacao_rotulo' => $p['situacao_rotulo'],
                'pericia_em' => $p['pericia_em'],
                'prazo_recurso_ate' => $p['prazo_recurso_ate'],
                'href' => $p['url'],
            ], $dados['itens']),
            'novo_href' => $planos === [] ? '/meus-direitos' : "/meus-direitos/planos/{$planos[0]}",
        ];
    }

    /**
     * Cabeçalho de um plano para a tela de outro módulo que abre o caso pelo plano (o dossiê de
     * direitos, `/meus-direitos/planos/{id}`): o paciente vem pela mesma porta do dossiê.
     *
     * @return array{id: int, titulo: string|null, linha: string, paciente: string, situacao: string|null}
     */
    public function resumoDoPlano(Plano $plano): array
    {
        $plano->loadMissing('linha');

        return [
            'id' => (int) $plano->id,
            'titulo' => $plano->titulo,
            'linha' => $plano->linha->nome ?? '',
            'paciente' => $this->pacientes->nome((int) $plano->paciente_id) ?? 'Paciente #'.$plano->paciente_id,
            'situacao' => $plano->situacao,
        ];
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
