<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Providers\RouteServiceProvider;
use App\Services\Acesso\RegrasDaEmpresa;
use App\Services\Acesso\SituacaoDoAcesso;
use App\Services\Acesso\TrocaDeSenha;
use App\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Foundation\Auth\ResetsPasswords;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;

class ResetPasswordController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Password Reset Controller
    |--------------------------------------------------------------------------
    |
    | This controller is responsible for handling password reset requests
    | and uses a simple trait to include this behavior. You're free to
    | explore this trait and override any methods you wish to tweak.
    |
    */

    use ResetsPasswords;

    /**
     * Where to redirect users after resetting their password.
     *
     * @var string
     */
    protected $redirectTo = RouteServiceProvider::HOME;

    public function __construct()
    {
        // O terceiro número separa esta conta das outras rotas com limite (todas usam a mesma chave por IP).
        $this->middleware('throttle:10,10,senha-redefinir')->only('reset');
    }

    /** Mensagem de quem redefiniu a senha com o acesso desligado; null entra direto. */
    private ?string $bloqueio = null;

    /**
     * A senha nova vale, mas só entra direto quem passaria no login.
     *
     * @param  User  $user
     * @param  string  $password
     */
    protected function resetPassword($user, $password)
    {
        $this->setUserPassword($user, $password);
        $user->setRememberToken(Str::random(60));
        $user->save();
        event(new PasswordReset($user));
        app(TrocaDeSenha::class)->depois($user);

        $this->bloqueio = app(SituacaoDoAcesso::class)->motivoDoBloqueio($user, request())
            ?? app(RegrasDaEmpresa::class)->contaParada($user);
        if ($this->bloqueio === null) {
            $this->guard()->login($user);
        }
    }

    /** A empresa pode exigir mais que o mínimo do sistema: confere antes de gastar o link. */
    protected function rules()
    {
        return ['token' => 'required', 'email' => 'required|email', 'password' => ['required', 'string', 'confirmed', 'min:'.TrocaDeSenha::MINIMO,
            function (string $campo, mixed $senha, \Closure $recusar): void {
                $email = request()->input('email');
                $pessoa = is_string($email) ? User::where('email', $email)->first() : null;
                $token = request()->input('token');
                // Só fala da regra da empresa a quem tem o link: sem ele, a resposta não muda.
                if ($pessoa && is_string($token) && is_string($senha) && $this->broker()->tokenExists($pessoa, $token)
                    && $motivo = app(TrocaDeSenha::class)->recusaPara($pessoa, $senha)) {
                    $recusar($motivo);
                }
            }]];
    }

    protected function sendResetResponse(Request $request, $response)
    {
        if ($this->bloqueio !== null) {
            return $request->wantsJson()
                ? new JsonResponse(['message' => $this->bloqueio], 403)
                : redirect()->route('login')->with('status', ['success' => 0, 'msg' => $this->bloqueio]);
        }

        return $request->wantsJson()
            ? new JsonResponse(['message' => trans($response)], 200)
            : redirect($this->redirectPath())->with('status', trans($response));
    }
}
