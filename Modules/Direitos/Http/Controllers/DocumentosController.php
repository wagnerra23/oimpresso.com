<?php

namespace Modules\Direitos\Http\Controllers;

use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Routing\Controller;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Direitos\Entities\Documento;
use Modules\Direitos\Entities\Pedido;
use Modules\Direitos\Services\DireitosAcesso;
use Modules\Direitos\Services\ModelosDeDocumento;
use Modules\LinhaCuidado\Entities\Plano;
use Modules\LinhaCuidado\Services\PacientesDaLinha;

/**
 * Gerador de documentos (US-DIREITOS-004 · premium). A tela abre em duas colunas: o formulário com o que o
 * sistema já sabe do paciente e, ao lado, "como preencher" cada campo com o exemplo CERTO × ERRADO. Gerar
 * grava os campos e o texto final (com o aviso educativo); o documento não se altera — corrigir é gerar de novo.
 */
class DocumentosController extends Controller
{
    public function __construct(
        private readonly DireitosAcesso $acesso,
        private readonly PacientesDaLinha $pacientes,
    ) {}

    public function create(Request $request, int $id, string $modelo): Response
    {
        $plano = $this->acesso->planoOuFalha($id, $request->user());
        $m = ModelosDeDocumento::modelo($modelo);
        abort_if($m === null, 404);

        return Inertia::render('Direitos/Documento', $this->props($plano, $modelo, $m, $this->prefill($plano, $m), null));
    }

    public function store(Request $request, int $id, string $modelo): RedirectResponse
    {
        $user = $request->user();
        $plano = $this->acesso->planoOuFalha($id, $user);
        $m = ModelosDeDocumento::modelo($modelo);
        abort_if($m === null, 404);

        $regras = ['pedido_id' => ['nullable', 'integer']];
        foreach ($m['campos'] as $c) {
            $regras['campos.'.$c['chave']] = [$c['obrigatorio'] ? 'required' : 'nullable', 'string', 'max:'.($c['tipo'] === 'textarea' ? 5000 : 200)];
        }
        $dados = $request->validate($regras, ['required' => 'Preencha este campo: veja ao lado como preencher.']);

        $pedidoId = null;
        if (! empty($dados['pedido_id'])) {
            $pedidoId = Pedido::query()->where('business_id', $plano->business_id)->where('plano_id', $plano->id)
                ->whereKey((int) $dados['pedido_id'])->value('id');
            if ($pedidoId === null) {
                throw ValidationException::withMessages(['pedido_id' => 'O pedido não é deste dossiê.']);
            }
        }
        $valores = [];
        foreach ($m['campos'] as $c) {
            $valores[$c['chave']] = trim((string) ($dados['campos'][$c['chave']] ?? ''));
        }

        $doc = Documento::query()->create([
            'business_id' => $plano->business_id,
            'plano_id' => $plano->id,
            'paciente_id' => $plano->paciente_id,
            'pedido_id' => $pedidoId,
            'modelo' => $modelo,
            'versao_modelo' => ModelosDeDocumento::VERSAO,
            'campos' => $valores,
            'texto' => ModelosDeDocumento::renderizar($modelo, $valores),
            'autor_id' => (int) $user->getAuthIdentifier(),
        ]);

        return redirect('/meus-direitos/documentos/'.$doc->id)->with('success', 'Documento gerado. Confira, imprima e assine.');
    }

    public function show(Request $request, int $id): Response
    {
        $user = $request->user();
        $doc = Documento::query()->where('business_id', (int) $request->session()->get('user.business_id'))->findOrFail($id);
        $plano = $this->acesso->planoOuFalha((int) $doc->plano_id, $user);
        $m = ModelosDeDocumento::modelo($doc->modelo);
        abort_if($m === null, 404);

        return Inertia::render('Direitos/Documento', $this->props($plano, $doc->modelo, $m, (array) $doc->campos, [
            'id' => $doc->id,
            'texto' => $doc->texto,
            'em' => $doc->created_at?->toIso8601String(),
        ]));
    }

    /** O documento gerado em PDF A4, para imprimir, assinar ou anexar. Mesmo alcance da tela (404 fora dele). */
    public function pdf(Request $request, int $id): HttpResponse
    {
        $doc = Documento::query()->where('business_id', (int) $request->session()->get('user.business_id'))->findOrFail($id);
        $plano = $this->acesso->planoOuFalha((int) $doc->plano_id, $request->user());
        $m = ModelosDeDocumento::modelo($doc->modelo);
        abort_if($m === null, 404);

        $nome = $this->pacientes->nome($plano->paciente_id) ?? 'paciente';
        $arquivo = Str::slug($m['titulo'].' '.$nome).'.pdf';

        return Pdf::loadView('direitos::pdf.documento', [
            'titulo' => $m['titulo'],
            'texto' => (string) $doc->texto,
            'emitido' => $doc->created_at?->locale('pt_BR')->translatedFormat('d/m/Y H:i'),
        ])->setPaper('a4', 'portrait')->download($arquivo);
    }

    /**
     * @param  array<string, mixed>  $m
     * @param  array<string, string>  $valores
     * @param  array<string, mixed>|null  $gerado
     * @return array<string, mixed>
     */
    private function props(Plano $plano, string $chave, array $m, array $valores, ?array $gerado): array
    {
        return [
            'plano' => ['id' => $plano->id, 'paciente' => $this->pacientes->nome($plano->paciente_id) ?? 'Paciente #'.$plano->paciente_id],
            'modelo' => ['chave' => $chave] + $m,
            'valores' => (object) $valores,
            'pedidos' => Pedido::query()->where('business_id', $plano->business_id)->where('plano_id', $plano->id)->orderByDesc('id')->get()
                ->map(fn (Pedido $p) => ['id' => $p->id, 'rotulo' => Pedido::rotuloDoTipo($p->tipo).' — '.Pedido::rotuloDaSituacao($p->situacao)])->values()->all(),
            'gerado' => $gerado,
            'aviso' => (string) config('direitos.aviso_educativo'),
        ];
    }

    /**
     * @param  array<string, mixed>  $m
     * @return array<string, string>
     */
    private function prefill(Plano $plano, array $m): array
    {
        $ficha = $this->pacientes->dadosParaDocumentos($plano->paciente_id) ?? [];
        $hoje = Carbon::now()->locale('pt_BR')->translatedFormat('j \d\e F \d\e Y');
        $cidade = (string) ($ficha['municipio'] ?? '');
        $remedios = (array) ($ficha['remedios'] ?? []);
        $v = [];
        foreach ($m['campos'] as $c) {
            $v[$c['chave']] = match ($c['prefill']) {
                'paciente.nome' => (string) ($this->pacientes->nome($plano->paciente_id) ?? ''),
                'paciente.cpf' => (string) ($ficha['cpf'] ?? ''),
                'paciente.nascimento' => (string) ($ficha['nascimento'] ?? ''),
                'paciente.municipio' => $cidade,
                'paciente.queixa' => (string) ($ficha['queixa'] ?? ''),
                'paciente.tratamentos' => $remedios === [] ? '' : "Remédios em uso:\n".implode("\n", array_map(static fn ($r) => '- '.$r, $remedios)),
                'paciente.provas' => implode("\n", $this->pacientes->provasParaDocumentos($plano->paciente_id)),
                'plano.beneficio' => $this->beneficios($plano),
                'hoje' => $cidade !== '' ? $cidade.', '.$hoje : $hoje,
                default => '',
            };
        }

        return $v;
    }

    /** Benefícios pedidos no plano, para o campo "Benefício que recebe ou pede" (só os do INSS). */
    private function beneficios(Plano $plano): string
    {
        return \Modules\Direitos\Entities\Pedido::query()->where('plano_id', $plano->id)->where('orgao', 'INSS')->orderBy('id')->get()
            ->map(static fn ($p) => (string) config('direitos.tipos_pedido.'.$p->tipo.'.rotulo', $p->tipo).' (pedido: '.str_replace('_', ' ', (string) $p->situacao).')')
            ->implode('; ');
    }
}
