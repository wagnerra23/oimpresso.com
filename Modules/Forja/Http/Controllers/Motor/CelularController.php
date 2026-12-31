<?php

declare(strict_types=1);

namespace Modules\Forja\Http\Controllers\Motor;

use App\Tenancy\ContextoEmpresa;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Forja\Entities\Motor\Politica;
use Modules\Forja\Entities\Motor\Tarefa;
use Modules\Forja\Services\Motor\Acoes\ChaveDeEnvio;
use Modules\Forja\Services\Motor\Acoes\MensagemDoDono;
use Modules\Forja\Services\Motor\Celular\LinkDoCelular;
use Modules\Forja\Services\Motor\DecisaoDoDono;
use Modules\Forja\Services\Motor\Memoria\MotivoDoNao;

/**
 * Tela do celular do dono (/forja/motor/celular, motor fase 4): as cobranças e decisões que
 * esperam por ele, em cartões grandes, para aprovar em menos de 2 minutos pelo link do aviso.
 *
 * Acesso (ver `LinkDoCelular`):
 *  - `entrar` é a rota ASSINADA do aviso (empresa + usuário na URL, 12 h). Ela não faz login no
 *    sistema: grava na sessão uma permissão que só as rotas desta tela leem, e redireciona.
 *  - `tela`, `decidirNoCelular`, `aprovarTodos`, `desfazerNoCelular` e `desfazerLoteNoCelular` aceitam essa
 *    permissão (dentro do prazo) ou o dono já logado. O dono é conferido de novo a cada pedido; sem acesso, 403.
 *    Nenhuma outra tela do sistema abre por aqui.
 *
 * As decisões passam pela MESMA `DecisaoDoDono` da tela do computador: aprovar exige o hash do
 * texto que o dono viu (editado ou não), recusar exige motivo, e o recibo em `jana_acao_aprovacoes`
 * leva `origem: celular`. O envio ao cliente segue só pelo `AcaoAoCliente`, com as chaves de sempre.
 *
 * Onda B: a tela recebe as aprovações ainda na janela de desfazer (`desfazer`, a mesma consulta da
 * tela do computador) e desfaz pela mesma `DecisaoDoDono::desfazer`/`desfazerLote`, com origem celular.
 *
 * Tier 0 (ADR 0093): a empresa vem da permissão da sessão (ou da sessão do login), nunca do pedido.
 * Toda consulta repete `business_id` e roda com a empresa no contexto (ADR 0453).
 */
class CelularController extends MotorController
{
    /** Cartões na tela do celular: os do topo da nota, como na tela do computador. */
    public const LIMITE = 30;

    public function entrar(Request $request, int $business, int $user, LinkDoCelular $link): RedirectResponse
    {
        abort_unless($link->abrir($request, $business, $user), 403, 'Este link não vale mais. Abra a tela Decisões do dia no computador.');

        return redirect()->route('forja.motor.celular', [], 303);
    }

    public function tela(Request $request, LinkDoCelular $link): Response
    {
        $acesso = $this->acesso($request, $link);
        $businessId = $acesso['business_id'];

        return app(ContextoEmpresa::class)->comEmpresa($businessId, function () use ($businessId): Response {
            $base = Tarefa::query()
                ->where('business_id', $businessId)
                ->where('status', Tarefa::PROPOSTA)
                ->where('grupo', Tarefa::GRUPO_TRATADO);
            $total = (clone $base)->count();
            $cartoes = (clone $base)
                ->orderByDesc('pontuacao')
                ->orderBy('id')
                ->limit(self::LIMITE)
                ->get()
                ->map(function (Tarefa $t) use ($businessId): array {
                    $mensagem = $this->mensagemDoCartao($businessId, $t);

                    // O código curto do cartão: responder no WhatsApp aprova (cobrança e pagamento só aqui, pelo link).
                    return $this->cartao($t, $mensagem) + ['codigo' => $this->codigoDoCartao($businessId, $t, $mensagem)];
                })
                ->values();

            return Inertia::render('Forja/Motor/Celular', [
                'cartoes'       => $cartoes,
                'total'         => $total,
                'envioLigado'   => app(ChaveDeEnvio::class)->ligado($businessId),
                'motivosRecusa' => array_map(fn (string $k, string $v) => ['chave' => $k, 'rotulo' => $v], array_keys(DecisaoDoDono::MOTIVOS), DecisaoDoDono::MOTIVOS),
                'desfazer'      => $this->janelasDeDesfazer($businessId),
            ]);
        });
    }

    /** Aprovar (pelo hash do texto visto), parquear ou recusar com motivo, como no computador. */
    public function decidirNoCelular(Request $request, int $tarefa, DecisaoDoDono $decisao): RedirectResponse
    {
        $acesso = $this->acesso($request, app(LinkDoCelular::class));
        $businessId = $acesso['business_id'];
        $dados = $request->validate([
            'decisao'        => ['required', 'in:aprovar,parquear,recusar'],
            'motivo'         => ['nullable', 'string', 'max:500'],
            'motivo_tipo'    => ['nullable', 'string', 'in:'.implode(',', array_keys(DecisaoDoDono::MOTIVOS))],
            'preparado_hash' => ['nullable', 'string', 'size:64'],
            'mensagem'       => ['nullable', 'string', 'max:'.MensagemDoDono::LIMITE_CARACTERES],
        ]);

        try {
            $t = app(ContextoEmpresa::class)->comEmpresa($businessId, fn () => $decisao->decidir(
                $businessId,
                $tarefa,
                $dados['decisao'],
                $acesso['user_id'],
                $dados['motivo'] ?? null,
                $dados['preparado_hash'] ?? null,
                $dados['mensagem'] ?? null,
                $dados['motivo_tipo'] ?? null,
                DecisaoDoDono::ORIGEM_CELULAR,
            ));
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            abort(404);
        } catch (\InvalidArgumentException|\DomainException $e) {
            return redirect()->route('forja.motor.celular')->withErrors(['decisao' => $e->getMessage(), 'tarefa' => (string) $tarefa]);
        }

        return redirect()->route('forja.motor.celular')->with('status', ['success' => 1, 'msg' => match ($dados['decisao']) {
            'aprovar'  => app(ContextoEmpresa::class)->comEmpresa($businessId, fn () => $this->textoDaAprovacao($businessId, $t)),
            'parquear' => 'Deixada para depois. Volta a aparecer daqui a uma semana se ainda fizer sentido.',
            default    => MotivoDoNao::textoDaRecusa($t), // o que o motivo do não mudou (onda C)
        }]);
    }

    /** "Aprovar todos": o lote de sempre, cada item conferido sozinho pelo hash do que o dono viu. */
    public function aprovarTodos(Request $request, DecisaoDoDono $decisao): RedirectResponse
    {
        $acesso = $this->acesso($request, app(LinkDoCelular::class));
        $businessId = $acesso['business_id'];
        $dados = $request->validate([
            'itens'                  => ['required', 'array', 'min:1', 'max:'.DecisaoDoDono::LIMITE_LOTE],
            'itens.*.tarefa'         => ['required', 'integer', 'min:1'],
            'itens.*.preparado_hash' => ['nullable', 'string', 'size:64'],
            'itens.*.mensagem'       => ['nullable', 'string', 'max:'.MensagemDoDono::LIMITE_CARACTERES],
        ]);

        try {
            $r = app(ContextoEmpresa::class)->comEmpresa($businessId, fn () => $decisao->aprovarLote($businessId, array_values($dados['itens']), $acesso['user_id'], DecisaoDoDono::ORIGEM_CELULAR));
        } catch (\InvalidArgumentException $e) {
            return redirect()->route('forja.motor.celular')->withErrors(['lote' => $e->getMessage()]);
        }

        $n = count($r['aprovadas']);
        $msg = $n === 1 ? '1 aprovada.' : $n.' aprovadas.';
        if ($n > 0 && Politica::emPausa($businessId)) {
            $msg .= ' '.self::GUARDADA_NA_PAUSA;
        } elseif ($n > 0 && ! app(ChaveDeEnvio::class)->ligado($businessId)) {
            $msg .= ' O envio está desligado na sua empresa: nada vai para o cliente.';
        } elseif ($n > 0) {
            $msg .= ' As mensagens saem na próxima rodada, em horário comercial.';
            if (DecisaoDoDono::minutosParaDesfazer() > 0) {
                $msg .= ' Dá para desfazer o lote inteiro nos próximos '.DecisaoDoDono::minutosParaDesfazer().' minutos.';
            }
        }
        $resposta = redirect()->route('forja.motor.celular')->with('status', ['success' => $n > 0 ? 1 : 0, 'msg' => $r['falhas'] === [] ? $msg : $msg.' '.count($r['falhas']).' não foram: veja o motivo em cada uma.']);
        if ($r['falhas'] !== []) {
            $resposta = $resposta->withErrors(['lote' => implode("\n", array_map(fn (array $f) => 'Tarefa #'.$f['tarefa'].': '.$f['erro'], $r['falhas']))]);
        }

        return $resposta;
    }

    /** Desfaz pelo celular uma aprovação ainda na janela: o cartão volta para decidir nesta tela. */
    public function desfazerNoCelular(Request $request, int $tarefa, DecisaoDoDono $decisao): RedirectResponse
    {
        $acesso = $this->acesso($request, app(LinkDoCelular::class));
        $businessId = $acesso['business_id'];
        try {
            app(ContextoEmpresa::class)->comEmpresa($businessId, fn () => $decisao->desfazer($businessId, $tarefa, $acesso['user_id'], DecisaoDoDono::ORIGEM_CELULAR));
        } catch (\Illuminate\Database\Eloquent\ModelNotFoundException) {
            abort(404);
        } catch (\InvalidArgumentException|\DomainException $e) {
            return redirect()->route('forja.motor.celular')->withErrors(['desfazer' => $e->getMessage(), 'tarefa' => (string) $tarefa]);
        }

        return redirect()->route('forja.motor.celular')->with('status', ['success' => 1, 'msg' => self::textoDoDesfeito(null)]);
    }

    /** Desfaz pelo celular o lote inteiro, enquanto todos os cartões dele estão na janela. */
    public function desfazerLoteNoCelular(Request $request, string $lote, DecisaoDoDono $decisao): RedirectResponse
    {
        $acesso = $this->acesso($request, app(LinkDoCelular::class));
        $businessId = $acesso['business_id'];
        try {
            $ids = app(ContextoEmpresa::class)->comEmpresa($businessId, fn () => $decisao->desfazerLote($businessId, $lote, $acesso['user_id'], DecisaoDoDono::ORIGEM_CELULAR));
        } catch (\InvalidArgumentException|\DomainException $e) {
            return redirect()->route('forja.motor.celular')->withErrors(['desfazer' => $e->getMessage()]);
        }

        return redirect()->route('forja.motor.celular')->with('status', ['success' => 1, 'msg' => self::textoDoDesfeito(count($ids))]);
    }

    /** @return array{business_id: int, user_id: int} */
    private function acesso(Request $request, LinkDoCelular $link): array
    {
        $acesso = $link->acesso($request);
        if ($acesso === null) {
            abort(403, 'Abra pelo link do aviso, ou entre no sistema como dono da empresa. O link vale por '.LinkDoCelular::horas().' horas.');
        }

        return $acesso;
    }
}
