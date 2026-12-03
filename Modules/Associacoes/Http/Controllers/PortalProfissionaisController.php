<?php

declare(strict_types=1);

namespace Modules\Associacoes\Http\Controllers;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Associacoes\Entities\Associada;
use Modules\Associacoes\Entities\PortalAssociada;
use Modules\Associacoes\Services\PortalAssociadaService;
use Modules\NucleoPaciente\Entities\Compartilhamento;
use Modules\NucleoPaciente\Entities\ConviteProfissional;
use Modules\NucleoPaciente\Support\Compartilhamentos;
use Modules\NucleoPaciente\Support\ConvitesProfissionais;

/**
 * "Meus profissionais" na área do associado — `/associacoes/m/{token}/profissionais` (PR C4 · ADR 0474).
 *
 * O associado convida o profissional dele (link único por WhatsApp ou e-mail), escolhe as 4
 * permissões de cada um, muda e revoga na hora, e vê quem abriu o quê. Mesmo link + PIN da área
 * (`PortalAssociadaService`): sem PIN, nada sai — volta para a tela do PIN. A empresa e o paciente
 * vêm SEMPRE da linha do token; nenhum id de outra empresa entra por parâmetro. Todo o resto é do
 * NucleoPaciente (porta única do compartilhamento).
 */
class PortalProfissionaisController extends Controller
{
    public const PAGINA = 'Associacoes/Public/MeusProfissionais';

    public function __construct(
        private readonly PortalAssociadaService $tokens,
        private readonly Compartilhamentos $compartilhamentos,
        private readonly ConvitesProfissionais $convites,
    ) {}

    public function show(Request $request, string $token): Response|RedirectResponse
    {
        $linha = $this->linhaComPin($request, $token);
        if ($linha === null) {
            return redirect('/associacoes/m/'.$token);
        }

        return Inertia::render(self::PAGINA, ['token' => $token] + $this->estado($linha));
    }

    public function convidar(Request $request, string $token): JsonResponse
    {
        $linha = $this->linhaComPin($request, $token);
        if ($linha === null) {
            return response()->json(['erro' => 'pin_pendente'], 403);
        }
        $d = \App\Support\Validacao\ValidacaoHumana::validar($request, [
            'nome' => ['required', 'string', 'min:2', 'max:120'],
            'canal' => ['required', 'in:whatsapp,email'],
            'contato' => ['required', 'string', 'max:191'],
            'permissoes' => ['array'],
        ], ['nome' => 'o nome do profissional', 'canal' => 'como enviar o convite', 'contato' => 'o celular ou o e-mail', 'permissoes' => 'o que ele pode ver'], [
            'nome.required' => 'Escreva o nome do profissional.',
            'contato.required' => 'Escreva o celular ou o e-mail do profissional.',
        ]);
        $a = $this->associada($linha);
        $r = $this->convites->criar((int) $a->business_id, (int) $a->contact_id, $this->nomeDoPaciente($a), $d['nome'], $d['canal'], $d['contato'], (array) ($d['permissoes'] ?? []));

        return response()->json(['link' => $r['link'], 'envio' => $r['envio']] + $this->estado($linha), 201);
    }

    public function alterar(Request $request, string $token, int $id): JsonResponse
    {
        $linha = $this->linhaComPin($request, $token);
        $comp = $linha === null ? null : $this->dele($linha, $id);
        if ($comp === null) {
            return response()->json(['erro' => $linha === null ? 'pin_pendente' : 'nao_encontrado'], $linha === null ? 403 : 404);
        }
        if (! $comp->vigente()) {
            return response()->json(['erro' => 'revogado'], 422);
        }
        $this->compartilhamentos->alterar($comp, (array) $request->input('permissoes', []));

        return response()->json($this->estado($linha));
    }

    public function revogar(Request $request, string $token, int $id): JsonResponse
    {
        $linha = $this->linhaComPin($request, $token);
        $comp = $linha === null ? null : $this->dele($linha, $id);
        if ($comp === null) {
            return response()->json(['erro' => $linha === null ? 'pin_pendente' : 'nao_encontrado'], $linha === null ? 403 : 404);
        }
        $this->compartilhamentos->revogar($comp);

        return response()->json($this->estado($linha));
    }

    public function cancelarConvite(Request $request, string $token, int $id): JsonResponse
    {
        $linha = $this->linhaComPin($request, $token);
        if ($linha === null) {
            return response()->json(['erro' => 'pin_pendente'], 403);
        }
        $a = $this->associada($linha);
        $c = ConviteProfissional::withoutGlobalScopes() // SUPERADMIN: rota pública; só convites do PRÓPRIO paciente, na empresa do token.
            ->where('business_id', (int) $a->business_id)->where('contact_id', (int) $a->contact_id)->whereKey($id)->first();
        if ($c === null) {
            return response()->json(['erro' => 'nao_encontrado'], 404);
        }
        $this->convites->revogar($c);

        return response()->json($this->estado($linha));
    }

    /** @return array<string, mixed> */
    private function estado(PortalAssociada $linha): array
    {
        $a = $this->associada($linha);
        $biz = (int) $a->business_id;
        $contato = (int) $a->contact_id;
        $convites = ConviteProfissional::withoutGlobalScopes() // SUPERADMIN: idem — convites do paciente do token.
            ->where('business_id', $biz)->where('contact_id', $contato)->orderByDesc('id')->get();
        $nomes = $convites->pluck('nome_profissional', 'id');
        $contrib = collect($this->compartilhamentos->contribuicoes($biz, $contato));

        $comps = $this->compartilhamentos->doPaciente($biz, $contato);
        $conviteDe = $comps->pluck('convite_id', 'id');
        $profissionais = $comps->map(function (Compartilhamento $c) use ($nomes, $contrib) {
            $deste = $contrib->where('compartilhamento_id', (int) $c->id)->values();

            return [
                'id' => (int) $c->id,
                'nome' => (string) ($nomes[$c->convite_id] ?? 'Profissional'),
                'vigente' => $c->vigente(),
                'permissoes' => $c->permissoes(),
                'aceito_em' => $c->aceito_em->toDateString(),
                'revogado_em' => $c->revogado_em?->toDateString(),
                // Etapa do cuidado com este profissional, do jeito que o paciente entende.
                'etapa' => ! $c->vigente() ? 'revogado' : ($deste->isEmpty() ? 'aceitou' : 'em_atendimento'),
                'atendimentos' => $deste->count(),
                'ultimo_atendimento' => $deste->first()['ocorrido_em'] ?? null,
                'acessos' => $this->compartilhamentos->acessos($c, 10),
            ];
        })->values()->all();

        return [
            'rotulos' => Compartilhamento::PERMISSOES,
            'padrao' => Compartilhamento::PADRAO,
            'profissionais' => $profissionais,
            'convites' => $convites->filter(fn (ConviteProfissional $c) => $c->vivo())->map(fn (ConviteProfissional $c) => [
                'id' => (int) $c->id, 'nome' => (string) $c->nome_profissional, 'canal' => (string) $c->canal,
                'contato' => (string) $c->contato_mascara, 'expira_em' => $c->expira_em->toDateString(),
            ])->values()->all(),
            'linha_do_tempo' => $contrib->map(fn (array $x) => $x + ['nome' => (string) ($nomes[$conviteDe[$x['compartilhamento_id']] ?? 0] ?? 'Profissional')])->values()->all(),
        ];
    }


    private function dele(PortalAssociada $linha, int $id): ?Compartilhamento
    {
        $a = $this->associada($linha);

        return $this->compartilhamentos->doPacientePorId((int) $a->business_id, (int) $a->contact_id, $id);
    }

    private function linhaComPin(Request $request, string $token): ?PortalAssociada
    {
        $linha = $this->tokens->resolver($token);

        return $linha !== null && $request->session()->get(PortalAssociadaService::chaveSessao($linha)) === true ? $linha : null;
    }

    private function associada(PortalAssociada $linha): Associada
    {
        /** @var Associada $a */
        $a = $linha->getRelation('associada');

        return $a;
    }

    /** Nome do próprio associado (contato da empresa do token): vai no convite para a clínica abrir a ficha dele. */
    private function nomeDoPaciente(Associada $a): string
    {
        return trim((string) DB::table('contacts')->where('business_id', (int) $a->business_id)->where('id', (int) $a->contact_id)->value('name'));
    }
}