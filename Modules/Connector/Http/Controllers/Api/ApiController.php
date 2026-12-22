<?php

namespace Modules\Connector\Http\Controllers\Api;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;

class ApiController extends Controller
{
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
        return $this->setStatusCode(404)->respondWithError($e->getMessage());

        // return [
        //         'status' => 404,
        //         'class' => method_exists($e, 'getModel') ? $e->getModel() : '',
        //         'value' => method_exists($e, 'getIds') ? $e->getIds() : '',
        //         'message' =>
        //     ];
    }

    public function otherExceptions($e)
    {
        $msg = is_object($e) ? $e->getMessage() : $e;

        return $this->setStatusCode(400)->respondWithError($msg);

        // return [
        //         'status' => 400,
        //         'message' => $e->getMessage()
        //     ];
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
        $bearerToken = request()->bearerToken();
        $tokenId = (new \Lcobucci\JWT\Parser())->parse($bearerToken)->getHeader('jti');
        $client = \Laravel\Passport\Token::find($tokenId)->client;

        return $client;
    }
}
