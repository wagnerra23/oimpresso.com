<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Providers\RouteServiceProvider;
use App\Services\Acesso\EnderecoDeRede;
use App\Services\Acesso\HistoricoDeEntradas;
use App\Services\Acesso\RegrasDaEmpresa;
use App\Services\Acesso\SituacaoDoAcesso;
use App\Utils\BusinessUtil;
use App\Utils\ModuleUtil;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use App\Rules\ReCaptcha;


class LoginController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Login Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles authenticating users for the application and
    | redirecting them to your home screen. The controller uses a trait
    | to conveniently provide its functionality to your applications.
    |
    */

    use AuthenticatesUsers;

    /**
     * Where to redirect users after login.
     *
     * @var string
     */
    protected $redirectTo = RouteServiceProvider::HOME;

    /**
     * All Utils instance.
     */
    protected $businessUtil;

    protected $moduleUtil;

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct(BusinessUtil $businessUtil, ModuleUtil $moduleUtil)
    {
        $this->middleware('guest')->except('logout');
        $this->businessUtil = $businessUtil;
        $this->moduleUtil = $moduleUtil;
    }

    public function showLoginForm()
    {
        // Em app.vivafibro.com.br o /login é a entrada com a marca (também depois do logout, que limpa a sessão).
        if (\App\Support\Uniafibro\MarcaDoApp::doHost(request()->getHost()) === 'vivafibro') {
            return $this->showLoginVivaFibro(request());
        }

        // PR3: tela de login redesenhada em Inertia (com login social Google + Microsoft).
        // O Blade legado (/login/old) foi removido em 2026-10-27, por decisão [W].
        return Inertia::render('Site/Login', [
            'socialEnabled' => [
                'google' => ! empty(config('services.google.client_id')),
                'microsoft' => ! empty(config('services.microsoft.client_id')),
            ],
            'allowRegistration' => (bool) config('constants.allow_registration', true),
        ]);
    }

    /**
     * Entrada com a marca VivaFibro (US-ASSOC-017). Guarda a marca na sessão para o título das telas
     * seguirem VivaFibro depois do login; a autenticação é a mesma do /login.
     */
    public function showLoginVivaFibro(\Illuminate\Http\Request $request)
    {
        $request->session()->put('marca', 'vivafibro');

        return Inertia::render('Site/LoginVivaFibro');
    }

    /**
     * Change authentication from email to username
     *
     * @return void
     */
    public function username()
    {
        return 'username';
    }

    public function logout()
    {
        $this->businessUtil->activityLog(auth()->user(), 'logout');

        request()->session()->flush();
        \Auth::logout();

        return redirect('/login');
    }

    /**
     * The user has been authenticated.
     * Check if the business is active or not.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  mixed  $user
     * @return mixed
     */
    protected function authenticated(Request $request, $user)
    {
        $this->businessUtil->activityLog($user, 'login', null, [], false, $user->business_id);

        $motivo = app(SituacaoDoAcesso::class)->motivoDoBloqueio($user, $request) ?? app(RegrasDaEmpresa::class)->contaParada($user);
        app(HistoricoDeEntradas::class)->anotar($user, $motivo === null && $user->business->is_active ? 'entrou' : 'recusado', $request);

        if (! $user->business->is_active) {
            \Auth::logout();

            return redirect('/login')
              ->with(
                  'status',
                  ['success' => 0, 'msg' => __('lang_v1.business_inactive')]
              );
        } elseif ($user->status != 'active') {
            \Auth::logout();

            return redirect('/login')
              ->with(
                  'status',
                  ['success' => 0, 'msg' => __('lang_v1.user_inactive')]
              );
        } elseif (! $user->allow_login) {
            \Auth::logout();

            return redirect('/login')
                ->with(
                    'status',
                    ['success' => 0, 'msg' => __('lang_v1.login_not_allowed')]
                );
        } elseif ($motivo !== null) {
            // Prazo do acesso, horário ou rede que a empresa definiu.
            \Auth::logout();

            return redirect('/login')->with('status', ['success' => 0, 'msg' => $motivo]);
        } elseif (($user->user_type == 'user_customer') && ! $this->moduleUtil->hasThePermissionInSubscription($user->business_id, 'crm_module')) {
            \Auth::logout();

            return redirect('/login')
                ->with(
                    'status',
                    ['success' => 0, 'msg' => __('lang_v1.business_dont_have_crm_subscription')]
                );
        }
    }

    protected function redirectTo()
    {
        $user = \Auth::user();
        if (! $user->can('dashboard.data') && $user->can('sell.create')) {
            return '/pos/create';
        }

        if ($user->user_type == 'user_customer') {
            return 'contact/contact-dashboard';
        }

        return '/home';
    }

    /**
     * Override do AuthenticatesUsers trait pra fechar bug do redirect pos-login.
     *
     * Why: a tela /login e Inertia (Site/Login.tsx) e o destino /pos/create
     * e /home sao Blade legado. Um redirect() simples vira 302 que o cliente
     * Inertia tenta seguir como se fosse fluxo Inertia, recebe HTML cru e
     * acaba caindo de volta em /login (F5 resolve porque cookie ja esta no
     * browser e o middleware guest redireciona corretamente).
     *
     * Inertia::location() retorna HTTP 409 com X-Inertia-Location, sinal
     * canonico pro cliente fazer window.location = url (full page nav).
     */
    protected function sendLoginResponse(Request $request)
    {
        $request->session()->regenerate();

        $this->clearLoginAttempts($request);

        if ($response = $this->authenticated($request, $this->guard()->user())) {
            return $response;
        }

        if ($request->wantsJson()) {
            return new \Illuminate\Http\JsonResponse([], 204);
        }

        $url = $request->session()->pull('url.intended', $this->redirectPath());

        return $request->header('X-Inertia')
            ? Inertia::location($url)
            : redirect()->to($url);
    }

    /** Tentativas por conta, de qualquer endereço, antes de esperar. */
    private const POR_CONTA = 30;

    protected function throttleKey(Request $request)
    {
        return Str::transliterate($this->digitado($request).'|'.EnderecoDeRede::de($request));
    }

    private function digitado(Request $request): string
    {
        return Str::lower(trim((string) $request->input('username')));
    }

    private function chaveDaConta(Request $request): string
    {
        return 'login.conta.'.hash('sha256', Str::transliterate($this->digitado($request)));
    }

    protected function hasTooManyLoginAttempts(Request $request)
    {
        return $this->limiter()->tooManyAttempts($this->throttleKey($request), $this->maxAttempts())
            || $this->limiter()->tooManyAttempts($this->chaveDaConta($request), self::POR_CONTA);
    }

    protected function incrementLoginAttempts(Request $request)
    {
        $this->limiter()->hit($this->throttleKey($request), $this->decayMinutes() * 60);
        $this->limiter()->hit($this->chaveDaConta($request), 900);
    }

    protected function clearLoginAttempts(Request $request)
    {
        $this->limiter()->clear($this->throttleKey($request));
        $this->limiter()->clear($this->chaveDaConta($request));
    }

    protected function sendLockoutResponse(Request $request)
    {
        $segundos = max(
            $this->limiter()->tooManyAttempts($this->throttleKey($request), $this->maxAttempts()) ? $this->limiter()->availableIn($this->throttleKey($request)) : 0,
            $this->limiter()->tooManyAttempts($this->chaveDaConta($request), self::POR_CONTA) ? $this->limiter()->availableIn($this->chaveDaConta($request)) : 0,
        );

        throw ValidationException::withMessages([
            'username' => [trans('auth.throttle', ['seconds' => $segundos, 'minutes' => (int) ceil($segundos / 60)])],
        ])->status(429);
    }

    public function validateLogin(Request $request)
    {
        if(config('constants.enable_recaptcha')){
            $this->validate($request, [
                $this->username() => 'required|string',
                'password' => 'required|string',
                'g-recaptcha-response' => ['required', new ReCaptcha]
            ]);
        }else{
            $this->validate($request, [
                $this->username() => 'required|string',
                'password' => 'required|string',
            ]);
        }
       
    }

}
