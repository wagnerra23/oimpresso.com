<?php

namespace Modules\Connector\Http\Controllers\Api;

use App\Support\Privacy\PiiRedactor;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

class ApiController extends Controller
{
    private const NAO_ENCONTRADO = 'Registro não encontrado.';

    protected $statusCode;

    protected $perPage;

    public function __construct()
    {
        $this->perPage = 10;
    }

    public function getStatusCode()
    {
        return $this->statusCode;
    }

    public function setStatusCode($statusCode)
    {
        $this->statusCode = $statusCode;

        return $this;
    }

    public function respondUnauthorized($message = 'Unauthorized action.')
    {
        return $this->setStatusCode(403)->respondWithError($message);
    }

    /**
     * O token vale o que o usuário dele pode nas telas (SDD da API externa, C3 · decisão [W] 2026-12-24).
     * Basta uma das permissões. O dono da empresa passa pelo `Gate::before`.
     */
    protected function exigirPermissao(string ...$permissoes): void
    {
        abort_unless((bool) auth()->user()?->canAny($permissoes), 403, 'Seu usuário não tem permissão para esta ação.');
    }

    /**
     * UC-VLOJ-776: com a chave `conferir_loja_ao_gravar`, a integração só grava em loja que o usuário do token tem.
     *
     * @throws \Exception com o motivo, que chega a quem chamou (`otherExceptions`)
     */
    protected function exigirLoja(int $business_id, string $operacao, mixed $loja): void
    {
        $recusa = app(\App\Services\Loja\LojaDoUsuario::class)->recusa($business_id, $operacao, $loja);
        if ($recusa !== null) {
            throw new \Exception($recusa);
        }
    }

    public function respond($data)
    {
        return response()->json($data);
    }

    /**
     * Tier 0 (ADR 0093): id vindo do corpo só vale se o registro for da empresa do token.
     * Vazio passa (campo opcional). Consulta a tabela direto para conferir só a posse: registro
     * próprio já excluído continua aceito, como antes.
     *
     * @throws \Illuminate\Database\Eloquent\ModelNotFoundException
     */
    protected function exigirDaEmpresa(int $business_id, string $tabela, mixed $id, string $campo): void
    {
        if (empty($id)) {
            return;
        }

        if (! is_scalar($id) || ! DB::table($tabela)->where('business_id', $business_id)->where('id', (int) $id)->exists()) {
            throw new ModelNotFoundException("Registro não encontrado nesta empresa: {$campo}");
        }
    }

    public function modelNotFoundExceptionResult($e)
    {
        // A mensagem do Eloquent traz a classe do model e os ids; o app só precisa do 404.
        return $this->setStatusCode(404)->respondWithError(self::NAO_ENCONTRADO);
    }

    /**
     * Resposta 400 para falha dentro da action. Dois casos, que não se misturam:
     *
     *  - regra de negócio (texto passado pelo controller, ou exceção lançada à mão com a
     *    mensagem para quem chama): o app precisa ler, então a mensagem segue como está;
     *  - falha interna (banco, TypeError, biblioteca): a mensagem pode levar SQL com valores,
     *    então sai um texto genérico com um código, e o detalhe fica no log sob esse código.
     */
    public function otherExceptions($e)
    {
        $this->setStatusCode(400);

        if (! $e instanceof \Throwable) {
            return $this->respondWithError($e);
        }

        if ($e instanceof ModelNotFoundException) {
            return $this->respondWithError(self::NAO_ENCONTRADO);
        }

        if ($this->ehMensagemDeNegocio($e)) {
            return $this->respondWithError($e->getMessage());
        }

        $codigo = Str::upper(Str::random(10));
        $this->registrarFalhaInterna($e, $codigo);

        return $this->respondWithError(
            "Erro interno ao processar a requisição. Informe o código {$codigo} ao suporte."
        );
    }

    /**
     * Só a classe base \Exception, sem exceção anterior, é a que o código lança à mão
     * (`throw new \Exception('No products added')`). Subclasse desconhecida é falha interna:
     * na dúvida, não vaza.
     */
    private function ehMensagemDeNegocio(\Throwable $e): bool
    {
        return (get_class($e) === \Exception::class && $e->getPrevious() === null)
            || str_starts_with(get_class($e), 'App\\Exceptions\\')
            || $e instanceof \App\Services\Loja\LojaException // recusa escrita para a pessoa
            || $e instanceof HttpExceptionInterface
            || $e instanceof ValidationException;
    }

    /**
     * Erro de banco: grava o SQL com os `?` e o SQLSTATE, nunca a mensagem nem os bindings
     * (é neles que vêm os valores). Demais: a mensagem passa pelo redator de PII.
     */
    private function registrarFalhaInterna(\Throwable $e, string $codigo): void
    {
        $redator = app(PiiRedactor::class);
        $contexto = [
            'codigo' => $codigo,
            'classe' => get_class($e),
            'arquivo' => $e->getFile(),
            'linha' => $e->getLine(),
            'rota' => request()->route()?->uri(),
        ];

        if ($e instanceof \PDOException) {
            $contexto['sqlstate'] = (string) $e->getCode();
            $contexto['sql'] = $e instanceof QueryException ? $redator->redact($e->getSql()) : null;
        } else {
            $contexto['mensagem'] = $redator->redact($e->getMessage());
        }

        Log::error('connector.api.falha_interna', $contexto);
    }

    protected function respondWithError($message)
    {
        return response()->json([
            'error' => [
                'message' => $message,
            ],
        ], $this->getStatusCode());
    }

    /**
     * Retrieves current passport client from request
     */
    public function getClient()
    {
        // O guard já validou e abriu o token; ler de novo com `new Parser()` quebrava (é interface no lcobucci/jwt 5).
        return request()->user()?->token()?->client; // @phpstan-ignore method.notFound, property.notFound
    }
}
