<?php

declare(strict_types=1);

namespace Modules\Clinica\Http\Controllers;

use DomainException;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Modules\Clinica\Services\EsperaDaClinica;
use Modules\Clinica\Services\SatisfacaoDaClinica;
use Modules\Clinica\Services\TeleconsultaDaClinica;

/** Páginas que o paciente abre pelo link, sem login. Mostram o nome da clínica e nada do prontuário. */
class PortasDoPacienteController extends Controller
{
    public function vaga(string $token, EsperaDaClinica $e): Response
    {
        $o = $e->convite($token);

        return $this->pagina($o === null ? $this->vencido() : ['tipo' => 'vaga', 'clinica' => $o->clinica, 'titulo' => 'Abriu uma vaga',
            'texto' => Carbon::parse($o->inicio)->translatedFormat('l, d \d\e F').' às '.Carbon::parse($o->inicio)->format('H:i').'. Quem aceitar primeiro fica com ela.', 'botao' => 'Aceitar a vaga', 'acao' => route('clinica.vaga.enviar', $token)]);
    }

    public function enviarVaga(string $token, EsperaDaClinica $e): Response
    {
        try {
            $c = $e->aceitar($token);

            return $this->pagina(['tipo' => 'aviso', 'titulo' => 'A vaga é sua', 'texto' => 'Consulta marcada para '.$c->inicio->format('d/m/Y').' às '.$c->inicio->format('H:i').'.']);
        } catch (DomainException $x) {
            return $this->pagina(['tipo' => 'aviso', 'titulo' => 'Não deu desta vez', 'texto' => $x->getMessage()], 409);
        }
    }

    public function pesquisa(string $token, SatisfacaoDaClinica $s): Response
    {
        $o = $s->aberta($token);

        return $this->pagina($o === null ? $this->vencido() : ['tipo' => 'pesquisa', 'clinica' => $o->clinica, 'titulo' => 'De 0 a 10, quanto você recomendaria a clínica?', 'texto' => '', 'botao' => 'Enviar', 'acao' => route('clinica.pesquisa.enviar', $token)]);
    }

    public function enviarPesquisa(Request $r, string $token, SatisfacaoDaClinica $s): Response
    {
        $d = $r->validate(['nota' => ['required', 'integer', 'between:0,10'], 'comentario' => ['nullable', 'string', 'max:1000']], ['nota.*' => 'Escolha uma nota de 0 a 10.']);
        try {
            $s->responder($token, (int) $d['nota'], $d['comentario'] ?? null);

            return $this->pagina(['tipo' => 'aviso', 'titulo' => 'Obrigado', 'texto' => 'Sua resposta foi enviada para a clínica.']);
        } catch (DomainException $x) {
            return $this->pagina($this->vencido());
        }
    }

    public function video(string $token, TeleconsultaDaClinica $t): Response
    {
        $o = $t->sala($token);
        if ($o === null) {
            return $this->pagina($this->vencido());
        }
        $quando = Carbon::parse($o->inicio);
        if (! $o->abre) {
            return $this->pagina(['tipo' => 'aviso', 'clinica' => $o->clinica, 'titulo' => 'Consulta por vídeo em '.$quando->format('d/m').' às '.$quando->format('H:i'), 'texto' => 'A sala abre 30 minutos antes. Volte por este mesmo link.']);
        }

        return $this->pagina(['tipo' => 'video', 'clinica' => $o->clinica, 'titulo' => 'Consulta por vídeo às '.$quando->format('H:i'), 'texto' => (string) config('clinica.teleconsulta_termo.texto'), 'botao' => 'Aceito e quero entrar', 'acao' => route('clinica.video.enviar', $token)]);
    }

    public function enviarVideo(Request $r, string $token, TeleconsultaDaClinica $t): Response|RedirectResponse
    {
        try {
            return redirect()->away($t->entrar($token, $r->boolean('aceito')));
        } catch (DomainException $x) {
            return $this->pagina(['tipo' => 'aviso', 'titulo' => 'Não deu para entrar', 'texto' => $x->getMessage()], 409);
        }
    }

    /** @return array<string, string> */
    private function vencido(): array
    {
        return ['tipo' => 'aviso', 'titulo' => 'Este link não vale mais', 'texto' => 'Fale com a clínica para receber um novo.'];
    }

    /** @param  array<string, mixed>  $d */
    private function pagina(array $d, int $status = 200): Response
    {
        // Página com link secreto: fora de buscador, sem cache e sem mandar o endereço adiante.
        return response()->view('clinica::porta', $d + ['clinica' => null, 'botao' => null, 'acao' => null], $status)
            ->withHeaders(['X-Robots-Tag' => 'noindex, nofollow', 'Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer']);
    }
}
