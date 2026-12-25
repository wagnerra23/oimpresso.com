<?php

declare(strict_types=1);

namespace Modules\Juridico\Http\Controllers;

use DomainException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Modules\Juridico\Services\Escritorio\LinksDoEscritorio;

/** Páginas do escritório abertas pelo link, sem login: o cliente acompanha, a pessoa conta o caso, o correspondente entrega. */
class PortasDoEscritorioController extends Controller
{
    public function __construct(private readonly LinksDoEscritorio $s) {}

    public function cliente(string $token): Response
    {
        $l = $this->s->abrir($token, 'cliente');
        $v = $l !== null ? $this->s->visaoDoCliente($l) : null;

        return $v === null ? $this->vencido() : $this->pagina(['tipo' => 'cliente', 'escritorio' => $v['escritorio'], 'titulo' => 'Olá, '.$v['nome'], 'v' => $v]);
    }

    public function cadastro(string $token): Response
    {
        $l = $this->s->abrir($token, 'cadastro');

        return $l === null ? $this->vencido('Se você já enviou, o escritório recebeu.') : $this->pagina(['tipo' => 'cadastro', 'escritorio' => $l->escritorio, 'titulo' => 'Conte o seu caso', 'texto' => 'O escritório usa estes dados só para analisar o caso. Se não puder atender, apaga tudo.', 'acao' => route('juridico.link.cadastro.enviar', $token)]);
    }

    public function enviarCadastro(Request $r, string $token): Response|RedirectResponse
    {
        $l = $this->s->abrir($token, 'cadastro');
        if ($l === null) {
            return $this->vencido('Se você já enviou, o escritório recebeu.');
        }
        $d = $r->validate(['nome' => ['required', 'string', 'min:3', 'max:120'], 'celular' => ['required', 'string', 'min:10', 'max:20'], 'documento' => ['nullable', 'string', 'max:20'], 'relato' => ['required', 'string', 'min:10', 'max:5000'], 'arquivos' => ['nullable', 'array', 'max:6'], 'arquivos.*' => ['file', 'max:10240', 'mimes:pdf,jpg,jpeg,png']],
            ['nome.*' => 'Informe o seu nome.', 'celular.*' => 'Informe o celular com DDD.', 'relato.*' => 'Conte o que aconteceu.', 'arquivos.*' => 'Envie até 6 arquivos em PDF, JPG ou PNG, de até 10 MB cada.']);
        try {
            $this->s->receberCadastro($l, ['nome' => $d['nome'], 'celular' => $d['celular'], 'documento' => $d['documento'] ?? null, 'relato' => $d['relato']], array_values($r->file('arquivos', [])));
        } catch (DomainException $e) {
            return $this->pagina(['titulo' => 'Não deu certo', 'escritorio' => $l->escritorio, 'texto' => $e->getMessage()], 422);
        }

        return $this->pagina(['titulo' => 'Recebemos', 'escritorio' => $l->escritorio, 'texto' => 'O escritório vai ler e falar com você.']);
    }

    public function diligencia(string $token): Response
    {
        $l = $this->s->abrir($token, 'diligencia');
        // SUPERADMIN: página sem sessão; empresa e diligência vêm do link.
        $x = $l !== null ? DB::table('jr_diligencias')->where('business_id', $l->business_id)->where('id', $l->alvo_id)->first() : null;
        if ($x === null) {
            return $this->vencido();
        }
        $t = 'Até '.Carbon::parse($x->ate)->format('d/m/Y').'.'.($x->valor !== null ? ' Combinado: '.number_format((float) $x->valor, 2, ',', '.').'.' : '');

        return $x->situacao !== 'pedida' ? $this->pagina(['titulo' => 'Entregue', 'escritorio' => $l->escritorio, 'texto' => 'O escritório está conferindo.'])
            : $this->pagina(['tipo' => 'diligencia', 'escritorio' => $l->escritorio, 'titulo' => 'Diligência', 'texto' => $x->pedido."\n".$t, 'acao' => route('juridico.link.diligencia.enviar', $token)]);
    }

    public function entregar(Request $r, string $token): Response
    {
        $l = $this->s->abrir($token, 'diligencia');
        if ($l === null) {
            return $this->vencido();
        }
        $r->merge(['despesas' => $this->dinheiro($r->input('despesas'))]);
        $d = $r->validate(['relato' => ['required', 'string', 'min:5', 'max:5000'], 'despesas' => ['nullable', 'numeric', 'min:0', 'max:999999'], 'arquivo' => ['nullable', 'file', 'max:10240', 'mimes:pdf,jpg,jpeg,png']], ['relato.*' => 'Conte o que foi feito.', 'despesas.*' => 'Escreva o valor assim: 45,90.', 'arquivo.*' => 'O arquivo é PDF, JPG ou PNG de até 10 MB.']);
        try {
            $this->s->entregar($l, $d['relato'], isset($d['despesas']) ? (float) $d['despesas'] : null, $r->file('arquivo'));
        } catch (DomainException $e) {
            return $this->pagina(['titulo' => 'Não deu certo', 'escritorio' => $l->escritorio, 'texto' => $e->getMessage()], 422);
        }

        return $this->pagina(['titulo' => 'Entregue', 'escritorio' => $l->escritorio, 'texto' => 'O escritório vai conferir.']);
    }

    private function dinheiro(mixed $v): mixed
    {
        $v = trim((string) $v);

        return $v === '' ? null : (str_contains($v, ',') ? str_replace(',', '.', str_replace('.', '', $v)) : $v);
    }

    private function vencido(string $texto = ''): Response
    {
        return $this->pagina(['titulo' => 'Este link não vale mais', 'texto' => trim($texto.' Peça outro ao escritório.')], 404);
    }

    /** @param  array<string, mixed>  $d */
    private function pagina(array $d, int $status = 200): Response
    {
        return response()->view('juridico::porta', $d + ['tipo' => '', 'escritorio' => null, 'texto' => '', 'acao' => null, 'v' => []], $status, ['Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer', 'X-Robots-Tag' => 'noindex, nofollow']);
    }
}
