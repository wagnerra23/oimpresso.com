<?php

declare(strict_types=1);

namespace Modules\Jana\Services;

use App\Utils\ModuleUtil;
use Closure;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use InvalidArgumentException;
use Modules\Jana\Entities\Assunto;
use Modules\Jana\Entities\Conversa;

/**
 * Os assuntos de uma pessoa na tela única da Jana (UC-JUNICA-55, etapa 6 do charter).
 *
 * - Os de partida vêm dos módulos que a empresa tem ({@see self::DE_PARTIDA}): nascem na primeira
 *   vez que a pessoa abre a lista. Vendas vale para toda empresa.
 * - A pessoa cria os dela (nome de 1 a 24 letras, sem repetir) e só esses se apagam. Apagar devolve
 *   as mensagens para a conversa de hoje (Tudo) e tira o assunto da lista.
 * - Cada assunto tem a sua conversa em `jana_conversas`, com status `assunto`: o chat da Jana
 *   continua igual, só muda a conversa onde a mensagem cai.
 *
 * Tier 0 (ADR 0093): tudo filtra por `business_id` e `user_id` explícitos.
 */
class AssuntosDaJana
{
    /** Ligada para toda empresa válida. Sem chave por empresa desde 2026-12-17 (decisão [W]: "retire a chave e ligue para todos"). */
    public static function ligada(int $businessId): bool
    {
        return $businessId > 0;
    }

    /**
     * Nome do assunto => módulos (chave do pacote) que o trazem; lista vazia = toda empresa.
     * Ordem = ordem na lista (protótipo `ASS`).
     */
    public const DE_PARTIDA = [
        'Cobrança'       => ['financeiro_module'],
        'Produção'       => ['producao_module', 'repair_module', 'manufacturing_module'],
        'Vendas'         => [],
        'Contas e notas' => ['financeiro_module', 'nfebrasil_module'],
        self::CHAMADOS   => [],
    ];

    /** Só do superadmin: é onde ele decide o que a equipe e o Claude resolveram (ADR 0509, UC-VOZ-39). */
    public const CHAMADOS = 'Chamados';

    /**
     * As perguntas prontas de cada assunto de partida (UC-JUNICA-57), copiadas do protótipo
     * (`jana-unica-page.jsx`, campo `q` de `ASS`). Assunto criado pela pessoa não tem: a tela
     * mostra as de Tudo. Fica de fora o "O Bar do Zé pagou?" do protótipo: é um cliente de exemplo.
     */
    public const PERGUNTAS = [
        'Cobrança'       => ['Quem está devendo?'],
        'Produção'       => ['O que pode atrasar?'],
        'Vendas'         => ['Faça um relatório das vendas do mês'],
        'Contas e notas' => ['Como está o caixa da semana?'],
        self::CHAMADOS   => ['Quais chamados ainda ninguém pegou?'],
    ];

    /**
     * Os tipos de decisão do motor que entram em cada assunto de partida (UC-JUNICA-59), pela
     * distribuição aprovada pelo [W] em 2026-12-17. Tudo continua com todas; tipo fora desta lista
     * (o recado a uma pessoa, por exemplo) fica só em Tudo, e o mesmo vale quando a empresa não tem o
     * assunto. Assunto criado pela pessoa não tem decisões.
     */
    public const DECISOES = [
        'Cobrança'       => ['cobrar_cliente', 'lembrar_antes_vencimento', 'lembrar_titulo_grande'],
        'Produção'       => ['avisar_atraso_os', 'repor_estoque'],
        'Vendas'         => ['lembrar_orcamento', 'reativar_cliente', 'orcamento_pela_conversa', 'revisar_margem_orcamento', 'revisar_preco_produto', 'revisar_vendas_mes'],
        'Contas e notas' => ['corrigir_nfe_rejeitada', 'aprovar_pagamento', 'revisar_furo_caixa', 'renovar_certificado'],
    ];

    /** @var Closure(int, string): bool */
    private Closure $temModulo;

    /** @param  (Closure(int, string): bool)|null  $temModulo  quem responde se a empresa tem o módulo; padrão = o pacote (ModuleUtil) */
    public function __construct(?Closure $temModulo = null)
    {
        $this->temModulo = $temModulo ?? static fn (int $biz, string $modulo): bool => (bool) app(ModuleUtil::class)->hasThePermissionInSubscription($biz, $modulo, 'superadmin_package');
    }

    /**
     * Os assuntos da pessoa, os de partida primeiro (na ordem acima) e depois os dela.
     *
     * @return list<array{id: int, nome: string, conversa_id: int, meu: bool, decisoes: list<string>, ultima_em: ?string, criado_em: ?string}>
     */
    public function daPessoa(int $businessId, int $userId): array
    {
        if ($businessId <= 0 || $userId <= 0) {
            return [];
        }
        $this->criarOsDePartida($businessId, $userId);
        $ordem = array_flip(array_keys(self::DE_PARTIDA));

        $assuntos = Assunto::query()->where('business_id', $businessId)->where('user_id', $userId)->orderBy('id')->get();
        // A última mensagem de cada assunto põe a linha dele no dia certo da lista (UC-JUNICA-89).
        $ultimas = DB::table('jana_mensagens as m')->join('jana_conversas as c', 'c.id', '=', 'm.conversa_id')
            ->where('c.business_id', $businessId)->where('c.user_id', $userId)
            ->whereIn('m.conversa_id', $assuntos->pluck('conversa_id')->all())->whereIn('m.role', ['user', 'assistant'])
            ->groupBy('m.conversa_id')->selectRaw('m.conversa_id, MAX(m.created_at) as em')->pluck('em', 'conversa_id');
        $iso = static fn (mixed $em): ?string => $em ? Carbon::parse($em)->toIso8601String() : null;

        return $assuntos
            // Quem deixou de ser superadmin guarda a conversa, mas o canal some da lista.
            ->reject(fn (Assunto $a): bool => ! $a->criado_pela_pessoa && $a->nome === self::CHAMADOS && ! self::veChamados($userId))
            ->sortBy(static fn (Assunto $a): int => $a->criado_pela_pessoa ? 100 : ($ordem[$a->nome] ?? 99), SORT_REGULAR)
            ->map(static fn (Assunto $a): array => [
                'id'          => (int) $a->id,
                'nome'        => (string) $a->nome,
                'conversa_id' => (int) $a->conversa_id,
                'meu'         => (bool) $a->criado_pela_pessoa,
                'decisoes'    => $a->criado_pela_pessoa ? [] : (self::DECISOES[(string) $a->nome] ?? []),
                'ultima_em'   => $iso($ultimas[$a->conversa_id] ?? null),
                'criado_em'   => $iso($a->getAttribute('created_at')),
            ])->values()->all();
    }

    /** O assunto da conversa, quando ela é de um assunto desta pessoa. */
    public function daConversa(int $businessId, int $userId, int $conversaId): ?array
    {
        $a = Assunto::query()->where('business_id', $businessId)->where('user_id', $userId)->where('conversa_id', $conversaId)->first();

        if ($a === null) {
            return null;
        }
        $meu = (bool) $a->criado_pela_pessoa;

        return [
            'id'         => (int) $a->id,
            'nome'       => (string) $a->nome,
            'meu'        => $meu,
            'combinados' => $a->combinados ?? [],
            'perguntas'  => $meu ? [] : (self::PERGUNTAS[(string) $a->nome] ?? []),
            'decisoes'   => $meu ? [] : (self::DECISOES[(string) $a->nome] ?? []),
        ];
    }

    /**
     * As mensagens dos assuntos da pessoa que entram em Tudo (UC-JUNICA-63): as ditas desde que a conversa
     * de hoje começou, cada uma com o assunto a que pertence, para a tela mostrar o selo. Conversa que não
     * é a de hoje (anterior ou de assunto) não recebe nada.
     *
     * @return list<array{id: int, role: string, content: string, created_at: string, assunto: array{id: int, nome: string, conversa_id: int}}>
     */
    public function mensagensEmTudo(Conversa $tudo): array
    {
        $businessId = (int) $tudo->business_id;
        $userId = (int) $tudo->user_id;
        if ($businessId <= 0 || $userId <= 0 || $tudo->status !== 'ativa' || ! self::ligada($businessId)
            || (int) (Conversa::abertaDe($businessId, $userId)?->id ?? 0) !== (int) $tudo->id) {
            return [];
        }
        $porConversa = Assunto::query()->where('business_id', $businessId)->where('user_id', $userId)->get(['id', 'nome', 'conversa_id'])
            ->keyBy('conversa_id');
        if ($porConversa->isEmpty()) {
            return [];
        }
        // As conversas são da mesma empresa e pessoa (conferido acima); o join repete a conferência na consulta.
        $linhas = DB::table('jana_mensagens as m')
            ->join('jana_conversas as c', 'c.id', '=', 'm.conversa_id')
            ->where('c.business_id', $businessId)->where('c.user_id', $userId)
            ->whereIn('m.conversa_id', $porConversa->keys()->all())
            ->when($tudo->iniciada_em, fn ($q, $desde) => $q->where('m.created_at', '>=', $desde))
            ->orderBy('m.created_at')->orderBy('m.id')->limit(200)
            ->get(['m.id', 'm.conversa_id', 'm.role', 'm.content', 'm.created_at']);

        return $linhas->map(static function (object $m) use ($porConversa): array {
            $a = $porConversa[$m->conversa_id];

            return [
                'id'         => (int) $m->id,
                'role'       => (string) $m->role,
                'content'    => (string) $m->content,
                'created_at' => Carbon::parse($m->created_at)->toIso8601String(),
                'assunto'    => ['id' => (int) $a->id, 'nome' => (string) $a->nome, 'conversa_id' => (int) $a->conversa_id],
            ];
        })->values()->all();
    }

    /**
     * A última conversa do assunto (UC-JUNICA-75): a pergunta mais recente que a pessoa fez ali num dia
     * anterior a hoje, com o começo da resposta da Jana. A de hoje já está na conversa logo abaixo.
     * Só da conversa de um assunto desta pessoa nesta empresa; fora disso, `null`.
     *
     * @return array{mensagem_id: int, quando: string, pergunta: string, resposta: ?string}|null
     */
    public function ultimaConversa(int $businessId, int $userId, int $conversaId): ?array
    {
        if ($businessId <= 0 || $userId <= 0 || $conversaId <= 0) {
            return null;
        }
        $doAssunto = Assunto::query()->where('business_id', $businessId)->where('user_id', $userId)->where('conversa_id', $conversaId)->exists()
            && Conversa::query()->where('business_id', $businessId)->where('user_id', $userId)->whereKey($conversaId)->exists();
        if (! $doAssunto) {
            return null;
        }
        // A conversa já foi conferida (empresa e pessoa) acima.
        $pergunta = DB::table('jana_mensagens')->where('conversa_id', $conversaId)->where('role', 'user')
            ->where('created_at', '<', now()->startOfDay())->orderByDesc('created_at')->orderByDesc('id')->first(['id', 'content', 'created_at']);
        if ($pergunta === null) {
            return null;
        }
        $resposta = DB::table('jana_mensagens')->where('conversa_id', $conversaId)->where('role', 'assistant')
            ->where('id', '>', $pergunta->id)->orderBy('id')->value('content');

        return [
            'mensagem_id' => (int) $pergunta->id,
            'quando'      => self::quando(Carbon::parse($pergunta->created_at)),
            'pergunta'    => self::trecho((string) $pergunta->content, 120),
            'resposta'    => $resposta === null ? null : self::trecho((string) $resposta, 160),
        ];
    }

    /** "ontem", o dia da semana até 6 dias atrás, e "em dd/mm" depois disso (protótipo: "Última conversa, ontem"). */
    private static function quando(Carbon $em): string
    {
        $dias = (int) $em->copy()->startOfDay()->diffInDays(now()->startOfDay());
        if ($dias <= 1) {
            return 'ontem';
        }
        if ($dias <= 6) {
            return ['domingo', 'segunda', 'terça', 'quarta', 'quinta', 'sexta', 'sábado'][$em->dayOfWeek];
        }

        return 'em '.$em->format('d/m');
    }

    private static function trecho(string $texto, int $max): string
    {
        $t = trim((string) preg_replace('/\s+/u', ' ', strip_tags($texto)));

        return mb_strlen($t) > $max ? rtrim(mb_substr($t, 0, $max - 1)).'…' : $t;
    }

    /** Cria um assunto da pessoa e devolve o id da conversa dele. */
    public function criar(int $businessId, int $userId, string $nome): int
    {
        $nome = trim((string) preg_replace('/\s+/u', ' ', $nome));
        if ($businessId <= 0 || $userId <= 0) {
            throw new InvalidArgumentException('Não deu para criar o assunto.');
        }
        if ($nome === '' || mb_strlen($nome) > Assunto::MAX_NOME) {
            throw new InvalidArgumentException('O nome do assunto precisa ter de 1 a '.Assunto::MAX_NOME.' letras.');
        }
        $this->criarOsDePartida($businessId, $userId);
        $existe = Assunto::query()->where('business_id', $businessId)->where('user_id', $userId)->get(['nome'])
            ->contains(static fn (Assunto $a): bool => mb_strtolower((string) $a->nome) === mb_strtolower($nome));
        if ($existe) {
            throw new InvalidArgumentException('Você já tem um assunto com esse nome.');
        }

        return (int) $this->novo($businessId, $userId, $nome, null, true)->conversa_id;
    }

    /**
     * Apaga um assunto que a pessoa criou: as mensagens voltam para a conversa de hoje (Tudo) e a
     * conversa do assunto sai. Assunto de partida não se apaga.
     */
    public function apagar(int $businessId, int $userId, int $assuntoId): void
    {
        $a = Assunto::query()->where('business_id', $businessId)->where('user_id', $userId)->whereKey($assuntoId)->first();
        if ($a === null) {
            throw new InvalidArgumentException('Esse assunto não existe mais.');
        }
        if (! $a->criado_pela_pessoa) {
            throw new InvalidArgumentException('Só o assunto que você criou pode ser apagado.');
        }

        DB::transaction(function () use ($a, $businessId, $userId): void {
            $doAssunto = Conversa::query()->where('business_id', $businessId)->where('user_id', $userId)->whereKey($a->conversa_id)->first();
            if ($doAssunto !== null) {
                $tudo = Conversa::abertaDe($businessId, $userId);
                if ($tudo === null) {
                    // Sem conversa de hoje: a do assunto passa a ser ela, com tudo o que foi dito.
                    $doAssunto->update(['status' => 'ativa']);
                } else {
                    // A conversa já foi conferida (empresa e pessoa) acima.
                    DB::table('jana_mensagens')->where('conversa_id', $doAssunto->id)->update(['conversa_id' => $tudo->id]);
                    DB::table('jana_sugestoes')->where('conversa_id', $doAssunto->id)->update(['conversa_id' => $tudo->id]);
                    $doAssunto->delete();
                }
            }
            $a->delete();
        });
    }

    private function criarOsDePartida(int $businessId, int $userId): void
    {
        $tem = Assunto::query()->where('business_id', $businessId)->where('user_id', $userId)->pluck('nome')
            // O nome é único por pessoa: quem já criou um assunto com este nome fica com o dela.
            ->map(static fn ($n): string => mb_strtolower((string) $n))->all();
        foreach (self::DE_PARTIDA as $nome => $modulos) {
            if (in_array(mb_strtolower($nome), $tem, true) || ($nome === self::CHAMADOS && ! self::veChamados($userId))) {
                continue;
            }
            $modulo = $modulos === [] ? 'nucleo' : null;
            foreach ($modulos as $m) {
                if (($this->temModulo)($businessId, $m)) {
                    $modulo = $m;
                    break;
                }
            }
            if ($modulo !== null) {
                $this->novo($businessId, $userId, $nome, $modulo, false);
            }
        }
    }

    /** O canal existe para esta pessoa: ela decide, e a tela de Chamados está no sistema. */
    private static function veChamados(int $userId): bool
    {
        $quem = auth()->user();

        return $quem !== null && (int) $quem->getAuthIdentifier() === $userId && Route::has('voz-do-cliente.decisoes') && $quem->can('superadmin');
    }

    /** A conversa do canal Chamados, para o atalho `?canal=chamados`; null para quem não o tem. */
    public function conversaDosChamados(int $businessId, int $userId): ?int
    {
        foreach ($this->daPessoa($businessId, $userId) as $a) {
            if (! $a['meu'] && $a['nome'] === self::CHAMADOS) {
                return $a['conversa_id'];
            }
        }

        return null;
    }

    private function novo(int $businessId, int $userId, string $nome, ?string $modulo, bool $daPessoa): Assunto
    {
        return DB::transaction(function () use ($businessId, $userId, $nome, $modulo, $daPessoa): Assunto {
            $conversa = Conversa::create([
                'business_id' => $businessId,
                'user_id'     => $userId,
                'titulo'      => $nome,
                'status'      => Assunto::STATUS_DA_CONVERSA,
                'iniciada_em' => now(),
            ]);

            return Assunto::query()->create([
                'business_id'        => $businessId,
                'user_id'            => $userId,
                'conversa_id'        => (int) $conversa->id,
                'nome'               => $nome,
                'modulo'             => $modulo,
                'criado_pela_pessoa' => $daPessoa,
            ]);
        });
    }
}
