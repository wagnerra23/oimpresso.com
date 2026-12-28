<?php

declare(strict_types=1);

namespace Modules\Associacoes\Http\Controllers;

use DomainException;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Modules\Associacoes\Services\ContasDaAssociacao;
use Modules\Associacoes\Services\EventosDaAssociacao;
use Modules\Associacoes\Services\VoluntariosDaAssociacao;
use Modules\Associacoes\Services\VotacaoDaAssociacao;

/** Páginas abertas pelo link, sem login: votar, inscrever, aceitar o termo, conferir certificado e transparência. */
class PortasDaAssociacaoController extends Controller
{
    public function votar(string $token, VotacaoDaAssociacao $s): Response
    {
        $c = $s->cedula($token);
        if ($c === null) {
            return $this->vencido('Se você já votou, o seu voto está guardado.');
        }
        if (now()->lt($c->abre_em)) {
            return $this->pagina(['associacao' => $c->associacao, 'titulo' => $c->titulo, 'texto' => 'A votação abre em '.Carbon::parse($c->abre_em)->format('d/m/Y \à\s H:i').'. Volte por este mesmo link.']);
        }
        if (now()->gt($c->fecha_em)) {
            return $this->pagina(['associacao' => $c->associacao, 'titulo' => 'A votação terminou', 'texto' => 'O resultado sai com a diretoria.']);
        }

        return $this->pagina(['tipo' => 'voto', 'associacao' => $c->associacao, 'titulo' => $c->titulo, 'texto' => ($c->secreta ? 'O voto é secreto: a associação vê que você votou, não o seu voto.' : 'O voto é aberto: fica com o seu nome.').' Vai até '.Carbon::parse($c->fecha_em)->format('d/m/Y \à\s H:i').'.',
            'opcoes' => array_map(fn ($o) => ['nome' => $o['nome'], 'detalhe' => $o['integrantes']], json_decode((string) $c->opcoes, true)) + [VotacaoDaAssociacao::BRANCO => ['nome' => 'Em branco', 'detalhe' => '']], 'botao' => 'Confirmar o voto', 'acao' => route('associacoes.votar.enviar', $token)]);
    }

    public function enviarVoto(Request $r, string $token, VotacaoDaAssociacao $s): Response
    {
        $d = $r->validate(['opcao' => ['required', 'string', 'max:20']], ['opcao.*' => 'Escolha uma opção.']);

        return $this->tentar(fn () => ['titulo' => 'Voto registrado', 'texto' => 'Seu recibo é '.$s->votar($token, $d['opcao']).'. Guarde: depois da apuração a associação mostra a lista de recibos, e você confere se o seu voto entrou certo.']);
    }

    public function evento(string $codigo, EventosDaAssociacao $s): Response
    {
        $e = $s->doCodigo($codigo);
        if ($e === null) {
            return $this->vencido('As inscrições deste evento estão fechadas.');
        }
        $lotado = $e->vagas !== null && $e->ocupadas >= $e->vagas;

        return $this->pagina(['tipo' => 'evento', 'associacao' => $e->associacao, 'titulo' => $e->titulo, 'texto' => Carbon::parse($e->inicio)->format('d/m/Y \à\s H:i').($e->local ? ', '.$e->local : '').'.'.($lotado ? ' As vagas acabaram: você entra na lista de espera.' : '').($e->so_associados ? ' Só para associados: use o celular do seu cadastro.' : ''),
            'botao' => $lotado ? 'Entrar na espera' : 'Fazer a inscrição', 'acao' => route('associacoes.evento.enviar', $codigo)]);
    }

    public function inscrever(Request $r, string $codigo, EventosDaAssociacao $s): Response
    {
        $d = $r->validate(['nome' => ['required', 'string', 'min:3', 'max:120'], 'celular' => ['required', 'string', 'max:30']], ['nome.*' => 'Informe o seu nome.', 'celular.*' => 'Informe o celular com DDD.']);

        return $this->tentar(fn () => match ($s->inscrever($codigo, $d['nome'], $d['celular'])) {
            'inscrita' => ['titulo' => 'Inscrição feita', 'texto' => 'Seu lugar está guardado.'], 'espera' => ['titulo' => 'Você está na espera', 'texto' => 'Se abrir uma vaga, a associação fala com você.'],
            default => ['titulo' => 'Recebemos o seu pedido', 'texto' => 'Se o número estiver no cadastro da associação, a inscrição vale. Em dúvida, fale com ela.'],
        });
    }

    public function termo(string $token, VoluntariosDaAssociacao $s): Response
    {
        $v = $s->doTermo($token);

        return $v === null ? $this->vencido() : $this->pagina(['associacao' => $v->associacao.($v->cnpj ? ' · CNPJ '.$v->cnpj : ''), 'titulo' => 'Termo de trabalho voluntário', 'texto' => $v->nome.', atividade: '.$v->atividade.'. '.config('associacoes.termo_voluntario.texto'), 'botao' => 'Li e aceito', 'acao' => route('associacoes.termo.enviar', $token)]);
    }

    public function aceitarTermo(string $token, VoluntariosDaAssociacao $s): Response
    {
        return $this->tentar(function () use ($token, $s) {
            $s->aceitar($token);

            return ['titulo' => 'Termo aceito', 'texto' => 'Obrigado por ajudar. A associação já pode lançar as suas horas.'];
        });
    }

    public function certificado(string $codigo, VoluntariosDaAssociacao $s): Response
    {
        $c = $s->conferir(strtoupper($codigo));

        return $c === null ? $this->pagina(['titulo' => 'Certificado não encontrado', 'texto' => 'Confira o código com quem mostrou.'], 404)
            : $this->pagina(['associacao' => $c->associacao, 'titulo' => 'Certificado verdadeiro', 'texto' => $c->nome.', "'.$c->atividade.'", de '.Carbon::parse($c->de)->format('d/m/Y').' a '.Carbon::parse($c->ate)->format('d/m/Y').', '.rtrim(rtrim(number_format((float) $c->horas, 2, ',', '.'), '0'), ',').' horas.']);
    }

    public function transparencia(string $codigo, ContasDaAssociacao $s): Response
    {
        $p = $s->paginaDeTransparencia($codigo);
        if ($p === null) {
            return $this->pagina(['titulo' => 'Página não encontrada', 'texto' => ''], 404);
        }

        // Esta é pública de propósito: a lei manda divulgar. Continua sem nome de associado.
        return response()->view('associacoes::transparencia', ['p' => $p]);
    }

    /** @param  \Closure(): array<string, mixed>  $fn */
    private function tentar(\Closure $fn): Response
    {
        try {
            return $this->pagina($fn());
        } catch (DomainException $e) {
            return $this->pagina(['titulo' => 'Não deu desta vez', 'texto' => $e->getMessage()], 409);
        }
    }

    private function vencido(string $texto = 'Fale com a associação para receber um novo.'): Response
    {
        return $this->pagina(['titulo' => 'Este link não vale mais', 'texto' => $texto]);
    }

    /** @param  array<string, mixed>  $d */
    private function pagina(array $d, int $status = 200): Response
    {
        return response()->view('associacoes::porta', $d + ['tipo' => 'aviso', 'associacao' => null, 'opcoes' => [], 'botao' => null, 'acao' => null], $status)
            ->withHeaders(['X-Robots-Tag' => 'noindex, nofollow', 'Cache-Control' => 'no-store, private', 'Referrer-Policy' => 'no-referrer']);
    }
}
