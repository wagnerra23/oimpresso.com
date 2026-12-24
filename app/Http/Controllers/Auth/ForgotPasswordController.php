<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Foundation\Auth\SendsPasswordResetEmails;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ForgotPasswordController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Password Reset Controller
    |--------------------------------------------------------------------------
    |
    | This controller is responsible for handling password reset emails and
    | includes a trait which assists in sending these notifications from
    | your application to your users. Feel free to explore this trait.
    |
    */

    use SendsPasswordResetEmails;

    public function __construct()
    {
        $this->middleware('throttle:6,10,senha-pedir')->only('sendResetLinkEmail');
    }

    /** A resposta é a mesma com e sem cadastro, e também quando o link já saiu há pouco. */
    protected function sendResetLinkResponse(Request $request, $response)
    {
        $msg = 'Se este e-mail estiver cadastrado, o link chega em alguns minutos. Confira também o spam.';

        return $request->wantsJson()
            ? new JsonResponse(['message' => $msg], 200)
            : back()->with('status', $msg);
    }

    protected function sendResetLinkFailedResponse(Request $request, $response)
    {
        return $this->sendResetLinkResponse($request, $response);
    }
}
