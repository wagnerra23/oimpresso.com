<?php

namespace Modules\Ponto\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Ponto\Entities\Importacao;
use Modules\Ponto\Http\Requests\ImportacaoAfdRequest;
use Modules\Ponto\Services\AfdParserService;

class ImportacaoController extends Controller
{
    protected $parser;

    public function __construct(AfdParserService $parser)
    {
        $this->parser = $parser;
    }

    public function index(Request $request): Response
    {
        $businessId = session('business.id') ?: $request->user()->business_id;
        $filtros = self::filtrosDaLista($request);

        // Onda F backend (2026-12-14): busca pelo nome do arquivo, filtro por estado e ordem no
        // SERVIDOR, valendo para todas as páginas (`withQueryString` leva os filtros adiante).
        $query = Importacao::where('business_id', $businessId)
            ->with('usuario:id,first_name,last_name')
            ->when($filtros['q'], fn ($q) => $q->where('nome_arquivo', 'like', '%' . $filtros['q'] . '%'))
            ->when($filtros['estado'], fn ($q) => $q->whereIn('estado', self::ESTADOS_DO_FILTRO[$filtros['estado']]));

        match ($filtros['ordem']) {
            'antigas' => $query->orderBy('created_at'),
            'arquivo' => $query->orderBy('nome_arquivo'),
            default   => $query->orderByDesc('created_at'),
        };

        $paginated = $query
            ->orderByDesc('id')
            ->paginate(20)
            ->withQueryString();

        $paginated->getCollection()->transform(fn ($i) => [
            'id'               => $i->id,
            'tipo'             => $i->tipo,
            'nome_arquivo'     => $i->nome_arquivo,
            'tamanho_bytes'    => (int) $i->tamanho_bytes,
            'estado'           => $i->estado,
            'linhas_processadas' => (int) ($i->linhas_processadas ?? 0),
            // US-PONTO-012 (SDD §9 D-8) — mesma correção do `show()`: a coluna real é
            // `linhas_sucesso`. O `Importacoes/Index.tsx:111` renderiza `{linhas_criadas}/{processadas}`,
            // então a lista mostrava `0/N` para toda importação.
            'linhas_criadas'   => (int) ($i->linhas_sucesso ?? 0),
            'created_at'       => optional($i->created_at)->format('Y-m-d H:i'),
            'created_at_human' => optional($i->created_at)->diffForHumans(),
            'usuario'          => optional($i->usuario)->first_name,
        ]);

        return Inertia::render('Ponto/Importacoes/Index', [
            'importacoes' => $paginated,
            'filtros'     => $filtros,
        ]);
    }

    /**
     * Estado do filtro (vocabulário da tela, o do StatusBadge kind='importacao') → estados
     * gravados. Whitelist: chave fora daqui é ignorada. "Concluída com erros" conta como erro —
     * o arquivo terminou, mas com linhas recusadas que pedem atenção.
     */
    public const ESTADOS_DO_FILTRO = [
        'pendente'    => [Importacao::ESTADO_PENDENTE],
        'processando' => [Importacao::ESTADO_PROCESSANDO],
        'sucesso'     => [Importacao::ESTADO_CONCLUIDA],
        'erro'        => [Importacao::ESTADO_FALHOU, Importacao::ESTADO_CONCLUIDA_COM_ERROS],
    ];

    /** Ordens aceitas (whitelist). Default: mais recentes primeiro. */
    public const ORDENS = ['recentes', 'antigas', 'arquivo'];

    /**
     * @return array{q: string|null, estado: string|null, ordem: string}
     */
    private static function filtrosDaLista(Request $request): array
    {
        $q = trim((string) $request->input('q', ''));
        $estado = (string) $request->input('estado', '');
        $ordem = (string) $request->input('ordem', 'recentes');

        return [
            'q'      => $q !== '' ? mb_substr($q, 0, 100) : null,
            'estado' => array_key_exists($estado, self::ESTADOS_DO_FILTRO) ? $estado : null,
            'ordem'  => in_array($ordem, self::ORDENS, true) ? $ordem : 'recentes',
        ];
    }

    public function create(): Response
    {
        return Inertia::render('Ponto/Importacoes/Create');
    }

    public function store(ImportacaoAfdRequest $request): RedirectResponse
    {
        $arquivo = $request->file('arquivo');
        $hash = hash_file('sha256', $arquivo->getRealPath());
        $businessId = session('business.id') ?: $request->user()->business_id;

        // Dedup por hash
        $existente = Importacao::where('business_id', $businessId)
            ->where('hash_arquivo', $hash)
            ->first();

        if ($existente) {
            return back()->withErrors([
                'arquivo' => "Arquivo já foi importado em {$existente->created_at} (ID #{$existente->id}).",
            ]);
        }

        // Disco PRIVADO (LGPD Art. 46) — o `local` deste app é public/uploads (UC-IMPCRE-04).
        $path = $arquivo->store("ponto/importacoes/{$businessId}", Importacao::discoPrivado());
        if ($path === false) {
            return back()->withErrors(['arquivo' => 'Não foi possível guardar o arquivo. Tente de novo.']);
        }

        $importacao = Importacao::create([
            'business_id'    => $businessId,
            'tipo'           => $request->input('tipo', 'AFD'),
            'nome_arquivo'   => $arquivo->getClientOriginalName(),
            'arquivo_path'   => $path,
            'hash_arquivo'   => $hash,
            'tamanho_bytes'  => $arquivo->getSize(),
            'usuario_id'     => $request->user()->id,
        ]);

        // Dispara processamento assíncrono.
        // Multi-tenant Tier 0 (ADR 0093): job exige $businessId no constructor
        // pra resolver tenant sem session no queue worker.
        // Com a fila sync o job roda aqui mesmo e, se falhar, a SyncQueue chama
        // failed() (marca FALHOU) e relança. O usuário vai para a tela da
        // importação com a mensagem do estado real, não para uma página de erro.
        try {
            \Modules\Ponto\Jobs\ProcessarImportacaoAfdJob::dispatch($businessId, $importacao->id);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('ponto.afd.store.processamento_falhou', [
                'business_id'   => $businessId,
                'importacao_id' => $importacao->id,
                'erro'          => $e->getMessage(),
            ]);

            // Se a falha veio antes do failed() do job, o estado ficaria PENDENTE e a
            // tela diria "em segundo plano" para algo que já morreu.
            $importacao->refresh();
            if (in_array($importacao->estado, [Importacao::ESTADO_PENDENTE, Importacao::ESTADO_PROCESSANDO], true)) {
                $importacao->update([
                    'estado' => Importacao::ESTADO_FALHOU,
                    'log'    => substr('Falha ao processar: ' . $e->getMessage(), 0, 65000),
                ]);
            }
        }

        [$chave, $mensagem] = $importacao->fresh()->mensagemDoResultado();

        return redirect()
            ->route('ponto.importacoes.show', $importacao->id)
            ->with($chave, $mensagem);
    }

    public function show(int $id): Response
    {
        $i = Importacao::with('usuario:id,first_name,last_name')->findOrFail($id);

        return Inertia::render('Ponto/Importacoes/Show', [
            'importacao' => [
                'id'                 => $i->id,
                'tipo'               => $i->tipo,
                'nome_arquivo'       => $i->nome_arquivo,
                'hash_arquivo'       => $i->hash_arquivo,
                'tamanho_bytes'      => (int) $i->tamanho_bytes,
                'estado'             => $i->estado,
                'linhas_processadas' => (int) ($i->linhas_processadas ?? 0),
                // US-PONTO-012 (SDD §9 D-8): as chaves do payload seguem as MESMAS (o
                // `.tsx` as consome), mas a LEITURA passa a ser das colunas que existem.
                // `linhas_criadas`/`linhas_ignoradas`/`erro_mensagem` não são coluna nem
                // accessor — a migration tem `linhas_sucesso`/`linhas_erro`/`log`, e o
                // `?? 0` escondia a ausência. Resultado: "0 marcações criadas" em TODA
                // importação, inclusive as 100% bem-sucedidas.
                'linhas_criadas'     => (int) ($i->linhas_sucesso ?? 0),
                'linhas_ignoradas'   => (int) ($i->linhas_erro ?? 0),
                // Idem: `erro_mensagem` sempre null fazia o `{i.erro_mensagem && <Alert>}`
                // do Show.tsx NUNCA renderizar — importação que falhou não dizia por quê.
                'erro_mensagem'      => $i->log,
                // D-IMP-EXTRAS (UC-IMPSH-06): as linhas rejeitadas, com linha, NSR, tipo e
                // mensagem. Chave PRÓPRIA, nunca dentro de `erro_mensagem`: aquela abre o
                // alerta de falha, e esta lista existe também em importação CONCLUÍDA com
                // linhas ignoradas. Sempre array (vazio quando não há erro) — a tela decide
                // pelo tamanho, não pela verdade do valor ([] é truthy em JS, UC-IMPSH-05).
                // Só as 4 chaves do contrato saem; a mensagem já vem mascarada do produtor
                // (AfdParserService passa pelo PiiRedactor — AFD-1510-06).
                'erros_amostra'      => collect(is_array($i->erros_amostra) ? $i->erros_amostra : [])
                    ->filter(fn ($e) => is_array($e))
                    ->take(20)
                    ->map(fn (array $e) => [
                        'linha' => isset($e['linha']) ? (int) $e['linha'] : null,
                        'nsr'   => isset($e['nsr']) ? (int) $e['nsr'] : null,
                        'tipo'  => isset($e['tipo']) ? (string) $e['tipo'] : null,
                        'erro'  => (string) ($e['erro'] ?? ''),
                    ])
                    ->values()
                    ->all(),
                'created_at'         => optional($i->created_at)->format('Y-m-d H:i'),
                'updated_at'         => optional($i->updated_at)->format('Y-m-d H:i'),
                'usuario'            => optional($i->usuario)->first_name,
            ],
        ]);
    }

    /**
     * Baixa o AFD original — só quem importa AFD (`ponto.importacoes.manage`), UC-IMPCRE-04.
     * Filtro explícito por empresa além do global scope (ADR 0093): de outra empresa → 404.
     */
    public function baixarOriginal(Request $request, int $id)
    {
        $businessId = session('business.id') ?: $request->user()->business_id;
        $importacao = Importacao::where('business_id', $businessId)->findOrFail($id);

        $user = $request->user();
        abort_unless($user->can('superadmin') || $user->can('ponto.importacoes.manage'), 403, 'Só quem importa AFD pode baixar o arquivo original.');

        $disco = $importacao->discoDoArquivo();
        abort_unless(Storage::disk($disco)->exists($importacao->arquivo_path), 404);

        return Storage::disk($disco)->download($importacao->arquivo_path, $importacao->nome_arquivo);
    }
}
