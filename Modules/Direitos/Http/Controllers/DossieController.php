<?php

namespace Modules\Direitos\Http\Controllers;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response as HttpResponse;
use Illuminate\Routing\Controller;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Direitos\Entities\Documento;
use Modules\Direitos\Entities\Evento;
use Modules\Direitos\Entities\Pedido;
use Modules\Direitos\Services\AcompanhamentoDePedido;
use Modules\Direitos\Services\DireitosAcesso;
use Modules\Direitos\Services\ExportacaoDoDossie;
use Modules\Direitos\Services\LaudosDoDossie;
use Modules\Direitos\Services\ModelosDeDocumento;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\DossieDoPaciente;
use Modules\LinhaCuidado\Services\PacientesDaLinha;

/**
 * Dossiê de direitos (US-DIREITOS-003 · premium): a área de trabalho da seção de Direitos do Dossiê do
 * paciente. O dossiê é um só, o do LinhaCuidado (ADR 0485 D2 · ADR 0471): o cabeçalho do plano vem do
 * serviço dele ({@see DossieDoPaciente::resumoDoPlano}), e os pedidos aparecem no dossiê pela seção
 * {@see \Modules\Direitos\Services\SecaoDireitosDoDossie}. Aqui fica o que só o Direitos faz: a linha
 * do tempo de cada pedido, o gerador e o simulador.
 *
 *  - index: pacientes do alcance do usuário na linha de cuidado, com pedidos abertos e os próximos prazos
 *           (perícias e recursos) — PT-01;
 *  - show:  o dossiê de um plano: laudo conjunto do ServicoSocial (lido pelo Model do dono), pedidos com a
 *           linha do tempo, documentos gerados e os atalhos para o gerador e o simulador — PT-03.
 *
 * O dossiê é do paciente: só sai do sistema pelo `exportar`, com a autorização dele no app (consentimento do
 * NucleoPaciente) e com registro de cada saída (US-DIREITOS-009).
 */
class DossieController extends Controller
{
    public function __construct(
        private readonly DireitosAcesso $acesso,
        private readonly PacientesDaLinha $pacientes,
        private readonly AcompanhamentoDePedido $acompanhamento,
        private readonly LaudosDoDossie $laudos,
        private readonly DossieDoPaciente $dossie,
        private readonly ExportacaoDoDossie $exportacao,
    ) {}

    public function index(Request $request): Response
    {
        $planos = $this->acesso->planos($request->user())->with('linha')->orderByDesc('id')->get();
        $ids = $planos->pluck('id')->all();
        $nomes = $this->pacientes->nomes($planos->pluck('paciente_id')->map('intval')->all());
        // business_id explícito além do HasBusinessScope (Tier 0 · ADR 0093).
        $biz = (int) $request->session()->get('user.business_id');
        $pedidos = Pedido::query()->where('business_id', $biz)->whereIn('plano_id', $ids)->orderBy('id')->get();
        $porPlano = $pedidos->groupBy('plano_id');

        $prazos = [];
        foreach ($pedidos as $p) {
            if ($p->situacao === 'pericia_marcada' && $p->pericia_em !== null && $p->pericia_em->isAfter(now()->startOfDay())) {
                $prazos[] = ['pedido_id' => $p->id, 'plano_id' => $p->plano_id, 'paciente' => $nomes[$p->paciente_id] ?? 'Paciente #'.$p->paciente_id,
                    'tipo' => Pedido::rotuloDoTipo($p->tipo), 'o_que' => 'Perícia', 'quando' => $p->pericia_em->format('Y-m-d H:i')];
            }
            if ($p->situacao === 'decidido' && $p->resultado === 'indeferido' && $p->prazo_recurso_ate !== null && ! $p->prazo_recurso_ate->isBefore(now()->startOfDay())) {
                $prazos[] = ['pedido_id' => $p->id, 'plano_id' => $p->plano_id, 'paciente' => $nomes[$p->paciente_id] ?? 'Paciente #'.$p->paciente_id,
                    'tipo' => Pedido::rotuloDoTipo($p->tipo), 'o_que' => 'Prazo de recurso', 'quando' => $p->prazo_recurso_ate->toDateString()];
            }
        }
        usort($prazos, static fn ($a, $b) => strcmp($a['quando'], $b['quando']));

        return Inertia::render('Direitos/Index', [
            'pacientes' => $planos->map(function (Plano $p) use ($nomes, $porPlano) {
                $doPlano = $porPlano->get($p->id);

                return [
                    'plano_id' => $p->id,
                    'paciente' => $nomes[$p->paciente_id] ?? 'Paciente #'.$p->paciente_id,
                    'linha' => $p->linha->nome ?? '',
                    'situacao' => $p->situacao,
                    'pedidos' => $doPlano?->count() ?? 0,
                    'abertos' => $doPlano?->filter(fn (Pedido $x) => $x->situacao !== 'decidido')->count() ?? 0,
                ];
            })->values()->all(),
            'prazos' => $prazos,
        ]);
    }

    public function show(Request $request, int $id): Response
    {
        $plano = $this->acesso->planoOuFalha($id, $request->user());
        $pedidos = Pedido::query()->where('business_id', $plano->business_id)->where('plano_id', $plano->id)->orderByDesc('id')->get();
        $eventos = Evento::query()->where('business_id', $plano->business_id)->whereIn('pedido_id', $pedidos->pluck('id')->all())
            ->orderBy('id')->get()->groupBy('pedido_id');
        $documentos = Documento::query()->with('autor:id,first_name,last_name')
            ->where('business_id', $plano->business_id)->where('plano_id', $plano->id)->orderByDesc('id')->get();

        return Inertia::render('Direitos/Dossie', [
            'plano' => $this->dossie->resumoDoPlano($plano),
            'laudos' => $this->laudos->doPlano($plano),
            'pedidos' => $pedidos->map(fn (Pedido $p) => [
                'id' => $p->id,
                'tipo' => $p->tipo,
                'tipo_rotulo' => Pedido::rotuloDoTipo($p->tipo),
                'orgao' => $p->orgao,
                'situacao' => $p->situacao,
                'situacao_rotulo' => Pedido::rotuloDaSituacao($p->situacao),
                'resultado' => $p->resultado,
                'protocolo' => $p->protocolo,
                'protocolado_em' => $p->protocolado_em?->toDateString(),
                'pericia_em' => $p->pericia_em?->format('Y-m-d H:i'),
                'pericia_local' => $p->pericia_local,
                'decidido_em' => $p->decidido_em?->toDateString(),
                'prazo_recurso_ate' => $p->prazo_recurso_ate?->toDateString(),
                'avisar_whatsapp' => $p->avisar_whatsapp,
                'seguintes' => array_map(static fn (string $s) => ['situacao' => $s, 'rotulo' => Pedido::rotuloDaSituacao($s)], $this->acompanhamento->seguintes($p)),
                'eventos' => ($eventos->get($p->id) ?? collect())->map(fn (Evento $e) => [
                    'id' => $e->id,
                    'tipo' => $e->tipo,
                    'situacao' => $e->situacao,
                    'enviado' => $e->tipo === 'aviso' ? (bool) ($e->detalhe['enviado'] ?? false) : null,
                    'motivo' => $e->tipo === 'aviso' ? ($e->detalhe['motivo'] ?? null) : null,
                    'em' => $e->created_at?->toIso8601String(),
                ])->values()->all(),
            ])->values()->all(),
            'documentos' => $documentos->map(fn (Documento $d) => [
                'id' => $d->id,
                'modelo' => $d->modelo,
                'titulo' => ModelosDeDocumento::modelo($d->modelo)['titulo'] ?? $d->modelo,
                'autor' => $d->autor !== null ? trim($d->autor->first_name.' '.$d->autor->last_name) : 'Usuário #'.$d->autor_id,
                'em' => $d->created_at?->toIso8601String(),
            ])->values()->all(),
            'modelos' => array_map(static fn (string $k) => ['chave' => $k, 'titulo' => ModelosDeDocumento::modelo($k)['titulo']], ModelosDeDocumento::chaves()),
            'tipos' => collect((array) config('direitos.tipos_pedido'))->map(fn ($t, $k) => ['tipo' => $k, 'rotulo' => $t['rotulo'], 'orgao' => $t['orgao']])->values()->all(),
            'aviso' => (string) config('direitos.aviso_educativo'),
            'exportacao' => ['autorizado' => $this->exportacao->autorizado((int) $plano->business_id, (int) $plano->paciente_id)],
        ]);
    }

    /** PDF do dossiê de direitos, só com a autorização vigente do paciente no app; cada saída fica registrada. */
    public function exportar(Request $request, int $id): HttpResponse|RedirectResponse
    {
        $plano = $this->acesso->planoOuFalha($id, $request->user());
        if (! $this->exportacao->autorizado((int) $plano->business_id, (int) $plano->paciente_id)) {
            return back()->withErrors(['exportar' => 'O paciente ainda não autorizou no app levar o dossiê para fora do sistema. Peça a ele para ligar "Levar o meu dossiê de direitos para fora do sistema" nas autorizações do app.']);
        }
        $this->exportacao->registrar($plano, $request->user());
        $resumo = $this->dossie->resumoDoPlano($plano);

        return Pdf::loadView('direitos::pdf.dossie', [
            'plano' => $resumo,
            'conteudo' => $this->exportacao->conteudo($plano),
            'aviso' => (string) config('direitos.aviso_educativo'),
            'emitido' => now()->format('d/m/Y H:i'),
        ])->setPaper('a4', 'portrait')->download(Str::slug('dossie de direitos '.$resumo['paciente']).'.pdf');
    }
}
