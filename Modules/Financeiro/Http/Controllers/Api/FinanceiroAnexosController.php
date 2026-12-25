<?php

declare(strict_types=1);

namespace Modules\Financeiro\Http\Controllers\Api;

use App\Http\Controllers\Api\App\FinanceiroController;
use App\Http\Controllers\Api\App\FinanceiroLancamentosController;
use App\Http\Controllers\Controller;
use App\Services\AppLojas\AjustesDaEmpresa;
use App\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;
use Modules\Financeiro\Models\Titulo;
use Modules\Financeiro\Models\TituloAnexo;
use Symfony\Component\HttpFoundation\Response;

/**
 * Comprovantes do lançamento no app: os mesmos anexos do título da Visão Unificada (`fin_titulo_anexos`, disco local
 * privado). Contrato: memory/requisitos/AppMobile/api/tela-06-financeiro.md §Aprovação e comprovantes; o formato do
 * item e as recusas são os dos anexos da OS (OsArquivosController). Apagar fica no computador.
 *
 * Tier 0 (ADR 0093): título e anexo sempre do business do token (ou do business dentro da URL assinada).
 */
class FinanceiroAnexosController extends Controller
{
    private const ROTA = 'financeiro.anexos';

    private const MAX_ITENS = 50;

    private const URL_MINUTOS = 10;

    private const MAX_BYTES = 10 * 1024 * 1024;

    /** Tipo lido do conteúdo → extensão gravada. */
    private const TIPOS = ['image/jpeg' => 'jpg', 'image/png' => 'png', 'application/pdf' => 'pdf'];

    public function __construct(private FinanceiroController $financeiro)
    {
    }

    public function index(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $titulo = $this->titulo($user, $id);
        if ($titulo instanceof JsonResponse) {
            return $titulo;
        }
        $itens = $this->consulta((int) $user->business_id)->where('a.titulo_id', $id)
            ->orderByDesc('a.created_at')->orderByDesc('a.id')->limit(self::MAX_ITENS)->get($this->colunas());

        return response()->json([
            'itens' => $itens->map(fn ($a) => $this->item((int) $user->business_id, $a))->values(),
            'pode_enviar' => $this->podeEnviar($user, (string) $titulo->tipo),
        ]);
    }

    public function store(Request $request, int $id): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();
        $titulo = $this->titulo($user, $id);
        if ($titulo instanceof JsonResponse) {
            return $titulo;
        }
        if (! $this->podeEnviar($user, (string) $titulo->tipo)) {
            return $this->erro('sem_permissao', 'Seu usuário não pode anexar arquivos neste lançamento.', 403);
        }
        $bizId = (int) $user->business_id;
        $chave = trim((string) $request->header('Idempotency-Key', ''));
        if ($chave === '' || mb_strlen($chave) > 100) {
            return $this->invalido(['idempotency_key' => 'Envie o header Idempotency-Key.']);
        }
        $arquivo = $request->file('arquivo');
        if ($arquivo instanceof UploadedFile && (in_array($arquivo->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)
            || (int) $arquivo->getSize() > self::MAX_BYTES)) {
            return $this->erro('arquivo_grande', 'O arquivo passa de 10 MB.', 413);
        }
        if (! $arquivo instanceof UploadedFile || ! $arquivo->isValid() || ! isset(self::TIPOS[(string) $arquivo->getMimeType()])) {
            return $this->invalido(['arquivo' => 'Envie foto (JPG ou PNG) ou PDF.']);
        }
        if ($request->input('origem') === 'camera' && AjustesDaEmpresa::valor($bizId, 'app_anexos_camera') === false) {
            return $this->invalido(['origem' => 'Esta empresa só aceita anexo da galeria.']);
        }

        $sha = (string) hash_file('sha256', (string) $arquivo->getRealPath());
        $hash = hash('sha256', $id . '|' . $sha);
        $ja = DB::table('app_idempotencia')->where('business_id', $bizId)->where('user_id', $user->id)
            ->where('rota', self::ROTA)->where('chave', $chave)->value('hash_corpo');
        if ($ja !== null && ! hash_equals((string) $ja, $hash)) {
            return $this->erro('idempotencia_conflito', 'Esta chave já foi usada para outro anexo. Gere uma chave nova.', 422);
        }

        $caminho = null;
        $disco = Storage::disk('local');
        try {
            $anexoId = DB::transaction(function () use ($bizId, $user, $chave, $hash, $sha, $id, $arquivo, $disco, $ja, &$caminho): int {
                if ($ja === null) {
                    DB::table('app_idempotencia')->insert([
                        'business_id' => $bizId, 'user_id' => (int) $user->id, 'rota' => self::ROTA, 'chave' => $chave,
                        'hash_corpo' => $hash, 'created_at' => now(), 'updated_at' => now(),
                    ]);
                }
                // O título travado põe em fila dois envios da mesma foto: o segundo acha o primeiro.
                Titulo::where('business_id', $bizId)->whereKey($id)->lockForUpdate()->first(['id']);
                $igual = TituloAnexo::where('business_id', $bizId)->where('titulo_id', $id)->where('hash_sha256', $sha)->value('id');
                if ($igual !== null) {
                    return (int) $igual;
                }
                $tipo = (string) $arquivo->getMimeType();
                // O nome de quem enviou só aparece na tela; o caminho no disco não usa texto de fora.
                $caminho = "financeiro/anexos/{$bizId}/{$id}/" . Str::uuid() . '.' . self::TIPOS[$tipo];
                if (! $disco->put($caminho, (string) file_get_contents((string) $arquivo->getRealPath()))) {
                    throw new \RuntimeException('Disco recusou o anexo.');
                }

                return (int) TituloAnexo::create([
                    'business_id' => $bizId, 'titulo_id' => $id, 'nome' => mb_substr($arquivo->getClientOriginalName(), 0, 255),
                    'path' => $caminho, 'mime' => $tipo, 'tamanho_bytes' => (int) $arquivo->getSize(),
                    'hash_sha256' => $sha, 'uploaded_by' => (int) $user->id,
                ])->id;
            });
        } catch (UniqueConstraintViolationException) {
            return $this->erro('em_andamento', 'Este anexo ainda está sendo enviado. Tente de novo em instantes.', 409);
        } catch (\Throwable $e) {
            if ($caminho !== null) {
                $disco->delete($caminho);
            }
            Log::error('API app financeiro.anexos: ' . $e->getMessage(), ['business_id' => $bizId, 'titulo_id' => $id]);

            return $this->erro('falha', 'Não foi possível guardar o comprovante.', 500);
        }

        return response()->json($this->item($bizId, $this->consulta($bizId)->where('a.id', $anexoId)->first($this->colunas())), 201);
    }

    /** Sem token: a assinatura (10 min) é a autorização, e o business vem dentro dela. */
    public function conteudo(Request $request, int $anexo): Response
    {
        $a = $this->consulta((int) $request->query('biz'))->where('a.id', $anexo)->first(['a.path', 'a.mime', 'a.nome']);
        $disco = Storage::disk('local');
        if ($a === null || ! $disco->exists((string) $a->path)) {
            return $this->erro('nao_encontrado', 'Anexo não encontrado.', 404);
        }
        // A web aceita qualquer arquivo; aqui só foto e PDF abrem na tela, o resto baixa.
        $abre = isset(self::TIPOS[(string) $a->mime]);

        return $disco->response((string) $a->path, Str::ascii(str_replace(['/', '\\', '%', '"'], '-', (string) $a->nome)) ?: 'anexo', [
            'Content-Type' => $abre ? (string) $a->mime : 'application/octet-stream',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=' . (self::URL_MINUTOS * 60),
        ], $abre ? 'inline' : 'attachment');
    }

    /** O título, se a pessoa pode vê-lo; senão a resposta de erro. De outro business = 404, sem dizer que existe. */
    private function titulo(User $user, int $id): object
    {
        if (! $this->financeiro->podeVerFinanceiro($user)) {
            return $this->erro('sem_permissao', 'Seu usuário não tem acesso ao financeiro.', 403);
        }
        $t = DB::table('fin_titulos')->where('business_id', (int) $user->business_id)->where('id', $id)->whereNull('deleted_at')
            ->when($this->financeiro->soDaLoja((int) $user->business_id, 'fin_titulos'), fn ($q, string $so) => $q->whereRaw("({$so})"))->first(['id', 'tipo']);
        if ($t === null) {
            return $this->erro('nao_encontrado', 'Lançamento não encontrado.', 404);
        }

        return in_array($t->tipo, $this->financeiro->lados($user), true) ? $t
            : $this->erro('sem_permissao', 'Seu usuário não tem acesso a este lançamento.', 403);
    }

    /** Quem opera o título: cria, dá baixa ou tem o painel (a permissão do anexar da web). */
    private function podeEnviar(User $user, string $tipo): bool
    {
        return $user->can('financeiro.dashboard.view')
            || $user->can($tipo === 'receber' ? 'financeiro.contas_receber.baixar' : 'financeiro.contas_pagar.pagar')
            || FinanceiroLancamentosController::podeCriar($user, $tipo);
    }

    private function consulta(int $bizId): \Illuminate\Database\Query\Builder
    {
        return DB::table('fin_titulo_anexos as a')
            ->leftJoin('users as u', fn ($j) => $j->on('u.id', '=', 'a.uploaded_by')->where('u.business_id', '=', $bizId))
            ->where('a.business_id', $bizId)->whereNull('a.deleted_at');
    }

    /** @return list<string> */
    private function colunas(): array
    {
        return ['a.id', 'a.nome', 'a.mime', 'a.tamanho_bytes', 'a.created_at', 'u.first_name', 'u.last_name'];
    }

    /** @return array<string, mixed> */
    private function item(int $bizId, object $a): array
    {
        $url = URL::temporarySignedRoute('app.financeiro.anexos.conteudo', now()->addMinutes(self::URL_MINUTOS), ['anexo' => (int) $a->id, 'biz' => $bizId]);
        $quem = trim($a->first_name . ' ' . $a->last_name);

        return [
            'id' => (int) $a->id,
            'nome' => (string) $a->nome,
            'tipo' => (string) $a->mime,
            'tamanho' => (int) $a->tamanho_bytes,
            'legenda' => null,
            'etapa' => null,
            'enviado_em' => \Illuminate\Support\Carbon::parse($a->created_at)->utc()->format('Y-m-d\TH:i:s\Z'),
            'enviado_por' => $quem !== '' ? $quem : null,
            'url' => $url,
            'miniatura' => str_starts_with((string) $a->mime, 'image/') ? $url : null,
        ];
    }

    /** @param array<string, string> $campos */
    private function invalido(array $campos): JsonResponse
    {
        return response()->json(['erro' => 'validacao', 'mensagem' => (string) reset($campos), 'campos' => $campos], 422);
    }

    private function erro(string $codigo, string $mensagem, int $status): JsonResponse
    {
        return response()->json(['erro' => $codigo, 'mensagem' => $mensagem], $status);
    }
}
