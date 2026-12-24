<?php

declare(strict_types=1);

namespace Modules\ComunicacaoVisual\Http\Controllers\Public;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Modules\ComunicacaoVisual\Entities\LinkDoCliente;
use Modules\ComunicacaoVisual\Services\CampanhaEmRede;
use Modules\ComunicacaoVisual\Services\ComprovanteInstalacao;
use Modules\ComunicacaoVisual\Services\ContratosDeManutencao;
use Modules\ComunicacaoVisual\Services\FotosDeCampo;
use Modules\ComunicacaoVisual\Services\LinksDoCliente;
use Modules\ComunicacaoVisual\Services\Manutencao;
use Modules\ComunicacaoVisual\Services\PontosInstalados;
use Modules\ComunicacaoVisual\Services\Portfolio;
use Modules\ComunicacaoVisual\Services\RecursosDaGrafica;
use Modules\ComunicacaoVisual\Services\Terceirizados;
use Symfony\Component\HttpFoundation\Response;

/**
 * Páginas sem login (US-COMVIS-072): andamento da campanha, confirmação da loja, serviço do terceirizado, serviços do mês
 * e portfólio, em /cv/{token}; e a ficha da placa, em /ponto-cv/{codigo}.
 *
 * A empresa e o registro vêm do token (só o sha256 fica no banco), nunca da URL. Token desconhecido, vencido ou de função
 * desligada = 404, sem dizer por quê. Nenhuma página mostra preço, a não ser os serviços do mês, que o cliente confere.
 */
class LinkPublicoController extends Controller
{
    private const RECURSO = ['campanha' => 'rede_de_lojas', 'loja' => 'rede_de_lojas', 'parceiro' => 'terceirizados', 'medicao' => 'manutencao', 'portfolio' => 'portfolio'];

    public function __construct(private readonly LinksDoCliente $links, private readonly CampanhaEmRede $rede, private readonly Terceirizados $terceirizados, private readonly ContratosDeManutencao $contratos, private readonly Portfolio $portfolio, private readonly FotosDeCampo $fotos) {}

    public function mostrar(string $token): Response
    {
        $l = $this->link($token);

        return $this->pagina(['token' => $token, 'tipo' => $l->tipo, 'empresa' => LinksDoCliente::empresa((int) $l->business_id), 'respondido' => $l->respondido_em !== null, 'dados' => $this->dados($l)]);
    }

    public function responder(Request $request, string $token, ComprovanteInstalacao $comprovante): RedirectResponse
    {
        $l = $this->link($token);
        $d = $request->validate(['nome' => ['required', 'string', 'max:120'], 'aceita' => ['nullable', 'boolean'], 'observacao' => ['nullable', 'string', 'max:500'], 'png' => ['nullable', 'string', 'max:2000000'], 'aceite' => ['nullable', 'boolean']], ['nome.required' => 'Escreva seu nome.']);
        try {
            match ($l->tipo) {
                'loja' => $this->rede->confirmarLoja($l, $d['nome'], $request->ip()),
                'medicao' => $this->contratos->conferir($l, (bool) ($d['aceita'] ?? false), $d['nome'], $d['observacao'] ?? null, $request->ip()),
                'portfolio' => $this->portfolio->decidir($l, (bool) ($d['aceita'] ?? false), $d['nome'], $request->ip()),
                'parceiro' => $this->concluirServico($l, $d, $comprovante, $request->ip()),
                default => abort(404),
            };
        } catch (\DomainException $e) {
            return redirect("/cv/{$token}")->withErrors(['resposta' => $e->getMessage()]);
        }

        return redirect("/cv/{$token}");
    }

    public function foto(Request $request, string $token, ComprovanteInstalacao $comprovante): RedirectResponse
    {
        $l = $this->link($token);
        abort_unless(in_array($l->tipo, ['loja', 'parceiro'], true) && $l->respondido_em === null, 404);
        $d = $request->validate(['momento' => ['nullable', 'in:foto_antes,foto_depois'], 'arquivo' => ['required', 'file', 'max:'.(int) floor(((int) config('constants.document_size_limit', 5000000)) / 1024)]], ['arquivo.required' => 'Tire ou escolha a foto.', 'arquivo.max' => 'A foto passou do tamanho máximo.']);
        $biz = (int) $l->business_id;
        try {
            if ($l->tipo === 'loja') {
                if (count($this->fotos->listar($biz, 'loja', [(int) $l->ref_id])) >= 10) {
                    throw new \DomainException('São no máximo 10 fotos por loja.');
                }
                $this->fotos->anexar($biz, 'loja', (int) $l->ref_id, $d['arquivo'], 'depois', null, null, null);
            } else {
                $comprovante->foto($biz, (int) $this->terceirizados->instalacao($biz, (int) $l->ref_id)->id, $d['momento'] ?? 'foto_depois', $d['arquivo'], null);
            }
        } catch (\DomainException $e) {
            return redirect("/cv/{$token}")->withErrors(['resposta' => $e->getMessage()]);
        }

        return redirect("/cv/{$token}");
    }

    /** Só a foto que pertence ao que o link mostra. */
    public function verFoto(string $token, string $origem, int $id): HttpResponse
    {
        $l = $this->link($token);
        $biz = (int) $l->business_id;
        $minhas = match ($l->tipo) {
            'campanha' => array_merge(...array_column($this->rede->andamento($biz, (int) $l->ref_id)['lojas'], 'fotos') ?: [[]]),
            'loja' => array_map(fn ($f) => ['origem' => 'loja', 'id' => $f['id']], $this->fotos->listar($biz, 'loja', [(int) $l->ref_id])),
            'portfolio' => array_map(fn ($f) => ['origem' => 'equipe', 'id' => $f['comprovante_id']], array_merge(...array_values($this->portfolio->fotos($biz, [(int) $this->portfolio->achar($biz, (int) $l->ref_id)->os_id])) ?: [[]])),
            default => [],
        };
        in_array(['origem' => $origem, 'id' => $id], $minhas, false) || abort(404);
        $c = ($origem === 'loja' ? $this->fotos->conteudo($biz, $id) : $this->portfolio->conteudo($biz, $id)) ?? abort(404);

        return response($c['corpo'], 200, ['Content-Type' => str_starts_with($c['tipo'], 'image/') && $c['tipo'] !== 'image/svg+xml' ? $c['tipo'] : 'application/octet-stream', 'Cache-Control' => 'private, max-age=3600', 'X-Content-Type-Options' => 'nosniff', 'X-Robots-Tag' => 'noindex, nofollow']);
    }

    public function ponto(string $codigo, PontosInstalados $pontos): Response
    {
        $dados = $pontos->daEtiqueta($codigo) ?? abort(404);

        return $this->pagina(['token' => $codigo, 'tipo' => 'ponto', 'empresa' => $dados['empresa'], 'respondido' => (bool) session('chamado_aberto'), 'dados' => $dados]);
    }

    public function chamado(Request $request, string $codigo, PontosInstalados $pontos, Manutencao $manutencao, RecursosDaGrafica $recursos): RedirectResponse
    {
        $p = $pontos->doCodigo($codigo) ?? abort(404);
        $recursos->ligado((int) $p->business_id, 'manutencao') || abort(404);
        $d = $request->validate(['nome' => ['required', 'string', 'max:120'], 'telefone' => ['required', 'string', 'max:30'], 'descricao' => ['required', 'string', 'max:500']], ['nome.required' => 'Escreva seu nome.', 'telefone.required' => 'Deixe um telefone.', 'descricao.required' => 'Conte o que aconteceu.']);
        $manutencao->abrir((int) $p->business_id, ['ponto_id' => (int) $p->id, 'descricao' => $d['descricao'], 'quem' => $d['nome'], 'telefone' => $d['telefone']], 'cliente', null);

        return redirect("/ponto-cv/{$codigo}")->with('chamado_aberto', true);
    }

    /** @param array<string, mixed> $d */
    private function concluirServico(LinkDoCliente $l, array $d, ComprovanteInstalacao $comprovante, ?string $ip): void
    {
        $biz = (int) $l->business_id;
        $id = (int) $this->terceirizados->instalacao($biz, (int) $l->ref_id)->id;
        if (! empty($d['png'])) {
            $comprovante->assinatura($biz, $id, $d['png'], $d['nome'], (bool) ($d['aceite'] ?? false), null);

            return;
        }
        $comprovante->concluir($biz, $id);
        $this->links->responder($l, $d['nome'], $ip);
    }

    /** @return array<string, mixed> */
    private function dados(LinkDoCliente $l): array
    {
        $biz = (int) $l->business_id;
        $id = (int) $l->ref_id;
        if ($l->tipo === 'campanha') {
            $a = $this->rede->andamento($biz, $id);
            // O cliente vê onde está cada loja; código interno, OS, medidas e parecer ficam na empresa.
            $a['lojas'] = array_map(fn ($x) => array_intersect_key($x, array_flip(['id', 'codigo', 'nome', 'cidade', 'uf', 'onda', 'dia', 'etapa', 'problema', 'instala_em', 'instalada_em', 'fotos'])), $a['lojas']);

            return array_intersect_key($a, array_flip(['nome', 'cliente', 'prazo', 'resumo', 'lojas']));
        }
        if ($l->tipo === 'loja') {
            $loja = $this->rede->loja($biz, $id);
            $c = $this->rede->andamento($biz, (int) $loja->campanha_id);
            $x = collect($c['lojas'])->firstWhere('id', $id);

            return ['campanha' => $c['nome'], 'loja' => $x['nome'], 'etapa' => $x['etapa'], 'itens' => array_map(fn ($i) => array_intersect_key($i, array_flip(['descricao', 'largura_m', 'altura_m', 'quantidade'])), $x['itens']), 'fotos' => $x['fotos']];
        }
        if ($l->tipo === 'medicao') {
            $m = $this->contratos->medicao($biz, $id);

            return ['mes' => $m->mes, 'total' => (string) $m->total, 'situacao' => $m->situacao, 'itens' => array_map(fn ($i) => array_intersect_key($i, array_flip(['dia', 'servico', 'feito', 'valor'])), $m->itens_json ?? [])];
        }
        if ($l->tipo === 'portfolio') {
            $p = $this->portfolio->achar($biz, $id);

            return ['titulo' => $p->titulo, 'situacao' => $p->situacao, 'fotos' => array_map(fn ($f) => ['origem' => 'equipe', 'id' => $f['comprovante_id']], array_merge(...array_values($this->portfolio->fotos($biz, [(int) $p->os_id])) ?: [[]]))];
        }

        return $this->terceirizados->servico($biz, $id);
    }

    private function link(string $token): LinkDoCliente
    {
        $l = $this->links->doToken($token) ?? abort(404);
        app(RecursosDaGrafica::class)->ligado((int) $l->business_id, self::RECURSO[$l->tipo]) || abort(404);

        return $l;
    }

    /** @param array<string, mixed> $props */
    private function pagina(array $props): Response
    {
        $r = Inertia::render('ComunicacaoVisual/LinkPublico', $props)->toResponse(request());
        $r->headers->set('X-Robots-Tag', 'noindex, nofollow');
        $r->headers->set('Referrer-Policy', 'no-referrer');

        return $r;
    }
}
